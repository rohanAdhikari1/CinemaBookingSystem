<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body
        x-data="{ menuOpen: false, collapsed: $persist(false).as('admin-sidebar-collapsed') }"
        x-on:keydown.escape.window="menuOpen = false"
        class="bg-floor font-admin text-base text-ink antialiased"
    >
        <a href="#content" class="sr-only z-50 bg-lightbox px-4 py-2 text-[#1c1516] focus:not-sr-only focus:fixed focus:top-3 focus:left-3">
            {{ __('Skip to content') }}
        </a>

        <div class="flex min-h-dvh max-lg:flex-col">
            <header class="sticky top-0 z-20 flex h-14 shrink-0 items-center gap-2 bg-velvet-deep px-2 text-white lg:hidden">
                <button
                    type="button"
                    x-on:click="menuOpen = true"
                    x-bind:aria-expanded="menuOpen"
                    aria-controls="admin-sidebar"
                    aria-label="{{ __('Open menu') }}"
                    class="grid size-11 place-items-center"
                >
                    <x-ui.icon name="menu" class="size-6" />
                </button>
                <x-admin.logo />
            </header>

            <x-admin.sidebar />

            <main id="content" class="min-w-0 grow px-4 py-5 sm:px-6 lg:px-9 lg:py-7">
                {{ $slot }}
            </main>
        </div>
    </body>
</html>
