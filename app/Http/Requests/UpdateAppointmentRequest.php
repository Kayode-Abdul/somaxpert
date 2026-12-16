<?php

namespace App\Http\Requests;

use App\Services\ResourceScheduleService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateAppointmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->input('resource_id') === '' || $this->input('resource_id') === null) {
            $this->merge(['resource_id' => null]);
        }
        if ($this->input('test_id') === '' || $this->input('test_id') === null) {
            $this->merge(['test_id' => null]);
        }
    }

    public function rules(): array
    {
        return [
            'patient_id' => 'required|exists:patients,id',
            'test_id' => 'nullable|exists:tests,id',
            'resource_id' => 'nullable|exists:diagnostic_resources,id',
            'appointment_type' => 'required|string|max:255',
            'doctor_name' => 'nullable|string|max:255',
            'department' => 'nullable|string|max:255',
            'scheduled_at' => 'required|date',
            'duration' => 'required|integer|min:1',
            'status' => 'required|string|in:scheduled,confirmed,checked_in,completed,cancelled,no-show',
            'notes' => 'nullable|string',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $resourceId = $this->input('resource_id');
            if (!$resourceId) {
                return;
            }

            // Status-only updates that clear the slot should not re-check conflicts.
            if (in_array($this->input('status'), ['cancelled', 'no-show'], true)) {
                return;
            }

            $appointment = $this->route('appointment');
            $scheduler = app(ResourceScheduleService::class);
            $conflict = $scheduler->findConflict(
                (int) $resourceId,
                $this->input('scheduled_at'),
                (int) $this->input('duration', 30),
                $appointment?->id
            );

            if ($conflict) {
                $validator->errors()->add('resource_id', $scheduler->conflictMessage($conflict));
            }
        });
    }
}
