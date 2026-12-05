<?php

namespace Database\Factories;

use App\Models\Source;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Source>
 */
class SourceFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'key' => str($name)->slug()->toString(),
            'name' => $name,
            'type' => 'api',
            'base_url' => fake()->url(),
            'is_active' => true,
        ];
    }
}
