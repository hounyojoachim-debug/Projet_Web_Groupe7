<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\SchoolClass;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StudentAndParentLinkTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
    }

    private function createClass(): SchoolClass
    {
        $year = AcademicYear::create([
            'name' => '2026-2027',
            'starts_on' => '2026-09-01',
            'ends_on' => '2027-06-30',
            'is_current' => true,
        ]);

        return SchoolClass::create([
            'academic_year_id' => $year->id,
            'name' => '3e B',
            'level' => 'secondary',
            'grade' => '3e',
        ]);
    }

    public function test_student_crud_and_filters(): void
    {
        $class = $this->createClass();

        $create = $this->postJson('/api/students', [
            'school_class_id' => $class->id,
            'student_number' => 'EL-2026-100',
            'first_name' => 'Koffi',
            'last_name' => 'Mensah',
            'gender' => 'M',
            'is_active' => true,
        ]);

        $create->assertCreated()
            ->assertJsonPath('message', 'Élève créé avec succès.')
            ->assertJsonPath('data.student_number', 'EL-2026-100');

        $studentId = $create->json('data.id');

        // Duplicate student_number is rejected
        $this->postJson('/api/students', [
            'school_class_id' => $class->id,
            'student_number' => 'EL-2026-100',
            'first_name' => 'Autre',
            'last_name' => 'Élève',
        ])->assertUnprocessable();

        $this->getJson("/api/students?school_class_id={$class->id}&search=Mensah")
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->getJson("/api/students/{$studentId}")
            ->assertOk()
            ->assertJsonPath('data.school_class.name', '3e B');

        $this->patchJson("/api/students/{$studentId}", ['is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->deleteJson("/api/students/{$studentId}")
            ->assertOk();
    }

    public function test_parent_student_link_crud_and_single_primary_contact(): void
    {
        $class = $this->createClass();
        $studentId = $this->postJson('/api/students', [
            'school_class_id' => $class->id,
            'student_number' => 'EL-2026-101',
            'first_name' => 'Awa',
            'last_name' => 'Traoré',
        ])->json('data.id');

        $parent1 = User::factory()->create(['role' => 'parent']);
        $parent2 = User::factory()->create(['role' => 'parent']);

        $link1 = $this->postJson('/api/parent-students', [
            'parent_id' => $parent1->id,
            'student_id' => $studentId,
            'relationship' => 'mère',
            'is_primary_contact' => true,
        ]);

        $link1->assertCreated()
            ->assertJsonPath('data.is_primary_contact', true);

        // Duplicate (parent_id, student_id) pair is rejected
        $this->postJson('/api/parent-students', [
            'parent_id' => $parent1->id,
            'student_id' => $studentId,
        ])->assertUnprocessable();

        // Linking second parent as primary contact unsets the first
        $link2 = $this->postJson('/api/parent-students', [
            'parent_id' => $parent2->id,
            'student_id' => $studentId,
            'relationship' => 'père',
            'is_primary_contact' => true,
        ]);

        $link2->assertCreated()
            ->assertJsonPath('data.is_primary_contact', true);

        $this->assertDatabaseHas('parent_students', [
            'id' => $link1->json('data.id'),
            'is_primary_contact' => false,
        ]);

        $this->getJson("/api/parent-students?student_id={$studentId}")
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->deleteJson('/api/parent-students/'.$link2->json('data.id'))
            ->assertOk();
    }
}
