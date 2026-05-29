<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\Penalty;
use App\Models\Transaction;
use App\Support\PortalIdentity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SearchController extends Controller
{
    public function search(Request $request): JsonResponse
    {
        $query = $request->query('q', '');

        if (strlen($query) < 2) {
            return response()->json(['message' => 'Search query must be at least 2 characters.'], 422);
        }

        $books = Book::where('title', 'like', "%{$query}%")
            ->orWhere('author', 'like', "%{$query}%")
            ->orWhere('isbn', 'like', "%{$query}%")
            ->orWhere('category', 'like', "%{$query}%")
            ->limit(10)
            ->get(['id', 'title', 'author', 'isbn', 'category', 'available_copies', 'quantity']);

        return response()->json([
            'query'  => $query,
            'books'  => $books,
            'total'  => $books->count(),
        ]);
    }

    /**
     * Federated search endpoint — exposed for DEORIS portal federated search.
     */
    public function federated(Request $request): JsonResponse
    {
        $query = $request->query('q', '');

        $results = [];

        if (strlen($query) >= 2) {
            $books = Book::where('title', 'like', "%{$query}%")
                ->orWhere('author', 'like', "%{$query}%")
                ->orWhere('isbn', 'like', "%{$query}%")
                ->limit(5)
                ->get(['id', 'title', 'author', 'isbn', 'available_copies']);

            foreach ($books as $book) {
                $results[] = [
                    'type'        => 'book',
                    'id'          => $book->id,
                    'title'       => $book->title,
                    'subtitle'    => "by {$book->author}" . ($book->available_copies > 0 ? ' — Available' : ' — Unavailable'),
                    'url'         => config('librarysys.service_url') . '/library-sys',
                    'source'      => 'LibrarySys',
                ];
            }
        }

        return response()->json([
            'source'  => 'LibrarySys',
            'query'   => $query,
            'results' => $results,
        ]);
    }

    public function catalog(Request $request): JsonResponse
    {
        $query = Book::query();

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                  ->orWhere('author', 'like', "%{$search}%")
                  ->orWhere('isbn', 'like', "%{$search}%");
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
            'data' => $books->items(),
            'meta' => [
                'current_page' => $books->currentPage(),
                'last_page'    => $books->lastPage(),
                'per_page'     => $books->perPage(),
                'total'        => $books->total(),
            ],
        ]);
    }
}
