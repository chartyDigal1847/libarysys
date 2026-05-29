<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class EventOutbox extends Model
{
    protected $table = 'event_outbox';

    protected $fillable = [
        'event_id',
        'event_name',
        'source_service',
        'payload',
        'schema_version',
        'correlation_id',
        'nonce',
        'signature',
        'status',
        'attempts',
        'published_at',
        'last_error',
    ];

    protected $casts = [
        'payload'      => 'array',
        'published_at' => 'datetime',
    ];

    public static function queue(string $eventName, array $payload, ?string $correlationId = null): self
    {
        $eventId = (string) Str::uuid();
        $nonce   = bin2hex(random_bytes(16));

        $secret = config('librarysys.event_secret', '');
        $body   = json_encode($payload, JSON_UNESCAPED_UNICODE);
        $sig    = $secret ? hash_hmac('sha256', $eventId . $nonce . $body, $secret) : null;

        return static::create([
            'event_id'       => $eventId,
            'event_name'     => $eventName,
            'source_service' => config('librarysys.service_name', 'LibrarySys'),
            'payload'        => $payload,
            'schema_version' => '1.0',
            'correlation_id' => $correlationId,
            'nonce'          => $nonce,
            'signature'      => $sig,
            'status'         => 'pending',
        ]);
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }
}
