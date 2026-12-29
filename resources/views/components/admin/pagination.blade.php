@if ($paginator->hasPages())
    <nav aria-label="{{ __('Pages') }}" class="flex items-center justify-between gap-4">
        <x-ui.button variant="secondary" wire:click="previousPage" :disabled="$paginator->onFirstPage()">{{ __('Previous') }}</x-ui.button>
        <p class="tabular-nums">{{ __('Page :page of :pages', ['page' => $paginator->currentPage(), 'pages' => $paginator->lastPage()]) }}</p>
        <x-ui.button variant="secondary" wire:click="nextPage" :disabled="! $paginator->hasMorePages()">{{ __('Next') }}</x-ui.button>
    </nav>
@endif
