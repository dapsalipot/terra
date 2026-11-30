@props(['name', 'caption' => null])

{{-- One drawn screen of the app for the sign-up tour. It is a picture: hidden from screen readers, since the features are
     written beside it, with nothing to click, and labelled an example so nobody takes its trips for real ones. Sizes
     inside are in em, so each place sets how big the drawing is with a font size. --}}
<figure data-tour-screen="{{ $name }}">
    <span class="mb-1.5 ml-auto block w-fit rounded-full border border-ink/10 bg-cream px-2 text-[11px] font-semibold leading-5 text-ink">Example</span>
    <div class="flex min-h-[12.5em] flex-col justify-center gap-[0.55em] overflow-hidden rounded-[1.1em] border border-ink/10 bg-canvas p-[0.85em] leading-snug text-ink shadow-[0_1.2em_2em_-1.4em_rgba(31,28,21,.6)]" aria-hidden="true" data-tour-drawing>
        {{ $slot }}
    </div>
    @if($caption)
        <figcaption class="mt-1.5 text-[11px] leading-snug">{{ $caption }}</figcaption>
    @endif
</figure>
