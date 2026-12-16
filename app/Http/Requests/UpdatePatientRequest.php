<?php

namespace App\Http\Requests;

use App\Rules\UniqueEncryptedPatientField;
use App\Support\LabUnique;
use Illuminate\Foundation\Http\FormRequest;

class UpdatePatientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $dob = $this->input('date_of_birth');
        if (is_string($dob) && $dob !== '' && strtotime($dob) === false) {
            $this->merge(['date_of_birth' => null]);
        }

        // Normalize blank encrypted contact fields so casts store null cleanly
        foreach (['phone', 'email', 'address', 'next_of_kin', 'next_of_kin_phone', 'guardian_phone'] as $field) {
            if ($this->exists($field) && is_string($this->input($field)) && trim($this->input($field)) === '') {
                $this->merge([$field => null]);
            }
        }
    }

    public function rules(): array
    {
        $patient = $this->route('patient');
        $patientId = is_object($patient) ? $patient->id : $patient;

        return [
            'patient_type' => 'required|string|in:walk-in,hmo,referred',
            'patient_id' => [
                'nullable',
                'string',
                LabUnique::rule('patients', 'patient_id', $patientId ? (int) $patientId : null),
            ],
            'title' => 'nullable|string|max:10',
            'first_name' => 'required|string|max:255',
            'last_name' => 'nullable|string|max:255',
            'other_names' => 'nullable|string|max:255',
            'email' => [
                'nullable',
                'email',
                'max:255',
                new UniqueEncryptedPatientField('email', $patientId),
            ],
            'phone' => [
                'nullable',
                'string',
                'max:30',
                new UniqueEncryptedPatientField('phone', $patientId),
            ],
            'date_of_birth' => 'nullable|date',
            'sex' => 'nullable|string|in:Male,Female,Other',
            'blood_group' => 'nullable|string|max:5',
            'genotype' => 'nullable|string|max:5',
            'address' => 'nullable|string',
            'city' => 'nullable|string|max:255',
            'state' => 'nullable|string|max:255',
            'nationality' => 'nullable|string|max:255',
            'occupation' => 'nullable|string|max:255',
            'marital_status' => 'nullable|string|max:50',
            'next_of_kin' => 'nullable|string|max:255',
            'next_of_kin_phone' => 'nullable|string|max:30',
            'guardian_phone' => 'nullable|string|max:30',
            'height' => 'nullable|numeric|min:0',
            'weight' => 'nullable|numeric|min:0',
            'bmi' => 'nullable|numeric|min:0',
            'hospital_id' => 'nullable|exists:hospitals,id',
            'doctor_id' => 'nullable|exists:doctors,id',
            'hmo_id' => 'nullable|exists:hmos,id',
            'hmo_type' => 'nullable|string|max:255',
            'patient_classification_id' => 'nullable|exists:patient_classifications,id',
            'referrer' => 'nullable|string|max:255',
            'age_group' => 'nullable|string|in:Adult,Child',
            'age_weeks' => 'nullable|integer|min:0',
            'age_days' => 'nullable|integer|min:0',
            'is_active' => 'nullable|boolean',
        ];
    }
}
