<?php

use App\Models\User;
use App\Support\LabPermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Ensure lab-admin seats have the full permission set in DB so desktop sync
 * and older frontends (that only read permissions[]) still show catalog links.
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('users')) {
            return;
        }

        User::withoutGlobalScopes()
            ->orderBy('id')
            ->chunkById(100, function ($users) {
                foreach ($users as $user) {
                    if ($user->is_super_admin) {
                        continue;
                    }

                    if (!LabPermissions::isLabAdminRole((string) $user->role)) {
                        continue;
                    }

                    $user->permissions = LabPermissions::allIds();
                    $user->saveQuietly();
                }
            });
    }

    public function down(): void
    {
        // Irreversible data backfill.
    }
};
