@props(['trip', 'booking' => null, 'pickups' => null, 'dropoffs' => null, 'bleed' => false])

{{--
    The map for a joiner's meeting points: the whole journey when it can be drawn, else one map, for the first pickup that has a pin (the others
    are a Directions tap away, and three maps would bury the card). It is kept apart from x-meet-spots, which draws it under its list when asked,
    so that a card can set it where it likes: `bleed` runs it from one edge of a card padded p-5 to the other, with square corners, as the
    dashboard's next-trip card does, which is why that card draws it outside the Meet at row and its icon.
--}}
@php($spots = $pickups ?? $booking?->pickupPoints() ?? $trip->loadMissing('meetups.municipality')->meetups)
@php($journey = $spots->isNotEmpty() && \App\Support\GoogleMaps::key() ? \App\Support\TripJourney::for($trip, $pickups ?? $booking?->pickupPoints(), $dropoffs ?? $booking?->dropoffPoints()) : null)

@if($journey)
    <x-trip-journey :journey="$journey" :bleed="$bleed" {{ $attributes }} />
@elseif($spots->isNotEmpty() && ($pinned = $spots->first(fn ($spot) => $spot->map_embed_url)))
    <div {{ $attributes->class(['print:hidden', '-mx-5' => $bleed]) }}>
        <iframe src="{{ $pinned->map_embed_url }}" title="Map of {{ $pinned->label }}" loading="lazy" referrerpolicy="no-referrer-when-downgrade"
                @class(['h-44 w-full border-0', 'rounded-xl' => ! $bleed]) allowfullscreen></iframe>
    </div>
@endif
