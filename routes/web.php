<?php

use App\Http\Controllers\LibraryController;
use App\Http\Controllers\SsoSessionController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => view('library-sys'));

Route::prefix('library-sys/api')->group(function () {

    // SSO — no auth required
    Route::post('/sso/exchange', [SsoSessionController::class, 'exchange'])->block();
    Route::post('/sso/session', [SsoSessionController::class, 'store'])->block();

    // All other routes require portal session
    Route::middleware([\App\Http\Middleware\EnsurePortalSession::class])->group(function () {

        // Bootstrap (loads all data for SPA)
        Route::get('/bootstrap', [LibraryController::class, 'bootstrap'])->block();

        // Books
        Route::post('/books',             [LibraryController::class, 'storeBook']);
        Route::put('/books/{book}',       [LibraryController::class, 'updateBook']);
        Route::delete('/books/{book}',    [LibraryController::class, 'destroyBook']);

        // Visits
        Route::post('/visits/check-in',          [LibraryController::class, 'checkIn']);
        Route::post('/visits/{visit}/check-out', [LibraryController::class, 'checkOut']);
        Route::delete('/visits/{visit}',         [LibraryController::class, 'destroyVisit']);

        // Transactions
        Route::post('/transactions/borrow',                [LibraryController::class, 'borrowBook']);
        Route::post('/transactions/{transaction}/return',  [LibraryController::class, 'returnBook']);
        Route::post('/transactions/{transaction}/renew',   [LibraryController::class, 'renewBook']);
        Route::delete('/transactions/{transaction}',       [LibraryController::class, 'destroyTransaction']);

        // Penalties
        Route::post('/penalties/{penalty}/pay',   [LibraryController::class, 'markPenaltyPaid']);
        Route::post('/penalties/{penalty}/waive', [LibraryController::class, 'waivePenalty']);

        // Notifications
        Route::post('/notifications/{notification}/read',  [LibraryController::class, 'markNotificationRead']);
        Route::post('/notifications/read-all',             [LibraryController::class, 'markAllNotificationsRead']);
    });
});
