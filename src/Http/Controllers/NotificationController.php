<?php

namespace Bytezoro\Notify\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController
{
    public function index(Request $request): JsonResponse
    {
        $perPage = max(1, min(
            (int) $request->query('per_page', config('notifications.api.per_page', 20)),
            100,
        ));

        $user = $request->user();
        $query = $user->notifications()->latest();

        $status = $request->query('status');
        if ($status === 'unread' || $request->boolean('unread')) {
            $query->whereNull('read_at');
        } elseif ($status === 'read') {
            $query->whereNotNull('read_at');
        }

        $notifications = $query->paginate($perPage);

        return response()->json(array_merge($notifications->toArray(), [
            'unread_count' => $user->unreadNotifications()->count(),
        ]));
    }

    public function unreadCount(Request $request): JsonResponse
    {
        return response()->json([
            'unread_count' => $request->user()->unreadNotifications()->count(),
        ]);
    }

    public function markAsRead(Request $request, string $id): JsonResponse
    {
        $notification = $request->user()
            ->notifications()
            ->whereKey($id)
            ->firstOrFail();

        $notification->markAsRead();

        return response()->json(['data' => $notification->fresh()]);
    }

    public function markAsUnread(Request $request, string $id): JsonResponse
    {
        $notification = $request->user()
            ->notifications()
            ->whereKey($id)
            ->firstOrFail();

        $notification->markAsUnread();

        return response()->json(['data' => $notification->fresh()]);
    }

    public function markAllAsRead(Request $request): JsonResponse
    {
        $request->user()
            ->unreadNotifications()
            ->update(['read_at' => now()]);

        return response()->json(['message' => 'All notifications marked as read.']);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $notification = $request->user()
            ->notifications()
            ->whereKey($id)
            ->firstOrFail();

        $notification->delete();

        return response()->json(['message' => 'Notification deleted.']);
    }

    public function destroyAll(Request $request): JsonResponse
    {
        $query = $request->user()->notifications();

        if ($request->query('status') === 'read' || $request->boolean('read_only')) {
            $query->whereNotNull('read_at');
        }

        $query->delete();

        return response()->json(['message' => 'Notifications deleted.']);
    }
}
