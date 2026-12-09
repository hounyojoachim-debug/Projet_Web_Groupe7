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

    public function test_only_direction_can_delete_users_and_admin_cannot_delete_self_or_an_admin(): void
    {
        $direction = User::factory()->create(['role' => 'direction']);
        $teacher = User::factory()->create(['role' => 'teacher']);
        $admin = User::factory()->create(['role' => 'admin']);

        Sanctum::actingAs($admin);
        $this->deleteJson('/api/admin/users/'.$teacher->id)->assertForbidden();

        Sanctum::actingAs($direction);
        $this->deleteJson('/api/admin/users/'.$direction->id)->assertStatus(409);
        $this->deleteJson('/api/admin/users/'.$admin->id)->assertStatus(409);
        $this->deleteJson('/api/admin/users/'.$teacher->id)->assertOk();
        $this->assertDatabaseMissing('users', ['id' => $teacher->id]);
    }
}
