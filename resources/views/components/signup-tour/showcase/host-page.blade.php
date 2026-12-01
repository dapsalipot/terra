{{-- Your own page: the top of a host's public page (hosts/show) in a colour they picked, with their vibes as plain words
     and three of the page's numbers. All made up. --}}
@php($accent = \App\Support\Accents::PALETTE['terra'])
<x-signup-tour.showcase name="host-page" :size="[26, 18.6]">
    <div class="tour-show-card is-page" style="--accent: {{ $accent['hex'] }}; --accent-soft: {{ $accent['soft'] }}; --accent-text: {{ $accent['text'] }}">
        <span class="tour-show-cover"></span>
        <div class="tour-show-inner">
            <i class="tour-show-face">TC</i>
            <b class="tour-show-name">Trail Crew</b>
            <small>@@yourname · Benguet</small>
            <p class="tour-show-line">Small groups, early starts</p>
            <p class="tour-show-vibes">{{ implode(' · ', \App\Support\Vibes::resolve(['beginner', 'sunrise', 'small_groups'])) }}</p>
            <div class="tour-show-stats">
                @foreach(['Trips led' => '12', 'Followers' => '128', 'Rating' => '4.9'] as $label => $number)
                    <span>
                        <b>{{ $number }}</b>
                        <small>{{ $label }}</small>
                    </span>
                @endforeach
            </div>
        </div>
    </div>
</x-signup-tour.showcase>
