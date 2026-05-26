<?php

declare(strict_types=1);

namespace Tests\Unit\Repositories;

use App\Domain\DTOs\NotificationAttemptDto;
use App\Domain\DTOs\SubscriberDto;
use App\Domain\Enums\ChannelType;
use App\Domain\Enums\DeliveryStatus;
use App\Repositories\EloquentNotificationLogRepository;
use Database\Seeders\CategorySeeder;
use Database\Seeders\ChannelSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class EloquentNotificationLogRepositoryTest extends TestCase
{
    use RefreshDatabase;

    private int $categoryId;
    private int $userId;
    private int $messageId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CategorySeeder::class, ChannelSeeder::class]);

        $this->categoryId = (int) DB::table('categories')->where('slug', 'finance')->value('id');

        $this->userId = (int) DB::table('users')->insertGetId([
            'name'       => 'Alice',
            'email'      => 'alice@example.com',
            'phone'      => '+15550000001',
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);

        $this->messageId = (int) DB::table('messages')->insertGetId([
            'category_id' => $this->categoryId,
            'body'        => 'rates dropped',
            'created_at'  => Carbon::now(),
            'updated_at'  => Carbon::now(),
        ]);
    }

    #[Test]
    public function record_queued_inserts_a_queued_row_with_channel_id_lookup(): void
    {
        $repo = new EloquentNotificationLogRepository(DB::connection());

        $logId = $repo->recordQueued($this->attempt(ChannelType::Sms));

        self::assertGreaterThan(0, $logId);

        $row = DB::table('notification_logs')->where('id', $logId)->first();
        $smsChannelId = (int) DB::table('channels')->where('code', 'sms')->value('id');

        self::assertSame($this->messageId, (int) $row->message_id);
        self::assertSame($this->userId, (int) $row->user_id);
        self::assertSame($smsChannelId, (int) $row->channel_id);
        self::assertSame(DeliveryStatus::Queued->value, $row->status);
        self::assertSame(0, (int) $row->attempts);
        self::assertNull($row->error);
        self::assertNull($row->payload);
        self::assertNull($row->sent_at);
    }

    #[Test]
    public function mark_sent_flips_status_increments_attempts_and_persists_payload(): void
    {
        $repo = new EloquentNotificationLogRepository(DB::connection());
        $logId = $repo->recordQueued($this->attempt(ChannelType::Email));

        $repo->markSent($logId, ['channel' => 'email', 'reference' => 'abc123', 'simulated' => true]);

        $row = DB::table('notification_logs')->where('id', $logId)->first();

        self::assertSame(DeliveryStatus::Sent->value, $row->status);
        self::assertSame(1, (int) $row->attempts);
        self::assertNotNull($row->sent_at);
        self::assertNull($row->error);

        $payload = json_decode((string) $row->payload, true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('email', $payload['channel']);
        self::assertSame('abc123', $payload['reference']);
        self::assertTrue($payload['simulated']);
    }

    #[Test]
    public function mark_sent_with_null_payload_persists_null(): void
    {
        $repo = new EloquentNotificationLogRepository(DB::connection());
        $logId = $repo->recordQueued($this->attempt(ChannelType::Push));

        $repo->markSent($logId);

        $row = DB::table('notification_logs')->where('id', $logId)->first();
        self::assertSame(DeliveryStatus::Sent->value, $row->status);
        self::assertNull($row->payload);
    }

    #[Test]
    public function mark_failed_flips_status_and_records_error(): void
    {
        $repo = new EloquentNotificationLogRepository(DB::connection());
        $logId = $repo->recordQueued($this->attempt(ChannelType::Sms));

        $repo->markFailed($logId, 'simulated outage');

        $row = DB::table('notification_logs')->where('id', $logId)->first();
        self::assertSame(DeliveryStatus::Failed->value, $row->status);
        self::assertSame(1, (int) $row->attempts);
        self::assertSame('simulated outage', $row->error);
    }

    #[Test]
    public function paginate_returns_empty_page_when_no_rows(): void
    {
        $repo = new EloquentNotificationLogRepository(DB::connection());

        $page = $repo->paginateNewestFirst(50);

        self::assertSame([], $page->data);
        self::assertNull($page->nextCursor);
    }

    #[Test]
    public function paginate_returns_rows_newest_first_with_joined_projection(): void
    {
        $repo = new EloquentNotificationLogRepository(DB::connection());
        $first  = $repo->recordQueued($this->attempt(ChannelType::Sms));
        $second = $repo->recordQueued($this->attempt(ChannelType::Email));
        $third  = $repo->recordQueued($this->attempt(ChannelType::Push));

        $page = $repo->paginateNewestFirst(10);

        self::assertCount(3, $page->data);
        // Newest first: id-DESC because all three rows share created_at second-precision.
        self::assertSame($third, $page->data[0]->id);
        self::assertSame($second, $page->data[1]->id);
        self::assertSame($first, $page->data[2]->id);

        $sample = $page->data[0];
        self::assertSame($this->messageId, $sample->messageId);
        self::assertSame('rates dropped', $sample->messageBody);
        self::assertSame('finance', $sample->categorySlug);
        self::assertSame('Alice', $sample->userName);
        self::assertSame(ChannelType::Push, $sample->channel);
        self::assertSame(DeliveryStatus::Queued, $sample->status);
        self::assertNull($page->nextCursor);
    }

    #[Test]
    public function paginate_cursor_advances_through_pages(): void
    {
        $repo = new EloquentNotificationLogRepository(DB::connection());
        $ids = [];
        foreach ([ChannelType::Sms, ChannelType::Email, ChannelType::Push, ChannelType::Sms, ChannelType::Email] as $channel) {
            $ids[] = $repo->recordQueued($this->attempt($channel));
        }

        $page1 = $repo->paginateNewestFirst(2);
        self::assertCount(2, $page1->data);
        self::assertNotNull($page1->nextCursor);
        self::assertSame($ids[4], $page1->data[0]->id);
        self::assertSame($ids[3], $page1->data[1]->id);

        $page2 = $repo->paginateNewestFirst(2, $page1->nextCursor);
        self::assertCount(2, $page2->data);
        self::assertNotNull($page2->nextCursor);
        self::assertSame($ids[2], $page2->data[0]->id);
        self::assertSame($ids[1], $page2->data[1]->id);

        $page3 = $repo->paginateNewestFirst(2, $page2->nextCursor);
        self::assertCount(1, $page3->data);
        self::assertNull($page3->nextCursor, 'final page has no next cursor');
        self::assertSame($ids[0], $page3->data[0]->id);
    }

    private function attempt(ChannelType $channel): NotificationAttemptDto
    {
        $subscriber = new SubscriberDto(
            userId: $this->userId,
            name: 'Alice',
            email: 'alice@example.com',
            phone: '+15550000001',
            channels: [$channel],
        );

        return new NotificationAttemptDto(
            messageId: $this->messageId,
            subscriber: $subscriber,
            body: 'rates dropped',
            channel: $channel,
        );
    }
}
