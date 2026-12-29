<?php

use App\Models\Booking;
use App\Models\SeatReservation;
use App\Models\Showtime;
use Illuminate\Database\UniqueConstraintViolationException;

it('rejects a second reservation of the same seat for one show', function () {
    $reservation = SeatReservation::factory()->create();
    $rivalBooking = Booking::factory()->for($reservation->showtime)->create();

    expect(fn () => SeatReservation::factory()->for($rivalBooking)->for($reservation->seat)->create())
        ->toThrow(UniqueConstraintViolationException::class);
});

it('allows the same seat to be reserved for a different show', function () {
    $reservation = SeatReservation::factory()->create();
    $laterShow = Showtime::factory()->for($reservation->showtime->hall)
        ->startingAt($reservation->showtime->ends_at)->create();

    SeatReservation::factory()->for(Booking::factory()->for($laterShow))->for($reservation->seat)->create();

    expect($reservation->seat->reservations()->count())->toBe(2);
});
