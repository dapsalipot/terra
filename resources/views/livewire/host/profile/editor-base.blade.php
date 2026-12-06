{{--
    The town the host runs trips from. No selects: the town is found by typing a few letters of it or of its province, and a
    town carries its own province, so there is one thing to pick. Until a town is picked a base typed before the list existed
    keeps showing, as it does on the public page.
--}}
<div x-data="{ finding: {{ $town || $location !== '' ? 'false' : 'true' }} }"
     x-init="$watch('$wire.municipality_id', () => finding = false)" class="space-y-4">
    <div class="mb-1 flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
        <span class="text-sm font-semibold text-ink/70">Your base</span>
        <x-profile.shown-on :on="['page', 'card', 'trip']" />
    </div>

    <div class="flex min-h-[64px] flex-wrap items-center gap-x-3 gap-y-2 rounded-xl border border-ink/12 bg-surface px-4 py-3" dusk="base-now">
        <x-icon.pin class="h-5 w-5 shrink-0 text-moss" />
        <div class="min-w-0 flex-1 basis-40">
            @if($town)
                <p class="truncate font-semibold">{{ $town->name }}</p>
                <p class="truncate text-sm text-ink-soft">{{ $town->provinceLabel() }}</p>
            @elseif($location !== '')
                <p class="truncate font-semibold">{{ $location }}</p>
                <p class="text-sm text-ink-soft">Typed before the list of towns. Find your town to replace it.</p>
            @else
                <p class="font-semibold text-ink/70">Not set yet</p>
                <p class="text-sm text-ink-soft">Joiners like to know who is local.</p>
            @endif
        </div>
        <div class="flex gap-2" x-show="! finding">
            <button type="button" @click="finding = true; $nextTick(() => $refs.search.focus())" dusk="base-change" class="con-btn">{{ $town || $location !== '' ? 'Change' : 'Pick a town' }}</button>
            @if($town)
                <button type="button" wire:click="clearBase" dusk="base-clear" class="con-btn" aria-label="Clear your base">Clear</button>
            @endif
        </div>
    </div>

    <div x-show="finding" x-cloak>
        <label for="base-search" class="mb-2 block text-sm font-semibold text-ink/70">Find your town or province</label>
        <input id="base-search" x-ref="search" wire:model.live.debounce.250ms="baseSearch" type="text" inputmode="search" enterkeyhint="search" autocomplete="off" placeholder="Try “Baguio” or “Benguet”" dusk="base-search" class="field">

        <p class="sr-only" role="status" aria-live="polite">{{ $baseResults->count() }} {{ \Illuminate\Support\Str::plural('town', $baseResults->count()) }} found</p>

        @if($baseResults->isNotEmpty())
            <ul class="mt-2 divide-y divide-ink/8 overflow-hidden rounded-xl border border-ink/12 bg-surface" aria-label="Towns found">
                @foreach($baseResults as $result)
                    <li wire:key="base-{{ $result->id }}">
                        <button type="button" wire:click="pickBase({{ $result->id }})" dusk="base-pick-{{ $result->id }}"
                                class="flex min-h-[48px] w-full items-center justify-between gap-3 px-4 py-2 text-left transition-colors hover:bg-ink/[.04] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-moss/60">
                            <span class="min-w-0 truncate font-semibold">{{ $result->name }}</span>
                            <span class="shrink-0 text-sm text-ink-soft">{{ $result->provinceLabel() }}</span>
                        </button>
                    </li>
                @endforeach
            </ul>
            @if($baseResults->count() === 8)
                <p class="mt-2 text-[13px] text-ink-soft">Keep typing to narrow it down.</p>
            @endif
        @elseif(mb_strlen(trim($baseSearch)) >= 2)
            <p class="mt-2 text-sm text-ink-soft">No town matches “{{ trim($baseSearch) }}”. Try the start of its name.</p>
        @endif
    </div>

    @error('municipality_id')<p class="text-sm text-terra-deep" role="alert">{{ $message }}</p>@enderror
    @error('province')<p class="text-sm text-terra-deep" role="alert">{{ $message }}</p>@enderror
</div>
