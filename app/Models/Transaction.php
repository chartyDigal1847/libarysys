<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Transaction extends Model
{
    use HasFactory, SoftDeletes;

    // Valid statuses per spec
    const STATUS_REQUESTED  = 'requested';
    const STATUS_BORROWED   = 'borrowed';
    const STATUS_OVERDUE    = 'overdue';
    const STATUS_RETURNED   = 'returned';
    const STATUS_LOST       = 'lost';
    const STATUS_PENALIZED  = 'penalized';

    protected $fillable = [
        'deoris_user_id',
        'user_name',
        'user_email',
        'book_id',
        'borrow_date',
        'due_date',
        'return_date',
        'status',
        'renewal_count',
        'penalty_amount',
        'notes',
    ];

    protected $casts = [
        'borrow_date'    => 'date',
        'due_date'       => 'date',
        'return_date'    => 'date',
        'renewal_count'  => 'integer',
        'penalty_amount' => 'decimal:2',
    ];

    public function book()
    {
        return $this->belongsTo(Book::class)->withTrashed();
    }

    public function penalties()
    {
        return $this->hasMany(Penalty::class);
    }

    public function isOverdue(): bool
    {
        return in_array($this->status, [self::STATUS_BORROWED, self::STATUS_OVERDUE])
            && $this->due_date
            && $this->due_date->isPast();
    }

    public function isActive(): bool
    {
        return in_array($this->status, [
            self::STATUS_BORROWED,
            self::STATUS_OVERDUE,
            self::STATUS_PENALIZED,
            self::STATUS_REQUESTED,
        ], true);
    }
}
