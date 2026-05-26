<?php

declare(strict_types=1);

namespace App\Domain\Contracts;

use App\Domain\DTOs\SubscriberDto;

/**
 * Resolves the recipient fan-out for a category.
 *
 * Returns subscribers WITH their enabled channels eagerly loaded so the
 * Strategy can stay pure-domain (no follow-up DB calls per subscriber).
 */
interface UserProviderInterface
{
    /**
     * @return SubscriberDto[] subscribers of the given category, in stable order
     */
    public function subscribersForCategory(int $categoryId): array;
}
