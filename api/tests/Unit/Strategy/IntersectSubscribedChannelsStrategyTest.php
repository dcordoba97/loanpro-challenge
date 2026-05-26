<?php

declare(strict_types=1);

namespace Tests\Unit\Strategy;

use App\Domain\DTOs\SubscriberDto;
use App\Domain\Enums\ChannelType;
use App\Domain\Strategy\IntersectSubscribedChannelsStrategy;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class IntersectSubscribedChannelsStrategyTest extends TestCase
{
    #[Test]
    public function no_allowlist_returns_all_subscribed_channels(): void
    {
        $strategy   = new IntersectSubscribedChannelsStrategy();
        $subscriber = $this->subscriber([ChannelType::Sms, ChannelType::Email, ChannelType::Push]);

        $result = $strategy->selectFor($subscriber, categoryId: 1);

        self::assertSame(
            [ChannelType::Sms, ChannelType::Email, ChannelType::Push],
            $result,
        );
    }

    #[Test]
    public function allowlist_narrows_to_overlapping_channels(): void
    {
        $strategy = new IntersectSubscribedChannelsStrategy([
            1 => [ChannelType::Email],
        ]);
        $subscriber = $this->subscriber([ChannelType::Sms, ChannelType::Email, ChannelType::Push]);

        $result = $strategy->selectFor($subscriber, categoryId: 1);

        self::assertSame([ChannelType::Email], $result);
    }

    #[Test]
    public function intersect_preserves_subscriber_channel_order(): void
    {
        $strategy = new IntersectSubscribedChannelsStrategy([
            1 => [ChannelType::Push, ChannelType::Sms], // allowlist order: push, sms
        ]);
        // Subscriber's order: sms, email, push — intersect must keep subscriber's order.
        $subscriber = $this->subscriber([ChannelType::Sms, ChannelType::Email, ChannelType::Push]);

        $result = $strategy->selectFor($subscriber, categoryId: 1);

        self::assertSame([ChannelType::Sms, ChannelType::Push], $result);
    }

    #[Test]
    public function disjoint_allowlist_returns_empty_array(): void
    {
        $strategy = new IntersectSubscribedChannelsStrategy([
            1 => [ChannelType::Push],
        ]);
        $subscriber = $this->subscriber([ChannelType::Sms, ChannelType::Email]);

        $result = $strategy->selectFor($subscriber, categoryId: 1);

        self::assertSame([], $result);
    }

    #[Test]
    public function subscriber_with_no_channels_returns_empty_array_regardless_of_allowlist(): void
    {
        $open       = new IntersectSubscribedChannelsStrategy();
        $restricted = new IntersectSubscribedChannelsStrategy([
            1 => [ChannelType::Sms, ChannelType::Email, ChannelType::Push],
        ]);
        $bob = $this->subscriber([]);

        self::assertSame([], $open->selectFor($bob, categoryId: 1));
        self::assertSame([], $restricted->selectFor($bob, categoryId: 1));
    }

    #[Test]
    public function category_not_in_allowlist_falls_through_to_all_subscribed(): void
    {
        $strategy = new IntersectSubscribedChannelsStrategy([
            1 => [ChannelType::Email],
            2 => [ChannelType::Push],
        ]);
        $subscriber = $this->subscriber([ChannelType::Sms, ChannelType::Email]);

        $result = $strategy->selectFor($subscriber, categoryId: 99);

        self::assertSame([ChannelType::Sms, ChannelType::Email], $result);
    }

    #[Test]
    public function result_is_a_zero_indexed_list_after_filter(): void
    {
        // Regression guard: array_filter without array_values would leave gaps in keys.
        $strategy = new IntersectSubscribedChannelsStrategy([
            1 => [ChannelType::Email],
        ]);
        $subscriber = $this->subscriber([ChannelType::Sms, ChannelType::Email, ChannelType::Push]);

        $result = $strategy->selectFor($subscriber, categoryId: 1);

        self::assertSame([0], array_keys($result), 'result must be reindexed to a 0-based list');
    }

    /**
     * @param ChannelType[] $channels
     */
    private function subscriber(array $channels): SubscriberDto
    {
        return new SubscriberDto(
            userId: 1,
            name: 'Test',
            email: 'test@example.com',
            phone: '+15550000001',
            channels: $channels,
        );
    }
}
