<?php

namespace App\Http\Controllers;

use App\Models\Lab;
use App\Services\FileEncryptionService;
use App\Support\DesktopRuntime;
use App\Support\LabMediaPath;
use Illuminate\Http\Response;

class StorageMediaController extends Controller
{
    public function show(string $path): Response
    {
        // Prevent directory traversal attacks
        $path = str_replace(['../', '..\\'], '', $path);
        $relative = LabMediaPath::normalize($path);

        $user = auth()->user();
        if ($user && !$user->is_super_admin && $user->lab_id) {
            // Load fresh lab row so logo/header/footer paths are available for ownership checks.
            $lab = Lab::query()->find($user->lab_id) ?: $user->lab;
            if ($lab && LabMediaPath::isForbiddenCrossTenant($relative, $lab)) {
                abort(403, 'Forbidden.');
            }
        }

        // Check both the exact relative path (e.g. TinyMCE images stored at app/public/public/tinymce_images/...)
        // and the public/-stripped variant so neither web uploads nor desktop-synced media ever 404.
        $variants = array_values(array_unique(array_filter([
            $relative,
            str_starts_with($relative, 'public/') ? substr($relative, 7) : ('public/' . $relative),
        ])));

        $candidates = [];

        foreach ($variants as $rel) {
            // Desktop (Electron): DB is <userData>/database.sqlite and files live in
            // <userData>/storage/app/public (NATIVEPHP_STORAGE_PATH). Do NOT walk up to AppData.
            if (DesktopRuntime::isDesktop()) {
                $nativeStorage = getenv('NATIVEPHP_STORAGE_PATH') ?: null;
                if ($nativeStorage) {
                    $candidates[] = rtrim(str_replace('\\', '/', (string) $nativeStorage), '/') . '/app/public/' . $rel;
                }
                $dbPath = (string) config('database.connections.sqlite.database');
                if ($dbPath !== '') {
                    $candidates[] = rtrim(str_replace('\\', '/', dirname($dbPath)), '/') . '/storage/app/public/' . $rel;
                }
            }

            $candidates[] = storage_path('app/public/' . $rel);
            $candidates[] = storage_path('app/' . $rel);
            $candidates[] = public_path('storage/' . $rel);

            // Legacy shared-host disk used by some PDF image lookups.
            $publicHtmlRoot = config('filesystems.disks.public_html.root');
            if (is_string($publicHtmlRoot) && $publicHtmlRoot !== '') {
                $root = rtrim(str_replace('\\', '/', $publicHtmlRoot), '/');
                $candidates[] = $root . '/' . $rel;
                $candidates[] = $root . '/storage/' . $rel;
                $candidates[] = $root . '/app/public/' . $rel;
            }
        }

        foreach (array_values(array_unique($candidates)) as $fullPath) {
            if (!is_file($fullPath)) {
                continue;
            }

            $contents = FileEncryptionService::getDecryptedContents($fullPath);
            if ($contents === '') {
                continue;
            }

            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->buffer($contents) ?: 'application/octet-stream';

            return response($contents, 200)
                ->header('Content-Type', $mime)
                ->header('Cache-Control', 'private, max-age=3600');
        }

        abort(404);
    }
}

