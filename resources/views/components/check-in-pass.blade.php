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
    A boarding pass, borrowing the shape people already know.

    The trip's own photo and the joinr.ph sign across the top, the traveller and the details on solid pine, a perforation, then the
    code on a white plate with the host's colour at its corners — the layout of every ticket anyone has held, which means nobody has to
    be taught how to read it. The print:* rules exist because half of these will be printed rather than shown on a phone with 2%
    battery at a trailhead: the photo is left out of print, and the pine behind the words stays.

    The photo sits behind a pine fade that is solid by the time the words begin, so the title reads on any picture a host uploads.
    The details a person must read at the trailhead (who, when, where) are on flat pine below it, never over the photo.

    A component rather than page markup: this now renders both inline on the booking and on its own
    print route, and two copies of a shape this fiddly — notch geometry, QR sizing, page-break
    rules — would drift apart the first time either was touched.

    `compact` trims the QR for the inline case, where the pass sits among other cards rather than
    being the entire page.
--}}
<article {{ $attributes->merge(['class' => 'rounded-3xl overflow-hidden bg-surface border border-ink/10 shadow-[0_16px_44px_-28px_rgba(31,28,21,.5)] print:shadow-none print:break-inside-avoid']) }}
         dusk="pass-{{ $participant->id }}">

    {{-- The cover: the trip's photo, the logo, and the name of the trip. --}}
    <div class="relative isolate overflow-hidden bg-pine text-cream">
        @if($photo)
            <img src="{{ $photo }}" alt="" class="absolute inset-x-0 top-0 -bottom-px -z-20 h-[calc(100%+1px)] w-full object-cover print:hidden" decoding="async">
            <div class="absolute inset-x-0 top-0 -bottom-px -z-10 bg-gradient-to-t from-pine from-15% via-pine/85 via-55% to-pine/30 print:hidden" aria-hidden="true"></div>
        @endif

        <div class="flex flex-col justify-between gap-10 px-5 sm:px-6 pt-5 pb-5 {{ $photo ? 'min-h-[11.5rem]' : '' }}">
            <div class="flex items-start justify-between gap-4">
                <x-wordmark tone="dark" size="sm" />
                @if($participant->checked_in_at)
                    <span class="rounded-full bg-moss text-cream px-3 py-1 text-[11px] font-bold shrink-0"
                          dusk="pass-checked-in-{{ $participant->id }}">Checked in</span>
                @endif
            </div>

            <div class="min-w-0">
                <p class="text-[10px] font-semibold uppercase tracking-[0.18em] text-cream">Check-in pass</p>
                <p class="mt-1 text-xl sm:text-2xl font-semibold leading-tight tracking-tight line-clamp-2">{{ $trip->title }}</p>
            </div>
        </div>
    </div>

    {{-- The traveller, and what they need to turn up. --}}
    <div class="bg-pine text-cream px-5 sm:px-6 pb-6">
        <p class="text-[10px] uppercase tracking-[0.09em] text-cream/70 font-semibold">Traveller</p>
        <p class="tracking-tight font-semibold text-2xl leading-tight truncate">{{ $participant->fullName() }}</p>

        <dl class="grid grid-cols-2 gap-x-6 gap-y-4 mt-5 text-sm">
            <div class="min-w-0">
                <dt class="text-[10px] uppercase tracking-[0.09em] text-cream/70 font-semibold">Host</dt>
                <dd class="mt-1 flex items-center gap-2 font-semibold">
                    <span class="relative grid h-7 w-7 shrink-0 place-items-center overflow-hidden rounded-full bg-cream/15 text-[11px] font-bold ring-2 ring-cream/25">
                        @if($host->avatar_url)
                            <img src="{{ $host->avatar_url }}" alt="" class="absolute inset-0 h-full w-full object-cover">
                        @else
                            {{ $host->initials }}
                        @endif
                    </span>
                    <span class="truncate">{{ $host->name }}</span>
                </dd>
            </div>
            <div class="min-w-0">
                <dt class="text-[10px] uppercase tracking-[0.09em] text-cream/70 font-semibold">Departs</dt>
                <dd class="mt-1 font-semibold truncate">{{ $departure->starts_at->format('D, j M Y') }}</dd>
            </div>

            {{-- Several pickups, each with its time, take the whole width and none is cut short. A trip with none keeps the old single cell. --}}
            @if($pickups->isNotEmpty())
                <div class="col-span-2 min-w-0">
                    <dt class="text-[10px] uppercase tracking-[0.09em] text-cream/70 font-semibold">Meet at</dt>
                    <dd class="mt-1"><x-meet-spots :trip="$trip" :pickups="$pickups" class="font-semibold" /></dd>
                </div>
            @else
                <div class="min-w-0">
                    <dt class="text-[10px] uppercase tracking-[0.09em] text-cream/70 font-semibold">Meet at</dt>
                    <dd class="mt-1 font-semibold truncate">{{ $trip->meetup_point ?: '—' }}</dd>
                </div>
            @endif
        </dl>
    </div>

    {{-- The perforation. Two notches and a dashed rule: the one bit of skeuomorphism here, and
         the reason the thing reads as a ticket at a glance. --}}
    <div class="relative bg-pine">
        <div class="absolute -left-3 top-1/2 -translate-y-1/2 w-6 h-6 rounded-full bg-canvas print:bg-white" aria-hidden="true"></div>
        <div class="absolute -right-3 top-1/2 -translate-y-1/2 w-6 h-6 rounded-full bg-canvas print:bg-white" aria-hidden="true"></div>
        <div class="border-t-2 border-dashed border-cream/25 mx-6"></div>
    </div>

    <div class="bg-pine px-5 sm:px-6 pb-6 pt-6 flex flex-col items-center">
        {{-- object-contain, never object-cover: cropping a QR clips its alignment squares and the
             thing stops scanning, which you only discover at the trailhead. The corners are the host's colour and sit in the
             white around the code, clear of every module, like the frame of a camera finder. --}}
        <div class="relative rounded-3xl bg-white p-5 shadow-[0_14px_34px_-16px_rgba(0,0,0,.55)] print:shadow-none">
            @foreach(['top-3 left-3 border-t-[3px] border-l-[3px] rounded-tl-xl', 'top-3 right-3 border-t-[3px] border-r-[3px] rounded-tr-xl', 'bottom-3 left-3 border-b-[3px] border-l-[3px] rounded-bl-xl', 'bottom-3 right-3 border-b-[3px] border-r-[3px] rounded-br-xl'] as $corner)
                <span class="absolute h-5 w-5 {{ $corner }}" style="border-color: {{ $accent }}" aria-hidden="true"></span>
            @endforeach
            <img src="{{ $qr }}" alt="Check-in code for {{ $participant->fullName() }}"
                 class="{{ $compact ? 'w-44 h-44 sm:w-52 sm:h-52' : 'w-56 h-56 sm:w-64 sm:h-64' }} object-contain">
        </div>

        {{-- The code in type, because a camera cannot always read a screen and iOS Safari has no
             BarcodeDetector — typing it in is the path that always works. --}}
        <p class="mt-4 rounded-full bg-cream/10 px-4 py-1.5 font-mono text-base font-semibold tracking-[0.12em] text-cream">{{ $participant->pass_code }}</p>
        <p class="text-[11px] text-cream/70 mt-2 text-center">Show this to {{ $host->name }} at the meeting point</p>

        <div class="print:hidden mt-4 flex flex-wrap items-center justify-center gap-2">
            <a href="{{ $qr }}" download="joinr-pass-{{ $participant->pass_code }}.png"
               dusk="download-pass-{{ $participant->id }}"
               class="inline-flex items-center justify-center gap-2 rounded-full bg-cream/15 hover:bg-cream/25 text-cream px-4 min-h-[44px] text-sm font-semibold transition-colors">
                <svg viewBox="0 0 24 24" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12M7 11l5 5 5-5M5 21h14"/></svg>
                Save the code
            </a>
            {{ $slot }}
        </div>
    </div>
</article>
