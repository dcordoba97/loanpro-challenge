<?php

declare(strict_types=1);

namespace Tests\Feature\Http;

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

/**
 * End-to-end coverage of GET /api/logs: empty page, newest-first ordering,
 * nested resource shape, and cursor pagination wired through the controller
 * → repository → resource path.
 */
final class LogControllerTest extends TestCase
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
    public function empty_database_returns_empty_data_and_null_cursor(): void
    {
        $response = $this->getJson('/api/logs');

        $response->assertOk();
        $response->assertExactJson([
            'data'        => [],
            'next_cursor' => null,
        ]);
    }

    #[Test]
    public function returns_rows_newest_first_in_nested_resource_shape(): void
    {
        $repo = new EloquentNotificationLogRepository(DB::connection());
        $first  = $repo->recordQueued($this->attempt(ChannelType::Sms));
        $second = $repo->recordQueued($this->attempt(ChannelType::Email));
        $third  = $repo->recordQueued($this->attempt(ChannelType::Push));

        $response = $this->getJson('/api/logs');

        $response->assertOk();
        $response->assertJsonPath('next_cursor', null);
        $response->assertJsonCount(3, 'data');

        $data = $response->json('data');
        // Newest-first: same-second timestamps fall back to id-DESC.
        self::assertSame($third, $data[0]['id']);
        self::assertSame($second, $data[1]['id']);
        self::assertSame($first, $data[2]['id']);

        $sample = $data[0];
        self::assertSame($this->messageId, $sample['message']['id']);
        self::assertSame('rates dropped', $sample['message']['body']);
        self::assertSame('finance', $sample['message']['category']['slug']);
        self::assertSame($this->userId, $sample['user']['id']);
        self::assertSame('Alice', $sample['user']['name']);
        self::assertSame(ChannelType::Push->value, $sample['channel']['code']);
        self::assertSame(DeliveryStatus::Queued->value, $sample['status']);
        self::assertSame(0, $sample['attempts']);
        self::assertNull($sample['error']);
        self::assertNull($sample['sent_at']);
        self::assertNotNull($sample['created_at']);
    }

    #[Test]
    public function cursor_pagination_advances_through_pages(): void
    {
        $repo = new EloquentNotificationLogRepository(DB::connection());
        $ids = [];
        foreach ([ChannelType::Sms, ChannelType::Email, ChannelType::Push, ChannelType::Sms, ChannelType::Email] as $channel) {
            $ids[] = $repo->recordQueued($this->attempt($channel));
        }

        $page1 = $this->getJson('/api/logs?limit=2');
        $page1->assertOk();
        $page1->assertJsonCount(2, 'data');
        self::assertSame($ids[4], $page1->json('data.0.id'));
        self::assertSame($ids[3], $page1->json('data.1.id'));
        self::assertNotNull($page1->json('next_cursor'));

        $cursor = (string) $page1->json('next_cursor');
        $page2 = $this->getJson('/api/logs?limit=2&cursor=' . urlencode($cursor));
        $page2->assertOk();
        $page2->assertJsonCount(2, 'data');
        self::assertSame($ids[2], $page2->json('data.0.id'));
        self::assertSame($ids[1], $page2->json('data.1.id'));
        self::assertNotNull($page2->json('next_cursor'));

        $cursor2 = (string) $page2->json('next_cursor');
        $page3 = $this->getJson('/api/logs?limit=2&cursor=' . urlencode($cursor2));
        $page3->assertOk();
        $page3->assertJsonCount(1, 'data');
        self::assertSame($ids[0], $page3->json('data.0.id'));
        self::assertNull($page3->json('next_cursor'));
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
