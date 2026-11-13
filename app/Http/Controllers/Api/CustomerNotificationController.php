<?php

namespace App\Http\Controllers\Api;

use App\Models\Notification;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerNotificationController extends CatalogController
{
    public function index(Request $request): JsonResponse
    {
        $notifications = Notification::query()
            ->where('user_id', $request->user()->getKey())
            ->where(function ($query): void {
                $query->whereNull('scheduled_at')
                    ->orWhere('scheduled_at', '<=', now());
            })
            ->orderByDesc('notification_id');

        return $this->listing($notifications, $request, 'Notifications retrieved.');
    }

    public function markRead(Request $request, Notification $notification): JsonResponse
    {
        $ownedNotification = Notification::query()
            ->where('user_id', $request->user()->getKey())
            ->whereKey($notification->getKey())
            ->firstOrFail();
        $ownedNotification->update(['is_read' => true]);

        return ApiResponse::success($ownedNotification->refresh(), 'Notification marked as read.');
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $updated = Notification::query()
            ->where('user_id', $request->user()->getKey())
            ->where('is_read', false)
            ->update(['is_read' => true]);

        return ApiResponse::success(['updated_count' => $updated], 'Notifications marked as read.');
    }
}
