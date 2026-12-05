<?php

namespace Database\Factories;

use App\Models\JobListing;
use App\Models\Source;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * In production these rows come from the Go fetcher. The factory exists so
 * tests and local demos can create listings without running it.
 *
 * @extends Factory<JobListing>
 */
class JobListingFactory extends Factory
{
    public function definition(): array
    {
        $seen = fake()->dateTimeBetween('-10 days');

        return [
            'title' => fake()->jobTitle(),
            'company' => fake()->company(),
            'location' => null,
            'city' => null,
            'country_code' => null,
            'remote_type' => 'remote',
            'level' => 'unknown',
            'description' => fake()->paragraphs(3, true),
            'dedup_hash' => fake()->unique()->sha256(),
            'posted_at' => $seen,
            'first_seen_at' => $seen,
            'last_seen_at' => now(),
        ];
    }

    public function closed(): static
    {
        return $this->state(['closed_at' => now()]);
    }

    public function fromSource(Source $source): static
    {
        // A callable so every listing gets its own external id; the pair
        // (source_id, external_id) is unique.
        return $this->hasAttached($source, fn () => [
            'external_id' => (string) fake()->unique()->randomNumber(8),
            'url' => fake()->url(),
            'first_seen_at' => now(),
            'last_seen_at' => now(),
        ], 'sources');
    }
}
