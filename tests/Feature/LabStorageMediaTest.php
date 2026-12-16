<?php

namespace Tests\Feature;

use App\Models\Lab;
use App\Models\User;
use App\Support\LabMediaPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class LabStorageMediaTest extends TestCase
{
    use RefreshDatabase;

    private function createLabWithHeader(): array
    {
        Storage::fake('public');

        $lab = Lab::create([
            'name' => 'Media Lab',
            'slug' => 'media-lab',
            'email' => 'media@example.com',
            'is_active' => true,
            'subscription_status' => 'active',
            'expires_at' => now()->addDays(30),
        ]);

        $path = 'lab/media-lab/headers/test-header.png';
        Storage::disk('public')->put($path, base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='
        ));

        $lab->forceFill(['header_image_path' => $path])->save();

        $user = User::factory()->create([
            'lab_id' => $lab->id,
            'role' => 'admin',
            'permissions' => ['lab.settings'],
        ]);

        return [$lab->fresh(), $user, $path];
    }

    #[Test]
    public function lab_user_can_fetch_own_header_image_from_storage_route(): void
    {
        [$lab, $user, $path] = $this->createLabWithHeader();

        // Storage::fake paths are not real files for is_file(); seed a real temp file path instead.
        $realRelative = $path;
        $realFull = storage_path('app/public/' . $realRelative);
        @mkdir(dirname($realFull), 0777, true);
        file_put_contents($realFull, base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='
        ));

        $this->actingAs($user)
            ->get('/storage/' . $realRelative)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');

        @unlink($realFull);
    }

    #[Test]
    public function foreign_lab_folder_is_forbidden_for_lab_user(): void
    {
        [, $user] = $this->createLabWithHeader();

        $this->assertTrue(
            LabMediaPath::isForbiddenCrossTenant('lab/other-lab/headers/x.png', $user->lab)
        );
        $this->assertFalse(
            LabMediaPath::isForbiddenCrossTenant('lab/media-lab/headers/x.png', $user->lab)
        );
    }

    #[Test]
    public function owned_branding_path_remains_allowed_after_slug_rename(): void
    {
        [$lab] = $this->createLabWithHeader();
        $lab->forceFill([
            'slug' => 'renamed-slug',
            'header_image_path' => 'lab/media-lab/headers/test-header.png',
        ])->save();

        $this->assertFalse(
            LabMediaPath::isForbiddenCrossTenant('lab/media-lab/headers/test-header.png', $lab->fresh())
        );
    }
}
