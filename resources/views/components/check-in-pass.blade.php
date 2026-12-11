@props(['participant', 'reservation', 'compact' => false])

@php
    $trip = $reservation->departure->trip;
    $departure = $reservation->departure;
    $host = $trip->host;
    $pickups = $reservation->pickupPoints();
    // The host's own colour, for the corners round the code and the eyes inside it (PassQrController paints those from the same key).
    $accent = \App\Support\Accents::hex($host->hostProfile?->accent);
    $photo = $trip->cover_url;
    $qr = route('passes.qr', ['participant' => $participant, 'token' => $reservation->public_token]);
@endphp

{{--
    A boarding pass, borrowing the shape people already know: the trip's photo and the joinr.ph sign, who is travelling and what they
    need to turn up, a perforation, and the code. The print:* rules exist because half of these will be printed rather than shown on
    a phone with 2% battery at a trailhead: the photo is left out of print and the words stay on flat colour.

    A component rather than page markup: this renders both inline on the booking and on its own print route, and copies of a shape this
    fiddly — notch geometry, QR sizing, page-break rules — would drift apart the first time either was touched.

    `compact` trims the QR for the inline case, where the pass sits among other cards rather than being the entire page.
--}}

@php
    $logo = 'inline-flex rounded-full bg-white/95 px-3 py-1.5 shadow-sm';   // the logo on a white pill, so it reads on any photo
@endphp

{{-- A light ticket: the photo and the details on white, and the code on a pine stub — down the right-hand side on a wide screen, below on a phone. --}}
<article {{ $attributes->merge(['class' => 'overflow-hidden rounded-3xl bg-surface border border-ink/10 shadow-[0_16px_44px_-28px_rgba(31,28,21,.5)] md:flex print:shadow-none print:break-inside-avoid']) }}
         dusk="pass-{{ $participant->id }}">
    <div class="min-w-0 flex-1">
        <div class="relative isolate overflow-hidden bg-pine text-white">
            @if($photo)
                <img src="{{ $photo }}" alt="" class="absolute inset-0 -z-10 h-full w-full object-cover print:hidden" decoding="async">
                <div class="absolute inset-0 -z-10 bg-gradient-to-t from-ink/85 via-ink/45 via-60% to-transparent print:hidden" aria-hidden="true"></div>
            @endif
            <div class="flex min-h-28 flex-col justify-between gap-2 p-3.5 sm:min-h-44 sm:gap-3 sm:p-5">
                <div class="flex items-start justify-between gap-3">
                    <span class="{{ $logo }}"><x-wordmark size="sm" /></span>
                    @if($participant->checked_in_at)
                        <span class="rounded-full bg-moss px-3 py-1 text-[11px] font-bold text-cream shrink-0" dusk="pass-checked-in-{{ $participant->id }}">Checked in</span>
                    @endif
                </div>
                <div class="min-w-0">
                    <p class="text-[10px] font-semibold uppercase tracking-[0.18em] text-white">Check-in pass</p>
                    <p class="mt-1 text-lg sm:text-2xl font-semibold leading-snug sm:leading-tight tracking-tight line-clamp-2">{{ $trip->title }}</p>
                </div>
            </div>
        </div>

        <div class="p-4 sm:p-6">
            <p class="sr-only sm:not-sr-only text-[10px] font-semibold uppercase tracking-[0.09em] text-ink/70">Traveller</p>
            <p class="truncate text-xl sm:text-2xl font-semibold leading-tight tracking-tight">{{ $participant->fullName() }}</p>

            <dl class="mt-2.5 sm:mt-5 grid grid-cols-2 gap-x-6 gap-y-2.5 sm:gap-y-4 text-sm">
                <div class="min-w-0">
                    <dt class="text-[10px] font-semibold uppercase tracking-[0.09em] text-ink/70">Host</dt>
                    <dd class="mt-1 flex items-center gap-2 font-semibold">
                        <span class="relative grid h-7 w-7 shrink-0 place-items-center overflow-hidden rounded-full bg-pine text-[11px] font-bold text-cream">
                            @if($host->avatar_url)<img src="{{ $host->avatar_url }}" alt="" class="absolute inset-0 h-full w-full object-cover">@else{{ $host->initials }}@endif
                        </span>
                        <span class="truncate">{{ $host->name }}</span>
                    </dd>
                </div>
                <div class="min-w-0">
                    <dt class="text-[10px] font-semibold uppercase tracking-[0.09em] text-ink/70">Departs</dt>
                    <dd class="mt-1 truncate font-semibold">{{ $departure->starts_at->format('D, j M Y') }}</dd>
                </div>
                <div class="{{ $pickups->isNotEmpty() ? 'col-span-2' : '' }} min-w-0">
                    <dt class="text-[10px] font-semibold uppercase tracking-[0.09em] text-ink/70">Meet at</dt>
                    <dd class="mt-1">
                        @if($pickups->isNotEmpty())<x-meet-spots :trip="$trip" :pickups="$pickups" class="font-semibold" />@else<span class="block truncate font-semibold">{{ $trip->meetup_point ?: '—' }}</span>@endif
                    </dd>
                </div>
            </dl>
        </div>
    </div>

    <div class="relative flex shrink-0 flex-col items-center justify-center bg-pine px-5 py-4 sm:py-7 text-cream md:w-80">
        <span class="absolute -top-3 -left-3 h-6 w-6 rounded-full bg-canvas print:bg-white md:hidden" aria-hidden="true"></span>
        <span class="absolute -top-3 -right-3 h-6 w-6 rounded-full bg-canvas print:bg-white md:hidden" aria-hidden="true"></span>
        <span class="absolute -left-3 -top-3 hidden h-6 w-6 rounded-full bg-canvas print:bg-white md:block" aria-hidden="true"></span>
        <span class="absolute -bottom-3 -left-3 hidden h-6 w-6 rounded-full bg-canvas print:bg-white md:block" aria-hidden="true"></span>
        <x-check-in-pass.qr :participant="$participant" :qr="$qr" :accent="$accent" :host="$host" :compact="$compact" tone="dark">{{ $slot }}</x-check-in-pass.qr>
    </div>
</article>
