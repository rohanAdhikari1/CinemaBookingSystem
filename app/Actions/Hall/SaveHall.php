<?php

namespace App\Actions\Hall;

use App\Models\Hall;
use App\Models\Seat;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * @phpstan-type SeatPlan array{id: int|null, x: int, type: string, active: bool}
 * @phpstan-type RowPlan array{section: string|null, seats: list<SeatPlan>}
 */
class SaveHall
{
    /**
     * Moves saved seats out of the way while they are relabelled, so new places never clash with old ones.
     */
    private const PARKING_OFFSET = 10000;

    /**
     * Save a hall and its seating plan. Rows run from the screen back. Seats with an id are kept.
     *
     * @param  array{cinema_id: int, name: string, is_active: bool}  $attributes
     * @param  list<RowPlan>  $rows
     */
    public function handle(Hall $hall, array $attributes, array $rows): Hall
    {
        return DB::transaction(function () use ($hall, $attributes, $rows): Hall {
            $hall->fill($attributes)->save();
            Hall::query()->whereKey($hall->id)->lockForUpdate()->first();

            $existing = $hall->seats()->get()->keyBy('id');
            $plan = collect($this->labelledSeats($hall, $rows));
            $kept = $plan->whereNotNull('id');

            if ($kept->duplicates('id')->isNotEmpty() || $kept->pluck('id')->diff($existing->keys())->isNotEmpty()) {
                throw ValidationException::withMessages(['seats' => __('The seating plan has changed. Reload the page and try again.')]);
            }

            if ($hall->hasTicketsForUpcomingShows()) {
                $this->ensureSeatNamesStay($existing, $plan->all());
            }

            $this->removeSeats($hall, $existing->except($kept->pluck('id')->all())->modelKeys());

            $hall->seats()->increment('number', self::PARKING_OFFSET, ['grid_y' => DB::raw('grid_y + '.self::PARKING_OFFSET)]);
            Seat::query()->upsert($kept->values()->all(), ['id'], ['section', 'row_label', 'number', 'grid_x', 'grid_y', 'type', 'is_active']);
            $hall->seats()->createMany($plan->whereNull('id')->map(fn (array $seat) => collect($seat)->except('id')->all()));

            return $hall;
        });
    }

    /**
     * @param  Collection<int, Seat>  $existing
     * @param  array<int, array<string, mixed>>  $plan
     */
    private function ensureSeatNamesStay(Collection $existing, array $plan): void
    {
        $names = $existing->map(fn (Seat $seat) => $seat->label())->sortKeys()->all();
        $planned = collect($plan)->mapWithKeys(fn (array $seat) => [$seat['id'] ?? 0 => $seat['row_label'].$seat['number']])->sortKeys()->all();

        if ($names !== $planned) {
            throw ValidationException::withMessages([
                'seats' => __('Tickets are sold for upcoming shows, so seats can’t be added or removed right now.'),
            ]);
        }
    }

    /**
     * @param  array<int, int>  $seatIds
     */
    private function removeSeats(Hall $hall, array $seatIds): void
    {
        $sold = $hall->seats()
            ->whereKey($seatIds)
            ->where(fn ($seats) => $seats->whereHas('bookingItems')->orWhereHas('reservations'))
            ->orderBy('grid_y')
            ->orderBy('grid_x')
            ->first();

        if ($sold !== null) {
            throw ValidationException::withMessages([
                'seats' => __('Seat :seat has past bookings, so it can’t be removed. Mark it as broken instead.', ['seat' => $sold->label()]),
            ]);
        }

        $hall->seats()->whereKey($seatIds)->delete();
    }

    /**
     * Letter the rows from the screen back and number the seats from the left.
     *
     * @param  list<RowPlan>  $rows
     * @return list<array<string, mixed>>
     */
    private function labelledSeats(Hall $hall, array $rows): array
    {
        $seats = [];

        foreach ($rows as $rowIndex => $row) {
            foreach (collect($row['seats'])->sortBy('x')->values() as $seatIndex => $seat) {
                $seats[] = [
                    'id' => $seat['id'],
                    'hall_id' => $hall->id,
                    'section' => $row['section'],
                    'row_label' => $this->rowLabel($rowIndex),
                    'number' => $seatIndex + 1,
                    'grid_x' => $seat['x'],
                    'grid_y' => $rowIndex + 1,
                    'type' => $seat['type'],
                    'is_active' => $seat['active'],
                ];
            }
        }

        return $seats;
    }

    /**
     * A to Z, then AA, AB and so on.
     */
    private function rowLabel(int $index): string
    {
        $letters = range('A', 'Z');

        return $index < 26 ? $letters[$index] : 'A'.$letters[$index - 26];
    }
}
