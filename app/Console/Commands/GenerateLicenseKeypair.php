<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class GenerateLicenseKeypair extends Command
{
    protected $signature = 'license:generate-keypair';

    protected $description = 'Generate an Ed25519 keypair for tamper-proof cloud-to-desktop offline license signing.';

    public function handle(): int
    {
        if (!function_exists('sodium_crypto_sign_keypair')) {
            $this->error('PHP libsodium extension is required.');

            return Command::FAILURE;
        }

        $keypair = sodium_crypto_sign_keypair();
        $secretKey = base64_encode(sodium_crypto_sign_secretkey($keypair));
        $publicKey = base64_encode(sodium_crypto_sign_publickey($keypair));

        $this->info('Ed25519 license signing keypair generated:');
        $this->newLine();
        $this->line('# Add BOTH lines to your LIVE SHARED-HOST .env (NEVER ship the private key in the desktop app):');
        $this->line('LICENSE_SIGNING_PRIVATE_KEY=' . $secretKey);
        $this->line('LICENSE_SIGNING_PUBLIC_KEY=' . $publicKey);
        $this->newLine();
        $this->line('# Ship ONLY the public key in the desktop build config/services.php default or build env:');
        $this->line('LICENSE_SIGNING_PUBLIC_KEY=' . $publicKey);

        return Command::SUCCESS;
    }
}

