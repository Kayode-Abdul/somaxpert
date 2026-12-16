<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class RepairOrderCollisions extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'orders:repair-collisions';

    /**
     * The console command description.
     */
    protected $description = 'Detects and repairs duplicate order IDs in test_orders across different patients.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->info("Scanning for duplicate Order IDs...");

        $collided = DB::table('test_orders')
            ->select('order_number', 'lab_id')
            ->whereNull('deleted_at')
            ->groupBy('order_number', 'lab_id')
            ->havingRaw('COUNT(DISTINCT patient_id) > 1')
            ->get();

        if ($collided->isEmpty()) {
            $this->info("No duplicate Order IDs found! Database is clean.");
            return Command::SUCCESS;
        }

        $this->warn("Found {$collided->count()} duplicated Order IDs across multiple patients.");

        $repairedCount = 0;

        foreach ($collided as $col) {
            $orderNum = $col->order_number;
            $labId = $col->lab_id;

            $orders = DB::table('test_orders')
                ->where('lab_id', $labId)
                ->where('order_number', $orderNum)
                ->whereNull('deleted_at')
                ->orderBy('id', 'asc')
                ->get();

            $patientBatches = [];
            foreach ($orders as $o) {
                $patientBatches[$o->patient_id][] = $o;
            }

            $firstPatientId = array_key_first($patientBatches);

            foreach ($patientBatches as $patientId => $batchOrders) {
                if ($patientId === $firstPatientId) {
                    continue; // Keep the original order number for the earliest patient
                }

                $parts = explode('/', $orderNum);
                $prefixAndSeq = $parts[0];
                $yearPart = $parts[1] ?? date('y');

                preg_match('/^(.*?)(\d+)$/', $prefixAndSeq, $m);
                $prefixPart = $m[1] ?? '';
                $originalSeq = intval($m[2] ?? 1);
                $padLen = max(3, strlen($m[2] ?? '001'));

                // Find max sequence locally for this prefix and year
                $existing = DB::table('test_orders')
                    ->where('lab_id', $labId)
                    ->where('order_number', 'LIKE', $prefixPart . '%/' . $yearPart)
                    ->pluck('order_number');

                $maxSeq = $originalSeq;
                foreach ($existing as $exNum) {
                    $p = explode('/', $exNum);
                    if (isset($p[0]) && preg_match('/(\d+)$/', $p[0], $md)) {
                        $v = intval($md[1]);
                        if ($v > $maxSeq) {
                            $maxSeq = $v;
                        }
                    }
                }

                $nextSeq = $maxSeq + 1;
                $newOrderNum = $prefixPart . str_pad($nextSeq, $padLen, '0', STR_PAD_LEFT) . '/' . $yearPart;

                while (DB::table('test_orders')->where('lab_id', $labId)->where('order_number', $newOrderNum)->exists()) {
                    $nextSeq++;
                    $newOrderNum = $prefixPart . str_pad($nextSeq, $padLen, '0', STR_PAD_LEFT) . '/' . $yearPart;
                }

                $orderIds = array_column($batchOrders, 'id');

                DB::table('test_orders')->whereIn('id', $orderIds)->update([
                    'order_number' => $newOrderNum,
                    'is_synced' => false,
                    'last_modified_at' => now()->toDateTimeString(),
                ]);

                DB::table('patient_wallet_transactions')
                    ->where('patient_id', $patientId)
                    ->where('order_number', $orderNum)
                    ->update([
                        'order_number' => $newOrderNum,
                        'is_synced' => false,
                        'last_modified_at' => now()->toDateTimeString(),
                    ]);

                $this->info("Healed Order [{$orderNum}] for Patient [{$patientId}] -> Reassigned to [{$newOrderNum}]");
                Log::info("RepairOrderCollisions: Reassigned order {$orderNum} to {$newOrderNum} for patient {$patientId}");
                $repairedCount++;
            }
        }

        $this->info("Successfully repaired {$repairedCount} order collisions! Updated records marked for sync.");
        return Command::SUCCESS;
    }
}
