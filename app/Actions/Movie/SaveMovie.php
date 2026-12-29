<?php

namespace App\Actions\Movie;

use App\Models\Movie;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class SaveMovie
{
    /**
     * Create or update a movie with its genres and poster. The slug is set once, so public links keep working.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<int, int>  $genreIds
     */
    public function handle(Movie $movie, array $attributes, array $genreIds, ?UploadedFile $poster = null): Movie
    {
        $previousPoster = $movie->poster_path;
        $newPoster = $poster?->store('posters', 'public') ?: null;

        try {
            DB::transaction(function () use ($movie, $attributes, $genreIds, $newPoster): void {
                $movie->fill($attributes);
                $movie->slug ??= $this->uniqueSlug($movie->title);
                $movie->poster_path = $newPoster ?? $movie->poster_path;
                $movie->save();

                $movie->genres()->sync($genreIds);
            });
        } catch (Throwable $exception) {
            if ($newPoster !== null) {
                Storage::disk('public')->delete($newPoster);
            }

            throw $exception;
        }

        if ($newPoster !== null && $previousPoster !== null) {
            Storage::disk('public')->delete($previousPoster);
        }

        return $movie;
    }

    private function uniqueSlug(string $title): string
    {
        $slug = Str::slug($title) ?: 'movie';

        return Movie::query()->where('slug', $slug)->exists()
            ? $slug.'-'.Str::lower(Str::random(6))
            : $slug;
    }
}
