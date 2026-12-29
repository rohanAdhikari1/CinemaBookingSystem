<?php

use App\Enums\MovieStatus;
use App\Models\Genre;
use App\Models\Movie;
use App\Models\Showtime;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

it('creates a movie with its genres and poster', function () {
    Storage::fake('public');
    $genre = Genre::factory()->create();

    Livewire::actingAs(User::factory()->admin()->create())
        ->test('pages::admin.movies.form')
        ->set('title', 'Himalko Chhaya')
        ->set('title_ne', 'हिमालको छाया')
        ->set('duration_minutes', '125')
        ->set('release_date', '2027-01-15')
        ->set('status', 'published')
        ->set('genreIds', [(string) $genre->id])
        ->set('poster', UploadedFile::fake()->image('poster.jpg', 400, 600))
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('admin.movies.index'));

    $movie = Movie::sole();
    expect($movie)
        ->slug->toBe('himalko-chhaya')
        ->title_ne->toBe('हिमालको छाया')
        ->duration_minutes->toBe(125)
        ->status->toBe(MovieStatus::Published)
        ->and($movie->release_date->toDateString())->toBe('2027-01-15')
        ->and($movie->genres->modelKeys())->toBe([$genre->id]);
    Storage::disk('public')->assertExists($movie->poster_path);
});

it('needs only a title and saves empty boxes as unknown', function () {
    Livewire::actingAs(User::factory()->admin()->create())
        ->test('pages::admin.movies.form')
        ->set('title', 'The Last Trail')
        ->set('release_date', '')
        ->set('duration_minutes', '')
        ->set('certificate', '')
        ->call('save')
        ->assertHasNoErrors();

    expect(Movie::sole())
        ->status->toBe(MovieStatus::Draft)
        ->release_date->toBeNull()
        ->duration_minutes->toBeNull()
        ->certificate->toBeNull();
});

it('gives a second movie with the same title its own address', function () {
    Movie::factory()->create(['title' => 'Prem Geet', 'slug' => 'prem-geet']);

    Livewire::actingAs(User::factory()->admin()->create())
        ->test('pages::admin.movies.form')->set('title', 'Prem Geet')->call('save')->assertHasNoErrors();

    expect(Movie::latest('id')->first()->slug)->toStartWith('prem-geet-');
});

it('updates a movie, replaces its poster and keeps its address', function () {
    Storage::fake('public');
    Storage::disk('public')->put('posters/old.jpg', 'old');
    $movie = Movie::factory()->create(['slug' => 'old-title', 'poster_path' => 'posters/old.jpg']);

    Livewire::actingAs(User::factory()->admin()->create())
        ->test('pages::admin.movies.form', ['movie' => $movie])
        ->assertSet('title', $movie->title)
        ->set('title', 'New Title')
        ->set('poster', UploadedFile::fake()->image('new.png'))
        ->call('save')
        ->assertHasNoErrors();

    expect($movie->refresh())->title->toBe('New Title')->slug->toBe('old-title');
    Storage::disk('public')->assertMissing('posters/old.jpg')->assertExists($movie->poster_path);
});

it('rejects invalid details', function (string $field, mixed $value) {
    Livewire::actingAs(User::factory()->admin()->create())
        ->test('pages::admin.movies.form')
        ->set('title', 'Valid Title')
        ->set($field, $value)
        ->call('save')
        ->assertHasErrors($field);

    expect(Movie::count())->toBe(0);
})->with([
    'no title' => ['title', ''],
    'date in another format' => ['release_date', '15/01/2027'],
    'impossible date' => ['release_date', '2027-02-31'],
    'running time of zero' => ['duration_minutes', '0'],
    'script as a trailer link' => ['trailer_url', 'javascript:alert(1)'],
    'unknown status' => ['status', 'hidden'],
]);

it('rejects a poster that is not a picture', function () {
    Livewire::actingAs(User::factory()->admin()->create())
        ->test('pages::admin.movies.form')
        ->set('poster', UploadedFile::fake()->create('poster.svg', 10, 'image/svg+xml'))
        ->assertHasErrors('poster')
        ->assertSet('poster', null);
});

it('adds a new genre and selects it, reusing one that already exists', function () {
    $drama = Genre::factory()->create(['name' => 'Drama', 'slug' => 'drama']);

    $page = Livewire::actingAs(User::factory()->admin()->create())
        ->test('pages::admin.movies.form')
        ->set('newGenre', 'drama')->call('addGenre')
        ->set('newGenre', 'Thriller')->call('addGenre')
        ->assertSet('newGenre', '');

    expect(Genre::orderBy('id')->pluck('name')->all())->toBe(['Drama', 'Thriller'])
        ->and($page->get('genreIds'))->toBe([$drama->id, Genre::firstWhere('name', 'Thriller')->id]);
});

it('deletes a movie and its poster when it has no shows', function () {
    Storage::fake('public');
    Storage::disk('public')->put('posters/old.jpg', 'old');
    $movie = Movie::factory()->create(['poster_path' => 'posters/old.jpg']);

    Livewire::actingAs(User::factory()->admin()->create())
        ->test('pages::admin.movies.form', ['movie' => $movie])
        ->call('delete')
        ->assertRedirect(route('admin.movies.index'));

    $this->assertModelMissing($movie);
    Storage::disk('public')->assertMissing('posters/old.jpg');
});

it('keeps a movie that has shows', function () {
    $movie = Movie::factory()->has(Showtime::factory())->create();

    Livewire::actingAs(User::factory()->admin()->create())
        ->test('pages::admin.movies.form', ['movie' => $movie])
        ->call('delete')
        ->assertHasErrors('delete');

    $this->assertModelExists($movie);
});
