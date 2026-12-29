<?php

namespace Database\Factories;

use App\Models\Booking;
use App\Models\Seat;
use App\Models\SeatReservation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SeatReservation>
 */
class SeatReservationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'booking_id' => Booking::factory(),
            'showtime_id' => fn (array $attributes) => Booking::query()->whereKey($attributes['booking_id'])->firstOrFail()->showtime_id,
            'seat_id' => fn (array $attributes) => Seat::factory()->create([
                'hall_id' => Booking::query()->whereKey($attributes['booking_id'])->firstOrFail()->showtime->hall_id,
            ])->id,
            'expires_at' => now()->addMinutes(10),
        ];
    }

    public function confirmed(): static
    {
        return $this->state(['expires_at' => null]);
    }
}
