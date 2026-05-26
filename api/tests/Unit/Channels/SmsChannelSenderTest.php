<?php

declare(strict_types=1);

namespace Tests\Unit\Channels;

use App\Channels\SmsChannelSender;
use App\Domain\DTOs\NotificationAttemptDto;
use App\Domain\DTOs\SubscriberDto;
use App\Domain\Enums\ChannelType;
use App\Domain\Enums\DeliveryStatus;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

final class SmsChannelSenderTest extends TestCase
{
    #[Test]
    public function type_returns_sms(): void
    {
        $sender = new SmsChannelSender(new NullLogger());

        self::assertSame(ChannelType::Sms, $sender->type());
    }

    #[Test]
    public function happy_path_returns_sent_with_payload(): void
    {
        $sender = new SmsChannelSender(new NullLogger());

        $result = $sender->send($this->attempt($this->subscriberWithPhone('+15550000001')));

        self::assertSame(DeliveryStatus::Sent, $result->status);
        self::assertNotNull($result->payload);
        self::assertSame('sms', $result->payload['channel']);
        self::assertSame('+15550000001', $result->payload['to']);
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

        (new SmsChannelSender($logger))->send($this->attempt($this->subscriberWithPhone('+15550000001')));

        self::assertCount(1, $events);
        self::assertSame('sms.send.simulated', $events[0]['message']);
        self::assertSame(99, $events[0]['context']['message_id']);
        self::assertSame(1, $events[0]['context']['user_id']);
        self::assertArrayHasKey('reference', $events[0]['context']);
    }

    #[Test]
    public function missing_phone_returns_failed_without_throwing(): void
    {
        $sender = new SmsChannelSender(new NullLogger());

        $result = $sender->send($this->attempt($this->subscriberWithPhone(null)));

        self::assertSame(DeliveryStatus::Failed, $result->status);
        self::assertSame('subscriber has no phone number', $result->error);
        self::assertNull($result->payload);
    }

    #[Test]
    public function blank_phone_returns_failed(): void
    {
        $sender = new SmsChannelSender(new NullLogger());

        $result = $sender->send($this->attempt($this->subscriberWithPhone('   ')));

        self::assertSame(DeliveryStatus::Failed, $result->status);
        self::assertSame('subscriber has no phone number', $result->error);
    }

    #[Test]
    public function simulate_failure_flag_returns_failed_without_throwing(): void
    {
        $sender = new SmsChannelSender(new NullLogger(), simulateFailure: true);

        $result = $sender->send($this->attempt($this->subscriberWithPhone('+15550000001')));

        self::assertSame(DeliveryStatus::Failed, $result->status);
        self::assertSame('simulated sms provider outage', $result->error);
    }

    private function subscriberWithPhone(?string $phone): SubscriberDto
    {
        return new SubscriberDto(
            userId: 1,
            name: 'Alice',
            email: 'alice@example.com',
            phone: $phone,
            channels: [ChannelType::Sms],
        );
    }

    private function attempt(SubscriberDto $subscriber): NotificationAttemptDto
    {
        return new NotificationAttemptDto(
            messageId: 99,
            subscriber: $subscriber,
            body: 'hi',
            channel: ChannelType::Sms,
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
