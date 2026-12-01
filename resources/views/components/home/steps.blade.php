@props(['role'])
@php($steps = \App\Support\SignupTour::STEPS[$role])
@php($heading = "With a {$role} account")

{{-- What one account does, a step at a time, in the sign-up tour's words: all four side by side from 1024px, and below
     that as tabs, each step with its card from the wide sign-up page. --}}
<div class="mt-9 border-t border-cream/20 pt-8 md:mt-11" data-home-steps="{{ $role }}">
    <h3 class="text-center text-lg font-semibold lg:text-left lg:text-xl">{{ $heading }}</h3>

    <ul class="mt-6 hidden grid-cols-4 divide-x divide-cream/20 lg:grid">
        @foreach($steps as $step)
            <li class="px-5 first:pl-0 last:pr-0" data-home-step="{{ $step['key'] }}">
                <span class="grid h-[42px] w-[42px] place-items-center rounded-xl bg-cream/[.14]" aria-hidden="true">
                    <x-dynamic-component :component="'icon.'.$step['icon']" class="h-[21px] w-[21px]" />
                </span>
                <h4 class="mt-3.5 text-[19px] font-semibold leading-snug tracking-tight">{{ $step['title'] }}</h4>
                <p class="mt-1 text-[13.5px] leading-snug text-cream/80">{{ $step['summary'] }}</p>
                <x-signup-tour.features :step="$step" class="mt-4 text-sm leading-snug" list-class="tour-checks space-y-2.5" />
            </li>
        @endforeach
    </ul>

    {{-- wire:ignore: nothing in here follows Livewire, and a Follow elsewhere on the page re-renders Home, which would
         put the first step back. --}}
    <div class="mt-3 lg:hidden" wire:ignore x-data="stepTabs({{ count($steps) }})">
        <div role="tablist" aria-label="{{ $heading }}" class="grid grid-cols-4 border-b border-cream/20"
             x-on:keydown.arrow-right.prevent="go(step + 1)" x-on:keydown.arrow-left.prevent="go(step - 1)"
             x-on:keydown.home.prevent="go(0)" x-on:keydown.end.prevent="go(count - 1)">
            @foreach($steps as $i => $step)
                <button type="button" role="tab" id="home-tab-{{ $role }}-{{ $step['key'] }}" dusk="home-tab-{{ $step['key'] }}" aria-controls="home-step-{{ $role }}-{{ $step['key'] }}"
                        aria-selected="{{ $i === 0 ? 'true' : 'false' }}" tabindex="{{ $i === 0 ? 0 : -1 }}"
                        x-bind:aria-selected="step === {{ $i }}" x-bind:tabindex="step === {{ $i }} ? 0 : -1" x-on:click="pick({{ $i }})"
                        class="-mb-px min-h-[44px] whitespace-nowrap border-b-[2.5px] border-transparent px-0.5 text-[13.5px] font-semibold text-cream/80 focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-cream aria-selected:border-cream aria-selected:text-cream [@media(max-width:359px)]:text-[13px]">{{ $step['tab'] }}</button>
            @endforeach
        </div>

        @foreach($steps as $i => $step)
            <div role="tabpanel" id="home-step-{{ $role }}-{{ $step['key'] }}" aria-labelledby="home-tab-{{ $role }}-{{ $step['key'] }}" tabindex="0"
                 data-home-panel="{{ $step['key'] }}" dusk="home-panel-{{ $step['key'] }}" x-show="step === {{ $i }}" @if($i > 0) x-cloak @endif
                 class="rounded-2xl pt-5 text-center focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-cream">
                <x-dynamic-component :component="'signup-tour.showcase.'.$role.'-'.$step['key']" />
                <h4 class="mt-4 text-[23px] font-semibold leading-tight tracking-tight">{{ $step['title'] }}</h4>
                <p class="mt-1 text-sm text-cream/80">{{ $step['summary'] }}</p>
                <x-signup-tour.features :step="$step" class="mx-auto mt-4 max-w-md text-left text-sm leading-snug" list-class="tour-checks space-y-2.5" />
            </div>
        @endforeach
    </div>
</div>
