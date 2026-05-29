<?php

namespace App\Events;

use App\Models\Transaction;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class DueDateExceeded
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly Transaction $transaction) {}
}
