<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Student extends Model
{
    protected $fillable = ['user_id', 'school_class_id', 'student_number', 'first_name', 'last_name', 'date_of_birth', 'gender', 'enrollment_date', 'is_active'];

    protected function casts(): array
    {
        return ['date_of_birth' => 'date', 'enrollment_date' => 'date', 'is_active' => 'boolean'];
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function schoolClass(): BelongsTo { return $this->belongsTo(SchoolClass::class); }
    public function parents(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'parent_students', 'student_id', 'parent_id')->withPivot(['relationship', 'is_primary_contact'])->withTimestamps();
    }
    public function attendances(): HasMany { return $this->hasMany(Attendance::class); }
    public function absenceRequests(): HasMany { return $this->hasMany(AbsenceRequest::class); }
}
