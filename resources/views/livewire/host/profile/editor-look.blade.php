{{--
    The colour and the pattern behind the page. Both are tapped, never typed, and the copy of the page above them changes as each is
    picked. (The cover photo is changed on the copy itself, with a button on the cover.)
--}}
<div class="space-y-7">
    <div>
        <div class="mb-2.5 flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
            <span class="text-sm font-semibold text-ink/70">Colour <span class="font-normal text-ink-soft">· {{ $palette[$accent]['label'] ?? '' }}</span></span>
            <x-profile.shown-on :on="['page', 'card', 'trip']" />
        </div>
        <div class="flex flex-wrap gap-1.5" role="group" aria-label="Colour">
            @foreach($palette as $key => $meta)
                <button type="button" wire:click="$set('accent', '{{ $key }}')" aria-label="{{ $meta['label'] }}" title="{{ $meta['label'] }}" aria-pressed="{{ $accent === $key ? 'true' : 'false' }}" dusk="accent-{{ $key }}"
                        class="grid h-11 w-11 place-items-center rounded-full focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss focus-visible:ring-offset-2">
                    <span class="grid h-9 w-9 place-items-center rounded-full ring-1 ring-black/10 transition {{ $accent === $key ? 'ring-2 ring-offset-2 ring-ink' : '' }}" style="background: {{ $meta['hex'] }}">
                        @if($accent === $key)
                            <svg viewBox="0 0 24 24" class="h-4 w-4 text-white" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.6l4.6 4.6L19 7.4"/></svg>
                        @endif
                    </span>
                </button>
            @endforeach
        </div>
        @error('accent')<p class="mt-2 text-sm text-terra-deep">{{ $message }}</p>@enderror
    </div>

    <div>
        <div class="mb-2.5 flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
            <span class="text-sm font-semibold text-ink/70">Pattern behind your page <span class="font-normal text-ink-soft">· {{ $backdrops[$backdrop] ?? '' }}</span></span>
            <x-profile.shown-on :on="['page']" />
        </div>
        <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-4" role="group" aria-label="Pattern behind your page">
            @foreach($backdrops as $key => $label)
                <button type="button" wire:click="$set('backdrop', '{{ $key }}')" aria-pressed="{{ $backdrop === $key ? 'true' : 'false' }}" dusk="backdrop-{{ $key }}"
                        class="overflow-hidden rounded-xl border text-left transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss focus-visible:ring-offset-2 {{ $backdrop === $key ? 'border-ink/40 ring-2 ring-ink/10' : 'border-ink/15 hover:border-ink/30' }}">
                    <span class="backdrop backdrop-{{ $key }} block h-14" style="--accent: {{ $palette[$accent]['hex'] ?? '#5E6B44' }}; background: {{ $palette[$accent]['soft'] ?? '#EDF0E6' }}" aria-hidden="true"></span>
                    <span class="block px-3 py-2 text-xs font-semibold">{{ $label }}</span>
                </button>
            @endforeach
        </div>
        @error('backdrop')<p class="mt-2 text-sm text-terra-deep">{{ $message }}</p>@enderror
    </div>
</div>
