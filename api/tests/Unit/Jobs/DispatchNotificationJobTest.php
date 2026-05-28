<?php

declare(strict_types=1);

namespace Tests\Unit\Jobs;

use App\Domain\Contracts\ChannelSenderInterface;
use App\Domain\Contracts\NotificationLogRepositoryInterface;
use App\Domain\DTOs\DeliveryResultDto;
use App\Domain\DTOs\NotificationAttemptDto;
use App\Domain\DTOs\NotificationLogPageDto;
use App\Domain\DTOs\SubscriberDto;
use App\Domain\Enums\ChannelType;
use App\Domain\Enums\DeliveryStatus;
use App\Domain\Services\ChannelSenderFactory;
use App\Jobs\DispatchNotificationJob;
use Closure;
use Illuminate\Container\Container;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;
use Throwable;

/**
 * Directly exercises DispatchNotificationJob's two-tier failure contract:
 *  - Sender returns Sent   → markSent(payload), no retry.
 *  - Sender returns Failed → markFailed(error),  no retry (expected miss).
 *  - Sender throws         → structured logger->error + rethrow (Laravel retries).
 *  - Queue exhaustion      → failed() writes the terminal "after N attempts: …" row.
 *
 * Pure PHPUnit — no DB, no kernel boot. The factory under test is the real
 * ChannelSenderFactory instantiated with a single in-memory sender so the
 * tag → enum → instance resolution path is exercised end-to-end inside one
 * unit of work.
 */
final class DispatchNotificationJobTest extends TestCase
{
    #[Test]
    public function sender_returns_sent_marks_log_sent_with_payload_and_does_not_throw(): void
    {
        $payload = ['channel' => 'sms', 'reference' => 'abc123', 'simulated' => true];
        $factory = $this->factoryWithSender(ChannelType::Sms, fn () => DeliveryResultDto::success($payload));
        $logs    = $this->recordingLogRepo();

        $job = new DispatchNotificationJob(logId: 42, attempt: $this->attempt(ChannelType::Sms));

        $job->handle($factory, $logs, new NullLogger());

        self::assertSame([['logId' => 42, 'payload' => $payload]], $logs->sent);
        self::assertSame([], $logs->failed, 'markFailed must NOT fire on a Sent result');
    }

    #[Test]
    public function sender_returns_failed_marks_log_failed_with_error_and_does_not_throw(): void
    {
        $factory = $this->factoryWithSender(
            ChannelType::Sms,
            fn () => DeliveryResultDto::failure('subscriber has no phone number'),
        );
        $logs = $this->recordingLogRepo();

        $job = new DispatchNotificationJob(logId: 7, attempt: $this->attempt(ChannelType::Sms));

        $job->handle($factory, $logs, new NullLogger());

        self::assertSame(
            [['logId' => 7, 'error' => 'subscriber has no phone number']],
            $logs->failed,
        );
        self::assertSame([], $logs->sent, 'markSent must NOT fire on a Failed result');
    }

    #[Test]
    public function failed_dto_with_null_error_falls_back_to_unknown_delivery_failure(): void
    {
        // Bypass the ::failure() named constructor so we can produce status=Failed with error=null,
        // which is the only path that exercises the `?? 'unknown delivery failure'` fallback in handle().
        $resultWithNullError = new DeliveryResultDto(DeliveryStatus::Failed, null, null);

        $factory = $this->factoryWithSender(ChannelType::Email, fn () => $resultWithNullError);
        $logs    = $this->recordingLogRepo();

        $job = new DispatchNotificationJob(logId: 11, attempt: $this->attempt(ChannelType::Email));

        $job->handle($factory, $logs, new NullLogger());

        self::assertSame(
            [['logId' => 11, 'error' => 'unknown delivery failure']],
            $logs->failed,
        );
    }

    #[Test]
    public function sender_throws_logs_structured_error_and_rethrows(): void
    {
        $boom    = new RuntimeException('upstream timed out');
        $factory = $this->factoryWithSender(ChannelType::Push, function () use ($boom): never {
            throw $boom;
        });
        $logs   = $this->recordingLogRepo();
        $events = [];
        $logger = $this->capturingLogger($events);

        $job = new DispatchNotificationJob(logId: 99, attempt: $this->attempt(ChannelType::Push));

        $thrown = null;
        try {
            $job->handle($factory, $logs, $logger);
        } catch (Throwable $e) {
            $thrown = $e;
        }

        self::assertSame($boom, $thrown, 'exception must be rethrown so Laravel retries');
        self::assertSame([], $logs->sent);
        self::assertSame(
            [],
            $logs->failed,
            'transient throw must NOT mark the log row terminal — that is failed()\'s job',
        );

        self::assertCount(1, $events);
        self::assertSame('error', $events[0]['level']);
        self::assertSame('notification.dispatch.exception', $events[0]['message']);
        self::assertSame(99, $events[0]['context']['log_id']);
        self::assertSame('push', $events[0]['context']['channel']);
        // InteractsWithQueue::attempts() returns 1 when no underlying queue job is bound,
        // i.e. when the job is instantiated directly as it is here.
        self::assertSame(1, $events[0]['context']['attempt']);
        self::assertSame('upstream timed out', $events[0]['context']['message']);
    }

