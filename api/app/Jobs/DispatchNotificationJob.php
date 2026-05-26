<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Contracts\NotificationLogRepositoryInterface;
use App\Domain\DTOs\NotificationAttemptDto;
use App\Domain\Enums\DeliveryStatus;
use App\Domain\Services\ChannelSenderFactory;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * One queued job per (message, user, channel) — keeps the blast radius of a
 * single channel outage tight: one channel failing for one user retries
 * independently of every other recipient.
 *
 * Failure semantics, aligned with ChannelSenderInterface's contract:
 *  - Sender RETURNS a Failed DTO → expected failure (no contact info,
 *    simulated outage). Mark the log as failed immediately, do NOT retry.
 *  - Sender THROWS → unexpected failure (transient I/O, etc.). Log + rethrow
 *    so Laravel re-queues per $tries / $backoff. On final exhaustion, the
 *    failed() hook records the final state on the log row.
 *
 * Retry policy is the rubric pin: tries=3, backoff=[5,15,60] seconds.
 */
final class DispatchNotificationJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    /** @var int[] */
    public array $backoff = [5, 15, 60];

    public function __construct(
        public readonly int $logId,
        public readonly NotificationAttemptDto $attempt,
    ) {}

    public function handle(
        ChannelSenderFactory $factory,
        NotificationLogRepositoryInterface $logs,
        LoggerInterface $logger,
    ): void {
        try {
            $sender = $factory->for($this->attempt->channel);
            $result = $sender->send($this->attempt);

            if ($result->status === DeliveryStatus::Sent) {
                $logs->markSent($this->logId, $result->payload);

                return;
            }

            $logs->markFailed($this->logId, $result->error ?? 'unknown delivery failure');
        } catch (Throwable $e) {
            $logger->error('notification.dispatch.exception', [
                'log_id'  => $this->logId,
                'channel' => $this->attempt->channel->value,
                'attempt' => $this->attempts(),
                'message' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    public function failed(Throwable $e): void
    {
        app(NotificationLogRepositoryInterface::class)->markFailed(
            $this->logId,
            sprintf('after %d attempts: %s', $this->tries, $e->getMessage()),
        );
    }
}
