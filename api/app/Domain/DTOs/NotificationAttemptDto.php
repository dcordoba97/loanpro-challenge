<?php

declare(strict_types=1);

namespace App\Domain\DTOs;

use App\Domain\Enums\ChannelType;

/**
 * One (message, user, channel) delivery attempt — the unit of work consumed
 * by ChannelSenderInterface::send().
 *
 * Carries the full SubscriberDto so each channel sender selects its own
 * contact field (email for Email, phone for SMS, etc.) without a back-channel.
 */
final readonly class NotificationAttemptDto
{
    public function __construct(
        public int $messageId,
        public SubscriberDto $subscriber,
        public string $body,
        public ChannelType $channel,
    ) {}
}
