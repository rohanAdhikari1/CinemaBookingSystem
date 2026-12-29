<?php

use App\Models\Hall;
use App\Models\Showtime;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;

it('is bookable only inside its booking window', function (string $now, bool $isBookable) {
    Showtime::factory()->startingAt(CarbonImmutable::parse('2027-01-10 12:00:00'))->create([
        'booking_opens_at' => '2027-01-03 12:00:00',
        'booking_closes_at' => '2027-01-10 11:45:00',
    ]);

    $this->travelTo($now);

    expect(Showtime::bookable()->exists())->toBe($isBookable);
})->with([
    'just before opening' => ['2027-01-03 11:59:59', false],
    'at opening' => ['2027-01-03 12:00:00', true],
    'just before closing' => ['2027-01-10 11:44:59', true],
    'at closing' => ['2027-01-10 11:45:00', false],
]);

it('is not bookable once cancelled', function () {
    Showtime::factory()->cancelled()->create();

    expect(Showtime::bookable()->exists())->toBeFalse();
});

it('rejects a show that overlaps another in the same hall', function () {
    $hall = Hall::factory()->create();
    $first = Showtime::factory()->for($hall)->create();

    expect(fn () => Showtime::factory()->for($hall)->startingAt($first->ends_at->subMinute())->create())
        ->toThrow(QueryException::class, 'showtimes_no_hall_overlap');
});

it('allows back-to-back shows and shows that replace a cancelled one', function () {
    $hall = Hall::factory()->create();
    $cancelled = Showtime::factory()->for($hall)->cancelled()->create();

    $replacement = Showtime::factory()->for($hall)->startingAt($cancelled->starts_at)->create();
    Showtime::factory()->for($hall)->startingAt($replacement->ends_at)->create();

    expect($hall->showtimes()->count())->toBe(3);
});
