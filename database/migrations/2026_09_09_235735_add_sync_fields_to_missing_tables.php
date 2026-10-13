<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $tables = ['patient_wallet_transactions', 'culture_isolates', 'sensitivities'];
        
        foreach ($tables as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                if (!Schema::hasColumn($tableName, 'sync_id')) {
                    $table->string('sync_id')->nullable()->after('id');
                }
                if (!Schema::hasColumn($tableName, 'is_synced')) {
                    $table->boolean('is_synced')->default(false)->after('sync_id');
                }
                if (!Schema::hasColumn($tableName, 'last_modified_at')) {
                    $table->timestamp('last_modified_at')->nullable()->after('is_synced');
                }
            });
            
            // Populate sync_id for existing records
            \Illuminate\Support\Facades\DB::table($tableName)->whereNull('sync_id')->get()->each(function ($record) use ($tableName) {
                \Illuminate\Support\Facades\DB::table($tableName)->where('id', $record->id)->update([
                    'sync_id' => \Illuminate\Support\Str::uuid()->toString(),
                    'is_synced' => true,
                    'last_modified_at' => now(),
                ]);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $tables = ['patient_wallet_transactions', 'culture_isolates', 'sensitivities'];
        
        foreach ($tables as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropColumn(['sync_id', 'is_synced', 'last_modified_at']);
            });
        }
    }
};
