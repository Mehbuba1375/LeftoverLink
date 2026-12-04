<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class NotificationController extends Controller
{
    /**
     * Return paginated notifications belonging exclusively to the authenticated user.
     */
    public function index(Request $request)
    {
        $user = auth()->user();

        $notifications = $user->notifications()
            ->latest('created_at')
            ->paginate(10);

        $unreadCount = $user->unreadNotifications()->count();

        $items = $notifications->getCollection()->map(function ($notification) {
            $data = is_array($notification->data) ? $notification->data : [];

            return [
                'id' => $notification->id,
                'title' => $data['title'] ?? 'Notification',
                'message' => $data['message'] ?? '',
                'type' => $data['type'] ?? 'general',
                'related_type' => $data['related_type'] ?? null,
                'related_id' => $data['related_id'] ?? null,
                'action_url' => $data['action_url'] ?? null,
                'read_at' => $notification->read_at?->toIso8601String(),
                'is_unread' => $notification->read_at === null,
                'time_ago' => $notification->created_at?->diffForHumans() ?? '',
                'created_at' => $notification->created_at?->format('M d, Y h:i A') ?? '',
            ];
        })->values();

        return response()->json([
            'unread_count' => $unreadCount,
            'notifications' => $items,
            'current_page' => $notifications->currentPage(),
            'has_more' => $notifications->hasMorePages(),
        ]);
    }

    /**
     * Mark a single notification belonging to the authenticated user as read.
     */
    public function markAsRead(Request $request, string $notificationId)
    {
        $user = auth()->user();

        $notification = $user->notifications()->where('id', $notificationId)->first();
        if (!$notification) {
            if ($request->wantsJson()) {
                return response()->json(['message' => 'Notification not found.'], 404);
            }
            abort(404);
        }

        if ($notification->read_at === null) {
            $notification->markAsRead();
        }

        $actionUrl = is_array($notification->data) ? ($notification->data['action_url'] ?? null) : null;
        $unreadCount = $user->unreadNotifications()->count();

        if ($request->wantsJson()) {
            return response()->json([
                'message' => 'Notification marked as read.',
                'unread_count' => $unreadCount,
                'action_url' => $actionUrl,
            ]);
        }

        return $actionUrl ? redirect($actionUrl) : back();
    }

    /**
     * Mark all unread notifications belonging to the authenticated user as read.
     */
    public function markAllAsRead(Request $request)
    {
        $user = auth()->user();
        $user->unreadNotifications()->update(['read_at' => now()]);

        if ($request->wantsJson()) {
            return response()->json([
                'message' => 'All notifications marked as read.',
                'unread_count' => 0,
            ]);
        }

        return back()->with('success', 'All notifications marked as read.');
    }
}
