<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Positions change from whole seats to half-seat steps, so rows can be shifted and wide seats fit.
     * An ordinary seat or an aisle is 2 steps wide and a recliner is 3.
     */
    public function up(): void
    {
        Schema::table('seats', function (Blueprint $table) {
            $table->string('section', 50)->nullable()->after('hall_id');
        });

        DB::table('seats')->orderBy('grid_x')->get()->groupBy('hall_id')->each(function (Collection $seats): void {
            $rows = $seats->groupBy('grid_y')->map(fn (Collection $row) => $this->spread($row));
            $widest = $rows->max('width');

            DB::table('seats')->where('hall_id', $seats->first()->hall_id)->increment('grid_x', 10000);

            foreach ($rows as $row) {
                $offset = intdiv($widest - $row['width'], 2);

                foreach ($row['positions'] as $seatId => $position) {
                    DB::table('seats')->where('id', $seatId)->update(['grid_x' => $offset + $position]);
                }
            }
        });
    }

    /**
     * Reverse the migrations. Half-seat shifts and seat widths cannot be kept, so each row closes up.
     */
    public function down(): void
    {
        DB::table('seats')->increment('grid_x', 10000);

        DB::table('seats')->orderBy('grid_x')->get()->groupBy(fn ($seat) => "{$seat->hall_id}-{$seat->grid_y}")
            ->each(fn (Collection $row) => $row->values()->each(
                fn ($seat, int $index) => DB::table('seats')->where('id', $seat->id)->update(['grid_x' => $index + 1]),
            ));

        Schema::table('seats', function (Blueprint $table) {
            $table->dropColumn('section');
        });
    }

    /**
     * @param  Collection<int, stdClass>  $row  Seats from left to right
     * @return array{width: int, positions: array<int, int>}
     */
    private function spread(Collection $row): array
    {
        $next = 1;
        $column = 1;
        $positions = [];

        foreach ($row as $seat) {
            $next += ($seat->grid_x - $column) * 2;
            $positions[$seat->id] = $next;
            $next += $seat->type === 'recliner' ? 3 : 2;
            $column = $seat->grid_x + 1;
        }

        return ['width' => $next - 1, 'positions' => $positions];
    }
};
