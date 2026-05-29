<?php

namespace App\Jobs;

use App\Models\ActivityLog;
use App\Models\Notification;
use App\Models\Transaction;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendDueDateAlerts implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(): void
    {
        // Alert for books due in exactly 2 days
        $dueSoon = Transaction::with('book')
            ->where('status', Transaction::STATUS_BORROWED)
            ->whereDate('due_date', Carbon::today()->addDays(2))
            ->get();

        foreach ($dueSoon as $transaction) {
            Notification::send(
                $transaction->deoris_user_id,
                'due_date_alert',
                'Book Due Soon',
                "Reminder: \"{$transaction->book?->title}\" is due on {$transaction->due_date->format('M d, Y')}. Please return it on time.",
                ['transaction_id' => $transaction->id, 'due_date' => $transaction->due_date->toDateString()]
            );
        }

        // Alert for books due tomorrow
        $dueTomorrow = Transaction::with('book')
            ->where('status', Transaction::STATUS_BORROWED)
            ->whereDate('due_date', Carbon::tomorrow())
            ->get();

        foreach ($dueTomorrow as $transaction) {
            Notification::send(
                $transaction->deoris_user_id,
                'due_date_alert',
                'Book Due Tomorrow',
                "URGENT: \"{$transaction->book?->title}\" is due TOMORROW ({$transaction->due_date->format('M d, Y')}). Please return it today.",
                ['transaction_id' => $transaction->id, 'due_date' => $transaction->due_date->toDateString()]
            );
        }

        if ($dueSoon->count() + $dueTomorrow->count() > 0) {
            ActivityLog::record(
                'Due date alerts sent: ' . ($dueSoon->count() + $dueTomorrow->count()) . ' notifications',
                'amber'
            );
        }
    }
}
