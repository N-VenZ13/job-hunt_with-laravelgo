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
     *
     * `allow_email` says whether listings may go out in alert emails. Remotive
     * is off: its API page invites reuse, but remotive.com/terms-of-use
     * forbids automated access and forwarding by email, so written permission
     * is needed first. The Greenhouse and Workable public APIs state no reuse
     * terms; emails carry only title, company, location and a link, never
     * the description, which keeps the original posting the place to read it.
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
                'allow_email' => false,
            ],
            [
                'key' => 'greenhouse-straitsx',
                'name' => 'StraitsX',
                'type' => 'ats',
                'adapter' => 'greenhouse',
                'board' => 'straitsx',
                'base_url' => 'https://job-boards.eu.greenhouse.io/straitsx',
                'allow_email' => true,
            ],
            [
                'key' => 'greenhouse-xendit',
                'name' => 'Xendit',
                'type' => 'ats',
                'adapter' => 'greenhouse',
                'board' => 'xendit',
                'base_url' => 'https://job-boards.greenhouse.io/xendit',
                'allow_email' => true,
            ],
            [
                'key' => 'workable-ajaib',
                'name' => 'Ajaib',
                'type' => 'ats',
                'adapter' => 'workable',
                'board' => 'ajaib',
                'base_url' => 'https://apply.workable.com/ajaib',
                'allow_email' => true,
            ],
            [
                // A staffing agency: lists roles at its clients, many outside IT.
                'key' => 'workable-techconnect',
                'name' => 'Techconnect.id',
                'type' => 'ats',
                'adapter' => 'workable',
                'board' => 'techconnect',
                'base_url' => 'https://apply.workable.com/techconnect',
                'allow_email' => true,
            ],
            [
                'key' => 'workable-amartha',
                'name' => 'Amartha',
                'type' => 'ats',
                'adapter' => 'workable',
                'board' => 'amartha',
                'base_url' => 'https://apply.workable.com/amartha',
                'allow_email' => true,
            ],
        ];

        DB::table('sources')->upsert(
            array_map(fn (array $s) => $s + ['created_at' => $now, 'updated_at' => $now], $sources),
            uniqueBy: ['key'],
            update: ['name', 'type', 'adapter', 'board', 'base_url', 'allow_email', 'updated_at'],
        );
    }
}
