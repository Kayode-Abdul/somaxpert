<?php

use App\Models\Lab;
use App\Models\User;
use App\Support\LabPermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Ensure every lab has a default Admin role (all permissions), and that
 * existing lab-admin users are bound to it with full privileges.
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('labs') || !Schema::hasTable('roles') || !Schema::hasTable('users')) {
            return;
        }

        Lab::withoutGlobalScopes()
            ->orderBy('id')
            ->chunkById(50, function ($labs) {
                foreach ($labs as $lab) {
                    LabPermissions::ensureAdminRoleTemplate($lab);
                }
            });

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

                    $user->forceFill([
                        'role' => LabPermissions::DEFAULT_ADMIN_ROLE,
                        'permissions' => LabPermissions::allIds(),
                        'is_active' => true,
                    ])->saveQuietly();
                }
            });
    }

    public function down(): void
    {
        // Irreversible data backfill.
    }
};
