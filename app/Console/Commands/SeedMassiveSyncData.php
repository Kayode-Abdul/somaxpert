<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SeedMassiveSyncData extends Command
{
    protected $signature = 'db:seed-massive';
    protected $description = 'Seed 20,000 dummy records for sync testing';

    public function handle()
    {
        $this->info("Seeding 20,000 dummy patients...");
        $lab = DB::table('labs')->first();
        if (!$lab) {
            $this->error("No lab found. Please run regular migrations/seeders first or create a lab.");
            return;
        }

        $now = now();
        $patients = [];
        for ($i = 1; $i <= 20000; $i++) {
            $patients[] = [
                'sync_id' => Str::uuid()->toString(),
                'lab_id' => $lab->id,
                'first_name' => "FakeUser",
                'last_name' => "Test_$i",
                'phone' => '0800000' . str_pad($i, 4, '0', STR_PAD_LEFT),
                'sex' => 'Male',
                'date_of_birth' => '1990-01-01',
                'is_synced' => false,
                'last_modified_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            if (count($patients) === 1000) {
                DB::table('patients')->insert($patients);
                $patients = [];
                $this->info("Inserted $i patients...");
            }
        }
        
        if (count($patients) > 0) {
            DB::table('patients')->insert($patients);
        }

        $this->info("Done! Successfully injected 20,000 un-synced patients.");
    }
}