    #[Test]
    public function failed_hook_writes_terminal_failure_with_tries_count(): void
    {
        $logs = $this->recordingLogRepo();
        $job  = new DispatchNotificationJob(logId: 314, attempt: $this->attempt(ChannelType::Sms));

        // failed() resolves the log repo via app() because Laravel does not method-inject
        // into the failed() hook. Sandbox the container so the assertion stays a true unit test.
        $original = Container::getInstance();
        $sandbox  = new Container();
        $sandbox->instance(NotificationLogRepositoryInterface::class, $logs);
        Container::setInstance($sandbox);

        try {
            $job->failed(new RuntimeException('connect refused'));
        } finally {
            Container::setInstance($original);
        }

        self::assertSame(
            [['logId' => 314, 'error' => 'after 3 attempts: connect refused']],
            $logs->failed,
        );
        self::assertSame([], $logs->sent);
    }

    #[Test]
    public function tries_and_backoff_match_rubric_pins(): void
    {
        $job = new DispatchNotificationJob(logId: 1, attempt: $this->attempt(ChannelType::Sms));

        self::assertSame(3, $job->tries);
        self::assertSame([5, 15, 60], $job->backoff);
    }

    // ---- helpers ------------------------------------------------------------

    private function attempt(ChannelType $channel): NotificationAttemptDto
    {
        $subscriber = new SubscriberDto(
            userId: 1,
            name: 'Alice',
            email: 'alice@example.com',
            phone: '+15550000001',
            channels: [$channel],
        );

        return new NotificationAttemptDto(
            messageId: 5,
            subscriber: $subscriber,
            body: 'rates dropped',
            channel: $channel,
        );
    }

    private function factoryWithSender(ChannelType $type, Closure $send): ChannelSenderFactory
    {
        $sender = new class($type, $send) implements ChannelSenderInterface {
            public function __construct(
                private readonly ChannelType $type,
                private readonly Closure $send,
            ) {}

            public function type(): ChannelType
            {
                return $this->type;
            }

            public function send(NotificationAttemptDto $attempt): DeliveryResultDto
            {
                return ($this->send)($attempt);
            }
        };

        return new ChannelSenderFactory([$sender]);
    }

    /**
     * Anonymous-class fake that records every markSent / markFailed invocation
     * and explodes if any other interface method is called (anti-cheating guard:
     * the job under test must not reach for recordQueued or paginateNewestFirst).
     */
    private function recordingLogRepo(): NotificationLogRepositoryInterface
    {
        return new class implements NotificationLogRepositoryInterface {
            /** @var list<array{logId:int, payload:?array}> */
            public array $sent = [];

            /** @var list<array{logId:int, error:string}> */
            public array $failed = [];

            public function recordQueued(NotificationAttemptDto $attempt): int
            {
                throw new RuntimeException('recordQueued must not be called from the job under test');
            }

            public function markSent(int $logId, ?array $payload = null): void
            {
                $this->sent[] = ['logId' => $logId, 'payload' => $payload];
            }

            public function markFailed(int $logId, string $error): void
            {
                $this->failed[] = ['logId' => $logId, 'error' => $error];
            }

            public function paginateNewestFirst(int $limit, ?string $cursor = null): NotificationLogPageDto
            {
                throw new RuntimeException('paginateNewestFirst must not be called from the job under test');
            }
        };
    }

    /**
     * @param array<int, array{level: string, message: string, context: array<string, mixed>}> $events
     */
    private function capturingLogger(array &$events): LoggerInterface
    {
        return new class($events) extends NullLogger {
            /** @param array<int, array{level: string, message: string, context: array<string, mixed>}> $events */
            public function __construct(private array &$events) {}

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->events[] = [
                    'level'   => (string) $level,
                    'message' => (string) $message,
                    'context' => $context,
                ];
            }
        };
    }
}
