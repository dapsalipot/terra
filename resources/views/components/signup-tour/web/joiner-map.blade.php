{{-- Your Philippines: the map page, with the home page's example map (seven provinces coloured) and one of them picked.
     The map's licence asks for credit, which sits outside the hidden drawing so its link can be reached. --}}
<x-signup-tour.window name="joiner-map" url="joinr.ph/my-map">
    <x-signup-tour.web.nav on="Your trips" />
    <div class="tour-web-body is-map">
        <div class="tour-web-cols">
            <div class="tour-web-mapcol">
                <span class="tour-web-key">
                    <span><i></i>Not visited</span>
                    <span>1 trip @foreach(range(1, 5) as $level)<i class="l{{ $level }}"></i>@endforeach 5 or more trips</span>
                </span>
                <div class="tour-web-sea">
                    <img src="{{ asset('images/ph-map-teaser.svg') }}" alt="" width="523" height="900" loading="lazy">
                </div>
            </div>

            <div class="tour-web-side">
                <span><b class="tour-web-h1">Your Philippines</b><small><b>7</b> of {{ count(\App\Support\Provinces::keys()) }} provinces</small></span>
                <div class="tour-web-panel">
                    <div><b>Palawan</b><small>3 trips</small></div>
                    @foreach([['Island Weekend', 'Sat 21 Nov'], ['Lagoon Paddle Day', 'Sat 5 Sep'], ['Cliff Camp Overnight', 'Sat 13 Jun']] as [$trip, $when])
                        <span class="tour-web-row">
                            <span><b>{{ $trip }}</b><small>{{ $when }}</small></span>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="m9 6 6 6-6 6"/></svg>
                        </span>
                    @endforeach
                </div>
                <em class="tour-web-btn is-solid is-wide"><x-icon.share /> Share your map</em>
            </div>
        </div>
    </div>
    <x-slot:caption>
        Map: NAMRIA, PSA and OCHA via geoBoundaries, simplified.
        <a href="https://creativecommons.org/licenses/by/3.0/igo/" class="rounded underline underline-offset-2 focus:outline-none focus-visible:ring-2 focus-visible:ring-current">CC BY 3.0 IGO</a>
    </x-slot:caption>
</x-signup-tour.window>
