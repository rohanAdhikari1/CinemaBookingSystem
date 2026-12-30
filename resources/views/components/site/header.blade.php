<header class="bg-velvet-deep text-white">
    <div class="mx-auto flex h-16 max-w-6xl items-center gap-x-1 px-4 sm:gap-x-3 sm:px-6">
        <a href="{{ route('home') }}" class="mr-auto min-w-0 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-white">
            <x-admin.logo class="block" />
        </a>

        <nav aria-label="{{ __('Main') }}" class="flex shrink-0 items-center font-medium">
            <a href="{{ route('home') }}#times" class="flex h-11 items-center px-2.5 underline-offset-4 hover:underline max-sm:hidden">{{ __('Show times') }}</a>
            <a href="{{ route('home') }}#coming-soon" class="flex h-11 items-center px-2.5 underline-offset-4 hover:underline max-sm:hidden">{{ __('Coming soon') }}</a>

            @can('access-admin')
                <a href="{{ route('admin.dashboard') }}" class="flex h-11 items-center px-2.5 underline-offset-4 hover:underline">{{ __('Admin') }}</a>
            @endcan

            @auth
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="h-11 px-2.5 underline-offset-4 hover:underline">{{ __('Log out') }}</button>
                </form>
            @else
                <a href="{{ route('login') }}" class="flex h-11 items-center px-2.5 underline-offset-4 hover:underline">{{ __('Log in') }}</a>
            @endauth
        </nav>
    </div>
</header>
