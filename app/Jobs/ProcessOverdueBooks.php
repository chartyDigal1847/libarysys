<?php

namespace App\Jobs;

use App\Events\DueDateExceeded;
use App\Events\PenaltyIssued;
use App\Models\ActivityLog;
use App\Models\Notification;
use App\Models\Penalty;
use App\Models\Transaction;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessOverdueBooks implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(): void
    {
        $overdue = Transaction::with('book')
            ->whereIn('status', [Transaction::STATUS_BORROWED, Transaction::STATUS_OVERDUE])
            ->where('due_date', '<', Carbon::today())
            ->get();

        foreach ($overdue as $transaction) {
            $wasAlreadyOverdue = $transaction->status === Transaction::STATUS_OVERDUE;

            // Mark as overdue
            $transaction->update(['status' => Transaction::STATUS_OVERDUE]);

            if (! $wasAlreadyOverdue) {
                // Fire event for first-time overdue
                DueDateExceeded::dispatch($transaction);

                // Notify user
                Notification::send(
                    $transaction->deoris_user_id,
                    'overdue_alert',
                    'Book Overdue',
                    "Your borrowed book \"{$transaction->book?->title}\" was due on {$transaction->due_date->format('M d, Y')} and is now overdue.",
                    ['transaction_id' => $transaction->id, 'book_title' => $transaction->book?->title]
                );

                // Auto-issue penalty: ₱5/day
                $daysOverdue = Carbon::today()->diffInDays($transaction->due_date);
                $amount      = max(5.00, $daysOverdue * 5.00);

                $penalty = Penalty::create([
                    'transaction_id' => $transaction->id,
                    'deoris_user_id' => $transaction->deoris_user_id,
                    'user_name'      => $transaction->user_name,
                    'user_email'     => $transaction->user_email,
                    'amount'         => $amount,
                    'reason'         => 'overdue',
                    'status'         => 'unpaid',
                    'issued_date'    => Carbon::today(),
                ]);

                $transaction->update(['penalty_amount' => $amount, 'status' => Transaction::STATUS_PENALIZED]);

                PenaltyIssued::dispatch($penalty);

                ActivityLog::record(
                    "Overdue penalty ₱{$amount} issued to {$transaction->user_name} for \"{$transaction->book?->title}\"",
                    'red'
                );
            }
        }
    }
}
