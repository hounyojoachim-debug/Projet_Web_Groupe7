<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateParentStudentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'relationship' => ['nullable', 'string', 'max:50'],
            'is_primary_contact' => ['sometimes', 'boolean'],
        ];
    }
}
