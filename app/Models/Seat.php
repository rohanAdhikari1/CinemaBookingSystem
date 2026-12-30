<?php

namespace App\Models;

use App\Enums\SeatType;
use Carbon\CarbonImmutable;
use Database\Factories\SeatFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $hall_id
 * @property string|null $section
 * @property string $row_label
 * @property int $number
 * @property int $grid_x
 * @property int $grid_y
 * @property SeatType $type
 * @property bool $is_active
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['hall_id', 'section', 'row_label', 'number', 'grid_x', 'grid_y', 'type', 'is_active'])]
class Seat extends Model
{
    /** @use HasFactory<SeatFactory> */
    use HasFactory;

    /**
     * The model's default values, matching the database defaults.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'type' => 'standard',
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
            'type' => SeatType::class,
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Hall, $this>
     */
    public function hall(): BelongsTo
    {
        return $this->belongsTo(Hall::class);
    }

    /**
     * @return HasMany<SeatReservation, $this>
     */
    public function reservations(): HasMany
    {
        return $this->hasMany(SeatReservation::class);
    }

    /**
     * @return HasMany<BookingItem, $this>
     */
    public function bookingItems(): HasMany
    {
        return $this->hasMany(BookingItem::class);
    }

    /**
     * The name printed on a ticket, such as A12.
     */
    public function label(): string
    {
        return $this->row_label.$this->number;
    }
}
