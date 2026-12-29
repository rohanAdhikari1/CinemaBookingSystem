<?php

use App\Enums\MovieStatus;
use App\Models\Movie;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts::admin')] #[Title('Movies')] class extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: 'all')]
    public string $list = 'all';

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'list'], true)) {
            $this->resetPage();
        }
    }

    /**
     * @return array<string, string>
     */
    #[Computed]
    public function lists(): array
    {
        return [
            'all' => __('All'),
            'showing' => __('Now showing'),
            'upcoming' => __('Upcoming'),
            'draft' => __('Drafts'),
            'archived' => __('Archived'),
        ];
    }

    /**
     * @return LengthAwarePaginator<int, Movie>
     */
    #[Computed]
    public function movies(): LengthAwarePaginator
    {
        $term = '%'.addcslashes(trim($this->search), '%_\\').'%';

        return Movie::query()
            ->with('genres:id,name')
            ->withExists(['showtimes as has_shows' => fn (Builder $showtimes) => $showtimes->ahead()])
            ->when(trim($this->search) !== '', fn (Builder $movies) => $movies->where(fn (Builder $titles) => $titles
                ->whereLike('title', $term)
                ->orWhereLike('title_ne', $term)))
            ->when($this->list === 'showing', fn (Builder $movies) => $movies->nowShowing())
            ->when($this->list === 'upcoming', fn (Builder $movies) => $movies->upcoming())
            ->when($this->list === 'draft', fn (Builder $movies) => $movies->where('status', MovieStatus::Draft))
            ->when($this->list === 'archived', fn (Builder $movies) => $movies->where('status', MovieStatus::Archived))
            ->latest('id')
            ->paginate(20);
    }

    public function label(Movie $movie): string
    {
        return match (true) {
            $movie->status === MovieStatus::Draft => __('Draft'),
            $movie->status === MovieStatus::Archived => __('Archived'),
            $movie->release_date === null || $movie->release_date->isFuture() => __('Upcoming'),
            (bool) $movie->has_shows => __('Now showing'),
            default => __('No shows scheduled'),
        };
    }
};
?>

<div class="flex flex-col gap-6">
    <x-admin.page-header :title="__('Movies')">
        <x-ui.button :href="route('admin.movies.create')">{{ __('Add movie') }}</x-ui.button>
    </x-admin.page-header>

    @if (session('status'))
        <p role="status" class="border-l-4 border-ink bg-lightbox px-4 py-2.5 font-medium text-[#1c1516]">{{ session('status') }}</p>
    @endif

    <div class="flex flex-wrap items-end justify-between gap-x-8 gap-y-4">
        <div role="group" aria-label="{{ __('Show') }}" class="-mx-4 flex max-w-[100vw] overflow-x-auto px-4 sm:mx-0 sm:px-0">
            @foreach ($this->lists as $key => $name)
                <button
                    type="button"
                    wire:key="list-{{ $key }}"
                    wire:click="$set('list', '{{ $key }}')"
                    aria-pressed="{{ $list === $key ? 'true' : 'false' }}"
                    @class([
                        'h-11 shrink-0 border-b-4 px-3.5 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ink',
                        'border-ink bg-board font-semibold' => $list === $key,
                        'border-rail hover:bg-board' => $list !== $key,
                    ])
                >{{ $name }}</button>
            @endforeach
        </div>

        <input
            wire:model.live.debounce.300ms="search"
            type="search"
            aria-label="{{ __('Search movies') }}"
            placeholder="{{ __('Search by title') }}"
            class="control h-11 sm:max-w-72"
        >
    </div>

    @if ($this->movies->isEmpty())
        <div class="bg-board px-5 py-16 text-center">
            @if (trim($search) !== '')
                <p>{{ __('No movie matches “:search”.', ['search' => trim($search)]) }}</p>
                <x-ui.button variant="secondary" class="mt-4" wire:click="$set('search', '')">{{ __('Clear search') }}</x-ui.button>
            @else
                <p>{{ __('There are no movies in this list.') }}</p>
            @endif
        </div>
    @else
        <ul class="grid grid-cols-2 gap-x-4 gap-y-7 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5 2xl:grid-cols-6" wire:loading.class="opacity-60" wire:target="search, list, nextPage, previousPage">
            @foreach ($this->movies as $movie)
                <li wire:key="movie-{{ $movie->id }}">
                    <a href="{{ route('admin.movies.edit', $movie) }}" class="group block focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-ink">
                        <x-admin.poster
                            :title="$movie->title"
                            :colour="$movie->id % 5"
                            :src="$movie->posterUrl()"
                            @class(['opacity-60' => $movie->status !== App\Enums\MovieStatus::Published])
                        />
                        <h2 class="mt-2.5 font-semibold group-hover:underline">{{ $movie->title }}</h2>
                        <p class="text-sm text-ink-soft">{{ $this->label($movie) }}</p>
                        @if ($movie->genres->isNotEmpty())
                            <p class="text-sm text-ink-soft">{{ $movie->genres->pluck('name')->join(', ') }}</p>
                        @endif
                    </a>
                </li>
            @endforeach
        </ul>

        {{ $this->movies->links('components.admin.pagination') }}
    @endif
</div>
