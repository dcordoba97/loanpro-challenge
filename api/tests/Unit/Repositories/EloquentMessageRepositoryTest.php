<?php

declare(strict_types=1);

namespace Tests\Unit\Repositories;

use App\Repositories\EloquentMessageRepository;
use Database\Seeders\CategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class EloquentMessageRepositoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CategorySeeder::class);
    }

    #[Test]
    public function create_persists_a_row_and_returns_a_dto(): void
    {
        $categoryId = (int) DB::table('categories')->where('slug', 'finance')->value('id');
        $repo = new EloquentMessageRepository();

        $dto = $repo->create($categoryId, 'rates dropped');

        self::assertGreaterThan(0, $dto->id);
        self::assertSame($categoryId, $dto->categoryId);
        self::assertSame('rates dropped', $dto->body);

        $row = DB::table('messages')->where('id', $dto->id)->first();
        self::assertNotNull($row);
        self::assertSame($categoryId, (int) $row->category_id);
        self::assertSame('rates dropped', $row->body);
    }

    #[Test]
    public function created_at_is_set_to_approximately_now(): void
    {
        $categoryId = (int) DB::table('categories')->where('slug', 'finance')->value('id');
        $repo = new EloquentMessageRepository();

        $before = time();
        $dto = $repo->create($categoryId, 'hi');
        $after = time();

        $createdAtTs = $dto->createdAt->getTimestamp();
        self::assertGreaterThanOrEqual($before, $createdAtTs);
        self::assertLessThanOrEqual($after, $createdAtTs);
    }

    #[Test]
    public function consecutive_creates_have_distinct_increasing_ids(): void
    {
        $categoryId = (int) DB::table('categories')->where('slug', 'movies')->value('id');
        $repo = new EloquentMessageRepository();

        $a = $repo->create($categoryId, 'one');
        $b = $repo->create($categoryId, 'two');
        $c = $repo->create($categoryId, 'three');

        self::assertGreaterThan($a->id, $b->id);
        self::assertGreaterThan($b->id, $c->id);
    }

    #[Test]
    public function body_round_trips_unicode_and_whitespace(): void
    {
        $categoryId = (int) DB::table('categories')->where('slug', 'sports')->value('id');
        $repo = new EloquentMessageRepository();

        $body = "  multi\nline\tbody — with émojis 🎉  ";
        $dto = $repo->create($categoryId, $body);

        self::assertSame($body, $dto->body);
        self::assertSame($body, DB::table('messages')->where('id', $dto->id)->value('body'));
    }
}
