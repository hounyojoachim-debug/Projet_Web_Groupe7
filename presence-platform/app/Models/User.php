<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use App\Notifications\ApiResetPasswordNotification;

#[Fillable(['name', 'email', 'password', 'role', 'phone'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, HasApiTokens;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function parentLinks() { return $this->hasMany(ParentStudent::class, 'parent_id'); }
    public function children() { return $this->belongsToMany(Student::class, 'parent_students', 'parent_id', 'student_id')->withPivot(['relationship', 'is_primary_contact'])->withTimestamps(); }
    public function studentProfile() { return $this->hasOne(Student::class); }
    public function teachingSchedules() { return $this->hasMany(Schedule::class, 'teacher_id'); }
    public function openedAttendanceSessions() { return $this->hasMany(AttendanceSession::class, 'opened_by'); }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ApiResetPasswordNotification($token));
    }
}
