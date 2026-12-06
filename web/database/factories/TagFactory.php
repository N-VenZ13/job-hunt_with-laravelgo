<?php

namespace Database\Factories;

use App\Models\Tag;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * In production the Go fetcher fills the tags table from its dictionary.
 *
 * @extends Factory<Tag>
 */
class TagFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->unique()->word();

        return [
            'slug' => str($name)->slug()->toString(),
            'name' => ucfirst($name),
            'category' => fake()->randomElement(['language', 'framework', 'database', 'cloud', 'tool']),
        ];
    }
}
