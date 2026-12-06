{{-- The tagline: one line in the host's own words, shown big under their name. --}}
<label class="block">
    <span class="mb-2 flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
        <span class="text-sm font-semibold text-ink/70">Tagline</span>
        <x-profile.shown-on :on="['page', 'card', 'trip']" />
    </span>
    <input wire:model.live="tagline" type="text" maxlength="80" placeholder="Sunrise treks &amp; island escapes" dusk="tagline" class="field">
    <span class="mt-1.5 flex justify-between gap-4 text-[13px] text-ink-soft">
        <span>One line, shown big. What a joiner gets with you that they would not get elsewhere.</span>
        <span class="shrink-0 tabular-nums">{{ mb_strlen($tagline) }}/80</span>
    </span>
    @error('tagline')<p class="mt-1.5 text-sm text-terra-deep">{{ $message }}</p>@enderror
</label>
