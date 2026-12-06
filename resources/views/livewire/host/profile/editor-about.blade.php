{{-- The bio: a few sentences in the host's own words. --}}
<label class="block">
    <span class="mb-2 flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
        <span class="text-sm font-semibold text-ink/70">Bio</span>
        <x-profile.shown-on :on="['page', 'card']" />
    </span>
    <textarea wire:model.live="bio" rows="5" maxlength="600" placeholder="Who you are and the kind of trips you run." dusk="bio" class="field"></textarea>
    <span class="mt-1.5 flex justify-between gap-4 text-[13px] text-ink-soft">
        <span>Two or three sentences on who you are and how you run trips.</span>
        <span class="shrink-0 tabular-nums">{{ mb_strlen($bio) }}/600</span>
    </span>
    @error('bio')<p class="mt-1.5 text-sm text-terra-deep">{{ $message }}</p>@enderror
</label>
