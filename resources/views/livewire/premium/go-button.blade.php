<div>
    @php($look = 'inline-flex min-h-[44px] items-center rounded-full bg-terra px-6 text-sm font-semibold text-cream transition hover:bg-terra-deep active:scale-[.98]')

    @if(! $premium)
        @if(! $address)
            <button type="button" disabled dusk="go-premium"
                    class="inline-flex min-h-[44px] cursor-default items-center rounded-full border border-ink/15 px-5 text-sm font-semibold text-ink/65">Premium is not open yet</button>
        @elseif(! $mailto)
            <button type="button" wire:click="signUpFirst" dusk="go-premium" class="{{ $look }}">Go Premium</button>
        @else
            {{-- Not wire:click, which would hold the link back: the tap is noted while the mail app opens. --}}
            <a href="{{ $mailto }}" x-on:click="$wire.tapped()" dusk="go-premium" class="{{ $look }}">Go Premium</a>
            <p class="mt-1.5 text-xs text-ink/65">Premium is arranged by email. If no email app opens, write to <span class="break-all font-semibold text-ink">{{ $address }}</span>.</p>
        @endif
    @endif
</div>
