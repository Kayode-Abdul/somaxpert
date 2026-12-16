<?php

namespace App\Casts;

use App\Models\Lab;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Log;

class LabEncrypted implements CastsAttributes
{
    /**
     * Per-request memo of lab_id => secret (lab.sync_id or app.key).
     * Eliminates N+1 `SELECT * FROM labs` queries on every encrypted column access.
     *
     * @var array<string, string>
     */
    protected static array $secretCache = [];

    /**
     * Per-request memo of secret => Encrypter instance.
     *
     * @var array<string, Encrypter>
     */
    protected static array $encrypterCache = [];

    /**
     * Clear in-memory caches (useful in tests or long-running CLI workers after lab changes).
     */
    public static function flushCache(): void
    {
        self::$secretCache = [];
        self::$encrypterCache = [];
    }

    /**
     * Resolve the encryption/HMAC secret for a lab ID.
     */
    public static function secretForLab(?int $labId = null): string
    {
        if ($labId === null && auth()->check() && auth()->user()->lab_id) {
            $labId = (int) auth()->user()->lab_id;
        }

        $cacheKey = $labId !== null ? 'lab:' . $labId : 'default';
        if (isset(self::$secretCache[$cacheKey])) {
            return self::$secretCache[$cacheKey];
        }

        $lab = null;
        if ($labId !== null) {
            $lab = Lab::query()->select(['id', 'sync_id'])->find($labId);
        }

        // Desktop single-tenant fallback
        if (!$lab) {
            $lab = Lab::query()->select(['id', 'sync_id'])->first();
        }

        $secret = (string) ($lab?->sync_id ?: config('app.key'));

        // Only cache when we actually resolved a lab sync_id (avoid pinning a pre-seed fallback)
        if ($lab && $lab->sync_id) {
            self::$secretCache[$cacheKey] = $secret;
        }

        return $secret;
    }

    /**
     * Deterministic HMAC-SHA256 blind index for exact-match lookup & uniqueness checks
     * on encrypted columns (e.g., patients.phone_hash, patients.email_hash).
     */
    public static function blindIndex(?string $value, ?int $labId = null): ?string
    {
        if ($value === null) {
            return null;
        }

        $normalized = strtolower(trim($value));
        if ($normalized === '') {
            return null;
        }

        $secret = self::secretForLab($labId);

        return hash_hmac('sha256', $normalized, $secret);
    }

    /**
     * Get the encrypter for this model's lab.
     *
     * Key material remains lab.sync_id so existing ciphertext keeps working.
     * Cross-tenant "try every lab" fallbacks are intentionally removed.
     */
    protected static function getEncrypter(Model $model, array $attributes = []): Encrypter
    {
        $labId = $model->lab_id ?? $attributes['lab_id'] ?? null;
        $secret = self::secretForLab($labId !== null ? (int) $labId : null);

        if (!isset(self::$encrypterCache[$secret])) {
            $key = hash('sha256', $secret, true);
            self::$encrypterCache[$secret] = new Encrypter($key, config('app.cipher', 'AES-256-CBC'));
        }

        return self::$encrypterCache[$secret];
    }

    public function get(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        if (empty($value)) {
            return $value;
        }

        try {
            return self::getEncrypter($model, $attributes)->decrypt($value);
        } catch (\Throwable $e) {
            // Legacy rows encrypted with APP_KEY instead of lab.sync_id
            try {
                return decrypt($value);
            } catch (\Throwable $ex) {
                if (is_string($value) && (str_starts_with($value, 'eyJpdiI6') || str_starts_with($value, '{"iv":'))) {
                    return null;
                }

                return $value; // pre-migration plaintext
            }
        }
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        if (empty($value)) {
            return $value;
        }

        try {
            return self::getEncrypter($model, $attributes)->encrypt($value);
        } catch (\Exception $e) {
            Log::error("LabEncrypted Set Exception for [{$key}]: " . $e->getMessage());
            return $value;
        }
    }
}
