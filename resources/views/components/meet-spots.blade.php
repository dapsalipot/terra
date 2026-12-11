@props(['trip', 'directions' => true, 'map' => false, 'booking' => null, 'pickups' => null, 'dropoffs' => null])

{{--
    Where to meet, for a joiner's own pages: each of the trip's pickup points with its time, address and (when asked, and when there is
    somewhere to go) a Directions link. A trip with no pickup points keeps the one-line meeting point it always had. It takes its text
    colour from whoever draws it, so it sits on white, on the pass's dark green and in print alike; Directions is left out of print.
--}}
@php($spots = $pickups ?? $booking?->pickupPoints() ?? $trip->loadMissing('meetups.municipality')->meetups)

@if($spots->isNotEmpty())
    <ul {{ $attributes->class('space-y-2') }} dusk="meet-spots">
        @foreach($spots as $spot)
            <li>
                <span class="font-semibold">@if($spot->time_label){{ $spot->time_label }} · @endif{{ $spot->label }}</span>
                @if($where = $spot->fullAddress())<span class="block opacity-75">{{ $where }}</span>@endif
                @if($directions && $spot->directions_link)
                    <a href="{{ $spot->directions_link }}" target="_blank" rel="noopener noreferrer"
                       class="inline-block font-semibold underline underline-offset-2 print:hidden">Directions<span class="sr-only"> to {{ $spot->label }} (opens in a new tab)</span></a>
                @endif
            </li>
        @endforeach
    </ul>

    {{-- The whole journey when it can be drawn; else one map, for the first pickup that has a pin: the others are a Directions tap away, and three maps would bury the card. --}}
    @php($journey = $map && \App\Support\GoogleMaps::key() ? \App\Support\TripJourney::for($trip, $pickups ?? $booking?->pickupPoints(), $dropoffs ?? $booking?->dropoffPoints()) : null)
    @if($journey)
        <x-trip-journey :journey="$journey" class="mt-3" />
    @elseif($map && ($pinned = $spots->first(fn ($spot) => $spot->map_embed_url)))
        <iframe src="{{ $pinned->map_embed_url }}" title="Map of {{ $pinned->label }}" loading="lazy" referrerpolicy="no-referrer-when-downgrade"
                class="mt-3 h-44 w-full rounded-xl border-0 print:hidden" allowfullscreen></iframe>
    @endif
@elseif(filled($trip->meetup_point))
    <span {{ $attributes }}>{{ $trip->meetup_point }}</span>
@endif
