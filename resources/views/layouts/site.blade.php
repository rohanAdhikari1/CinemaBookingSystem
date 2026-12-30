<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth motion-reduce:scroll-auto">
    <head>
        @include('partials.head')
    </head>
    <body class="flex min-h-dvh flex-col bg-floor font-admin text-base text-ink antialiased">
        <a href="#content" class="sr-only z-50 bg-lightbox px-4 py-2 text-[#1c1516] focus:not-sr-only focus:fixed focus:top-3 focus:left-3">
            {{ __('Skip to content') }}
        </a>

        <x-site.header />

        <main id="content" class="grow">
            {{ $slot }}
        </main>

        <x-site.footer />
    </body>
</html>
