<?php

use App\Models\Cinema;
use App\Models\Movie;
use App\Models\Showtime;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo('2027-01-10 12:00:00');
});

function showOf(string $title, string $startsAt): Showtime
{
    return Showtime::factory()
        ->for(Movie::firstWhere('title', $title) ?? Movie::factory()->create(['title' => $title]))
        ->startingAt(Date::parse($startsAt))
        ->create();
}

it('welcomes visitors before anything is scheduled', function () {
    $this->get('/')->assertOk()->assertSee('No shows are planned yet.');
});

it('opens on the next day that still has a show', function () {
    showOf('Finished Film', '2027-01-10 11:00');
    showOf('Next Film', '2027-01-12 18:30');
    showOf('Later Film', '2027-01-13 18:30');

    Livewire::test('pages::home')
        ->assertSet('date', fn ($date) => $date->toDateString() === '2027-01-12')
        ->assertSeeInOrder(['Show times', 'Next Film', '6:30'])
        ->assertDontSee('Finished Film');
});

it('lists only the chosen day', function () {
    showOf('First Film', '2027-01-11 23:45');
    showOf('Second Film', '2027-01-12 00:15');

    $shows = Livewire::test('pages::home')->set('day', '2027-01-12')->get('showsByMovie');

    expect(collect($shows)->flatten()->map->movie->map->title->all())->toBe(['Second Film']);
});

it('falls back to the next day when the address has a day without shows', function (string $day) {
    showOf('Next Film', '2027-01-12 18:30');

    Livewire::withQueryParams(['day' => $day])
        ->test('pages::home')
        ->assertSet('date', fn ($date) => $date->toDateString() === '2027-01-12');
})->with(['text' => 'soon', 'empty day' => '2027-01-11', 'Nepali calendar year' => '2083-01-01']);

it('keeps unpublished movies and cancelled shows off the website', function () {
    Showtime::factory()->for(Movie::factory()->draft()->state(['title' => 'Secret Film']))->create();
    Showtime::factory()->for(Movie::factory()->state(['title' => 'Cancelled Film']))->cancelled()->create();

    $this->get('/')->assertDontSee(['Secret Film', 'Cancelled Film'])->assertSee('No shows are planned yet.');
});

it('marks coming movies that can already be booked', function () {
    $movie = Movie::factory()->releasingOn(today()->addDays(3))->create(['title' => 'Everest Rising']);
    Showtime::factory()->for($movie)->startingAt(today()->addDays(3)->setTime(12, 0))->create();

    $this->get('/')->assertSeeInOrder(['Coming soon', 'Everest Rising', 'Advance booking open']);
});

it('shows how to reach the open cinemas', function () {
    Cinema::factory()->create(['phone' => '014000000']);
    Cinema::factory()->create(['phone' => '015000000', 'is_active' => false]);

    $this->get('/')->assertSee('014000000')->assertDontSee('015000000');
});

it('links only admins to the admin panel', function () {
    $this->get('/')->assertSee('Log in')->assertDontSee(route('admin.dashboard'));
    $this->actingAs(User::factory()->create())->get('/')->assertSee('Log out')->assertDontSee(route('admin.dashboard'));
    $this->actingAs(User::factory()->admin()->create())->get('/')->assertSee(route('admin.dashboard'));
});
