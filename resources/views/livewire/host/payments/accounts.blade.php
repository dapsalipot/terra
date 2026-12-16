{{-- The Accounts tab: where joiners send money, and the currency prices are in. See the notes on Payments for why the fields are deferred. --}}
<form wire:submit="save" class="space-y-6">
    <div class="flex flex-wrap items-center gap-x-4 gap-y-2" dusk="payout-state">
        @if($paymentsReady)
            <span class="inline-flex items-center gap-1.5 rounded-full bg-moss/12 px-3 py-1.5 text-sm font-semibold text-pine">
                <svg viewBox="0 0 24 24" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.6l4.6 4.6L19 7.4"/></svg>
                Ready to receive payments
            </span>
            <span class="text-sm text-ink/65">Your trips can show to joiners.</span>
        @else
            <span class="inline-flex items-center gap-1.5 rounded-full bg-terra/10 px-3 py-1.5 text-sm font-semibold text-terra-deep">
                <svg viewBox="0 0 24 24" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7.5v5.5M12 16.4v.1"/></svg>
                Required to go live
            </span>
            <span class="text-sm text-ink/70">
                Your trips stay hidden until one account below is on and has a method, an account number and the name on the account.
                @if($publishedCount > 0)
                    {{ $publishedCount }} published {{ \Illuminate\Support\Str::plural('trip', $publishedCount) }} {{ $publishedCount === 1 ? 'is' : 'are' }} waiting on this.
                @endif
            </span>
        @endif
    </div>

    <section aria-labelledby="payout-accounts-title">
        {{-- The "?" opens its line on a row of its own at the end (it is order-last), so the title, the "?" and the quiet line keep their places. --}}
        <div class="flex flex-wrap items-baseline gap-x-2.5 gap-y-0.5">
            <h2 id="payout-accounts-title" class="text-base font-semibold leading-6 tracking-tight">Payout accounts</h2>
            <x-hint term="payout-accounts" />
            <p class="basis-full text-[13px] leading-5 text-ink-soft sm:ml-auto sm:basis-auto">Joiners are shown the ones that are on, in this order.</p>
        </div>

        {{-- Suggestions, not a list to be held to: a host's own wording ("BPI Savings") still wins. --}}
        <datalist id="payout-brands">
            @foreach(collect(\App\Support\PaymentBrands::CATALOG)->pluck(0)->unique() as $brand)
                <option value="{{ $brand }}">
            @endforeach
        </datalist>

        @if(count($payment_methods))
            <div class="mt-3 grid gap-4 xl:grid-cols-2" dusk="payout-accounts">
            @foreach($payment_methods as $i => $m)
                @php($blank = ! filled($m['label'] ?? null) && ! filled($m['detail'] ?? null) && ! filled($m['name'] ?? null))
                @php($lacking = \App\Support\PaymentDetails::lacking($m))
                @php($on = \App\Support\PaymentDetails::isActive($m))
                <div @class(['card p-5', 'bg-canvas/60' => ! $on]) wire:key="pm-{{ $i }}" dusk="payout-{{ $i }}">
                    <div class="flex items-center gap-3.5">
                        @if(filled($m['label'] ?? null))
                            <span @class(['contents', 'opacity-50' => ! $on])><x-pay-tile :label="$m['label']" /></span>
                        @else
                            <span class="grid place-items-center w-10 h-10 rounded-lg shrink-0 bg-ink/[.06] text-ink/50" aria-hidden="true">
                                <svg viewBox="0 0 24 24" class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7.5h16a2 2 0 0 1 2 2V18a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2zM3 7.5l11-3.2v3.2M16.5 14h.01"/></svg>
                            </span>
                        @endif
                        <div class="min-w-0 flex-1">
                            <p class="font-semibold truncate">{{ filled($m['label'] ?? null) ? $m['label'] : 'New account' }}</p>
                            @if(! $on)
                                <p class="text-sm text-ink/70">Off. Joiners do not see it.</p>
                            @elseif($lacking === [])
                                <p class="inline-flex items-center gap-1 text-sm font-semibold text-pine">
                                    <svg viewBox="0 0 24 24" class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.6l4.6 4.6L19 7.4"/></svg>
                                    Ready for joiners
                                </p>
                            @elseif(! $blank)
                                <p class="text-sm font-semibold text-terra-deep">Still needed: {{ implode(', ', $lacking) }}</p>
                            @else
                                <p class="text-sm text-ink/65">Not filled in yet</p>
                            @endif
                        </div>
                        {{-- On or off, so an account can be kept without being shown. It takes effect on Save, like the fields below. --}}
                        <button type="button" role="switch" aria-checked="{{ $on ? 'true' : 'false' }}" wire:click="togglePaymentMethod({{ $i }})" dusk="payout-{{ $i }}-toggle"
                                aria-label="{{ filled($m['label'] ?? null) ? $m['label'] : 'This account' }} is shown to joiners"
                                class="group grid h-11 w-14 shrink-0 place-items-center rounded-lg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss/60">
                            <span @class(['relative h-6 w-11 rounded-full transition-colors', 'bg-pine' => $on, 'bg-ink/30' => ! $on])>
                                <span @class(['absolute top-0.5 h-5 w-5 rounded-full bg-white shadow transition-transform', 'translate-x-[22px]' => $on, 'translate-x-0.5' => ! $on])></span>
                            </span>
                        </button>
                        @if(! $blank || count($payment_methods) > 1)
                            <button type="button" wire:click="removePaymentMethod({{ $i }})" aria-label="Remove {{ filled($m['label'] ?? null) ? $m['label'] : 'this account' }}"
                                    class="grid place-items-center w-11 h-11 -mr-2 shrink-0 rounded-lg text-ink/65 hover:text-terra-deep hover:bg-ink/5">
                                <svg viewBox="0 0 24 24" class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
                            </button>
                        @endif
                    </div>

                    <div class="mt-4 grid sm:grid-cols-[minmax(0,1fr)_minmax(0,1.3fr)] gap-x-4 gap-y-4">
                        <label class="block">
                            <span class="field-label">Method</span>
                            <input wire:model="payment_methods.{{ $i }}.label" type="text" list="payout-brands" placeholder="GCash, a bank or a wallet" dusk="payout-{{ $i }}-label" class="field">
                            @error('payment_methods.'.$i.'.label')<p class="text-terra-deep text-sm mt-1.5">{{ $message }}</p>@enderror
                        </label>
                        <label class="block">
                            <span class="field-label">Account number</span>
                            <input wire:model="payment_methods.{{ $i }}.detail" type="text" inputmode="text" placeholder="0917 000 0000" dusk="payout-{{ $i }}-detail" class="field tabular-nums">
                            @error('payment_methods.'.$i.'.detail')<p class="text-terra-deep text-sm mt-1.5">{{ $message }}</p>@enderror
                        </label>
                        <label class="block sm:col-span-2">
                            <span class="field-label">Account name</span>
                            {{-- The name on the account, so a joiner can check the e-wallet's confirmation screen matches before they send anything. --}}
                            <input wire:model="payment_methods.{{ $i }}.name" type="text" autocomplete="off" placeholder="As it appears on the account" dusk="payout-{{ $i }}-name" class="field">
                            <span class="block mt-1.5 text-sm text-ink/65">Joiners check this against the confirmation screen before they send anything.</span>
                            @error('payment_methods.'.$i.'.name')<p class="text-terra-deep text-sm mt-1.5">{{ $message }}</p>@enderror
                        </label>
                    </div>

                    {{-- A QR is a convenience and never required: joiners scan it instead of typing a number. --}}
                    <div class="mt-4 flex flex-wrap items-center gap-x-4 gap-y-3">
                        @if($m['qr'] ?? null)
                            <div class="flex items-center gap-3">
                                <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($m['qr']) }}"
                                     alt="{{ $m['label'] ?? '' }} QR code" class="w-16 h-16 rounded-lg object-cover border border-ink/10">
                                <button type="button" wire:click="removeQr({{ $i }})" class="con-btn con-btn-danger">Remove QR</button>
                            </div>
                        @endif
                        <div class="flex-1 min-w-[14rem]">
                            <x-upload wire:model="payment_qr.{{ $i }}" label="" :multiple="false" :max="1" compact
                                      :prompt="($m['qr'] ?? null) ? 'Replace the QR code' : 'Add a QR code'" sub="optional" />
                            @error('payment_qr.'.$i)<p class="text-terra-deep text-sm mt-1.5">{{ $message }}</p>@enderror
                        </div>
                    </div>
                </div>
            @endforeach
            </div>
        @else
            <p class="mt-3 rounded-2xl border border-dashed border-ink/15 px-5 py-8 text-center text-sm text-ink-soft">No accounts yet. Joiners need at least one to pay you.</p>
        @endif

        <button type="button" wire:click="addPaymentMethod" dusk="add-payment-method"
                class="mt-4 inline-flex items-center gap-2 rounded-xl border border-dashed border-ink/25 px-4 min-h-[44px] text-sm font-semibold text-ink/70 hover:border-moss hover:text-pine transition-colors">
            <svg viewBox="0 0 24 24" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
            {{ count($payment_methods) ? 'Add another account' : 'Add an account' }}
        </button>
    </section>

    <x-card title="Trip prices" sub="The currency your trips are priced in, as a three-letter code." lift>
        <label class="block w-28">
            <span class="field-label">Currency</span>
            <input wire:model="currency" type="text" maxlength="3" autocapitalize="characters" class="field uppercase tracking-wide">
        </label>
        @error('currency')<p class="mt-1.5 text-terra-deep text-sm">{{ $message }}</p>@enderror
    </x-card>

    <div class="flex flex-wrap items-center gap-x-5 gap-y-3 border-t border-ink/10 pt-6 pb-4">
        <button type="submit" dusk="save-payments" wire:loading.attr="disabled"
                class="rounded-full bg-pine text-cream px-8 min-h-[48px] font-semibold hover:bg-pine/90 transition-colors">
            <span wire:loading.remove wire:target="save">Save changes</span>
            <span wire:loading wire:target="save">Saving…</span>
        </button>
        <p class="text-sm text-ink/65">Joiners see the new details as soon as you save.</p>
        @if(auth()->user()->hostProfile?->isVerified())
            <p class="basis-full text-sm text-terra-deep">Changing where money is sent removes your verified tick until it is checked again.</p>
        @endif
    </div>
</form>
