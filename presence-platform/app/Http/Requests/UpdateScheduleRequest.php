<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $schedule = $this->route('schedule');
        $academicYearId = $this->input('academic_year_id', $schedule?->academic_year_id);

        return [
            'academic_year_id' => ['sometimes', 'required', 'integer', 'exists:academic_years,id'],
            'school_class_id' => ['sometimes', 'required', 'integer', Rule::exists('school_classes', 'id')->where('academic_year_id', $academicYearId)],
            'course_id' => ['sometimes', 'required', 'integer', 'exists:courses,id'],
            'teacher_id' => ['sometimes', 'required', 'integer', Rule::exists('users', 'id')->where('role', 'teacher')],
            'day_of_week' => ['sometimes', 'required', 'integer', 'between:1,7'],
            'starts_at' => ['sometimes', 'required', 'date_format:H:i'],
            'ends_at' => ['sometimes', 'required', 'date_format:H:i'],
            'room' => ['nullable', 'string', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
