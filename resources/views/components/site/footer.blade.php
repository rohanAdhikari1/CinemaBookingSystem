<footer class="bg-velvet-deep text-white">
    <div class="mx-auto flex max-w-6xl flex-wrap justify-between gap-x-12 gap-y-6 px-4 py-9 sm:px-6">
        <x-admin.logo class="self-start" />

        @foreach ($cinemas as $cinema)
            <address class="not-italic">
                @if ($cinemas->count() > 1)
                    <p class="font-semibold">{{ $cinema->name }}</p>
                @endif
                <p>{{ collect([$cinema->address, $cinema->city])->filter()->join(', ') }}</p>
                @if ($cinema->phone)
                    <a href="tel:{{ $cinema->phone }}" class="underline underline-offset-2">{{ $cinema->phone }}</a>
                @endif
            </address>
        @endforeach
    </div>
</footer>
