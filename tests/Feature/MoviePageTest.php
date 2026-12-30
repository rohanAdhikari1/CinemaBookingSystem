<?php

use App\Models\Booking;
use App\Models\Hall;
use App\Models\Movie;
use App\Models\Seat;
use App\Models\SeatReservation;
use App\Models\Showtime;
use App\Models\ShowtimePrice;

beforeEach(function () {
    $this->travelTo('2027-01-10 12:00:00');
    $this->movie = Movie::factory()->create(['title' => 'Everest Rising', 'duration_minutes' => 125, 'synopsis' => 'A climb.']);
});

/**
 * A show in a hall with two working seats and one broken seat.
 */
function smallShow(): Showtime
{
    $hall = Hall::factory()->create();
    foreach ([true, true, false] as $index => $isActive) {
        Seat::factory()->for($hall)->create(['number' => $index + 1, 'grid_x' => $index * 2 + 1, 'is_active' => $isActive]);
    }

    return Showtime::factory()->for(test()->movie)->for($hall)->startingAt(today()->addDay()->setTime(18, 30))->create();
}

it('shows the movie with its coming shows and prices', function () {
    $showtime = smallShow();
    ShowtimePrice::factory()->for($showtime)->create(['price' => 35000]);
    ShowtimePrice::factory()->for($showtime)->create(['seat_type' => 'recliner', 'price' => 120000]);

    $this->get(route('movies.show', $this->movie))
        ->assertOk()
        ->assertSee('<meta name="description" content="A climb.">', false)
        ->assertSeeInOrder(['Everest Rising', '2 h 5 min', 'Rs. 350 – 1,200', '2 seats left', '6:30']);
});

it('leaves out shows that started or were cancelled', function () {
    Showtime::factory()->for($this->movie)->startingAt(now()->subMinute())->create();
    Showtime::factory()->for($this->movie)->cancelled()->create();

    $this->get(route('movies.show', $this->movie))->assertSee('No shows are planned yet.');
});

it('returns 404 for movies that are not published', function (string $status) {
    $movie = Movie::factory()->create(['status' => $status]);

    $this->get(route('movies.show', $movie))->assertNotFound();
})->with(['draft', 'archived']);

it('says when a show is sold out, counting holds that have not expired', function () {
    $showtime = smallShow();
    $booking = Booking::factory()->for($showtime)->create();
    [$first, $second] = $showtime->hall->seats()->where('is_active', true)->get();
    SeatReservation::factory()->for($booking)->for($first)->confirmed()->create();
    $hold = SeatReservation::factory()->for($booking)->for($second)->create(['expires_at' => now()->addMinute()]);

    $this->get(route('movies.show', $this->movie))->assertSee('Sold out');

    $hold->update(['expires_at' => now()]);
    $this->get(route('movies.show', $this->movie))->assertSee('1 seat left')->assertDontSee('Sold out');
});

it('says when booking is not open yet or has closed', function () {
    $showtime = smallShow();

    $showtime->update(['booking_opens_at' => now()->addHour()]);
    $this->get(route('movies.show', $this->movie))->assertSee('Booking opens');

    $showtime->update(['booking_opens_at' => now()->subDay(), 'booking_closes_at' => now()]);
    $this->travel(1)->seconds();
    $this->get(route('movies.show', $this->movie))->assertSee('Booking closed');
});
