@props(['role', 'line'])
@php($steps = \App\Support\SignupTour::STEPS[$role])
@php($label = "What {$role}s can do")
@php($tints = ['bg-pine', 'bg-terra', 'bg-moss', 'bg-amber'])

{{-- Sign-up's first screen below 1024px, on the home page's photo under the wide tour's flat shade: the features, one
     step at a time with the wide tour's card, and Register Now, which scrolls down to the form. Wide screens show the
     tour in the photo column instead. The stage is keyed by role, so the other side starts at its first step.
     It is a grid, so that its height, only a least one, counts as a real height below. In a flex column Chrome reads the
     card's stage as 0 tall for its container units, and the card's letters come out at 0px. --}}
<section data-signup-intro dusk="signup-intro" data-over-photo class="signup-intro relative isolate grid w-full grid-cols-1 grid-rows-[auto_1fr] text-cream lg:hidden">
    <img src="{{ asset('images/stock/pulag-climb.jpg') }}" alt="" class="absolute inset-0 -z-20 h-full w-full object-cover object-[48%_65%]">
    {{-- Flat, so the words read against any part of the photo: SignupTourFlowTest holds it to that. --}}
    <div class="absolute inset-0 -z-10 bg-ink/75" aria-hidden="true" data-photo-veil></div>

    <div class="mx-auto flex w-full max-w-md flex-col px-4 pt-2.5">
        <a href="{{ route('home') }}" class="inline-flex self-center"><x-wordmark tone="dark" size="sm" /></a>
        <p class="mt-1.5 text-center text-[13.5px] leading-[19px] text-cream/85 [@media(max-height:720px)]:mt-0.5">{{ $line }}</p>
        <fieldset class="mt-1.5 [@media(max-height:720px)]:mt-0.5">
            <legend class="sr-only">I'm signing up as a</legend>
            <x-signup-tour.role-switch name="intro-role" :about="false" on-photo />
        </fieldset>
    </div>

    <div data-signup-stage wire:key="signup-intro-{{ $role }}" x-data="signupIntro({{ count($steps) }})"
         x-on:keydown.escape.window="closeTray()"
         class="mt-3.5 flex flex-1 flex-col [@media(max-height:720px)]:mt-2">
        <div class="mx-auto flex w-full max-w-md flex-1 flex-col px-4">
            <div role="tablist" aria-label="{{ $label }}" class="grid grid-cols-4 border-b border-cream/20"
                 x-on:keydown.arrow-right.prevent="go(step + 1)" x-on:keydown.arrow-left.prevent="go(step - 1)"
                 x-on:keydown.home.prevent="go(0)" x-on:keydown.end.prevent="go(count - 1)">
                @foreach($steps as $i => $step)
                    <button type="button" role="tab" id="intro-tab-{{ $step['key'] }}" dusk="intro-tab-{{ $step['key'] }}" aria-controls="intro-step-{{ $step['key'] }}"
                            aria-selected="{{ $i === 0 ? 'true' : 'false' }}" tabindex="{{ $i === 0 ? 0 : -1 }}"
                            x-bind:aria-selected="step === {{ $i }}" x-bind:tabindex="step === {{ $i }} ? 0 : -1" x-on:click="pick({{ $i }})"
                            class="-mb-px min-h-[44px] whitespace-nowrap border-b-[2.5px] border-transparent px-0.5 text-[13.5px] font-semibold text-cream/80 focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-cream aria-selected:border-cream aria-selected:text-cream [@media(max-width:359px)]:text-[13px]">{{ $step['tab'] }}</button>
                @endforeach
            </div>

            {{-- One step at a time: its card from the wide tour, then its words. A tall phone lists the features under the
                 title: a list of up to four whole, a longer one's first three with the button for the rest. A step's
                 button covers the whole step, so a tap anywhere opens its tray; the map's credit link sits above it, so
                 it can still be followed. --}}
            <div data-tour="cards" class="mt-2.5 flex flex-1 touch-pan-y touch-pinch-zoom flex-col [@media(max-height:720px)]:mt-1.5"
                 x-on:touchstart.passive="swipeStart($event)" x-on:touchend="swipeEnd($event)">
                @foreach($steps as $i => $step)
                    @php($whole = count($step['features']) <= 4)
                    <div role="tabpanel" id="intro-step-{{ $step['key'] }}" aria-labelledby="intro-tab-{{ $step['key'] }}" data-tour-step="{{ $step['key'] }}" dusk="intro-card-{{ $step['key'] }}"
                         x-show="step === {{ $i }}" @if($i > 0) x-cloak @endif
                         class="relative flex flex-1 flex-col items-center justify-center py-2 text-center [&_figcaption_a]:relative [&_figcaption_a]:z-10">
                        <x-dynamic-component :component="'signup-tour.showcase.'.$role.'-'.$step['key']" />
                        <p class="mt-3 text-[27px] font-semibold leading-[1.15] tracking-tight [@media(max-height:699px)]:mt-2 [@media(max-height:699px)]:text-[21px]" data-tour-title>{{ $step['title'] }}</p>
                        <p class="mt-1 hidden text-sm text-cream/85 [@media(min-height:700px)_and_(max-height:759px)]:block" data-tour-summary>{{ $step['summary'] }}</p>
                        <x-signup-tour.features :step="$step" list-class="tour-checks space-y-2.5"
                            :class="'mt-3 hidden w-full max-w-[20.5rem] text-left text-[14.5px] leading-snug [@media(min-height:760px)]:block'.($whole ? '' : ' [&_li:nth-child(n+4)]:hidden [&_[data-tour-premium]]:hidden')" />
                        <button type="button" dusk="intro-more-{{ $step['key'] }}" aria-haspopup="dialog" x-on:click="openTray({{ $i }}, $el)"
                                @class(['mt-2.5 inline-flex min-h-[44px] items-center gap-1.5 rounded-full border border-cream/40 px-4 text-sm font-semibold after:absolute after:inset-0 focus:outline-none focus-visible:ring-2 focus-visible:ring-cream [@media(max-height:720px)]:mt-1.5', '[@media(min-height:760px)]:hidden' => $whole])>
                            See all features<span class="sr-only"> of {{ $step['title'] }}</span>
                            <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 15l6-6 6 6"/></svg>
                        </button>
                    </div>
                @endforeach
            </div>
        </div>

        {{-- The fade runs the full width, so on a screen wider than the column it has no edges, and nothing shows
             through it should the screen ever scroll under it. --}}
        <div data-intro-foot class="sticky bottom-0 z-10 bg-gradient-to-t from-ink/90 from-60% to-ink/0 py-3 [@media(max-height:720px)]:py-2">
            <div class="mx-auto w-full max-w-md px-4">
                <x-signup-tour.register-now dusk="register-now" />
                <p class="mt-2 text-center text-[13.5px] text-cream/85 [@media(max-height:720px)]:mt-1.5">
                    Already have an account?
                    <a href="{{ route('login') }}" wire:navigate class="rounded font-semibold text-cream underline underline-offset-4 focus:outline-none focus-visible:ring-2 focus-visible:ring-cream">Log in</a>
                </p>
            </div>
        </div>

        <div data-tour="trays">
            @foreach($steps as $i => $step)
                <x-signup-tour.tray :step="$step" :role="$role" :index="$i" :tint="$tints[$i % 4]" />
            @endforeach
        </div>
    </div>
</section>
