<?php

use App\Enums\SeatType;
use App\Models\Booking;
use App\Models\Hall;
use App\Models\Movie;
use App\Models\Seat;
use App\Models\Showtime;
use App\Models\ShowtimePrice;
use App\Models\User;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo('2027-01-10 12:00:00');
    $this->movie = Movie::factory()->create(['title' => 'Everest Rising', 'duration_minutes' => 120]);
    $this->hall = Hall::factory()->create(['name' => 'Hall 1']);
    Seat::factory()->for($this->hall)->create(['type' => SeatType::Standard]);
});

function showForm(?Showtime $showtime = null): Testable
{
    return Livewire::actingAs(User::factory()->admin()->create())->test('pages::admin.shows.form', array_filter(['showtime' => $showtime]));
}

function newShow(string $time = '6:30 PM', string $date = '2027-01-15'): Testable
{
    return showForm()
        ->set('movie_id', test()->movie->id)
        ->set('hall_id', test()->hall->id)
        ->set('date', $date)
        ->set('time', $time)
        ->set('prices.standard', '350');
}

it('adds a show that ends after the running time and cleaning', function () {
    newShow()->call('save')->assertHasNoErrors()->assertRedirect(route('admin.dashboard', ['day' => '2027-01-15']));

    $showtime = Showtime::sole();
    expect($showtime->starts_at->toDateTimeString())->toBe('2027-01-15 18:30:00')
        ->and($showtime->ends_at->toDateTimeString())->toBe('2027-01-15 20:50:00')
        ->and($showtime->booking_opens_at->toDateTimeString())->toBe('2027-01-08 00:00:00')
        ->and($showtime->booking_closes_at->toDateTimeString())->toBe('2027-01-15 18:15:00')
        ->and($showtime->prices()->sole())->price->toBe(35000)->seat_type->toBe(SeatType::Standard);
});

it('reads the usual ways of typing a time', function (string $typed, string $expected) {
    newShow($typed)->call('save')->assertHasNoErrors();

    expect(Showtime::sole()->starts_at->format('H:i'))->toBe($expected);
})->with([
    'with a space' => ['6:30 PM', '18:30'],
    'hour only' => ['6pm', '18:00'],
    '24-hour' => ['18:05', '18:05'],
    'noon' => ['12 PM', '12:00'],
    'after midnight' => ['12:15 am', '00:15'],
]);

it('rejects a time it cannot read', function (string $typed) {
    newShow($typed)->call('save')->assertHasErrors('time');

    expect(Showtime::count())->toBe(0);
})->with(['6', '25:00', '13 PM', '6:75 PM', 'evening', '']);

it('rejects a day outside the coming year', function (string $date) {
    newShow(date: $date)->call('save')->assertHasErrors('date');
})->with(['yesterday' => '2027-01-09', 'Nepali calendar year' => '2083-10-01', 'impossible' => '2027-02-31']);

it('rejects a time that has passed today', function () {
    newShow('11:59 AM', '2027-01-10')->call('save')->assertHasErrors('time');
});

it('blocks a show while the hall is busy or being cleaned', function () {
    Showtime::factory()->for($this->hall)->for(Movie::factory()->state(['title' => 'Late Film']))
        ->startingAt(today()->addDays(5)->setTime(20, 49))->create();

    newShow()->assertSee('Overlaps')->call('save')->assertHasErrors('time')->assertSee('“Late Film” is in this hall from 8:49 PM');

    expect(Showtime::count())->toBe(1);
});

it('allows a show as soon as the hall is free, and at the same time in another hall', function () {
    Showtime::factory()->for($this->hall)->startingAt(today()->addDays(5)->setTime(20, 50))->create();
    Showtime::factory()->startingAt(today()->addDays(5)->setTime(18, 30))->create();

    newShow()->call('save')->assertHasNoErrors();
});

it('needs a running time to work out when the show ends', function () {
    $this->movie->update(['duration_minutes' => null]);

    newShow()->assertSee('This movie has no running time yet.')->call('save')->assertHasErrors('movie_id');
});

