<?php

namespace Database\Factories;

use App\Enums\SeatType;
use App\Models\Hall;
use App\Models\Seat;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Seat>
 */
class SeatFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'hall_id' => Hall::factory(),
            'row_label' => 'A',
            'number' => fake()->unique()->numberBetween(1, 30000),
            'grid_x' => fn (array $attributes) => $attributes['number'],
            'grid_y' => 1,
            'type' => SeatType::Standard,
            'is_active' => true,
        ];
    }
}
