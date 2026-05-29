<?php

namespace App\Http\Controllers;

use App\Events\BookBorrowed;
use App\Events\BookReturned;
use App\Models\ActivityLog;
use App\Models\Book;
use App\Models\InventoryLog;
use App\Models\Notification;
use App\Models\Penalty;
use App\Models\Transaction;
use App\Models\Visit;
use App\Support\PortalIdentity;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LibraryController extends Controller
{
    private function identity(Request $request): ?array
    {
        return PortalIdentity::fromRequest($request);
    }

    private function getRole(Request $request): string
    {
        return $this->identity($request)['role'] ?? 'student';
    }

    private function canManageBooks(string $role): bool
    {
        return in_array($role, ['admin', 'librarian'], true);
    }

    private function canManageVisits(string $role): bool
    {
        return in_array($role, ['admin', 'librarian'], true);
    }

    private function canManageTransactions(string $role): bool
    {
        return in_array($role, ['admin', 'librarian'], true);
    }

    private function isAdmin(string $role): bool
    {
        return $role === 'admin';
    }

    private function borrowerDirectory(): array
    {
        $fromVisits = DB::table('visits')
            ->select('deoris_user_id', 'user_name', 'user_email')
            ->distinct()
            ->get();

        $fromTransactions = DB::table('transactions')
            ->select('deoris_user_id', 'user_name', 'user_email')
            ->distinct()
            ->get();

        $directory = [];
        foreach ($fromVisits->merge($fromTransactions) as $row) {
            $directory[(int) $row->deoris_user_id] = [
                'deoris_user_id' => (int) $row->deoris_user_id,
                'user_name'      => $row->user_name,
                'user_email'     => $row->user_email,
            ];
        }

        return array_values($directory);
    }

    public function bootstrap(Request $request): JsonResponse
    {
        $identity = $this->identity($request);
        if (! $identity) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        $role         = $identity['role'];
        $deorisUserId = $identity['id'];

        $books = Book::orderBy('title')->get()->map(fn ($b) => [
            'id'               => $b->id,
            'title'            => $b->title,
            'author'           => $b->author ?? '',
            'isbn'             => $b->isbn ?? '',
            'category'         => $b->category ?? '',
            'publisher'        => $b->publisher ?? '',
            'year_published'   => $b->year_published,
            'description'      => $b->description ?? '',
            'quantity'         => $b->quantity,
            'available_copies' => $b->available_copies,
        ]);

        $visits = $this->canManageVisits($role)
            ? Visit::latest()->limit(100)->get()->map(fn ($v) => $this->mapVisit($v))
            : collect();

        $txQuery = Transaction::with('book')->latest();
        if ($role === 'student') {
            $txQuery->where('deoris_user_id', $deorisUserId);
        }
        $transactions = $txQuery->limit(100)->get()->map(fn ($t) => $this->mapTransaction($t));

        // Penalties
        $penaltyQuery = Penalty::with('transaction.book')->latest();
        if ($role === 'student') {
            $penaltyQuery->where('deoris_user_id', $deorisUserId);
        }
        $penalties = $penaltyQuery->limit(50)->get()->map(fn ($p) => $this->mapPenalty($p));

        // Notifications for current user
        $notifications = Notification::forUser($deorisUserId)
            ->latest()
            ->limit(20)
            ->get()
            ->map(fn ($n) => [
                'id'      => $n->id,
                'type'    => $n->type,
                'title'   => $n->title,
                'message' => $n->message,
                'is_read' => $n->is_read,
                'at'      => $n->created_at?->toIso8601String(),
            ]);

        $unreadCount = Notification::forUser($deorisUserId)->unread()->count();

        $stats = [
            'total_books'       => Book::count(),
            'available_books'   => Book::where('available_copies', '>', 0)->count(),
            'borrowed_books'    => Transaction::whereIn('status', ['borrowed', 'overdue', 'penalized'])->count(),
            'overdue_books'     => Transaction::whereIn('status', ['overdue', 'penalized'])->count(),
            'today_visits'      => Visit::whereDate('visit_date', Carbon::today())->count(),
            'unpaid_penalties'  => Penalty::where('status', 'unpaid')->count(),
            'my_active_borrows' => $role === 'student'
                ? Transaction::where('deoris_user_id', $deorisUserId)
                    ->whereIn('status', ['borrowed', 'overdue', 'penalized'])
                    ->count()
                : null,
            'my_unpaid_penalties' => $role === 'student'
                ? Penalty::where('deoris_user_id', $deorisUserId)->where('status', 'unpaid')->count()
                : null,
        ];

        $activityLog = $this->canManageTransactions($role)
            ? ActivityLog::orderByDesc('at')->limit(25)->get()->map(fn ($l) => [
                'message' => $l->message,
                'type'    => $l->type,
                'at'      => $l->at?->toIso8601String(),
            ])
            : collect();

        return response()->json([
            'role'              => $role,
            'currentUser'       => $identity,
            'deorisUserId'      => $deorisUserId,
            'books'             => $books,
            'borrowerDirectory' => $this->canManageTransactions($role) ? $this->borrowerDirectory() : [],
            'visits'            => $visits,
            'transactions'      => $transactions,
            'penalties'         => $penalties,
            'notifications'     => $notifications,
            'unreadCount'       => $unreadCount,
            'stats'             => $stats,
            'activityLog'       => $activityLog,
        ]);
    }

    // ── Books ──────────────────────────────────────────────────────────────

    public function storeBook(Request $request): JsonResponse
    {
        if (! $this->canManageBooks($this->getRole($request))) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $validated = $request->validate([
            'title'          => 'required|string|max:255',
            'author'         => 'nullable|string|max:255',
            'isbn'           => 'nullable|string|unique:books',
            'category'       => 'nullable|string|max:100',
            'publisher'      => 'nullable|string|max:255',
            'year_published' => 'nullable|integer|min:1000|max:2100',
            'description'    => 'nullable|string',
            'quantity'       => 'required|integer|min:1',
        ]);

        $validated['available_copies'] = $validated['quantity'];
        $book = Book::create($validated);

        $identity = $this->identity($request);
        InventoryLog::record($book, 'added', 0, 0, $identity['id'] ?? null, 'Initial stock');
        ActivityLog::record("Book added: \"{$book->title}\"", 'green');

        return response()->json($this->mapBook($book), 201);
    }

    public function updateBook(Request $request, Book $book): JsonResponse
    {
        if (! $this->canManageBooks($this->getRole($request))) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $validated = $request->validate([
            'title'          => 'required|string|max:255',
            'author'         => 'nullable|string|max:255',
            'isbn'           => 'nullable|string|unique:books,isbn,' . $book->id,
            'category'       => 'nullable|string|max:100',
            'publisher'      => 'nullable|string|max:255',
            'year_published' => 'nullable|integer|min:1000|max:2100',
            'description'    => 'nullable|string',
            'quantity'       => 'required|integer|min:1',
        ]);

        $qtyBefore   = $book->quantity;
        $availBefore = $book->available_copies;

        $borrowedCopies = max(0, $book->quantity - $book->available_copies);
        if ($validated['quantity'] < $borrowedCopies) {
            return response()->json([
                'message' => "Quantity cannot be less than {$borrowedCopies} borrowed copies.",
            ], 422);
        }

        if ($validated['quantity'] !== $qtyBefore) {
            $validated['available_copies'] = $validated['quantity'] - $borrowedCopies;
        }

        $book->update($validated);
        $identity = $this->identity($request);
        InventoryLog::record($book, 'adjusted', $qtyBefore, $availBefore, $identity['id'] ?? null, 'Book updated');
        ActivityLog::record("Book updated: \"{$book->title}\"", 'blue');

        return response()->json($this->mapBook($book));
    }

    public function destroyBook(Request $request, Book $book): JsonResponse
    {
        if (! $this->isAdmin($this->getRole($request))) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        if ($book->transactions()->whereIn('status', [
            Transaction::STATUS_BORROWED,
            Transaction::STATUS_OVERDUE,
            Transaction::STATUS_PENALIZED,
            Transaction::STATUS_REQUESTED,
        ])->exists()) {
            return response()->json(['message' => 'Cannot delete a book with active borrowing records.'], 422);
        }

        $title = $book->title;
        $book->delete();
        ActivityLog::record("Book deleted: \"{$title}\"", 'red');

        return response()->json(null, 204);
    }

    // ── Visits ─────────────────────────────────────────────────────────────

    public function checkIn(Request $request): JsonResponse
    {
        if (! $this->canManageVisits($this->getRole($request))) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $validated = $request->validate([
            'deoris_user_id' => 'required|integer|min:1',
            'user_name'      => 'required|string|max:255',
            'user_email'     => 'required|email|max:255',
            'purpose'        => 'nullable|string|max:255',
        ]);

        $visit = Visit::create([
            'deoris_user_id' => $validated['deoris_user_id'],
            'user_name'      => $validated['user_name'],
            'user_email'     => strtolower($validated['user_email']),
            'visit_date'     => Carbon::today(),
            'time_in'        => Carbon::now(),
            'purpose'        => $validated['purpose'] ?? null,
        ]);

        ActivityLog::record("Check-in: {$visit->user_name}", 'green');

        return response()->json($this->mapVisit($visit), 201);
    }

    public function checkOut(Request $request, Visit $visit): JsonResponse
    {
        if (! $this->canManageVisits($this->getRole($request))) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $visit->update(['time_out' => Carbon::now()]);
        ActivityLog::record("Check-out: {$visit->user_name}", 'blue');

        return response()->json($this->mapVisit($visit));
    }

    public function destroyVisit(Request $request, Visit $visit): JsonResponse
    {
        if (! $this->isAdmin($this->getRole($request))) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $visit->delete();
        ActivityLog::record('Visit record deleted', 'red');

        return response()->json(null, 204);
    }

    // ── Transactions ───────────────────────────────────────────────────────

    public function borrowBook(Request $request): JsonResponse
    {
        $identity = $this->identity($request);
        if (! $identity) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        $role = $identity['role'];
        $validated = $request->validate([
            'deoris_user_id' => 'required|integer|min:1',
            'user_name'      => 'required|string|max:255',
            'user_email'     => 'required|email|max:255',
            'book_id'        => 'required|exists:books,id',
        ]);

        if ($role === 'student' && (int) $validated['deoris_user_id'] !== $identity['id']) {
            return response()->json(['message' => 'Students may only borrow for their own account.'], 403);
        }

        $transaction = DB::transaction(function () use ($validated, $identity) {
            $book = Book::whereKey($validated['book_id'])->lockForUpdate()->firstOrFail();

            if ($book->available_copies < 1) {
                throw ValidationException::withMessages(['book_id' => 'This book is currently not available.']);
            }

            $unpaidPenalties = Penalty::where('deoris_user_id', $validated['deoris_user_id'])
                ->where('status', 'unpaid')->count();
            if ($unpaidPenalties > 0) {
                throw ValidationException::withMessages(['deoris_user_id' => 'Settle unpaid penalties before borrowing.']);
            }

            $overdueCount = Transaction::where('deoris_user_id', $validated['deoris_user_id'])
                ->whereIn('status', [Transaction::STATUS_OVERDUE, Transaction::STATUS_PENALIZED])->count();
            if ($overdueCount > 0) {
                throw ValidationException::withMessages(['deoris_user_id' => 'Return overdue books before borrowing.']);
            }

            $activeCount = Transaction::where('deoris_user_id', $validated['deoris_user_id'])
                ->whereIn('status', [
                    Transaction::STATUS_BORROWED,
                    Transaction::STATUS_OVERDUE,
                    Transaction::STATUS_PENALIZED,
                    Transaction::STATUS_REQUESTED,
                ])->count();
            if ($activeCount >= 3) {
                throw ValidationException::withMessages(['deoris_user_id' => 'Borrowing limit reached (max 3 books).']);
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
            "You borrowed \"{$transaction->book?->title}\". Due: {$transaction->due_date->format('M d, Y')}.",
            ['transaction_id' => $transaction->id]
        );

        ActivityLog::record("Borrowed: \"{$transaction->book?->title}\" by {$transaction->user_name}", 'blue');

        return response()->json($this->mapTransaction($transaction), 201);
    }

    public function returnBook(Request $request, Transaction $transaction): JsonResponse
    {
        if (! $this->canManageTransactions($this->getRole($request))) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $identity = $this->identity($request);
        $transaction = DB::transaction(function () use ($transaction, $identity) {
            $transaction = Transaction::whereKey($transaction->id)->lockForUpdate()->firstOrFail();

            if (! $transaction->isActive()) {
                throw ValidationException::withMessages(['transaction' => 'Transaction is already closed.']);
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
                InventoryLog::record($book, 'returned', $book->quantity, $availBefore, $identity['id'] ?? null);
            }

            return $transaction->load('book');
        });

        BookReturned::dispatch($transaction);

        // Invalidate ClearCheck cache
        \App\Http\Controllers\Api\ClearCheckController::invalidateCache($transaction->deoris_user_id);

        Notification::send(
            $transaction->deoris_user_id,
            'book_returned',
            'Book Returned',
            "Return of \"{$transaction->book?->title}\" processed. Thank you!",
            ['transaction_id' => $transaction->id]
        );

        ActivityLog::record("Returned: \"{$transaction->book?->title}\" by {$transaction->user_name}", 'green');

        return response()->json($this->mapTransaction($transaction));
    }

    public function renewBook(Request $request, Transaction $transaction): JsonResponse
    {
        if (! $this->canManageTransactions($this->getRole($request))) {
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

    public function destroyTransaction(Request $request, Transaction $transaction): JsonResponse
    {
        if (! $this->isAdmin($this->getRole($request))) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $transaction->delete();
        ActivityLog::record('Transaction deleted', 'red');

        return response()->json(null, 204);
    }

    // ── Penalties (web routes) ─────────────────────────────────────────────

    public function markPenaltyPaid(Request $request, \App\Models\Penalty $penalty): JsonResponse
    {
        if (! $this->canManageTransactions($this->getRole($request))) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        if ($penalty->status !== 'unpaid') {
            return response()->json(['message' => 'Penalty is already ' . $penalty->status . '.'], 422);
        }

        $penalty->update(['status' => 'paid', 'paid_date' => Carbon::today()]);

        \App\Http\Controllers\Api\ClearCheckController::invalidateCache($penalty->deoris_user_id);

        Notification::send(
            $penalty->deoris_user_id,
            'penalty_paid',
            'Penalty Paid',
            "Your penalty of ₱{$penalty->amount} has been marked as paid.",
            ['penalty_id' => $penalty->id]
        );

        ActivityLog::record("Penalty paid: ₱{$penalty->amount} by {$penalty->user_name}", 'green');

        return response()->json(['id' => $penalty->id, 'status' => $penalty->status]);
    }

    public function markNotificationRead(Request $request, \App\Models\Notification $notification): JsonResponse
    {
        $identity = $this->identity($request);
        if (! $identity || $notification->deoris_user_id !== $identity['id']) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $notification->update(['is_read' => true, 'read_at' => Carbon::now()]);

        return response()->json(['id' => $notification->id, 'is_read' => true]);
    }

    public function waivePenalty(Request $request, \App\Models\Penalty $penalty): JsonResponse
    {
        if (! $this->isAdmin($this->getRole($request))) {
            return response()->json(['message' => 'Unauthorized — admin only'], 403);
        }

        $penalty->update(['status' => 'waived', 'notes' => 'Waived by admin']);
        ActivityLog::record("Penalty waived: ₱{$penalty->amount} for {$penalty->user_name}", 'amber');

        return response()->json(['id' => $penalty->id, 'status' => $penalty->status]);
    }

    public function markAllNotificationsRead(Request $request): JsonResponse
    {
        $identity = $this->identity($request);
        if (! $identity) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        \App\Models\Notification::forUser($identity['id'])
            ->unread()
            ->update(['is_read' => true, 'read_at' => Carbon::now()]);

        return response()->json(['message' => 'All notifications marked as read.']);
    }

    // ── Mappers ────────────────────────────────────────────────────────────

    private function mapBook(Book $book): array
    {
        return [
            'id'               => $book->id,
            'title'            => $book->title,
            'author'           => $book->author ?? '',
            'isbn'             => $book->isbn ?? '',
            'category'         => $book->category ?? '',
            'publisher'        => $book->publisher ?? '',
            'year_published'   => $book->year_published,
            'description'      => $book->description ?? '',
            'quantity'         => $book->quantity,
            'available_copies' => $book->available_copies,
        ];
    }

    private function mapVisit(Visit $visit): array
    {
        return [
            'id'             => $visit->id,
            'deoris_user_id' => $visit->deoris_user_id,
            'user_name'      => $visit->user_name,
            'user_email'     => $visit->user_email,
            'visit_date'     => $visit->visit_date,
            'time_in'        => $visit->time_in,
            'time_out'       => $visit->time_out,
            'purpose'        => $visit->purpose ?? '',
        ];
    }

    private function mapTransaction(Transaction $transaction): array
    {
        return [
            'id'             => $transaction->id,
            'deoris_user_id' => $transaction->deoris_user_id,
            'user_name'      => $transaction->user_name,
            'user_email'     => $transaction->user_email,
            'book_id'        => $transaction->book_id,
            'book_title'     => $transaction->book?->title ?? 'Unknown',
            'borrow_date'    => $transaction->borrow_date,
            'due_date'       => $transaction->due_date,
            'return_date'    => $transaction->return_date,
            'status'         => $transaction->status,
            'renewal_count'  => $transaction->renewal_count,
            'penalty_amount' => (float) $transaction->penalty_amount,
        ];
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
            'book_title'     => $p->transaction?->book?->title ?? 'Unknown',
            'reason'         => $p->reason,
            'status'         => $p->status,
            'issued_date'    => $p->issued_date?->toDateString(),
            'paid_date'      => $p->paid_date?->toDateString(),
            'notes'          => $p->notes,
        ];
    }
}
