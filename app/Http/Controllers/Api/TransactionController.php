<?php

namespace App\Http\Controllers\Api;

use App\Events\BookBorrowed;
use App\Events\BookReturned;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Book;
use App\Models\InventoryLog;
use App\Models\Notification;
use App\Models\Penalty;
use App\Models\Transaction;
use App\Support\PortalIdentity;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TransactionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $identity = PortalIdentity::fromRequest($request);
        if (! $identity) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        $query = Transaction::with('book');

        if ($identity['role'] === 'student') {
            $query->where('deoris_user_id', $identity['id']);
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('user_name', 'like', "%{$search}%")
                  ->orWhere('user_email', 'like', "%{$search}%")
                  ->orWhereHas('book', fn ($b) => $b->where('title', 'like', "%{$search}%"));
            });
        }

        $transactions = $query->latest()
            ->paginate((int) $request->query('per_page', 20));

        return response()->json([
            'data' => $transactions->map(fn ($t) => $this->mapTransaction($t)),
            'meta' => [
                'current_page' => $transactions->currentPage(),
                'last_page'    => $transactions->lastPage(),
                'per_page'     => $transactions->perPage(),
                'total'        => $transactions->total(),
            ],
        ]);
    }

    public function borrow(Request $request): JsonResponse
    {
        $identity = PortalIdentity::fromRequest($request);
        if (! $identity) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        $validated = $request->validate([
            'deoris_user_id' => 'required|integer|min:1',
            'user_name'      => 'required|string|max:255',
            'user_email'     => 'required|email|max:255',
            'book_id'        => 'required|exists:books,id',
        ]);

        // Students can only borrow for themselves
        if ($identity['role'] === 'student' && (int) $validated['deoris_user_id'] !== $identity['id']) {
            return response()->json(['message' => 'Students may only borrow for their own account.'], 403);
        }

        $transaction = DB::transaction(function () use ($validated, $identity) {
            $book = Book::whereKey($validated['book_id'])->lockForUpdate()->firstOrFail();

            if ($book->available_copies < 1) {
                throw ValidationException::withMessages(['book_id' => 'This book is currently not available.']);
            }

            $unpaidPenalties = Penalty::where('deoris_user_id', $validated['deoris_user_id'])
                ->where('status', 'unpaid')
                ->count();
            if ($unpaidPenalties > 0) {
                throw ValidationException::withMessages(['deoris_user_id' => 'You have unpaid penalties. Please settle them before borrowing.']);
            }

            $overdueCount = Transaction::where('deoris_user_id', $validated['deoris_user_id'])
                ->whereIn('status', [Transaction::STATUS_OVERDUE, Transaction::STATUS_PENALIZED])
                ->count();
            if ($overdueCount > 0) {
                throw ValidationException::withMessages(['deoris_user_id' => 'You have overdue books. Please return them before borrowing.']);
            }

            $activeCount = Transaction::where('deoris_user_id', $validated['deoris_user_id'])
                ->whereIn('status', [
                    Transaction::STATUS_BORROWED,
                    Transaction::STATUS_OVERDUE,
                    Transaction::STATUS_PENALIZED,
                    Transaction::STATUS_REQUESTED,
                ])
                ->count();
            if ($activeCount >= 3) {
                throw ValidationException::withMessages(['deoris_user_id' => 'Borrowing limit reached (max 3 books at a time).']);
            }

            $availBefore = $book->available_copies;
            $book->decrement('available_copies');
            $book->refresh();

            $transaction = Transaction::create([
                'deoris_user_id' => $validated['deoris_user_id'],
                'user_name'      => $validated['user_name'],
                'user_email'     => strtolower($validated['user_email']),
                'book_id'        => $book->id,
                'borrow_date'    => Carbon::today(),
                'due_date'       => Carbon::today()->addDays(7),
                'status'         => Transaction::STATUS_BORROWED,
            ]);

            InventoryLog::record($book, 'borrowed', $book->quantity, $availBefore, $identity['id']);

            return $transaction->load('book');
        });

        BookBorrowed::dispatch($transaction);

        Notification::send(
            $transaction->deoris_user_id,
            'book_borrowed',
            'Book Borrowed',
            "You have borrowed \"{$transaction->book?->title}\". Due date: {$transaction->due_date->format('M d, Y')}.",
            ['transaction_id' => $transaction->id, 'due_date' => $transaction->due_date->toDateString()]
        );

        ActivityLog::record("Borrowed: \"{$transaction->book?->title}\" by {$transaction->user_name}", 'blue');

        return response()->json($this->mapTransaction($transaction), 201);
    }

    public function return(Request $request, Transaction $transaction): JsonResponse
    {
        $identity = PortalIdentity::fromRequest($request);
        if (! $this->canManage($identity)) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $transaction = DB::transaction(function () use ($transaction, $identity) {
            $transaction = Transaction::whereKey($transaction->id)->lockForUpdate()->firstOrFail();

            if (! $transaction->isActive()) {
                throw ValidationException::withMessages(['transaction' => 'This transaction is already closed.']);
            }

            $book = Book::withTrashed()->whereKey($transaction->book_id)->lockForUpdate()->first();
            $availBefore = $book?->available_copies ?? 0;

            $transaction->update([
                'status'      => Transaction::STATUS_RETURNED,
                'return_date' => Carbon::today(),
            ]);

            if ($book && $book->available_copies < $book->quantity) {
                $book->increment('available_copies');
                $book->refresh();
                InventoryLog::record($book, 'returned', $book->quantity, $availBefore, $identity['id']);
            }

            return $transaction->load('book');
        });

        BookReturned::dispatch($transaction);

        \App\Http\Controllers\Api\ClearCheckController::invalidateCache($transaction->deoris_user_id);

        Notification::send(
            $transaction->deoris_user_id,
            'book_returned',
            'Book Returned',
            "Your return of \"{$transaction->book?->title}\" has been processed. Thank you!",
            ['transaction_id' => $transaction->id]
        );

        ActivityLog::record("Returned: \"{$transaction->book?->title}\" by {$transaction->user_name}", 'green');

        return response()->json($this->mapTransaction($transaction));
    }

    public function renew(Request $request, Transaction $transaction): JsonResponse
    {
        $identity = PortalIdentity::fromRequest($request);
        if (! $this->canManage($identity)) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        if ($transaction->status !== Transaction::STATUS_BORROWED) {
            return response()->json(['message' => 'Only active borrowed books can be renewed.'], 422);
        }

        if ($transaction->renewal_count >= 2) {
            return response()->json(['message' => 'Maximum renewals (2) reached.'], 422);
        }

        $transaction->update([
            'due_date'      => Carbon::today()->addDays(7),
            'renewal_count' => $transaction->renewal_count + 1,
        ]);

        $transaction->load('book');
        ActivityLog::record("Renewed: \"{$transaction->book?->title}\" for {$transaction->user_name}", 'amber');

        return response()->json($this->mapTransaction($transaction));
    }

    public function destroy(Request $request, Transaction $transaction): JsonResponse
    {
        $identity = PortalIdentity::fromRequest($request);
        if (! $identity || $identity['role'] !== 'admin') {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $transaction->delete();
        ActivityLog::record('Transaction deleted', 'red');

        return response()->json(null, 204);
    }

    public function history(Request $request): JsonResponse
    {
        $identity = PortalIdentity::fromRequest($request);
        if (! $identity) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        $query = Transaction::with('book')
            ->where('deoris_user_id', $identity['id'])
            ->latest();

        $transactions = $query->paginate((int) $request->query('per_page', 20));

        return response()->json([
            'data' => $transactions->map(fn ($t) => $this->mapTransaction($t)),
            'meta' => [
                'current_page' => $transactions->currentPage(),
                'last_page'    => $transactions->lastPage(),
                'per_page'     => $transactions->perPage(),
                'total'        => $transactions->total(),
            ],
        ]);
    }

    private function mapTransaction(Transaction $t): array
    {
        return [
            'id'             => $t->id,
            'deoris_user_id' => $t->deoris_user_id,
            'user_name'      => $t->user_name,
            'user_email'     => $t->user_email,
            'book_id'        => $t->book_id,
            'book_title'     => $t->book?->title ?? 'Unknown',
            'borrow_date'    => $t->borrow_date?->toDateString(),
            'due_date'       => $t->due_date?->toDateString(),
            'return_date'    => $t->return_date?->toDateString(),
            'status'         => $t->status,
            'renewal_count'  => $t->renewal_count,
            'penalty_amount' => (float) $t->penalty_amount,
        ];
    }

    private function canManage(?array $identity): bool
    {
        return $identity && in_array($identity['role'], ['admin', 'librarian'], true);
    }
}
