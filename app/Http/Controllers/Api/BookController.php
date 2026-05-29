<?php

namespace App\Http\Controllers\Api;

use App\Events\InventoryUpdated;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Book;
use App\Models\InventoryLog;
use App\Support\PortalIdentity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BookController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Book::query();

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                  ->orWhere('author', 'like', "%{$search}%")
                  ->orWhere('isbn', 'like', "%{$search}%")
                  ->orWhere('category', 'like', "%{$search}%");
            });
        }

        if ($category = $request->query('category')) {
            $query->where('category', $category);
        }

        if ($request->query('available') === '1') {
            $query->where('available_copies', '>', 0);
        }

        $books = $query->orderBy('title')
            ->paginate((int) $request->query('per_page', 20));

        return response()->json([
            'data'  => $books->items(),
            'meta'  => [
                'current_page' => $books->currentPage(),
                'last_page'    => $books->lastPage(),
                'per_page'     => $books->perPage(),
                'total'        => $books->total(),
            ],
        ]);
    }

    public function show(Request $request, Book $book): JsonResponse
    {
        $identity = PortalIdentity::fromRequest($request);
        if ($this->canManage($identity)) {
            return response()->json($book->load('inventoryLogs'));
        }

        return response()->json($book);
    }

    public function store(Request $request): JsonResponse
    {
        $identity = PortalIdentity::fromRequest($request);
        if (! $this->canManage($identity)) {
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

        InventoryLog::record($book, 'added', 0, 0, $identity['id'], 'Initial stock');
        InventoryUpdated::dispatch($book, 'added');
        ActivityLog::record("Book added: \"{$book->title}\"", 'green');

        return response()->json($book, 201);
    }

    public function update(Request $request, Book $book): JsonResponse
    {
        $identity = PortalIdentity::fromRequest($request);
        if (! $this->canManage($identity)) {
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

        $qtyBefore  = $book->quantity;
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
        InventoryLog::record($book, 'adjusted', $qtyBefore, $availBefore, $identity['id'], 'Book updated');
        InventoryUpdated::dispatch($book, 'adjusted');
        ActivityLog::record("Book updated: \"{$book->title}\"", 'blue');

        return response()->json($book);
    }

    public function destroy(Request $request, Book $book): JsonResponse
    {
        $identity = PortalIdentity::fromRequest($request);
        if (! $identity || $identity['role'] !== 'admin') {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        if ($book->transactions()->whereIn('status', [
            \App\Models\Transaction::STATUS_BORROWED,
            \App\Models\Transaction::STATUS_OVERDUE,
            \App\Models\Transaction::STATUS_PENALIZED,
            \App\Models\Transaction::STATUS_REQUESTED,
        ])->exists()) {
            return response()->json(['message' => 'Cannot delete a book with active borrowing records.'], 422);
        }

        $title = $book->title;
        $book->delete();
        ActivityLog::record("Book deleted: \"{$title}\"", 'red');

        return response()->json(null, 204);
    }

    public function categories(): JsonResponse
    {
        $cats = Book::whereNotNull('category')
            ->distinct()
            ->orderBy('category')
            ->pluck('category');

        return response()->json($cats);
    }

    private function canManage(?array $identity): bool
    {
        return $identity && in_array($identity['role'], ['admin', 'librarian'], true);
    }
}
