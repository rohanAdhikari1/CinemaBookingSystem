<?php

namespace Database\Factories;

use App\Enums\MovieStatus;
use App\Models\Movie;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Movie>
 */
class MovieFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => Str::title(rtrim(fake()->sentence(3), '.')),
            'slug' => fn (array $attributes) => Str::slug($attributes['title']).'-'.Str::lower(Str::random(6)),
            'synopsis' => fake()->paragraph(),
            'duration_minutes' => fake()->numberBetween(90, 160),
            'certificate' => fake()->randomElement(['U', 'UA', 'A']),
            'release_date' => today()->subWeek(),
            'status' => MovieStatus::Published,
        ];
    }

    public function draft(): static
    {
        return $this->state(['status' => MovieStatus::Draft]);
    }

    public function releasingOn(CarbonInterface $date): static
    {
        return $this->state(['release_date' => $date]);
    }

    /**
     * Announced, but with no release date or running time yet.
     */
    public function comingSoon(): static
    {
        return $this->state([
            'release_date' => null,
            'duration_minutes' => null,
        ]);
    }
}
