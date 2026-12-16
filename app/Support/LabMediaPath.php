<?php

namespace App\Support;

use App\Models\Lab;

/**
 * Ensures sync / storage media paths stay inside a lab's own prefixes.
 */
class LabMediaPath
{
    /**
     * @return list<string>
     */
    public static function allowedPrefixes(Lab $lab): array
    {
        $labId = (int) $lab->id;
        $slug = $lab->slug ?: ('lab-' . $labId);

        $prefixes = [
            "lab/{$slug}/",
            "labs/{$slug}/",
            "lab/lab-{$labId}/",
            "labs/lab-{$labId}/",
            "lab/{$labId}/",
            "labs/{$labId}/",
            // Legacy empty-slug uploads: lab//{folder}/...
            'lab//',
            'labs//',
            "tinymce_images/lab_{$labId}/",
            "public/tinymce_images/lab_{$labId}/",
            // Diagnostic centre study attachments (imaging/ECG)
            "diagnostic_studies/lab_{$labId}/",
            // Dual-signatory plate uploads (desktop sync push/pull)
            "lab/{$slug}/signature-pads/",
            "labs/{$slug}/signature-pads/",
            "lab/lab-{$labId}/signature-pads/",
        ];

        // Keep serving branding/signatures even if labs.slug was renamed after upload.
        foreach (self::ownedMediaPaths($lab) as $ownedPath) {
            if (preg_match('#^(labs?/[^/]+/)#', $ownedPath, $m)) {
                $prefixes[] = $m[1];
            }
        }

        return array_values(array_unique($prefixes));
    }

    /**
     * Absolute relative paths this lab already owns in the DB.
     *
     * @return list<string>
     */
    public static function ownedMediaPaths(Lab $lab): array
    {
        $paths = [];
        foreach (['logo_path', 'header_image_path', 'footer_image_path', 'signature_pad_path'] as $field) {
            $value = $lab->{$field} ?? null;
            if (!is_string($value) || $value === '') {
                continue;
            }
            $paths[] = self::normalize($value);
        }

        return array_values(array_unique(array_filter($paths)));
    }

    public static function normalize(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        $path = preg_replace('#^/?storage/#', '', $path) ?? $path;

        return ltrim($path, '/');
    }

    public static function isOwnedMediaPath(string $path, Lab $lab): bool
    {
        $path = self::normalize($path);
        foreach (self::ownedMediaPaths($lab) as $owned) {
            if ($path === $owned) {
                return true;
            }
        }

        return false;
    }

    public static function isAllowedForLab(string $path, Lab $lab): bool
    {
        $path = self::normalize($path);
        if ($path === '' || str_contains($path, '..')) {
            return false;
        }

        if (self::isOwnedMediaPath($path, $lab)) {
            return true;
        }

        foreach (self::allowedPrefixes($lab) as $prefix) {
            if (str_starts_with($path, $prefix)) {
                return true;
            }
        }

        $labId = (int) $lab->id;
        $slug = $lab->slug ?: ('lab-' . $labId);

        // lab/{segment}/... — allow only this lab's segment (incl. empty legacy)
        if (preg_match('#^labs?/([^/]*)/#', $path, $m)) {
            $segment = (string) $m[1];
            return $segment === ''
                || $segment === $slug
                || $segment === ('lab-' . $labId)
                || $segment === (string) $labId;
        }

        if (preg_match('#(?:^|/)tinymce_images/lab_(\d+)/#', $path, $m)) {
            return (int) $m[1] === $labId;
        }

        if (preg_match('#(?:^|/)diagnostic_studies/lab_(\d+)/#', $path, $m)) {
            return (int) $m[1] === $labId;
        }

        return false;
    }

    /**
     * Soft tenancy for authenticated /storage: reject only when the path
     * clearly belongs to another lab. Legacy non-scoped paths still work.
     */
    public static function isForbiddenCrossTenant(string $path, Lab $lab): bool
    {
        $path = self::normalize($path);
        if ($path === '' || str_contains($path, '..')) {
            return true;
        }

        // Exact branding files already saved on this lab row are always allowed,
        // even when labs.slug no longer matches the folder in the stored path.
        if (self::isOwnedMediaPath($path, $lab)) {
            return false;
        }

        foreach (self::allowedPrefixes($lab) as $prefix) {
            if ($prefix !== '' && str_starts_with($path, $prefix)) {
                return false;
            }
        }

        $labId = (int) $lab->id;
        $slug = $lab->slug ?: ('lab-' . $labId);

        // Case-insensitive slug match (hosts / renames can change casing).
        if (preg_match('#^labs?/([^/]*)/#', $path, $m)) {
            $segment = (string) $m[1];
            if ($segment === ''
                || strcasecmp($segment, $slug) === 0
                || strcasecmp($segment, 'lab-' . $labId) === 0
                || $segment === (string) $labId
            ) {
                return false;
            }

            // Foreign lab folder
            return true;
        }

        if (preg_match('#(?:^|/)tinymce_images/lab_(\d+)/#', $path, $m)) {
            return (int) $m[1] !== $labId;
        }

        if (preg_match('#(?:^|/)diagnostic_studies/lab_(\d+)/#', $path, $m)) {
            return (int) $m[1] !== $labId;
        }

        return false;
    }
}
