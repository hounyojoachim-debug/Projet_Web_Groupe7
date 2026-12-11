<?php

namespace App\Http\Requests;

use App\Models\Student;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateStudentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        /** @var Student|null $student */
        $student = $this->route('student');
        $studentId = $student?->id ?? $student;

        return [
            'user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('role', 'student'), Rule::unique('students', 'user_id')->ignore($studentId)],
            'school_class_id' => ['sometimes', 'required', 'integer', 'exists:school_classes,id'],
            'student_number' => ['sometimes', 'required', 'string', 'max:100', Rule::unique('students', 'student_number')->ignore($studentId)],
            'first_name' => ['sometimes', 'required', 'string', 'max:255'],
            'last_name' => ['sometimes', 'required', 'string', 'max:255'],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'gender' => ['nullable', 'string', 'max:20'],
            'enrollment_date' => ['nullable', 'date'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
