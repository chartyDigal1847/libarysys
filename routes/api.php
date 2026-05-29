<?php

use App\Http\Controllers\Api\BookController;
use App\Http\Controllers\Api\ClearCheckController;
use App\Http\Controllers\Api\InventoryController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PenaltyController;
use App\Http\Controllers\Api\SearchController;
use App\Http\Controllers\Api\TransactionController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| LibrarySys REST API — /api/v1/*
|--------------------------------------------------------------------------
| All routes require a valid DEORIS portal session.
| Rate limiting: 60 requests/minute per IP.
*/

Route::prefix('v1')->middleware(['throttle:60,1', \App\Http\Middleware\EnsurePortalSession::class])->group(function () {

    // ── Books ──────────────────────────────────────────────────────────────
    Route::get('/books',              [BookController::class, 'index']);
    Route::get('/books/categories',   [BookController::class, 'categories']);
    Route::get('/books/{book}',       [BookController::class, 'show']);
    Route::post('/books',             [BookController::class, 'store']);
    Route::put('/books/{book}',       [BookController::class, 'update']);
    Route::delete('/books/{book}',    [BookController::class, 'destroy']);

    // ── Catalog & Search ───────────────────────────────────────────────────
    Route::get('/catalog',            [SearchController::class, 'catalog']);
    Route::get('/search',             [SearchController::class, 'search']);

    // ── Transactions ───────────────────────────────────────────────────────
    Route::get('/transactions',                          [TransactionController::class, 'index']);
    Route::post('/transactions/borrow',                  [TransactionController::class, 'borrow']);
    Route::post('/transactions/{transaction}/return',    [TransactionController::class, 'return']);
    Route::post('/transactions/{transaction}/renew',     [TransactionController::class, 'renew']);
    Route::delete('/transactions/{transaction}',         [TransactionController::class, 'destroy']);
    Route::get('/borrow-history',                        [TransactionController::class, 'history']);

    // ── Penalties ──────────────────────────────────────────────────────────
    Route::get('/penalties',                        [PenaltyController::class, 'index']);
    Route::get('/penalties/summary',                [PenaltyController::class, 'summary']);
    Route::get('/penalties/{penalty}',              [PenaltyController::class, 'show']);
    Route::post('/penalties/{penalty}/pay',         [PenaltyController::class, 'markPaid']);
    Route::post('/penalties/{penalty}/waive',       [PenaltyController::class, 'waive']);

    // ── Inventory ──────────────────────────────────────────────────────────
    Route::get('/inventory',           [InventoryController::class, 'index']);
    Route::get('/inventory/logs',      [InventoryController::class, 'logs']);
    Route::get('/inventory/analytics', [InventoryController::class, 'analytics']);

    // ── Notifications ──────────────────────────────────────────────────────
    Route::get('/notifications',                              [NotificationController::class, 'index']);
    Route::post('/notifications/{notification}/read',         [NotificationController::class, 'markRead']);
    Route::post('/notifications/read-all',                    [NotificationController::class, 'markAllRead']);
});

// ── ClearCheck integration (no portal session required — uses service key) ──
Route::prefix('v1')->middleware(['throttle:30,1'])->group(function () {
    Route::post('/clearcheck/validate', [ClearCheckController::class, 'validate']);
});

// ── Federated search (public, rate-limited) ────────────────────────────────
Route::prefix('v1')->middleware(['throttle:30,1'])->group(function () {
    Route::get('/federated-search', [SearchController::class, 'federated']);
});
