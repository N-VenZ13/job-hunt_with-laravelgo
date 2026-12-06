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
        $slug = str($name)->slug()->toString();

        return [
            'key' => 'greenhouse-'.$slug,
            'name' => $name,
            'type' => 'ats',
            'adapter' => 'greenhouse',
            'board' => $slug,
            'base_url' => fake()->url(),
            'is_active' => true,
            'allow_email' => true,
        ];
    }
}
