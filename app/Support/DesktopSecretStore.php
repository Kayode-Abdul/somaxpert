<?php

namespace App\Support;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;

/**
 * Encrypts sensitive desktop runtime secrets (such as the cloud Sanctum sync token)
 * at rest using Laravel Crypt backed by the OS-DPAPI/Keychain-protected APP_KEY.
 *
 * Automatically migrates any legacy plaintext sync_token.txt to sync_token.enc and removes it.
 */
class DesktopSecretStore
{
    public static function encryptedTokenPath(?string $storageBase = null): string
    {
        $base = $storageBase ?: storage_path();

        return rtrim($base, '/\\') . DIRECTORY_SEPARATOR . 'sync_token.enc';
    }

    public static function legacyTokenPath(?string $storageBase = null): string
    {
        $base = $storageBase ?: storage_path();

        return rtrim($base, '/\\') . DIRECTORY_SEPARATOR . 'sync_token.txt';
    }

    public static function saveSyncToken(string $token, ?string $storageBase = null): void
    {
        $token = trim($token);
        if ($token === '') {
            return;
        }

        $encPath = self::encryptedTokenPath($storageBase);
        $legacyPath = self::legacyTokenPath($storageBase);
        $dir = dirname($encPath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }

        $payload = Crypt::encryptString($token);
        @file_put_contents($encPath, $payload);
        if (PHP_OS_FAMILY !== 'Windows') {
            @chmod($encPath, 0600);
        }

        // Never leave a plaintext bearer token behind on disk
        if (file_exists($legacyPath)) {
            @unlink($legacyPath);
        }
    }

    public static function getSyncToken(?string $storageBase = null): ?string
    {
        $encPath = self::encryptedTokenPath($storageBase);
        if (file_exists($encPath)) {
            $raw = trim((string) @file_get_contents($encPath));
            if ($raw !== '') {
                try {
                    $decrypted = trim(Crypt::decryptString($raw));
                    if ($decrypted !== '') {
                        return $decrypted;
                    }
                } catch (\Throwable $e) {
                    Log::warning('Failed to decrypt sync_token.enc (APP_KEY changed or file tampered): ' . $e->getMessage());
                }
            }
        }

        // One-time transparent migration from legacy plaintext sync_token.txt
        $legacyPath = self::legacyTokenPath($storageBase);
        if (file_exists($legacyPath)) {
            $plain = trim((string) @file_get_contents($legacyPath));
            if ($plain !== '') {
                try {
                    self::saveSyncToken($plain, $storageBase);
                } catch (\Throwable $e) {
                    // Still return the token for this cycle if encryption failed
                }

                return $plain;
            }
            @unlink($legacyPath);
        }

        return null;
    }

    public static function clearSyncToken(?string $storageBase = null): void
    {
        @unlink(self::encryptedTokenPath($storageBase));
        @unlink(self::legacyTokenPath($storageBase));
    }
}

