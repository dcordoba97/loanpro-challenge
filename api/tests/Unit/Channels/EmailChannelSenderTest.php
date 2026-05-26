<?php

declare(strict_types=1);

namespace Tests\Unit\Channels;

use App\Channels\EmailChannelSender;
use App\Domain\DTOs\NotificationAttemptDto;
use App\Domain\DTOs\SubscriberDto;
use App\Domain\Enums\ChannelType;
use App\Domain\Enums\DeliveryStatus;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

final class EmailChannelSenderTest extends TestCase
{
    #[Test]
    public function type_returns_email(): void
    {
        $sender = new EmailChannelSender(new NullLogger());

        self::assertSame(ChannelType::Email, $sender->type());
    }

    #[Test]
    public function happy_path_returns_sent_with_payload(): void
    {
        $sender = new EmailChannelSender(new NullLogger());

        $result = $sender->send($this->attempt($this->subscriberWithEmail('alice@example.com')));

        self::assertSame(DeliveryStatus::Sent, $result->status);
        self::assertSame('email', $result->payload['channel']);
        self::assertSame('alice@example.com', $result->payload['to']);
        self::assertSame('hi', $result->payload['body']);
        self::assertTrue($result->payload['simulated']);
        self::assertMatchesRegularExpression('/^[a-f0-9]{16}$/', $result->payload['reference']);
        self::assertNull($result->error);
    }

    #[Test]
    public function logs_structured_event_on_success(): void
    {
        $events = [];
        $logger = $this->capturingLogger($events);

        (new EmailChannelSender($logger))->send($this->attempt($this->subscriberWithEmail('alice@example.com')));

        self::assertCount(1, $events);
        self::assertSame('email.send.simulated', $events[0]['message']);
        self::assertSame(99, $events[0]['context']['message_id']);
        self::assertSame(1, $events[0]['context']['user_id']);
    }

    #[Test]
    public function blank_email_returns_failed_without_throwing(): void
    {
        $sender = new EmailChannelSender(new NullLogger());

        $result = $sender->send($this->attempt($this->subscriberWithEmail('   ')));

        self::assertSame(DeliveryStatus::Failed, $result->status);
        self::assertSame('subscriber has no email address', $result->error);
        self::assertNull($result->payload);
    }

    #[Test]
    public function simulate_failure_flag_returns_failed_without_throwing(): void
    {
        $sender = new EmailChannelSender(new NullLogger(), simulateFailure: true);

        $result = $sender->send($this->attempt($this->subscriberWithEmail('alice@example.com')));

        self::assertSame(DeliveryStatus::Failed, $result->status);
        self::assertSame('simulated email provider outage', $result->error);
    }

    private function subscriberWithEmail(string $email): SubscriberDto
    {
        return new SubscriberDto(
            userId: 1,
            name: 'Alice',
            email: $email,
            phone: null,
            channels: [ChannelType::Email],
        );
    }

    private function attempt(SubscriberDto $subscriber): NotificationAttemptDto
    {
        return new NotificationAttemptDto(
            messageId: 99,
            subscriber: $subscriber,
            body: 'hi',
            channel: ChannelType::Email,
        );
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
