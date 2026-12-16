<?php

namespace App\Support;

/**
 * Resolves a web-accessible directory for shareable PDF/zip files.
 *
 * On shared hosts the document root is often public_html, not Laravel's
 * public/ folder, so writing only to public_path('pdfs') produces 404s
 * when WhatsApp recipients open the shared URL.
 */
class PublicSharePath
{
    /**
     * Absolute filesystem root that maps to the site document root.
     */
    public static function root(): string
    {
        $configured = config('filesystems.public_html_path');
        if (is_string($configured) && $configured !== '' && is_dir($configured)) {
            return rtrim(str_replace('\\', '/', $configured), '/');
        }

        $candidates = [
            base_path('public_html'),
            dirname(base_path()) . DIRECTORY_SEPARATOR . 'public_html',
        ];

        foreach ($candidates as $candidate) {
            $candidate = rtrim(str_replace('\\', '/', $candidate), '/');
            if ($candidate !== '' && is_dir($candidate) && self::looksLikeDocRoot($candidate)) {
                return $candidate;
            }
        }

        return rtrim(str_replace('\\', '/', public_path()), '/');
    }

    /**
     * Ensure and return absolute path to a share subfolder (default: pdfs).
     */
    public static function directory(string $folder = 'pdfs'): string
    {
        $folder = trim(str_replace(['\\', '..'], ['/', ''], $folder), '/');
        $directory = self::root() . DIRECTORY_SEPARATOR . ($folder !== '' ? $folder : 'pdfs');

        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            // Fall back to Laravel public/ so local/dev still works.
            $fallback = public_path($folder !== '' ? $folder : 'pdfs');
            if (!is_dir($fallback) && !mkdir($fallback, 0755, true) && !is_dir($fallback)) {
                throw new \RuntimeException('Unable to create public share directory.');
            }

            return $fallback;
        }

        // Keep a mirror under Laravel public/ when docroot is elsewhere,
        // so local XAMPP (docroot = public/) and shared hosts both work.
        $laravelPublic = public_path($folder !== '' ? $folder : 'pdfs');
        if ($laravelPublic !== $directory && !is_dir($laravelPublic)) {
            @mkdir($laravelPublic, 0755, true);
        }

        return $directory;
    }

    /**
     * Absolute path for a filename inside the share folder.
     */
    public static function path(string $filename, string $folder = 'pdfs'): string
    {
        $filename = basename(str_replace('\\', '/', $filename));

        return self::directory($folder) . DIRECTORY_SEPARATOR . $filename;
    }

    /**
     * Public URL for a share file (served statically or via /pdfs/{file} route).
     */
    public static function url(string $filename, string $folder = 'pdfs'): string
    {
        $filename = basename(str_replace('\\', '/', $filename));
        $folder = trim($folder, '/');

        return url($folder . '/' . rawurlencode($filename));
    }

    /**
     * Resolve an existing share file for download (checks docroot + Laravel public).
     */
    public static function find(string $filename, string $folder = 'pdfs'): ?string
    {
        $filename = basename(str_replace('\\', '/', $filename));
        if ($filename === '' || $filename === '.' || $filename === '..') {
            return null;
        }

        $candidates = [
            self::path($filename, $folder),
            public_path(trim($folder, '/') . DIRECTORY_SEPARATOR . $filename),
        ];

        foreach (array_unique($candidates) as $fullPath) {
            if (is_file($fullPath)) {
                return $fullPath;
            }
        }

        return null;
    }

    private static function looksLikeDocRoot(string $path): bool
    {
        // Prefer folders that already look like a web root.
        return is_file($path . '/index.php')
            || is_file($path . '/.htaccess')
            || is_dir($path . '/pdfs')
            || str_ends_with($path, '/public_html')
            || str_ends_with($path, '\\public_html');
    }
}
