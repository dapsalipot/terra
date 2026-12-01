@props(['name', 'url', 'caption' => null])

{{-- A website page in a browser frame, for the wide sign-up tour. It is a picture: hidden from screen readers, since the
     features are written under it, with nothing to click, and tagged an example so nobody takes its trips for real ones.
     Sizes inside are in em: the stage sets the letter size from its own room (app.css, "sign-up's website drawings"). --}}
<figure {{ $attributes->class('tour-web') }} data-tour-screen="{{ $name }}">
    <div class="tour-web-stage">
        <div class="tour-web-window">
            <span class="tour-web-tag"><span class="tour-web-example">Example</span></span>
            <div class="tour-web-drawing" aria-hidden="true" data-tour-drawing>
                <div class="tour-web-bar">
                    <i></i><i></i><i></i>
                    <span>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="6" y="11" width="12" height="9" rx="2"/><path d="M9 11V8a3 3 0 0 1 6 0v3"/></svg>
                        {{ $url }}
                    </span>
                </div>
                <div class="tour-web-page">
                    {{ $slot }}
                </div>
            </div>
        </div>
    </div>
    @if($caption)
        <figcaption class="tour-web-credit">{{ $caption }}</figcaption>
    @endif
</figure>
