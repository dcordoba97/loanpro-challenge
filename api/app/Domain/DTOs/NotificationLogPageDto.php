<?php

declare(strict_types=1);

namespace App\Domain\DTOs;

/**
 * Paginated, newest-first result for NotificationLogRepository::paginateNewestFirst.
 *
 * `nextCursor` is a base64-encoded (created_at, id) pair to keep listing stable
 * under concurrent inserts; null means no further pages.
 */
final readonly class NotificationLogPageDto
{
    /**
     * @param NotificationLogDto[] $data
     */
    public function __construct(
        public array $data,
        public ?string $nextCursor,
    ) {}
}
