<?php

use App\Enums\SeatType;
use App\Models\Hall;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::admin')] #[Title('Halls')] class extends Component
{
    /**
     * @return Collection<int, Hall>
     */
    #[Computed]
    public function halls(): Collection
    {
        return Hall::query()
            ->with(['cinema:id,name', 'seats'])
            ->orderBy('cinema_id')
            ->orderBy('name')
            ->get();
    }

    /**
     * @return array<string, int>
     */
    public function seatCounts(Hall $hall): array
    {
        $working = $hall->seats->where('is_active', true);

        return collect(SeatType::cases())
            ->mapWithKeys(fn (SeatType $type) => [$type->label() => $working->where('type', $type)->count()])
            ->put(__('Broken'), $hall->seats->where('is_active', false)->count())
            ->filter()
            ->all();
    }
};
?>

@php($showCinema = $this->halls->unique('cinema_id')->count() > 1)

<div class="flex flex-col gap-6">
    <x-admin.page-header :title="__('Halls')">
        <x-ui.button :href="route('admin.halls.create')">{{ __('Add hall') }}</x-ui.button>
    </x-admin.page-header>

    <x-admin.status />

    @if ($this->halls->isEmpty())
        <p class="bg-board px-5 py-16 text-center">{{ __('There are no halls yet. Add one to start scheduling shows.') }}</p>
    @else
        <ul class="grid gap-5 md:grid-cols-2 2xl:grid-cols-3">
            @foreach ($this->halls as $hall)
                <li wire:key="hall-{{ $hall->id }}">
                    <a href="{{ route('admin.halls.edit', $hall) }}" class="group flex h-full flex-col bg-board p-5 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ink">
                        <x-admin.seat-map :seats="$hall->seats" @class(['h-48 w-full text-ink-soft', 'opacity-50' => ! $hall->is_active]) />

                        <div class="mt-5 flex items-baseline justify-between gap-4">
                            <h2 class="font-sign text-2xl leading-7 font-semibold group-hover:underline">{{ $hall->name }}</h2>
                            <p class="font-semibold whitespace-nowrap tabular-nums">{{ trans_choice(':count seat|:count seats', $hall->seats->where('is_active', true)->count()) }}</p>
                        </div>

                        <p class="text-ink-soft tabular-nums">
                            {{ collect($this->seatCounts($hall))->map(fn ($count, $type) => "$type $count")->join(', ') }}
                        </p>

                        @if ($showCinema || ! $hall->is_active)
                            <p class="text-ink-soft">{{ collect([$showCinema ? $hall->cinema->name : null, $hall->is_active ? null : __('Closed')])->filter()->join(', ') }}</p>
                        @endif
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</div>
