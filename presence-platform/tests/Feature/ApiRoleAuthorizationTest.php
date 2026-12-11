<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Course;
use App\Models\Schedule;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiRoleAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_schedule_catalog_requires_authentication_and_is_for_staff_only(): void
    {
        $this->getJson('/api/schedules')->assertUnauthorized();

        foreach (['admin', 'direction', 'teacher'] as $role) {
            Sanctum::actingAs(User::factory()->create(['role' => $role]));
            $this->getJson('/api/schedules')->assertOk();
        }

        foreach (['parent', 'student'] as $role) {
            Sanctum::actingAs(User::factory()->create(['role' => $role]));
            $this->getJson('/api/schedules')->assertForbidden();
        }
    }

    public function test_only_admin_and_direction_can_write_schedules(): void
    {
        foreach (['teacher', 'parent', 'student'] as $role) {
            Sanctum::actingAs(User::factory()->create(['role' => $role]));
            $this->postJson('/api/schedules', [])->assertForbidden();
        }

        foreach (['admin', 'direction'] as $role) {
            Sanctum::actingAs(User::factory()->create(['role' => $role]));
            $this->postJson('/api/schedules', [])->assertUnprocessable();
        }
    }

    public function test_parent_can_only_view_their_child_class_schedule(): void
    {
        $parent = User::factory()->create(['role' => 'parent']);
        $studentUser = User::factory()->create(['role' => 'student']);
        $teacher = User::factory()->create(['role' => 'teacher']);
        [$ownSchedule, $otherSchedule] = $this->createSchedules($teacher, $teacher);
        $child = Student::create([
            'user_id' => $studentUser->id,
            'school_class_id' => $ownSchedule->school_class_id,
            'student_number' => 'ST-001',
            'first_name' => 'Awa',
            'last_name' => 'Test',
        ]);
        $parent->children()->attach($child->id, ['relationship' => 'parent']);

        Sanctum::actingAs($parent);
        $this->getJson('/api/classes/'.$ownSchedule->school_class_id.'/schedule')->assertOk();
        $this->getJson('/api/classes/'.$otherSchedule->school_class_id.'/schedule')->assertForbidden();
    }

    public function test_teacher_catalogs_and_student_details_are_limited_to_assigned_classes(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);
        $otherTeacher = User::factory()->create(['role' => 'teacher']);
        [$ownSchedule, $otherSchedule] = $this->createSchedules($teacher, $otherTeacher);

        $ownUser = User::factory()->create(['role' => 'student']);
        $otherUser = User::factory()->create(['role' => 'student']);
        $ownStudent = Student::create([
            'user_id' => $ownUser->id,
            'school_class_id' => $ownSchedule->school_class_id,
            'student_number' => 'OWN-001',
            'first_name' => 'Awa',
            'last_name' => 'Teacher',
        ]);
        $otherStudent = Student::create([
            'user_id' => $otherUser->id,
            'school_class_id' => $otherSchedule->school_class_id,
            'student_number' => 'OTHER-001',
            'first_name' => 'Moussa',
            'last_name' => 'Teacher',
        ]);

        Sanctum::actingAs($teacher);
        $this->getJson('/api/schedules')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/students')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/students/'.$ownStudent->id)->assertOk();
        $this->getJson('/api/students/'.$otherStudent->id)->assertForbidden();
        $this->getJson('/api/classes')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/classes/'.$ownSchedule->school_class_id.'/students')->assertOk();
        $this->getJson('/api/classes/'.$otherSchedule->school_class_id.'/students')->assertForbidden();
    }

    private function createSchedules(User $teacher, User $otherTeacher): array
    {
        $year = AcademicYear::create([
            'name' => '2026-2027',
            'starts_on' => '2026-09-01',
            'ends_on' => '2027-06-30',
        ]);
        $course = Course::create(['code' => 'MAT-01', 'name' => 'Mathématiques']);
        $classes = collect(['Classe A', 'Classe B'])->map(fn (string $name) => SchoolClass::create([
            'academic_year_id' => $year->id,
            'name' => $name,
            'level' => 'secondary',
            'grade' => '6e',
        ]));

        $own = Schedule::create([
            'academic_year_id' => $year->id,
            'school_class_id' => $classes[0]->id,
            'course_id' => $course->id,
            'teacher_id' => $teacher->id,
            'day_of_week' => 1,
            'starts_at' => '08:00',
            'ends_at' => '09:00',
        ]);
        $other = Schedule::create([
            'academic_year_id' => $year->id,
            'school_class_id' => $classes[1]->id,
            'course_id' => $course->id,
            'teacher_id' => $otherTeacher->id,
            'day_of_week' => 1,
            'starts_at' => '09:00',
            'ends_at' => '10:00',
        ]);

        return [$own, $other];
    }
}
