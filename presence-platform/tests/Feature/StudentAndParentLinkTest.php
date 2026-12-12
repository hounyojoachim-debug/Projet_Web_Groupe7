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
        $studentUser = User::factory()->create(['role' => 'student']);
        $studentId = $this->postJson('/api/students', [
            'user_id' => $studentUser->id,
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
        $this->assertSame('parent_link_created', $parent1->notifications()->firstOrFail()->data['category']);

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
        $this->assertSame(1, $parent2->notifications()->count());
        $this->assertSame(3, $studentUser->notifications()->count());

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

    public function test_student_profiles_and_parent_links_require_matching_account_roles(): void
    {
        $class = $this->createClass();
        $teacher = User::factory()->create(['role' => 'teacher']);
        $studentUser = User::factory()->create(['role' => 'student']);
        $parentUser = User::factory()->create(['role' => 'parent']);

        $this->postJson('/api/students', [
            'user_id' => $teacher->id,
            'school_class_id' => $class->id,
            'student_number' => 'EL-2026-501',
            'first_name' => 'Compte',
            'last_name' => 'Professeur',
        ])->assertUnprocessable();

        $studentId = $this->postJson('/api/students', [
            'user_id' => $studentUser->id,
            'school_class_id' => $class->id,
            'student_number' => 'EL-2026-502',
            'first_name' => 'Awa',
            'last_name' => 'Élève',
        ])->assertCreated()->json('data.id');
        $this->assertSame('student_profile_created', $studentUser->notifications()->firstOrFail()->data['category']);

        $this->postJson('/api/parent-students', [
            'parent_id' => $teacher->id,
            'student_id' => $studentId,
        ])->assertUnprocessable();

        $this->postJson('/api/parent-students', [
            'parent_id' => $parentUser->id,
            'student_id' => $studentId,
        ])->assertCreated();
        $this->assertSame('parent_link_created', $parentUser->notifications()->firstOrFail()->data['category']);
        $this->assertSame(2, $studentUser->notifications()->count());

        $this->deleteJson('/api/students/'.$studentId)->assertOk();
        $this->assertContains('student_profile_deleted', $studentUser->notifications()->get()->pluck('data.category'));
        $this->assertContains('student_profile_deleted', $parentUser->notifications()->get()->pluck('data.category'));
    }

    public function test_class_change_notifies_the_student_and_parents(): void
    {
        $year = AcademicYear::create([
            'name' => '2026-2027',
            'starts_on' => '2026-09-01',
            'ends_on' => '2027-06-30',
            'is_current' => true,
        ]);
        $classA = SchoolClass::create(['academic_year_id' => $year->id, 'name' => '3e A', 'level' => 'secondary', 'grade' => '3e']);
        $classB = SchoolClass::create(['academic_year_id' => $year->id, 'name' => '3e B', 'level' => 'secondary', 'grade' => '3e']);
        $studentUser = User::factory()->create(['role' => 'student']);
        $parent = User::factory()->create(['role' => 'parent']);
        $studentId = $this->postJson('/api/students', [
            'user_id' => $studentUser->id,
            'school_class_id' => $classA->id,
            'student_number' => 'MOVE-001',
            'first_name' => 'Awa',
            'last_name' => 'Test',
        ])->assertCreated()->json('data.id');
        $linkId = $this->postJson('/api/parent-students', [
            'parent_id' => $parent->id,
            'student_id' => $studentId,
            'relationship' => 'parent',
        ])->assertCreated()->json('data.id');

        $studentUser->notifications()->delete();
        $parent->notifications()->delete();

        $this->patchJson('/api/students/'.$studentId, ['school_class_id' => $classB->id])
            ->assertOk()
            ->assertJsonCount(1, 'data.parents');

        $this->assertSame('student_class_changed', $studentUser->notifications()->firstOrFail()->data['category']);
        $this->assertSame('student_class_changed', $parent->notifications()->firstOrFail()->data['category']);

        $this->deleteJson('/api/parent-students/'.$linkId)->assertOk();
        $this->assertContains('parent_link_removed', $parent->notifications()->get()->pluck('data.category'));
    }
}
