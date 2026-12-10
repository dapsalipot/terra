{{--
    The pricing step, a page of its own.

    It was a long card inside "The trip": the price, the payment plan, the deadlines and the early-bird windows as four things in one box,
    with the same weight, the same pill buttons and one run of labels. Here each is a numbered white card on a neutral grey, and each asks
    with the control that fits it: a big number for the price, two plan cards for how it is paid, a track of choices and a stepper for each
    deadline. The card that shows what a joiner will see comes last (beside the form on a very wide screen), so a host sees what they have
    promised before they promise it.

    A seat is confirmed on the spot unless the host asks to confirm each booking first, so a deadline is counted from the booking, or from the
    host's go-ahead when they confirm first, or falls a number of days before the trip. On a trip that confirms on the spot the one deadline that
    does something is the proof of payment: without it the seat is released.
    The down payment and the balance get their own clocks because they answer different questions: the first is "are you serious", the
    second is "are we going". Dates are worked out against the first trip date the form has, and every other date counts back the same way.
--}}
@php($money = fn ($v) => is_numeric($v) ? $currency.' '.number_format((float) $v) : '—')
@php($split = $deposit !== '' && is_numeric($deposit) && is_numeric($price) && (float) $deposit <= (float) $price)
@php($share = $split && (float) $price > 0 ? max(4, min(96, round((float) $deposit / (float) $price * 100))) : 30)
@php($ladder = $this->priceLadder())
@php($tripDay = $this->dayBefore(0))
@php($included = collect($inclusions)->pluck('label')->filter(fn ($label) => filled($label))->values())
@php($auto = $confirmMode === 'auto')

<h1 class="tracking-tight font-semibold text-3xl mb-1">Pricing</h1>
<p class="text-ink/65 mb-7">Set what a joiner pays and when. Joiners pay you directly, so joinr.ph never holds the money.</p>

