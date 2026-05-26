<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Mock users designed to cover the channel-selection strategy edge cases:
 *  - all categories + all channels      (Alice)
 *  - subscribed but zero channels       (Bob)            -> 0 logs even if subscribed
 *  - single category + single channel   (Carol)          -> sanity baseline
 *  - no subscriptions at all            (Dan)            -> 0 logs even with channels
 *  - partial channel intersect          (Eve, Frank)     -> exercises Strategy
 */
class UserSeeder extends Seeder
{
    public function run(): void
    {
        $now = Carbon::now();

        $categoryIds = DB::table('categories')->pluck('id', 'slug');
        $channelIds  = DB::table('channels')->pluck('id', 'code');

        $users = [
            [
                'name'        => 'Alice Allchannels',
                'email'       => 'alice@example.com',
                'phone'       => '+15550000001',
                'subscribed'  => ['sports', 'finance', 'movies'],
                'channels'    => ['sms', 'email', 'push'],
            ],
            [
                'name'        => 'Bob Nochannels',
                'email'       => 'bob@example.com',
                'phone'       => null,
                'subscribed'  => ['sports', 'finance'],
                'channels'    => [],
            ],
            [
                'name'        => 'Carol Finance',
                'email'       => 'carol@example.com',
                'phone'       => '+15550000003',
                'subscribed'  => ['finance'],
                'channels'    => ['email'],
            ],
            [
                'name'        => 'Dan Nosubs',
                'email'       => 'dan@example.com',
                'phone'       => '+15550000004',
                'subscribed'  => [],
                'channels'    => ['sms', 'email', 'push'],
            ],
            [
                'name'        => 'Eve Smsonly',
                'email'       => 'eve@example.com',
                'phone'       => '+15550000005',
                'subscribed'  => ['sports', 'movies'],
                'channels'    => ['sms'],
            ],
            [
                'name'        => 'Frank Pushfan',
                'email'       => 'frank@example.com',
                'phone'       => null,
                'subscribed'  => ['movies', 'finance'],
                'channels'    => ['push'],
            ],
        ];

        DB::transaction(function () use ($users, $categoryIds, $channelIds, $now) {
            foreach ($users as $u) {
                DB::table('users')->updateOrInsert(
                    ['email' => $u['email']],
                    [
                        'name'       => $u['name'],
                        'phone'      => $u['phone'],
                        'updated_at' => $now,
                        'created_at' => $now,
                    ],
                );

                $userId = DB::table('users')->where('email', $u['email'])->value('id');

                foreach ($u['subscribed'] as $slug) {
                    $categoryId = $categoryIds[$slug] ?? null;
                    if ($categoryId === null) {
                        continue;
                    }

                    DB::table('user_subscriptions')->updateOrInsert(
                        ['user_id' => $userId, 'category_id' => $categoryId],
                        ['updated_at' => $now, 'created_at' => $now],
                    );
                }

                foreach ($u['channels'] as $code) {
                    $channelId = $channelIds[$code] ?? null;
                    if ($channelId === null) {
                        continue;
                    }

                    DB::table('user_channels')->updateOrInsert(
                        ['user_id' => $userId, 'channel_id' => $channelId],
                        ['updated_at' => $now, 'created_at' => $now],
                    );
                }
            }
        });
    }
}
