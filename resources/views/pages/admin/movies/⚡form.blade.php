<?php

use App\Actions\Movie\SaveMovie;
use App\Enums\MovieStatus;
use App\Models\Genre;
use App\Models\Movie;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

new #[Layout('layouts::admin')] class extends Component
{
    use WithFileUploads;

    public ?Movie $movie = null;

    public string $title = '';

    public ?string $title_ne = null;

    public ?string $synopsis = null;

    public int|string|null $duration_minutes = null;

    public ?string $certificate = null;

    public ?string $trailer_url = null;

    public ?string $release_date = null;

    public string $status = 'draft';

    /** @var array<int, int|string> */
    public array $genreIds = [];

    public string $newGenre = '';

    /** @var TemporaryUploadedFile|null */
    public $poster = null;

    public function mount(?Movie $movie = null): void
    {
        if (! $movie?->exists) {
            $this->movie = null;

            return;
        }

        $this->fill($movie->only(['title', 'title_ne', 'synopsis', 'duration_minutes', 'certificate', 'trailer_url']));
        $this->release_date = $movie->release_date?->toDateString();
        $this->status = $movie->status->value;
        $this->genreIds = $movie->genres()->pluck('genres.id')->all();
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'title_ne' => ['nullable', 'string', 'max:255'],
            'synopsis' => ['nullable', 'string', 'max:5000'],
            'duration_minutes' => ['nullable', 'integer', 'between:1,600'],
            'certificate' => ['nullable', 'string', 'max:20'],
            'trailer_url' => ['nullable', 'url:http,https', 'max:255'],
            'release_date' => ['nullable', 'date_format:Y-m-d'],
            'status' => ['required', Rule::enum(MovieStatus::class)],
            'genreIds' => ['array'],
            'genreIds.*' => ['integer', Rule::exists('genres', 'id')],
            'poster' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'release_date.date_format' => __('Type the date as year-month-day, for example 2027-01-15.'),
            'trailer_url.url' => __('Paste the full link, starting with https://.'),
            'poster.max' => __('The poster must be 5 MB or smaller.'),
            'poster.image' => __('The poster must be a JPG, PNG or WebP picture.'),
            'poster.mimes' => __('The poster must be a JPG, PNG or WebP picture.'),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'title_ne' => __('Nepali title'),
            'duration_minutes' => __('running time'),
            'newGenre' => __('genre'),
        ];
    }

    public function updatedPoster(): void
    {
        try {
            $this->validateOnly('poster');
        } catch (ValidationException $exception) {
            $this->poster = null;

            throw $exception;
        }
    }

    /**
     * @return Collection<int, Genre>
     */
    #[Computed]
    public function genres(): Collection
    {
        return Genre::query()->orderBy('name')->get();
    }

    public function addGenre(): void
    {
        $this->newGenre = trim($this->newGenre);
        $this->validate(['newGenre' => ['required', 'string', 'max:50']]);

        $genre = Genre::query()->createOrFirst(
            ['slug' => Str::slug($this->newGenre) ?: Str::lower(Str::random(8))],
            ['name' => $this->newGenre],
        );

        $this->genreIds = array_values(array_unique([...array_map(intval(...), $this->genreIds), $genre->id]));
        $this->reset('newGenre');
        unset($this->genres);
    }

    public function save(SaveMovie $saveMovie): void
    {
        foreach (['title_ne', 'synopsis', 'duration_minutes', 'certificate', 'trailer_url', 'release_date'] as $optional) {
            $this->{$optional} = blank($this->{$optional}) ? null : $this->{$optional};
        }

        $validated = $this->validate();

        $movie = $saveMovie->handle(
            $this->movie ?? new Movie,
            Arr::except($validated, ['genreIds', 'poster']),
            array_map(intval(...), $validated['genreIds']),
            $this->poster,
        );

        session()->flash('status', __('“:title” was saved.', ['title' => $movie->title]));
        $this->redirectRoute('admin.movies.index');
    }

    public function delete(): void
    {
        abort_if($this->movie === null, 404);

        if ($this->movie->showtimes()->exists()) {
            $this->addError('delete', __('This movie has shows, so it can’t be deleted. Archive it instead.'));

            return;
        }

        $this->movie->delete();

        if ($this->movie->poster_path !== null) {
            Storage::disk('public')->delete($this->movie->poster_path);
        }

        session()->flash('status', __('“:title” was deleted.', ['title' => $this->movie->title]));
        $this->redirectRoute('admin.movies.index');
    }

    public function render(): mixed
    {
        return $this->view()->title($this->movie->title ?? __('Add movie'));
    }
};
?>

