<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Database\ConnectionInterface;

/**
 * Read-only catalog endpoints. Trivial enough that a Query Builder lookup is
 * appropriate — no service/repo wrapper would add value for two SELECTs.
 */
final class CatalogController
{
    public function __construct(
        private readonly ConnectionInterface $db,
    ) {}

    /**
     * @return array{data: array<int, array{id: int, slug: string, name: string}>}
     */
    public function categories(): array
    {
        $rows = $this->db->table('categories')
            ->select(['id', 'slug', 'name'])
            ->orderBy('id')
            ->get()
            ->map(static fn ($row): array => [
                'id'   => (int) $row->id,
                'slug' => (string) $row->slug,
                'name' => (string) $row->name,
            ])
            ->all();

        return ['data' => $rows];
    }

    /**
     * @return array{data: array<int, array{id: int, code: string, name: string}>}
     */
    public function channels(): array
    {
        $rows = $this->db->table('channels')
            ->select(['id', 'code', 'name'])
            ->orderBy('id')
            ->get()
            ->map(static fn ($row): array => [
                'id'   => (int) $row->id,
                'code' => (string) $row->code,
                'name' => (string) $row->name,
            ])
            ->all();

        return ['data' => $rows];
    }
}
