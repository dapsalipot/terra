@props(['journey' => null, 'bleed' => false])

{{--
    The whole trip on one map: pickups, the destination, then drop-offs, as a road route (App\Support\TripJourney). Google's own panel names the
    stops from its address data, so the caption under it gives them in the host's words. Prints nothing when there is no journey.

    `bleed` is for a card padded p-5: the map runs from one edge of the card to the other, with square corners, and its caption keeps the padding.
--}}
@if($journey)
    <figure {{ $attributes->class(['-mx-5' => $bleed]) }} dusk="trip-journey">
        <iframe src="{{ $journey['url'] }}" title="Map of the journey" loading="lazy" referrerpolicy="no-referrer-when-downgrade"
                @class(['h-64 w-full border-0 print:hidden', 'rounded-xl' => ! $bleed]) allowfullscreen></iframe>
        <figcaption @class(['mt-2 text-xs text-ink/70', 'px-5' => $bleed])>{{ implode(' → ', $journey['labels']) }}</figcaption>
    </figure>
@endif
