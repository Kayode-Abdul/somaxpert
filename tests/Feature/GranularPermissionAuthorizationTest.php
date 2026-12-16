<?php

namespace Tests\Feature;

use App\Models\Hospital;
use App\Models\Lab;
use App\Models\User;
use App\Support\LabPermissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class GranularPermissionAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private function createActiveLab(): Lab
    {
        return Lab::create([
            'name' => 'Apex Lab',
            'slug' => 'apex-lab',
            'email' => 'lab@example.com',
            'is_active' => true,
            'subscription_status' => 'active',
            'expires_at' => now()->addDays(30),
        ]);
    }

    private function createUser(Lab $lab, string $role, array $permissions = []): User
    {
        return User::factory()->create([
            'lab_id' => $lab->id,
            'role' => $role,
            'permissions' => $permissions,
        ]);
    }

    #[Test]
    public function non_admin_role_does_not_implicitly_grant_arbitrary_permissions()
    {
        $lab = $this->createActiveLab();
        $tech = $this->createUser($lab, 'lab_tech');

        $this->assertFalse($tech->hasPermission('catalog.manage'));
        $this->assertFalse($tech->hasPermission('referrals.manage'));
        $this->assertFalse($tech->hasPermission('orders.edit_patient'));
    }

    #[Test]
    public function lab_admin_has_full_access_even_with_empty_permissions_array()
    {
        $lab = $this->createActiveLab();
        $admin = $this->createUser($lab, 'lab_admin');

        $this->assertTrue($admin->hasPermission('catalog.manage'));
        $this->assertTrue($admin->hasPermission('referrals.manage'));
        $this->assertTrue($admin->hasPermission('dashboard.view'));
    }

    #[Test]
    public function lab_admin_can_open_test_catalog_without_explicit_permission_rows()
    {
        $lab = $this->createActiveLab();
        $user = $this->createUser($lab, 'lab_admin');

        $this->actingAs($user)
            ->get(route('tests.index'))
            ->assertOk();
    }

    #[Test]
    public function tech_without_catalog_permission_cannot_open_test_catalog()
    {
        $lab = $this->createActiveLab();
        $user = $this->createUser($lab, 'lab_tech');

        $this->actingAs($user)
            ->get(route('tests.index'))
            ->assertForbidden();
    }

    #[Test]
    public function tech_with_catalog_permission_can_open_test_catalog()
    {
        $lab = $this->createActiveLab();
        $user = $this->createUser($lab, 'lab_tech', ['catalog.manage']);

        $this->actingAs($user)
            ->get(route('tests.index'))
            ->assertOk();
    }

    #[Test]
    public function tech_without_referrals_permission_cannot_toggle_hospital_block()
    {
        $lab = $this->createActiveLab();
        $user = $this->createUser($lab, 'lab_tech');
        $hospital = Hospital::create([
            'lab_id' => $lab->id,
            'name' => 'City Hospital',
            'receipt_blocked' => false,
        ]);

        $this->actingAs($user)
            ->post(route('hospitals.toggle-receipt-block', $hospital))
            ->assertForbidden();
    }

    #[Test]
    public function lab_admin_can_toggle_hospital_block_without_explicit_permission_rows()
    {
        $lab = $this->createActiveLab();
        $user = $this->createUser($lab, 'admin');
        $hospital = Hospital::create([
            'lab_id' => $lab->id,
            'name' => 'City Hospital',
            'receipt_blocked' => false,
        ]);

        $this->actingAs($user)
            ->post(route('hospitals.toggle-receipt-block', $hospital))
            ->assertRedirect();

        $this->assertTrue($hospital->fresh()->receipt_blocked);
    }

    #[Test]
    public function user_with_referrals_permission_can_toggle_hospital_block()
    {
        $lab = $this->createActiveLab();
        $user = $this->createUser($lab, 'lab_tech', ['referrals.manage']);
        $hospital = Hospital::create([
            'lab_id' => $lab->id,
            'name' => 'City Hospital',
            'receipt_blocked' => false,
        ]);

        $this->actingAs($user)
            ->post(route('hospitals.toggle-receipt-block', $hospital))
            ->assertRedirect();

        $this->assertTrue($hospital->fresh()->receipt_blocked);
    }

    #[Test]
    public function normalize_for_role_grants_all_permissions_to_lab_admin()
    {
        $normalized = LabPermissions::normalizeForRole('admin', [], true);

        $this->assertSame(LabPermissions::allIds(), $normalized);
    }

    #[Test]
    public function creating_a_lab_seeds_default_admin_role_with_all_permissions()
    {
        $lab = $this->createActiveLab();

        $role = \App\Models\Role::query()
            ->where('lab_id', $lab->id)
            ->where('name', LabPermissions::DEFAULT_ADMIN_ROLE)
            ->first();

        $this->assertNotNull($role);
        $this->assertSame(LabPermissions::allIds(), $role->permissions);
    }

    #[Test]
    public function lab_creator_is_bound_to_admin_role_with_full_permissions()
    {
        $lab = $this->createActiveLab();
        $user = \App\Models\User::factory()->create([
            'lab_id' => $lab->id,
            'role' => LabPermissions::DEFAULT_ADMIN_ROLE,
            'permissions' => [],
        ]);

        $this->assertTrue($user->fresh()->hasPermission('catalog.manage'));
        $this->assertTrue($user->fresh()->hasPermission('staff.manage'));
        $this->assertSame(LabPermissions::allIds(), $user->fresh()->permissions);
    }

    #[Test]
    public function normalize_for_role_adds_dashboard_view_for_new_staff()
    {
        $normalized = LabPermissions::normalizeForRole('lab_tech', ['orders.view'], true);

        $this->assertContains('dashboard.view', $normalized);
        $this->assertContains('orders.view', $normalized);
    }
}
