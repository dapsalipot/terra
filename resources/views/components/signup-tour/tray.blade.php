@props(['step', 'role', 'index', 'tint'])
@php($key = $step['key'])

{{-- One step's tray, up from the bottom: all that the step does, with Register Now pinned under it. It is a modal dialog:
     x-trap keeps the focus in it, hides the page behind from screen readers and stops it scrolling. It gives no focus back
     by itself (noreturn): signupIntro does, to the button that opened it, except when Register Now goes on to the form.
     signupIntro also tells x-trap to start only once the tray is on screen (trapped), so the focus can move into it. --}}
<div x-show="tray === {{ $index }}" x-cloak x-trap.inert.noscroll.noreturn="trapped === {{ $index }}"
     class="fixed inset-0 z-50 flex flex-col justify-end lg:hidden" role="dialog" aria-modal="true" aria-labelledby="tray-title-{{ $key }}"
     data-tour-step="{{ $key }}" dusk="tray-{{ $key }}">
    <div x-show="tray === {{ $index }}" x-transition.opacity.duration.200ms x-on:click="closeTray()" class="absolute inset-0 bg-ink/55" aria-hidden="true"></div>

    <div x-show="tray === {{ $index }}"
         x-transition:enter="motion-safe:transition motion-safe:duration-300 motion-safe:ease-out" x-transition:enter-start="translate-y-full" x-transition:enter-end="translate-y-0"
         x-transition:leave="motion-safe:transition motion-safe:duration-200 motion-safe:ease-in" x-transition:leave-start="translate-y-0" x-transition:leave-end="translate-y-full"
         x-data="{ dy: 0, y0: null }" x-bind:style="dy ? `transform: translateY(${dy}px); transition: none` : ''"
         class="relative mx-auto flex max-h-[94%] w-full max-w-md flex-col rounded-t-[26px] bg-canvas text-ink shadow-[0_-20px_60px_-20px_rgba(31,28,21,.5)]">
        {{-- Dragging the top down closes the tray, as the host console's More sheet does. The list under it scrolls. --}}
        <div class="shrink-0 touch-pinch-zoom px-5 pt-2.5" dusk="tray-drag-{{ $key }}"
             x-on:touchstart.passive="y0 = $event.touches[0].clientY"
             x-on:touchmove.passive="if (y0 !== null) dy = Math.max(0, $event.touches[0].clientY - y0)"
             x-on:touchend="if (dy > 90) closeTray(); dy = 0; y0 = null">
            <span class="mx-auto block h-[5px] w-10 rounded-full bg-ink/20" aria-hidden="true"></span>
            <div class="mt-1.5 flex items-center gap-2.5">
                <span class="grid h-[34px] w-[34px] shrink-0 place-items-center rounded-[11px] text-cream {{ $tint }}" aria-hidden="true">
                    <x-dynamic-component :component="'icon.'.$step['icon']" class="h-[18px] w-[18px]" />
                </span>
                <h2 id="tray-title-{{ $key }}" class="min-w-0 flex-1 text-[19px] font-semibold leading-snug" data-tour-title>{{ $step['title'] }}</h2>
                <button type="button" aria-label="Close" dusk="tray-close-{{ $key }}" x-on:click="closeTray()"
                        class="-mr-2 grid h-11 w-11 shrink-0 place-items-center rounded-full text-ink/65 hover:text-ink focus:outline-none focus-visible:ring-2 focus-visible:ring-moss">
                    <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
                </button>
            </div>
        </div>

        <div data-tray-body class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-5 pb-3">
            <div class="mx-auto mt-1 w-full max-w-[16.25rem] text-[12px] [@media(max-height:720px)]:max-w-[14.5rem] [@media(max-height:720px)]:text-[10.5px]">
                <x-dynamic-component :component="'signup-tour.screens.'.$role.'-'.$key" />
            </div>
            <x-signup-tour.features :step="$step" class="mt-3 text-[13.5px] leading-snug text-ink/75 [@media(max-height:720px)]:mt-2 [@media(max-height:720px)]:text-[13px]" />
        </div>

        <div class="shrink-0 border-t border-ink/10 px-5 pb-[max(14px,env(safe-area-inset-bottom))] pt-2.5">
            <x-signup-tour.register-now dusk="tray-register-now-{{ $key }}" />
        </div>
    </div>
</div>
