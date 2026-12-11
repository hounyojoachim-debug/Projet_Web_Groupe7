<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class NotificationEndpointsTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_filter_and_manage_only_their_notifications(): void
    {
        $parent = User::factory()->create(['role' => 'parent']);
        $otherParent = User::factory()->create(['role' => 'parent']);
        $notification = $this->createNotification($parent);
        $otherNotification = $this->createNotification($otherParent);

        Sanctum::actingAs($parent);

        $this->getJson('/api/notifications?status=unread')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.data.category', 'student_absence');
        $this->getJson('/api/notifications/unread-count')->assertOk()->assertJsonPath('data.count', 1);
        $this->getJson('/api/notifications/'.$otherNotification->id)->assertNotFound();

        $this->patchJson('/api/notifications/'.$notification->id.'/read')
            ->assertOk()->assertJsonPath('data.is_read', true);
        $this->getJson('/api/notifications?status=read')->assertOk()->assertJsonPath('meta.total', 1);
        $this->patchJson('/api/notifications/'.$notification->id.'/unread')
            ->assertOk()->assertJsonPath('data.is_read', false);
        $this->patchJson('/api/notifications/read-all')
            ->assertOk()->assertJsonPath('data.updated', 1);
        $this->getJson('/api/notifications/unread-count')->assertOk()->assertJsonPath('data.count', 0);
        $this->deleteJson('/api/notifications/'.$notification->id)->assertOk();
        $this->deleteJson('/api/notifications')->assertOk()->assertJsonPath('data.deleted', 0);
    }

    public function test_notification_endpoints_require_authentication(): void
    {
        $this->getJson('/api/notifications')->assertUnauthorized();
        $this->getJson('/api/notifications/unread-count')->assertUnauthorized();
    }

    private function createNotification(User $user)
    {
        return $user->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => 'App\\Notifications\\StudentAbsenceNotification',
            'data' => [
                'category' => 'student_absence',
                'title' => 'Absence signalée',
                'message' => 'Un élève a été marqué absent.',
                'student' => ['id' => 10, 'name' => 'Awa Test'],
                'consecutive_absences' => 1,
                'consecutive_absence_alert' => false,
            ],
        ]);
    }
}
