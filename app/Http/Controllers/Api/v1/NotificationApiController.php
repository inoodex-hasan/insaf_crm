<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Api\BaseApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationApiController extends BaseApiController
{
    /**
     * List the authenticated user's notifications.
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $perPage = $validated['per_page'] ?? 20;

        $notifications = $request->user()
            ->notifications()
            ->latest()
            ->paginate($perPage);

        $notifications->getCollection()->transform(fn ($notification) => [
            'id' => $notification->id,
            'type' => $notification->type,
            'data' => $notification->data,
            'read_at' => $notification->read_at?->toIso8601String(),
            'created_at' => $notification->created_at?->toIso8601String(),
        ]);

        return $this->sendPaginated($notifications, 'Notifications retrieved successfully.');
    }

    /**
     * Return the authenticated user's unread notification count.
     */
    public function unreadCount(Request $request): JsonResponse
    {
        return $this->sendResponse([
            'count' => $request->user()->unreadNotifications()->count(),
        ], 'Unread notification count retrieved successfully.');
    }

    /**
     * Mark one of the authenticated user's notifications as read.
     */
    public function markAsRead(Request $request, string $id): JsonResponse
    {
        $notification = $request->user()->notifications()->findOrFail($id);
        $notification->markAsRead();

        return $this->sendResponse([
            'id' => $notification->id,
            'read_at' => $notification->fresh()->read_at?->toIso8601String(),
        ], 'Notification marked as read.');
    }

    /**
     * Mark all of the authenticated user's unread notifications as read.
     */
    public function markAllAsRead(Request $request): JsonResponse
    {
        $updated = $request->user()
            ->unreadNotifications()
            ->update(['read_at' => now()]);

        return $this->sendResponse([
            'updated' => $updated,
        ], 'All notifications marked as read.');
    }
}
