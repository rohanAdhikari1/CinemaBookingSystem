<?php

namespace Database\Factories;

use App\Models\Cinema;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Cinema>
 */
class CinemaFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->company().' Cinema',
            'slug' => fn (array $attributes) => Str::slug($attributes['name']).'-'.Str::lower(Str::random(6)),
            'city' => fake()->randomElement(['Kathmandu', 'Lalitpur', 'Pokhara']),
            'address' => fake()->streetAddress(),
            'phone' => fake()->numerify('98########'),
            'is_active' => true,
        ];
    }
}
