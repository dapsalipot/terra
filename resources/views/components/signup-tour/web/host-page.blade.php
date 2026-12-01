{{-- Your own page: a host's public page (hosts/show) in a colour they picked, with their vibes, numbers and a photo
     post. All made up. No verified tick: only joinr.ph's staff give that. --}}
@php($accent = \App\Support\Accents::PALETTE['terra'])
<x-signup-tour.window name="host-page" url="joinr.ph/yourname">
    <x-signup-tour.web.nav />
    <div class="tour-web-profile" style="--accent: {{ $accent['hex'] }}; --accent-soft: {{ $accent['soft'] }}; --accent-text: {{ $accent['text'] }}">
        <div class="tour-web-cover"></div>
        {{-- As on the real page, only the face overlaps the cover and the button sits at the right edge. --}}
        <span class="tour-web-split is-identity">
            <i class="tour-web-face">TC</i>
            <em class="tour-web-btn is-pine">+ Follow</em>
        </span>
        {{-- the page's own backdrop pattern, as the host picks it --}}
        <div class="tour-web-cols is-profile backdrop backdrop-contours">
            <div class="tour-web-stack">
                <span><b class="tour-web-name">Trail Crew</b><small>@@yourname · Benguet</small></span>
                <span class="tour-web-tagline">Small groups, early starts</span>
                <span class="tour-web-vibes">
                    @foreach(\App\Support\Vibes::resolve(['beginner', 'sunrise', 'small_groups']) as $vibe)
                        <span>{{ $vibe }}</span>
                    @endforeach
                </span>
                <span class="tour-web-stats">
                    @foreach(['Trips led' => '12', 'Guests' => '240', 'Followers' => '128', 'Reviews' => '86', 'Rating' => '4.9'] as $label => $number)
                        <span><b>{{ $number }}</b><small>{{ $label }}</small></span>
                    @endforeach
                </span>
                <span class="tour-web-box tour-web-next">
                    <b>Next departures</b>
                    <span>
                        <span class="day"><b>20</b><small>Mar</small></span>
                        <span class="what"><b>Island Weekend</b><small>Hidden Coves, Philippines</small></span>
                        <span class="cost"><b>PHP 3,900</b><small class="is-few">2 left</small></span>
                    </span>
                </span>
            </div>

            <div class="tour-web-box tour-web-post">
                <x-signup-tour.web.art kind="sunrise" />
                <span>Sunrise at the top</span>
            </div>
        </div>
    </div>
</x-signup-tour.window>
