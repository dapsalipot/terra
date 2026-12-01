{{-- Find your trip: three trips as Explore lists them, without its search and filters. All made up. --}}
@php($trips = [
    ['sunrise', 'Ridge Traverse', 'Ridge Trail', '4.9', '1,800'],
    ['sea', 'Island Weekend', 'Hidden Coves', '4.8', '3,900'],
    ['falls', 'Twin Falls Hike', 'Twin Falls', null, '900'],
])
<x-signup-tour.showcase name="joiner-find" :size="[28, 19.6]">
    <div class="tour-show-card is-find">
        <p class="tour-show-kicker">Explore trips</p>
        @foreach($trips as [$art, $trip, $place, $rating, $price])
            <div class="tour-show-row">
                <x-signup-tour.showcase.art :kind="$art" />
                <span class="tour-show-what">
                    <b>{{ $trip }}</b>
                    <small>{{ $place }}@if($rating) · <em>★</em> {{ $rating }}@endif</small>
                </span>
                <span class="tour-show-price">
                    <b>PHP {{ $price }}</b>
                    <small>per person</small>
                </span>
            </div>
        @endforeach
    </div>
</x-signup-tour.showcase>
