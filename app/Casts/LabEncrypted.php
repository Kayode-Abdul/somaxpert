<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Log;

class LabEncrypted implements CastsAttributes
{
    /**
     * Get the encrypter instance configured with the laboratory
unique sync key.
     */
    protected static function getEncrypter(Model $model, array $attributes = [])
    {
        $lab = null;

        // 1. Try to get lab_id from the model or raw attributes
        $labId = $model->lab_id ?? $attributes['lab_id'] ?? null;

        if ($labId) {
            $lab = \App\Models\Lab::find($labId);
        }

        // 2. Fallback to authenticated user's lab
        if (!$lab && auth()->check() && auth()->user()->lab_id) {
            $lab = \App\Models\Lab::find(auth()->user()->lab_id);
        }

        // 3. Last resort fallback to first lab (for single-tenant desktop app)
        if (!$lab) {
            $lab = \App\Models\Lab::first();
        }

        $secret = $lab ? $lab->sync_id : config('app.key');

        // Derive a secure 32-byte key using SHA-256 for AES-256-CBC
        $key = hash('sha256', $secret, true);

        return new Encrypter($key, config('app.cipher', 'AES-256-CBC'));
    }

    /**
     * Cast the given value from database.
     */
    public function get(Model $model, string $key, mixed $value, array
$attributes): mixed
    {
        if (empty($value)) {
            return $value;
        }

        try {
            return self::getEncrypter($model, $attributes)->decrypt($value);
        } catch (\Throwable $e) {
            // Fallback 1: Try decrypting with any lab record in DB
            try {
                $labs = \App\Models\Lab::all();
                foreach ($labs as $l) {
                    if ($l->sync_id) {
                        try {
                            $k = hash('sha256', $l->sync_id, true);
                            $enc = new Encrypter($k, config('app.cipher', 'AES-256-CBC'));
                            return $enc->decrypt($value);
                        } catch (\Throwable $t) {
                            // Try next lab
                        }
                    }
                }
            } catch (\Throwable $t) {}

            // Fallback 2: Check if standard app key decryption works
            try {
                return decrypt($value);
            } catch (\Throwable $ex) {
                // If all fails, check if the raw value looks like an encrypted payload
                if (is_string($value) && (str_starts_with($value, 'eyJpdiI6') || str_starts_with($value, '{"iv":'))) {
                    return null; // Return null to prevent Carbon/InvalidFormatException
                }
                return $value; // Return raw value (handles pre-migration clear text)
            }
        }
    }

    /**
     * Prepare the given value to be stored in the database.
     */
    public function set(Model $model, string $key, mixed $value, array
$attributes): mixed
    {
        if (empty($value)) {
            return $value;
        }

        try {
            return self::getEncrypter($model, $attributes)->encrypt($value);
        } catch (\Exception $e) {
            Log::error("LabEncrypted Set Exception for [{$key}]: " .
$e->getMessage());
            return $value;
        }
    }
}