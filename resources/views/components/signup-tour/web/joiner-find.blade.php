{{-- Find your trip: Explore's search, three trips drawn as its cards are (components/trip-card) and a host to follow.
     All made up. --}}
@php($trips = [
    ['art' => 'sunrise', 'type' => 'Hike', 'left' => null, 'date' => 'Mar 13–14', 'name' => 'Ridge Traverse', 'place' => 'Ridge Trail',
        'rating' => '4.9', 'reviews' => 38, 'included' => ['Guide', 'Meals', 'Fees'], 'more' => 1, 'price' => '1,800'],
    ['art' => 'sea', 'type' => 'Island', 'left' => 2, 'date' => 'Mar 20–21', 'name' => 'Island Weekend', 'place' => 'Hidden Coves',
        'rating' => '4.8', 'reviews' => 21, 'included' => ['Boat', 'Meals'], 'more' => 0, 'price' => '3,900'],
    ['art' => 'falls', 'type' => 'Hike', 'left' => null, 'date' => 'Mar 28', 'name' => 'Twin Falls Hike', 'place' => 'Twin Falls',
        'rating' => null, 'reviews' => 0, 'included' => ['Guide', 'Lunch'], 'more' => 0, 'price' => '900'],
])
<x-signup-tour.window name="joiner-find" url="joinr.ph/trips">
    <x-signup-tour.web.nav on="Explore" />
    <div class="tour-web-body">
        <div class="tour-web-head">
            <b class="tour-web-h1">Explore trips</b>
            <span class="tour-web-search"><x-icon.search /> Search destinations</span>
            @foreach(['All provinces', 'All trip types'] as $filter)
                <span class="tour-web-select">
                    {{ $filter }}
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M7 10l5 5 5-5"/></svg>
                </span>
            @endforeach
        </div>

        <div class="tour-web-trips">
            @foreach($trips as $trip)
                <div class="tour-web-trip">
                    <div class="tour-web-photo">
                        <x-signup-tour.web.art :kind="$trip['art']" />
                        <span class="shade"></span>
                        <div class="top">
                            <em class="tour-web-pill">{{ $trip['type'] }}</em>
                            {{-- the site shows this badge only at 4 seats or fewer --}}
                            @if($trip['left'])<em class="tour-web-pill is-hot">{{ $trip['left'] }} spots left</em>@endif
                        </div>
                        <div class="over">
                            <small><x-icon.calendar /> {{ $trip['date'] }}</small>
                            <b>{{ $trip['name'] }}</b>
                            <small><x-icon.pin /> {{ $trip['place'] }} · Philippines</small>
                        </div>
                    </div>
                    <div class="tour-web-info">
                        <span class="tour-web-rate">
                            @if($trip['reviews'])
                                <i>★</i><b>{{ $trip['rating'] }}</b> · {{ $trip['reviews'] }} reviews
                            @else
                                No reviews yet
                            @endif
                        </span>
                        <span class="tour-web-chips">
                            @foreach($trip['included'] as $item)
                                <span><x-icon.check /> {{ $item }}</span>
                            @endforeach
                            @if($trip['more'])<span>+{{ $trip['more'] }} more</span>@endif
                        </span>
                        <span class="tour-web-price">
                            <span><span class="tour-web-avatar is-pine">TC</span> Trail Crew</span>
                            <b>PHP {{ $trip['price'] }} <small>/ person</small></b>
                        </span>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="tour-web-host">
            <span class="tour-web-avatar is-pine">TC</span>
            <span><b>Trail Crew</b><small>@@trailcrew · <i class="gold">★</i> 4.9 · 86 reviews · 12 trips</small></span>
            <em class="tour-web-btn is-solid">Follow</em>
        </div>
    </div>
</x-signup-tour.window>
