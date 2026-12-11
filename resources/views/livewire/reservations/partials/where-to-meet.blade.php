{{--
    Where to meet, for a joiner holding a seat: each pickup and drop-off with its time, a way to get there and, where the host pinned it, a
    map. The joiner needs this on the day, on this page, not back on the trip page they booked from. $trip is the booking's trip.
--}}
@php($pickups = $reservation->pickupPoints())
@php($dropoffs = $reservation->dropoffPoints())

<section id="booking-meet" tabindex="-1" data-jump="Where to meet" data-jump-icon="pin" dusk="where-to-meet" class="mb-6" aria-labelledby="where-to-meet-title">
    <div class="mb-3 flex items-center justify-between gap-3">
        <h2 id="where-to-meet-title" class="marker text-[11px] font-semibold text-ink/70">Where to meet</h2>
        @if($this->canChangePoints && ! $changingPoints)
            <button type="button" wire:click="changePoints" dusk="change-points"
                    class="rounded-full border border-ink/15 px-3.5 py-2 text-xs font-semibold transition-colors hover:bg-ink/[.04] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-pine">
                Change where I join<span class="sr-only"> or get off</span>
            </button>
        @endif
    </div>

    @if($changingPoints)
        <form wire:submit="savePoints" dusk="change-points-form" class="mb-3 rounded-2xl border border-ink/8 bg-surface p-4">
            @foreach([['pickup', 'pickupId', 'Join the trip at', $this->reservation->departure->trip->meetups], ['dropoff', 'dropoffId', 'Get off at', $this->reservation->departure->trip->dropoffs]] as [$kind, $field, $heading, $options])
                @if($options->count() > 1)
                    <fieldset class="{{ $kind === 'dropoff' && $this->reservation->departure->trip->meetups->count() > 1 ? 'mt-4' : '' }}">
                        <legend class="text-sm font-semibold">{{ $heading }}</legend>
                        <div class="mt-2 space-y-2">
                            @foreach($options as $option)
                                <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-ink/10 p-3.5 transition-colors hover:bg-ink/[.03]">
                                    <input type="radio" name="{{ $kind }}" value="{{ $option->id }}" wire:model="{{ $field }}" dusk="{{ $kind }}-{{ $option->id }}"
                                           class="mt-1 h-4 w-4 shrink-0 accent-pine">
                                    <span class="min-w-0">
                                        <span class="block font-semibold">@if($option->time_label){{ $option->time_label }} · @endif{{ $option->label }}</span>
                                        @if($where = $option->fullAddress())<span class="block text-sm text-ink/65">{{ $where }}</span>@endif
                                    </span>
                                </label>
                            @endforeach
                        </div>
                        @error($field)<p class="mt-2 text-sm font-semibold text-terra">{{ $message }}</p>@enderror
                    </fieldset>
                @endif
            @endforeach

            <div class="mt-4 flex items-center gap-2">
                <button type="submit" class="rounded-full bg-pine px-4 py-2.5 text-sm font-semibold text-cream">Save</button>
                <button type="button" wire:click="cancelChangePoints" class="rounded-full px-4 py-2.5 text-sm font-semibold text-ink/70 hover:bg-ink/[.04]">Cancel</button>
            </div>
        </form>
    @endif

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
