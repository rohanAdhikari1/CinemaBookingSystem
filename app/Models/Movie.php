<?php

namespace App\Models;

use App\Enums\MovieStatus;
use Carbon\CarbonImmutable;
use Database\Factories\MovieFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property string $title
 * @property string|null $title_ne
 * @property string $slug
 * @property string|null $synopsis
 * @property int|null $duration_minutes
 * @property string|null $certificate
 * @property string|null $poster_path
 * @property string|null $trailer_url
 * @property CarbonImmutable|null $release_date
 * @property MovieStatus $status
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['title', 'title_ne', 'slug', 'synopsis', 'duration_minutes', 'certificate', 'poster_path', 'trailer_url', 'release_date', 'status'])]
class Movie extends Model
{
    /** @use HasFactory<MovieFactory> */
    use HasFactory;

    /**
     * The model's default values, matching the database defaults.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'draft',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'release_date' => 'date',
            'status' => MovieStatus::class,
        ];
    }

    /**
     * @return BelongsToMany<Genre, $this>
     */
    public function genres(): BelongsToMany
    {
        return $this->belongsToMany(Genre::class);
    }

    /**
     * @return HasMany<Showtime, $this>
     */
    public function showtimes(): HasMany
    {
        return $this->hasMany(Showtime::class);
    }

    /**
     * The running time in words, such as 2 h 5 min.
     */
    public function runningTime(): ?string
    {
        if ($this->duration_minutes === null) {
            return null;
        }

        $hours = intdiv($this->duration_minutes, 60);
        $minutes = $this->duration_minutes % 60;

        return collect([
            $hours > 0 ? trans_choice(':count h', $hours) : null,
            $minutes > 0 ? trans_choice(':count min', $minutes) : null,
        ])->filter()->join(' ');
    }

    public function posterUrl(): ?string
    {
        return $this->poster_path === null ? null : Storage::disk('public')->url($this->poster_path);
    }

    /**
     * @param  Builder<Movie>  $query
     */
    #[Scope]
    protected function published(Builder $query): void
    {
        $query->where('status', MovieStatus::Published);
    }

    /**
     * Published movies that are out and still have a show to attend.
     *
     * @param  Builder<Movie>  $query
     */
    #[Scope]
    protected function nowShowing(Builder $query): void
    {
        $query->published()
            ->where('release_date', '<=', today())
            ->whereIn('id', Showtime::query()->ahead()->select('movie_id'));
    }

    /**
     * Published movies releasing after today, or with no release date yet.
     *
     * @param  Builder<Movie>  $query
     */
    #[Scope]
    protected function upcoming(Builder $query): void
    {
        $query->published()
            ->where(fn (Builder $movies) => $movies
                ->whereNull('release_date')
                ->orWhere('release_date', '>', today()));
    }

    /**
     * Upcoming movies that already have a show on sale.
     *
     * @param  Builder<Movie>  $query
     */
    #[Scope]
    protected function openForAdvanceBooking(Builder $query): void
    {
        $query->upcoming()->whereIn('id', Showtime::query()->bookable()->select('movie_id'));
    }
}
