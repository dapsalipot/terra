@props(['role'])
@php($steps = \App\Support\SignupTour::STEPS[$role])
@php($label = "What {$role}s can do")
@php($tints = ['bg-pine', 'bg-terra', 'bg-moss', 'bg-amber'])

{{-- The same tour under the choice, where the photo column is not shown: one line, which opens a row a step, all closed,
     one open at a time. The line and each row are the browser's own disclosures; the rows' shared name lets the browser
     close the others. Keyed by role like the side panel, so the other side starts closed. wire:ignore.self on each: a
     Livewire redraw, as after a rejected sign-up, would strip `open`, which the server's HTML never has. --}}
<details class="group/tour mt-2 lg:hidden" data-tour-bar dusk="tour-bar" wire:key="signup-tour-rows-{{ $role }}" wire:ignore.self>
    <summary class="flex min-h-[48px] cursor-pointer list-none items-center gap-3 rounded-2xl border border-ink/10 bg-surface px-3 py-1.5 focus:outline-none focus-visible:ring-2 focus-visible:ring-moss [&::-webkit-details-marker]:hidden">
        <span class="flex shrink-0" aria-hidden="true">
            @foreach($steps as $i => $step)
                <span class="grid h-7 w-7 place-items-center rounded-full border-2 border-surface text-cream {{ $tints[$i % 4] }} {{ $i ? '-ml-2.5' : '' }}">
                    <x-dynamic-component :component="'icon.'.$step['icon']" class="h-3.5 w-3.5" />
                </span>
            @endforeach
        </span>
        <span class="min-w-0 flex-1 text-sm font-semibold">What {{ $role }}s get</span>
        <svg viewBox="0 0 24 24" class="h-4 w-4 shrink-0 text-ink/50 group-open/tour:rotate-180 motion-safe:transition-transform" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M6 9l6 6 6-6"/>
        </svg>
    </summary>
    <div class="mt-2 divide-y divide-ink/10 overflow-hidden rounded-2xl border border-ink/10 bg-surface" data-tour="rows" dusk="tour-rows"
         role="group" aria-label="{{ $label }}" x-data="signupRows">
        @foreach($steps as $i => $step)
            <details class="group" name="signup-tour-{{ $role }}" data-tour-step="{{ $step['key'] }}" dusk="tour-row-{{ $step['key'] }}" wire:ignore.self x-on:toggle="opened($el)">
                <summary x-on:click="tap($el.parentElement)" class="flex min-h-[58px] cursor-pointer list-none items-center gap-3 px-3.5 py-2 focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-moss [&::-webkit-details-marker]:hidden">
                    <span class="grid h-[38px] w-[38px] shrink-0 place-items-center rounded-xl text-cream {{ $tints[$i % 4] }}" aria-hidden="true">
                        <x-dynamic-component :component="'icon.'.$step['icon']" class="h-5 w-5" />
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block text-[15px] font-semibold leading-snug" data-tour-title>{{ $step['title'] }}</span>
                        <span class="block text-[12.5px] leading-snug text-ink/65" data-tour-summary>{{ $step['summary'] }}</span>
                    </span>
                    <svg viewBox="0 0 24 24" class="h-4 w-4 shrink-0 text-ink/50 group-open:rotate-180 motion-safe:transition-transform" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M6 9l6 6 6-6"/>
                    </svg>
                </summary>
                <div class="px-3.5 pb-3.5 pt-1">
                    <div class="text-[11px]">
                        <x-dynamic-component :component="'signup-tour.screens.'.$role.'-'.$step['key']" />
                    </div>
                    <x-signup-tour.features :step="$step" class="mt-3 text-[13px] leading-snug text-ink/75" />
                </div>
            </details>
        @endforeach
    </div>
</details>
