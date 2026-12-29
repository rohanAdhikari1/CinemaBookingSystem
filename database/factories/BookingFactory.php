<?php

namespace Database\Factories;

use App\Enums\BookingChannel;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Showtime;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Booking>
 */
class BookingFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reference' => Str::upper(Str::random(10)),
            'user_id' => User::factory(),
            'showtime_id' => Showtime::factory(),
            'customer_name' => fake()->name(),
            'customer_phone' => fake()->numerify('98########'),
            'customer_email' => fake()->safeEmail(),
            'channel' => BookingChannel::Online,
            'status' => BookingStatus::Pending,
            'subtotal' => 35000,
            'discount' => 0,
            'total' => fn (array $attributes) => $attributes['subtotal'] - $attributes['discount'],
        ];
    }

    public function confirmed(): static
    {
        return $this->state([
            'status' => BookingStatus::Confirmed,
            'confirmed_at' => now(),
        ]);
    }

    public function guest(): static
    {
        return $this->state(['user_id' => null]);
    }
}
