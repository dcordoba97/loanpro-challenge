<?php

declare(strict_types=1);

namespace App\Domain\Contracts;

use App\Domain\DTOs\MessageDto;

/**
 * Persistence boundary for the messages aggregate.
 *
 * Eloquent stays behind this interface — the service layer only ever sees DTOs.
 */
interface MessageRepositoryInterface
{
    public function create(int $categoryId, string $body): MessageDto;
}