<div dusk="pricing" class="rounded-3xl bg-fog p-3 sm:p-5 lg:p-6">
    <div class="mx-auto grid max-w-[68rem] items-start gap-4 2xl:grid-cols-[minmax(0,1fr)_21rem] 2xl:gap-6">
        <div class="min-w-0 space-y-4">

            {{-- ── 1 · The price ─────────────────────────────────────────────── --}}
            <x-pricing.section n="1" title="Price per person" sub="What each joiner pays in total.">
                <x-money-input wire:model.live="price" :currency="$currency" dusk="trip-price" />
                @error('price')<p class="text-terra text-sm mt-2">{{ $message }}</p>@enderror
            </x-pricing.section>

            {{-- ── 2 · How it is paid ────────────────────────────────────────── --}}
            <x-pricing.section n="2" title="How joiners pay" sub="All of it up front, or a down payment to hold a place and the rest later.">
                @php($plans = [
                    [
                        'dusk' => 'pay-full', 'title' => 'Pay in full', 'on' => $deposit === '', 'share' => 100, 'set' => '',
                        'line' => is_numeric($price) ? 'One payment of '.$money($price) : 'The whole price in one payment',
                    ],
                    [
                        'dusk' => 'pay-deposit', 'title' => 'Down payment', 'on' => $deposit !== '', 'share' => $share,
                        'set' => is_numeric($price) ? (string) round((float) $price * 0.3) : '500',
                        'line' => $split ? $money($deposit).' now, '.$money((float) $price - (float) $deposit).' later' : 'Hold a place now, pay the rest later',
                    ],
                ])
                <div role="group" aria-label="How joiners pay" class="grid gap-3 sm:grid-cols-2">
                    @foreach($plans as $plan)
                        <button type="button" @unless($plan['on']) wire:click="$set('deposit', '{{ $plan['set'] }}')" @endunless
                                aria-pressed="{{ $plan['on'] ? 'true' : 'false' }}" dusk="{{ $plan['dusk'] }}"
                                class="relative rounded-2xl p-4 text-left transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss/60
                                       {{ $plan['on'] ? 'bg-white ring-2 ring-pine' : 'bg-white ring-1 ring-ink/15 hover:ring-ink/35' }}">
                            {{-- What the joiner pays up front, as a share of the price. A picture of the split, not a control. --}}
                            <span class="flex h-2 w-full overflow-hidden rounded-full bg-moss/20" aria-hidden="true">
                                <span class="h-full rounded-full bg-moss" style="width: {{ $plan['share'] }}%"></span>
                            </span>
                            <span class="mt-3 block pr-7 font-semibold">{{ $plan['title'] }}</span>
                            <span class="mt-0.5 block text-sm text-ink-soft">{{ $plan['line'] }}</span>
                            @if($plan['on'])
                                <span class="absolute right-3.5 top-3.5 grid h-5 w-5 place-items-center rounded-full bg-pine text-cream" aria-hidden="true">
                                    <svg viewBox="0 0 24 24" class="h-3 w-3" fill="none" stroke="currentColor" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.6l4.6 4.6L19 7.4"/></svg>
                                </span>
                            @endif
                        </button>
                    @endforeach
                </div>

                @if($deposit !== '')
                    <div class="mt-5 border-t border-ink/10 pt-5">
                        <span class="field-label">How much holds a place</span>
                        <div class="flex flex-wrap gap-2">
                            @foreach([20, 30, 50] as $pct)
                                @php($amount = is_numeric($price) ? (string) round((float) $price * $pct / 100) : null)
                                @php($on = $amount !== null && $deposit === $amount)
                                <button type="button" @if($amount !== null) wire:click="$set('deposit', '{{ $amount }}')" @else disabled @endif
                                        aria-pressed="{{ $on ? 'true' : 'false' }}" dusk="deposit-{{ $pct }}"
                                        class="min-h-[52px] rounded-xl px-4 py-1.5 text-left transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss/60 disabled:opacity-60
                                               {{ $on ? 'bg-pine text-cream' : 'bg-white text-ink ring-1 ring-ink/15 hover:ring-ink/35' }}">
                                    <span class="block text-sm font-semibold leading-5">{{ $pct }}%</span>
                                    <span class="block text-xs leading-4 tabular-nums {{ $on ? 'text-cream/85' : 'text-ink-soft' }}">{{ $amount !== null ? $money($amount) : '—' }}</span>
                                </button>
                            @endforeach
                            <label class="flex h-[52px] min-w-[10.5rem] flex-1 items-center gap-2.5 rounded-xl bg-white px-3.5 ring-1 ring-ink/15 focus-within:ring-2 focus-within:ring-moss">
                                <span class="text-sm font-semibold text-ink/70">{{ $currency }}</span>
                                <input wire:model.live="deposit" type="text" inputmode="decimal" placeholder="500" dusk="deposit-amount"
                                       aria-label="Down payment in {{ $currency }}"
                                       class="h-11 min-w-0 flex-1 border-0 bg-transparent p-0 text-base font-semibold tabular-nums placeholder:text-ink/50 focus:ring-0">
                            </label>
                        </div>
                        @error('deposit')<p class="text-terra text-sm mt-2">{{ $message }}</p>@enderror
                        @if(is_numeric($deposit) && is_numeric($price) && (float) $deposit > (float) $price)
                            {{-- Live, not just on Continue: a host should not fill in three more parts before being told this figure is impossible. --}}
                            <p class="text-terra text-sm mt-2 font-semibold">
                                A down payment can't be more than the full price of {{ $money($price) }}.
                            </p>
                        @elseif(is_numeric($deposit) && is_numeric($price))
                            <p class="text-sm text-ink/70 mt-2">
                                Joiners pay <b>{{ $money($deposit) }}</b> to hold a place, then <b>{{ $money((float) $price - (float) $deposit) }}</b> later.
                            </p>
                        @endif
                    </div>
                @endif
            </x-pricing.section>

            {{-- ── 3 · How a booking is confirmed ────────────────────────────── --}}
            {{-- The default is the quick way: a joiner who books has a seat at once and a short time to prove they mean it. A host who wants to look at each person first can say so. --}}
            <x-pricing.section n="3" title="Confirming bookings" hint="auto-confirm" sub="How a joiner's registration becomes a seat.">
                <x-segmented :options="['auto' => 'Automatic', 'manual' => 'I confirm first']"
                             :value="$confirmMode" set="confirmMode" dusk="confirm-mode" label="How bookings are confirmed" />

                @if($auto)
                    <div class="mt-4" dusk="proof-window">
                        <div class="flex flex-wrap items-center gap-x-2.5">
                            <h3 class="font-semibold">Proof of payment due within</h3>
                            <x-hint term="proof-window" />
                        </div>
                        <div class="mt-2.5 flex flex-wrap items-center gap-2">
                            <x-presets :options="[24 => '1 day', 48 => '2 days', 72 => '3 days', 168 => '1 week']" :current="$proofHours" set="proofHours"
                                       dusk="proof-hours" label="Hours a joiner has to send proof of payment" />
                            <label class="inline-flex items-center gap-2 rounded-xl bg-white px-3 ring-1 ring-ink/15 focus-within:ring-2 focus-within:ring-moss">
                                <input wire:model.live="proofHours" type="text" inputmode="numeric" placeholder="48" dusk="proof-hours-input"
                                       aria-label="Hours a joiner has to send proof of payment"
                                       class="h-11 w-14 border-0 bg-transparent p-0 text-center text-base font-semibold tabular-nums placeholder:text-ink/50 focus:ring-0">
                                <span class="text-sm text-ink/70">hours</span>
                            </label>
                        </div>
                        @error('proofHours')<p class="text-terra text-sm mt-2">{{ $message }}</p>@enderror
                        <p class="mt-2.5 text-sm text-ink/70" dusk="confirm-auto-note">
                            @if(is_numeric($proofHours) && (int) $proofHours > 0)
                                Someone who books has their seat straight away, and <b>{{ \App\Support\PaymentTerms::describeHours((int) $proofHours) }}</b> to send proof of
                                {{ $deposit !== '' ? 'their down payment' : 'payment' }}. If none comes, the registration is revoked and the seat goes back on sale.
                            @else
                                Someone who books has their seat straight away, and this long to send proof of
                                {{ $deposit !== '' ? 'their down payment' : 'payment' }}. If none comes, the registration is revoked and the seat goes back on sale.
                            @endif
                        </p>
                    </div>
                @else
                    <p class="mt-3.5 text-sm text-ink/70" dusk="confirm-manual-note">
                        Every booking is a request. You confirm it on the roster, and only then does the joiner see how to pay. A request you don't answer within a day lapses.
                    </p>
                @endif
            </x-pricing.section>

            {{-- ── 4 · When it is due ────────────────────────────────────────── --}}
            <x-pricing.section n="4" title="Payment deadlines" optional :sub="$auto ? 'A late booking is flagged on your roster and you decide what to do about it. Only a proof of payment that never comes, above, releases a seat by itself.' : 'Nobody is cancelled automatically. A late booking is flagged on your roster and you decide what to do about it.'">
                @php($terms = collect([
                    ['key' => 'downpayment', 'label' => 'Down payment due', 'show' => $deposit !== ''],
                    ['key' => 'full', 'label' => $deposit !== '' ? 'Balance due' : 'Full payment due', 'show' => true],
                ])->where('show'))

                @foreach($terms as $term)
                    @php($mode = $term['key'].'DueMode')
                    @php($hours = $term['key'].'DueHours')
                    @php($days = $term['key'].'DueDays')

                    <div dusk="terms-{{ $term['key'] }}" @class(['mt-6 border-t border-ink/10 pt-6' => ! $loop->first])>
                        {{-- The title and what it comes to, in one row where there is room and one under the other where there is not. --}}
                        <div class="mb-2.5 flex flex-wrap items-baseline justify-between gap-x-3 gap-y-0.5">
                            <h3 class="font-semibold">{{ $term['label'] }}</h3>
                            <p class="text-sm text-ink-soft">{{ ucfirst($this->dueWords($term['key'])) }}</p>
                        </div>

                        <x-segmented :options="['none' => 'No deadline', 'relative' => $auto ? 'After they book' : 'After I confirm', 'tripday' => 'On trip day', 'before' => 'Before the trip']"
                                     :value="$this->$mode" :set="$mode" :dusk="$term['key']" :label="$term['label']" />

                        @if($this->$mode === 'relative')
                            <div class="mt-3.5">
                                <div class="flex flex-wrap items-center gap-2">
                                    <x-presets :options="[24 => '1 day', 48 => '2 days', 72 => '3 days', 168 => '1 week']" :current="$this->$hours" :set="$hours"
                                               :dusk="$term['key'].'-hours'" :label="$term['label'].($auto ? ', hours after they book' : ', hours after you confirm')" />
                                    <label class="inline-flex items-center gap-2 rounded-xl bg-white px-3 ring-1 ring-ink/15 focus-within:ring-2 focus-within:ring-moss">
                                        <input wire:model.live="{{ $hours }}" type="text" inputmode="numeric" placeholder="48" dusk="{{ $term['key'] }}-hours"
                                               aria-label="{{ $term['label'] }}{{ $auto ? ', hours after they book' : ', hours after you confirm' }}"
                                               class="h-11 w-14 border-0 bg-transparent p-0 text-center text-base font-semibold tabular-nums placeholder:text-ink/50 focus:ring-0">
                                        <span class="text-sm text-ink/70">hours</span>
                                    </label>
                                </div>
                                @error($hours)<p class="text-terra text-sm mt-2">{{ $message }}</p>@enderror
                                {{-- One line under the picks: what the clock starts from, and once there is a figure, what it comes to. --}}
                                <p class="mt-2 text-sm text-ink/70" dusk="{{ $term['key'] }}-relative-note">
                                    @if(is_numeric($this->$hours) && (int) $this->$hours > 0)
                                        That's <b>{{ \App\Support\PaymentTerms::describeHours((int) $this->$hours) }}</b> from the moment {{ $auto ? 'someone books' : 'you accept someone' }}.
                                    @else
                                        Counted from the moment {{ $auto ? 'someone books' : 'you accept someone' }}. Pick one or type your own.
                                    @endif
                                </p>
                            </div>
                        @elseif($this->$mode === 'tripday')
                            <p class="mt-3 text-sm text-ink/75" dusk="{{ $term['key'] }}-tripday-note">Due by the end of the day each date starts.</p>
                        @elseif($this->$mode === 'before')
                            <div class="mt-3.5">
                                <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                                    <x-stepper :model="$days" :value="$this->$days" :min="1" :max="365" :start="7" :dusk="$term['key'].'-days'"
                                               :label="$term['label'].', days before the trip'" />
                                    <span class="text-sm text-ink/70">days before the trip</span>
                                </div>
                                <x-presets class="mt-2.5" :options="[3 => '3 days', 7 => '7 days', 14 => '14 days', 30 => '30 days']" :current="$this->$days" :set="$days"
                                           :dusk="$term['key'].'-days'" :label="$term['label'].', quick picks'" />
                                @error($days)<p class="text-terra text-sm mt-2">{{ $message }}</p>@enderror
                                <p class="mt-2.5 text-sm text-ink/70" dusk="{{ $term['key'] }}-before-note">
                                    Due by the end of that day, counted for each date. Someone who {{ $auto ? 'books' : 'is confirmed' }} after it has gone gets a day {{ $auto ? 'from booking' : 'from your go-ahead' }}.
                                    @if($on = $this->dayBefore($this->$days))
                                        <span class="block mt-1">That's <b>{{ $on }}</b> for your {{ $tripDay }} trip.</span>
                                    @endif
                                </p>
                            </div>
                        @endif
                    </div>
                @endforeach
            </x-pricing.section>

            {{-- ── 5 · Early-bird windows ────────────────────────────────────── --}}
            {{-- A rate that expires on its own beats one the host has to remember to change. No window means the one price above applies. --}}
            <x-pricing.section n="5" title="Early-bird prices" optional hint="early-bird" sub="Charge less for booking early. Whichever window covers the day a joiner books is the price they pay.">
                <div class="space-y-4">
                    @foreach($priceTiers as $i => $tier)
                        @php($windowName = filled($tier['label'] ?? '') ? $tier['label'] : 'Window '.($i + 1))
                        <div wire:key="tier-{{ $i }}" dusk="tier-{{ $i }}" x-data="{ start: @js(filled($tier['from_days'] ?? '')) }"
                             class="rounded-2xl p-3.5 ring-1 ring-ink/10 sm:p-5">
                            <div class="flex items-center justify-between gap-3">
                                <p class="min-w-0 truncate font-semibold">{{ $windowName }}</p>
                                <button type="button" wire:click="removeTier({{ $i }})" aria-label="Remove {{ $windowName }}"
                                        class="-my-2 -mr-2.5 grid h-11 w-11 shrink-0 place-items-center rounded-lg text-ink/65 hover:bg-ink/5 hover:text-terra focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss/60">
                                    <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
                                </button>
                            </div>

                            <div class="mt-3 grid gap-3 sm:grid-cols-[minmax(0,1fr)_11rem]">
                                <label class="block">
                                    <span class="field-label">Name</span>
                                    <input wire:model.live="priceTiers.{{ $i }}.label" type="text" placeholder="Early bird" dusk="tier-{{ $i }}-label" class="field">
                                    @error('priceTiers.'.$i.'.label')<p class="text-terra text-xs mt-1">{{ $message }}</p>@enderror
                                </label>
                                <label class="block">
                                    <span class="field-label">Price</span>
                                    <span class="relative block">
                                        <span class="pointer-events-none absolute inset-y-0 left-4 grid place-items-center text-sm font-semibold text-ink/70" aria-hidden="true">{{ $currency }}</span>
                                        <input wire:model.live="priceTiers.{{ $i }}.amount" type="text" inputmode="decimal" placeholder="2,000" dusk="tier-{{ $i }}-amount"
                                               class="field pl-14 font-semibold tabular-nums">
                                    </span>
                                    @error('priceTiers.'.$i.'.amount')<p class="text-terra text-xs mt-1">{{ $message }}</p>@enderror
                                </label>
                            </div>

                            <div class="mt-4">
                                <span class="field-label">Ends</span>
                                <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                                    <x-stepper :model="'priceTiers.'.$i.'.until_days'" :value="$tier['until_days'] ?? ''" :min="0" :max="365" :start="30"
                                               :dusk="'tier-'.$i.'-until'" :label="$windowName.' ends, days before the trip'" />
                                    <span class="text-sm text-ink/70">days before</span>
                                </div>
                                <x-presets class="mt-2.5" :options="[60 => '60 days', 30 => '30 days', 14 => '14 days', 7 => '7 days']" :current="$tier['until_days'] ?? ''"
                                           :set="'priceTiers.'.$i.'.until_days'" :dusk="'tier-'.$i.'-until'" :label="'Quick picks for when '.$windowName.' ends'" />
                                @error('priceTiers.'.$i.'.until_days')<p class="text-terra text-xs mt-2">{{ $message }}</p>@enderror
                                @if($on = $this->dayBefore($tier['until_days'] ?? ''))
                                    <p class="mt-2 text-sm text-ink/70">That's <b>{{ $on }}</b> for your {{ $tripDay }} trip.</p>
                                @endif
                            </div>

                            <div class="mt-4 border-t border-ink/10 pt-3">
                                <p x-show="! start" x-cloak class="flex flex-wrap items-center gap-x-2 text-sm text-ink/70">
                                    {{ $i === 0 ? 'Starts when booking opens.' : 'Starts when the window above ends.' }}
                                    <button type="button" x-on:click="start = true"
                                            class="inline-flex min-h-[44px] items-center font-semibold text-pine underline underline-offset-4 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss/60">Set a start</button>
                                </p>
                                <div x-show="start" x-cloak>
                                    <span class="field-label">Starts</span>
                                    <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                                        <x-stepper :model="'priceTiers.'.$i.'.from_days'" :value="$tier['from_days'] ?? ''" :min="0" :max="365" :start="60"
                                                   :dusk="'tier-'.$i.'-from'" :label="$windowName.' starts, days before the trip'" />
                                        <span class="text-sm text-ink/70">days before</span>
                                        <button type="button" x-on:click="start = false; $wire.$set('priceTiers.{{ $i }}.from_days', '')"
                                                class="inline-flex min-h-[44px] items-center text-sm font-semibold text-pine underline underline-offset-4 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss/60">Start when it opens</button>
                                    </div>
                                    @error('priceTiers.'.$i.'.from_days')<p class="text-terra text-xs mt-2">{{ $message }}</p>@enderror
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>

                @if(count($priceTiers) < 6)
                    <button type="button" wire:click="addTier" dusk="add-tier"
                            class="{{ $priceTiers ? 'mt-4' : '' }} inline-flex min-h-[44px] items-center gap-2 rounded-xl border border-dashed border-ink/25 px-4 text-sm font-semibold text-ink/75 transition-colors hover:border-moss hover:text-pine focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss/60">
                        <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                        {{ $priceTiers ? 'Add another window' : 'Add an early-bird rate' }}
                    </button>
                @endif
            </x-pricing.section>
        </div>

        {{-- ── What joiners see ───────────────────────────────────────────────
             The price, what is in it, what they pay when and where it goes. It is the one dark surface on the page on purpose: everything
             else is something to fill in, and this is what it makes. --}}
        <aside class="overflow-hidden rounded-2xl bg-white shadow-[0_1px_2px_rgba(16,24,40,.05)] ring-1 ring-ink/[.07] 2xl:sticky 2xl:top-6"
               aria-label="Payment schedule for one joiner" dusk="payment-statement">
            <div class="bg-pine px-5 py-5 text-cream sm:px-6">
                <p class="text-[11px] font-semibold uppercase tracking-[0.09em] text-cream/80">What joiners see</p>
                <p class="mt-3 flex flex-wrap items-baseline gap-x-2">
                    <span class="text-4xl font-semibold tracking-tight tabular-nums">{{ $money($price) }}</span>
                    <span class="text-sm text-cream/80">per person</span>
                </p>
                <p class="mt-1 truncate text-sm text-cream/80">{{ $title ?: 'Your trip' }}</p>
            </div>

            @if($included->isNotEmpty())
                <div class="border-b border-ink/10 px-5 py-4 sm:px-6">
                    <p class="text-[11px] font-semibold uppercase tracking-[0.09em] text-ink/65">In the price</p>
                    <ul class="mt-2.5 flex flex-wrap gap-1.5">
                        @foreach($included->take(6) as $label)
                            <li class="inline-flex items-center gap-1.5 rounded-full bg-moss/10 px-3 py-1.5 text-sm font-semibold">
                                <svg viewBox="0 0 24 24" class="h-3 w-3 text-moss" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.6l4.6 4.6L19 7.4"/></svg>
                                {{ $label }}
                            </li>
                        @endforeach
                        @if($included->count() > 6)
                            <li class="inline-flex items-center rounded-full px-2 py-1.5 text-sm text-ink-soft">+{{ $included->count() - 6 }} more</li>
                        @endif
                    </ul>
                </div>
            @endif

            <div class="flex items-center justify-between gap-3 border-b border-ink/10 bg-ink/[.03] px-5 py-3 sm:px-6">
                <p class="text-[11px] font-semibold uppercase tracking-[0.09em] text-ink/65">Payment schedule</p>
                <p class="text-[11px] font-semibold uppercase tracking-[0.09em] text-ink/65">Per person</p>
            </div>

            <dl class="divide-y divide-ink/10 px-5 sm:px-6">
                @foreach($split
                    ? [['Down payment', 'Holds a place', 'downpayment', (float) $deposit], ['Balance', 'The rest of the price', 'full', (float) $price - (float) $deposit]]
                    : [['Full payment', 'Paid in one go', 'full', is_numeric($price) ? (float) $price : null]]
                as [$what, $note, $key, $value])
                    <div class="flex items-start justify-between gap-4 py-3.5">
                        <div class="min-w-0">
                            <dt class="font-semibold">{{ $what }}</dt>
                            <dd class="text-sm text-ink-soft">{{ $note }} · {{ $this->dueWords($key) }}</dd>
                        </div>
                        <dd class="shrink-0 font-semibold tabular-nums">{{ $value === null ? '—' : $money($value) }}</dd>
                    </div>
                @endforeach
            </dl>

            <div class="flex items-baseline justify-between gap-4 border-t border-ink/30 px-5 py-3.5 sm:px-6">
                <p class="font-semibold">Total per person</p>
                <p class="text-xl font-semibold tabular-nums">{{ $money($price) }}</p>
            </div>

            <div class="border-t border-ink/10 px-5 py-4 sm:px-6" dusk="statement-confirm">
                <p class="text-[11px] font-semibold uppercase tracking-[0.09em] text-ink/65">Your seat</p>
                <p class="mt-1 text-sm text-ink/80">
                    @if($auto)
                        Confirmed the moment you book.
                        @if(is_numeric($proofHours) && (int) $proofHours > 0)
                            Send proof of payment within {{ \App\Support\PaymentTerms::describeHours((int) $proofHours) }}, or it is released.
                        @endif
                    @else
                        A request until the host confirms it. Then you pay.
                    @endif
                </p>
            </div>

            @if($ladder)
                <div class="border-t border-ink/10 px-5 py-4 sm:px-6" dusk="price-ladder">
                    <p class="text-[11px] font-semibold uppercase tracking-[0.09em] text-ink/65">Price by booking day</p>
                    <ol class="mt-1 divide-y divide-ink/10">
                        @foreach($ladder as $row)
                            <li class="flex items-start justify-between gap-4 py-2.5">
                                <div class="min-w-0">
                                    <p class="font-semibold">{{ $row['name'] }}</p>
                                    <p class="text-sm text-ink-soft">{{ ucfirst($row['when']) }}</p>
                                </div>
                                <p class="shrink-0 font-semibold tabular-nums">{{ $money($row['amount']) }}</p>
                            </li>
                        @endforeach
                    </ol>
                    @if($tripDay)
                        <p class="mt-1 text-sm text-ink-soft">Counted back from your first date, {{ $tripDay }}. Every other date counts back the same way.</p>
                    @endif
                </div>
            @endif

            <div class="border-t border-ink/10 bg-fog px-5 py-4 sm:px-6">
                <p class="text-[11px] font-semibold uppercase tracking-[0.09em] text-ink/65">Joiners pay to</p>
                @if($payTo)
                    <div class="mt-2.5 flex items-center gap-3">
                        <x-pay-tile :label="$payTo['label']" class="w-9 h-9" />
                        <div class="min-w-0 flex-1">
                            <p class="truncate font-semibold">{{ $payTo['label'] }}</p>
                            <p class="truncate text-sm text-ink/70">{{ $payTo['name'] }} · <span class="tabular-nums">{{ $payTo['detail'] }}</span></p>
                        </div>
                        <a href="{{ route('host.payments', ['tab' => 'accounts']) }}" target="_blank" rel="noopener"
                           class="-my-2 inline-flex min-h-[44px] shrink-0 items-center px-1 text-sm font-semibold text-pine underline underline-offset-4">Change<span class="sr-only"> payment details (opens in a new tab)</span></a>
                    </div>
                @else
                    <p class="mt-1.5 text-sm font-semibold text-terra-deep">Required before this trip shows to anyone.</p>
                    <a href="{{ route('host.payments', ['tab' => 'accounts']) }}" target="_blank" rel="noopener" dusk="statement-add-payment"
                       class="con-btn con-btn-primary mt-2.5">Add payment details<span class="sr-only"> (opens in a new tab)</span></a>
                @endif
            </div>
        </aside>
    </div>
</div>
