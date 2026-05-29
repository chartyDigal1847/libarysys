<?php

use App\Jobs\ProcessOverdueBooks;
use App\Jobs\PublishPendingEvents;
use App\Jobs\SendDueDateAlerts;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// ── Scheduled Jobs ─────────────────────────────────────────────────────────

// Run overdue detection daily at midnight
Schedule::job(new ProcessOverdueBooks, 'library')->dailyAt('00:05');

// Send due date alerts daily at 8am
Schedule::job(new SendDueDateAlerts, 'notifications')->dailyAt('08:00');

// Publish pending outbox events every minute
Schedule::job(new PublishPendingEvents, 'events')->everyMinute();
