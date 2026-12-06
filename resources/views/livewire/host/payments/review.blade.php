{{-- One payment, opened: what was sent, the proof, the trip and the people it is for, and what to do about it. --}}
@php
    $r = $payment->reservation;
    $trip = $r->departure->trip;
    $m = $r->money();
    $state = $payment->state($r->latestPayment?->id === $payment->id);
    $manila = fn ($d) => $d?->timezone('Asia/Manila')->format('D j M Y, g:i A');
    $covered = $payment->participants->pluck('id')->all();
@endphp

<x-form-dialog close="closeReview" :title="$r->displayName()" :sub="$trip->title.' · '.$r->departure->starts_at->format('D j M Y')" dusk="payment-dialog">
    <div class="space-y-6">
        {{-- What was sent --}}
        <section aria-labelledby="pay-sent">
            <h3 id="pay-sent" class="mb-2 text-[11px] font-semibold uppercase tracking-[0.09em] text-ink/65">The payment</h3>
            <dl class="grid grid-cols-2 gap-x-4 gap-y-3 text-sm">
                <div><dt class="text-ink-soft">Status</dt><dd class="font-semibold">{{ ['pending' => 'Needs review', 'confirmed' => 'Confirmed', 'rejected' => 'Rejected', 'replaced' => 'Replaced by a newer proof'][$state] }}</dd></div>
                <div><dt class="text-ink-soft">Sent</dt><dd class="font-semibold">{{ $manila($payment->submitted_at) }}</dd></div>
                <div><dt class="text-ink-soft">Method</dt><dd class="font-semibold">{{ $payment->method ?: 'Not stated' }}</dd></div>
                <div><dt class="text-ink-soft">Reference</dt><dd class="break-all font-semibold tabular-nums">{{ $payment->reference_no ?: 'None given' }}</dd></div>
                @if($payment->confirmed_at)
                    <div><dt class="text-ink-soft">Amount recorded</dt><dd class="font-semibold tabular-nums">{{ $payment->amount !== null ? $money((float) $payment->amount) : 'Not recorded (an older payment)' }}</dd></div>
                    <div><dt class="text-ink-soft">Confirmed</dt><dd class="font-semibold">{{ $manila($payment->confirmed_at) }}</dd></div>
                    @if($payment->participants->isNotEmpty())
                        <div class="col-span-2"><dt class="text-ink-soft">Settles</dt><dd class="font-semibold">{{ $payment->participants->map->fullName()->implode(', ') }}</dd></div>
                    @endif
                @endif
                @if($payment->rejected_reason)
                    <div class="col-span-2"><dt class="text-ink-soft">Rejected because</dt><dd class="font-semibold">{{ $payment->rejected_reason }}</dd></div>
                @endif
            </dl>
        </section>

        {{-- The proof --}}
        <section aria-labelledby="pay-proof">
            <h3 id="pay-proof" class="mb-2 text-[11px] font-semibold uppercase tracking-[0.09em] text-ink/65">Proof of payment</h3>
            @if($payment->proof_image)
                <a href="{{ route('host.proof', $payment) }}" target="_blank" rel="noopener" dusk="proof-link"
                   class="block overflow-hidden rounded-xl border border-ink/10 bg-canvas focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss/60">
                    <img src="{{ route('host.proof', $payment) }}" alt="Proof of payment from {{ $r->displayName() }}" class="mx-auto max-h-72 w-auto object-contain">
                    <span class="sr-only">(opens full size in a new tab)</span>
                </a>
                <p class="mt-1.5 text-[13px] text-ink-soft">Tap the picture to open it full size.</p>
            @else
                <p class="rounded-xl border border-dashed border-ink/15 px-4 py-5 text-center text-sm text-ink-soft">No picture was sent{{ $payment->reference_no ? '. Check the reference against your account.' : ', and no reference either.' }}</p>
            @endif
        </section>

        {{-- The trip and the people --}}
        <section aria-labelledby="pay-booking">
            <h3 id="pay-booking" class="mb-2 text-[11px] font-semibold uppercase tracking-[0.09em] text-ink/65">The booking</h3>
            <dl class="grid grid-cols-2 gap-x-4 gap-y-3 text-sm">
                <div class="col-span-2">
                    <dt class="text-ink-soft">Trip</dt>
                    <dd class="font-semibold">
                        <a href="{{ route('trips.show', $trip) }}" target="_blank" rel="noopener" class="underline decoration-ink/25 underline-offset-4 hover:decoration-ink">{{ $trip->title }}<span class="sr-only"> (opens in a new tab)</span></a>
                        · {{ $r->departure->starts_at->format('D j M Y') }} · {{ $r->seatsLabel() }}
                    </dd>
                </div>
                <div><dt class="text-ink-soft">Booked by</dt><dd class="font-semibold">{{ $r->displayName() }}</dd></div>
                <div><dt class="text-ink-soft">Booking</dt><dd class="font-semibold capitalize">{{ str_replace('_', ' ', $r->status) }}</dd></div>
                @if($r->recipientEmail())<div class="min-w-0"><dt class="text-ink-soft">Email</dt><dd class="truncate font-semibold">{{ $r->recipientEmail() }}</dd></div>@endif
                @if($r->contact_phone ?: $r->guest_phone)<div><dt class="text-ink-soft">Phone</dt><dd class="font-semibold tabular-nums">{{ $r->contact_phone ?: $r->guest_phone }}</dd></div>@endif
                <div><dt class="text-ink-soft">Total</dt><dd class="font-semibold tabular-nums">{{ $money($m['total']) }}</dd></div>
                <div><dt class="text-ink-soft">Paid so far / still due</dt><dd class="font-semibold tabular-nums">{{ $money($m['paid']) }} / {{ $money($m['due']) }}</dd></div>
            </dl>

            @if($r->participants->isNotEmpty())
                <ul class="mt-4 divide-y divide-ink/10 rounded-xl border border-ink/10 text-sm" aria-label="Travellers">
                    @foreach($r->participants as $person)
                        @php($paid = $r->participantIsPaid($person))
                        <li class="flex min-h-[44px] items-center gap-3 px-3.5 py-2">
                            <span class="min-w-0 flex-1 truncate font-semibold">{{ $person->fullName() ?: 'Traveller' }}</span>
                            @if(in_array($person->id, $covered, true))<span class="text-xs text-ink-soft">covered by this payment</span>@endif
                            <span class="inline-flex shrink-0 rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $paid ? 'bg-moss/15 text-pine' : 'bg-terra/10 text-terra-deep' }}">{{ $paid ? 'Paid' : 'Unpaid' }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif

            <p class="mt-3 text-sm">
                <a href="{{ route('host.roster', $r->departure) }}" wire:navigate class="font-semibold text-pine underline-offset-4 hover:underline">Open this departure's roster</a>
            </p>
        </section>

        {{-- Accept or refuse --}}
        @if($actionable)
            <section aria-labelledby="pay-decide" class="space-y-4 border-t border-ink/10 pt-5">
                <h3 id="pay-decide" class="text-[11px] font-semibold uppercase tracking-[0.09em] text-ink/65">Your decision</h3>

                <label class="block">
                    <span class="field-label">How much arrived</span>
                    <div class="flex items-stretch overflow-hidden rounded-xl border border-ink/15 focus-within:border-moss focus-within:ring-1 focus-within:ring-moss">
                        <span class="grid place-items-center border-r border-ink/10 bg-ink/[.04] px-4 text-sm font-bold text-ink/70">{{ $currency }}</span>
                        <input wire:model="payAmount" type="text" inputmode="decimal" dusk="pay-amount" autofocus class="min-w-0 flex-1 border-0 px-4 py-3 text-xl tracking-tight focus:ring-0">
                    </div>
                    @error('payAmount')<span class="mt-1.5 block text-sm text-terra-deep" role="alert">{{ $message }}</span>@enderror
                </label>

                @if($r->participants->count() > 1)
                    <fieldset>
                        <legend class="field-label">Whose share this settles</legend>
                        <div class="space-y-1">
                            @foreach($r->participants as $person)
                                @continue($r->participantIsPaid($person))
                                <label class="flex min-h-[44px] items-center gap-3 rounded-lg px-1 text-sm font-semibold">
                                    <input type="checkbox" wire:model="payFor" value="{{ $person->id }}" class="h-5 w-5 rounded border-ink/30 text-pine focus:ring-moss">
                                    {{ $person->fullName() ?: 'Traveller' }}
                                </label>
                            @endforeach
                        </div>
                        <p class="mt-1 text-[13px] text-ink-soft">Leave none ticked if it covers everyone on the booking.</p>
                    </fieldset>
                @endif

                <label class="block">
                    <span class="field-label">If you reject it, tell the joiner why <span class="font-normal text-ink-soft">· optional</span></span>
                    <input wire:model="rejectReason" type="text" maxlength="200" dusk="reject-reason" placeholder="The reference does not match" class="field">
                </label>
            </section>
        @endif
    </div>

    <x-slot:footer>
        <button type="button" x-on:click="quit()" class="con-btn" dusk="close-payment">{{ $actionable ? 'Cancel' : 'Close' }}</button>
        @if($actionable)
            <button type="button" wire:click="rejectPayment" wire:loading.attr="disabled" wire:target="rejectPayment,confirmPayment" class="con-btn con-btn-danger" dusk="reject-payment">Reject</button>
            <button type="button" wire:click="confirmPayment" wire:loading.attr="disabled" wire:target="rejectPayment,confirmPayment" class="con-btn con-btn-primary" dusk="confirm-payment">Confirm payment</button>
        @endif
    </x-slot:footer>
</x-form-dialog>
