<?php

declare(strict_types=1);

namespace App\Domain\DTOs;

/**
 * Output of NotificationDispatchService::dispatch — the persisted message plus
 * the count of (subscriber, channel) attempts queued for delivery.
 *
 * The HTTP layer projects `queuedAttempts` into the POST /messages 201 response
 * so callers know how many notifications are in flight.
 */
final readonly class DispatchResultDto
{
    public function __construct(
        public MessageDto $message,
        public int $queuedAttempts,
    ) {}
}
