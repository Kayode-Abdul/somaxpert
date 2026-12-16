<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLabPackageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $labId = auth()->user()->lab_id;

        return [
            'code' => [
                'required',
                'string',
                'max:50',
                Rule::unique('lab_packages', 'code')->where(fn ($q) => $q->where('lab_id', $labId)->whereNull('deleted_at')),
            ],
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:2000',
            'price_walk_in' => 'required|numeric|min:0',
            'price_hmo' => 'nullable|numeric|min:0',
            'price_doctor_referred' => 'nullable|numeric|min:0',
            'is_active' => 'nullable|boolean',
            'test_ids' => 'required|array|min:1',
            'test_ids.*' => [
                'integer',
                Rule::exists('tests', 'id')->where(fn ($q) => $q->where('lab_id', $labId)->where('is_group', false)->whereNull('deleted_at')),
            ],
        ];
    }
}
