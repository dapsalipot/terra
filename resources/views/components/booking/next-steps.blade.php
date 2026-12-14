@props([
    // The host confirms each booking first, so the joiner was accepted rather than booked at once.
    'manual' => false,
    // Proof of payment is with the host, who has not looked at it yet.
    'proofSent' => false,
    'host',
])

{{--
    Where a booking stands on the way to a QR pass, for someone who has just been given a seat: booked, pay, send proof, pass. The page shows it
    only until the first payment is in (see reservations/show), and the words under it are for the step they are on, so a newcomer learns that
    they pay the host themselves and then send proof, in that order.

    Short labels in a row rather than a list: five steps in sentences would push the payment off a phone's first screen. The circle says where
    they are by its look, and aria-current says it to a screen reader; a finished step also says "(done)" there, as the check is only drawn.
--}}
@php($steps = \App\Support\BookingSteps::for($manual, $proofSent, $host))
@php($now = collect($steps)->firstWhere('state', \App\Support\BookingSteps::NOW))

<div {{ $attributes->class('max-w-xl') }} dusk="next-steps">
    <ol class="flex" aria-label="What happens next">
        @foreach($steps as $step)
            @php($state = $step['state'])
            <li class="relative flex-1 px-0.5 text-center" @if($state === 'now') aria-current="step" @endif dusk="step-{{ $step['key'] }}">
                {{-- The line from the step before: it starts at that step's middle and ends at this one's, and is filled once this step is reached. --}}
                @unless($loop->first)
                    <span class="absolute -left-1/2 top-3 h-0.5 w-full {{ $state === 'next' ? 'bg-ink/15' : 'bg-pine' }}" aria-hidden="true"></span>
                @endunless
                <span class="relative mx-auto grid h-6 w-6 place-items-center rounded-full text-xs font-semibold tabular-nums
                             {{ match ($state) { 'done' => 'bg-pine text-cream', 'now' => 'bg-white text-pine ring-2 ring-pine', default => 'bg-white text-ink/70 ring-1 ring-ink/30' } }}"
                      aria-hidden="true">
                    @if($state === 'done')
                        <svg viewBox="0 0 24 24" class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.6l4.6 4.6L19 7.4"/></svg>
                    @else
                        {{ $loop->iteration }}
                    @endif
                </span>
                <span class="mt-1.5 block text-xs leading-4 {{ $state === 'now' ? 'font-semibold text-ink' : 'text-ink/70' }}">{{ $step['label'] }}@if($state === 'done')<span class="sr-only"> (done)</span>@endif</span>
            </li>
        @endforeach
    </ol>

    @if($now)
        <p class="mt-3 text-sm leading-relaxed text-ink/75"><b class="font-semibold text-ink">Now:</b> {{ $now['note'] }}</p>
    @endif

    {{-- On the last step there is nothing left to do here until the host has looked. Not for a guest with the link, who has no dashboard. --}}
    @if($now && $now['key'] === 'pass')
        @auth
            <a href="{{ route('dashboard') }}" dusk="to-dashboard"
               class="mt-4 flex min-h-[52px] w-full items-center justify-center rounded-full bg-pine text-[15px] font-semibold text-cream transition-colors hover:bg-pine/90">
                Go to dashboard
            </a>
        @endauth
    @endif
</div>
