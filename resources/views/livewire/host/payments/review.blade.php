{{-- One payment, opened: what was sent, the proof, the trip and the people it is for, and what to do about it. --}}
@php
    $r = $payment->reservation;
    $trip = $r->departure->trip;
    $m = $r->money();
    $state = $payment->state($r->latestPayment?->id === $payment->id);
    $manila = fn ($d) => $d?->timezone('Asia/Manila')->format('D j M Y, g:i A');
    $short = fn ($d) => $d?->timezone('Asia/Manila')->format('j M, g:i A');
    $covered = $payment->participants->pluck('id')->all();
    $pill = [
        'pending' => ['Needs review', 'bg-terra/10 text-terra-deep'],
        'confirmed' => ['Confirmed', 'bg-moss/15 text-pine'],
        'rejected' => ['Rejected', 'bg-ink/[.07] text-ink/80'],
        'replaced' => ['Replaced by a newer proof', 'bg-ink/[.07] text-ink/70'],
    ][$state];
    // One small label style for every caption, so the values are what stands out. Figures are the biggest, names and words next, notes last.
    $caption = 'text-[11px] font-semibold uppercase tracking-[0.09em] text-ink/65';
    $phone = $r->contact_phone ?: $r->guest_phone;
    $email = $r->recipientEmail();
@endphp

