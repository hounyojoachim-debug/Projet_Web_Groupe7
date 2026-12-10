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

class AcademicYearAndSchoolClassTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
    }

    public function test_academic_year_crud_and_single_current_flag(): void
    {
        $first = $this->postJson('/api/academic-years', [
            'name' => '2025-2026',
            'starts_on' => '2025-09-01',
            'ends_on' => '2026-06-30',
            'is_current' => true,
        ]);

        $first->assertCreated()
            ->assertJsonPath('message', 'Année scolaire créée avec succès.')
            ->assertJsonPath('data.is_current', true);

        $second = $this->postJson('/api/academic-years', [
            'name' => '2026-2027',
            'starts_on' => '2026-09-01',
            'ends_on' => '2027-06-30',
            'is_current' => true,
        ]);

        $second->assertCreated()
            ->assertJsonPath('data.is_current', true);

        $this->assertDatabaseHas('academic_years', ['name' => '2025-2026', 'is_current' => false]);
        $this->assertDatabaseHas('academic_years', ['name' => '2026-2027', 'is_current' => true]);

        $this->getJson('/api/academic-years')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $secondId = $second->json('data.id');
        $this->patchJson("/api/academic-years/{$secondId}", ['name' => '2026-2027 Updated'])
            ->assertOk()
            ->assertJsonPath('data.name', '2026-2027 Updated');

        $this->deleteJson("/api/academic-years/{$secondId}")
            ->assertOk();
    }

    public function test_school_class_crud_students_and_schedule_endpoints(): void
    {
        $year = AcademicYear::create([
            'name' => '2026-2027',
            'starts_on' => '2026-09-01',
            'ends_on' => '2027-06-30',
            'is_current' => true,
        ]);

        $create = $this->postJson('/api/classes', [
            'academic_year_id' => $year->id,
            'name' => 'Terminale C',
            'level' => 'secondary',
            'grade' => 'Terminale',
            'track' => 'C',
        ]);

        $create->assertCreated()
            ->assertJsonPath('message', 'Classe créée avec succès.')
            ->assertJsonPath('data.name', 'Terminale C');

        $classId = $create->json('data.id');

        // Duplicate name in same academic year is rejected
        $this->postJson('/api/classes', [
            'academic_year_id' => $year->id,
            'name' => 'Terminale C',
            'level' => 'secondary',
            'grade' => 'Terminale',
        ])->assertUnprocessable();

        $student = Student::create([
            'school_class_id' => $classId,
            'student_number' => 'EL-2026-001',
            'first_name' => 'Amina',
            'last_name' => 'Diallo',
        ]);

        $teacher = User::factory()->create();
        $course = Course::create([
            'code' => 'MATH-TC',
            'name' => 'Mathématiques',
            'category' => 'general',
            'coefficient' => 5,
        ]);

        Schedule::create([
            'academic_year_id' => $year->id,
            'school_class_id' => $classId,
            'course_id' => $course->id,
            'teacher_id' => $teacher->id,
            'day_of_week' => 1,
            'starts_at' => '08:00',
            'ends_at' => '10:00',
            'room' => 'Salle 101',
            'is_active' => true,
        ]);

        $this->getJson("/api/classes/{$classId}/students")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.student_number', $student->student_number);

        $this->getJson("/api/classes/{$classId}/schedule")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.course.code', 'MATH-TC');

        // Cannot delete a class that still has students
        $this->deleteJson("/api/classes/{$classId}")
            ->assertStatus(409);
    }
}
