{{-- Display name and the address of the page: what a joiner reads first and what they type to find you. --}}
<div class="space-y-6">
    <label class="block">
        <span class="mb-2 flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
            <span class="text-sm font-semibold text-ink/70">Display name</span>
            <x-profile.shown-on :on="['page', 'card', 'trip']" />
        </span>
        <input wire:model.live="name" type="text" autocomplete="name" dusk="name" class="field">
        @error('name')<p class="mt-1.5 text-sm text-terra-deep">{{ $message }}</p>@enderror
    </label>

    <label class="block">
        <span class="mb-2 flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
            <span class="text-sm font-semibold text-ink/70">Handle</span>
            <x-profile.shown-on :on="['page', 'card']" />
        </span>
        <div class="flex items-center rounded-xl border border-ink/15 bg-surface focus-within:border-moss focus-within:ring-1 focus-within:ring-moss">
            <span class="pl-4 text-ink/65" aria-hidden="true">&commat;</span>
            <input wire:model.live.debounce.400ms="handle" type="text" autocapitalize="none" autocomplete="username" dusk="handle" class="min-w-0 flex-1 border-0 bg-transparent px-1.5 py-3 text-base focus:ring-0">
        </div>
        @error('handle')
            <p class="mt-1.5 text-sm text-terra-deep">{{ $message }}</p>
        @elseif($handle !== '' && $handle !== (string) $user->handle)
            <p class="mt-1.5 flex items-center gap-1.5 text-sm font-semibold text-pine">
                <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.6l4.6 4.6L19 7.4"/></svg>
                Free to use
            </p>
        @endif
        <p class="mt-1.5 text-[13px] text-ink-soft">Your page lives at <span class="font-semibold text-ink/80">joinr.ph/&commat;{{ $handle ?: 'your-handle' }}</span></p>
    </label>
</div>
