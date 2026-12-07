<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Course;
use App\Models\SchoolClass;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ScheduleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
    }

    public function test_schedule_crud_and_conflict_detection(): void
    {
        $year = AcademicYear::create([
            'name' => '2026-2027',
            'starts_on' => '2026-09-01',
            'ends_on' => '2027-06-30',
            'is_current' => true,
        ]);

        $class1 = SchoolClass::create([
            'academic_year_id' => $year->id,
            'name' => '2nde A',
            'level' => 'secondary',
            'grade' => '2nde',
        ]);

        $class2 = SchoolClass::create([
            'academic_year_id' => $year->id,
            'name' => '2nde B',
            'level' => 'secondary',
            'grade' => '2nde',
        ]);

        $course = Course::create([
            'code' => 'PHY-201',
            'name' => 'Physique',
            'category' => 'general',
            'coefficient' => 3,
        ]);

        $teacher1 = User::factory()->create(['role' => 'teacher']);
        $teacher2 = User::factory()->create(['role' => 'teacher']);

        $create = $this->postJson('/api/schedules', [
            'academic_year_id' => $year->id,
            'school_class_id' => $class1->id,
            'course_id' => $course->id,
            'teacher_id' => $teacher1->id,
            'day_of_week' => 1,
            'starts_at' => '08:00',
            'ends_at' => '10:00',
            'room' => 'Salle A1',
        ]);

        $create->assertCreated()
            ->assertJsonPath('message', "Créneau ajouté à l'emploi du temps.")
            ->assertJsonPath('data.room', 'Salle A1');

        $scheduleId = $create->json('data.id');

        // Conflict: same class overlapping time
        $this->postJson('/api/schedules', [
            'academic_year_id' => $year->id,
            'school_class_id' => $class1->id,
            'course_id' => $course->id,
            'teacher_id' => $teacher2->id,
            'day_of_week' => 1,
            'starts_at' => '09:00',
            'ends_at' => '11:00',
            'room' => 'Salle B2',
        ])->assertStatus(409);

        // Conflict: same teacher overlapping time
        $this->postJson('/api/schedules', [
            'academic_year_id' => $year->id,
            'school_class_id' => $class2->id,
            'course_id' => $course->id,
            'teacher_id' => $teacher1->id,
            'day_of_week' => 1,
            'starts_at' => '09:00',
            'ends_at' => '11:00',
            'room' => 'Salle B2',
        ])->assertStatus(409);

        // Conflict: same room overlapping time
        $this->postJson('/api/schedules', [
            'academic_year_id' => $year->id,
            'school_class_id' => $class2->id,
            'course_id' => $course->id,
            'teacher_id' => $teacher2->id,
            'day_of_week' => 1,
            'starts_at' => '09:00',
            'ends_at' => '11:00',
            'room' => 'Salle A1',
        ])->assertStatus(409);

        $this->getJson("/api/schedules?school_class_id={$class1->id}&day_of_week=1")
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->patchJson("/api/schedules/{$scheduleId}", ['room' => 'Salle A2'])
            ->assertOk()
            ->assertJsonPath('data.room', 'Salle A2');

        $this->deleteJson("/api/schedules/{$scheduleId}")
            ->assertOk();
    }
}
