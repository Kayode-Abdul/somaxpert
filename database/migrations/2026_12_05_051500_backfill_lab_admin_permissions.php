<?php

use App\Models\User;
use App\Support\LabPermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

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
                    if (!LabPermissions::isLabAdminRole((string) $user->role)) {
                        continue;
                    }

                    $user->permissions = LabPermissions::allIds();
                    $user->save();
                }
            });
    }

    public function down(): void
    {
        // Irreversible data backfill.
    }
};
