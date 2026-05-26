<?php

declare(strict_types=1);

namespace App\Domain\Contracts;

use App\Domain\DTOs\SubscriberDto;
use App\Domain\Enums\ChannelType;

/**
 * Resolves the set of channels to use for a given (subscriber, category) pair.
 *
 * Pure-domain Strategy: no I/O. The subscriber's enabled channels are provided
 * by the caller (loaded once by UserProviderInterface) so this implementation
 * can stay deterministic and unit-testable without DB access.
 */
interface ChannelSelectionStrategyInterface
{
    /**
     * @return ChannelType[] zero or more channels to dispatch on; empty means "skip this subscriber"
     */
    public function selectFor(SubscriberDto $subscriber, int $categoryId): array;
}
