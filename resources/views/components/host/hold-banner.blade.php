@props([
    // What PaymentDetails::missing() says is still lacking.
    'missing' => ['payment method'],
    // How many of the host's trips are published but hidden for now. 0 on the review step, where the trip is not yet one.
    'published' => 0,
    // The wizard's review step speaks of "this trip"; elsewhere it speaks of the host's trips.
    'about' => 'trips',
])

{{--
    The reason a host's trips are not showing, and the one thing that fixes it.

    A joiner pays the host directly, so a trip with nowhere to send the money is held back from every list
    until the host has saved a payment method with a name, a number and the name on the account. Held quietly,
    that looks like a bug; said plainly, with a button, it is a step. The same banner sits on the dashboard,
    the trips list and the wizard's review step so the answer is the same wherever the host meets the question.
--}}
<div role="status" dusk="hold-banner" {{ $attributes->class('mb-6 rounded-2xl border border-terra/30 bg-terra/[.07] p-5 sm:flex sm:items-center sm:gap-5') }}>
    <span class="mb-3 sm:mb-0 grid place-items-center w-11 h-11 rounded-full bg-terra/[.14] text-terra-deep shrink-0" aria-hidden="true">
        <svg viewBox="0 0 24 24" class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M3.5 9.5h17M5 6h14a1.5 1.5 0 0 1 1.5 1.5v9A1.5 1.5 0 0 1 19 18H5a1.5 1.5 0 0 1-1.5-1.5v-9A1.5 1.5 0 0 1 5 6zM7 14.5h4"/></svg>
    </span>
    <div class="min-w-0 flex-1">
        <p class="font-semibold text-ink">
            {{ $about === 'trip' ? 'This trip will not show until you add payment details' : ($published ? 'Your trips are not showing yet' : 'Add payment details before you go live') }}
        </p>
        <p class="mt-0.5 text-sm text-ink/70">
            Joiners pay you directly, so a trip only appears once it says where to send the money.
            @if($published)
                {{ $published }} published {{ \Illuminate\Support\Str::plural('trip', $published) }} {{ $published === 1 ? 'is' : 'are' }} hidden until then.
            @endif
            Still needed: {{ implode(', ', $missing) }}.
        </p>
    </div>
    {{-- Mid-wizard it opens beside the form, so a host fills the details in without leaving what they have typed. --}}
    @if($about === 'trip')
        <a href="{{ route('host.payments', ['tab' => 'accounts']) }}" target="_blank" rel="noopener" dusk="hold-banner-action"
           class="con-btn con-btn-primary mt-4 sm:mt-0 shrink-0">Add payment details<span class="sr-only"> (opens in a new tab)</span></a>
    @else
        <a href="{{ route('host.payments', ['tab' => 'accounts']) }}" wire:navigate dusk="hold-banner-action"
           class="con-btn con-btn-primary mt-4 sm:mt-0 shrink-0">Add payment details</a>
    @endif
</div>
