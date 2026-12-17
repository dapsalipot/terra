@php($months = \App\Models\PremiumVoucher::MONTHS)
{{-- A voucher link: a few months of Premium, claimed with a tap by someone signed in. Opening the link claims nothing. --}}
<main tabindex="-1" class="mx-auto max-w-md px-5 py-16 text-center outline-none">
    <h1 class="text-2xl font-semibold tracking-tight">{{ $months }} months of Premium</h1>

    @if($mine || $outcome === 'claimed')
        <p class="mt-3 text-ink/70" dusk="voucher-done">Premium is on for your account{{ $until ? ' until '.$until->format('j M Y') : '' }}. Enjoy.</p>
        <a href="{{ route('dashboard') }}" class="mt-6 inline-flex min-h-[44px] items-center rounded-full bg-terra px-6 text-sm font-semibold text-cream hover:bg-terra-deep">Go to my account</a>
    @elseif($usedByOther || $outcome === 'taken')
        <p class="mt-3 text-ink/70" dusk="voucher-used">This link has already been used. Each one is for a single account.</p>
        <a href="{{ route('home') }}" class="mt-6 inline-block text-sm font-semibold text-terra-deep underline">Back to joinr.ph</a>
    @elseif($wrongSide)
        <p class="mt-3 text-ink/70" dusk="voucher-wrong-side">This link is for {{ $side }} accounts, and yours is a {{ $user->isHost() ? 'host' : 'joiner' }} account, so it was not used.</p>
        <a href="{{ route('dashboard') }}" class="mt-6 inline-block text-sm font-semibold text-terra-deep underline">Go to my account</a>
    @elseif($outcome === 'open-ended')
        <p class="mt-3 text-ink/70" dusk="voucher-open">Your account already has Premium with no end date, so this link was not used. You can give it to someone else.</p>
    @elseif($outcome === 'staff')
        <p class="mt-3 text-ink/70" dusk="voucher-staff">Staff accounts do not need Premium, so this link was not used.</p>
    @elseif($user)
        <p class="mt-3 text-ink/70">Claim {{ $months }} free months of Premium for <span class="font-semibold text-ink">{{ $user->email }}</span>. It works for {{ $side ? $side.' accounts' : 'host and joiner accounts' }}, and a link can be claimed once.</p>
        <button type="button" wire:click="claim" wire:loading.attr="disabled" dusk="voucher-claim"
                class="mt-6 inline-flex min-h-[44px] items-center rounded-full bg-terra px-6 text-sm font-semibold text-cream hover:bg-terra-deep">Claim my free months</button>
    @else
        <p class="mt-3 text-ink/70">You were given {{ $months }} months of free Premium, for a host or a joiner account. Sign up or sign in, and you come straight back here to claim it.</p>
        <div class="mt-6 flex flex-col items-center gap-3">
            <button type="button" wire:click="goTo('register')" dusk="voucher-register"
                    class="inline-flex min-h-[44px] items-center rounded-full bg-terra px-6 text-sm font-semibold text-cream hover:bg-terra-deep">Sign up</button>
            <button type="button" wire:click="goTo('login')" dusk="voucher-login" class="text-sm font-semibold text-terra-deep underline">I already have an account</button>
        </div>
    @endif
</main>
