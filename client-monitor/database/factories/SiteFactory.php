<?php

namespace Database\Factories;

use App\Models\Site;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Site> */
class SiteFactory extends Factory
{
    public function definition(): array
    {
        $slug = fake()->unique()->slug(2);

        return [
            'name' => fake()->company(),
            'url' => "https://{$slug}.com.au",
            'is_active' => true,
        ];
    }

    public function withoutWebsite(): static
    {
        return $this->state(fn () => ['url' => null]);
    }

    public function paused(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
