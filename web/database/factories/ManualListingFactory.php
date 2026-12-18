<?php

namespace Database\Factories;

use App\Models\ManualListing;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ManualListing>
 */
class ManualListingFactory extends Factory
{
    public function definition(): array
    {
        return [
            'title' => fake()->randomElement(['Web Developer', 'Backend Engineer', 'IT Support Engineer']),
            'company' => fake()->unique()->company(),
            'location' => 'Palembang, Indonesia',
            'remote_type' => 'onsite',
            'level' => 'junior',
            'salary' => null,
            'description' => fake()->paragraph(),
            'url' => fake()->url(),
            'expires_at' => now()->addDays(30),
        ];
    }
}
