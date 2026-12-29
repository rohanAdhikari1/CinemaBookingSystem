<?php

use App\Models\Movie;
use App\Models\Showtime;

beforeEach(function () {
    $this->travelTo('2027-01-10 12:00:00');
});

it('lists a released movie as now showing while it has a show ahead', function () {
    $movie = Movie::factory()->releasingOn(today())->has(Showtime::factory())->create();

    expect(Movie::nowShowing()->pluck('id')->all())->toBe([$movie->id])
        ->and(Movie::upcoming()->count())->toBe(0);
});

it('does not list a movie as now showing without a scheduled show ahead', function () {
    Movie::factory()->create();
    Movie::factory()->has(Showtime::factory()->cancelled())->create();
    Movie::factory()->has(Showtime::factory()->startingAt(now()->subHour()))->create();

    expect(Movie::nowShowing()->count())->toBe(0);
});

it('lists movies with a future or unknown release date as upcoming', function () {
    $tomorrow = Movie::factory()->releasingOn(today()->addDay())->create();
    $comingSoon = Movie::factory()->comingSoon()->create();

    expect(Movie::upcoming()->orderBy('id')->pluck('id')->all())->toBe([$tomorrow->id, $comingSoon->id]);
});

it('hides draft movies from every public list', function () {
    Movie::factory()->draft()->has(Showtime::factory())->create();
    Movie::factory()->draft()->releasingOn(today()->addDay())->has(Showtime::factory())->create();

    expect(Movie::nowShowing()->count())->toBe(0)
        ->and(Movie::upcoming()->count())->toBe(0)
        ->and(Movie::openForAdvanceBooking()->count())->toBe(0);
});

it('opens advance booking only for upcoming movies with a show on sale', function () {
    $onSale = Movie::factory()->releasingOn(today()->addDays(3))
        ->has(Showtime::factory()->startingAt(now()->addDays(3)))->create();
    Movie::factory()->releasingOn(today()->addDays(20))
        ->has(Showtime::factory()->startingAt(now()->addDays(20)))->create();
    Movie::factory()->has(Showtime::factory())->create();

    expect(Movie::openForAdvanceBooking()->pluck('id')->all())->toBe([$onSale->id]);
});
