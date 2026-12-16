<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SeedMassiveSyncData extends Command
{
    protected $signature = 'db:seed-massive
                            {--count=20000 : Number of dummy patients to insert (max 100000)}
                            {--lab= : Lab ID to attach records to (defaults to first lab)}
                            {--force : Skip confirmation on production}';

    protected $description = 'CLI-only: seed FakeUser dummy patients for sync/scalability testing (no HTTP routes)';

    public function handle()
    {
        $count = min(max((int) $this->option('count'), 1), 100000);
        $labId = $this->option('lab');

        $lab = $labId
            ? DB::table('labs')->where('id', $labId)->first()
            : DB::table('labs')->first();

        if (!$lab) {
            $this->error('No lab found. Create a lab first.');
            return Command::FAILURE;
        }

        if (app()->environment('production') && !$this->option('force')) {
            if (!$this->confirm("You are on PRODUCTION. Seed {$count} dummy patients into lab #{$lab->id} ({$lab->name})?")) {
                $this->warn('Aborted.');
                return Command::SUCCESS;
            }
        }

        $this->info("Seeding {$count} dummy patients into lab #{$lab->id} ({$lab->name})...");

        $now = now();
        $batch = [];
        $totalInserted = 0;

        for ($i = 1; $i <= $count; $i++) {
            $batch[] = [
                'sync_id' => Str::uuid()->toString(),
                'lab_id' => $lab->id,
                'first_name' => 'FakeUser',
                'last_name' => "Test_{$i}",
                'phone' => '0800000' . str_pad((string) ($i % 10000), 4, '0', STR_PAD_LEFT),
                'sex' => 'Male',
                'date_of_birth' => '1990-01-01',
                'is_synced' => false,
                'last_modified_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            if (count($batch) === 1000) {
                DB::table('patients')->insert($batch);
                $totalInserted += count($batch);
                $batch = [];
                $this->info("Inserted {$totalInserted} / {$count}...");
            }
        }

        if (!empty($batch)) {
            DB::table('patients')->insert($batch);
            $totalInserted += count($batch);
        }

        $this->info("Done. Inserted {$totalInserted} unsynced FakeUser patients.");
        $this->line('Next: run desktop sync against this server, then flush with: php artisan db:flush-massive');

        return Command::SUCCESS;
    }
}
