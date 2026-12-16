<?php

namespace App\Services;

class StationService
{
    /**
     * Determine if currently running in a desktop / NativePHP POS client environment.
     */
    public static function isDesktop(): bool
    {
        return getenv('NATIVEPHP_RUNNING') === 'true'
            || env('NATIVEPHP_RUNNING') === 'true'
            || !empty(env('NATIVEPHP_STORAGE_PATH'))
            || !empty(getenv('NATIVEPHP_STORAGE_PATH'))
            || !empty(env('POS_TERMINAL_ID'))
            || !empty(getenv('POS_TERMINAL_ID'));
    }

    /**
     * Resolves the machine's local storage path, compatible with Electron / NativePHP.
     */
    public static function getStoragePath(string $filename = ''): string
    {
        $base = env('NATIVEPHP_STORAGE_PATH')
            ?: (getenv('NATIVEPHP_STORAGE_PATH')
                ?: (getenv('APPDATA') ? (getenv('APPDATA') . '/somaxpert/storage') : storage_path()));

        if (!file_exists($base)) {
            @mkdir($base, 0755, true);
        }

        return $filename ? (rtrim($base, '/\\') . DIRECTORY_SEPARATOR . ltrim($filename, '/\\')) : $base;
    }

    /**
     * Get the configured or auto-generated Station / POS Terminal code for this device.
     * Deprecated/Disabled: Returns empty string as this is a LIMS system.
     */
    public static function getStationCode(): string
    {
        return '';
    }

    /**
     * Save a custom Station / POS Terminal code on this device.
     */
    public static function setStationCode(string $code): bool
    {
        $clean = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code));
        if (empty($clean)) {
            return false;
        }

        $path = self::getStoragePath('station_code.txt');
        return @file_put_contents($path, $clean) !== false;
    }

    /**
     * Generates a short, readable station code based on computer name / identity.
     * E.g. 'P1', 'P2', 'P01' etc.
     */
    protected static function generateMachineStationCode(): string
    {
        $hostname = getenv('COMPUTERNAME') ?: (gethostname() ?: php_uname('n'));

        // If the hostname ends with a digit (e.g. POS1, CASHIER2, DESKTOP-3), use that digit
        if (preg_match('/(?:pos|cashier|terminal|desk|station)?[-_]?(\d+)$/i', $hostname, $m)) {
            return 'P' . intval($m[1]);
        }

        // Otherwise generate a stable 2-character hex suffix from the machine identity
        $hash = strtoupper(substr(md5($hostname . php_uname('m')), 0, 2));
        return 'P' . $hash;
    }
}
