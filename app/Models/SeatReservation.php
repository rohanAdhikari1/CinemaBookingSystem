<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\SeatReservationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $showtime_id
 * @property int $seat_id
 * @property int $booking_id
 * @property CarbonImmutable|null $expires_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['showtime_id', 'seat_id', 'booking_id', 'expires_at'])]
class SeatReservation extends Model
{
    /** @use HasFactory<SeatReservationFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Showtime, $this>
     */
    public function showtime(): BelongsTo
    {
        return $this->belongsTo(Showtime::class);
    }

    /**
     * @return BelongsTo<Seat, $this>
     */
    public function seat(): BelongsTo
    {
        return $this->belongsTo(Seat::class);
    }

    /**
     * @return BelongsTo<Booking, $this>
     */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /**
     * Seats nobody else can book now: sold, or held by someone who is still paying.
     *
     * @param  Builder<SeatReservation>  $query
     */
    #[Scope]
    protected function taken(Builder $query): void
    {
        $query->where(fn (Builder $reservations) => $reservations
            ->whereNull('expires_at')
            ->orWhere('expires_at', '>', now()));
    }
}
