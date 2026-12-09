<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReviewAbsenceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status'         => ['required', 'in:approved,rejected'],
            'reviewed_by'    => ['required', 'integer', 'exists:users,id'],
            'review_comment' => ['nullable', 'string'],
        ];
    }
}
