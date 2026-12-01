@props(['name', 'size', 'caption' => null])

{{-- One step's picture on the wide sign-up page: a simple card, with nothing in it worded or shaped like a control. It
     is hidden from screen readers, since the features are written below it, and tagged an example so nobody takes it
     for real. Sizes inside are in em: the card's letters grow with its room, up to 17px (app.css, "sign-up's
     showcase"), and $size is the width and height it is drawn for, in those letters. --}}
<figure {{ $attributes->class('tour-show') }} data-tour-screen="{{ $name }}">
    <div class="tour-show-stage" style="--w: {{ $size[0] }}; --h: {{ $size[1] }}">
        <div class="tour-show-scene" aria-hidden="true" data-tour-drawing>
            {{ $slot }}
        </div>
    </div>
    <figcaption class="tour-show-note">
        <span>Example</span>
        @if($caption)
            <span class="tour-show-credit">· {{ $caption }}</span>
        @endif
    </figcaption>
</figure>
