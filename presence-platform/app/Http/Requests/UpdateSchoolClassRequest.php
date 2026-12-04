<?php

namespace App\Http\Requests;

use App\Models\SchoolClass;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSchoolClassRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        /** @var SchoolClass|null $schoolClass */
        $schoolClass = $this->route('class') ?? $this->route('schoolClass');
        $academicYearId = $this->input('academic_year_id', $schoolClass?->academic_year_id);

        return [
            'academic_year_id' => ['sometimes', 'required', 'integer', 'exists:academic_years,id'],
            'name' => [
                'sometimes',
                'required',
                'string',
                'max:255',
                Rule::unique('school_classes', 'name')
                    ->where('academic_year_id', $academicYearId)
                    ->ignore($schoolClass?->id),
            ],
            'level' => ['sometimes', 'required', 'string', Rule::in(['primary', 'secondary'])],
            'grade' => ['sometimes', 'required', 'string', 'max:100'],
            'track' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string'],
        ];
    }
}
