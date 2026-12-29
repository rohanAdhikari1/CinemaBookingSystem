<?php

namespace Database\Factories;

use App\Enums\ShowtimeFormat;
use App\Enums\ShowtimeStatus;
use App\Models\Hall;
use App\Models\Movie;
use App\Models\Showtime;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Showtime>
 */
class ShowtimeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'movie_id' => Movie::factory(),
            'hall_id' => Hall::factory(),
            'starts_at' => today()->addDay()->setTime(12, 0),
            'ends_at' => fn (array $attributes) => CarbonImmutable::parse($attributes['starts_at'])->addMinutes(180),
            'booking_opens_at' => fn (array $attributes) => CarbonImmutable::parse($attributes['starts_at'])->subDays(7),
            'booking_closes_at' => fn (array $attributes) => CarbonImmutable::parse($attributes['starts_at'])->subMinutes(15),
            'format' => ShowtimeFormat::TwoD,
            'language' => 'Nepali',
            'status' => ShowtimeStatus::Scheduled,
        ];
    }

    public function startingAt(CarbonInterface $startsAt): static
    {
        return $this->state(['starts_at' => $startsAt]);
    }

    public function cancelled(): static
    {
        return $this->state(['status' => ShowtimeStatus::Cancelled]);
    }
}
