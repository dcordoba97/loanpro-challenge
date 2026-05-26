<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Domain\Contracts\MessageRepositoryInterface;
use App\Domain\DTOs\MessageDto;
use App\Models\Message;
use DateTimeImmutable;

/**
 * Persists messages via Eloquent and maps the model to a DTO at the
 * repository boundary so no Eloquent type leaks into the service layer.
 */
final class EloquentMessageRepository implements MessageRepositoryInterface
{
    public function create(int $categoryId, string $body): MessageDto
    {
        $message = Message::create([
            'category_id' => $categoryId,
            'body'        => $body,
        ]);

        return new MessageDto(
            id: (int) $message->id,
            categoryId: (int) $message->category_id,
            body: (string) $message->body,
            createdAt: DateTimeImmutable::createFromMutable($message->created_at->toDateTime()),
        );
    }
}
