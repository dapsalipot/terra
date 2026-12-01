@props(['role', 'line'])
@php($steps = \App\Support\SignupTour::STEPS[$role])
@php($label = "What {$role}s can do")
@php($tints = ['bg-pine', 'bg-terra', 'bg-moss', 'bg-amber'])

{{-- Sign-up's first screen below 1024px: the features, one step at a time, and Register Now, which scrolls down to the
     form. Wide screens show the tour in the photo column instead. The stage is keyed by role, so the other side starts at
     its first step. Livewire leaves its insides alone (wire:ignore): they never change while the role stays, and a redraw,
     as after a rejected sign-up, would undo what Alpine has shown. --}}
<section data-signup-intro dusk="signup-intro" class="signup-intro mx-auto flex w-full max-w-md flex-col px-4 pt-2.5 lg:hidden">
    <a href="{{ route('home') }}" class="inline-flex self-center"><x-wordmark size="sm" /></a>
    <p class="mt-1.5 text-center text-[32px] font-semibold leading-[38px] tracking-tight [@media(max-height:720px)]:mt-0.5 [@media(max-height:720px)]:text-[26px] [@media(max-height:720px)]:leading-[31px]">Join ka na</p>
    <p class="text-center text-[13.5px] leading-[19px] text-ink/65">{{ $line }}</p>
    <fieldset class="mt-1.5 [@media(max-height:720px)]:mt-0.5">
        <legend class="sr-only">I'm signing up as a</legend>
        <x-signup-tour.role-switch name="intro-role" :about="false" />
    </fieldset>

    <div data-signup-stage wire:key="signup-intro-{{ $role }}" wire:ignore x-data="signupIntro({{ count($steps) }})"
         class="mt-3.5 flex flex-1 flex-col [@media(max-height:720px)]:mt-2">
        <div role="tablist" aria-label="{{ $label }}" class="grid grid-cols-4 gap-1.5"
             x-on:keydown.arrow-right.prevent="go(step + 1)" x-on:keydown.arrow-left.prevent="go(step - 1)"
             x-on:keydown.home.prevent="go(0)" x-on:keydown.end.prevent="go(count - 1)">
            @foreach($steps as $i => $step)
                <button type="button" role="tab" id="intro-tab-{{ $step['key'] }}" dusk="intro-tab-{{ $step['key'] }}" aria-controls="intro-step-{{ $step['key'] }}"
                        aria-selected="{{ $i === 0 ? 'true' : 'false' }}" tabindex="{{ $i === 0 ? 0 : -1 }}"
                        x-bind:aria-selected="step === {{ $i }}" x-bind:tabindex="step === {{ $i }} ? 0 : -1" x-on:click="pick({{ $i }})"
                        class="group flex min-h-[44px] flex-col items-center gap-1 rounded-2xl border border-transparent px-0.5 pb-1.5 pt-[7px] text-xs font-semibold text-ink/65 focus:outline-none focus-visible:ring-2 focus-visible:ring-moss aria-selected:border-pine aria-selected:bg-surface aria-selected:text-ink [@media(max-height:720px)]:gap-0.5 [@media(max-height:720px)]:py-1">
                    <span class="grid h-[34px] w-[34px] place-items-center rounded-[11px] text-cream opacity-60 saturate-[.35] group-aria-selected:opacity-100 group-aria-selected:saturate-100 [@media(max-height:720px)]:h-7 [@media(max-height:720px)]:w-7 [@media(max-height:720px)]:rounded-[9px] {{ $tints[$i % 4] }}" aria-hidden="true">
                        <x-dynamic-component :component="'icon.'.$step['icon']" class="h-[18px] w-[18px] [@media(max-height:720px)]:h-[15px] [@media(max-height:720px)]:w-[15px]" />
                    </span>
                    {{ $step['tab'] }}
                </button>
            @endforeach
        </div>

        {{-- One card a step. Its button's hit area covers the whole card, so a tap anywhere opens the step; the map's
             credit link sits above it, so it can still be followed. --}}
        <div data-tour="cards" class="mt-2.5 flex flex-1 flex-col [@media(max-height:720px)]:mt-1.5">
            @foreach($steps as $i => $step)
                <div role="tabpanel" id="intro-step-{{ $step['key'] }}" aria-labelledby="intro-tab-{{ $step['key'] }}" data-tour-step="{{ $step['key'] }}" dusk="intro-card-{{ $step['key'] }}"
                     x-show="step === {{ $i }}" @if($i > 0) x-cloak @endif
                     class="relative flex flex-1 flex-col items-center justify-center rounded-3xl border border-ink/10 bg-surface px-3.5 py-3 text-center [&_figcaption_a]:relative [&_figcaption_a]:z-10 [@media(max-height:720px)]:px-3 [@media(max-height:720px)]:py-2">
                    <div class="signup-intro-drawing w-full max-w-[19.25rem] text-left">
                        <x-dynamic-component :component="'signup-tour.screens.'.$role.'-'.$step['key']" />
                    </div>
                    <p class="mt-3 text-[21px] font-semibold leading-[26px] tracking-tight [@media(max-height:720px)]:mt-2 [@media(max-height:720px)]:text-lg [@media(max-height:720px)]:leading-[22px]" data-tour-title>{{ $step['title'] }}</p>
                    <p class="mt-0.5 text-sm leading-[19px] text-ink/65 [@media(max-height:720px)]:text-[13px] [@media(max-height:720px)]:leading-[17px]" data-tour-summary>{{ $step['summary'] }}</p>
                    <button type="button" dusk="intro-more-{{ $step['key'] }}" aria-haspopup="dialog"
                            class="mt-2.5 inline-flex min-h-[44px] items-center gap-1.5 rounded-full border border-ink/20 px-4 text-sm font-semibold after:absolute after:inset-0 after:rounded-3xl focus:outline-none focus-visible:ring-2 focus-visible:ring-moss [@media(max-height:720px)]:mt-1.5">
                        See all features<span class="sr-only"> of {{ $step['title'] }}</span>
                        <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 15l6-6 6 6"/></svg>
                    </button>
                </div>
            @endforeach
        </div>

        <div class="flex justify-center gap-1.5 pt-2.5 [@media(max-height:720px)]:pt-1.5" aria-hidden="true">
            @foreach($steps as $i => $step)
                <span class="h-[7px] rounded-full" x-bind:class="step === {{ $i }} ? 'w-5 bg-ink/75' : 'w-[7px] bg-ink/20'"></span>
            @endforeach
        </div>

        <div class="sticky bottom-0 z-10 bg-gradient-to-t from-canvas from-80% to-canvas/0 py-3 [@media(max-height:720px)]:py-2">
            <a href="#signup-form" dusk="register-now" x-on:click.prevent="toForm()"
               class="flex min-h-[52px] items-center justify-center gap-2 rounded-full bg-terra px-6 font-semibold text-cream hover:bg-terra-deep focus:outline-none focus-visible:ring-2 focus-visible:ring-moss focus-visible:ring-offset-2">
                Register Now
                <svg viewBox="0 0 24 24" class="h-[18px] w-[18px]" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14M5 12l7 7 7-7"/></svg>
            </a>
            <p class="mt-2 text-center text-[13.5px] text-ink/65 [@media(max-height:720px)]:mt-1.5">
                Already have an account?
                <a href="{{ route('login') }}" wire:navigate class="rounded font-semibold text-ink underline underline-offset-4 focus:outline-none focus-visible:ring-2 focus-visible:ring-moss">Log in</a>
            </p>
        </div>
    </div>
</section>
