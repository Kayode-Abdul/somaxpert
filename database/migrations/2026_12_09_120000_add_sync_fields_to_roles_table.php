<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('roles')) {
            return;
        }

        Schema::table('roles', function (Blueprint $table) {
            if (!Schema::hasColumn('roles', 'sync_id')) {
                $table->string('sync_id')->nullable()->index()->after('id');
            }
            if (!Schema::hasColumn('roles', 'is_synced')) {
                $table->boolean('is_synced')->default(false)->after('sync_id');
            }
            if (!Schema::hasColumn('roles', 'last_modified_at')) {
                $table->timestamp('last_modified_at')->nullable()->after('is_synced');
            }
            if (!Schema::hasColumn('roles', 'deleted_at')) {
                $table->softDeletes();
            }
        });

        DB::table('roles')->whereNull('sync_id')->orderBy('id')->chunkById(500, function ($rows) {
            foreach ($rows as $row) {
                DB::table('roles')->where('id', $row->id)->update([
                    'sync_id' => Str::uuid()->toString(),
                    'is_synced' => true,
                    'last_modified_at' => $row->updated_at ?? now(),
                ]);
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('roles')) {
            return;
        }

        Schema::table('roles', function (Blueprint $table) {
            foreach (['deleted_at', 'last_modified_at', 'is_synced', 'sync_id'] as $col) {
                if (Schema::hasColumn('roles', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};

