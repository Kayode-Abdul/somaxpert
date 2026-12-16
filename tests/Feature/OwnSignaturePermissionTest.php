<?php

namespace Tests\Feature;

use App\Models\Lab;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class OwnSignaturePermissionTest extends TestCase
{
    use RefreshDatabase;

    private function createActiveLab(string $slug = 'sig-lab'): Lab
    {
        return Lab::create([
            'name' => 'Signature Lab',
            'slug' => $slug,
            'email' => $slug . '@example.com',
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
    public function staff_without_signatory_permissions_cannot_update_own_signature(): void
    {
        Storage::fake('public');
        $lab = $this->createActiveLab('sig-deny-self');
        $user = $this->createUser($lab, 'receptionist');

        $this->actingAs($user)
            ->post(route('staff.update-signature', $user), [
                'signature' => UploadedFile::fake()->image('signature.png'),
            ])
            ->assertForbidden();
    }

    #[Test]
    public function verifier_can_update_own_signature(): void
    {
        Storage::fake('public');
        $lab = $this->createActiveLab('sig-allow-self');
        $user = $this->createUser($lab, 'pathologist', ['results.verify']);

        $this->actingAs($user)
            ->from('/dashboard')
            ->post(route('staff.update-signature', $user), [
                'signature' => UploadedFile::fake()->image('signature.png'),
            ])
            ->assertRedirect();

        $this->assertNotNull($user->fresh()->signature_path);
        Storage::disk('public')->assertExists($user->fresh()->signature_path);
    }

    #[Test]
    public function result_enterer_can_update_own_signature(): void
    {
        Storage::fake('public');
        $lab = $this->createActiveLab('sig-enterer');
        $user = $this->createUser($lab, 'lab_tech', ['results.enter']);

        $this->actingAs($user)
            ->from('/dashboard')
            ->post(route('staff.update-signature', $user), [
                'signature' => UploadedFile::fake()->image('signature.png'),
            ])
            ->assertRedirect();

        $this->assertNotNull($user->fresh()->signature_path);
    }

    #[Test]
    public function verifier_cannot_update_another_users_signature(): void
    {
        Storage::fake('public');
        $lab = $this->createActiveLab('sig-deny-other');
        $actor = $this->createUser($lab, 'pathologist', ['results.verify']);
        $target = $this->createUser($lab, 'lab_tech', ['results.enter']);

        $this->actingAs($actor)
            ->post(route('staff.update-signature', $target), [
                'signature' => UploadedFile::fake()->image('signature.png'),
            ])
            ->assertForbidden();
    }

    #[Test]
    public function staff_manager_can_update_another_users_signature(): void
    {
        Storage::fake('public');
        $lab = $this->createActiveLab('sig-manage-other');
        $actor = $this->createUser($lab, 'admin', ['staff.manage']);
        $target = $this->createUser($lab, 'lab_tech');

        $this->actingAs($actor)
            ->from('/dashboard')
            ->post(route('staff.update-signature', $target), [
                'signature' => UploadedFile::fake()->image('signature.png'),
            ])
            ->assertRedirect();

        $this->assertNotNull($target->fresh()->signature_path);
    }
}
