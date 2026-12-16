<?php

namespace App\Rules;

use App\Casts\LabEncrypted;
use App\Models\Patient;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Schema;

/**
 * Unique check for LabEncrypted patient columns (phone/email).
 * Uses indexed blind-hash columns (phone_hash / email_hash) for O(log n) lookup,
 * with a fallback scan ONLY over any legacy rows whose hash column is still null.
 */
class UniqueEncryptedPatientField implements ValidationRule
{
    public function __construct(
        protected string $field,
        protected int|string|null $ignorePatientId = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        $needle = strtolower(trim((string) $value));
        if ($needle === '') {
            return;
        }

        $labId = auth()->user()->lab_id ?? null;
        $labIdInt = $labId !== null ? (int) $labId : null;
        $hashColumn = in_array($this->field, ['phone', 'email'], true) ? $this->field . '_hash' : null;
        $hasHashColumn = $hashColumn !== null && Schema::hasColumn('patients', $hashColumn);

        if ($hasHashColumn) {
            $hash = LabEncrypted::blindIndex($needle, $labIdInt);
            if ($hash !== null) {
                $exists = Patient::query()
                    ->when($labIdInt !== null, fn ($q) => $q->where('lab_id', $labIdInt))
                    ->when($this->ignorePatientId !== null, fn ($q) => $q->where('id', '!=', $this->ignorePatientId))
                    ->where($hashColumn, $hash)
                    ->exists();

                if ($exists) {
                    $fail("This {$this->field} is already registered to another patient.");

                    return;
                }
            }
        }

        // Only scan legacy rows missing a blind index (0 rows once migrated/backfilled)
        $query = Patient::query()->select(['id', 'lab_id', $this->field]);
        if ($labIdInt !== null) {
            $query->where('lab_id', $labIdInt);
        }
        if ($this->ignorePatientId !== null) {
            $query->where('id', '!=', $this->ignorePatientId);
        }
        if ($hasHashColumn) {
            $query->whereNull($hashColumn)->whereNotNull($this->field);
        }

        foreach ($query->cursor() as $patient) {
            $existing = $patient->{$this->field};
            if ($existing === null || $existing === '') {
                continue;
            }

            if (strtolower(trim((string) $existing)) === $needle) {
                $fail("This {$this->field} is already registered to another patient.");

                return;
            }
        }
    }
}
