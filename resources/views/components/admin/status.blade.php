@if (session('status'))
    <p role="status" class="border-l-4 border-ink bg-lightbox px-4 py-2.5 font-medium text-[#1c1516]">{{ session('status') }}</p>
@endif
