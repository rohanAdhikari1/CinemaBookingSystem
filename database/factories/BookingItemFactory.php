<?php

namespace Database\Factories;

use App\Enums\SeatType;
use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\Seat;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<BookingItem>
 */
class BookingItemFactory extends Factory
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
            'seat_id' => fn (array $attributes) => Seat::factory()->create([
                'hall_id' => Booking::query()->whereKey($attributes['booking_id'])->firstOrFail()->showtime->hall_id,
            ])->id,
            'seat_label' => 'A1',
            'seat_type' => SeatType::Standard,
            'price' => 35000,
            'ticket_code' => Str::random(32),
        ];
    }
}
