@props(['journey' => null])

{{--
    The whole trip on one map: pickups, the destination, then drop-offs, as a road route (App\Support\TripJourney). Google's own panel names the
    stops from its address data, so the caption under it gives them in the host's words. Prints nothing when there is no journey.
--}}
@if($journey)
    <figure {{ $attributes }} dusk="trip-journey">
        <iframe src="{{ $journey['url'] }}" title="Map of the journey" loading="lazy" referrerpolicy="no-referrer-when-downgrade"
                class="h-64 w-full rounded-xl border-0 print:hidden" allowfullscreen></iframe>
        <figcaption class="mt-2 text-xs text-ink/70">{{ implode(' → ', $journey['labels']) }}</figcaption>
    </figure>
@endif
