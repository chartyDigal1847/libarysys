<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Book extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'title',
        'author',
        'isbn',
        'category',
        'publisher',
        'year_published',
        'description',
        'quantity',
        'available_copies',
    ];

    protected $casts = [
        'quantity'        => 'integer',
        'available_copies'=> 'integer',
        'year_published'  => 'integer',
    ];

    public function transactions()
    {
        return $this->hasMany(Transaction::class);
    }

    public function inventoryLogs()
    {
        return $this->hasMany(InventoryLog::class);
    }

    public function isAvailable(): bool
    {
        return $this->available_copies > 0;
    }

    public function decrementAvailable(): void
    {
        $this->decrement('available_copies');
    }

    public function incrementAvailable(): void
    {
        if ($this->available_copies < $this->quantity) {
            $this->increment('available_copies');
        }
    }
}
