<?php

namespace Tests\Feature;

use App\Casts\LabEncrypted;
use App\Models\AccessKey;
use App\Models\DiagnosticStudy;
use App\Models\Lab;
use App\Models\Patient;
use App\Models\Role;
use App\Models\Test as LabTest;
use App\Models\TestCategory;
use App\Models\TestOrder;
use App\Models\User;
use App\Support\HtmlSanitizer;
use App\Support\LabMediaPath;
use App\Support\SyncSchema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DesktopReadinessAndSyncSecurityTest extends TestCase
{
    use RefreshDatabase;

    private function createLab(string $name, string $slug, bool $expired = false): Lab
    {
        return Lab::create([
            'name' => $name,
            'slug' => $slug,
            'email' => "{$slug}@example.com",
            'is_active' => true,
            'subscription_status' => $expired ? 'expired' : 'active',
            'expires_at' => $expired ? now()->subDays(5) : now()->addDays(30),
        ]);
    }

    #[Test]
    public function expired_first_lab_does_not_block_other_tenants_on_shared_host(): void
    {
        $expiredLab = $this->createLab('Expired Lab', 'expired-lab', expired: true);
        $activeLab = $this->createLab('Active Lab', 'active-lab', expired: false);

        $activeAdmin = User::factory()->create([
            'lab_id' => $activeLab->id,
            'role' => 'admin',
        ]);

        // Ensure cloud mode (not desktop)
        putenv('NATIVEPHP_RUNNING');
        config(['nativephp-internal.running' => false]);

        $this->actingAs($activeAdmin)
            ->get(route('patients.index'))
            ->assertOk();

        // Expired lab user is still redirected by LabSubscriptionMiddleware
        $expiredAdmin = User::factory()->create([
            'lab_id' => $expiredLab->id,
            'role' => 'admin',
        ]);

        $this->actingAs($expiredAdmin)
            ->get(route('patients.index'))
            ->assertRedirect(route('subscription.show'));
    }

    #[Test]
    public function sync_run_skips_safely_on_cloud_server(): void
    {
        putenv('NATIVEPHP_RUNNING');
        config(['nativephp-internal.running' => false]);

        $exitCode = Artisan::call('sync:run');
        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('desktop-only', Artisan::output());
    }

    #[Test]
    public function non_admin_sync_token_cannot_escalate_privileges_or_modify_other_users(): void
    {
        $lab = $this->createLab('Clinic A', 'clinic-a');

        $tech = User::factory()->create([
            'lab_id' => $lab->id,
            'role' => 'lab_tech',
            'permissions' => ['dashboard.view', 'patients.view'],
        ]);

        $other = User::factory()->create([
            'lab_id' => $lab->id,
            'role' => 'lab_tech',
            'permissions' => ['dashboard.view'],
        ]);

        Sanctum::actingAs($tech);

        $future = now()->addMinutes(5)->toDateTimeString();

        $response = $this->postJson('/api/sync/push', [
            'sync_data' => [
                'users' => [
                    [
                        'sync_id' => $tech->sync_id,
                        'first_name' => 'UpdatedSelf',
                        'role' => 'admin',
                        'permissions' => ['staff.manage', 'accounting.view'],
                        'is_super_admin' => true,
                        'last_modified_at' => $future,
                    ],
                    [
                        'sync_id' => $other->sync_id,
                        'first_name' => 'HackedOther',
                        'role' => 'admin',
                        'last_modified_at' => $future,
                    ],
                    [
                        'sync_id' => (string) Str::uuid(),
                        'email' => 'backdoor@example.com',
                        'first_name' => 'Backdoor',
                        'password' => bcrypt('secret123'),
                        'role' => 'admin',
                        'last_modified_at' => $future,
                    ],
                ],
                'roles' => [
                    [
                        'sync_id' => (string) Str::uuid(),
                        'name' => 'SneakyAdmin',
                        'permissions' => ['staff.manage'],
                        'last_modified_at' => $future,
                    ],
                ],
            ],
        ]);

        $response->assertOk()->assertJsonPath('status', 'success');

        $tech->refresh();
        $other->refresh();

        $this->assertSame('UpdatedSelf', $tech->first_name);
        $this->assertSame('lab_tech', $tech->role);
        $this->assertFalse($tech->is_super_admin);
        $this->assertNotContains('staff.manage', $tech->permissions ?? []);

        $this->assertNotSame('HackedOther', $other->first_name);
        $this->assertSame('lab_tech', $other->role);

        $this->assertDatabaseMissing('users', ['email' => 'backdoor@example.com']);
        $this->assertDatabaseMissing('roles', ['name' => 'SneakyAdmin']);
    }

    #[Test]
    public function access_key_activation_cannot_be_redeemed_twice(): void
    {
        $lab = $this->createLab('Activation Lab', 'activation-lab');
        $creator = User::factory()->create(['lab_id' => $lab->id, 'role' => 'admin']);
        $key = AccessKey::create([
            'key' => 'SOMA-TEST-KEY-1234',
            'duration_days' => 30,
            'is_activated' => false,
            'created_by' => $creator->id,
        ]);

        $this->postJson('/api/sync/activate', [
            'access_key' => $key->key,
            'lab_sync_id' => $lab->sync_id,
        ])->assertOk()->assertJsonPath('status', 'success');

        $this->postJson('/api/sync/activate', [
            'access_key' => $key->key,
            'lab_sync_id' => $lab->sync_id,
        ])->assertStatus(422);
    }

    #[Test]
    public function sync_schema_includes_new_modules_and_appointment_resource_fk(): void
    {
        $this->assertSame('diagnostic_resources', SyncSchema::FOREIGN_KEY_MAP['appointments']['resource_id'] ?? null);

        foreach (['roles', 'critical_alerts', 'test_result_revisions', 'instruments', 'qc_materials', 'qc_lots', 'qc_runs', 'qc_results', 'instrument_test_maps'] as $table) {
            $this->assertContains($table, SyncSchema::TABLES);
        }

        $lab = $this->createLab('Media Lab', 'media-lab');
        $this->assertTrue(LabMediaPath::isAllowedForLab("diagnostic_studies/lab_{$lab->id}/10/scan.pdf", $lab));
        $this->assertFalse(LabMediaPath::isAllowedForLab('diagnostic_studies/lab_99999/10/scan.pdf', $lab));
    }

    #[Test]
    public function diagnostic_study_file_upload_blocks_html_and_svg_and_forces_safe_disposition(): void
    {
        Storage::fake('public');

        $lab = $this->createLab('Imaging Lab', 'imaging-lab');
        $admin = User::factory()->create(['lab_id' => $lab->id, 'role' => 'admin']);
        $patient = Patient::create([
            'lab_id' => $lab->id,
            'patient_type' => 'walk-in',
            'first_name' => 'Jane',
            'last_name' => 'Doe',
        ]);
        $category = TestCategory::create([
            'lab_id' => $lab->id,
            'name' => 'Radiology',
        ]);
        $test = LabTest::create([
            'lab_id' => $lab->id,
            'category_id' => $category->id,
            'test_code' => 'XR-CHEST',
            'test_name' => 'Chest X-Ray',
            'price' => 5000,
        ]);
        $order = TestOrder::create([
            'lab_id' => $lab->id,
            'order_number' => 'ORD-001/26',
            'patient_id' => $patient->id,
            'test_id' => $test->id,
            'ordered_by' => $admin->id,
            'ordered_at' => now(),
            'price' => 5000,
            'status' => 'pending',
        ]);
        $study = DiagnosticStudy::create([
            'lab_id' => $lab->id,
            'patient_id' => $patient->id,
            'test_order_id' => $order->id,
            'accession_number' => 'ACC-001',
            'service_type' => 'imaging',
            'modality' => 'XR',
            'status' => 'scheduled',
        ]);

        $this->actingAs($admin)
            ->post(route('diagnostic-studies.files.store', $study), [
                'file' => UploadedFile::fake()->create('evil.html', 1, 'text/html'),
            ])
            ->assertSessionHasErrors('file');

        $this->actingAs($admin)
            ->post(route('diagnostic-studies.files.store', $study), [
                'file' => UploadedFile::fake()->create('evil.svg', 1, 'image/svg+xml'),
            ])
            ->assertSessionHasErrors('file');

        // Plain text CSV is allowed for ECG/data, but MUST be served as attachment (never inline)
        $this->actingAs($admin)
            ->post(route('diagnostic-studies.files.store', $study), [
                'file' => UploadedFile::fake()->createWithContent('trace.txt', 'ECG sample data'),
            ])
            ->assertRedirect();

        $file = $study->files()->firstOrFail();
        $res = $this->actingAs($admin)
            ->get(route('diagnostic-studies.files.view', [$study, $file]));

        $res->assertOk();
        $this->assertStringStartsWith('attachment;', (string) $res->headers->get('Content-Disposition'));
    }

    #[Test]
    public function html_sanitizer_strips_xss_vectors_and_keeps_safe_markup(): void
    {
        $dirty = '<p><strong>Result:</strong> Normal</p><script>alert(1)</script><img src="javascript:alert(2)" onerror="alert(3)"><a href="vbscript:msgbox(1)">Bad</a>';
        $clean = HtmlSanitizer::clean($dirty);

        $this->assertStringContainsString('<strong>Result:</strong>', $clean);
        $this->assertStringNotContainsString('<script', $clean);
        $this->assertStringNotContainsString('onerror', $clean);
        $this->assertStringNotContainsString('javascript:', $clean);
        $this->assertStringNotContainsString('vbscript:', $clean);
    }

    #[Test]
    public function patient_blind_indexes_enable_encrypted_phone_search_and_uniqueness(): void
    {
        $lab = $this->createLab('Search Lab', 'search-lab');
        $admin = User::factory()->create(['lab_id' => $lab->id, 'role' => 'admin']);

        $this->actingAs($admin);

        $patient = Patient::create([
            'lab_id' => $lab->id,
            'patient_type' => 'walk-in',
            'first_name' => 'Ada',
            'last_name' => 'Okafor',
            'phone' => '08099887766',
            'email' => 'ada@example.com',
            'is_active' => true,
        ]);

        $this->assertSame(LabEncrypted::blindIndex('08099887766', $lab->id), $patient->phone_hash);
        $this->assertSame(LabEncrypted::blindIndex('ada@example.com', $lab->id), $patient->email_hash);

        // Search by encrypted phone succeeds via blind index
        $this->getJson(route('patients.search', ['q' => '08099887766']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $patient->id);

        // Duplicate phone in same lab is rejected cleanly
        $this->post(route('patients.store'), [
            'patient_type' => 'walk-in',
            'first_name' => 'Duplicate',
            'phone' => '08099887766',
        ])->assertSessionHasErrors('phone');
    }

    #[Test]
    public function first_time_desktop_login_allows_lab_admin_role_variants_and_blocks_non_admins(): void
    {
        putenv('NATIVEPHP_RUNNING=true');
        config(['nativephp-internal.running' => true]);

        try {
            $cloudLabSyncId = (string) Str::uuid();

            Http::fake([
                '*/api/sync/login' => Http::sequence()
                    ->push([
                        'status' => 'success',
                        'token' => 'test-token-1',
                        'lab' => [
                            'id' => 42,
                            'sync_id' => $cloudLabSyncId,
                            'name' => 'Prime Diagnostics',
                            'slug' => 'prime-diagnostics',
                            'email' => 'info@prime.test',
                            'is_active' => true,
                            'expires_at' => now()->addYear()->toDateTimeString(),
                        ],
                        'user' => [
                            'id' => 99,
                            'sync_id' => (string) Str::uuid(),
                            'lab_id' => 42,
                            'first_name' => 'Tech',
                            'last_name' => 'User',
                            'email' => 'tech@prime.test',
                            'role' => 'lab_tech',
                            'is_active' => true,
                        ],
                    ], 200)
                    ->push([
                        'status' => 'success',
                        'token' => 'test-token-2',
                        'lab' => [
                            'id' => 42,
                            'sync_id' => $cloudLabSyncId,
                            'name' => 'Prime Diagnostics',
                            'slug' => 'prime-diagnostics',
                            'email' => 'info@prime.test',
                            'is_active' => true,
                            'expires_at' => now()->addYear()->toDateTimeString(),
                        ],
                        'user' => [
                            'id' => 100,
                            'sync_id' => (string) Str::uuid(),
                            'lab_id' => 42,
                            'first_name' => 'Chief',
                            'last_name' => 'Admin',
                            'email' => 'admin@prime.test',
                            'role' => 'Lab Admin',
                            'is_active' => true,
                        ],
                    ], 200),
            ]);

            // 1. Non-admin is blocked on first device setup
            $this->post('/login', [
                'email' => 'tech@prime.test',
                'password' => 'secret123',
            ])->assertSessionHasErrors('email');

            $this->assertSame(0, User::count());

            // 2. Lab Admin with spaced role name "Lab Admin" succeeds and provisions local SQLite
            $this->post('/login', [
                'email' => 'admin@prime.test',
                'password' => 'secret123',
            ])->assertRedirect(route('dashboard', absolute: false));

            $localLab = Lab::where('sync_id', $cloudLabSyncId)->first();
            $this->assertNotNull($localLab);
            $this->assertTrue($localLab->isSignatureValid());
            $this->assertDatabaseHas('roles', ['lab_id' => $localLab->id, 'name' => 'Admin']);
            $this->assertAuthenticated();
        } finally {
            putenv('NATIVEPHP_RUNNING');
            config(['nativephp-internal.running' => false]);
            \App\Support\DesktopSecretStore::clearSyncToken();
        }
    }

    #[Test]
    public function maintenance_routes_hide_with_404_when_token_is_unset_weak_or_invalid(): void
    {
        putenv('NATIVEPHP_RUNNING');
        config(['nativephp-internal.running' => false]);

        // Unset token -> 404
        config(['services.maintenance_token' => '']);
        $this->get('/__migrate')->assertNotFound();
        $this->get('/__clear-cache')->assertNotFound();

        // Short/weak token (< 16 chars) -> 404 even if supplied
        config(['services.maintenance_token' => 'short-token']);
        $this->get('/__migrate?token=short-token')->assertNotFound();

        // Strong token set, wrong token -> 404
        $secret = 'soma-maint-secret-token-2026-abcdef';
        config(['services.maintenance_token' => $secret]);
        $this->get('/__migrate?token=wrong-token-value-1234')->assertNotFound();
        $this->get('/__clear-cache', ['X-Maintenance-Token' => 'wrong'])->assertNotFound();
    }

    #[Test]
    public function maintenance_routes_succeed_with_valid_token_and_set_no_store_headers(): void
    {
        putenv('NATIVEPHP_RUNNING');
        config(['nativephp-internal.running' => false]);

        $secret = 'soma-maint-secret-token-2026-abcdef';
        config(['services.maintenance_token' => $secret]);

        // Valid token via header -> 200 with no-store cache headers
        $res = $this->withHeaders(['X-Maintenance-Token' => $secret])
            ->getJson('/__clear-cache');
        $res->assertOk()
            ->assertJsonPath('status', 'ok');
        $this->assertStringContainsString('no-store', (string) $res->headers->get('Cache-Control'));

        // Valid token via query param -> 200 on /__migrate
        $this->getJson('/__migrate?token=' . $secret)
            ->assertOk()
            ->assertJsonPath('status', 'ok');
    }

    #[Test]
    public function sync_pull_respects_configured_sync_batch_size_ceiling(): void
    {
        $lab = $this->createLab('Batch Lab', 'batch-lab');
        $admin = User::factory()->create(['lab_id' => $lab->id, 'role' => 'admin']);
        Sanctum::actingAs($admin);

        config(['services.sync_batch_size' => 150]);

        $this->getJson('/api/sync/pull?table=labs&limit=900')
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('limit', 150);
    }

    #[Test]
    public function sync_status_does_not_treat_stale_starting_marker_as_actively_syncing(): void
    {
        $lab = $this->createLab('Status Lab', 'status-lab');
        $admin = User::factory()->create(['lab_id' => $lab->id, 'role' => 'admin']);
        $progressFile = storage_path('sync_progress.json');

        try {
            // Fresh starting marker (5 seconds ago) -> is_syncing = true (startup grace window)
            file_put_contents($progressFile, json_encode([
                'phase' => 'starting',
                'message' => 'Starting synchronization…',
                'percent' => 0,
                'updated_at' => now()->subSeconds(5)->toDateTimeString(),
            ]));

            $this->actingAs($admin)
                ->getJson(route('sync.status'))
                ->assertOk()
                ->assertJsonPath('is_syncing', true);

            // Stale starting marker (30 minutes ago) -> MUST return is_syncing = false (Carbon 3 signed diff check)
            file_put_contents($progressFile, json_encode([
                'phase' => 'starting',
                'message' => 'Starting synchronization…',
                'percent' => 0,
                'updated_at' => now()->subMinutes(30)->toDateTimeString(),
            ]));

            $this->actingAs($admin)
                ->getJson(route('sync.status'))
                ->assertOk()
                ->assertJsonPath('is_syncing', false);
        } finally {
            @unlink($progressFile);
        }
    }

    #[Test]
    public function desktop_secret_store_encrypts_sync_token_and_migrates_legacy_plaintext(): void
    {
        $tmpDir = storage_path('framework/testing_secret_store_' . Str::random(8));
        @mkdir($tmpDir, 0755, true);

        try {
            // Legacy plaintext token is transparently encrypted and removed
            file_put_contents($tmpDir . DIRECTORY_SEPARATOR . 'sync_token.txt', '123|plain-sanctum-token');

            $read = \App\Support\DesktopSecretStore::getSyncToken($tmpDir);
            $this->assertSame('123|plain-sanctum-token', $read);
            $this->assertFileDoesNotExist($tmpDir . DIRECTORY_SEPARATOR . 'sync_token.txt');
            $this->assertFileExists($tmpDir . DIRECTORY_SEPARATOR . 'sync_token.enc');

            $rawOnDisk = (string) file_get_contents($tmpDir . DIRECTORY_SEPARATOR . 'sync_token.enc');
            $this->assertStringNotContainsString('plain-sanctum-token', $rawOnDisk);
            $this->assertSame('123|plain-sanctum-token', \App\Support\DesktopSecretStore::getSyncToken($tmpDir));
        } finally {
            \App\Support\DesktopSecretStore::clearSyncToken($tmpDir);
            @rmdir($tmpDir);
        }
    }

    #[Test]
    public function ed25519_license_signature_blocks_sqlite_expiry_tampering_and_never_auto_resigns(): void
    {
        $keypair = sodium_crypto_sign_keypair();
        config([
            'services.license.private_key' => base64_encode(sodium_crypto_sign_secretkey($keypair)),
            'services.license.public_key' => base64_encode(sodium_crypto_sign_publickey($keypair)),
            'services.license.require_asymmetric' => true,
        ]);

        $lab = $this->createLab('Signed Lab', 'signed-lab', expired: false);
        $sig = \App\Support\LicenseSigner::signCloudEd25519($lab);
        $this->assertNotNull($sig);
        $this->assertStringStartsWith('ed25519:', $sig);

        \Illuminate\Support\Facades\DB::table('labs')->where('id', $lab->id)->update(['license_signature' => $sig]);
        $lab->refresh();

        putenv('NATIVEPHP_RUNNING=true');
        config(['nativephp-internal.running' => true]);

        try {
            $this->assertTrue($lab->isSignatureValid());
            $this->assertFalse($lab->isExpired());

            // Simulate someone editing database.sqlite directly to extend expires_at to 2099
            \Illuminate\Support\Facades\DB::table('labs')->where('id', $lab->id)->update([
                'expires_at' => '2099-12-31 23:59:59',
            ]);
            $lab->refresh();
            $this->assertFalse($lab->isSignatureValid());
            $this->assertTrue($lab->isExpired());

            // Simulate someone clearing license_signature to NULL (previously auto-re-signed!)
            \Illuminate\Support\Facades\DB::table('labs')->where('id', $lab->id)->update([
                'license_signature' => null,
            ]);
            $lab->refresh();
            $this->assertFalse($lab->isSignatureValid());
            $this->assertNull($lab->fresh()->license_signature);
            $this->assertTrue($lab->isExpired());
        } finally {
            putenv('NATIVEPHP_RUNNING');
            config(['nativephp-internal.running' => false]);
        }
    }

    #[Test]
    public function tamper_lock_survives_deleting_system_lock_file(): void
    {
        $lockFile = storage_path('framework/system.lock');
        try {
            $svc = new \App\Services\LedgerVerificationService();
            $svc->lockSystem('Test tamper lock');
            $this->assertTrue(\App\Services\LedgerVerificationService::isSystemLocked());

            // Delete the file on disk — DB-backed lock must still hold and recreate the file
            @unlink($lockFile);
            $this->assertTrue(\App\Services\LedgerVerificationService::isSystemLocked());
            $this->assertSame('Test tamper lock', \App\Services\LedgerVerificationService::getLockReason());
        } finally {
            @unlink($lockFile);
            \Illuminate\Support\Facades\DB::table('system_settings')->where('key', 'system_tamper_lock')->delete();
        }
    }

    #[Test]
    public function resolve_sync_url_repairs_missing_tld_typo_and_rejects_unresolvable_hosts(): void
    {
        config(['services.sync_live_server_url' => 'https://somaxpert.com/api/sync']);

        $typoLab = new Lab(['sync_url' => 'https://somaxpert/api/sync']);
        $this->assertSame('https://somaxpert.com/api/sync', \App\Support\DesktopRuntime::resolveSyncUrl($typoLab));

        $badHostLab = new Lab(['sync_url' => 'https://notadomain/api/sync']);
        $this->assertSame('https://somaxpert.com/api/sync', \App\Support\DesktopRuntime::resolveSyncUrl($badHostLab));

        $customLab = new Lab(['sync_url' => 'https://custom.somaxpert.com/api/sync/']);
        $this->assertSame('https://custom.somaxpert.com/api/sync', \App\Support\DesktopRuntime::resolveSyncUrl($customLab));

        $localLab = new Lab(['sync_url' => 'http://127.0.0.1:8000/api/sync']);
        $this->assertSame('http://127.0.0.1:8000/api/sync', \App\Support\DesktopRuntime::resolveSyncUrl($localLab));
    }
}

