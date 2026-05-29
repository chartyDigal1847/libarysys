<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use App\Support\PortalIdentity;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $identity = PortalIdentity::fromRequest($request);
        if (! $identity) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        $notifications = Notification::forUser($identity['id'])
            ->latest()
            ->paginate((int) $request->query('per_page', 20));

        return response()->json([
            'data'         => $notifications->items(),
            'unread_count' => Notification::forUser($identity['id'])->unread()->count(),
            'meta'         => [
                'current_page' => $notifications->currentPage(),
                'last_page'    => $notifications->lastPage(),
                'per_page'     => $notifications->perPage(),
                'total'        => $notifications->total(),
            ],
        ]);
    }

    public function markRead(Request $request, Notification $notification): JsonResponse
    {
        $identity = PortalIdentity::fromRequest($request);
        if (! $identity || $notification->deoris_user_id !== $identity['id']) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $notification->update(['is_read' => true, 'read_at' => Carbon::now()]);

        return response()->json($notification);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $identity = PortalIdentity::fromRequest($request);
        if (! $identity) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        Notification::forUser($identity['id'])
            ->unread()
            ->update(['is_read' => true, 'read_at' => Carbon::now()]);

        return response()->json(['message' => 'All notifications marked as read.']);
    }
}
