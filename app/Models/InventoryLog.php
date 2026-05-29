<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InventoryLog extends Model
{
    protected $fillable = [
        'book_id',
        'deoris_user_id',
        'action',
        'quantity_before',
        'quantity_after',
        'available_before',
        'available_after',
        'notes',
    ];

    public function book()
    {
        return $this->belongsTo(Book::class);
    }

    public static function record(
        Book $book,
        string $action,
        int $quantityBefore,
        int $availableBefore,
        ?int $userId = null,
        ?string $notes = null
    ): void {
        static::create([
            'book_id'          => $book->id,
            'deoris_user_id'   => $userId,
            'action'           => $action,
            'quantity_before'  => $quantityBefore,
            'quantity_after'   => $book->quantity,
            'available_before' => $availableBefore,
            'available_after'  => $book->available_copies,
            'notes'            => $notes,
        ]);
    }
}
