<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCourseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:50', 'unique:courses,code'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'category' => ['sometimes', 'string', Rule::in(['general', 'technique'])],
            'coefficient' => ['sometimes', 'numeric', 'min:0.5', 'max:99.99'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
