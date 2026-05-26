<?php

declare(strict_types=1);

namespace App\Channels;

use App\Domain\Contracts\ChannelSenderInterface;
use App\Domain\DTOs\DeliveryResultDto;
use App\Domain\DTOs\NotificationAttemptDto;
use App\Domain\Enums\ChannelType;
use Psr\Log\LoggerInterface;

/**
 * Email channel sender — simulates an SMTP/API call by logging a structured
 * event and returning a payload that downstream layers can persist as
 * proof-of-attempt.
 *
 * No knowledge of other channels, no HTTP concerns, no DB. This is a leaf.
 *
 * The `simulateFailure` flag is wired from env in DomainServiceProvider so the
 * fault-tolerance demo (T25) and unit tests can force a deterministic failure
 * without touching real delivery code.
 */
final class EmailChannelSender implements ChannelSenderInterface
{
    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly bool $simulateFailure = false,
    ) {}

    public function type(): ChannelType
    {
        return ChannelType::Email;
    }

    public function send(NotificationAttemptDto $attempt): DeliveryResultDto
    {
        $email = trim($attempt->subscriber->email);
        if ($email === '') {
            return DeliveryResultDto::failure('subscriber has no email address');
        }

        if ($this->simulateFailure) {
            return DeliveryResultDto::failure('simulated email provider outage');
        }

        $payload = [
            'channel'   => $this->type()->value,
            'to'        => $email,
            'body'      => $attempt->body,
            'simulated' => true,
            'reference' => bin2hex(random_bytes(8)),
        ];

        $this->logger->info('email.send.simulated', [
            'message_id' => $attempt->messageId,
            'user_id'    => $attempt->subscriber->userId,
            'reference'  => $payload['reference'],
        ]);

        return DeliveryResultDto::success($payload);
    }
}
