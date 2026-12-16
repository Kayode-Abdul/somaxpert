<?php

use App\Casts\LabEncrypted;
use App\Models\Patient;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('patients')) {
            return;
        }

        Schema::table('patients', function (Blueprint $table) {
            if (!Schema::hasColumn('patients', 'phone_hash')) {
                $table->string('phone_hash', 64)->nullable()->after('phone');
                $table->index(['lab_id', 'phone_hash'], 'patients_lab_phone_hash_idx');
            }
            if (!Schema::hasColumn('patients', 'email_hash')) {
                $table->string('email_hash', 64)->nullable()->after('email');
                $table->index(['lab_id', 'email_hash'], 'patients_lab_email_hash_idx');
            }
        });

        // Backfill existing patients without touching is_synced / updated_at
        Patient::withoutGlobalScopes()
            ->withTrashed()
            ->select(['id', 'lab_id', 'phone', 'email', 'phone_hash', 'email_hash'])
            ->where(function ($q) {
                $q->where(function ($inner) {
                    $inner->whereNotNull('phone')->whereNull('phone_hash');
                })->orWhere(function ($inner) {
                    $inner->whereNotNull('email')->whereNull('email_hash');
                });
            })
            ->orderBy('id')
            ->chunkById(500, function ($patients) {
                foreach ($patients as $patient) {
                    $labId = $patient->lab_id !== null ? (int) $patient->lab_id : null;
                    $updates = [];

                    if ($patient->phone_hash === null && !empty($patient->phone)) {
                        $updates['phone_hash'] = LabEncrypted::blindIndex((string) $patient->phone, $labId);
                    }
                    if ($patient->email_hash === null && !empty($patient->email)) {
                        $updates['email_hash'] = LabEncrypted::blindIndex((string) $patient->email, $labId);
                    }

                    if (!empty($updates)) {
                        DB::table('patients')->where('id', $patient->id)->update($updates);
                    }
                }
            });
    }

    public function down(): void
    {
        if (!Schema::hasTable('patients')) {
            return;
        }

        Schema::table('patients', function (Blueprint $table) {
            if (Schema::hasColumn('patients', 'phone_hash')) {
                $table->dropIndex('patients_lab_phone_hash_idx');
                $table->dropColumn('phone_hash');
            }
            if (Schema::hasColumn('patients', 'email_hash')) {
                $table->dropIndex('patients_lab_email_hash_idx');
                $table->dropColumn('email_hash');
            }
        });
    }
};

