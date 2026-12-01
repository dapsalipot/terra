{{-- Your Philippines: the home page's example map, seven provinces coloured, with its count and the map page's colour
     key. The map's licence asks for credit, which sits outside the hidden drawing so its link can be reached. --}}
<x-signup-tour.showcase name="joiner-map" :size="[30, 21]">
    <div class="tour-show-card is-map">
        <span class="tour-show-sea">
            <img src="{{ asset('images/ph-map-teaser.svg') }}" alt="" width="523" height="900" loading="lazy">
        </span>
        <span class="tour-show-count">
            <b>7</b>
            <small>of {{ count(\App\Support\Provinces::keys()) }} provinces</small>
            <span class="tour-show-legend">@foreach(range(1, 5) as $level)<i style="background: var(--map-{{ $level }})"></i>@endforeach</span>
            <span class="tour-show-ends">
                <small>1 trip</small>
                <small>5 or more trips</small>
            </span>
        </span>
    </div>
    <x-slot:caption>
        Map: NAMRIA, PSA and OCHA via geoBoundaries, simplified.
        <a href="https://creativecommons.org/licenses/by/3.0/igo/" class="rounded underline underline-offset-2 focus:outline-none focus-visible:ring-2 focus-visible:ring-current">CC BY 3.0 IGO</a>
    </x-slot:caption>
</x-signup-tour.showcase>
