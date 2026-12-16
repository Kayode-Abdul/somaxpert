<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User;
use App\Models\Lab;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class SuperAdminSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // 1. Create Default Lab
        $lab = Lab::firstOrCreate(['slug' => 'main-lab'], [
            'name' => 'Main Diagnostics Lab',
            'email' => 'admin@mainlab.com',
            'is_active' => true,
            'expires_at' => now()->addYears(1),
        ]);

        // 2. Create Super Admin (is_super_admin is guarded from mass assignment)
        $super = User::firstOrCreate(['email' => 'super@admin.com'], [
            'first_name' => 'Super',
            'last_name' => 'Admin',
            'password' => Hash::make('password'),
            'role' => 'admin',
            'is_active' => true,
        ]);
        if (!$super->is_super_admin) {
            $super->forceFill(['is_super_admin' => true])->save();
        }

        // 3. Create Lab Admin with full lab privileges (default Admin role)
        $labAdmin = User::firstOrCreate(['email' => 'lab@admin.com'], [
            'first_name' => 'Lab',
            'last_name' => 'Admin',
            'password' => Hash::make('password'),
            'lab_id' => $lab->id,
            'role' => \App\Support\LabPermissions::DEFAULT_ADMIN_ROLE,
            'is_active' => true,
            'permissions' => \App\Support\LabPermissions::allIds(),
        ]);
        if ($labAdmin->wasRecentlyCreated === false) {
            $labAdmin->forceFill([
                'role' => \App\Support\LabPermissions::DEFAULT_ADMIN_ROLE,
                'permissions' => \App\Support\LabPermissions::allIds(),
                'is_active' => true,
            ])->save();
        }
        \App\Support\LabPermissions::ensureAdminRoleTemplate($lab);
    }
}
