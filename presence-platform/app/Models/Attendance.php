<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attendance extends Model
{
    protected $fillable = ['attendance_session_id', 'student_id', 'marked_by', 'status', 'method', 'marked_at', 'comment'];
    protected function casts(): array { return ['marked_at' => 'datetime']; }
    public function attendanceSession(): BelongsTo { return $this->belongsTo(AttendanceSession::class); }
    public function student(): BelongsTo { return $this->belongsTo(Student::class); }
    public function marker(): BelongsTo { return $this->belongsTo(User::class, 'marked_by'); }
    public function absenceRequests() { return $this->hasMany(AbsenceRequest::class); }
}
