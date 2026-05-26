<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Domain\Contracts\ChannelSelectionStrategyInterface;
use App\Domain\Contracts\MessageRepositoryInterface;
use App\Domain\Contracts\NotificationLogRepositoryInterface;
use App\Domain\Contracts\UserProviderInterface;
use App\Domain\DTOs\MessageDto;
use App\Domain\DTOs\NotificationAttemptDto;
use App\Domain\DTOs\NotificationLogPageDto;
use App\Domain\DTOs\SendMessageDto;
use App\Domain\DTOs\SubscriberDto;
use App\Domain\Enums\ChannelType;
use App\Domain\Services\NotificationDispatchService;
use App\Jobs\DispatchNotificationJob;
use DateTimeImmutable;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Database\ConnectionInterface;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class NotificationDispatchServiceTest extends TestCase
{
    #[Test]
    public function happy_path_creates_message_logs_and_dispatches_one_job_per_attempt(): void
    {
        $alice = $this->subscriber(1, 'Alice', [ChannelType::Sms, ChannelType::Email]);

        $messages = $this->messageRepoReturning(101, 5, 'rates dropped');
        $users    = $this->userProviderReturning([$alice]);
        $strategy = $this->passthroughStrategy();
        $logs     = $this->recordingLogRepo();
        $captor   = $this->recordingDispatcher();
        $db       = $this->passthroughConnection();

        $service = new NotificationDispatchService($messages, $users, $strategy, $logs, $captor->bus, $db);

        $result = $service->dispatch(new SendMessageDto(5, 'rates dropped'));

        self::assertSame(101, $result->message->id);
        self::assertSame(5, $result->message->categoryId);
        self::assertSame('rates dropped', $result->message->body);
        self::assertSame(2, $result->queuedAttempts);

        self::assertCount(2, $logs->recorded);
        self::assertSame(ChannelType::Sms, $logs->recorded[0]->channel);
        self::assertSame(ChannelType::Email, $logs->recorded[1]->channel);
        self::assertSame(1, $logs->recorded[0]->subscriber->userId);

        self::assertCount(2, $captor->jobs);
        self::assertInstanceOf(DispatchNotificationJob::class, $captor->jobs[0]);
        self::assertSame(ChannelType::Sms, $captor->jobs[0]->attempt->channel);
        self::assertSame(ChannelType::Email, $captor->jobs[1]->attempt->channel);
        // Log IDs assigned by repo in order 1, 2 — jobs carry the right ones.
        self::assertSame(1, $captor->jobs[0]->logId);
        self::assertSame(2, $captor->jobs[1]->logId);
    }

    #[Test]
    public function no_subscribers_creates_message_but_emits_zero_logs_and_jobs(): void
    {
        $messages = $this->messageRepoReturning(101, 3, 'noone home');
        $users    = $this->userProviderReturning([]);
        $strategy = $this->passthroughStrategy();
        $logs     = $this->recordingLogRepo();
        $captor   = $this->recordingDispatcher();
        $db       = $this->passthroughConnection();

        $service = new NotificationDispatchService($messages, $users, $strategy, $logs, $captor->bus, $db);

        $result = $service->dispatch(new SendMessageDto(3, 'noone home'));

        self::assertSame(0, $result->queuedAttempts);
        self::assertSame(101, $result->message->id);
        self::assertSame([], $logs->recorded);
        self::assertSame([], $captor->jobs);
    }

    #[Test]
    public function subscribed_subscriber_with_no_channels_produces_zero_logs(): void
    {
        $bob = $this->subscriber(2, 'Bob', []);

        $messages = $this->messageRepoReturning(101, 2, 'hi bob');
        $users    = $this->userProviderReturning([$bob]);
        $strategy = $this->passthroughStrategy();
        $logs     = $this->recordingLogRepo();
        $captor   = $this->recordingDispatcher();
        $db       = $this->passthroughConnection();

        $service = new NotificationDispatchService($messages, $users, $strategy, $logs, $captor->bus, $db);

        $result = $service->dispatch(new SendMessageDto(2, 'hi bob'));

        self::assertSame(0, $result->queuedAttempts);
        self::assertSame([], $logs->recorded);
        self::assertSame([], $captor->jobs);
    }

    #[Test]
    public function fan_out_multiplies_subscribers_by_their_channel_intersect(): void
    {
        // Mirrors the seeded "finance" case: Alice×3, Bob×0, Carol×1, Frank×1 → 5 attempts.
        $alice = $this->subscriber(1, 'Alice', [ChannelType::Sms, ChannelType::Email, ChannelType::Push]);
        $bob   = $this->subscriber(2, 'Bob',   []);
        $carol = $this->subscriber(3, 'Carol', [ChannelType::Email]);
        $frank = $this->subscriber(6, 'Frank', [ChannelType::Push]);

        $messages = $this->messageRepoReturning(101, 2, 'rates dropped');
        $users    = $this->userProviderReturning([$alice, $bob, $carol, $frank]);
        $strategy = $this->passthroughStrategy();
        $logs     = $this->recordingLogRepo();
        $captor   = $this->recordingDispatcher();
        $db       = $this->passthroughConnection();

        $service = new NotificationDispatchService($messages, $users, $strategy, $logs, $captor->bus, $db);

        $result = $service->dispatch(new SendMessageDto(2, 'rates dropped'));

        self::assertSame(5, $result->queuedAttempts);
        self::assertCount(5, $logs->recorded);
        self::assertCount(5, $captor->jobs);

        // Job for each Alice channel, then Carol email, then Frank push.
        $channels = array_map(fn (DispatchNotificationJob $j) => $j->attempt->channel, $captor->jobs);
        self::assertSame(
            [ChannelType::Sms, ChannelType::Email, ChannelType::Push, ChannelType::Email, ChannelType::Push],
            $channels,
        );
        $userIds = array_map(fn (DispatchNotificationJob $j) => $j->attempt->subscriber->userId, $captor->jobs);
        self::assertSame([1, 1, 1, 3, 6], $userIds);
    }

    #[Test]
    public function blank_body_throws_before_touching_any_collaborator(): void
    {
        $messages = $this->failingMessageRepo();
        $users    = $this->failingUserProvider();
        $strategy = $this->passthroughStrategy();
        $logs     = $this->recordingLogRepo();
        $captor   = $this->recordingDispatcher();
        $db       = $this->failingConnection(); // transaction must NOT be entered

        $service = new NotificationDispatchService($messages, $users, $strategy, $logs, $captor->bus, $db);

        try {
            $service->dispatch(new SendMessageDto(2, '   '));
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            self::assertSame('Message body must not be blank', $e->getMessage());
        }

        self::assertSame([], $logs->recorded, 'no log writes allowed on validation fail');
        self::assertSame([], $captor->jobs, 'no jobs dispatched on validation fail');
    }

    #[Test]
    public function dependency_failure_in_log_repo_bubbles_and_rolls_back_transaction(): void
    {
        $alice = $this->subscriber(1, 'Alice', [ChannelType::Sms]);

        $messages = $this->messageRepoReturning(101, 2, 'will fail');
        $users    = $this->userProviderReturning([$alice]);
        $strategy = $this->passthroughStrategy();
        $logs     = $this->throwingLogRepo(new RuntimeException('db down'));
        $captor   = $this->recordingDispatcher();
        // Wrap transaction so we can prove the closure was entered AND its exception propagated.
        $entered = false;
        $db = new class($entered) implements ConnectionInterface {
            public function __construct(private bool &$entered) {}

            public function transaction($callback, $attempts = 1)
            {
                $this->entered = true;

                return $callback($this);
            }

            public function table($table, $as = null) { throw new RuntimeException('not used'); }
            public function raw($value) { throw new RuntimeException('not used'); }
            public function selectOne($query, $bindings = [], $useReadPdo = true) { throw new RuntimeException('not used'); }
            public function scalar($query, $bindings = [], $useReadPdo = true) { throw new RuntimeException('not used'); }
            public function select($query, $bindings = [], $useReadPdo = true) { throw new RuntimeException('not used'); }
            public function cursor($query, $bindings = [], $useReadPdo = true) { throw new RuntimeException('not used'); }
            public function insert($query, $bindings = []) { throw new RuntimeException('not used'); }
            public function update($query, $bindings = []) { throw new RuntimeException('not used'); }
            public function delete($query, $bindings = []) { throw new RuntimeException('not used'); }
            public function statement($query, $bindings = []) { throw new RuntimeException('not used'); }
            public function affectingStatement($query, $bindings = []) { throw new RuntimeException('not used'); }
            public function unprepared($query) { throw new RuntimeException('not used'); }
            public function prepareBindings(array $bindings) { return $bindings; }
            public function beginTransaction() {}
            public function commit() {}
            public function rollBack($toLevel = null) {}
            public function transactionLevel() { return 0; }
            public function pretend($callback) { return []; }
            public function getDatabaseName() { return 'test'; }
        };

        $service = new NotificationDispatchService($messages, $users, $strategy, $logs, $captor->bus, $db);

        $threw = false;
        try {
            $service->dispatch(new SendMessageDto(2, 'will fail'));
        } catch (RuntimeException $e) {
            $threw = true;
            self::assertSame('db down', $e->getMessage());
        }

        self::assertTrue($threw, 'log-repo exception must bubble');
        self::assertTrue($entered, 'transaction closure must have been entered');
        self::assertSame([], $captor->jobs, 'no job should be dispatched if its log row write failed');
    }

    // ---- helpers ------------------------------------------------------------

    private function subscriber(int $id, string $name, array $channels): SubscriberDto
    {
        return new SubscriberDto(
            userId: $id,
            name: $name,
            email: strtolower($name) . '@example.com',
            phone: null,
            channels: $channels,
        );
    }

    private function messageRepoReturning(int $id, int $categoryId, string $body): MessageRepositoryInterface
    {
        return new class($id, $categoryId, $body) implements MessageRepositoryInterface {
            public function __construct(
                private readonly int $id,
                private readonly int $categoryId,
                private readonly string $body,
            ) {}

            public function create(int $categoryId, string $body): MessageDto
            {
                return new MessageDto($this->id, $this->categoryId, $body, new DateTimeImmutable());
            }
        };
    }

    private function failingMessageRepo(): MessageRepositoryInterface
    {
        return new class implements MessageRepositoryInterface {
            public function create(int $categoryId, string $body): MessageDto
            {
                throw new RuntimeException('must not be called');
            }
        };
    }

    /**
     * @param SubscriberDto[] $subs
     */
    private function userProviderReturning(array $subs): UserProviderInterface
    {
        return new class($subs) implements UserProviderInterface {
            /** @param SubscriberDto[] $subs */
            public function __construct(private readonly array $subs) {}

            public function subscribersForCategory(int $categoryId): array
            {
                return $this->subs;
            }
        };
    }

    private function failingUserProvider(): UserProviderInterface
    {
        return new class implements UserProviderInterface {
            public function subscribersForCategory(int $categoryId): array
            {
                throw new RuntimeException('must not be called');
            }
        };
    }

    private function passthroughStrategy(): ChannelSelectionStrategyInterface
    {
        return new class implements ChannelSelectionStrategyInterface {
            public function selectFor(SubscriberDto $subscriber, int $categoryId): array
            {
                return $subscriber->channels;
            }
        };
    }

    /**
     * In-memory log repository that assigns sequential ids and records every recordQueued call.
     */
    private function recordingLogRepo(): object
    {
        return new class implements NotificationLogRepositoryInterface {
            /** @var NotificationAttemptDto[] */
            public array $recorded = [];
            private int $nextId = 1;

            public function recordQueued(NotificationAttemptDto $attempt): int
            {
                $this->recorded[] = $attempt;

                return $this->nextId++;
            }

            public function markSent(int $logId, ?array $payload = null): void {}
            public function markFailed(int $logId, string $error): void {}

            public function paginateNewestFirst(int $limit, ?string $cursor = null): NotificationLogPageDto
            {
                return new NotificationLogPageDto([], null);
            }
        };
    }

    private function throwingLogRepo(\Throwable $error): NotificationLogRepositoryInterface
    {
        return new class($error) implements NotificationLogRepositoryInterface {
            public function __construct(private readonly \Throwable $error) {}

            public function recordQueued(NotificationAttemptDto $attempt): int
            {
                throw $this->error;
            }

            public function markSent(int $logId, ?array $payload = null): void {}
            public function markFailed(int $logId, string $error): void {}

            public function paginateNewestFirst(int $limit, ?string $cursor = null): NotificationLogPageDto
            {
                return new NotificationLogPageDto([], null);
            }
        };
    }

    /**
     * @return object{bus: Dispatcher, jobs: list<mixed>}
     */
    private function recordingDispatcher(): object
    {
        $captor = new class {
            public Dispatcher $bus;
            /** @var list<mixed> */
            public array $jobs = [];
        };

        $captor->bus = $this->createMock(Dispatcher::class);
        $captor->bus->method('dispatch')->willReturnCallback(function ($job) use ($captor) {
            $captor->jobs[] = $job;

            return null;
        });

        return $captor;
    }

    private function passthroughConnection(): ConnectionInterface
    {
        $mock = $this->createMock(ConnectionInterface::class);
        $mock->method('transaction')
            ->willReturnCallback(fn ($cb) => $cb($mock));

        return $mock;
    }

    private function failingConnection(): ConnectionInterface
    {
        $mock = $this->createMock(ConnectionInterface::class);
        $mock->method('transaction')
            ->willReturnCallback(function () {
                throw new RuntimeException('transaction must not be entered');
            });

        return $mock;
    }
}
