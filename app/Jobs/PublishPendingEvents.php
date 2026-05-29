<?php

namespace App\Jobs;

use App\Models\EventOutbox;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PublishPendingEvents implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(): void
    {
        $portalUrl  = config('librarysys.trusted_portal_url');
        $eventSecret = config('librarysys.event_secret');

        if (! $portalUrl || ! $eventSecret) {
            return; // Not configured — skip silently
        }

        $pending = EventOutbox::pending()->orderBy('created_at')->limit(50)->get();

        foreach ($pending as $event) {
            try {
                $response = Http::timeout(5)
                    ->withHeaders([
                        'X-Event-Source'    => config('librarysys.service_key'),
                        'X-Event-Signature' => $event->signature ?? '',
                        'X-Event-Nonce'     => $event->nonce ?? '',
                        'Content-Type'      => 'application/json',
                    ])
                    ->post("{$portalUrl}/api/v1/events/ingest", [
                        'event_id'       => $event->event_id,
                        'event_name'     => $event->event_name,
                        'source_service' => $event->source_service,
                        'payload'        => $event->payload,
                        'schema_version' => $event->schema_version,
                        'correlation_id' => $event->correlation_id,
                        'timestamp'      => $event->created_at->toIso8601String(),
                    ]);

                if ($response->successful()) {
                    $event->update([
                        'status'       => 'published',
                        'published_at' => Carbon::now(),
                        'attempts'     => $event->attempts + 1,
                    ]);
                } else {
                    $event->update([
                        'attempts'   => $event->attempts + 1,
                        'last_error' => "HTTP {$response->status()}: {$response->body()}",
                        'status'     => $event->attempts >= 5 ? 'failed' : 'pending',
                    ]);
                }
            } catch (\Throwable $e) {
                $event->update([
                    'attempts'   => $event->attempts + 1,
                    'last_error' => $e->getMessage(),
                    'status'     => $event->attempts >= 5 ? 'failed' : 'pending',
                ]);
                Log::warning("[LibrarySys] Event publish failed: {$e->getMessage()}");
            }
        }
    }
}
