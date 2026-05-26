<?php

declare(strict_types=1);

namespace App\Domain\Contracts;

use App\Domain\DTOs\NotificationAttemptDto;
use App\Domain\DTOs\NotificationLogPageDto;

/**
 * Persistence boundary for per-attempt delivery logs.
 *
 * The service writes one queued row per (message, user, channel) before dispatching
 * the job. The job updates the row to sent/failed based on the channel sender result.
 */
interface NotificationLogRepositoryInterface
{
    /**
     * Insert a log row in queued state. Returns the new log id.
     */
    public function recordQueued(NotificationAttemptDto $attempt): int;

    public function markSent(int $logId, ?array $payload = null): void;

    public function markFailed(int $logId, string $error): void;

    /**
     * Newest-first listing for the log history UI. Cursor is the base64-encoded
     * (created_at, id) pair of the last row from the previous page.
     */
    public function paginateNewestFirst(int $limit, ?string $cursor = null): NotificationLogPageDto;
}
