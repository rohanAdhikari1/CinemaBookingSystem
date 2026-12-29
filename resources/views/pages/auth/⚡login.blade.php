<?php

use App\Models\Movie;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Validate;
use Livewire\Component;

new #[Layout('layouts::auth')] #[Title('Log in')] class extends Component
{
    private const MAX_ATTEMPTS = 5;

    #[Validate('required|string|email|max:255')]
    public string $email = '';

    #[Validate('required|string|max:255')]
    public string $password = '';

    public bool $remember = false;

    public function login(): void
    {
        $this->validate();

        $throttleKey = Str::lower($this->email).'|'.request()->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_ATTEMPTS)) {
            throw ValidationException::withMessages([
                'email' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($throttleKey)]),
            ]);
        }

        if (! Auth::attempt(['email' => Str::lower($this->email), 'password' => $this->password], $this->remember)) {
            RateLimiter::hit($throttleKey);
            $this->reset('password');

            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        RateLimiter::clear($throttleKey);
        session()->regenerate();

        $this->redirectIntended(
            Auth::user()->can('access-admin') ? route('admin.dashboard') : route('home'),
        );
    }

    /**
     * Titles for the marquee board.
     *
     * @return Collection<int, string>
     */
    #[Computed]
    public function nowShowing(): Collection
    {
        return Movie::query()->nowShowing()->latest('release_date')->limit(4)->pluck('title');
    }
};
?>

<main class="grid min-h-dvh lg:grid-cols-[1.35fr_1fr]">
    <section aria-label="{{ __('Now showing') }}" class="curtain grid place-items-center px-5 py-8 sm:px-10">
        <div class="w-full max-w-xl border-[6px] border-[#2a2223] bg-lightbox text-center font-sign text-[#1c1516] uppercase shadow-[0_0_70px_rgb(255_236_170/0.28)] sm:border-8">
            <p class="border-b-2 border-[#2a2223]/25 pt-2.5 pb-1 text-2xl leading-8 font-bold tracking-wider text-[#a3131f] sm:text-3xl">
                {{ $this->nowShowing->isEmpty() ? __('Welcome') : __('Now showing') }}
            </p>

            @forelse ($this->nowShowing as $title)
                <p wire:key="marquee-{{ $loop->index }}" class="truncate border-b-2 border-[#2a2223]/25 px-4 pt-2 text-3xl leading-10 font-bold tracking-wide last:border-b-0 sm:text-5xl sm:leading-14">{{ $title }}</p>
            @empty
                <p class="truncate px-4 pt-2 text-3xl leading-10 font-bold tracking-wide sm:text-5xl sm:leading-14">{{ config('app.name') }}</p>
            @endforelse
        </div>
    </section>

    <section class="grid place-items-center px-5 py-10 sm:px-10 max-lg:items-start">
        <div class="w-full max-w-sm">
            <h1 class="font-sign text-4xl leading-none font-semibold">{{ __('Log in') }}</h1>

            <form wire:submit="login" class="mt-6 flex flex-col gap-5">
                <x-ui.input wire:model="email" name="email" type="email" :label="__('Email')" autocomplete="username" required autofocus />

                <x-ui.input wire:model="password" name="password" type="password" :label="__('Password')" autocomplete="current-password" required />

                <label class="flex items-center gap-2.5">
                    <input wire:model="remember" type="checkbox" class="size-4.5 accent-velvet">
                    {{ __('Keep me logged in') }}
                </label>

                <x-ui.button type="submit" class="w-full" wire:loading.attr="disabled" wire:target="login">
                    <span wire:loading.remove wire:target="login">{{ __('Log in') }}</span>
                    <span wire:loading wire:target="login">{{ __('Logging in…') }}</span>
                </x-ui.button>
            </form>
        </div>
    </section>
</main>
