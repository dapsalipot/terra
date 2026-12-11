@props(['participant', 'qr', 'accent', 'host', 'compact' => false, 'tone' => 'dark'])

@php($dark = $tone === 'dark')

{{--
    The code and what goes with it: the white plate with the host's colour at its corners, the code in type (a camera cannot always
    read a screen, and iOS Safari has no BarcodeDetector, so typing it in is the path that always works), who to show it to, and a
    way to save it. `tone` says what it sits on: dark (pine) or light (cream or white).

    object-contain, never object-cover: cropping a QR clips its alignment squares and the thing stops scanning, which you only
    discover at the trailhead. The corners sit in the white around the code, clear of every module, like the frame of a camera finder.
--}}
<div class="flex flex-col items-center">
    <div class="relative rounded-3xl bg-white p-3 sm:p-5 shadow-[0_14px_34px_-16px_rgba(0,0,0,.55)] ring-1 ring-ink/5 print:shadow-none">
        @foreach(['top-1.5 left-1.5 sm:top-3 sm:left-3 border-t-[3px] border-l-[3px] rounded-tl-xl', 'top-1.5 right-1.5 sm:top-3 sm:right-3 border-t-[3px] border-r-[3px] rounded-tr-xl', 'bottom-1.5 left-1.5 sm:bottom-3 sm:left-3 border-b-[3px] border-l-[3px] rounded-bl-xl', 'bottom-1.5 right-1.5 sm:bottom-3 sm:right-3 border-b-[3px] border-r-[3px] rounded-br-xl'] as $corner)
            <span class="absolute h-4 w-4 sm:h-5 sm:w-5 {{ $corner }}" style="border-color: {{ $accent }}" aria-hidden="true"></span>
        @endforeach
        <img src="{{ $qr }}" alt="Check-in code for {{ $participant->fullName() }}"
             class="{{ $compact ? 'w-32 h-32 sm:w-52 sm:h-52' : 'w-36 h-36 sm:w-64 sm:h-64' }} object-contain">
    </div>

    <p class="mt-3 sm:mt-4 rounded-full px-4 py-1.5 font-mono text-base font-semibold tracking-[0.12em] {{ $dark ? 'bg-cream/10 text-cream' : 'bg-ink/[.06] text-ink' }}">{{ $participant->pass_code }}</p>
    <p class="mt-1.5 sm:mt-2 text-center text-[11px] {{ $dark ? 'text-cream/70' : 'text-ink/70' }}">Show this to {{ $host->name }} at the meeting point</p>

    <div class="print:hidden mt-3 sm:mt-4 flex flex-wrap items-center justify-center gap-2">
        <a href="{{ $qr }}" download="joinr-pass-{{ $participant->pass_code }}.png"
           dusk="download-pass-{{ $participant->id }}"
           class="inline-flex items-center justify-center gap-2 rounded-full px-4 min-h-[44px] text-sm font-semibold transition-colors {{ $dark ? 'bg-cream/15 hover:bg-cream/25 text-cream' : 'bg-pine hover:bg-moss text-cream' }}">
            <svg viewBox="0 0 24 24" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12M7 11l5 5 5-5M5 21h14"/></svg>
            Save the code
        </a>
        {{ $slot }}
    </div>
</div>
