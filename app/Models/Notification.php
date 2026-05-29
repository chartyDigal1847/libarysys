<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Notification extends Model
{
    protected $fillable = [
        'deoris_user_id',
        'type',
        'title',
        'message',
        'data',
        'is_read',
        'read_at',
    ];

    protected $casts = [
        'data'     => 'array',
        'is_read'  => 'boolean',
        'read_at'  => 'datetime',
    ];

    public function scopeForUser($query, int $userId)
    {
        return $query->where('deoris_user_id', $userId);
    }

    public function scopeUnread($query)
    {
        return $query->where('is_read', false);
    }

    public static function send(int $userId, string $type, string $title, string $message, array $data = []): void
    {
        static::create([
            'deoris_user_id' => $userId,
            'type'           => $type,
            'title'          => $title,
            'message'        => $message,
            'data'           => $data ?: null,
            'is_read'        => false,
        ]);
    }
}
