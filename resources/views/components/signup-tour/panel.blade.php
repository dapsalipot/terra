@props(['role'])
@php($steps = \App\Support\SignupTour::STEPS[$role])
@php($label = "What {$role}s can do")

{{-- The picked side's features beside the form on wide screens, one step at a time. The wire:key has the role in it, so
     picking the other side swaps the whole tour, which then starts at its first step. --}}
<div class="mt-4 flex min-h-0 flex-1 flex-col" data-tour="panel" wire:key="signup-tour-panel-{{ $role }}" x-data="signupTour({{ count($steps) }})"
     x-on:mouseenter="hold('hovered', true)" x-on:mouseleave="hold('hovered', false)"
     x-on:focusin="hold('focused', true)" x-on:focusout="hold('focused', false)">
    <div class="flex items-start gap-2">
        <div role="tablist" aria-label="{{ $label }}" class="flex flex-wrap gap-2"
             x-on:keydown.arrow-right.prevent="go(step + 1)" x-on:keydown.arrow-left.prevent="go(step - 1)"
             x-on:keydown.home.prevent="go(0)" x-on:keydown.end.prevent="go(count - 1)">
            @foreach($steps as $i => $step)
                <button type="button" role="tab" id="tour-tab-{{ $step['key'] }}" dusk="tour-tab-{{ $step['key'] }}" aria-controls="tour-step-{{ $step['key'] }}"
                        aria-selected="{{ $i === 0 ? 'true' : 'false' }}" tabindex="{{ $i === 0 ? 0 : -1 }}"
                        x-bind:aria-selected="step === {{ $i }}" x-bind:tabindex="step === {{ $i }} ? 0 : -1" x-on:click="pick({{ $i }})"
                        class="min-h-[44px] rounded-full border border-cream/30 px-4 text-sm font-semibold text-cream hover:border-cream/70 motion-safe:transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-cream aria-selected:border-cream aria-selected:bg-cream aria-selected:text-ink">{{ $step['tab'] }}</button>
            @endforeach
        </div>

        {{-- Anything that moves by itself needs a way to stop it that anyone can find, a screen reader user included, so
             it comes before the steps that change. --}}
        <button type="button" dusk="tour-pause" x-show="! still" x-on:click="toggle()" aria-label="Pause the tour"
                x-bind:aria-label="stopped ? 'Play the tour' : 'Pause the tour'" x-bind:title="stopped ? 'Play the tour' : 'Pause the tour'"
                class="grid h-11 w-11 shrink-0 place-items-center rounded-full border border-cream/30 text-cream hover:border-cream/70 focus:outline-none focus-visible:ring-2 focus-visible:ring-cream">
            <svg x-show="! stopped" viewBox="0 0 24 24" class="h-4 w-4" fill="currentColor" aria-hidden="true"><path d="M7 5h3.5v14H7zM13.5 5H17v14h-3.5z"/></svg>
            <svg x-show="stopped" x-cloak viewBox="0 0 24 24" class="h-4 w-4" fill="currentColor" aria-hidden="true"><path d="M8 5v14l11-7z"/></svg>
        </button>
    </div>

    <div class="mt-4 min-h-0 flex-1 overflow-y-auto" data-tour-steps>
        @foreach($steps as $i => $step)
            <div role="tabpanel" id="tour-step-{{ $step['key'] }}" aria-labelledby="tour-tab-{{ $step['key'] }}" tabindex="0" dusk="tour-panel-{{ $step['key'] }}"
                 data-tour-step="{{ $step['key'] }}" x-show="step === {{ $i }}" @if($i > 0) x-cloak @endif
                 class="rounded-2xl p-1 text-cream focus:outline-none focus-visible:ring-2 focus-visible:ring-cream">
                <p class="text-lg font-semibold" data-tour-title>{{ $step['title'] }}</p>
                <div class="mt-3 flex items-start gap-4 xl:gap-6">
                    {{-- The drawing grows with the screen; its sizes follow this font size. --}}
                    <div class="w-[45%] max-w-[17rem] shrink-0 text-[12px] xl:text-[13px] [@media(min-width:1280px)_and_(min-height:850px)]:text-[14px]">
                        <x-dynamic-component :component="'signup-tour.screens.'.$role.'-'.$step['key']" />
                    </div>
                    <x-signup-tour.features :step="$step" class="min-w-0 max-w-md flex-1 text-sm leading-snug" />
                </div>
            </div>
        @endforeach
    </div>
</div>
