{{--
    Payments: the host's money in three parts.

    Overview is how it is going, drawn: what arrived each month, what share of the bookings is paid, which trips and which methods
    brought it. Payments is every proof a joiner sent, newest first, for looking at, accepting or refusing, with the trip and the people
    behind each one a click away, so there is no need to go roster by roster. Accounts is where joiners send it.

    Accounts is the one part that gates the rest: until one account carries a method, an account number and the name on it, the
    host's trips are not shown to anyone. A banner says so on the other two parts until it is done.
--}}
@php($money = fn ($n) => $currency.' '.number_format($n, fmod((float) $n, 1.0) == 0.0 ? 0 : 2))
@php($pay = ['money' => $money])

<div>
    <x-page-header title="Payments" icon="M4.8 6.5h14.4a2 2 0 0 1 2 2v7a2 2 0 0 1-2 2H4.8a2 2 0 0 1-2-2v-7a2 2 0 0 1 2-2zM12 9.5a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5zM6.2 9.8h.01M17.8 14.2h.01"
                   sub="Joiners send money straight to you. joinr.ph never holds it." />

    <nav aria-label="Payments" class="-mt-1 mb-6 flex gap-1 overflow-x-auto border-b border-ink/10">
        @foreach(\App\Livewire\Host\Payments::TABS as $key => $label)
            <button type="button" wire:click="$set('tab', '{{ $key }}')" dusk="payments-tab-{{ $key }}" @if($tab === $key) aria-current="page" @endif
                    class="relative inline-flex min-h-[44px] shrink-0 items-center gap-2 px-4 text-sm font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss/60 {{ $tab === $key ? 'text-pine' : 'text-ink/70 hover:text-ink' }}">
                {{ $label }}
                @if($key === 'payments' && $pending > 0)
                    <span class="grid min-w-[22px] place-items-center rounded-full bg-terra px-1.5 text-xs font-semibold leading-[22px] text-white tabular-nums" dusk="pending-count">{{ $pending }}<span class="sr-only"> waiting for review</span></span>
                @endif
                @if($key === 'accounts' && ! $paymentsReady)
                    <span class="h-2 w-2 rounded-full bg-terra" aria-hidden="true"></span><span class="sr-only">required</span>
                @endif
                @if($tab === $key)<span class="absolute inset-x-3 -bottom-px h-0.5 rounded-full bg-terra" aria-hidden="true"></span>@endif
            </button>
        @endforeach
    </nav>

    @if(! $paymentsReady && $tab !== 'accounts')
        <div class="mb-6 flex flex-wrap items-center gap-x-4 gap-y-2 rounded-2xl border border-terra/30 bg-terra/5 px-5 py-4" role="status" dusk="payout-banner">
            <p class="min-w-0 flex-1 text-sm text-terra-deep"><span class="font-semibold">Your trips are hidden until you add a payout account.</span> Joiners need somewhere to send money.</p>
            <button type="button" wire:click="$set('tab', 'accounts')" class="con-btn">Add an account</button>
        </div>
    @endif

    @if($tab === 'overview')
        @include('livewire.host.payments.overview')
    @elseif($tab === 'payments')
        @include('livewire.host.payments.list')
    @else
        @include('livewire.host.payments.accounts')
    @endif

    @if($reviewing && isset($payment))
        @include('livewire.host.payments.review')
    @endif
</div>
