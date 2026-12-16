<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;

/**
 * Shared image upload validation + safe extension mapping.
 */
class ImageUpload
{
    public const ALLOWED_MIMES = ['jpeg', 'jpg', 'png', 'gif', 'webp'];

    public const ALLOWED_MIME_TYPES = [
        'image/jpeg',
        'image/png',
        'image/gif',
        'image/webp',
    ];

    /**
     * Laravel validation rules for image uploads.
     *
     * @return list<string>
     */
    public static function rules(bool $required = false, int $maxKb = 2048): array
    {
        $rules = [
            'image',
            'mimes:' . implode(',', self::ALLOWED_MIMES),
            'mimetypes:' . implode(',', self::ALLOWED_MIME_TYPES),
            "max:{$maxKb}",
        ];

        array_unshift($rules, $required ? 'required' : 'nullable');

        return $rules;
    }

    /**
     * Sync push-media rules (images only — logos, signatures, pads, TinyMCE).
     *
     * @return list<string>
     */
    public static function syncFileRules(int $maxKb = 10240): array
    {
        return [
            'required',
            'file',
            'mimes:' . implode(',', self::ALLOWED_MIMES),
            'mimetypes:' . implode(',', self::ALLOWED_MIME_TYPES),
            "max:{$maxKb}",
        ];
    }

    /**
     * Map detected mime / extension to a safe image extension (never trust client name).
     */
    public static function safeExtension(UploadedFile $file): string
    {
        $mime = strtolower((string) ($file->getMimeType() ?: ''));
        $map = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
        ];

        if (isset($map[$mime])) {
            return $map[$mime];
        }

        $ext = strtolower((string) $file->guessExtension());
        if (in_array($ext, self::ALLOWED_MIMES, true)) {
            return $ext === 'jpeg' ? 'jpg' : $ext;
        }

        return 'png';
    }

    public static function isAllowedMime(?string $mime): bool
    {
        return in_array(strtolower((string) $mime), self::ALLOWED_MIME_TYPES, true);
    }
}
