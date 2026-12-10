<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ApiResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuthEndpointsTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_registration_creates_only_student_or_parent_accounts(): void
    {
        $this->postJson('/api/register', [
            'name' => 'Amina Test',
            'email' => 'amina@example.test',
            'password' => 'StrongPass123',
            'password_confirmation' => 'StrongPass123',
            'role' => 'admin',
        ])->assertUnprocessable();

        $response = $this->postJson('/api/register', [
            'name' => 'Amina Test',
            'email' => 'amina@example.test',
            'password' => 'StrongPass123',
            'password_confirmation' => 'StrongPass123',
        ]);

        $response->assertCreated()->assertJsonPath('data.user.role', 'student')->assertJsonStructure(['data' => ['token', 'user']]);
        $this->assertDatabaseHas('users', ['email' => 'amina@example.test', 'role' => 'student']);
    }

    public function test_authenticated_user_can_update_profile_but_not_role(): void
    {
        $user = User::factory()->create(['role' => 'parent']);
        Sanctum::actingAs($user);

        $this->patchJson('/api/user', [
            'name' => 'Updated Parent',
            'phone' => '+229 90000000',
            'role' => 'admin',
        ])->assertOk()->assertJsonPath('data.name', 'Updated Parent')->assertJsonPath('data.role', 'parent');

        $this->assertDatabaseHas('users', ['id' => $user->id, 'name' => 'Updated Parent', 'role' => 'parent']);
    }

    public function test_forgot_password_sends_reset_notification_without_exposing_account_existence(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->postJson('/api/forgot-password', ['email' => $user->email])
            ->assertOk()
            ->assertJsonPath('data', null);

        Notification::assertSentTo($user, ApiResetPasswordNotification::class);
        $this->postJson('/api/forgot-password', ['email' => 'missing@example.test'])->assertOk();
    }

    public function test_password_reset_updates_hash_and_invalidates_existing_tokens(): void
    {
        $user = User::factory()->create();
        $user->createToken('existing-device');
        $token = Password::createToken($user);

        $this->postJson('/api/reset-password', [
            'email' => $user->email,
            'token' => $token,
            'password' => 'NewStrongPass123',
            'password_confirmation' => 'NewStrongPass123',
        ])->assertOk();

        $this->assertTrue(Hash::check('NewStrongPass123', $user->fresh()->password));
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $user->id]);
    }
}
