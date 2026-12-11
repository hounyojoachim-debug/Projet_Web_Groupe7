<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\RespondsWithJson;
use App\Http\Controllers\Controller;
use App\Http\Resources\NotificationResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    use RespondsWithJson;

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['sometimes', 'in:all,unread,read'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $query = $request->user()->notifications()->latest();
        if (($filters['status'] ?? 'all') === 'unread') {
            $query->whereNull('read_at');
        } elseif (($filters['status'] ?? null) === 'read') {
            $query->whereNotNull('read_at');
        }

        $notifications = $query->paginate($filters['per_page'] ?? 20);

        return response()->json([
            'message' => 'Notifications récupérées.',
            'data' => $notifications->getCollection()
                ->map(fn ($notification) => (new NotificationResource($notification))->resolve($request))
                ->values(),
            'meta' => [
                'current_page' => $notifications->currentPage(),
                'last_page' => $notifications->lastPage(),
                'per_page' => $notifications->perPage(),
                'total' => $notifications->total(),
            ],
        ]);
    }

    public function unreadCount(Request $request): JsonResponse
    {
        return $this->successResponse(
            ['count' => $request->user()->unreadNotifications()->count()],
            'Nombre de notifications non lues récupéré.'
        );
    }

    public function show(Request $request, string $notification): JsonResponse
    {
        $item = $request->user()->notifications()->whereKey($notification)->firstOrFail();

        return $this->successResponse(new NotificationResource($item), 'Notification récupérée.');
    }

    public function markAsRead(Request $request, string $notification): JsonResponse
    {
        $item = $request->user()->notifications()->whereKey($notification)->firstOrFail();
        $item->markAsRead();

        return $this->successResponse(new NotificationResource($item->fresh()), 'Notification marquée comme lue.');
    }

    public function markAsUnread(Request $request, string $notification): JsonResponse
    {
        $item = $request->user()->notifications()->whereKey($notification)->firstOrFail();
        $item->markAsUnread();

        return $this->successResponse(new NotificationResource($item->fresh()), 'Notification marquée comme non lue.');
    }

    public function markAllAsRead(Request $request): JsonResponse
    {
        $count = $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return $this->successResponse(['updated' => $count], 'Notifications non lues marquées comme lues.');
    }

    public function destroy(Request $request, string $notification): JsonResponse
    {
        $item = $request->user()->notifications()->whereKey($notification)->firstOrFail();
        $item->delete();

        return $this->successResponse(null, 'Notification supprimée.');
    }

    public function destroyAll(Request $request): JsonResponse
    {
        $count = $request->user()->notifications()->count();
        $request->user()->notifications()->delete();

        return $this->successResponse(['deleted' => $count], 'Notifications supprimées.');
    }
}
