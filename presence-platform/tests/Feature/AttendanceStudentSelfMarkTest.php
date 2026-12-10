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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AttendanceStudentSelfMarkTest extends TestCase
{
    use RefreshDatabase;

    public function test_manual_marking_is_for_teacher_and_direction_and_accepts_staff_statuses(): void
    {
        [$class, $session, $teacher, $direction, $admin, $student] = $this->fixture();

        Sanctum::actingAs($student->user);
        $this->postJson('/api/attendance-sessions/'.$session->id.'/mark', ['student_id' => $student->id, 'status' => 'present'])->assertForbidden();

        Sanctum::actingAs($admin);
        $this->postJson('/api/attendance-sessions/'.$session->id.'/mark', ['student_id' => $student->id, 'status' => 'present'])->assertForbidden();

        Sanctum::actingAs($teacher);
        $this->postJson('/api/attendance-sessions/'.$session->id.'/mark', ['student_id' => $student->id, 'status' => 'late'])->assertOk()->assertJsonPath('data.status', 'late');

        Sanctum::actingAs($direction);
        $this->postJson('/api/attendance-sessions/'.$session->id.'/mark', ['student_id' => $student->id, 'status' => 'excused'])->assertOk()->assertJsonPath('data.status', 'excused');
        $this->assertDatabaseHas('attendances', ['attendance_session_id' => $session->id, 'student_id' => $student->id, 'status' => 'excused', 'marked_by' => $direction->id]);

        $this->getJson('/api/attendance-sessions')->assertOk()->assertJsonMissing(['qr_token' => $session->qr_token]);
        Sanctum::actingAs($teacher);
        $this->getJson('/api/attendance-sessions')->assertOk()->assertJsonMissing(['qr_token' => $session->qr_token]);
    }

    public function test_qr_scan_sets_present_before_thirty_minutes_and_late_at_thirty_minutes(): void
    {
        [, $session, , , , $student] = $this->fixture();
        Sanctum::actingAs($student->user);

        $this->travelTo(now()->setTime(8, 29, 59));
        $this->postJson('/api/attendance/scan', ['qr_token' => $session->qr_token])->assertOk()->assertJsonPath('data.status', 'present');

        $this->travelTo(now()->setTime(8, 30, 0));
        $this->postJson('/api/attendance/scan', ['qr_token' => $session->qr_token])->assertOk()->assertJsonPath('data.status', 'late');
    }

    private function fixture(): array
    {
        $teacher = User::factory()->create(['role' => 'teacher']);
        $direction = User::factory()->create(['role' => 'direction']);
        $admin = User::factory()->create(['role' => 'admin']);
        $studentUser = User::factory()->create(['role' => 'student']);
        $year = AcademicYear::create(['name' => '2026-2027', 'starts_on' => '2026-09-01', 'ends_on' => '2027-06-30']);
        $class = SchoolClass::create(['academic_year_id' => $year->id, 'name' => '6e A', 'level' => 'secondary', 'grade' => '6e']);
        $student = Student::create(['user_id' => $studentUser->id, 'school_class_id' => $class->id, 'student_number' => 'ST-001', 'first_name' => 'Awa', 'last_name' => 'Test']);
        $course = Course::create(['code' => 'MAT-01', 'name' => 'Mathématiques']);
        $schedule = Schedule::create(['academic_year_id' => $year->id, 'school_class_id' => $class->id, 'course_id' => $course->id, 'teacher_id' => $teacher->id, 'day_of_week' => 1, 'starts_at' => '08:00', 'ends_at' => '09:00']);
        $session = AttendanceSession::create(['schedule_id' => $schedule->id, 'opened_by' => $teacher->id, 'session_date' => today()->toDateString(), 'opened_at' => now(), 'status' => 'open', 'qr_token' => (string) Str::uuid()]);
        return [$class, $session, $teacher, $direction, $admin, $student];
    }
}
