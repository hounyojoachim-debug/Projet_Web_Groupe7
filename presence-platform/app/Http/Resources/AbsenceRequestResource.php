<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class AbsenceRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'             => $this->id,
            'student_id'     => $this->student_id,
            'attendance_id'  => $this->attendance_id,
            'requested_by'   => $this->requested_by,
            'reviewed_by'    => $this->reviewed_by,
            'type'           => $this->type,
            'start_date'     => $this->start_date?->toDateString(),
            'end_date'       => $this->end_date?->toDateString(),
            'reason'         => $this->reason,
            'document_path'  => $this->document_path,
            'document_url'   => $this->document_path ? Storage::url($this->document_path) : null,
            'status'         => $this->status,
            'review_comment' => $this->review_comment,
            'reviewed_at'    => $this->reviewed_at?->toISOString(),
            'student'        => new StudentResource($this->whenLoaded('student')),
            'requester'      => $this->whenLoaded('requester', fn () => [
                'id'    => $this->requester->id,
                'name'  => $this->requester->name,
                'email' => $this->requester->email,
            ]),
            'reviewer'       => $this->whenLoaded('reviewer', fn () => [
                'id'    => $this->reviewer->id,
                'name'  => $this->reviewer->name,
                'email' => $this->reviewer->email,
            ]),
            'created_at'     => $this->created_at?->toISOString(),
            'updated_at'     => $this->updated_at?->toISOString(),
        ];
    }
}
