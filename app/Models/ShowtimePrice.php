<?php

namespace App\Models;

use App\Enums\SeatType;
use Carbon\CarbonImmutable;
use Database\Factories\ShowtimePriceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $showtime_id
 * @property SeatType $seat_type
 * @property int $price
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['showtime_id', 'seat_type', 'price'])]
class ShowtimePrice extends Model
{
    /** @use HasFactory<ShowtimePriceFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'seat_type' => SeatType::class,
        ];
    }

    /**
     * @return BelongsTo<Showtime, $this>
     */
    public function showtime(): BelongsTo
    {
        return $this->belongsTo(Showtime::class);
    }
}
