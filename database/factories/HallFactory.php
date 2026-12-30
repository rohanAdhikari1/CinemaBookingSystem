<?php

namespace Database\Factories;

use App\Enums\SeatType;
use App\Models\Cinema;
use App\Models\Hall;
use App\Models\Seat;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Hall>
 */
class HallFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'cinema_id' => Cinema::factory(),
            'name' => 'Hall '.fake()->unique()->numberBetween(1, 9999),
            'is_active' => true,
        ];
    }

    /**
     * Add a seat grid with a central aisle. The last row is recliners and the two before it are premium.
     */
    public function withSeats(int $rows = 8, int $seatsPerRow = 12): static
    {
        return $this->afterCreating(function (Hall $hall) use ($rows, $seatsPerRow): void {
            $rowLabels = range('A', 'Z');
            $seats = [];

            foreach (range(1, $rows) as $row) {
                $type = match (true) {
                    $row === $rows => SeatType::Recliner,
                    $row >= $rows - 2 => SeatType::Premium,
                    default => SeatType::Standard,
                };
                $offset = intdiv((SeatType::Recliner->width() - $type->width()) * $seatsPerRow, 2);

                foreach (range(1, $seatsPerRow) as $number) {
                    $seats[] = [
                        'row_label' => $rowLabels[$row - 1],
                        'number' => $number,
                        'grid_x' => $offset + ($number - 1) * $type->width() + ($number > intdiv($seatsPerRow, 2) ? 3 : 1),
                        'grid_y' => $row,
                        'type' => $type,
                    ];
                }
            }

            $hall->seats()->createMany($seats);
        });
    }
}
