<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // SQLite (desktop) is picky about adding constrained FKs on alter —
        // use a plain nullable column there; MySQL/cloud keeps the FK.
        $driver = Schema::getConnection()->getDriverName();

        Schema::table('test_results', function (Blueprint $table) use ($driver) {
            if (Schema::hasColumn('test_results', 'entered_by')) {
                return;
            }

            if ($driver === 'sqlite') {
                $table->unsignedBigInteger('entered_by')->nullable()->index();
            } else {
                $table->foreignId('entered_by')->nullable()->after('verified_by')->constrained('users')->nullOnDelete();
            }
        });

        Schema::table('labs', function (Blueprint $table) {
            if (!Schema::hasColumn('labs', 'signatory_rules')) {
                $table->json('signatory_rules')->nullable();
            }
        });
    }

    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        Schema::table('test_results', function (Blueprint $table) use ($driver) {
            if (!Schema::hasColumn('test_results', 'entered_by')) {
                return;
            }

            if ($driver === 'sqlite') {
                $table->dropColumn('entered_by');
            } else {
                $table->dropConstrainedForeignId('entered_by');
            }
        });

        Schema::table('labs', function (Blueprint $table) {
            if (Schema::hasColumn('labs', 'signatory_rules')) {
                $table->dropColumn('signatory_rules');
            }
        });
    }
};
