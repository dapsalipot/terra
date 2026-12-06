@props([
    'title',
    // One quiet line under the title, saying what the form is for.
    'sub' => null,
    // The Livewire method that shuts the dialog and puts the form back as it was. Cancel, the corner X, Escape and a click
    // outside all run it.
    'close' => 'cancel',
])

{{--
    A form in a dialog over the page: a sheet that rises from the bottom on a phone, a centred panel from sm up. The title and the
    X stay at the top and the buttons (the `footer` slot) at the bottom, and only the form between them scrolls, so on a phone the
    Save is never down below the keyboard.

    The page puts it in only while it is wanted (`@if($open)`), so it is not teleported: what the server draws inside it, an error
    under a field or the towns of the province just picked, has to reach it, and a teleported copy is a clone that Livewire no
    longer updates. Nothing above it clips or buries it, as the page has no transform, and z-60 clears the tab bar.

    x-trap takes the focus to the field marked autofocus (else the first thing it can), keeps Tab inside, makes the page behind inert
    for a screen reader and gives the focus back to the button that opened it. Escape and the click outside close it here at once,
    and the server's answer takes the box out of the page.
--}}
@php($labelId = 'dialog-'.\Illuminate\Support\Str::random(8))

<div x-data="{ shown: true, quit() { this.shown = false; this.$wire.{{ $close }}(); } }"
     x-show="shown" x-trap.inert.noscroll="shown"
     x-on:keydown.escape.stop="quit()"
     role="dialog" aria-modal="true" aria-labelledby="{{ $labelId }}" tabindex="-1"
     {{ $attributes->class('fixed inset-0 z-[60] flex items-end justify-center focus:outline-none sm:items-center') }}>

    <div x-on:click="quit()" class="absolute inset-0 bg-ink/50 backdrop-blur-[2px]" aria-hidden="true"></div>

    <div class="confirm-pop relative flex max-h-[92dvh] w-full flex-col overflow-hidden rounded-t-3xl bg-white shadow-2xl sm:m-4 sm:max-h-[88dvh] sm:max-w-xl sm:rounded-2xl">
        <header class="flex items-start justify-between gap-4 border-b border-ink/10 px-5 py-4 sm:px-6">
            <div class="min-w-0">
                <h2 id="{{ $labelId }}" class="text-lg font-semibold leading-6 tracking-tight">{{ $title }}</h2>
                @if($sub)<p class="mt-0.5 text-[13px] leading-5 text-ink-soft">{{ $sub }}</p>@endif
            </div>
            <button type="button" x-on:click="quit()" aria-label="Close"
                    class="-mr-2 -mt-1.5 grid h-11 w-11 shrink-0 place-items-center rounded-xl text-ink/65 transition-colors hover:bg-ink/5 hover:text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss/60">
                <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
            </button>
        </header>

        <div class="min-h-0 flex-1 overflow-y-auto px-5 py-5 sm:px-6">{{ $slot }}</div>

        @isset($footer)
            <footer class="flex items-center justify-end gap-2 border-t border-ink/10 bg-canvas px-5 py-3 sm:px-6">{{ $footer }}</footer>
        @endisset
    </div>
</div>
