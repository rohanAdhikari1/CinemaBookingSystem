<?php

use App\Models\Movie;
use App\Models\Showtime;
use App\Models\User;
use Livewire\Livewire;

it('renders the login page for guests', function () {
    $this->get('/login')->assertOk()->assertSeeLivewire('pages::auth.login');
});

it('puts the movies now showing on the marquee board', function () {
    Movie::factory()->has(Showtime::factory())->create(['title' => 'Himalko Chhaya']);
    Movie::factory()->draft()->create(['title' => 'Secret Draft']);

    $this->get('/login')->assertSee('Himalko Chhaya')->assertDontSee('Secret Draft');
});

it('logs an admin in and opens the admin panel', function () {
    $admin = User::factory()->admin()->create(['email' => 'admin@cinema.test']);

    Livewire::test('pages::auth.login')
        ->set('email', 'Admin@Cinema.test')
        ->set('password', 'password')
        ->call('login')
        ->assertHasNoErrors()
        ->assertRedirect(route('admin.dashboard'));

    $this->assertAuthenticatedAs($admin);
});

it('logs a customer in and opens the public site', function () {
    $customer = User::factory()->create();

    Livewire::test('pages::auth.login')
        ->set('email', $customer->email)
        ->set('password', 'password')
        ->call('login')
        ->assertRedirect(route('home'));

    $this->assertAuthenticatedAs($customer);
});

it('rejects a wrong password and clears it from the form', function () {
    $user = User::factory()->create();

    Livewire::test('pages::auth.login')
        ->set('email', $user->email)
        ->set('password', 'wrong')
        ->call('login')
        ->assertHasErrors(['email' => __('auth.failed')])
        ->assertSet('password', '');

    $this->assertGuest();
});

it('requires an email and a password', function () {
    Livewire::test('pages::auth.login')
        ->call('login')
        ->assertHasErrors(['email' => 'required', 'password' => 'required']);
});

it('blocks the correct password after five failed attempts until a minute passes', function () {
    $this->freezeTime();
    $user = User::factory()->create();
    $page = Livewire::test('pages::auth.login')->set('email', $user->email);

    foreach (range(1, 5) as $attempt) {
        $page->set('password', 'wrong')->call('login');
    }

    $page->set('password', 'password')->call('login')->assertHasErrors('email');
    $this->assertGuest();

    $this->travel(61)->seconds();
    $page->set('password', 'password')->call('login')->assertHasNoErrors();
    $this->assertAuthenticatedAs($user);
});

it('sends signed-in users away from the login page', function (bool $isAdmin, string $routeName) {
    $user = User::factory()->when($isAdmin, fn ($factory) => $factory->admin())->create();

    $this->actingAs($user)->get('/login')->assertRedirect(route($routeName));
})->with([
    'admin' => [true, 'admin.dashboard'],
    'customer' => [false, 'home'],
]);
