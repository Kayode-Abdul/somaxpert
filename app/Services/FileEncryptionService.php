<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class FileEncryptionService
{
    /**
     * Check if the application is running as a NativePHP desktop app.
     */
    public static function isDesktopApp(): bool
    {
        return env('NATIVEPHP_RUNNING', false) === true || env('NATIVEPHP_RUNNING') === 'true' || env('NATIVEPHP_RUNNING') === '1';
    }

    /**
     * Resolve desktop userData storage root (Electron sets NATIVEPHP_STORAGE_PATH).
     * Never guess APP_NAME folders — that points at the wrong tree on Windows.
     */
    public static function getNativeStoragePath(string $path = ''): string
    {
        $path = ltrim(str_replace('\\', '/', $path), '/');

        $base = env('NATIVEPHP_STORAGE_PATH')
            ?: getenv('NATIVEPHP_STORAGE_PATH')
            ?: null;

        if (!$base) {
            // Electron userData layout: %APPDATA%/somaxpert/storage (see main.cjs)
            $appData = getenv('APPDATA') ?: (getenv('HOME') ? (getenv('HOME') . '/Library/Application Support') : null);
            $base = $appData
                ? rtrim($appData, '/\\') . DIRECTORY_SEPARATOR . 'somaxpert' . DIRECTORY_SEPARATOR . 'storage'
                : storage_path();
        }

        if ($path === '') {
            return rtrim($base, '/\\');
        }

        return rtrim($base, '/\\') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
    }

    /**
     * Encrypt a file and save it in-place using absolute path.
     */
    public static function encryptAndStore(string $absolutePath): void
    {
        if (!self::isDesktopApp()) {
            return; // Only encrypt on desktop
        }

        if (!file_exists($absolutePath)) {
            return;
        }

        $contents = file_get_contents($absolutePath);
        
        // Prevent double encryption
        if (Str::startsWith($contents, 'eyJ')) {
            // Might already be encrypted (or is a text file that happens to start with eyJ, but rare for media)
            // We can try to decrypt to see if it's a valid payload
            try {
                Crypt::decryptString($contents);
                return; // already encrypted
            } catch (\Exception $e) {
                // Not a valid crypt payload, proceed with encryption
            }
        }

        $encrypted = Crypt::encryptString($contents);
        file_put_contents($absolutePath, $encrypted);
    }

    /**
     * Helper to encrypt a file right after it's been stored via Laravel's Storage.
     */
    public static function encryptStoredFile(string $path, string $disk = 'public'): void
    {
        if (!self::isDesktopApp()) {
            return;
        }

        $absolutePath = Storage::disk($disk)->path($path);
        
        // If native php running, the path from Storage::disk might not be the actual NativePHP app data path 
        // depending on how NativePHP configures disks, but typically Storage::path is correct if NativePHP overrides it.
        // Let's check if the file exists at the storage path. If not, try native path.
        if (!file_exists($absolutePath)) {
            $nativePath = self::getNativeStoragePath($path);
            if (file_exists($nativePath)) {
                $absolutePath = $nativePath;
            }
        }

        self::encryptAndStore($absolutePath);
    }

    /**
     * Read a file and decrypt it. Returns raw bytes.
     * If decryption fails (file is not encrypted), returns the raw file contents.
     */
    public static function getDecryptedContents(string $absolutePath): string
    {
        if (!file_exists($absolutePath)) {
            return '';
        }

        $contents = file_get_contents($absolutePath);

        if (!self::isDesktopApp()) {
            return $contents; // Web app serves files unencrypted
        }

        if (Str::startsWith($contents, 'eyJ')) {
            try {
                return Crypt::decryptString($contents);
            } catch (\Exception $e) {
                // Decryption failed, likely just a normal file that happens to start with eyJ
                return $contents;
            }
        }

        return $contents;
    }

    /**
     * Decrypt to a temporary file and return its path (useful for response()->file()).
     */
    public static function decryptToTempFile(string $absolutePath): string
    {
        $contents = self::getDecryptedContents($absolutePath);
        
        $tempPath = sys_get_temp_dir() . '/' . basename($absolutePath) . '_' . uniqid();
        file_put_contents($tempPath, $contents);
        
        return $tempPath;
    }
}
