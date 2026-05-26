<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $now = Carbon::now();

        $rows = [
            ['slug' => 'sports',  'name' => 'Sports'],
            ['slug' => 'finance', 'name' => 'Finance'],
            ['slug' => 'movies',  'name' => 'Movies'],
        ];

        foreach ($rows as $row) {
            DB::table('categories')->updateOrInsert(
                ['slug' => $row['slug']],
                [
                    'name'       => $row['name'],
                    'updated_at' => $now,
                    'created_at' => $now,
                ],
            );
        }
    }
}
