<?php

namespace App\Actions\Showtime;

use App\Enums\MovieStatus;
use App\Enums\ShowtimeStatus;
use App\Models\Hall;
use App\Models\Showtime;
use App\Models\ShowtimePrice;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class CopyDay
{
    /**
     * Repeat a day's shows on other days, at the same times and prices. Shows that no longer fit are skipped.
     *
     * @param  array<int, CarbonImmutable>  $days
     * @return array{copied: int, skipped: int}
     */
    public function handle(CarbonImmutable $from, array $days): array
    {
        return DB::transaction(function () use ($from, $days): array {
            $openHallIds = Hall::query()->where('is_active', true)->orderBy('id')->lockForUpdate()->pluck('id');

            $showtimes = Showtime::query()
                ->whereIn('hall_id', $openHallIds)
                ->where('status', ShowtimeStatus::Scheduled)
                ->where('starts_at', '>=', $from->startOfDay())
                ->where('starts_at', '<', $from->startOfDay()->addDay())
                ->withExists(['movie as is_published' => fn (Builder $movies) => $movies->where('status', MovieStatus::Published)])
                ->with('prices')
                ->orderBy('starts_at')
                ->get();

            $copied = 0;

            foreach ($days as $day) {
                $daysLater = (int) $from->startOfDay()->diffInDays($day->startOfDay());

                foreach ($showtimes as $showtime) {
                    $copied += $showtime->getAttribute('is_published') && $this->copy($showtime, $daysLater) ? 1 : 0;
                }
            }

            return ['copied' => $copied, 'skipped' => $showtimes->count() * count($days) - $copied];
        });
    }

    private function copy(Showtime $showtime, int $daysLater): bool
    {
        $startsAt = $showtime->starts_at->addDays($daysLater);
        $endsAt = $showtime->ends_at->addDays($daysLater);

        if ($startsAt->isPast() || Showtime::query()->overlapping($showtime->hall_id, $startsAt, $endsAt)->exists()) {
            return false;
        }

        $copy = Showtime::query()->create([
            ...$showtime->only(['movie_id', 'hall_id', 'format', 'language']),
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'booking_opens_at' => $showtime->booking_opens_at->addDays($daysLater),
            'booking_closes_at' => $showtime->booking_closes_at->addDays($daysLater),
        ]);

        $copy->prices()->createMany($showtime->prices->map(fn (ShowtimePrice $price) => $price->only(['seat_type', 'price'])));

        return true;
    }
}
