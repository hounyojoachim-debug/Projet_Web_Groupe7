<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Schedule extends Model
{
    protected $fillable = ['academic_year_id', 'school_class_id', 'course_id', 'teacher_id', 'day_of_week', 'starts_at', 'ends_at', 'room', 'is_active'];
    protected function casts(): array { return ['starts_at' => 'datetime:H:i', 'ends_at' => 'datetime:H:i', 'is_active' => 'boolean']; }
    public function academicYear(): BelongsTo { return $this->belongsTo(AcademicYear::class); }
    public function schoolClass(): BelongsTo { return $this->belongsTo(SchoolClass::class); }
    public function course(): BelongsTo { return $this->belongsTo(Course::class); }
    public function teacher(): BelongsTo { return $this->belongsTo(User::class, 'teacher_id'); }
    public function attendanceSessions(): HasMany { return $this->hasMany(AttendanceSession::class); }
}
