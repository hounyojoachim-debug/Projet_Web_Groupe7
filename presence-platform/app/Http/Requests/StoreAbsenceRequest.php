<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreAbsenceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // IMPORTANT : passer de false à true
    }

    public function rules(): array
    {
        return [
            'student_id'    => ['required', 'integer', 'exists:students,id'],
            'attendance_id' => ['nullable', 'integer', 'exists:attendances,id'],
            'requested_by'  => ['required', 'integer', 'exists:users,id'],
            'type'          => ['required', 'in:permission,justification,dispute'],
            'start_date'    => ['nullable', 'date'],
            'end_date'      => ['nullable', 'date', 'after_or_equal:start_date'],
            'reason'        => ['required', 'string', 'min:5'],
            'document'      => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:4096'],
        ];
    }
}
