<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\AttendanceSession;
use App\Models\Course;
use App\Models\Schedule;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Notifications\StudentAbsenceNotification;
use App\Services\AttendanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AttendanceAbsenceNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_closing_a_session_notifies_only_parents_of_absent_students(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $teacher = User::factory()->create(['role' => 'teacher']);
        $presentParent = User::factory()->create(['role' => 'parent']);
        $absentParent = User::factory()->create(['role' => 'parent']);
        $presentStudentUser = User::factory()->create(['role' => 'student']);
        $absentStudentUser = User::factory()->create(['role' => 'student']);

        $year = AcademicYear::create([
            'name' => '2026-2027',
            'starts_on' => '2026-09-01',
            'ends_on' => '2027-06-30',
        ]);
        $class = SchoolClass::create([
            'academic_year_id' => $year->id,
            'name' => '6e A',
            'level' => 'secondary',
            'grade' => '6e',
        ]);
        $course = Course::create(['code' => 'FR-01', 'name' => 'Français']);
        $schedule = Schedule::create([
            'academic_year_id' => $year->id,
            'school_class_id' => $class->id,
            'course_id' => $course->id,
            'teacher_id' => $teacher->id,
            'day_of_week' => 1,
            'starts_at' => '08:00',
            'ends_at' => '09:00',
        ]);
        $presentStudent = Student::create([
            'user_id' => $presentStudentUser->id,
            'school_class_id' => $class->id,
            'student_number' => 'PRESENT-01',
            'first_name' => 'Eleve',
            'last_name' => 'Present',
        ]);
        $absentStudent = Student::create([
            'user_id' => $absentStudentUser->id,
            'school_class_id' => $class->id,
            'student_number' => 'ABSENT-01',
            'first_name' => 'Eleve',
            'last_name' => 'Absent',
        ]);
        $presentParent->children()->attach($presentStudent->id, ['relationship' => 'parent']);
        $absentParent->children()->attach($absentStudent->id, ['relationship' => 'parent']);

        $session = AttendanceSession::create([
            'schedule_id' => $schedule->id,
            'opened_by' => $admin->id,
            'session_date' => today()->toDateString(),
            'opened_at' => now(),
            'status' => 'open',
            'qr_token' => (string) Str::uuid(),
        ]);
        Attendance::create([
            'attendance_session_id' => $session->id,
            'student_id' => $presentStudent->id,
            'status' => 'present',
            'method' => 'manual',
        ]);
        Attendance::create([
            'attendance_session_id' => $session->id,
            'student_id' => $absentStudent->id,
            'status' => 'absent',
            'method' => 'manual',
        ]);

        app(AttendanceService::class)->close($session, $admin);

        $this->assertDatabaseCount('notifications', 1);
        $absenceNotification = $absentParent->notifications()->firstOrFail();
        $this->assertSame(StudentAbsenceNotification::class, $absenceNotification->type);
        $this->assertSame('student_absence', $absenceNotification->data['category']);
        $this->assertSame('Eleve Absent', $absenceNotification->data['student']['name']);
        $this->assertSame(1, $absenceNotification->data['consecutive_absences']);
        $this->assertSame(0, $presentParent->notifications()->count());
    }
}