<div class="flex flex-col gap-6">
    <div>
        <a href="{{ route('admin.movies.index') }}" class="text-ink-soft underline-offset-2 hover:text-ink hover:underline">{{ __('Movies') }}</a>
        <x-admin.page-header :title="$movie?->title ?? __('Add movie')" class="mt-1" />
    </div>

    <form wire:submit="save" class="grid gap-x-10 gap-y-7 md:grid-cols-[14rem_minmax(0,42rem)]">
        <div class="max-md:max-w-48">
            <label
                x-data="{ dragging: false }"
                x-on:dragover.prevent="dragging = true"
                x-on:dragleave.prevent="dragging = false"
                x-on:drop.prevent="dragging = false; if ($event.dataTransfer.files.length) $wire.upload('poster', $event.dataTransfer.files[0])"
                x-bind:data-dragging="dragging"
                class="block cursor-pointer outline-offset-4 has-focus-visible:outline-2 has-focus-visible:outline-ink data-dragging:outline-3 data-dragging:outline-ink data-dragging:outline-dashed"
            >
                <input type="file" wire:model="poster" accept="image/jpeg,image/png,image/webp" aria-describedby="poster-note" class="sr-only">
                <x-admin.poster
                    :title="$title ?: __('Poster')"
                    :colour="($movie?->id ?? 0) % 5"
                    :src="$poster ? $poster->temporaryUrl() : $movie?->posterUrl()"
                    wire:loading.class="opacity-50"
                    wire:target="poster"
                />
                <span class="mt-2.5 block font-semibold underline underline-offset-2">
                    <span wire:loading.remove wire:target="poster">{{ $poster || $movie?->poster_path ? __('Change poster') : __('Add poster') }}</span>
                    <span wire:loading wire:target="poster">{{ __('Uploading…') }}</span>
                </span>
            </label>

            @error('poster')
                <p id="poster-note" role="alert" class="text-alert">{{ $message }}</p>
            @else
                <p id="poster-note" class="text-sm text-ink-soft">{{ __('Click, or drop a picture here. JPG, PNG or WebP, up to 5 MB.') }}</p>
            @enderror
        </div>

        <div class="flex min-w-0 flex-col gap-6">
            <div class="grid gap-6 sm:grid-cols-2">
                <x-ui.input wire:model.blur="title" name="title" :label="__('Title')" required :autofocus="$movie === null" />
                <x-ui.input wire:model="title_ne" name="title_ne" :label="__('Nepali title')" lang="ne" />
            </div>

            <x-ui.textarea wire:model="synopsis" name="synopsis" :label="__('Story')" />

            <fieldset>
                <legend class="font-medium">{{ __('Genres') }}</legend>
                <div class="mt-2 flex flex-wrap gap-2">
                    @foreach ($this->genres as $genre)
                        <label wire:key="genre-{{ $genre->id }}" class="flex h-10 cursor-pointer items-center border border-ink-soft bg-board px-3.5 has-checked:border-ink has-checked:bg-ink has-checked:text-board has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-ink">
                            <input type="checkbox" wire:model="genreIds" value="{{ $genre->id }}" class="sr-only">
                            {{ $genre->name }}
                        </label>
                    @endforeach

                    <div class="flex">
                        <input wire:model="newGenre" wire:keydown.enter.prevent="addGenre" type="text" aria-label="{{ __('New genre') }}" placeholder="{{ __('New genre') }}" class="control h-10 max-w-36">
                        <button type="button" wire:click="addGenre" class="h-10 px-3 font-semibold underline underline-offset-2">{{ __('Add') }}</button>
                    </div>
                </div>
                @error('newGenre') <p class="mt-1 text-alert">{{ $message }}</p> @enderror
                @error('genreIds.*') <p class="mt-1 text-alert">{{ $message }}</p> @enderror
            </fieldset>

            <div class="grid gap-6 sm:grid-cols-3">
                <x-ui.input wire:model="release_date" name="release_date" :label="__('Release date (AD)')" placeholder="YYYY-MM-DD" autocomplete="off" :hint="__('Leave empty for “coming soon”.')" />
                <x-ui.input wire:model="duration_minutes" name="duration_minutes" :label="__('Running time')" inputmode="numeric" :hint="__('In minutes')" />
                <x-ui.select wire:model="certificate" name="certificate" :label="__('Certificate')">
                    <option value="">{{ __('Not rated yet') }}</option>
                    @foreach (array_unique(array_filter(['U', 'UA', 'A', $certificate])) as $rating)
                        <option value="{{ $rating }}">{{ $rating }}</option>
                    @endforeach
                </x-ui.select>
            </div>

            <x-ui.input wire:model="trailer_url" name="trailer_url" type="url" :label="__('Trailer link')" placeholder="https://" />

            <fieldset>
                <legend class="font-medium">{{ __('Who can see it?') }}</legend>
                <div class="mt-2 flex flex-col gap-2.5">
                    @foreach ([
                        'draft' => [__('Draft'), __('Only admins, while you prepare it')],
                        'published' => [__('Published'), __('Everyone, on the website')],
                        'archived' => [__('Archived'), __('Only admins, kept for past bookings')],
                    ] as $value => [$name, $meaning])
                        <label wire:key="status-{{ $value }}" class="flex items-baseline gap-2.5">
                            <input type="radio" wire:model="status" name="status" value="{{ $value }}" class="size-4.5 translate-y-0.5 accent-velvet">
                            <span><span class="font-semibold">{{ $name }}</span> <span class="text-ink-soft">{{ $meaning }}</span></span>
                        </label>
                    @endforeach
                </div>
                @error('status') <p class="mt-1 text-alert">{{ $message }}</p> @enderror
            </fieldset>

            <div class="sticky bottom-0 -mx-4 flex flex-wrap items-center gap-3 border-t border-rail bg-floor px-4 py-4 sm:mx-0 sm:px-0">
                <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save, poster">
                    <span wire:loading.remove wire:target="save">{{ __('Save movie') }}</span>
                    <span wire:loading wire:target="save">{{ __('Saving…') }}</span>
                </x-ui.button>
                <x-ui.button variant="secondary" :href="route('admin.movies.index')">{{ __('Cancel') }}</x-ui.button>

                @if ($movie)
                    <x-ui.button variant="danger" class="ml-auto" wire:click="delete" wire:confirm="{{ __('Delete “:title”? This can’t be undone.', ['title' => $movie->title]) }}">{{ __('Delete') }}</x-ui.button>
                @endif

                @if ($errors->any())
                    <p role="alert" class="w-full text-alert">{{ $errors->first('delete') ?: __('Check the fields marked in red.') }}</p>
                @endif
            </div>
        </div>
    </form>
</div>
