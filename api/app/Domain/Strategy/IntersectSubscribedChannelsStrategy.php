<?php

declare(strict_types=1);

namespace App\Domain\Strategy;

use App\Domain\Contracts\ChannelSelectionStrategyInterface;
use App\Domain\DTOs\SubscriberDto;
use App\Domain\Enums\ChannelType;

/**
 * Default channel-selection strategy: intersect the subscriber's enabled channels
 * with the per-category allowlist.
 *
 * If no allowlist exists for a category, every subscribed channel is selected
 * (today's behavior — Sports/Finance/Movies all accept SMS/Email/Push).
 *
 * The constructor argument is a data hook for the future case "Category X only
 * accepts channels Y, Z" — extending behavior requires no code change here, only
 * a different binding in DomainServiceProvider.
 */
final class IntersectSubscribedChannelsStrategy implements ChannelSelectionStrategyInterface
{
    /**
     * @param array<int, ChannelType[]> $categoryAllowList map keyed by category_id; missing keys mean "any channel"
     */
    public function __construct(
        private readonly array $categoryAllowList = [],
    ) {}

    /**
     * @return ChannelType[]
     */
    public function selectFor(SubscriberDto $subscriber, int $categoryId): array
    {
        if (! isset($this->categoryAllowList[$categoryId])) {
            return $subscriber->channels;
        }

        $allowed = $this->categoryAllowList[$categoryId];

        return array_values(array_filter(
            $subscriber->channels,
            static fn (ChannelType $channel): bool => in_array($channel, $allowed, true),
        ));
    }
}
