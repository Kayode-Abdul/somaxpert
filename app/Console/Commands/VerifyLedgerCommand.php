<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class VerifyLedgerCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ledger:verify';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Verify the tamper-evident ledger for the local database';

    /**
     * Execute the console command.
     */
    public function handle(\App\Services\LedgerVerificationService $service)
    {
        $this->info('Starting ledger verification...');
        
        if ($service->verify()) {
            $this->info('Ledger verification passed. No tampering detected.');
            return 0;
        } else {
            $this->error('Ledger verification failed! System has been locked.');
            $this->error('Reason: ' . \App\Services\LedgerVerificationService::getLockReason());
            return 1;
        }
    }
}
