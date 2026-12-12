<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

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
            'document_url'   => $this->document_path ? route('absence-requests.document', $this->id) : null,
            'status'         => $this->status,
            'review_comment' => $this->review_comment,
            'reviewed_at'    => $this->reviewed_at?->toISOString(),
            'student'        => new StudentResource($this->whenLoaded('student')),
            'attendance'     => $this->whenLoaded('attendance', fn () => $this->attendance ? [
                'id' => $this->attendance->id,
                'attendance_session_id' => $this->attendance->attendance_session_id,
                'status' => $this->attendance->status,
                'session_date' => $this->attendance->attendanceSession?->session_date?->toDateString(),
                'schedule_id' => $this->attendance->attendanceSession?->schedule_id,
            ] : null),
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
