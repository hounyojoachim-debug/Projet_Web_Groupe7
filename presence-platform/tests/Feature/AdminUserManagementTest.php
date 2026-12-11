<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminUserManagementTest extends TestCase
{
    use RefreshDatabase;

    private function payload(string $email, string $role): array
    {
        return [
            'name' => ucfirst($role).' Exemple',
            'email' => $email,
            'role' => $role,
            'password' => 'SecurePass123',
            'password_confirmation' => 'SecurePass123',
        ];
    }

    public function test_admin_can_create_direction_but_not_teacher_accounts(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));

        $this->postJson('/api/admin/users', $this->payload('direction@example.test', 'direction'))
            ->assertCreated()->assertJsonPath('data.role', 'direction');
        $createdDirection = User::where('email', 'direction@example.test')->firstOrFail();
        $this->assertSame('staff_account_created', $createdDirection->notifications()->firstOrFail()->data['category']);
        $this->postJson('/api/admin/users', $this->payload('teacher@example.test', 'teacher'))
            ->assertUnprocessable();
    }

    public function test_direction_can_create_direction_and_teacher_accounts(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'direction']));

        $this->postJson('/api/admin/users', $this->payload('direction2@example.test', 'direction'))
            ->assertCreated()->assertJsonPath('data.role', 'direction');
        $this->postJson('/api/admin/users', $this->payload('teacher@example.test', 'teacher'))
            ->assertCreated()->assertJsonPath('data.role', 'teacher');
    }

    public function test_admin_and_direction_can_delete_other_non_admin_accounts_but_not_self_or_an_admin(): void
    {
        $direction = User::factory()->create(['role' => 'direction']);
        $teacher = User::factory()->create(['role' => 'teacher']);
        $admin = User::factory()->create(['role' => 'admin']);

        Sanctum::actingAs($admin);
        $this->deleteJson('/api/admin/users/'.$admin->id)->assertStatus(409);
        $this->deleteJson('/api/admin/users/'.$teacher->id)->assertOk();
        $this->assertDatabaseMissing('users', ['id' => $teacher->id]);

        Sanctum::actingAs($direction);
        $this->deleteJson('/api/admin/users/'.$direction->id)->assertStatus(409);
        $this->deleteJson('/api/admin/users/'.$admin->id)->assertStatus(409);
    }

    public function test_admin_and_direction_can_list_users_with_profile_and_parent_link_state(): void
    {
        $classYear = \App\Models\AcademicYear::create([
            'name' => '2026-2027',
            'starts_on' => '2026-09-01',
            'ends_on' => '2027-06-30',
        ]);
        $class = \App\Models\SchoolClass::create([
            'academic_year_id' => $classYear->id,
            'name' => '5e A',
            'level' => 'secondary',
            'grade' => '5e',
        ]);
        $studentUser = User::factory()->create(['role' => 'student', 'name' => 'Compte Élève']);
        $parent = User::factory()->create(['role' => 'parent', 'name' => 'Parent Test']);
        \App\Models\Student::create([
            'user_id' => $studentUser->id,
            'school_class_id' => $class->id,
            'student_number' => 'EL-2026-501',
            'first_name' => 'Awa',
            'last_name' => 'Test',
        ]);
        $orphanStudent = \App\Models\Student::create([
            'school_class_id' => $class->id,
            'student_number' => 'EL-2026-502',
            'first_name' => 'Moussa',
            'last_name' => 'Test',
        ]);
        $parent->children()->attach($orphanStudent->id, ['relationship' => 'parent']);

        Sanctum::actingAs(User::factory()->create(['role' => 'teacher']));
        $this->getJson('/api/admin/users')->assertForbidden();

        foreach (['admin', 'direction'] as $role) {
            Sanctum::actingAs(User::factory()->create(['role' => $role]));
            $this->getJson('/api/admin/users?role=student&student_profile=missing')
                ->assertOk()->assertJsonPath('meta.total', 0);
            $this->getJson('/api/admin/users?search=Compte%20Élève')
                ->assertOk()->assertJsonPath('data.0.student_profile.student_number', 'EL-2026-501');
            $this->getJson('/api/admin/users?role=parent&parent_links=present')
                ->assertOk()->assertJsonPath('data.0.parent_links.0.student.student_number', 'EL-2026-502');
        }
    }
}
