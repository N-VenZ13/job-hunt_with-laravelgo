<?php

namespace Database\Factories;

use App\Models\JobAlert;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JobAlert>
 */
class JobAlertFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'keyword' => fake()->randomElement(['Laravel', 'Go', 'React', 'PHP', 'Backend']),
            'location' => fake()->optional()->randomElement(['Jakarta', 'Palembang', 'Bandung', 'Indonesia']),
            'remote_type' => null,
            'level' => fake()->optional()->randomElement(['intern', 'junior']),
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
