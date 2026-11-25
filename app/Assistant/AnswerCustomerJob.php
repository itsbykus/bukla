<?php

namespace App\Assistant;

use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;

/** Answers one customer message with the booking assistant. Carries ids only (a queued job has no tenant). */
final class AnswerCustomerJob implements ShouldQueueAfterCommit
{
    use Queueable;

    public int $tries = 2;

    public int $backoff = 30;

    public function __construct(public readonly string $tenantId, public readonly int $messageId) {}

    public function handle(): void
    {
        // Task 2: the assistant answers here.
    }
}
