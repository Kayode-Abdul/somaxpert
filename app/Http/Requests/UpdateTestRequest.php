<?php

namespace App\Http\Requests;

use App\Support\LabUnique;
use Illuminate\Foundation\Http\FormRequest;

class UpdateTestRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (['critical_low', 'critical_high', 'critical_note'] as $field) {
            if ($this->has($field) && $this->input($field) === '') {
                $this->merge([$field => null]);
            }
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'test_code' => [
                'required',
                'string',
                'max:50',
                LabUnique::rule('tests', 'test_code', LabUnique::ignoreId($this->route('test'))),
            ],
            'test_name' => 'required|string|max:255',
            'category_id' => 'required|exists:test_categories,id',
            'price_walk_in' => 'required|numeric|min:0',
            'price_hmo' => 'required|numeric|min:0',
            'price_doctor_referred' => 'required|numeric|min:0',
            'turnaround_time' => 'required|integer|min:1',
            'description' => 'nullable|string',
            'reference_range' => 'nullable|string',
            'reference_range_male' => 'nullable|string',
            'reference_range_female' => 'nullable|string',
            'reference_range_adult' => 'nullable|string',
            'reference_range_child' => 'nullable|string',
            'critical_low' => 'nullable|numeric',
            'critical_high' => 'nullable|numeric',
            'critical_note' => 'nullable|string|max:500',
            'units' => 'nullable|string',
            'department' => 'nullable|string|max:255',
            'service_type' => 'nullable|in:lab,imaging,ecg',
            'is_active' => 'required|boolean',
            'is_group' => 'nullable|boolean',
            'has_subtests' => 'nullable|boolean',
            'has_sensitivity' => 'nullable|boolean',
            'has_culture_isolate' => 'nullable|boolean',
            'subtest_definitions' => 'nullable|array',
            'parent_id' => 'nullable|exists:tests,id',
            'hmo_prices' => 'nullable|array',
            'hmo_prices.*' => 'nullable|numeric|min:0',
            'hospital_prices' => 'nullable|array',
            'hospital_prices.*' => 'nullable|numeric|min:0',
        ];
    }
}