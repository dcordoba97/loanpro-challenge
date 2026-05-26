<?php

declare(strict_types=1);

namespace App\Channels;

use App\Domain\Contracts\ChannelSenderInterface;
use App\Domain\DTOs\DeliveryResultDto;
use App\Domain\DTOs\NotificationAttemptDto;
use App\Domain\Enums\ChannelType;
use Psr\Log\LoggerInterface;

/**
 * Push channel sender — simulates a mobile push provider call by logging a
 * structured event and returning a payload that downstream layers can persist
 * as proof-of-attempt.
 *
 * Unlike SMS/Email, Push has no per-user contact field on `users` (the brief
 * does not include a device_token column), so the recipient is identified by
 * user_id directly. In a real system this would be resolved against a push-
 * registration table by user_id.
 *
 * No knowledge of other channels, no HTTP concerns, no DB. This is a leaf.
 */
final class PushChannelSender implements ChannelSenderInterface
{
    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly bool $simulateFailure = false,
    ) {}

    public function type(): ChannelType
    {
        return ChannelType::Push;
    }

    public function send(NotificationAttemptDto $attempt): DeliveryResultDto
    {
        if ($this->simulateFailure) {
            return DeliveryResultDto::failure('simulated push provider outage');
        }

        $payload = [
            'channel'   => $this->type()->value,
            'to'        => 'user:' . $attempt->subscriber->userId,
            'body'      => $attempt->body,
            'simulated' => true,
            'reference' => bin2hex(random_bytes(8)),
        ];

        $this->logger->info('push.send.simulated', [
            'message_id' => $attempt->messageId,
            'user_id'    => $attempt->subscriber->userId,
            'reference'  => $payload['reference'],
        ]);

        return DeliveryResultDto::success($payload);
    }
}
