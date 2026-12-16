<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\DiagnosticStudy;
use App\Models\Lab;
use App\Models\Patient;
use App\Models\Test;
use App\Models\TestHmoPrice;
use App\Models\TestHospitalPrice;
use App\Models\TestOrder;
use App\Support\ServiceType;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class AppointmentCheckInService
{
    /**
     * Convert a scheduled/confirmed appointment into a billed order line.
     * Lab lines keep the existing specimen path; imaging/ECG get a DiagnosticStudy.
     */
    public function checkIn(Appointment $appointment, ?int $userId = null): array
    {
        $userId = $userId ?: auth()->id();

        if (!$appointment->patient_id) {
            throw new InvalidArgumentException('Appointment has no patient.');
        }

        if (!$appointment->test_id) {
            throw new InvalidArgumentException('Select a service/test on the appointment before check-in.');
        }

        if (in_array($appointment->status, ['cancelled', 'no-show'], true)) {
            throw new InvalidArgumentException('Cannot check in a cancelled or no-show appointment.');
        }

        if ($appointment->order_number) {
            throw new InvalidArgumentException('This appointment was already checked in (order ' . $appointment->order_number . ').');
        }

        return DB::transaction(function () use ($appointment, $userId) {
            $lab = Lab::where('id', $appointment->lab_id ?: auth()->user()->lab_id)->lockForUpdate()->firstOrFail();
            $patient = Patient::findOrFail($appointment->patient_id);
            $test = Test::findOrFail($appointment->test_id);

            $serviceType = ServiceType::normalize(
                $test->service_type
                    ?: ServiceType::inferFromLabels($test->department, $test->test_name, $appointment->appointment_type)
            );

            $price = $this->resolvePrice($test, $patient);
            $orderNumber = $this->nextOrderNumber($lab);

            $order = TestOrder::create([
                'order_number' => $orderNumber,
                'patient_id' => $patient->id,
                'patient_type' => $patient->patient_type ?? 'walk-in',
                'test_id' => $test->id,
                'service_type' => $serviceType,
                'hospital_id' => $patient->hospital_id,
                'doctor_id' => $patient->doctor_id,
                'hmo_id' => $patient->hmo_id,
                'price' => $price,
                'discount' => 0,
                'amount_paid' => 0,
                'payment_status' => 'pending',
                'status' => 'pending',
                'ordered_by' => $userId,
                'ordered_at' => now(),
                'notes' => $appointment->notes,
                'lab_id' => $lab->id,
                'appointment_id' => $appointment->id,
            ]);

            $study = null;
            if ($serviceType !== ServiceType::LAB) {
                $study = DiagnosticStudy::create([
                    'lab_id' => $lab->id,
                    'patient_id' => $patient->id,
                    'test_order_id' => $order->id,
                    'appointment_id' => $appointment->id,
                    'resource_id' => $appointment->resource_id,
                    'accession_number' => $this->nextAccessionNumber($lab),
                    'service_type' => $serviceType,
                    'modality' => ServiceType::modalityFor(
                        $serviceType,
                        $test->department,
                        $appointment->appointment_type
                    ),
                    'priority' => 'routine',
                    'status' => 'arrived',
                    'clinical_history' => $appointment->notes,
                    'ordered_at' => now(),
                ]);
            }

            $appointment->update([
                'status' => 'checked_in',
                'order_number' => $orderNumber,
                'checked_in_at' => now(),
            ]);

            return [
                'appointment' => $appointment->fresh(),
                'order' => $order,
                'study' => $study,
            ];
        });
    }

    protected function resolvePrice(Test $test, Patient $patient): float
    {
        $patientType = $patient->patient_type ?? 'walk-in';
        $price = (float) ($test->price_walk_in ?? 0);

        if ($patientType === 'hmo' && $patient->hmo_id) {
            $hmoPrice = TestHmoPrice::where('test_id', $test->id)
                ->where('hmo_id', $patient->hmo_id)
                ->first();
            $price = $hmoPrice ? (float) $hmoPrice->price : (float) ($test->price_hmo ?: $test->price_walk_in);
        } elseif ($patientType === 'referred') {
            $hospitalPrice = null;
            if ($patient->hospital_id) {
                $hospitalPrice = TestHospitalPrice::where('test_id', $test->id)
                    ->where('hospital_id', $patient->hospital_id)
                    ->first();
            }
            $price = $hospitalPrice
                ? (float) $hospitalPrice->price
                : (float) ($test->price_doctor_referred ?: $test->price_walk_in);
        }

        return $price;
    }

    protected function nextOrderNumber(Lab $lab): string
    {
        $yearShort = date('y');
        $fullPrefix = $lab->order_prefix ? trim($lab->order_prefix) . '-' : '';

        $recentOrders = TestOrder::where('order_number', 'LIKE', '%/' . $yearShort)
            ->where('lab_id', $lab->id)
            ->orderBy('id', 'desc')
            ->limit(100)
            ->get();

        $maxSeq = 0;
        foreach ($recentOrders as $ro) {
            $parts = explode('/', $ro->order_number);
            if (isset($parts[0]) && preg_match('/(\d+)$/', $parts[0], $m)) {
                $maxSeq = max($maxSeq, (int) $m[1]);
            }
        }

        $sequence = $maxSeq + 1;
        $batchOrderNumber = $fullPrefix . str_pad((string) $sequence, 3, '0', STR_PAD_LEFT) . '/' . $yearShort;

        while (TestOrder::where('order_number', $batchOrderNumber)->where('lab_id', $lab->id)->exists()) {
            $sequence++;
            $batchOrderNumber = $fullPrefix . str_pad((string) $sequence, 3, '0', STR_PAD_LEFT) . '/' . $yearShort;
        }

        return $batchOrderNumber;
    }

    protected function nextAccessionNumber(Lab $lab): string
    {
        $prefix = ($lab->sample_prefix ? trim($lab->sample_prefix) : 'ACC') . '-' . now()->format('Ymd') . '-';
        $latest = DiagnosticStudy::where('lab_id', $lab->id)
            ->where('accession_number', 'like', $prefix . '%')
            ->orderByDesc('id')
            ->value('accession_number');

        $seq = 1;
        if ($latest && preg_match('/(\d+)$/', $latest, $m)) {
            $seq = ((int) $m[1]) + 1;
        }

        $accession = $prefix . str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
        while (DiagnosticStudy::where('lab_id', $lab->id)->where('accession_number', $accession)->exists()) {
            $seq++;
            $accession = $prefix . str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
        }

        return $accession;
    }
}
