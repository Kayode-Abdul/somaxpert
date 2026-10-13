<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class FlushMassiveSyncData extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'db:flush-massive';

    /**
     * The console command description.
     */
    protected $description = 'Purge all dummy patient records created by db:seed-massive';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info("Scanning for dummy patients (first_name = 'FakeUser')...");
        $count = DB::table('patients')->where('first_name', 'FakeUser')->count();

        if ($count === 0) {
            $this->info("No dummy patient records found.");
            return Command::SUCCESS;
        }

        $this->warn("Found {$count} dummy records. Purging...");

        // Delete in batches of 5000 to avoid memory spikes or long database locks
        $deleted = 0;
        do {
            $batchIds = DB::table('patients')
                ->where('first_name', 'FakeUser')
                ->limit(5000)
                ->pluck('id');

            if ($batchIds->isEmpty()) {
                break;
            }

            DB::table('patients')->whereIn('id', $batchIds)->delete();
            $deleted += $batchIds->count();
            $this->info("Purged {$deleted} of {$count} records...");
        } while ($batchIds->count() > 0);

        $this->info("Done! Successfully flushed {$deleted} dummy patient records.");
        return Command::SUCCESS;
    }
}
