<?php

declare(strict_types=1);

namespace App\Domain\DTOs;

use App\Domain\Enums\ChannelType;
use App\Domain\Enums\DeliveryStatus;
use DateTimeImmutable;

/**
 * One row from the log history endpoint. Flat by design — the HTTP Resource
 * layer reshapes it into the nested { message: {...}, user: {...} } JSON form
 * defined by the API contract.
 */
final readonly class NotificationLogDto
{
    public function __construct(
        public int $id,
        public int $messageId,
        public string $messageBody,
        public int $categoryId,
        public string $categorySlug,
        public int $userId,
        public string $userName,
        public ChannelType $channel,
        public DeliveryStatus $status,
        public int $attempts,
        public ?string $error,
        public ?DateTimeImmutable $sentAt,
        public DateTimeImmutable $createdAt,
    ) {}
}
