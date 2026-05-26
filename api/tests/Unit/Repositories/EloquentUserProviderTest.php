<?php

declare(strict_types=1);

namespace Tests\Unit\Repositories;

use App\Domain\Enums\ChannelType;
use App\Repositories\EloquentUserProvider;
use Database\Seeders\CategorySeeder;
use Database\Seeders\ChannelSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class EloquentUserProviderTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string,int> */
    private array $categoryIds;

    /** @var array<string,int> */
    private array $channelIds;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CategorySeeder::class, ChannelSeeder::class]);

        $this->categoryIds = DB::table('categories')->pluck('id', 'slug')->all();
        $this->channelIds  = DB::table('channels')->pluck('id', 'code')->all();
    }

    #[Test]
    public function returns_subscribers_with_channels_eagerly_loaded(): void
    {
        $aliceId = $this->createUser('Alice', 'alice@example.com', '+15550000001');
        $this->subscribe($aliceId, 'finance');
        $this->enableChannel($aliceId, 'sms');
        $this->enableChannel($aliceId, 'email');

        $bobId = $this->createUser('Bob', 'bob@example.com', null);
        $this->subscribe($bobId, 'finance');

        $provider = new EloquentUserProvider(DB::connection());

        $result = $provider->subscribersForCategory($this->categoryIds['finance']);

        self::assertCount(2, $result);

        $alice = $this->findByEmail($result, 'alice@example.com');
        self::assertSame('Alice', $alice->name);
        self::assertSame('+15550000001', $alice->phone);
        self::assertEqualsCanonicalizing(
            [ChannelType::Sms, ChannelType::Email],
            $alice->channels,
        );

        $bob = $this->findByEmail($result, 'bob@example.com');
        self::assertSame([], $bob->channels, 'subscribed-but-no-channels case must surface with empty channels');
        self::assertNull($bob->phone);
    }

    #[Test]
    public function excludes_non_subscribers_for_the_category(): void
    {
        $dan = $this->createUser('Dan Nosubs', 'dan@example.com', '+15550000004');
        $this->enableChannel($dan, 'sms');
        $this->enableChannel($dan, 'email');
        $this->enableChannel($dan, 'push');
        // Dan subscribes to nothing.

        $alice = $this->createUser('Alice', 'alice@example.com', '+15550000001');
        $this->subscribe($alice, 'finance');
        $this->enableChannel($alice, 'sms');

        $provider = new EloquentUserProvider(DB::connection());

        $result = $provider->subscribersForCategory($this->categoryIds['finance']);

        self::assertCount(1, $result);
        self::assertSame('alice@example.com', $result[0]->email);
    }

    #[Test]
    public function returns_empty_array_when_no_subscribers(): void
    {
        $provider = new EloquentUserProvider(DB::connection());

        $result = $provider->subscribersForCategory($this->categoryIds['movies']);

        self::assertSame([], $result);
    }

    #[Test]
    public function only_returns_subscribers_of_the_requested_category(): void
    {
        $alice = $this->createUser('Alice', 'alice@example.com', '+15550000001');
        $this->subscribe($alice, 'sports');
        $this->enableChannel($alice, 'sms');

        $eve = $this->createUser('Eve', 'eve@example.com', '+15550000005');
        $this->subscribe($eve, 'movies');
        $this->enableChannel($eve, 'email');

        $provider = new EloquentUserProvider(DB::connection());

        $sports = $provider->subscribersForCategory($this->categoryIds['sports']);
        $movies = $provider->subscribersForCategory($this->categoryIds['movies']);

        self::assertCount(1, $sports);
        self::assertSame('alice@example.com', $sports[0]->email);

        self::assertCount(1, $movies);
        self::assertSame('eve@example.com', $movies[0]->email);
    }

    #[Test]
    public function channels_array_contains_no_duplicates(): void
    {
        // Sanity guard: even if a future migration removes the UNIQUE constraint,
        // the provider must deduplicate before handing channels to the strategy.
        $alice = $this->createUser('Alice', 'alice@example.com', '+15550000001');
        $this->subscribe($alice, 'finance');
        $this->enableChannel($alice, 'sms');
        $this->enableChannel($alice, 'email');

        $provider = new EloquentUserProvider(DB::connection());
        $result = $provider->subscribersForCategory($this->categoryIds['finance']);

        $codes = array_map(static fn ($c) => $c->value, $result[0]->channels);
        self::assertCount(count(array_unique($codes)), $codes);
    }

    private function createUser(string $name, string $email, ?string $phone): int
    {
        return (int) DB::table('users')->insertGetId([
            'name'       => $name,
            'email'      => $email,
            'phone'      => $phone,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);
    }

    private function subscribe(int $userId, string $categorySlug): void
    {
        DB::table('user_subscriptions')->insert([
            'user_id'     => $userId,
            'category_id' => $this->categoryIds[$categorySlug],
            'created_at'  => Carbon::now(),
            'updated_at'  => Carbon::now(),
        ]);
    }

    private function enableChannel(int $userId, string $channelCode): void
    {
        DB::table('user_channels')->insert([
            'user_id'    => $userId,
            'channel_id' => $this->channelIds[$channelCode],
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);
    }

    /**
     * @param \App\Domain\DTOs\SubscriberDto[] $subscribers
     */
    private function findByEmail(array $subscribers, string $email): \App\Domain\DTOs\SubscriberDto
    {
        foreach ($subscribers as $s) {
            if ($s->email === $email) {
                return $s;
            }
        }

        self::fail("No subscriber with email {$email}");
    }
}
