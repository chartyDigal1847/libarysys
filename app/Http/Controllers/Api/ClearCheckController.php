<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Penalty;
use App\Models\Transaction;
use App\Support\PortalIdentity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class ClearCheckController extends Controller
{
    /**
     * Clearance validation endpoint — called by ClearCheck via API.
     * Returns whether a user has any outstanding library obligations.
     */
    public function validate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'deoris_user_id' => 'required|integer|min:1',
        ]);

        $userId = (int) $validated['deoris_user_id'];

        // Cache for 5 minutes to reduce DB load
        $cacheKey = "clearcheck_library_{$userId}";
        $result   = Cache::remember($cacheKey, 300, function () use ($userId) {
            $activeBorrows = Transaction::where('deoris_user_id', $userId)
                ->whereIn('status', [
                    Transaction::STATUS_BORROWED,
                    Transaction::STATUS_OVERDUE,
                    Transaction::STATUS_PENALIZED,
                    Transaction::STATUS_REQUESTED,
                ])
                ->count();

            $unpaidPenalties = Penalty::where('deoris_user_id', $userId)
                ->where('status', 'unpaid')
                ->sum('amount');

            $unpaidCount = Penalty::where('deoris_user_id', $userId)
                ->where('status', 'unpaid')
                ->count();

            $cleared = $activeBorrows === 0 && $unpaidCount === 0;

            return [
                'deoris_user_id'   => $userId,
                'cleared'          => $cleared,
                'active_borrows'   => $activeBorrows,
                'unpaid_penalties' => $unpaidCount,
                'total_penalty'    => (float) $unpaidPenalties,
                'source'           => 'LibrarySys',
                'checked_at'       => now()->toIso8601String(),
            ];
        });

        return response()->json($result);
    }

    /**
     * Invalidate cached clearance for a user (called after return/payment).
     */
    public static function invalidateCache(int $userId): void
    {
        Cache::forget("clearcheck_library_{$userId}");
    }
}
