<?php

namespace App\Http\Requests;

use App\Models\Course;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCourseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        /** @var Course|null $course */
        $course = $this->route('course');
        $courseId = $course?->id ?? $course;

        return [
            'code' => ['sometimes', 'required', 'string', 'max:50', Rule::unique('courses', 'code')->ignore($courseId)],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'category' => ['sometimes', 'string', Rule::in(['general', 'technique'])],
            'coefficient' => ['sometimes', 'numeric', 'min:0.5', 'max:99.99'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
