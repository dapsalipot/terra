@props(['role'])
@php($steps = \App\Support\SignupTour::STEPS[$role])
@php($label = "What {$role}s can do")

{{-- The picked side's features beside the form on wide screens, in one card, one step at a time: the step drawn as a
     website page that takes the card's spare room, then everything the step does. The wire:key has the role in it, so
     picking the other side swaps the whole tour, which then starts at its first step. --}}
<div class="tour-card mt-[clamp(8px,1.4vh,16px)] flex min-h-0 flex-1 flex-col gap-[clamp(8px,1.5vh,16px)] rounded-[28px] bg-canvas px-[clamp(14px,1.5vw,24px)] pb-[clamp(12px,1.9vh,22px)] pt-[clamp(10px,1.6vh,18px)] text-ink shadow-[0_50px_80px_-34px_rgba(0,0,0,.7)]"
     data-tour="panel" wire:key="signup-tour-panel-{{ $role }}" x-data="signupTour({{ count($steps) }})"
     x-on:mouseenter="hold('hovered', true)" x-on:mouseleave="hold('hovered', false)"
     x-on:focusin="hold('focused', true)" x-on:focusout="hold('focused', false)">
    <div class="flex max-w-full items-center gap-1 self-center rounded-full bg-sand p-1">
        <div role="tablist" aria-label="{{ $label }}" class="flex flex-wrap justify-center gap-1"
             x-on:keydown.arrow-right.prevent="go(step + 1)" x-on:keydown.arrow-left.prevent="go(step - 1)"
             x-on:keydown.home.prevent="go(0)" x-on:keydown.end.prevent="go(count - 1)">
            @foreach($steps as $i => $step)
                <button type="button" role="tab" id="tour-tab-{{ $step['key'] }}" dusk="tour-tab-{{ $step['key'] }}" aria-controls="tour-step-{{ $step['key'] }}"
                        aria-selected="{{ $i === 0 ? 'true' : 'false' }}" tabindex="{{ $i === 0 ? 0 : -1 }}"
                        x-bind:aria-selected="step === {{ $i }}" x-bind:tabindex="step === {{ $i }} ? 0 : -1" x-on:click="pick({{ $i }})"
                        class="min-h-[44px] rounded-full px-[clamp(11px,1.4vw,20px)] text-sm font-semibold text-ink/70 hover:text-ink motion-safe:transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-moss aria-selected:bg-surface aria-selected:text-ink aria-selected:shadow-sm">{{ $step['tab'] }}</button>
            @endforeach
        </div>

        {{-- Anything that moves by itself needs a way to stop it that anyone can find, a screen reader user included, so
             it comes before the steps that change. --}}
        <button type="button" dusk="tour-pause" x-show="! still" x-on:click="toggle()" aria-label="Pause the tour"
                x-bind:aria-label="stopped ? 'Play the tour' : 'Pause the tour'" x-bind:title="stopped ? 'Play the tour' : 'Pause the tour'"
                class="grid h-11 w-11 shrink-0 place-items-center rounded-full text-ink hover:bg-surface/70 focus:outline-none focus-visible:ring-2 focus-visible:ring-moss">
            <svg x-show="! stopped" viewBox="0 0 24 24" class="h-4 w-4" fill="currentColor" aria-hidden="true"><path d="M7 5h3.5v14H7zM13.5 5H17v14h-3.5z"/></svg>
            <svg x-show="stopped" x-cloak viewBox="0 0 24 24" class="h-4 w-4" fill="currentColor" aria-hidden="true"><path d="M8 5v14l11-7z"/></svg>
        </button>
    </div>

    <div class="min-h-0 flex-1 overflow-y-auto" data-tour-steps>
        @foreach($steps as $i => $step)
            {{-- A set height, not a least one: with only a least height, Chrome reads the stage's height as nothing and
                 draws the page with no letters. A step too tall for it spills past, and this box's parent scrolls. --}}
            <div role="tabpanel" id="tour-step-{{ $step['key'] }}" aria-labelledby="tour-tab-{{ $step['key'] }}" tabindex="0" dusk="tour-panel-{{ $step['key'] }}"
                 data-tour-step="{{ $step['key'] }}" x-show="step === {{ $i }}" @if($i > 0) x-cloak @endif
                 class="flex h-full flex-col gap-[clamp(6px,1.1vh,12px)] rounded-2xl focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-moss">
                <x-dynamic-component :component="'signup-tour.web.'.$role.'-'.$step['key']" />
                <p class="text-[clamp(1.0625rem,2.3vh,1.3125rem)] font-semibold leading-snug tracking-tight" data-tour-title>{{ $step['title'] }}</p>
                {{-- Wrapped, so that the Premium note keeps its own space rather than the column's gap. --}}
                <x-signup-tour.features :step="$step" :list-class="count($step['features']) > 4 ? 'tour-card-features is-long' : 'tour-card-features'" />
            </div>
        @endforeach
    </div>
</div>
