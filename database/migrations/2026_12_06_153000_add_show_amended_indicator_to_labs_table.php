<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('labs', function (Blueprint $table) {
            if (!Schema::hasColumn('labs', 'show_amended_indicator')) {
                // Default true preserves current high-lab report behaviour; low labs can opt out.
                $table->boolean('show_amended_indicator')->default(true)->after('qc_block_verify_on_fail');
            }
        });
    }

    public function down(): void
    {
        Schema::table('labs', function (Blueprint $table) {
            if (Schema::hasColumn('labs', 'show_amended_indicator')) {
                $table->dropColumn('show_amended_indicator');
            }
        });
    }
};
