@props(['hall', 'from', 'until'])

{{-- A free stretch of a hall's day. Without a pointer it offers the first free moment. --}}
<a
    href="{{ route('admin.shows.create', ['hall' => $hall->id, 'day' => $from->toDateString(), 'time' => $from->format('H:i')]) }}"
    aria-label="{{ __('Add a show in :hall from :time', ['hall' => $hall->name, 'time' => $from->format('g:i A')]) }}"
    x-data="{
        start: {{ $from->hour * 60 + $from->minute }},
        length: {{ (int) $from->diffInMinutes($until) }},
        at: {{ $from->hour * 60 + $from->minute }},
        follow(event) {
            const box = this.$root.getBoundingClientRect();
            const moment = this.start + ((event.clientX - box.left) / box.width) * this.length;
            this.at = Math.min(Math.max(this.start, Math.floor(moment / 15) * 15), 23 * 60 + 45);
        },
        get clock() { return `${Math.floor(this.at / 60)}:${String(this.at % 60).padStart(2, '0')}` },
        get label() { return `${Math.floor(this.at / 60) % 12 || 12}:${String(this.at % 60).padStart(2, '0')} ${this.at < 720 ? 'AM' : 'PM'}` },
    }"
    x-on:pointermove="follow($event)"
    x-on:pointerleave="at = start"
    x-on:click="follow($event.detail ? $event : { clientX: $root.getBoundingClientRect().left }); $el.search = $el.search.replace(/time=[^&]*/, `time=${encodeURIComponent(clock)}`)"
    {{ $attributes->class('group/slot absolute inset-y-3 hidden place-items-center overflow-hidden border border-transparent text-ink-soft hover:border-dashed hover:border-ink-soft hover:bg-floor hover:text-ink focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ink lg:grid') }}
>
    <span class="flex flex-col items-center leading-5">
        <span aria-hidden="true" class="text-xl">+</span>
        <span x-text="label" class="hidden text-sm font-semibold whitespace-nowrap tabular-nums group-hover/slot:block group-focus-visible/slot:block">{{ $from->format('g:i A') }}</span>
    </span>
</a>
