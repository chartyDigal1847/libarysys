<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Notification;
use App\Models\Penalty;
use App\Support\PortalIdentity;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PenaltyController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $identity = PortalIdentity::fromRequest($request);
        if (! $identity) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        $query = Penalty::with('transaction.book');

        if ($identity['role'] === 'student') {
            $query->where('deoris_user_id', $identity['id']);
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('user_name', 'like', "%{$search}%")
                  ->orWhere('user_email', 'like', "%{$search}%");
            });
        }

        $penalties = $query->latest()->paginate((int) $request->query('per_page', 20));

        return response()->json([
            'data' => $penalties->map(fn ($p) => $this->mapPenalty($p)),
            'meta' => [
                'current_page' => $penalties->currentPage(),
                'last_page'    => $penalties->lastPage(),
                'per_page'     => $penalties->perPage(),
                'total'        => $penalties->total(),
            ],
        ]);
    }

    public function show(Request $request, Penalty $penalty): JsonResponse
    {
        $identity = PortalIdentity::fromRequest($request);
        if (! $identity) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        if ($identity['role'] === 'student' && $penalty->deoris_user_id !== $identity['id']) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        return response()->json($this->mapPenalty($penalty->load('transaction.book')));
    }

    public function markPaid(Request $request, Penalty $penalty): JsonResponse
    {
        $identity = PortalIdentity::fromRequest($request);
        if (! $this->canManage($identity)) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        if ($penalty->status !== 'unpaid') {
            return response()->json(['message' => 'Penalty is already ' . $penalty->status . '.'], 422);
        }

        $penalty->update([
            'status'    => 'paid',
            'paid_date' => Carbon::today(),
        ]);

        \App\Http\Controllers\Api\ClearCheckController::invalidateCache($penalty->deoris_user_id);

        Notification::send(
            $penalty->deoris_user_id,
            'penalty_paid',
            'Penalty Paid',
            "Your penalty of ₱{$penalty->amount} has been marked as paid. Thank you!",
            ['penalty_id' => $penalty->id]
        );

        ActivityLog::record("Penalty paid: ₱{$penalty->amount} by {$penalty->user_name}", 'green');

        return response()->json($this->mapPenalty($penalty));
    }

    public function waive(Request $request, Penalty $penalty): JsonResponse
    {
        $identity = PortalIdentity::fromRequest($request);
        if (! $identity || $identity['role'] !== 'admin') {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $validated = $request->validate([
            'notes' => 'nullable|string|max:500',
        ]);

        $penalty->update([
            'status' => 'waived',
            'notes'  => $validated['notes'] ?? 'Waived by admin',
        ]);

        ActivityLog::record("Penalty waived: ₱{$penalty->amount} for {$penalty->user_name}", 'amber');

        return response()->json($this->mapPenalty($penalty));
    }

    public function summary(Request $request): JsonResponse
    {
        $identity = PortalIdentity::fromRequest($request);
        if (! $identity) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        $query = Penalty::query();
        if ($identity['role'] === 'student') {
            $query->where('deoris_user_id', $identity['id']);
        }

        return response()->json([
            'total_unpaid'  => (clone $query)->where('status', 'unpaid')->sum('amount'),
            'total_paid'    => (clone $query)->where('status', 'paid')->sum('amount'),
            'total_waived'  => (clone $query)->where('status', 'waived')->sum('amount'),
            'count_unpaid'  => (clone $query)->where('status', 'unpaid')->count(),
            'count_paid'    => (clone $query)->where('status', 'paid')->count(),
        ]);
    }

    private function mapPenalty(Penalty $p): array
    {
        return [
            'id'             => $p->id,
            'transaction_id' => $p->transaction_id,
            'deoris_user_id' => $p->deoris_user_id,
            'user_name'      => $p->user_name,
            'user_email'     => $p->user_email,
            'amount'         => (float) $p->amount,
            'reason'         => $p->reason,
            'status'         => $p->status,
            'issued_date'    => $p->issued_date?->toDateString(),
            'paid_date'      => $p->paid_date?->toDateString(),
            'notes'          => $p->notes,
            'book_title'     => $p->transaction?->book?->title,
        ];
    }

    private function canManage(?array $identity): bool
    {
        return $identity && in_array($identity['role'], ['admin', 'librarian'], true);
    }
}
