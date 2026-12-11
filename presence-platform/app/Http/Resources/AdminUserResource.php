<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdminUserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $studentProfile = $this->whenLoaded('studentProfile');
        $parentLinks = $this->whenLoaded('parentLinks');

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'role' => $this->role,
            'email_verified_at' => $this->email_verified_at?->toISOString(),
            'student_profile' => $studentProfile ? [
                'id' => $studentProfile->id,
                'student_number' => $studentProfile->student_number,
                'first_name' => $studentProfile->first_name,
                'last_name' => $studentProfile->last_name,
                'is_active' => $studentProfile->is_active,
                'school_class' => $studentProfile->schoolClass ? [
                    'id' => $studentProfile->schoolClass->id,
                    'name' => $studentProfile->schoolClass->name,
                    'grade' => $studentProfile->schoolClass->grade,
                ] : null,
            ] : null,
            'parent_links' => $parentLinks?->map(fn ($link) => [
                'id' => $link->id,
                'relationship' => $link->relationship,
                'is_primary_contact' => $link->is_primary_contact,
                'student' => $link->student ? [
                    'id' => $link->student->id,
                    'student_number' => $link->student->student_number,
                    'first_name' => $link->student->first_name,
                    'last_name' => $link->student->last_name,
                    'school_class' => $link->student->schoolClass ? [
                        'id' => $link->student->schoolClass->id,
                        'name' => $link->student->schoolClass->name,
                    ] : null,
                ] : null,
            ])->values(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
