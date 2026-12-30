<?php

use App\Models\Hall;
use App\Models\Movie;
use App\Models\Showtime;
use App\Models\ShowtimePrice;
use App\Models\User;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo('2027-01-10 12:00:00');
});

function scheduleOn(string $day): Testable
{
    return Livewire::actingAs(User::factory()->admin()->create())->test('pages::admin.dashboard')->set('day', $day);
}

it('repeats a day with the same times, prices and booking window', function () {
    $showtime = Showtime::factory()->startingAt(today()->addDay()->setTime(18, 0))->create();
    ShowtimePrice::factory()->for($showtime)->create(['price' => 45000]);

    scheduleOn('2027-01-11')
        ->set('copyTo', ['2027-01-12', '2027-01-14'])
        ->call('copy')
        ->assertHasNoErrors()
        ->assertSee('2 shows were copied.');

    $copies = Showtime::whereKeyNot($showtime->id)->orderBy('starts_at')->get();
    expect($copies->map->starts_at->map->toDateTimeString()->all())->toBe(['2027-01-12 18:00:00', '2027-01-14 18:00:00'])
        ->and($copies->last()->booking_opens_at->toDateTimeString())->toBe('2027-01-07 18:00:00')
        ->and($copies->last()->prices()->sole()->price)->toBe(45000);
});

it('skips busy halls, closed halls, cancelled shows and unpublished movies', function () {
    $hall = Hall::factory()->create();
    Showtime::factory()->for($hall)->startingAt(today()->addDay()->setTime(18, 0))->create();
    $existing = Showtime::factory()->for($hall)->startingAt(today()->addDays(2)->setTime(19, 0))->create();
    Showtime::factory()->for(Movie::factory()->draft())->startingAt(today()->addDay()->setTime(18, 0))->create();
    Showtime::factory()->for(Hall::factory()->state(['is_active' => false]))->startingAt(today()->addDay()->setTime(18, 0))->create();
    Showtime::factory()->cancelled()->startingAt(today()->addDay()->setTime(18, 0))->create();

    scheduleOn('2027-01-11')->set('copyTo', ['2027-01-12'])->call('copy')->assertSee(['No shows were copied.', '2 were skipped']);

    expect(Showtime::whereDate('starts_at', '2027-01-12')->pluck('id')->all())->toBe([$existing->id]);
});

it('skips times that have passed when copying an old day to today', function () {
    foreach ([11, 15] as $hour) {
        Showtime::factory()->startingAt(today()->subDay()->setTime($hour, 0))->create();
    }

    scheduleOn('2027-01-09')->set('copyTo', ['2027-01-10'])->call('copy')->assertSee(['1 show was copied.', '1 was skipped']);
});

it('rejects days that are not offered', function (array $days) {
    Showtime::factory()->create();

    scheduleOn('2027-01-11')->set('copyTo', $days)->call('copy')->assertHasErrors();

    expect(Showtime::count())->toBe(1);
})->with(['none' => [[]], 'past' => [['2027-01-09']], 'the same day' => [['2027-01-11']], 'far away' => [['2027-03-01']]]);

it('offers the free time around the shows of a hall', function () {
    $hall = Hall::factory()->create(['name' => 'Hall 1']);
    Showtime::factory()->for($hall)->startingAt(today()->setTime(15, 0))->create(['ends_at' => today()->setTime(17, 0)]);
    Showtime::factory()->for($hall)->startingAt(today()->setTime(17, 30))->create(['ends_at' => today()->setTime(20, 0)]);

    scheduleOn('2027-01-10')
        ->assertSee(['Add a show in Hall 1 from 12:15 PM', 'Add a show in Hall 1 from 8:00 PM'])
        ->assertDontSee('from 5:00 PM')
        ->set('day', '2027-01-09')
        ->assertDontSee('Add a show in Hall 1');
});
