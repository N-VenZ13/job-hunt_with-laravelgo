<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SourceSeeder extends Seeder
{
    /**
     * Each key must match Key() of an adapter in the Go fetcher.
     * Upsert keeps this safe to run again, and leaves is_active and
     * last_fetched_at alone so an admin's changes survive a re-seed.
     */
    public function run(): void
    {
        $now = now();

        DB::table('sources')->upsert(
            [
                [
                    'key' => 'remotive',
                    'name' => 'Remotive',
                    'type' => 'api',
                    'base_url' => 'https://remotive.com',
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            ],
            uniqueBy: ['key'],
            update: ['name', 'type', 'base_url', 'updated_at'],
        );
    }
}
