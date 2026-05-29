<?php

namespace App\Events;

use App\Models\Penalty;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class PenaltyIssued
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly Penalty $penalty) {}
}
