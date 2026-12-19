<div>
    @if($shown)
        <button type="button" wire:click="toggle({{ $saved ? 'false' : 'true' }})" wire:loading.attr="disabled" aria-pressed="{{ $saved ? 'true' : 'false' }}" dusk="save-wish"
                class="inline-flex min-h-[44px] items-center gap-2 rounded-full border px-5 text-sm font-semibold transition active:scale-95 disabled:opacity-60 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss {{ $saved ? 'border-moss/50 bg-moss/10 hover:bg-moss/15' : 'border-ink/20 bg-surface hover:border-ink/40' }}">
            <svg viewBox="0 0 24 24" class="h-4 w-4 shrink-0 {{ $saved ? 'text-moss' : 'text-terra' }}" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="{{ $saved ? 'M5 12.5l4.5 4.5L19 7.5' : 'M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9M10.3 21a1.94 1.94 0 0 0 3.4 0' }}"/>
            </svg>
            {{ $saved ? 'On your wishlist' : $label }}
        </button>
    @endif
</div>
