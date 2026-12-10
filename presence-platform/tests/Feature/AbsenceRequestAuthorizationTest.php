<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AbsenceRequest;
use App\Models\Course;
use App\Models\Schedule;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AbsenceRequestAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_and_parent_can_create_only_requests_for_their_students(): void
    {
        [$studentUser, $student, $otherStudent, $parent] = $this->students();
        $payload = ['student_id' => $student->id, 'requested_by' => $otherStudent->user_id, 'type' => 'justification', 'reason' => 'Rendez-vous médical'];

        Sanctum::actingAs($studentUser);
        $this->postJson('/api/absence-requests', $payload)->assertCreated()->assertJsonPath('data.requested_by', $studentUser->id);
        $this->postJson('/api/absence-requests', array_merge($payload, ['student_id' => $otherStudent->id]))->assertForbidden();
        $this->getJson('/api/absence-requests')->assertOk()->assertJsonCount(1, 'data');

        Sanctum::actingAs($parent);
        $parent->children()->attach($student->id, ['relationship' => 'parent']);
        $this->postJson('/api/absence-requests', $payload)->assertCreated()->assertJsonPath('data.requested_by', $parent->id);
        $this->getJson('/api/absence-requests')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/absence-requests/1')->assertOk();
        $this->getJson('/api/absence-requests/2')->assertOk();
    }

    public function test_only_direction_can_review_and_requester_and_reviewer_are_server_assigned(): void
    {
        [$studentUser, $student] = $this->students();
        $request = AbsenceRequest::create(['student_id' => $student->id, 'requested_by' => $studentUser->id, 'type' => 'permission', 'reason' => 'Absence prévue', 'status' => 'pending']);

        Sanctum::actingAs(User::factory()->create(['role' => 'teacher']));
        $this->patchJson('/api/absence-requests/'.$request->id.'/review', ['status' => 'approved'])->assertForbidden();

        $direction = User::factory()->create(['role' => 'direction']);
        Sanctum::actingAs($direction);
        $this->patchJson('/api/absence-requests/'.$request->id.'/review', ['status' => 'approved', 'reviewed_by' => $studentUser->id])->assertOk()->assertJsonPath('data.reviewed_by', $direction->id);
    }

    public function test_parent_and_student_cannot_read_another_students_request(): void
    {
        [$studentUser, $student, $otherStudent, $parent] = $this->students();
        $request = AbsenceRequest::create(['student_id' => $otherStudent->id, 'requested_by' => $otherStudent->user_id, 'type' => 'dispute', 'reason' => 'Erreur de présence', 'status' => 'pending']);

        Sanctum::actingAs($studentUser);
        $this->getJson('/api/absence-requests/'.$request->id)->assertNotFound();
        Sanctum::actingAs($parent);
        $this->getJson('/api/absence-requests/'.$request->id)->assertNotFound();
    }

    private function students(): array
    {
        $year = AcademicYear::create(['name' => '2026-2027', 'starts_on' => '2026-09-01', 'ends_on' => '2027-06-30']);
        $class = SchoolClass::create(['academic_year_id' => $year->id, 'name' => '6e A', 'level' => 'secondary', 'grade' => '6e']);
        $studentUser = User::factory()->create(['role' => 'student']);
        $otherUser = User::factory()->create(['role' => 'student']);
        $parent = User::factory()->create(['role' => 'parent']);
        $student = Student::create(['user_id' => $studentUser->id, 'school_class_id' => $class->id, 'student_number' => 'ST-001', 'first_name' => 'Awa', 'last_name' => 'Test']);
        $other = Student::create(['user_id' => $otherUser->id, 'school_class_id' => $class->id, 'student_number' => 'ST-002', 'first_name' => 'Moussa', 'last_name' => 'Test']);
        return [$studentUser, $student, $other, $parent];
    }
}
