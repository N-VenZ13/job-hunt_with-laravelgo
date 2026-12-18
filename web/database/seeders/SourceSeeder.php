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
     *   smartrecruiters: https://api.smartrecruiters.com/v1/companies/{board}/postings
     *   lever:      https://api.lever.co/v0/postings/{board}?mode=json (case-sensitive)
     *
     * Upsert keeps this safe to run again, and leaves is_active and
     * last_fetched_at alone so an admin's changes survive a re-seed.
     *
     * `allow_email` says whether listings may go out in alert emails. Remotive
     * is off: its API page invites reuse, but remotive.com/terms-of-use
     * forbids automated access and forwarding by email, so written permission
     * is needed first. Himalayas is off too: its API terms allow showing jobs
     * "only on sites and apps you operate" and do not mention email.
     * The Greenhouse and Workable public APIs state no reuse terms; emails
     * carry only title, company, location and a link, never the description,
     * which keeps the original posting the place to read it.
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
                // Only entry-level jobs open to Indonesia; the filter is in the adapter.
                'key' => 'himalayas',
                'name' => 'Himalayas',
                'type' => 'api',
                'adapter' => 'himalayas',
                'board' => null,
                'base_url' => 'https://himalayas.app',
                'allow_email' => false,
            ],
            [
                // Typed in by an admin on this website (manual_listings).
                'key' => 'manual',
                'name' => 'Input manual',
                'type' => 'manual',
                'adapter' => 'manual',
                'board' => null,
                'base_url' => null,
                'allow_email' => true,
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
            [
                // Fintech lender (Modalku in Indonesia); its board also lists
                // roles in Singapore, Malaysia and Thailand.
                'key' => 'workable-fundingsocieties',
                'name' => 'Funding Societies | Modalku',
                'type' => 'ats',
                'adapter' => 'workable',
                'board' => 'fundingsocieties',
                'base_url' => 'https://apply.workable.com/fundingsocieties',
                'allow_email' => true,
            ],
            [
                'key' => 'smartrecruiters-cermaticom',
                'name' => 'Cermati',
                'type' => 'ats',
                'adapter' => 'smartrecruiters',
                'board' => 'cermaticom',
                'base_url' => 'https://jobs.smartrecruiters.com/Cermati',
                'allow_email' => true,
            ],
            [
                'key' => 'smartrecruiters-alodokter',
                'name' => 'Alodokter',
                'type' => 'ats',
                'adapter' => 'smartrecruiters',
                'board' => 'alodokter',
                'base_url' => 'https://jobs.smartrecruiters.com/Alodokter',
                'allow_email' => true,
            ],
            [
                'key' => 'smartrecruiters-bukuwarung',
                'name' => 'BukuWarung',
                'type' => 'ats',
                'adapter' => 'smartrecruiters',
                'board' => 'bukuwarung',
                'base_url' => 'https://jobs.smartrecruiters.com/BukuWarung',
                'allow_email' => true,
            ],
            [
                'key' => 'smartrecruiters-stockbit',
                'name' => 'Stockbit',
                'type' => 'ats',
                'adapter' => 'smartrecruiters',
                'board' => 'stockbit',
                'base_url' => 'https://jobs.smartrecruiters.com/Stockbit',
                'allow_email' => true,
            ],
            [
                'key' => 'smartrecruiters-julo',
                'name' => 'JULO',
                'type' => 'ats',
                'adapter' => 'smartrecruiters',
                'board' => 'julo',
                'base_url' => 'https://jobs.smartrecruiters.com/Julo',
                'allow_email' => true,
            ],
            [
                'key' => 'smartrecruiters-dekoruma',
                'name' => 'Dekoruma',
                'type' => 'ats',
                'adapter' => 'smartrecruiters',
                'board' => 'dekoruma',
                'base_url' => 'https://jobs.smartrecruiters.com/Dekoruma',
                'allow_email' => true,
            ],
            [
                // Lever's API has no company name; the fetcher uses this name.
                'key' => 'lever-gotogroup',
                'name' => 'GoTo Group',
                'type' => 'ats',
                'adapter' => 'lever',
                'board' => 'GoToGroup',
                'base_url' => 'https://jobs.lever.co/GoToGroup',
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
