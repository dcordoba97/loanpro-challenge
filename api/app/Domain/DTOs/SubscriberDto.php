<?php

declare(strict_types=1);

namespace App\Domain\DTOs;

use App\Domain\Enums\ChannelType;

/**
 * A user resolved for a fan-out, with their enabled delivery channels
 * eagerly loaded so the Strategy can stay pure-domain (no follow-up I/O).
 *
 * Email and phone travel with the subscriber so each channel sender can
 * pick its own contact field without a second DB call.
 */
final readonly class SubscriberDto
{
    /**
     * @param ChannelType[] $channels
     */
    public function __construct(
        public int $userId,
        public string $name,
        public string $email,
        public ?string $phone,
        public array $channels,
    ) {}
}
