<?php

declare(strict_types=1);

namespace Tests\Feature\Http;

use App\Domain\Enums\DeliveryStatus;
use App\Jobs\DispatchNotificationJob;
use Database\Seeders\CategorySeeder;
use Database\Seeders\ChannelSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * End-to-end coverage of POST /api/messages: validation at the FormRequest
 * boundary, persistence through the service/repository stack, and per-attempt
 * job enqueue. Bus::fake() short-circuits the (sync) queue so we can assert
 * the queued-state contract without channel senders mutating the log rows.
 */
final class MessageControllerTest extends TestCase
{
    use RefreshDatabase;

    private int $financeId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CategorySeeder::class, ChannelSeeder::class, UserSeeder::class]);

        $this->financeId = (int) DB::table('categories')->where('slug', 'finance')->value('id');
    }

    #[Test]
    public function happy_path_creates_message_and_queues_one_job_per_attempt(): void
    {
        Bus::fake([DispatchNotificationJob::class]);

        $response = $this->postJson('/api/messages', [
            'category_id' => $this->financeId,
            'body'        => 'rates dropped',
        ]);

        // Finance subscribers from UserSeeder × their enabled channels:
        //   Alice 3, Bob 0, Carol 1, Frank 1 = 5 attempts.
        $expectedAttempts = 5;

        $response->assertCreated();
        $response->assertJsonPath('data.category_id', $this->financeId);
        $response->assertJsonPath('data.body', 'rates dropped');
        $response->assertJsonPath('data.queued_attempts', $expectedAttempts);
        $response->assertJsonStructure([
            'data' => ['id', 'category_id', 'body', 'created_at', 'queued_attempts'],
        ]);

        $messageId = (int) $response->json('data.id');
        $this->assertDatabaseHas('messages', [
            'id'          => $messageId,
            'category_id' => $this->financeId,
            'body'        => 'rates dropped',
        ]);

        Bus::assertDispatchedTimes(DispatchNotificationJob::class, $expectedAttempts);

        // One queued log row per dispatched job, all tied to the new message.
        $queuedLogs = DB::table('notification_logs')
            ->where('message_id', $messageId)
            ->where('status', DeliveryStatus::Queued->value)
            ->count();
        self::assertSame($expectedAttempts, $queuedLogs);
    }

    #[Test]
    public function empty_body_returns_422_and_writes_nothing(): void
    {
        Bus::fake([DispatchNotificationJob::class]);

        $response = $this->postJson('/api/messages', [
            'category_id' => $this->financeId,
            'body'        => '',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['body']);

        self::assertSame(0, DB::table('messages')->count());
        self::assertSame(0, DB::table('notification_logs')->count());
        Bus::assertNothingDispatched();
    }

    #[Test]
    public function missing_category_returns_422_and_writes_nothing(): void
    {
        Bus::fake([DispatchNotificationJob::class]);

        $response = $this->postJson('/api/messages', [
            'body' => 'no category here',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['category_id']);

        self::assertSame(0, DB::table('messages')->count());
        Bus::assertNothingDispatched();
    }

    #[Test]
    public function unknown_category_returns_422(): void
    {
        Bus::fake([DispatchNotificationJob::class]);

        $unknownId = (int) DB::table('categories')->max('id') + 999;

        $response = $this->postJson('/api/messages', [
            'category_id' => $unknownId,
            'body'        => 'into the void',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['category_id']);

        self::assertSame(0, DB::table('messages')->count());
        Bus::assertNothingDispatched();
    }

    #[Test]
    public function body_exceeding_max_length_returns_422(): void
    {
        Bus::fake([DispatchNotificationJob::class]);

        $response = $this->postJson('/api/messages', [
            'category_id' => $this->financeId,
            'body'        => str_repeat('a', 2001),
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['body']);

        self::assertSame(0, DB::table('messages')->count());
        Bus::assertNothingDispatched();
    }
}
