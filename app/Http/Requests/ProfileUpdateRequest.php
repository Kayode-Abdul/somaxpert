<?php

namespace App\Http\Requests;

use App\Support\LabUnique;
use Illuminate\Foundation\Http\FormRequest;

class ProfileUpdateRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                LabUnique::rule(
                    'users',
                    'email',
                    $this->user()?->id,
                    $this->user()?->lab_id
                ),
            ],
            'department' => ['nullable', 'string', 'max:255'],
        ];
    }
}
