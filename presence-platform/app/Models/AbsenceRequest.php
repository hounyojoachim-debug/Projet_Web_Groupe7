<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AbsenceRequest extends Model
{
    protected $fillable = ['student_id', 'attendance_id', 'requested_by', 'reviewed_by', 'type', 'start_date', 'end_date', 'reason', 'document_path', 'status', 'review_comment', 'reviewed_at'];
    protected function casts(): array { return ['start_date' => 'date', 'end_date' => 'date', 'reviewed_at' => 'datetime']; }
    public function student(): BelongsTo { return $this->belongsTo(Student::class); }
    public function attendance(): BelongsTo { return $this->belongsTo(Attendance::class); }
    public function requester(): BelongsTo { return $this->belongsTo(User::class, 'requested_by'); }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class, 'reviewed_by'); }
}
