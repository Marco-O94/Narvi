<?php

namespace Database\Factories;

use App\Models\Page;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Page>
 */
class PageFactory extends Factory
{
    /**
     * Define the model's default state: a published page.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'path' => '/'.fake()->unique()->slug(),
            'title' => fake()->sentence(3),
            'description' => fake()->sentence(),
            'blocks' => [(object) [
                'id' => 'title',
                'type' => 'core/heading',
                'version' => 1,
                'props' => (object) ['text' => fake()->sentence(3), 'level' => 1],
                'children' => [],
            ]],
            'published_at' => now(),
        ];
    }

    public function published(): static
    {
        return $this->state(['published_at' => now()]);
    }

    public function draft(): static
    {
        return $this->state(['published_at' => null]);
    }
}
