<?php

namespace App\Support;

use App\Models\Lab;
use Illuminate\Support\Carbon;

/**
 * Cryptographic signing & verification for offline desktop laboratory licenses.
 *
 * Preferred (v2): Asymmetric Ed25519 signature created on the cloud server using
 * LICENSE_SIGNING_PRIVATE_KEY and verified on desktop using ONLY LICENSE_SIGNING_PUBLIC_KEY.
 * Even a user with full SQLite + local APP_KEY access cannot forge a v2 signature.
 *
 * Fallback (v1): HMAC-SHA256 using the DPAPI-sealed desktop APP_KEY (signed strictly
 * during trusted cloud login/sync/activation — never auto-re-signed on boot).
 */
class LicenseSigner
{
    public const ED25519_PREFIX = 'ed25519:';

    /**
     * Canonical v2 payload binding lab identity, expiration, and active status.
     */
    public static function v2Payload(string $syncId, mixed $expiresAt, bool $isActive): string
    {
        $expiresStr = 'null';
        if ($expiresAt instanceof \DateTimeInterface) {
            $expiresStr = Carbon::instance($expiresAt)->utc()->format('Y-m-d H:i:s');
        } elseif (is_string($expiresAt) && trim($expiresAt) !== '') {
            $expiresStr = Carbon::parse($expiresAt)->utc()->format('Y-m-d H:i:s');
        }

        return 'v2|' . trim($syncId) . '|' . $expiresStr . '|' . ($isActive ? '1' : '0');
    }

    /**
     * Sign a lab license on the cloud server using Ed25519 private key (returns null if unconfigured).
     */
    public static function signCloudEd25519(Lab $lab): ?string
    {
        if (!function_exists('sodium_crypto_sign_detached') || empty($lab->sync_id)) {
            return null;
        }

        $privB64 = trim((string) config('services.license.private_key', ''));
        if ($privB64 === '') {
            return null;
        }

        $secretKey = base64_decode($privB64, true);
        if (!is_string($secretKey) || strlen($secretKey) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            return null;
        }

        $payload = self::v2Payload((string) $lab->sync_id, $lab->expires_at, (bool) $lab->is_active);
        $sig = sodium_crypto_sign_detached($payload, $secretKey);

        return self::ED25519_PREFIX . base64_encode($sig);
    }

    /**
     * Legacy/local HMAC-SHA256 signature (used only when cloud Ed25519 key is not configured yet).
     */
    public static function signLocalHmac(Lab $lab): string
    {
        $expiresStr = $lab->expires_at ? $lab->expires_at->format('Y-m-d H:i:s') : 'null';
        $payload = $lab->id . '|' . $expiresStr . '|' . ($lab->is_active ? '1' : '0');

        return hash_hmac('sha256', $payload, (string) config('app.key'));
    }

    /**
     * Backward-compatible v0 HMAC payload (id|expires_at without is_active) for existing installs.
     */
    public static function signLegacyV0Hmac(Lab $lab): string
    {
        $expiresStr = $lab->expires_at ? $lab->expires_at->format('Y-m-d H:i:s') : 'null';
        $payload = $lab->id . '|' . $expiresStr;

        return hash_hmac('sha256', $payload, (string) config('app.key'));
    }

    /**
     * Strictly verify a lab's stored license_signature without EVER auto-re-signing.
     */
    public static function verify(Lab $lab): bool
    {
        $stored = trim((string) ($lab->license_signature ?? ''));
        if ($stored === '') {
            return false;
        }

        if (str_starts_with($stored, self::ED25519_PREFIX)) {
            if (!function_exists('sodium_crypto_sign_verify_detached') || empty($lab->sync_id)) {
                return false;
            }

            $pubB64 = trim((string) config('services.license.public_key', ''));
            if ($pubB64 === '') {
                return false;
            }

            $publicKey = base64_decode($pubB64, true);
            $sigBytes = base64_decode(substr($stored, strlen(self::ED25519_PREFIX)), true);

            if (
                !is_string($publicKey)
                || strlen($publicKey) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES
                || !is_string($sigBytes)
                || strlen($sigBytes) !== SODIUM_CRYPTO_SIGN_BYTES
            ) {
                return false;
            }

            $payload = self::v2Payload((string) $lab->sync_id, $lab->expires_at, (bool) $lab->is_active);

            return sodium_crypto_sign_verify_detached($sigBytes, $payload, $publicKey);
        }

        // Reject symmetric HMAC when strict Ed25519 enforcement is enabled
        if (config('services.license.require_asymmetric', false)) {
            return false;
        }

        return hash_equals($stored, self::signLocalHmac($lab))
            || hash_equals($stored, self::signLegacyV0Hmac($lab));
    }

    public static function isAsymmetricSignature(?string $sig): bool
    {
        return is_string($sig) && str_starts_with(trim($sig), self::ED25519_PREFIX);
    }
}

