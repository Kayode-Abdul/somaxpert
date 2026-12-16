<?php

namespace Tests\Feature;

use App\Models\CriticalAlert;
use App\Models\Lab;
use App\Models\Patient;
use App\Models\Test as LabTest;
use App\Models\TestCategory;
use App\Models\TestOrder;
use App\Models\TestResult;
use App\Models\User;
use App\Policies\TestResultPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ResultsQcInstrumentPermissionTest extends TestCase
{
    use RefreshDatabase;

    private function createActiveLab(string $slug = 'apex-lab-qc'): Lab
    {
        return Lab::create([
            'name' => 'Apex Lab',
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

    private function createCriticalAlert(Lab $lab, User $orderedBy): CriticalAlert
    {
        $category = TestCategory::create([
            'lab_id' => $lab->id,
            'name' => 'Chemistry',
            'is_active' => true,
        ]);

        $test = LabTest::create([
            'lab_id' => $lab->id,
            'test_code' => 'K+' . $lab->id,
            'test_name' => 'Potassium',
            'category_id' => $category->id,
            'price_walk_in' => 1000,
            'price_hmo' => 1000,
            'price_doctor_referred' => 1000,
            'turnaround_time' => 24,
            'is_active' => true,
        ]);

        $patient = Patient::create([
            'lab_id' => $lab->id,
            'patient_id' => 'P-QC-' . $lab->id,
            'first_name' => 'Ada',
            'last_name' => 'Patient',
            'sex' => 'Female',
            'patient_type' => 'walk-in',
            'is_active' => true,
        ]);

        $order = TestOrder::create([
            'lab_id' => $lab->id,
            'order_number' => 'ORD-QC-' . $lab->id . '-' . uniqid(),
            'patient_id' => $patient->id,
            'test_id' => $test->id,
            'ordered_by' => $orderedBy->id,
            'ordered_at' => now(),
            'status' => 'processing',
            'price' => 1000,
            'amount_paid' => 1000,
        ]);

        $result = TestResult::create([
            'lab_id' => $lab->id,
            'test_order_id' => $order->id,
            'result_value' => '7.2',
            'is_critical' => true,
            'entered_by' => $orderedBy->id,
        ]);

        return CriticalAlert::create([
            'lab_id' => $lab->id,
            'test_result_id' => $result->id,
            'test_name' => 'Potassium',
            'analyte' => 'K+',
            'result_value' => '7.2',
            'flag' => 'H',
            'detected_at' => now(),
            'detected_by' => $orderedBy->id,
        ]);
    }

    #[Test]
    public function tech_without_qc_permission_cannot_open_qc_page(): void
    {
        $lab = $this->createActiveLab('qc-deny');
        $user = $this->createUser($lab, 'lab_tech');

        $this->actingAs($user)
            ->get(route('qc.index'))
            ->assertForbidden();
    }

    #[Test]
    public function user_with_qc_enter_can_open_qc_page(): void
    {
        $lab = $this->createActiveLab('qc-allow');
        $user = $this->createUser($lab, 'lab_tech', ['qc.enter']);

        $this->actingAs($user)
            ->get(route('qc.index'))
            ->assertOk();
    }

    #[Test]
    public function tech_without_instrument_permission_cannot_open_inbox(): void
    {
        $lab = $this->createActiveLab('inst-deny');
        $user = $this->createUser($lab, 'lab_tech');

        $this->actingAs($user)
            ->get(route('instruments.inbox'))
            ->assertForbidden();
    }

    #[Test]
    public function user_with_instruments_inbox_can_open_inbox(): void
    {
        $lab = $this->createActiveLab('inst-allow');
        $user = $this->createUser($lab, 'lab_tech', ['instruments.inbox']);

        $this->actingAs($user)
            ->get(route('instruments.inbox'))
            ->assertOk();
    }

    #[Test]
    public function tech_without_critical_ack_permission_cannot_acknowledge_alert(): void
    {
        $lab = $this->createActiveLab('crit-deny');
        $user = $this->createUser($lab, 'lab_tech');
        $alert = $this->createCriticalAlert($lab, $user);

        $this->actingAs($user)
            ->post(route('critical-alerts.acknowledge', $alert), [
                'notified_to' => 'Dr. Smith',
                'ack_note' => 'Called ward',
            ])
            ->assertForbidden();
    }

    #[Test]
    public function user_with_critical_ack_permission_can_acknowledge_alert(): void
    {
        $lab = $this->createActiveLab('crit-allow');
        $user = $this->createUser($lab, 'lab_tech', ['results.critical.ack']);
        $alert = $this->createCriticalAlert($lab, $user);

        $this->actingAs($user)
            ->from('/dashboard')
            ->post(route('critical-alerts.acknowledge', $alert), [
                'notified_to' => 'Dr. Smith',
                'ack_note' => 'Called ward',
            ])
            ->assertRedirect();

        $fresh = $alert->fresh();
        $this->assertNotNull($fresh->acknowledged_at);
        $this->assertSame($user->id, $fresh->acknowledged_by);
    }

    #[Test]
    public function result_update_policy_requires_explicit_result_permissions(): void
    {
        $lab = $this->createActiveLab('policy-lab');
        $clerk = $this->createUser($lab, 'receptionist');
        $editor = $this->createUser($lab, 'lab_tech', ['results.enter']);
        $verifier = $this->createUser($lab, 'pathologist', ['results.verify']);
        $labAdmin = $this->createUser($lab, 'admin');
        $result = new TestResult(['lab_id' => $lab->id]);
        $policy = new TestResultPolicy();

        $this->assertFalse($policy->update($clerk, $result));
        $this->assertTrue($policy->update($editor, $result));
        $this->assertFalse($policy->verify($clerk, $result));
        $this->assertTrue($policy->verify($verifier, $result));
        $this->assertTrue($policy->update($labAdmin, $result));
        $this->assertTrue($policy->verify($labAdmin, $result));
    }
}
