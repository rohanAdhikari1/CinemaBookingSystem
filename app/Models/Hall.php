<?php

namespace App\Models;

use App\Enums\ShowtimeStatus;
use Carbon\CarbonImmutable;
use Database\Factories\HallFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $cinema_id
 * @property string $name
 * @property bool $is_active
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['cinema_id', 'name', 'is_active'])]
class Hall extends Model
{
    /** @use HasFactory<HallFactory> */
    use HasFactory;

    /**
     * The model's default values, matching the database defaults.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Cinema, $this>
     */
    public function cinema(): BelongsTo
    {
        return $this->belongsTo(Cinema::class);
    }

    /**
     * @return HasMany<Seat, $this>
     */
    public function seats(): HasMany
    {
        return $this->hasMany(Seat::class);
    }

    /**
     * @return HasMany<Showtime, $this>
     */
    public function showtimes(): HasMany
    {
        return $this->hasMany(Showtime::class);
    }

    /**
     * Whether anyone holds or has bought a seat for a show that has not finished.
     */
    public function hasTicketsForUpcomingShows(): bool
    {
        return $this->showtimes()
            ->where('status', ShowtimeStatus::Scheduled)
            ->where('ends_at', '>', now())
            ->whereHas('seatReservations')
            ->exists();
    }
}
