{{-- How the host's trips feel: up to four tags from a fixed list, so hosts can be compared and joiners can filter on them. --}}
<fieldset>
    <legend class="mb-2.5 flex w-full flex-wrap items-center justify-between gap-x-4 gap-y-1">
        <span class="text-sm font-semibold text-ink/70">Pick up to {{ $maxVibes }} <span class="font-normal text-ink-soft">· {{ count($vibes) }} picked</span></span>
        <x-profile.shown-on :on="['page', 'card', 'trip']" />
    </legend>
    <div class="flex flex-wrap gap-2">
        @foreach($vibeCatalog as $key => $label)
            @php($on = in_array($key, $vibes, true))
            <label class="cursor-pointer">
                <input type="checkbox" wire:model.live="vibes" value="{{ $key }}" dusk="vibe-{{ $key }}" class="peer sr-only" @disabled(! $on && count($vibes) >= $maxVibes)>
                <span class="inline-flex min-h-[44px] items-center rounded-full border border-ink/15 px-4 text-sm font-semibold transition hover:border-ink/30 peer-checked:border-pine peer-checked:bg-pine peer-checked:text-cream peer-focus-visible:ring-2 peer-focus-visible:ring-moss peer-focus-visible:ring-offset-2 peer-disabled:cursor-not-allowed peer-disabled:opacity-40">{{ $label }}</span>
            </label>
        @endforeach
    </div>
    @if(count($vibes) >= $maxVibes)
        <p class="mt-2.5 text-[13px] text-ink-soft">That is the most. Untick one to pick another.</p>
    @endif
    @error('vibes')<p class="mt-2 text-sm text-terra-deep">{{ $message }}</p>@enderror
    @error('vibes.*')<p class="mt-2 text-sm text-terra-deep">{{ $message }}</p>@enderror
</fieldset>
