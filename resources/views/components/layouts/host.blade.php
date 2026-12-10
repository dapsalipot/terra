<!doctype html>
<html lang="en" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#2C3826">
    <link rel="preload" href="/fonts/geist.woff2" as="font" type="font/woff2" crossorigin>
    <x-brand-head />
    <title>{{ $title ?? 'joinr.ph · Host' }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-full font-sans antialiased bg-white text-ink has-tabbar">
@php($u = auth()->user())
{{-- Proofs of payment waiting for this host: the number the Payments links wear. --}}
@php($pending = $u ? \App\Models\PaymentSubmission::pendingCountFor($u->id) : 0)

{{-- One nav definition: the desktop sidebar renders all of it, the phone splits it between the tab bar and the More sheet. --}}
@php($nav = array_filter([
    ['host.dashboard', 'Dashboard', 'M4 11l8-6.6 8 6.6v8a1.6 1.6 0 0 1-1.6 1.6H5.6A1.6 1.6 0 0 1 4 19z', null],
    ['host.trips.index', 'My trips', 'M4 6h16M4 12h16M4 18h10', null],
    ['host.trips.create', 'New trip', 'M12 5.5v13M5.5 12h13', null],
    ['host.meetup-presets', 'Pickup &amp; drop-off', 'M12 21s7-6.4 7-11a7 7 0 1 0-14 0c0 4.6 7 11 7 11z', null],
    ['host.profile', 'Your page', 'M12 12.6a3.7 3.7 0 1 0 0-7.4 3.7 3.7 0 0 0 0 7.4zM4.6 20.2c0-4.1 3.4-6.2 7.4-6.2s7.4 2.1 7.4 6.2', null],
    $u?->handle ? ['hosts.show', 'My page &amp; wall', 'M4 7h16M4 12h16M4 17h16', $u] : null,
    ['host.payments', 'Payments', 'M4.8 6.5h14.4a2 2 0 0 1 2 2v7a2 2 0 0 1-2 2H4.8a2 2 0 0 1-2-2v-7a2 2 0 0 1 2-2zM12 9.5a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5zM6.2 9.8h.01M17.8 14.2h.01', null],
    ['profile', 'Settings', 'M12 12.6a3.7 3.7 0 1 0 0-7.4 3.7 3.7 0 0 0 0 7.4zM4.6 20.2c0-4.1 3.4-6.2 7.4-6.2s7.4 2.1 7.4 6.2', null],
    ['help', 'Help', 'M12 3.4a8.6 8.6 0 1 0 0 17.2 8.6 8.6 0 0 0 0-17.2zM9.6 9.6a2.5 2.5 0 0 1 4.8.9c0 1.6-2.4 2-2.4 3.5M12 16.8v.1', null],
]))

<a href="#host-main" class="sr-only focus:not-sr-only focus:fixed focus:z-50 focus:top-3 focus:left-3 focus:rounded-full focus:bg-cream focus:text-pine focus:px-4 focus:py-2 focus:text-sm focus:font-semibold">Skip to content</a>

{{-- The More menu is a phone's: from md up it is hidden, so it closes there, or its focus trap would keep the keyboard. --}}
<div class="min-h-screen md:grid md:grid-cols-[248px_1fr]" x-data="{ more: false }" @keydown.escape.window="more = false"
     x-on:resize.window="if (window.innerWidth >= 768) more = false">

    {{-- ══ DESKTOP SIDEBAR ══ --}}
    <aside class="hidden md:flex flex-col bg-pine text-cream/90 sticky top-0 h-screen">
        <div class="px-6 h-[68px] flex items-center border-b border-cream/10">
            <a href="{{ route('host.dashboard') }}" class="inline-flex items-center gap-2">
                <x-wordmark tone="dark" size="sm" />
                <span class="text-[10px] font-semibold uppercase tracking-widest text-cream/70 mt-1">Host</span>
            </a>
        </div>

        {{-- The two things done most sit on their own panel at the top: where you are, and the one action that starts a trip. The rest
             is grouped under a label each, so a long list reads as four short ones. --}}
        @php($groups = ['host.trips.index' => 'Trips', 'host.profile' => 'Profile', 'host.payments' => 'Money', 'profile' => 'Account'])
        {{-- The parts of the sidebar the site tour points at, by the key App\Support\Coach gives each stop. --}}
        @php($coach = ['host.trips.index' => 'trips', 'host.profile' => 'page', 'host.payments' => 'payments', 'help' => 'help'])
        @php($link = 'flex min-h-[44px] items-center gap-3 rounded-xl px-3 text-sm font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cream/70')
        <nav class="flex-1 overflow-y-auto px-3 py-4" aria-label="Host">
            <div class="space-y-1.5 rounded-2xl bg-cream/[.07] p-1.5">
                @foreach(array_filter($nav, fn ($n) => in_array($n[0], ['host.dashboard', 'host.trips.create'], true)) as [$route, $label, $path])
                    @php($active = request()->routeIs($route === 'host.trips.create' ? ['host.trips.create', 'host.trips.duplicate'] : $route))
                    @if($route === 'host.trips.create')
                        <a href="{{ route($route) }}" @if($active) aria-current="page" @endif data-coach="new-trip" dusk="side-new-trip"
                           class="{{ $link }} justify-center bg-terra text-white shadow-sm hover:bg-terra-deep {{ $active ? 'ring-2 ring-cream/70' : '' }}">
                            <svg viewBox="0 0 24 24" class="w-[18px] h-[18px] shrink-0" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="{{ $path }}"/></svg>
                            {{ $label }}
                        </a>
                    @else
                        <a href="{{ route($route) }}" @if($active) aria-current="page" @endif
                           class="{{ $link }} {{ $active ? 'bg-cream/15 text-cream' : 'text-cream/90 hover:text-cream hover:bg-cream/10' }}">
                            <svg viewBox="0 0 24 24" class="w-[18px] h-[18px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $path }}"/></svg>
                            {{ $label }}
                        </a>
                    @endif
                @endforeach
            </div>

            @foreach(array_filter($nav, fn ($n) => ! in_array($n[0], ['host.dashboard', 'host.trips.create'], true)) as [$route, $label, $path, $param])
                @php($active = $param ? request()->routeIs($route) && request()->route('user')?->is($param) : request()->routeIs($route === 'host.meetup-presets' ? ['host.meetup-presets', 'host.dropoff-points'] : $route))
                @if(isset($groups[$route]))
                    <p class="px-3 pb-1.5 pt-6 text-[11px] font-semibold uppercase tracking-widest text-cream/65">{{ $groups[$route] }}</p>
                @endif
                <a href="{{ $param ? route($route, $param) : route($route) }}" @if($active) aria-current="page" @endif
                   @if(isset($coach[$route])) data-coach="{{ $coach[$route] }}" @endif
                   @if($route === 'hosts.show') target="_blank" rel="noopener" @endif
                   class="{{ $link }} mb-0.5 {{ $active ? 'bg-cream/12 text-cream' : 'text-cream/80 hover:text-cream hover:bg-cream/10' }}">
                    <svg viewBox="0 0 24 24" class="w-[18px] h-[18px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $path }}"/></svg>
                    {!! $label !!}
                    @if($route === 'hosts.show')
                        <svg viewBox="0 0 24 24" class="ml-auto h-4 w-4 shrink-0 opacity-70" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 5h5v5M19 5l-8 8M18 14v3.5a1.5 1.5 0 0 1-1.5 1.5h-9A1.5 1.5 0 0 1 6 17.5v-9A1.5 1.5 0 0 1 7.5 7H11"/></svg>
                        <span class="sr-only">(opens in a new tab)</span>
                    @endif
                    @if($route === 'host.payments' && $pending > 0)
                        <span class="ml-auto grid min-w-[22px] place-items-center rounded-full bg-terra px-1.5 text-xs font-semibold leading-[22px] text-white tabular-nums" dusk="nav-pending-payments">{{ $pending }}<span class="sr-only"> waiting for review</span></span>
                    @endif
                </a>
            @endforeach
        </nav>

        <div class="p-3 border-t border-cream/10">
            <div class="flex items-center gap-3 px-3 py-2">
                <span class="grid place-items-center w-9 h-9 rounded-full bg-cream/15 font-semibold text-sm shrink-0">{{ strtoupper(substr($u?->name ?? 'H', 0, 1)) }}</span>
                <span class="min-w-0 flex-1">
                    <span class="block text-sm font-semibold text-cream truncate">{{ $u?->name }}</span>
                    <a href="{{ route('trips.index') }}" class="block text-[11px] text-cream/60 hover:text-cream">View public site ↗</a>
                </span>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="grid place-items-center w-11 h-11 -mr-2 rounded-lg text-cream/60 hover:text-cream hover:bg-cream/5" aria-label="Log out">
                        <svg viewBox="0 0 24 24" class="w-[18px] h-[18px]" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 4h3.5A1.5 1.5 0 0 1 20 5.5v13a1.5 1.5 0 0 1-1.5 1.5H15M10 12h9M16 8l4 4-4 4"/></svg>
                    </button>
                </form>
            </div>
        </div>
    </aside>

    {{-- ══ MAIN ══ --}}
    <div class="min-w-0">
        {{-- mobile top bar: the brand, centred, with no fill of its own so it sits on the page. It scrolls away with the page and is back at
             the top: nothing in it is needed while reading, and a bar that stayed would take its height off the screen for the whole visit.
             The way to the public site is in the More sheet. --}}
        <div class="md:hidden relative z-30 flex h-12 items-center justify-center px-4">
            <a href="{{ route('host.dashboard') }}" class="inline-flex min-h-[44px] items-center gap-2">
                <x-wordmark size="sm" />
                <span class="mt-0.5 text-[10px] font-semibold uppercase tracking-widest text-ink-soft">Host</span>
            </a>
        </div>

        {{-- No width cap: the console is a working tool, and a capped main left a dead
             gutter down the right of every data-dense page. Individual pages set their own
             measure where one actually helps. --}}
        <main id="host-main" tabindex="-1" class="console-main focus:outline-none">{{ $slot }}</main>
        <x-notice />
        {{-- What a roster action did ("Marked as refunded."), said once it is done and announced to a screen reader. --}}
        <x-toast />
        {{-- The tour of the console a new host is offered: nothing is drawn until it is started. --}}
        <x-coach />
    </div>

    {{-- ══ PHONE: tab bar + the "More" sheet ══ --}}
    @php($tabs = [
        ['label' => 'Dashboard', 'href' => route('host.dashboard'), 'icon' => 'grid', 'active' => request()->routeIs('host.dashboard'), 'dusk' => 'tab-dashboard'],
        ['label' => 'Trips', 'href' => route('host.trips.index'), 'icon' => 'map', 'active' => request()->routeIs('host.trips.index', 'host.trips.edit', 'host.roster', 'host.checkin'), 'dusk' => 'tab-trips', 'coach' => 'trips'],
        ['label' => 'New trip', 'href' => route('host.trips.create'), 'icon' => 'plus', 'action' => true, 'active' => request()->routeIs('host.trips.create', 'host.trips.duplicate'), 'dusk' => 'tab-new', 'coach' => 'new-trip'],
        ['label' => 'Your page', 'href' => route('host.profile'), 'icon' => 'user', 'active' => request()->routeIs('host.profile'), 'dusk' => 'tab-page', 'coach' => 'page'],
        ['label' => 'More', 'icon' => 'dots', 'click' => 'more = true', 'active' => request()->routeIs('host.meetup-presets', 'host.dropoff-points', 'host.payments', 'profile', 'help'), 'dusk' => 'tab-more', 'coach' => 'more', 'badge' => $pending ?: null],
    ])
    @php($moreLinks = collect($nav)
        ->filter(fn ($n) => in_array($n[0], ['host.meetup-presets', 'host.payments', 'hosts.show', 'profile'], true))
        ->map(fn ($n) => ['href' => $n[3] ? route($n[0], $n[3]) : route($n[0]), 'label' => $n[1], 'icon' => $n[2], 'badge' => $n[0] === 'host.payments' ? ($pending ?: null) : null])
        ->all())

    <x-tabbar :tabs="$tabs" tone="dark" name="host" label="Host" />

    <x-more-sheet :links="$moreLinks" />
</div>

@livewireScripts
</body>
</html>
