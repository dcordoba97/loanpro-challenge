<?php

declare(strict_types=1);

namespace App\Domain\DTOs;

/**
 * HTTP-in DTO for POST /api/messages — produced by SendMessageRequest,
 * consumed by NotificationDispatchService. Pure data, no validation.
 */
final readonly class SendMessageDto
{
    public function __construct(
        public int $categoryId,
        public string $body,
    ) {}
}
