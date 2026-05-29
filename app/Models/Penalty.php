<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Penalty extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'transaction_id',
        'deoris_user_id',
        'user_name',
        'user_email',
        'amount',
        'reason',
        'status',
        'issued_date',
        'paid_date',
        'notes',
    ];

    protected $casts = [
        'amount'      => 'decimal:2',
        'issued_date' => 'date',
        'paid_date'   => 'date',
    ];

    public function transaction()
    {
        return $this->belongsTo(Transaction::class);
    }

    public function scopeUnpaid($query)
    {
        return $query->where('status', 'unpaid');
    }

    public function scopeForUser($query, int $userId)
    {
        return $query->where('deoris_user_id', $userId);
    }
}
