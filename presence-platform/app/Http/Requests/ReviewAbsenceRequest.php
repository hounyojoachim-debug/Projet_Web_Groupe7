<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReviewAbsenceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'direction';
    }

    public function rules(): array
    {
        return [
            'status'         => ['required', 'in:approved,rejected'],
            'review_comment' => ['nullable', 'string'],
        ];
    }
}
