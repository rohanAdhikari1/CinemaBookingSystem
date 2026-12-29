<?php

namespace Database\Factories;

use App\Enums\SeatType;
use App\Models\Showtime;
use App\Models\ShowtimePrice;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ShowtimePrice>
 */
class ShowtimePriceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'showtime_id' => Showtime::factory(),
            'seat_type' => SeatType::Standard,
            'price' => 35000,
        ];
    }
}
