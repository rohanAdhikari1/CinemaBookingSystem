@php
    // Items without a route are dimmed. Add the route name once the page exists.
    $groups = [
        [
            ['label' => __('Schedule'), 'icon' => 'calendar', 'route' => 'admin.dashboard', 'active' => ['admin.dashboard', 'admin.shows.*']],
            ['label' => __('Bookings'), 'icon' => 'ticket'],
            ['label' => __('Check-in'), 'icon' => 'qr-code'],
        ],
        [
            ['label' => __('Movies'), 'icon' => 'film', 'route' => 'admin.movies.index', 'active' => 'admin.movies.*'],
            ['label' => __('Halls'), 'icon' => 'building', 'route' => 'admin.halls.index', 'active' => 'admin.halls.*'],
        ],
        [
            ['label' => __('Payments'), 'icon' => 'card'],
            ['label' => __('Reports'), 'icon' => 'chart'],
            ['label' => __('Users'), 'icon' => 'users'],
            ['label' => __('Settings'), 'icon' => 'cog'],
        ],
    ];
@endphp

<div x-cloak x-show="menuOpen" x-transition.opacity x-on:click="menuOpen = false" class="fixed inset-0 z-30 bg-black/60 lg:hidden"></div>

<aside
    id="admin-sidebar"
    x-trap.noscroll="menuOpen"
    x-bind:data-open="menuOpen"
    x-bind:data-collapsed="collapsed"
    class="group/sidebar invisible fixed inset-y-0 left-0 z-40 flex w-60 shrink-0 -translate-x-full flex-col bg-velvet-deep text-white transition-[translate,visibility] duration-200 data-open:visible data-open:translate-x-0 motion-reduce:transition-none lg:visible lg:sticky lg:top-0 lg:h-dvh lg:w-52 lg:translate-x-0 lg:data-collapsed:w-16"
>
    <div class="flex h-16 shrink-0 items-center justify-between gap-2 px-3">
        <x-admin.logo class="lg:group-data-collapsed/sidebar:hidden" />

        <button
            type="button"
            x-on:click="collapsed = ! collapsed"
            x-bind:aria-expanded="! collapsed"
            aria-controls="admin-sidebar"
            aria-label="{{ __('Show menu labels') }}"
            class="hidden size-10 shrink-0 place-items-center text-white/75 hover:text-white lg:grid"
        >
            <x-ui.icon name="sidebar" />
        </button>

        <button type="button" x-on:click="menuOpen = false" aria-label="{{ __('Close menu') }}" class="grid size-11 shrink-0 place-items-center lg:hidden">
            <x-ui.icon name="x" class="size-6" />
        </button>
    </div>

    <nav aria-label="{{ __('Admin') }}" class="flex grow flex-col overflow-y-auto px-3 py-2">
        @foreach ($groups as $items)
            <ul @class(['flex flex-col', 'mt-3 border-t border-white/15 pt-3' => ! $loop->first])>
                @foreach ($items as $item)
                    <li>
                        <x-admin.nav-item :label="$item['label']" :icon="$item['icon']" :route="$item['route'] ?? null" :active="$item['active'] ?? null" />
                    </li>
                @endforeach
            </ul>
        @endforeach
    </nav>

    <div class="flex shrink-0 items-center gap-2 border-t border-white/15 p-3">
        <div class="min-w-0 grow lg:group-data-collapsed/sidebar:hidden">
            <p class="truncate font-medium">{{ auth()->user()->name }}</p>
            <a href="{{ route('home') }}" class="text-sm text-white/75 underline-offset-2 hover:text-white hover:underline">{{ __('View website') }}</a>
        </div>

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" aria-label="{{ __('Log out') }}" title="{{ __('Log out') }}" class="grid size-10 place-items-center text-white/75 hover:text-white">
                <x-ui.icon name="logout" />
            </button>
        </form>
    </div>
</aside>
