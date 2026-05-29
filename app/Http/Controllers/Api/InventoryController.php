<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\InventoryLog;
use App\Models\Transaction;
use App\Support\PortalIdentity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InventoryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $identity = PortalIdentity::fromRequest($request);
        if (! $this->canManage($identity)) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $books = Book::select([
                'id', 'title', 'author', 'isbn', 'category',
                'quantity', 'available_copies',
            ])
            ->withCount([
                'transactions as borrowed_count' => fn ($q) => $q->whereIn('status', ['borrowed', 'overdue', 'penalized']),
                'transactions as total_borrows'  => fn ($q) => $q->whereNotNull('borrow_date'),
            ])
            ->orderBy('title')
            ->paginate((int) $request->query('per_page', 20));

        return response()->json([
            'data' => $books->items(),
            'meta' => [
                'current_page' => $books->currentPage(),
                'last_page'    => $books->lastPage(),
                'per_page'     => $books->perPage(),
                'total'        => $books->total(),
            ],
        ]);
    }

    public function logs(Request $request): JsonResponse
    {
        $identity = PortalIdentity::fromRequest($request);
        if (! $this->canManage($identity)) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $logs = InventoryLog::with('book')
            ->latest()
            ->paginate((int) $request->query('per_page', 30));

        return response()->json([
            'data' => $logs->map(fn ($l) => [
                'id'               => $l->id,
                'book_id'          => $l->book_id,
                'book_title'       => $l->book?->title,
                'action'           => $l->action,
                'quantity_before'  => $l->quantity_before,
                'quantity_after'   => $l->quantity_after,
                'available_before' => $l->available_before,
                'available_after'  => $l->available_after,
                'notes'            => $l->notes,
                'created_at'       => $l->created_at?->toIso8601String(),
            ]),
            'meta' => [
                'current_page' => $logs->currentPage(),
                'last_page'    => $logs->lastPage(),
                'per_page'     => $logs->perPage(),
                'total'        => $logs->total(),
            ],
        ]);
    }

    public function analytics(Request $request): JsonResponse
    {
        $identity = PortalIdentity::fromRequest($request);
        if (! $this->canManage($identity)) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        // Most borrowed books
        $topBooks = DB::table('transactions')
            ->join('books', 'transactions.book_id', '=', 'books.id')
            ->select('books.id', 'books.title', 'books.author', DB::raw('COUNT(*) as borrow_count'))
            ->whereNull('transactions.deleted_at')
            ->groupBy('books.id', 'books.title', 'books.author')
            ->orderByDesc('borrow_count')
            ->limit(10)
            ->get();

        // Overdue summary
        $overdueSummary = DB::table('transactions')
            ->select('status', DB::raw('COUNT(*) as count'))
            ->whereNull('deleted_at')
            ->groupBy('status')
            ->get()
            ->keyBy('status');

        // Monthly borrowing trend (last 6 months)
        $trend = DB::table('transactions')
            ->select(
                DB::raw("strftime('%Y-%m', borrow_date) as month"),
                DB::raw('COUNT(*) as count')
            )
            ->whereNull('deleted_at')
            ->whereNotNull('borrow_date')
            ->groupBy('month')
            ->orderBy('month')
            ->limit(6)
            ->get();

        return response()->json([
            'top_books'       => $topBooks,
            'status_summary'  => $overdueSummary,
            'monthly_trend'   => $trend,
            'total_books'     => Book::count(),
            'available_books' => Book::where('available_copies', '>', 0)->count(),
            'out_of_stock'    => Book::where('available_copies', 0)->count(),
        ]);
    }

    private function canManage(?array $identity): bool
    {
        return $identity && in_array($identity['role'], ['admin', 'librarian'], true);
    }
}