it('needs a published movie and an open hall', function () {
    $draft = Movie::factory()->draft()->create();
    $closed = Hall::factory()->create(['is_active' => false]);

    newShow()->set('movie_id', $draft->id)->set('hall_id', $closed->id)->call('save')->assertHasErrors(['movie_id', 'hall_id']);
});

it('needs a price for every seat type in the hall', function () {
    Seat::factory()->for($this->hall)->create(['type' => SeatType::Sofa, 'number' => 50, 'grid_x' => 50]);

    newShow()->call('save')->assertHasErrors('prices.sofa')->assertHasNoErrors('prices.standard');
});

it('rejects a price that is not a whole number of rupees above zero', function (string $price) {
    newShow()->set('prices.standard', $price)->call('save')->assertHasErrors('prices.standard');
})->with(['0', '-5', '99.50', 'free']);

it('opens advance booking on the chosen day, but not after the show', function () {
    newShow()->set('booking_opens_on', '2027-01-16')->call('save')->assertHasErrors('booking_opens_on')
        ->set('booking_opens_on', '2027-01-12')->call('save')->assertHasNoErrors();

    expect(Showtime::sole()->booking_opens_at->toDateTimeString())->toBe('2027-01-12 00:00:00');
});

it('starts from the clicked slot and the last prices used in that hall', function () {
    ShowtimePrice::factory()->for(Showtime::factory()->for($this->hall))->create(['price' => 42000]);
    ShowtimePrice::factory()->create(['price' => 99000]);

    Livewire::withQueryParams(['hall' => $this->hall->id, 'day' => '2027-01-15', 'time' => '18:30'])
        ->actingAs(User::factory()->admin()->create())
        ->test('pages::admin.shows.form')
        ->assertSet('hall_id', $this->hall->id)
        ->assertSet('date', '2027-01-15')
        ->assertSet('time', '6:30 PM')
        ->assertSet('prices.standard', 420);
});

it('moves a show that has no bookings', function () {
    $showtime = Showtime::factory()->for($this->hall)->for($this->movie)->create();

    showForm($showtime)->set('time', '1 PM')->set('prices.standard', '400')->call('save')->assertHasNoErrors();

    expect($showtime->refresh()->starts_at->format('H:i'))->toBe('13:00')
        ->and($showtime->ends_at->format('H:i'))->toBe('15:20');
});

it('changes only prices once a show has bookings', function () {
    $showtime = Showtime::factory()->for($this->hall)->for($this->movie)->create();
    ShowtimePrice::factory()->for($showtime)->create();
    Booking::factory()->for($showtime)->create();

    showForm($showtime)->set('prices.standard', '400')->call('save')->assertHasNoErrors();
    showForm($showtime)->set('time', '1 PM')->set('prices.standard', '500')->call('save')->assertHasErrors('time');

    expect($showtime->refresh()->starts_at->format('H:i'))->toBe('12:00')
        ->and($showtime->prices()->sole()->price)->toBe(40000);
});

it('removes a show only while it has no bookings', function () {
    $showtime = Showtime::factory()->for($this->hall)->create();
    $booked = Showtime::factory()->create();
    Booking::factory()->for($booked)->create();

    showForm($showtime)->call('delete')->assertRedirect();
    showForm($booked)->call('delete')->assertHasErrors('delete');

    expect(Showtime::pluck('id')->all())->toBe([$booked->id]);
});

it('returns 404 for shows that have started or were cancelled', function () {
    $started = Showtime::factory()->startingAt(now()->subMinute())->create();
    $cancelled = Showtime::factory()->cancelled()->create();
    $this->actingAs(User::factory()->admin()->create());

    $this->get(route('admin.shows.edit', $started))->assertNotFound();
    $this->get(route('admin.shows.edit', $cancelled))->assertNotFound();
});

it('returns 403 to users who are not admins', function () {
    $this->actingAs(User::factory()->create())->get(route('admin.shows.create'))->assertForbidden();
});
