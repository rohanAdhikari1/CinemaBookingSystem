<?php

use App\Models\Movie;
use App\Models\SeatReservation;
use App\Models\Showtime;
use App\Models\User;
use Database\Seeders\DemoSeeder;

it('fills every movie list and can be run twice', function () {
    $this->travelTo('2027-01-10 12:00:00');

    $this->seed(DemoSeeder::class);
    $this->seed(DemoSeeder::class);

    expect(Movie::nowShowing()->count())->toBe(3)
        ->and(Movie::upcoming()->count())->toBe(3)
        ->and(Movie::openForAdvanceBooking()->pluck('title')->all())->toBe(['Everest Rising'])
        ->and(Showtime::count())->toBe(42)
        ->and(SeatReservation::count())->toBe(2);
});

it('refuses to seed demo accounts in production', function () {
    $this->app->detectEnvironment(fn () => 'production');

    expect(fn () => (new DemoSeeder)->run())->toThrow(LogicException::class)
        ->and(User::count())->toBe(0);
});
