<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use App\Models\Student;

class StoreAbsenceRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $student = Student::find($this->input('student_id'));

        if (! $user || ! $student) {
            return false;
        }

        return match ($user->role) {
            'student' => (int) $student->user_id === (int) $user->id,
            'parent' => $user->children()->whereKey($student->id)->exists(),
            default => false,
        };
    }

    public function rules(): array
    {
        return [
            'student_id'    => ['required', 'integer', 'exists:students,id'],
            'attendance_id' => ['nullable', 'integer', 'exists:attendances,id'],
            'type'          => ['required', 'in:permission,justification,dispute'],
            'start_date'    => ['nullable', 'date'],
            'end_date'      => ['nullable', 'date', 'after_or_equal:start_date'],
            'reason'        => ['required', 'string', 'min:5'],
            'document'      => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:4096'],
        ];
    }

}
