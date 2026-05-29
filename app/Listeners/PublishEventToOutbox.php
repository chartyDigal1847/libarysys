<?php

namespace App\Listeners;

use App\Events\BookBorrowed;
use App\Events\BookReturned;
use App\Events\DueDateExceeded;
use App\Events\InventoryUpdated;
use App\Events\PenaltyIssued;
use App\Models\EventOutbox;
use Carbon\Carbon;

class PublishEventToOutbox
{
    public function handleBookBorrowed(BookBorrowed $event): void
    {
        $t = $event->transaction;
        EventOutbox::queue('BookBorrowed', [
            'transaction_id' => $t->id,
            'deoris_user_id' => $t->deoris_user_id,
            'user_name'      => $t->user_name,
            'user_email'     => $t->user_email,
            'book_id'        => $t->book_id,
            'book_title'     => $t->book?->title,
            'borrow_date'    => $t->borrow_date?->toDateString(),
            'due_date'       => $t->due_date?->toDateString(),
            'timestamp'      => Carbon::now()->toIso8601String(),
        ]);
    }

    public function handleBookReturned(BookReturned $event): void
    {
        $t = $event->transaction;
        EventOutbox::queue('BookReturned', [
            'transaction_id' => $t->id,
            'deoris_user_id' => $t->deoris_user_id,
            'user_name'      => $t->user_name,
            'book_id'        => $t->book_id,
            'book_title'     => $t->book?->title,
            'return_date'    => $t->return_date?->toDateString(),
            'timestamp'      => Carbon::now()->toIso8601String(),
        ]);
    }

    public function handlePenaltyIssued(PenaltyIssued $event): void
    {
        $p = $event->penalty;
        EventOutbox::queue('PenaltyIssued', [
            'penalty_id'     => $p->id,
            'transaction_id' => $p->transaction_id,
            'deoris_user_id' => $p->deoris_user_id,
            'user_name'      => $p->user_name,
            'user_email'     => $p->user_email,
            'amount'         => (float) $p->amount,
            'reason'         => $p->reason,
            'issued_date'    => $p->issued_date?->toDateString(),
            'timestamp'      => Carbon::now()->toIso8601String(),
        ]);
    }

    public function handleInventoryUpdated(InventoryUpdated $event): void
    {
        $b = $event->book;
        EventOutbox::queue('InventoryUpdated', [
            'book_id'          => $b->id,
            'book_title'       => $b->title,
            'action'           => $event->action,
            'quantity'         => $b->quantity,
            'available_copies' => $b->available_copies,
            'timestamp'        => Carbon::now()->toIso8601String(),
        ]);
    }

    public function handleDueDateExceeded(DueDateExceeded $event): void
    {
        $t = $event->transaction;
        EventOutbox::queue('DueDateExceeded', [
            'transaction_id' => $t->id,
            'deoris_user_id' => $t->deoris_user_id,
            'user_name'      => $t->user_name,
            'user_email'     => $t->user_email,
            'book_id'        => $t->book_id,
            'book_title'     => $t->book?->title,
            'due_date'       => $t->due_date?->toDateString(),
            'timestamp'      => Carbon::now()->toIso8601String(),
        ]);
    }
}
