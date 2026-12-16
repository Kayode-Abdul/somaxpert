<?php

namespace App\Traits;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;

trait HandlesImages
{
    /**
     * Convert an image path to Base64 for PDF embedding.
     */
    public function imageToBase64($path)
    {
        if (!$path) return null;

        $cleanPath = $path;
        
        // If it's an absolute URL, safely extract only the path component
        if (filter_var($path, FILTER_VALIDATE_URL)) {
            $parsed = parse_url($path, PHP_URL_PATH);
            if ($parsed) {
                $cleanPath = $parsed;
            }
        }

        // Clean relative traversals like ../../../
        $cleanPath = preg_replace('/(\.\.\/)+/', '', $cleanPath);

        // Clean path to be relative to the public storage root
        $cleanPath = str_replace(['storage/', '/storage/'], '', $cleanPath);
        $cleanPath = ltrim($cleanPath, '/');

        \Log::info("ImageToBase64 Debug: Incoming [{$path}] Parsed [{$cleanPath}]");

        // Attempt 1: Try multiple disks and path combinations
        $disks = ['public_html', 'public'];
        $prefixes = ['', 'app/public/', 'public/'];
        
        foreach ($disks as $disk) {
            if (!config("filesystems.disks.{$disk}")) continue;
            
            foreach ($prefixes as $prefix) {
                $checkPath = $prefix . $cleanPath;
                try {
                    if (Storage::disk($disk)->exists($checkPath)) {
                        $data = $this->getEncodedDataFromDisk($disk, $checkPath);
                        if ($data) return $data;
                    }
                } catch (\Exception $e) {
                    continue;
                }
            }
        }

        // Attempt 2: Direct filesystem paths (multiple variations)
        $potentialPaths = [
            // Electron / NativePHP userData storage (signature pads, logos, staff signatures)
            \App\Services\FileEncryptionService::getNativeStoragePath('app/public/' . $cleanPath),
            \App\Services\FileEncryptionService::getNativeStoragePath('app/public/public/' . $cleanPath),
            public_path($cleanPath),
            public_path('storage/' . $cleanPath),
            storage_path('app/public/' . $cleanPath),
            storage_path($cleanPath),
            storage_path('public/' . $cleanPath),
            base_path('storage/app/public/' . $cleanPath),
            base_path('storage/public/' . $cleanPath),
            base_path('storage/' . $cleanPath),
            base_path('public/' . $cleanPath),
            // Legacy fallbacks
            '/home/lbvirgt/ndgits.com.ng/storage/public/' . $cleanPath,
            '/home/lbvimegt/lims-laravel/storage/public/' . $cleanPath,
        ];

        foreach ($potentialPaths as $absPath) {
            if (empty($absPath)) continue;
            try {
                if (@file_exists($absPath) && is_readable($absPath)) {
                    $image = \App\Services\FileEncryptionService::getDecryptedContents($absPath);
                    if ($image) {
                        return $this->encodeBuffer($image, $absPath);
                    }
                }
            } catch (\Exception $e) {
                continue;
            }
        }

        // Attempt 3: Fetch genuinely external HTTPS images only.
        // Never curl back to our own /storage/{path} URL (requires auth, and deadlocks
        // single-threaded Windows desktop php -S while wasting shared-host PHP workers).
        if (filter_var($path, FILTER_VALIDATE_URL)) {
            $host = strtolower((string) parse_url($path, PHP_URL_HOST));
            $appHost = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
            $isLoopback = in_array($host, ['', '127.0.0.1', 'localhost', '::1', $appHost], true);
            if (!$isLoopback) {
                try {
                    return $this->externalImageToBase64($path);
                } catch (\Exception $e) {
                    Log::error('Image Conversion Exhausted all attempts. Path: ' . $path);
                }
            }
        }

        return null;
    }

    /**
     * Get encoded data from a specific storage disk.
     */
    private function getEncodedDataFromDisk($disk, $path)
    {
        try {
            $absPath = Storage::disk($disk)->path($path);
            $image = \App\Services\FileEncryptionService::getDecryptedContents($absPath);
            if (!$image) return null;
            return $this->encodeBuffer($image, $path);
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * Encode raw image buffer to Base64 Data URI.
     */
    private function encodeBuffer($buffer, $source = '')
    {
        try {
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mimeType = $finfo->buffer($buffer);
            
            // Dompdf doesn't support WebP
            if ($mimeType === 'image/webp') {
                Log::warning("PDF Warning: WebP image detected (not supported by PDF engine): " . $source);
            }
            
            return 'data:' . $mimeType . ';base64,' . base64_encode($buffer);
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * Fetch external image and convert to Base64.
     */
    public function externalImageToBase64($url)
    {
        try {
            $image = null;
            
            if (ini_get('allow_url_fopen')) {
                $image = @file_get_contents($url);
            }
            
            if (!$image && function_exists('curl_version')) {
                $ch = curl_init();
                curl_setopt($ch, CURLOPT_URL, $url);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
                curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 1);
                curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, (bool) config('services.sync_ssl_verify', true));
                curl_setopt($ch, CURLOPT_TIMEOUT, 5);
                $image = curl_exec($ch);
                curl_close($ch);
            }

            if (!$image) return null;
            return $this->encodeBuffer($image, $url);
        } catch (\Exception $e) {
            return null;
        }
    }
}
