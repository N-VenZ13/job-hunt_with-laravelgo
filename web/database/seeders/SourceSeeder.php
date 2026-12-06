<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SourceSeeder extends Seeder
{
    /**
     * `adapter` must match an adapter registered in the Go fetcher. For
     * company boards, `board` is the slug in the careers URL. Check a board
     * with a real request before adding it:
     *   greenhouse: https://boards-api.greenhouse.io/v1/boards/{board}/jobs
     *   workable:   https://www.workable.com/api/accounts/{board}
     *
     * Upsert keeps this safe to run again, and leaves is_active and
     * last_fetched_at alone so an admin's changes survive a re-seed.
     */
    public function run(): void
    {
        $now = now();

        $sources = [
            [
                'key' => 'remotive',
                'name' => 'Remotive',
                'type' => 'api',
                'adapter' => 'remotive',
                'board' => null,
                'base_url' => 'https://remotive.com',
            ],
            [
                'key' => 'greenhouse-straitsx',
                'name' => 'StraitsX',
                'type' => 'ats',
                'adapter' => 'greenhouse',
                'board' => 'straitsx',
                'base_url' => 'https://job-boards.eu.greenhouse.io/straitsx',
            ],
            [
                'key' => 'greenhouse-xendit',
                'name' => 'Xendit',
                'type' => 'ats',
                'adapter' => 'greenhouse',
                'board' => 'xendit',
                'base_url' => 'https://job-boards.greenhouse.io/xendit',
            ],
            [
                'key' => 'workable-ajaib',
                'name' => 'Ajaib',
                'type' => 'ats',
                'adapter' => 'workable',
                'board' => 'ajaib',
                'base_url' => 'https://apply.workable.com/ajaib',
            ],
            [
                // A staffing agency: lists roles at its clients, many outside IT.
                'key' => 'workable-techconnect',
                'name' => 'Techconnect.id',
                'type' => 'ats',
                'adapter' => 'workable',
                'board' => 'techconnect',
                'base_url' => 'https://apply.workable.com/techconnect',
            ],
            [
                'key' => 'workable-amartha',
                'name' => 'Amartha',
                'type' => 'ats',
                'adapter' => 'workable',
                'board' => 'amartha',
                'base_url' => 'https://apply.workable.com/amartha',
            ],
        ];

        DB::table('sources')->upsert(
            array_map(fn (array $s) => $s + ['created_at' => $now, 'updated_at' => $now], $sources),
            uniqueBy: ['key'],
            update: ['name', 'type', 'adapter', 'board', 'base_url', 'updated_at'],
        );
    }
}
