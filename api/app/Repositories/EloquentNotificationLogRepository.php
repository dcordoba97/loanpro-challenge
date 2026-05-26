<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Domain\Contracts\NotificationLogRepositoryInterface;
use App\Domain\DTOs\NotificationAttemptDto;
use App\Domain\DTOs\NotificationLogDto;
use App\Domain\DTOs\NotificationLogPageDto;
use App\Domain\Enums\ChannelType;
use App\Domain\Enums\DeliveryStatus;
use DateTimeImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Eloquent + Query Builder hybrid: Eloquent for single-row writes (concise
 * mass-assignment), Query Builder for the joined pagination read (precise
 * cursor handling without N+1 relationship hydration).
 *
 * Maps ChannelType ↔ channels.id once per instance via the seeded catalog.
 */
final class EloquentNotificationLogRepository implements NotificationLogRepositoryInterface
{
    /** @var array<string, int>|null channels.code => channels.id */
    private ?array $channelMap = null;

    public function __construct(
        private readonly ConnectionInterface $db,
    ) {}

    public function recordQueued(NotificationAttemptDto $attempt): int
    {
        $now = Carbon::now();

        $id = $this->db->table('notification_logs')->insertGetId([
            'message_id' => $attempt->messageId,
            'user_id'    => $attempt->subscriber->userId,
            'channel_id' => $this->channelId($attempt->channel),
            'status'     => DeliveryStatus::Queued->value,
            'attempts'   => 0,
            'error'      => null,
            'payload'    => null,
            'sent_at'    => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return (int) $id;
    }

    public function markSent(int $logId, ?array $payload = null): void
    {
        $this->db->table('notification_logs')
            ->where('id', $logId)
            ->update([
                'status'     => DeliveryStatus::Sent->value,
                'attempts'   => new Expression('attempts + 1'),
                'error'      => null,
                'payload'    => $payload !== null ? json_encode($payload, JSON_THROW_ON_ERROR) : null,
                'sent_at'    => Carbon::now(),
                'updated_at' => Carbon::now(),
            ]);
    }

    public function markFailed(int $logId, string $error): void
    {
        $this->db->table('notification_logs')
            ->where('id', $logId)
            ->update([
                'status'     => DeliveryStatus::Failed->value,
                'attempts'   => new Expression('attempts + 1'),
                'error'      => $error,
                'updated_at' => Carbon::now(),
            ]);
    }

    public function paginateNewestFirst(int $limit, ?string $cursor = null): NotificationLogPageDto
    {
        $query = $this->db->table('notification_logs as nl')
            ->join('messages as m', 'm.id', '=', 'nl.message_id')
            ->join('categories as cat', 'cat.id', '=', 'm.category_id')
            ->join('users as u', 'u.id', '=', 'nl.user_id')
            ->join('channels as ch', 'ch.id', '=', 'nl.channel_id')
            ->select([
                'nl.id',
                'nl.message_id',
                'nl.user_id',
                'nl.status',
                'nl.attempts',
                'nl.error',
                'nl.sent_at',
                'nl.created_at',
                'm.body as message_body',
                'cat.id as category_id',
                'cat.slug as category_slug',
                'u.name as user_name',
                'ch.code as channel_code',
            ])
            ->orderBy('nl.created_at', 'desc')
            ->orderBy('nl.id', 'desc')
            ->limit($limit + 1);

        if ($cursor !== null) {
            $decoded = $this->decodeCursor($cursor);
            $query->where(function ($q) use ($decoded): void {
                $q->where('nl.created_at', '<', $decoded['created_at'])
                  ->orWhere(function ($q2) use ($decoded): void {
                      $q2->where('nl.created_at', '=', $decoded['created_at'])
                         ->where('nl.id', '<', $decoded['id']);
                  });
            });
        }

        $rows = $query->get();

        $hasMore = $rows->count() > $limit;
        if ($hasMore) {
            $rows = $rows->take($limit);
        }

        $data = $rows->map(fn ($row): NotificationLogDto => new NotificationLogDto(
            id: (int) $row->id,
            messageId: (int) $row->message_id,
            messageBody: (string) $row->message_body,
            categoryId: (int) $row->category_id,
            categorySlug: (string) $row->category_slug,
            userId: (int) $row->user_id,
            userName: (string) $row->user_name,
            channel: ChannelType::from((string) $row->channel_code),
            status: DeliveryStatus::from((string) $row->status),
            attempts: (int) $row->attempts,
            error: $row->error,
            sentAt: $row->sent_at ? new DateTimeImmutable((string) $row->sent_at) : null,
            createdAt: new DateTimeImmutable((string) $row->created_at),
        ))->all();

        $nextCursor = null;
        if ($hasMore && $data !== []) {
            $last = end($data);
            $nextCursor = $this->encodeCursor($last->createdAt, $last->id);
        }

        return new NotificationLogPageDto($data, $nextCursor);
    }

    private function channelId(ChannelType $type): int
    {
        if ($this->channelMap === null) {
            $this->channelMap = $this->db->table('channels')->pluck('id', 'code')->all();
        }

        if (! isset($this->channelMap[$type->value])) {
            throw new RuntimeException("Channel not seeded in catalog: {$type->value}");
        }

        return (int) $this->channelMap[$type->value];
    }

    private function encodeCursor(DateTimeImmutable $createdAt, int $id): string
    {
        return base64_encode(json_encode([
            'created_at' => $createdAt->format('Y-m-d H:i:s.u'),
            'id'         => $id,
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * @return array{created_at: string, id: int}
     */
    private function decodeCursor(string $cursor): array
    {
        try {
            $decoded = json_decode((string) base64_decode($cursor, true), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new RuntimeException('Invalid pagination cursor');
        }

        if (! is_array($decoded) || ! isset($decoded['created_at'], $decoded['id'])) {
            throw new RuntimeException('Invalid pagination cursor');
        }

        return [
            'created_at' => (string) $decoded['created_at'],
            'id'         => (int) $decoded['id'],
        ];
    }
}
