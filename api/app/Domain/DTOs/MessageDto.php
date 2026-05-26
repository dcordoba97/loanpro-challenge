<?php

declare(strict_types=1);

namespace App\Domain\DTOs;

use DateTimeImmutable;

/**
 * Output of MessageRepository::create — represents a persisted message row.
 */
final readonly class MessageDto
{
    public function __construct(
        public int $id,
        public int $categoryId,
        public string $body,
        public DateTimeImmutable $createdAt,
    ) {}
}
