@props(['role'])
@php($steps = \App\Support\SignupTour::STEPS[$role])
@php($label = "What {$role}s can do")

{{-- The same tour under the choice, where the photo column is not shown: one card at a time, swiped sideways. Keyed by
     role like the side panel, so the other side starts at its own first card. --}}
<div class="mt-4 lg:hidden" data-tour="strip" wire:key="signup-tour-strip-{{ $role }}">
    <div class="-mx-6 flex snap-x snap-mandatory gap-3 overflow-x-auto scroll-px-6 px-6 pb-1 focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-moss"
         tabindex="0" role="region" aria-label="{{ $label }}" dusk="tour-strip">
        @foreach($steps as $i => $step)
            <section class="w-[85%] shrink-0 snap-start snap-always rounded-2xl border border-ink/10 bg-surface p-4" data-tour-step="{{ $step['key'] }}" data-index="{{ $i }}" dusk="tour-card-{{ $step['key'] }}">
                <h2 class="text-sm font-semibold" data-tour-title>{{ $step['title'] }}</h2>
                <div class="mt-2 text-[11px]">
                    <x-dynamic-component :component="'signup-tour.screens.'.$role.'-'.$step['key']" />
                </div>
                <x-signup-tour.features :step="$step" class="mt-3 text-[13px] leading-snug text-ink/75" />
            </section>
        @endforeach
    </div>
</div>