<x-form-dialog close="closeReview" :title="$r->displayName()" :sub="$trip->title.' · '.$r->departure->starts_at->format('D j M Y')" dusk="payment-dialog">
    <div class="space-y-5">
        {{-- What was sent: its state and, once confirmed, the figure, then how it was sent --}}
        <section aria-label="The payment" class="rounded-2xl bg-canvas p-4 ring-1 ring-ink/10">
            <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
                <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $pill[1] }}">{{ $pill[0] }}</span>
                <span class="text-[13px] text-ink-soft">Sent {{ $short($payment->submitted_at) }}</span>
            </div>
            @if($payment->confirmed_at)
                <p class="mt-3 text-3xl font-semibold leading-none tracking-tight tabular-nums">{{ $payment->amount !== null ? $money((float) $payment->amount) : 'Not recorded' }}</p>
                <p class="mt-1.5 text-[13px] text-ink-soft">{{ $payment->amount !== null ? 'Amount recorded' : 'Amount not recorded (an older payment)' }} · confirmed {{ $short($payment->confirmed_at) }}</p>
            @endif
            <dl class="mt-3 grid grid-cols-2 divide-x divide-ink/10 border-t border-ink/10 pt-3 text-sm">
                <div class="min-w-0 pr-3"><dt class="{{ $caption }}">Method</dt><dd class="mt-1 font-semibold">{{ $payment->method ?: 'Not stated' }}</dd></div>
                <div class="min-w-0 pl-3"><dt class="{{ $caption }}">Reference</dt><dd class="mt-1 break-all font-semibold tabular-nums">{{ $payment->reference_no ?: 'None given' }}</dd></div>
            </dl>
            @if($payment->confirmed_at && $payment->participants->isNotEmpty())
                <p class="mt-3 text-sm"><span class="text-ink-soft">Settles</span> <span class="font-semibold">{{ $payment->participants->map->fullName()->implode(', ') }}</span></p>
            @endif
            @if($payment->rejected_reason)
                <p class="mt-3 text-sm text-terra-deep"><span class="font-semibold">Rejected because</span> {{ $payment->rejected_reason }}</p>
            @endif
        </section>

        {{-- The proof --}}
        <section aria-labelledby="pay-proof">
            <h3 id="pay-proof" class="mb-2 {{ $caption }}">Proof of payment</h3>
            @if($payment->proof_image)
                <a href="{{ route('host.proof', $payment) }}" target="_blank" rel="noopener" dusk="proof-link"
                   class="block overflow-hidden rounded-xl border border-ink/10 bg-canvas focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss/60">
                    <img src="{{ route('host.proof', $payment) }}" alt="Proof of payment from {{ $r->displayName() }}" class="mx-auto max-h-72 w-auto object-contain">
                    <span class="sr-only">(opens full size in a new tab)</span>
                </a>
                <p class="mt-1.5 text-[13px] text-ink-soft">Tap the picture to open it full size.</p>
            @else
                <p class="rounded-xl border border-dashed border-ink/15 px-4 py-3 text-center text-sm text-ink-soft">No picture was sent{{ $payment->reference_no ? '. Check the reference in your account.' : ', and no reference either.' }}</p>
            @endif
        </section>

        {{-- The trip and the people --}}
        <section aria-labelledby="pay-booking">
            <div class="mb-2 flex items-center justify-between gap-3">
                <h3 id="pay-booking" class="{{ $caption }}">The booking</h3>
                <span class="text-xs font-semibold capitalize text-ink/70">{{ str_replace('_', ' ', $r->status) }}</span>
            </div>
            <div class="rounded-2xl ring-1 ring-ink/10">
                <p class="px-4 pt-3 text-sm">
                    <a href="{{ route('trips.show', $trip) }}" target="_blank" rel="noopener" class="font-semibold underline decoration-ink/25 underline-offset-4 hover:decoration-ink">{{ $trip->title }}<span class="sr-only"> (opens in a new tab)</span></a>
                    <span class="text-ink-soft">· {{ $r->departure->starts_at->format('D j M Y') }} · {{ $r->seatsLabel() }}</span>
                </p>
                <dl class="mt-3 grid grid-cols-3 divide-x divide-ink/10 border-y border-ink/10 bg-canvas text-center">
                    <div class="px-2 py-2.5"><dt class="{{ $caption }}">Total</dt><dd class="mt-1 text-sm font-semibold tabular-nums">{{ $money($m['total']) }}</dd></div>
                    <div class="px-2 py-2.5"><dt class="{{ $caption }}">Paid</dt><dd class="mt-1 text-sm font-semibold tabular-nums">{{ $money($m['paid']) }}</dd></div>
                    <div class="px-2 py-2.5"><dt class="{{ $caption }}">Still due</dt><dd class="mt-1 text-sm font-semibold tabular-nums">{{ $money($m['due']) }}</dd></div>
                </dl>
                @if($email || $phone)
                    <ul class="space-y-0.5 px-2 py-2 text-sm" aria-label="Contact">
                        @if($email)
                            <li><a href="mailto:{{ $email }}" class="flex min-h-[44px] items-center gap-3 rounded-lg px-2 hover:bg-ink/5">
                                <svg viewBox="0 0 24 24" class="h-4 w-4 shrink-0 text-ink/60" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3.5" y="5.5" width="17" height="13" rx="2"/><path d="m4 7 8 6 8-6"/></svg>
                                <span class="min-w-0 truncate">{{ $email }}</span></a></li>
                        @endif
                        @if($phone)
                            <li><a href="tel:{{ preg_replace('/[^\d+]/', '', $phone) }}" class="flex min-h-[44px] items-center gap-3 rounded-lg px-2 tabular-nums hover:bg-ink/5">
                                <svg viewBox="0 0 24 24" class="h-4 w-4 shrink-0 text-ink/60" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a1 1 0 0 1-1 1A15 15 0 0 1 4 5a1 1 0 0 1 1-1z"/></svg>
                                {{ $phone }}</a></li>
                        @endif
                    </ul>
                @endif
                @if($r->participants->isNotEmpty())
                    <ul class="divide-y divide-ink/10 border-t border-ink/10 text-sm" aria-label="Travellers">
                        @foreach($r->participants as $person)
                            @php($paid = $r->participantIsPaid($person))
                            <li class="flex min-h-[44px] items-center gap-3 px-4 py-2">
                                <span class="min-w-0 flex-1 truncate font-semibold">{{ $person->fullName() ?: 'Traveller' }}</span>
                                @if(in_array($person->id, $covered, true))<span class="text-xs text-ink-soft">this payment</span>@endif
                                <span class="inline-flex shrink-0 rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $paid ? 'bg-moss/15 text-pine' : 'bg-terra/10 text-terra-deep' }}">{{ $paid ? 'Paid' : 'Unpaid' }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
            <p class="mt-3 text-sm">
                <a href="{{ route('host.roster', $r->departure) }}" wire:navigate class="font-semibold text-pine underline-offset-4 hover:underline">Open this departure's roster</a>
            </p>
        </section>

        {{-- Accept or refuse --}}
        @if($actionable)
            <section aria-labelledby="pay-decide" class="space-y-4 border-t border-ink/10 pt-5">
                <h3 id="pay-decide" class="{{ $caption }}">Your decision</h3>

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

    {{-- The corner X is the one way to close it. A payment already decided has nothing to do, so it has no footer at all. --}}
    @if($actionable)
        <x-slot:footer>
            <button type="button" wire:click="rejectPayment" wire:loading.attr="disabled" wire:target="rejectPayment,confirmPayment" class="con-btn con-btn-danger" dusk="reject-payment">Reject</button>
            <button type="button" wire:click="confirmPayment" wire:loading.attr="disabled" wire:target="rejectPayment,confirmPayment" class="con-btn con-btn-primary" dusk="confirm-payment">Confirm payment</button>
        </x-slot:footer>
    @endif
</x-form-dialog>
