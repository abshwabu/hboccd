<?php

namespace App\Field\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

class FieldNotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $items = [];

        foreach ($user->notifications()->latest()->limit(50)->get() as $notification) {
            $readAt = $notification->getAttribute('read_at');
            $createdAt = $notification->getAttribute('created_at');

            $items[] = [
                'id' => $notification->getKey(),
                'type' => $notification->getAttribute('type'),
                'data' => $notification->getAttribute('data'),
                'read_at' => $readAt instanceof CarbonInterface ? $readAt->toIso8601String() : null,
                'created_at' => $createdAt instanceof CarbonInterface ? $createdAt->toIso8601String() : null,
            ];
        }

        return response()->json([
            'unread_count' => $user->unreadNotifications()->count(),
            'notifications' => $items,
        ]);
    }

    public function markRead(Request $request, string $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var DatabaseNotification $notification */
        $notification = $user->notifications()->findOrFail($id);
        $notification->markAsRead();

        return response()->json(['read' => true]);
    }
}
