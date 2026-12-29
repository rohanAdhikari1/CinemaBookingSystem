<?php

use App\Enums\MovieStatus;
use App\Models\Movie;
use App\Models\Showtime;
use App\Models\User;
use Livewire\Livewire;

it('returns 403 to customers', function (string $path) {
    $this->actingAs(User::factory()->create())->get($path)->assertForbidden();
})->with(['list' => '/admin/movies', 'add form' => '/admin/movies/create']);

it('shows only the movies in the chosen list', function (string $list, string $title) {
    Movie::factory()->has(Showtime::factory())->create(['title' => 'Showing Film']);
    Movie::factory()->comingSoon()->create(['title' => 'Upcoming Film']);
    Movie::factory()->draft()->create(['title' => 'Draft Film']);
    Movie::factory()->create(['title' => 'Archived Film', 'status' => MovieStatus::Archived]);

    $page = Livewire::actingAs(User::factory()->admin()->create())
        ->test('pages::admin.movies.index')
        ->set('list', $list);

    expect($page->instance()->movies->pluck('title')->all())->toBe([$title]);
})->with([
    ['showing', 'Showing Film'],
    ['upcoming', 'Upcoming Film'],
    ['draft', 'Draft Film'],
    ['archived', 'Archived Film'],
]);

it('finds movies by English or Nepali title and treats symbols literally', function (string $search, array $titles) {
    Movie::factory()->create(['title' => 'Kathmandu Express', 'title_ne' => 'काठमाडौं एक्सप्रेस']);
    Movie::factory()->create(['title' => '100% Love', 'title_ne' => null]);

    $page = Livewire::actingAs(User::factory()->admin()->create())
        ->test('pages::admin.movies.index')
        ->set('search', $search);

    expect($page->instance()->movies->pluck('title')->all())->toBe($titles);
})->with([
    'part of the title in another case' => ['kathMANDU', ['Kathmandu Express']],
    'Nepali title' => ['काठमाडौं', ['Kathmandu Express']],
    'percent sign' => ['%', ['100% Love']],
    'no match' => ['zzz', []],
]);

it('returns to the first page when the search changes', function () {
    Movie::factory()->count(21)->create();
    Movie::factory()->create(['title' => 'Only Match']);

    Livewire::actingAs(User::factory()->admin()->create())
        ->test('pages::admin.movies.index')
        ->call('nextPage')
        ->assertSee('Page 2 of 2')
        ->set('search', 'Only Match')
        ->assertSee('Only Match');
});
