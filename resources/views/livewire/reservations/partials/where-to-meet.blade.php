{{--
    Where to meet, for a joiner holding a seat: each pickup and drop-off with its time, a way to get there and, where the host pinned it, a
    map. The joiner needs this on the day, on this page, not back on the trip page they booked from. $trip is the booking's trip.
--}}
@php($pickups = $reservation->pickupPoints())
@php($dropoffs = $reservation->dropoffPoints())

<section dusk="where-to-meet" class="mb-6" aria-labelledby="where-to-meet-title">
    <h2 id="where-to-meet-title" class="marker mb-3 text-[11px] font-semibold text-ink/70">Where to meet</h2>

    <x-trip-journey :journey="\App\Support\TripJourney::for($trip, $reservation->pickupPoints(), $reservation->dropoffPoints())" class="mb-3" />

    <div class="space-y-3">
        @foreach([['Pickup', $pickups], ['Drop-off', $dropoffs]] as [$kind, $spots])
            @foreach($spots as $spot)
                <div class="overflow-hidden rounded-2xl border border-ink/8 bg-surface">
                    <div class="flex items-start gap-3 p-4">
                        <div class="min-w-0 flex-1">
                            <p class="text-xs font-semibold uppercase tracking-wide text-ink/65">{{ $kind }}</p>
                            <div class="font-semibold">
                                {{ $spot->label }}
                                @if($spot->time_label)
                                    <span class="ml-1.5 rounded-full bg-ink/[.06] px-2.5 py-1 align-middle text-xs font-bold">{{ $spot->time_label }}</span>
                                @endif
                            </div>
                            @if($where = $spot->fullAddress())<p class="mt-0.5 text-sm text-ink/65">{{ $where }}</p>@endif
                            @if($spot->note)<p class="mt-1.5 text-sm text-ink/70">{{ $spot->note }}</p>@endif
                        </div>
                        @if($spot->directions_link)
                            <a href="{{ $spot->directions_link }}" target="_blank" rel="noopener noreferrer"
                               class="inline-flex shrink-0 items-center gap-1.5 rounded-full border border-ink/15 px-3.5 py-2 text-xs font-semibold transition-colors hover:bg-ink/5">
                                Directions<span class="sr-only"> (opens in a new tab)</span>
                            </a>
                        @endif
                    </div>

                    @if($spot->map_embed_url)
                        <iframe src="{{ $spot->map_embed_url }}" title="Map of {{ $spot->label }}"
                                class="h-56 w-full border-0" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen></iframe>
                    @endif
                </div>
            @endforeach
        @endforeach
    </div>
</section>
