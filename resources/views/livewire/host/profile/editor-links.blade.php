{{--
    Where else people can find the host. Three rows instead of three empty boxes: a network is a row that says Add until it is set,
    then shows what was added, and only the row being edited has a field in it. The value is kept as typed ("@trailco", "trailco.com"
    or a full address): SocialLinks turns any of them into a link when the page is drawn.
--}}
@php
    $networks = [
        'instagram' => ['Instagram', '@yourhandle', '<rect x="4" y="4" width="16" height="16" rx="4.5"/><circle cx="12" cy="12" r="3.6"/><circle cx="16.9" cy="7.1" r=".7" fill="currentColor" stroke="none"/>'],
        'facebook' => ['Facebook', '@yourpage', '<path d="M14.2 20v-7h2.4l.4-2.9h-2.8V8.3c0-.8.3-1.4 1.5-1.4H17V4.3A19 19 0 0 0 14.8 4C12.6 4 11.2 5.3 11.2 7.7v2.4H8.8V13h2.4v7z"/>'],
        'website' => ['Website', 'example.com', '<circle cx="12" cy="12" r="8.5"/><path d="M3.5 12h17M12 3.5c2.4 2.4 3.4 5.2 3.4 8.5S14.4 18.1 12 20.5C9.6 18.1 8.6 15.3 8.6 12S9.6 5.9 12 3.5z"/>'],
    ];
@endphp

<div>
    <div class="mb-2.5 flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
        <span class="text-sm font-semibold text-ink/70">Your other pages</span>
        <x-profile.shown-on :on="['page']" />
    </div>

    <ul class="space-y-2">
        @foreach($networks as $kind => [$label, $placeholder, $icon])
            <li x-data="{ editing: false }" wire:key="link-{{ $kind }}" dusk="link-{{ $kind }}" class="rounded-xl border border-ink/12 bg-surface px-4 py-2">
                <div class="flex min-h-[48px] items-center gap-3">
                    <span class="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-ink/[.06] text-ink/70">
                        <svg viewBox="0 0 24 24" class="h-[18px] w-[18px]" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $icon !!}</svg>
                    </span>
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-semibold">{{ $label }}</p>
                        <p class="truncate text-sm text-ink-soft" x-text="$wire.links.{{ $kind }} || 'Not added'">{{ $links[$kind] ?: 'Not added' }}</p>
                    </div>
                    <button type="button" x-show="! editing" @click="editing = true; $nextTick(() => $refs.input.focus())" class="con-btn"
                            x-text="$wire.links.{{ $kind }} ? 'Edit' : 'Add'" dusk="link-edit-{{ $kind }}">{{ $links[$kind] ? 'Edit' : 'Add' }}</button>
                    <button type="button" x-show="! editing && $wire.links.{{ $kind }}" @click="$wire.$set('links.{{ $kind }}', '', false)" class="con-btn" aria-label="Remove {{ $label }}" dusk="link-remove-{{ $kind }}" x-cloak>Remove</button>
                </div>
                <div x-show="editing" x-cloak class="flex gap-2 pb-1.5 pt-1">
                    <input x-ref="input" wire:model.blur="links.{{ $kind }}" @keydown.enter.prevent="editing = false" type="text" maxlength="120" placeholder="{{ $placeholder }}" aria-label="{{ $label }}" dusk="link-input-{{ $kind }}" class="field min-w-0 flex-1">
                    <button type="button" @click="editing = false" class="con-btn">Done</button>
                </div>
                @error('links.'.$kind)<p class="pb-1 text-sm text-terra-deep">{{ $message }}</p>@enderror
            </li>
        @endforeach
    </ul>
</div>
