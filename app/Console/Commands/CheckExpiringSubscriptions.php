<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class CheckExpiringSubscriptions extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'subscriptions:check-expiring';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Command description';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        // Find labs expiring between 7 and 8 days from now
        // This ensures the cron running daily will catch them once
        $labs = \App\Models\Lab::where('is_active', true)
            ->whereNotNull('expires_at')
            ->whereDate('expires_at', now()->addDays(7)->toDateString())
            ->get();

        $count = 0;
        foreach ($labs as $lab) {
            // Find an admin user for the lab to email
            $admin = \App\Models\User::where('lab_id', $lab->id)
                ->whereIn('role', ['admin', 'lab_admin'])
                ->first();

            $email = $lab->email ?? ($admin ? $admin->email : null);

            if ($email) {
                try {
                    \Illuminate\Support\Facades\Mail::to($email)->send(new \App\Mail\SubscriptionExpiringMail($lab, 7));
                    $count++;
                } catch (\Exception $e) {
                    \Illuminate\Support\Facades\Log::error("Failed to send expiration email to Lab {$lab->id}: " . $e->getMessage());
                }
            }
        }

        $this->info("Sent {$count} subscription expiration reminders.");
    }
}
