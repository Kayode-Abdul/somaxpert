<?php

namespace App\Support;

class ServiceType
{
    public const LAB = 'lab';
    public const IMAGING = 'imaging';
    public const ECG = 'ecg';

    public const ALL = [self::LAB, self::IMAGING, self::ECG];

    public static function normalize(?string $value): string
    {
        $value = strtolower(trim((string) $value));

        return in_array($value, self::ALL, true) ? $value : self::LAB;
    }

    public static function inferFromLabels(?string $department, ?string $testName = null, ?string $appointmentType = null): string
    {
        $haystack = strtolower(trim(implode(' ', array_filter([$department, $testName, $appointmentType]))));

        if ($haystack === '') {
            return self::LAB;
        }

        if (preg_match('/\b(ecg|ekg|cardio|holter|stress test)\b/', $haystack)) {
            return self::ECG;
        }

        if (preg_match('/\b(x-?ray|radiolog|ultrasound|sonograph|ct\b|mri|scan|imaging|mammogra|fluoroscop)\b/', $haystack)) {
            return self::IMAGING;
        }

        return self::LAB;
    }

    public static function modalityFor(string $serviceType, ?string $department = null, ?string $appointmentType = null): ?string
    {
        $serviceType = self::normalize($serviceType);
        $haystack = strtolower(trim(implode(' ', array_filter([$department, $appointmentType]))));

        if ($serviceType === self::ECG) {
            return 'ECG';
        }

        if ($serviceType !== self::IMAGING) {
            return null;
        }

        return match (true) {
            str_contains($haystack, 'mri') => 'MRI',
            str_contains($haystack, 'ct') => 'CT',
            str_contains($haystack, 'ultrasound') || str_contains($haystack, 'scan') => 'US',
            str_contains($haystack, 'mammo') => 'MG',
            default => 'XR',
        };
    }

    public static function label(string $serviceType): string
    {
        return match (self::normalize($serviceType)) {
            self::IMAGING => 'Imaging',
            self::ECG => 'ECG',
            default => 'Laboratory',
        };
    }
}
