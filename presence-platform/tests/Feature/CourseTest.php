<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Schedule;
use App\Models\SchoolClass;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CourseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
    }

    public function test_course_crud_filters_and_delete_protection(): void
    {
        $create = $this->postJson('/api/courses', [
            'code' => 'INFO-101',
            'name' => 'Algorithmique',
            'category' => 'technique',
            'coefficient' => 4,
            'is_active' => true,
        ]);

        $create->assertCreated()
            ->assertJsonPath('message', 'Matière créée avec succès.')
            ->assertJsonPath('data.code', 'INFO-101');

        $courseId = $create->json('data.id');

        // Duplicate code is rejected
        $this->postJson('/api/courses', [
            'code' => 'INFO-101',
            'name' => 'Doublon',
        ])->assertUnprocessable();

        $this->getJson('/api/courses?category=technique&search=Algo')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->getJson("/api/courses/{$courseId}")
            ->assertOk()
            ->assertJsonPath('data.name', 'Algorithmique');

        $this->patchJson("/api/courses/{$courseId}", ['coefficient' => 5])
            ->assertOk()
            ->assertJsonPath('data.coefficient', '5.00');

        // Attach a schedule to verify delete protection (409)
        $year = AcademicYear::create([
            'name' => '2026-2027',
            'starts_on' => '2026-09-01',
            'ends_on' => '2027-06-30',
        ]);
        $class = SchoolClass::create([
            'academic_year_id' => $year->id,
            'name' => '1re F3',
            'level' => 'secondary',
            'grade' => '1re',
            'track' => 'F3',
        ]);
        $teacher = User::factory()->create(['role' => 'teacher']);

        $schedule = Schedule::create([
            'academic_year_id' => $year->id,
            'school_class_id' => $class->id,
            'course_id' => $courseId,
            'teacher_id' => $teacher->id,
            'day_of_week' => 2,
            'starts_at' => '10:00',
            'ends_at' => '12:00',
        ]);

        $this->deleteJson("/api/courses/{$courseId}")
            ->assertStatus(409);

        $schedule->delete();

        $this->deleteJson("/api/courses/{$courseId}")
            ->assertOk();
    }
}
