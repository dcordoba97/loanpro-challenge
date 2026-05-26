<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Domain\Contracts\UserProviderInterface;
use App\Domain\DTOs\SubscriberDto;
use App\Domain\Enums\ChannelType;
use Illuminate\Database\ConnectionInterface;

/**
 * Resolves "users subscribed to category X, with their enabled channels".
 *
 * Implemented as a single LEFT JOIN aggregation rather than per-user channel
 * queries — keeps the fan-out lookup at O(1) round-trip regardless of subscriber
 * count.
 *
 * A subscriber with zero channels (Bob in the seed data) still appears in the
 * result with an empty channels[] — the Strategy returns [] for them, and the
 * service emits no log rows. That's the correct "subscribed-but-no-channels"
 * behavior per the brief.
 */
final class EloquentUserProvider implements UserProviderInterface
{
    public function __construct(
        private readonly ConnectionInterface $db,
    ) {}

    /**
     * @return SubscriberDto[]
     */
    public function subscribersForCategory(int $categoryId): array
    {
        $rows = $this->db->table('users as u')
            ->join('user_subscriptions as us', 'us.user_id', '=', 'u.id')
            ->leftJoin('user_channels as uc', 'uc.user_id', '=', 'u.id')
            ->leftJoin('channels as ch', 'ch.id', '=', 'uc.channel_id')
            ->where('us.category_id', $categoryId)
            ->select([
                'u.id as user_id',
                'u.name',
                'u.email',
                'u.phone',
                'ch.code as channel_code',
            ])
            ->orderBy('u.id')
            ->get();

        $accumulator = [];
        foreach ($rows as $row) {
            $userId = (int) $row->user_id;

            if (! isset($accumulator[$userId])) {
                $accumulator[$userId] = [
                    'user_id'  => $userId,
                    'name'     => (string) $row->name,
                    'email'    => (string) $row->email,
                    'phone'    => $row->phone !== null ? (string) $row->phone : null,
                    'channels' => [],
                ];
            }

            if ($row->channel_code !== null) {
                $channel = ChannelType::from((string) $row->channel_code);
                if (! in_array($channel, $accumulator[$userId]['channels'], true)) {
                    $accumulator[$userId]['channels'][] = $channel;
                }
            }
        }

        return array_map(
            static fn (array $u): SubscriberDto => new SubscriberDto(
                userId: $u['user_id'],
                name: $u['name'],
                email: $u['email'],
                phone: $u['phone'],
                channels: $u['channels'],
            ),
            array_values($accumulator),
        );
    }
}
