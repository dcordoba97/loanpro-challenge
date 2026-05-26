<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ChannelSeeder extends Seeder
{
    public function run(): void
    {
        $now = Carbon::now();

        $rows = [
            ['code' => 'sms',   'name' => 'SMS'],
            ['code' => 'email', 'name' => 'Email'],
            ['code' => 'push',  'name' => 'Push'],
        ];

        foreach ($rows as $row) {
            DB::table('channels')->updateOrInsert(
                ['code' => $row['code']],
                [
                    'name'       => $row['name'],
                    'updated_at' => $now,
                    'created_at' => $now,
                ],
            );
        }
    }
}
