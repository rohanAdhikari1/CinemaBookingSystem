<?php

namespace App\Actions\Showtime;

use App\Models\Hall;
use App\Models\Movie;
use App\Models\Setting;
use App\Models\Showtime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaveShowtime
{
    /**
     * Create or update a show with its prices in paisa per seat type. Once it has bookings, only prices can change.
     *
     * @param  array{movie_id: int, hall_id: int, starts_at: CarbonImmutable, format: string, language: string|null}  $attributes
     * @param  array<string, int>  $prices
     * @param  CarbonImmutable|null  $bookingOpensAt  Null uses the advance booking setting
     */
    public function handle(Showtime $showtime, array $attributes, array $prices, ?CarbonImmutable $bookingOpensAt = null): Showtime
    {
        return DB::transaction(function () use ($showtime, $attributes, $prices, $bookingOpensAt): Showtime {
            $hall = Hall::query()->whereKey($attributes['hall_id'])->lockForUpdate()->firstOrFail();

            if ($showtime->exists) {
                $showtime = Showtime::query()->whereKey($showtime->id)->lockForUpdate()->firstOrFail();
                $this->ensureNotStarted($showtime);
            }

            $showtime->fill($attributes);

            if ($showtime->exists && $showtime->bookings()->exists()) {
                if ($showtime->isDirty()) {
                    throw ValidationException::withMessages(['time' => __('This show has bookings, so only its prices can change.')]);
                }
            } else {
                $this->schedule($showtime, $hall, $bookingOpensAt);
            }

            $this->savePrices($showtime, $prices);

            return $showtime;
        });
    }

    /**
     * When the hall is free again: the running time plus cleaning.
     */
    public function endsAt(CarbonImmutable $startsAt, int $runningTime): CarbonImmutable
    {
        return $startsAt->addMinutes($runningTime + Setting::integer('cleaning_minutes', 20));
    }

    private function schedule(Showtime $showtime, Hall $hall, ?CarbonImmutable $bookingOpensAt): void
    {
        $this->ensureNotStarted($showtime);

        if (! $hall->is_active) {
            throw ValidationException::withMessages(['hall_id' => __('This hall is closed. Choose another one.')]);
        }

        $runningTime = Movie::query()->findOrFail($showtime->movie_id)->duration_minutes;

        if ($runningTime === null) {
            throw ValidationException::withMessages(['movie_id' => __('Add this movie’s running time first, so the end time can be worked out.')]);
        }

        $startsAt = $showtime->starts_at;
        $showtime->ends_at = $this->endsAt($startsAt, $runningTime);
        $showtime->booking_opens_at = $bookingOpensAt ?? $startsAt->subDays(Setting::integer('advance_booking_days', 7))->startOfDay();
        $showtime->booking_closes_at = $startsAt->subMinutes(Setting::integer('booking_closes_minutes_before', 15));

        if ($showtime->booking_opens_at->gte($showtime->booking_closes_at)) {
            throw ValidationException::withMessages(['booking_opens_on' => __('Booking must open before the show starts.')]);
        }

        $clash = Showtime::query()
            ->overlapping($showtime->hall_id, $startsAt, $showtime->ends_at)
            ->whereKeyNot($showtime->id)
            ->with('movie:id,title')
            ->orderBy('starts_at')
            ->first();

        if ($clash !== null) {
            throw ValidationException::withMessages(['time' => __('“:movie” is in this hall from :start to :end.', [
                'movie' => $clash->movie->title,
                'start' => $clash->starts_at->format('g:i A'),
                'end' => $clash->ends_at->format('g:i A'),
            ])]);
        }

        $showtime->save();
    }

    private function ensureNotStarted(Showtime $showtime): void
    {
        if ($showtime->starts_at->isPast()) {
            throw ValidationException::withMessages(['time' => __('This time has already passed.')]);
        }
    }

    /**
     * @param  array<string, int>  $prices
     */
    private function savePrices(Showtime $showtime, array $prices): void
    {
        foreach ($prices as $seatType => $price) {
            $showtime->prices()->updateOrCreate(['seat_type' => $seatType], ['price' => $price]);
        }
    }
}
