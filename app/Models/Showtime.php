<?php

namespace App\Models;

use App\Enums\ShowtimeFormat;
use App\Enums\ShowtimeStatus;
use Carbon\CarbonImmutable;
use Database\Factories\ShowtimeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * @property int $id
 * @property int $movie_id
 * @property int $hall_id
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property CarbonImmutable $booking_opens_at
 * @property CarbonImmutable $booking_closes_at
 * @property ShowtimeFormat $format
 * @property string|null $language
 * @property ShowtimeStatus $status
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['movie_id', 'hall_id', 'starts_at', 'ends_at', 'booking_opens_at', 'booking_closes_at', 'format', 'language', 'status'])]
class Showtime extends Model
{
    /** @use HasFactory<ShowtimeFactory> */
    use HasFactory;

    /**
     * The model's default values, matching the database defaults.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'format' => '2d',
        'status' => 'scheduled',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'booking_opens_at' => 'datetime',
            'booking_closes_at' => 'datetime',
            'format' => ShowtimeFormat::class,
            'status' => ShowtimeStatus::class,
        ];
    }

    /**
     * @return BelongsTo<Movie, $this>
     */
    public function movie(): BelongsTo
    {
        return $this->belongsTo(Movie::class);
    }

    /**
     * @return BelongsTo<Hall, $this>
     */
    public function hall(): BelongsTo
    {
        return $this->belongsTo(Hall::class);
    }

    /**
     * @return HasMany<ShowtimePrice, $this>
     */
    public function prices(): HasMany
    {
        return $this->hasMany(ShowtimePrice::class);
    }

    /**
     * @return HasMany<Booking, $this>
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /**
     * @return HasMany<SeatReservation, $this>
     */
    public function seatReservations(): HasMany
    {
        return $this->hasMany(SeatReservation::class);
    }

    /**
     * Reservations that block a seat now: sold, or held by someone who is still paying.
     *
     * @return HasMany<SeatReservation, $this>
     */
    public function takenReservations(): HasMany
    {
        return $this->seatReservations()->taken();
    }

    /**
     * Scheduled shows that have not started yet.
     *
     * @param  Builder<Showtime>  $query
     */
    #[Scope]
    protected function ahead(Builder $query): void
    {
        $query->where('status', ShowtimeStatus::Scheduled)->where('starts_at', '>', now());
    }

    /**
     * Shows that use a hall at any point between two moments. Cancelled shows leave the hall free.
     *
     * @param  Builder<Showtime>  $query
     */
    #[Scope]
    protected function overlapping(Builder $query, int $hallId, CarbonImmutable $from, CarbonImmutable $until): void
    {
        $query->where('hall_id', $hallId)
            ->where('status', '!=', ShowtimeStatus::Cancelled)
            ->where('starts_at', '<', $until)
            ->where('ends_at', '>', $from);
    }

    /**
     * Load what a ticket on the website shows: the hall and its seats, prices, and how many seats are taken.
     *
     * @param  Builder<Showtime>  $query
     */
    #[Scope]
    protected function forDisplay(Builder $query): void
    {
        $query
            ->with([
                'hall' => fn (Relation $halls) => $halls->withCount(['seats' => fn (Builder $seats) => $seats->where('is_active', true)]),
                'hall.cinema:id,name',
                'prices',
            ])
            ->withCount('takenReservations as taken_count');
    }

    /**
     * Scheduled shows whose booking window is open now.
     *
     * @param  Builder<Showtime>  $query
     */
    #[Scope]
    protected function bookable(Builder $query): void
    {
        $query->where('status', ShowtimeStatus::Scheduled)
            ->where('booking_opens_at', '<=', now())
            ->where('booking_closes_at', '>', now());
    }
}
