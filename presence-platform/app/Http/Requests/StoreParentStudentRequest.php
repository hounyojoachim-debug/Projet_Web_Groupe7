<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreParentStudentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'parent_id' => [
                'required',
                'integer',
                Rule::exists('users', 'id')->where('role', 'parent'),
                Rule::unique('parent_students', 'parent_id')->where('student_id', $this->input('student_id')),
            ],
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'relationship' => ['nullable', 'string', 'max:50'],
            'is_primary_contact' => ['sometimes', 'boolean'],
        ];
    }
}
