<?php

use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\Hall;
use App\Models\Movie;
use App\Models\Payment;
use App\Models\SeatReservation;
use App\Models\Showtime;
use App\Models\User;
use Livewire\Livewire;

it('redirects guests to the login page', function () {
    $this->get('/admin')->assertRedirect(route('login'));
});

it('returns 403 to users who are not admins', function (UserRole $role) {
    $this->actingAs(User::factory()->create(['role' => $role]))->get('/admin')->assertForbidden();
})->with([
    'customer' => UserRole::Customer,
    'staff' => UserRole::Staff,
]);

it('opens on the next day with a show and dates it in the Nepali calendar', function () {
    $this->travelTo('2025-04-13 12:00:00');
    $movie = Movie::factory()->create(['title' => 'Everest Rising']);
    Showtime::factory()->for($movie)->startingAt(today()->addDay()->setTime(0, 15))->create();

    $this->actingAs(User::factory()->admin()->create())
        ->get('/admin')
        ->assertOk()
        ->assertSee('Everest Rising')
        ->assertSee('Monday, 1 Baisakh');
});

it('shows only the scheduled shows of the chosen day', function () {
    $this->travelTo('2027-01-10 12:00:00');
    $hall = Hall::factory()->create();
    $titled = fn (string $title) => Showtime::factory()->for($hall)->for(Movie::factory()->state(['title' => $title]));
    $titled('Tomorrow Film')->startingAt(today()->addDay()->setTime(23, 30))->create();
    $titled('Later Film')->startingAt(today()->addDays(2)->setTime(12, 0))->create();
    $titled('Cancelled Film')->startingAt(today()->addDay()->setTime(12, 0))->cancelled()->create();

    Livewire::actingAs(User::factory()->admin()->create())
        ->test('pages::admin.dashboard')
        ->set('day', '2027-01-11')
        ->assertSee('Tomorrow Film')
        ->assertDontSee(['Later Film', 'Cancelled Film'])
        ->set('day', '2027-01-12')
        ->assertSee('Later Film')
        ->assertDontSee('Tomorrow Film');
});

it('falls back to today when the day in the address is not a date', function (string $day) {
    $this->travelTo('2025-04-14 12:00:00');

    Livewire::withQueryParams(['day' => $day])
        ->actingAs(User::factory()->admin()->create())
        ->test('pages::admin.dashboard')
        ->assertOk()
        ->assertSee(['Monday, 1 Baisakh', 'No shows are scheduled for this day.']);
})->with(['text' => 'soon', 'impossible date' => '2025-02-31', 'Nepali calendar year' => '2083-01-01']);

it('counts only sold seats, not seats on hold', function () {
    $booking = Booking::factory()->confirmed()->create();
    SeatReservation::factory()->for($booking)->confirmed()->create();
    SeatReservation::factory()->for($booking)->create();

    Livewire::actingAs(User::factory()->admin()->create())
        ->test('pages::admin.dashboard')
        ->assertSee('1 / 2');
});

it('totals only payments that were paid today', function () {
    $this->travelTo('2027-01-10 12:00:00');
    Payment::factory()->paid()->create(['amount' => 12345600]);
    Payment::factory()->create(['amount' => 99900]);
    Payment::factory()->paid()->create(['amount' => 50000, 'paid_at' => now()->subDay()]);

    Livewire::actingAs(User::factory()->admin()->create())
        ->test('pages::admin.dashboard')
        ->assertSee('Rs. 1,23,456');
});

it('keeps the day open while its last show is still running', function () {
    $this->travelTo('2027-01-10 20:00:00');
    Showtime::factory()->for(Movie::factory()->state(['title' => 'Late Film']))->startingAt(now()->subHour())->create();
    Showtime::factory()->for(Movie::factory()->state(['title' => 'Next Day Film']))->startingAt(now()->addDay())->create();

    Livewire::actingAs(User::factory()->admin()->create())
        ->test('pages::admin.dashboard')
        ->assertSee('Late Film')
        ->assertDontSee('Next Day Film');
});
