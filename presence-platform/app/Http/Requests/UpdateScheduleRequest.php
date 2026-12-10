<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'academic_year_id' => ['sometimes', 'required', 'integer', 'exists:academic_years,id'],
            'school_class_id' => ['sometimes', 'required', 'integer', 'exists:school_classes,id'],
            'course_id' => ['sometimes', 'required', 'integer', 'exists:courses,id'],
            'teacher_id' => ['sometimes', 'required', 'integer', 'exists:users,id'],
            'day_of_week' => ['sometimes', 'required', 'integer', 'between:1,7'],
            'starts_at' => ['sometimes', 'required', 'date_format:H:i'],
            'ends_at' => ['sometimes', 'required', 'date_format:H:i', 'after:starts_at'],
            'room' => ['nullable', 'string', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
