<!doctype html>
<html lang="en" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#FBF9F4">
    <link rel="preload" href="/fonts/geist.woff2" as="font" type="font/woff2" crossorigin>
    <x-brand-head />
    <title>{{ $title ?? 'joinr.ph' }}</title>
    <x-seo :meta="$meta ?? null" />
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
@php($showTabbar = $tabbar ?? true)
<body class="min-h-full font-sans antialiased bg-canvas text-ink {{ $showTabbar ? 'has-tabbar' : '' }}">
    <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:z-50 focus:top-3 focus:left-3 focus:rounded-full focus:bg-pine focus:text-cream focus:px-4 focus:py-2 focus:text-sm focus:font-semibold">Skip to content</a>

    {{-- Over a full-screen photo (the new-site home page) the bar is clear with cream text, and turns solid on scroll. --}}
    {{-- On the home page the bar is the sign alone (the hero carries the full logo) and Discover; Explore is the hero's search.
         Once that search has scrolled away the bar shows a compact one, so a search is always one tap off. --}}
    <nav class="site-nav sticky top-0 z-30 flex h-[68px] items-center gap-3 border-b border-ink/5 bg-canvas/90 px-6 text-ink backdrop-blur max-[359px]:gap-2 max-[359px]:px-4 md:gap-7 md:px-10 {{ ($overlayNav ?? false) ? 'is-overlay is-over' : '' }}"
         @if($overlayNav ?? false) x-data="{ over: true, find: false }" x-init="over = window.scrollY < 40; const s = document.querySelector('[data-hero-search]'); if (s && 'IntersectionObserver' in window) new IntersectionObserver(([e]) => find = ! e.isIntersecting && e.boundingClientRect.top < 0).observe(s)" x-on:scroll.window.passive="over = window.scrollY < 40" :class="{ 'is-over': over }" @endif>
        @if($overlayNav ?? false)
            <a href="{{ route('home') }}" class="inline-flex min-h-[44px] items-center" aria-label="joinr.ph home"><x-wordmark :mark-only="true" /></a>
        @else
            <a href="{{ route('home') }}" class="inline-flex min-h-[44px] items-center"><x-wordmark /></a>
        @endif
        <div class="hidden md:flex gap-6 ml-3 text-sm font-semibold">
            @unless($overlayNav ?? false)
                <a href="{{ route('trips.index') }}" data-coach="explore" @class(['inline-flex items-center min-h-[44px] px-2 -mx-2 nav-link transition-opacity', 'is-current' => request()->routeIs('trips.*')]) @if(request()->routeIs('trips.*')) aria-current="page" @endif>Explore</a>
            @endunless
            <a href="{{ route('discover') }}" data-coach="discover" @class(['inline-flex items-center min-h-[44px] px-2 -mx-2 nav-link transition-opacity', 'is-current' => request()->routeIs('discover')]) @if(request()->routeIs('discover')) aria-current="page" @endif>Discover</a>
            <a href="{{ route('hosts.index') }}" @class(['inline-flex items-center min-h-[44px] px-2 -mx-2 nav-link transition-opacity', 'is-current' => request()->routeIs('hosts.*')]) @if(request()->routeIs('hosts.*')) aria-current="page" @endif>Hosts</a>
        </div>
        @if($overlayNav ?? false)
        <div class="flex min-w-0 flex-1 items-center gap-2 md:mx-auto md:max-w-sm md:flex-none md:basis-80" x-show="find" x-cloak>
            <form action="{{ route('trips.index') }}" method="get" role="search" class="flex h-11 min-w-0 flex-1 items-center gap-2 rounded-full border border-ink/10 bg-surface px-4 shadow-sm">
                <svg viewBox="0 0 24 24" class="h-4 w-4 shrink-0 text-ink/65" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="6.6"/><path d="M15.8 15.8l4.7 4.7"/></svg>
                <input type="search" name="search" placeholder="Explore trips" aria-label="Explore trips" autocomplete="off" class="w-full min-w-0 border-0 bg-transparent p-0 text-sm text-ink placeholder:text-ink/65 focus:ring-0" dusk="nav-search">
            </form>
            <a href="{{ route('discover') }}" aria-label="Discover" class="grid h-11 w-11 shrink-0 md:hidden place-items-center rounded-full text-pine hover:bg-ink/5">
                <svg viewBox="0 0 24 24" class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7.6 3.6h8.8a4 4 0 0 1 4 4v8.8a4 4 0 0 1-4 4H7.6a4 4 0 0 1-4-4V7.6a4 4 0 0 1 4-4zM10.2 8.8l5 3.2-5 3.2z"/></svg>
            </a>
        </div>
        @endif
        <div class="ml-auto flex items-center gap-2 md:gap-4" @if($overlayNav ?? false) :class="{ 'max-md:hidden': find }" @endif>
            @auth
                {{-- A page with a bottom bar of its own (the trip, the join form, the booking, its pass, the trip chat) has no
                     tab bar on a phone, so this is the way to the rest of the site from there. --}}
                @unless($showTabbar)
                    <button type="button" x-data x-on:click="$dispatch('open-menu')" aria-label="Menu" aria-haspopup="dialog" dusk="site-menu"
                            class="md:hidden grid h-11 w-11 -mr-2 place-items-center rounded-full text-ink hover:bg-ink/5 active:bg-ink/10">
                        <svg viewBox="0 0 24 24" class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
                    </button>
                @endunless
                @if(auth()->user()->isHost())
                    <a href="{{ route('host.dashboard') }}" class="max-md:hidden inline-flex items-center min-h-[44px] px-2 -mx-2 text-sm font-semibold">Dashboard</a>
                @else
                    <a href="{{ route('my.trips') }}" class="max-md:hidden inline-flex items-center min-h-[44px] px-2 -mx-2 text-sm font-semibold" data-coach="my-trips" dusk="nav-my-trips">Your trips</a>
                @endif
                <a href="{{ route('help') }}" class="max-md:hidden inline-flex items-center min-h-[44px] px-2 -mx-2 text-sm font-semibold" @if(request()->routeIs('help')) aria-current="page" @endif data-coach="help" dusk="nav-help">Help</a>
                <form method="POST" action="{{ route('logout') }}" class="max-md:hidden">@csrf<button class="inline-flex items-center min-h-[44px] px-2 -mx-2 nav-link text-sm font-semibold transition-opacity">Log out</button></form>
            @else
                {{-- Organisers do not know they can register and list for free, so the invitation lives in
                     the nav on every page, on a phone included. --}}
                @if($overlayNav ?? false)
                    <a href="{{ route('discover') }}" class="md:hidden inline-flex items-center whitespace-nowrap min-h-[44px] px-2 -mx-2 text-sm font-semibold" dusk="nav-discover">Discover</a>
                @endif
                <a href="{{ route('register', ['role' => 'host']) }}" @class(['inline-flex items-center whitespace-nowrap min-h-[44px] px-2 -mx-2 text-sm font-semibold max-[359px]:text-[13px]', 'max-md:hidden' => $overlayNav ?? false]) dusk="nav-host">Host your Trips</a>
                <a href="{{ route('login') }}" class="max-md:hidden inline-flex items-center min-h-[44px] px-2 -mx-2 text-sm font-semibold">Log in</a>
                <a href="{{ route('register') }}" class="nav-cta whitespace-nowrap text-sm font-semibold text-cream bg-pine rounded-full px-4 py-2.5 transition-colors max-[359px]:px-3 max-[359px]:text-[13px]">Sign up</a>
            @endauth
        </div>
    </nav>

    <main id="main" tabindex="-1" class="focus:outline-none">{{ $slot }}</main>
    <x-notice />
    {{-- What a joiner's action did ("Booking cancelled."), said once it is done and announced to a screen reader. --}}
    <x-toast />
    {{-- The tour of the navigation a new joiner is offered: nothing is drawn until it is started. --}}
    <x-coach />

    @if($footer ?? true)
    {{-- A link per line, so each is a target of its own: a thumb's height on a phone, a lighter row beside a pointer. --}}
    @php($footerLink = 'inline-flex min-h-[44px] items-center hover:text-ink hover:underline underline-offset-4 sm:min-h-[28px]')
    <footer class="mt-20 border-t border-ink/10 bg-sand/60">
        <div class="mx-auto grid max-w-7xl gap-10 px-6 py-12 text-sm sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <a href="{{ route('home') }}" class="inline-flex min-h-[44px] items-center"><x-wordmark /></a>
                <p class="mt-3 max-w-xs text-ink/65">Group trips led by local hosts. Hikes, islands and everywhere in between.</p>
            </div>

            <nav aria-label="Explore">
                <h2 class="font-semibold">Explore</h2>
                <ul class="mt-3 space-y-2 text-ink/70 max-sm:space-y-0">
                    <li><a href="{{ route('trips.index') }}" class="{{ $footerLink }}">All trips</a></li>
                    <li><a href="{{ route('discover') }}" class="{{ $footerLink }}">Discover</a></li>
                    @foreach(\App\Support\PlaceCategories::HEADLINE as $key)
                        <li><a href="{{ route('trips.index', ['category' => $key]) }}" class="{{ $footerLink }}">{{ \App\Support\PlaceCategories::label($key) }} trips</a></li>
                    @endforeach
                </ul>
            </nav>

            <nav aria-label="Hosting">
                <h2 class="font-semibold">Hosting</h2>
                <ul class="mt-3 space-y-2 text-ink/70 max-sm:space-y-0">
                    @auth
                        @if(auth()->user()->isHost())
                            <li><a href="{{ route('host.dashboard') }}" class="{{ $footerLink }}">Dashboard</a></li>
                            <li><a href="{{ route('host.trips.create') }}" class="{{ $footerLink }}">Post a trip</a></li>
                        @endif
                    @else
                        <li><a href="{{ route('register', ['role' => 'host']) }}" class="{{ $footerLink }}">Host your Trips</a></li>
                    @endauth
                    <li><a href="{{ route('hosts.index') }}" class="{{ $footerLink }}">All hosts</a></li>
                </ul>
            </nav>

            <nav aria-label="Account">
                <h2 class="font-semibold">Account</h2>
                <ul class="mt-3 space-y-2 text-ink/70 max-sm:space-y-0">
                    @auth
                        @unless(auth()->user()->isHost())
                            <li><a href="{{ route('my.trips') }}" class="{{ $footerLink }}">Your trips</a></li>
                        @endunless
                        <li><a href="{{ route('profile') }}" class="{{ $footerLink }}">Settings</a></li>
                    @else
                        <li><a href="{{ route('login') }}" class="{{ $footerLink }}">Log in</a></li>
                        <li><a href="{{ route('register') }}" class="{{ $footerLink }}">Sign up</a></li>
                    @endauth
                    <li><a href="{{ route('help') }}" class="{{ $footerLink }}">Help</a></li>
                </ul>
            </nav>
        </div>

        <div class="border-t border-ink/10">
            <div class="mx-auto flex max-w-7xl flex-col px-6 py-2 text-sm text-ink/65 sm:flex-row sm:items-center sm:justify-between sm:gap-x-8">
                <p class="flex flex-wrap items-center gap-x-1.5 py-1.5 sm:py-3"><span>&copy; {{ date('Y') }} joinr.ph</span> <a href="{{ route('privacy') }}" class="inline-flex min-h-[44px] items-center px-1.5 underline underline-offset-4 hover:text-ink">Privacy</a> <a href="{{ route('terms') }}" class="inline-flex min-h-[44px] items-center px-1.5 underline underline-offset-4 hover:text-ink">Terms</a></p>
                {{-- Where the places and their towns come from. Each name is a link and each link a target of its own. --}}
                @php($creditLink = 'inline-flex min-h-[44px] items-center underline underline-offset-4 hover:text-ink')
                <p class="flex flex-wrap items-center gap-x-1.5"><span>Place data from</span> <a href="https://www.openstreetmap.org/copyright" class="{{ $creditLink }}">OpenStreetMap contributors</a> <span>(ODbL), the</span> <a href="https://psa.gov.ph/classification/psgc" class="{{ $creditLink }}">Philippine Statistics Authority</a> <span>and</span> <a href="https://www.geoboundaries.org" class="{{ $creditLink }}">geoBoundaries</a> <span>(CC BY 3.0 IGO)</span></p>
            </div>
        </div>
    </footer>
    @endif

    @php($me = auth()->user())
    {{-- How a phone reaches what the top bar holds on a desktop. Most pages have a tab bar, whose middle button, Actions, opens a tray of the
         pages the bar has no room for (Home, Explore, Discover and the account are already on it). A page with a bottom bar of its own
         (the trip, the join form, the booking, its pass, the trip chat) has no tab bar, so its top bar has a Menu button that lists all of it. --}}
    @if($showTabbar || $me)
        @php($ico = [
            'console' => 'M4 4h6.6v8H4zM13.4 4H20v4.6h-6.6zM13.4 11.6H20V20h-6.6zM4 15.4h6.6V20H4z',
            'list' => 'M4 6h16M4 12h16M4 18h10',
            'trips' => 'M9 5 4.5 7v12L9 17l6 2 4.5-2V5L15 7zM9 5v12M15 7v12',
            'explore' => 'M12 3.4a8.6 8.6 0 1 0 0 17.2 8.6 8.6 0 0 0 0-17.2zM15.6 8.4l-2 5.2-5.2 2 2-5.2z',
            'discover' => 'M7.6 3.6h8.8a4 4 0 0 1 4 4v8.8a4 4 0 0 1-4 4H7.6a4 4 0 0 1-4-4V7.6a4 4 0 0 1 4-4zM10.2 8.8l5 3.2-5 3.2z',
            'hosts' => 'M9 5.2a3.2 3.2 0 1 0 0 6.4 3.2 3.2 0 0 0 0-6.4zM3.4 19.6c0-3.1 2.5-5 5.6-5s5.6 1.9 5.6 5M15.6 5.4a3 3 0 0 1 0 6M17.4 14.9c2 .5 3.2 2.1 3.2 4.7',
            'account' => 'M12 4.5a3.7 3.7 0 1 0 0 7.4 3.7 3.7 0 0 0 0-7.4zM4.6 20.2c0-4.1 3.4-6.2 7.4-6.2s7.4 2.1 7.4 6.2',
            'plus' => 'M12 5.5v13M5.5 12h13',
            'pin' => 'M12 21s7-6.4 7-11a7 7 0 1 0-14 0c0 4.6 7 11 7 11z',
        ])
        @php($go = fn (string $label, string $href, string $icon, bool $active = false) => compact('label', 'href', 'icon', 'active'))
        @php($hosts = $go('Hosts', route('hosts.index'), $ico['hosts'], request()->routeIs('hosts.*')))
        {{-- A host has their own console, so a joiner's pages are never lit for them. --}}
        @php($mine = ! $me?->isHost() && request()->routeIs('my.trips', 'my.map', 'reservations.*', 'chat.*'))

        @if($showTabbar)
            {{-- Home is the dashboard once there is an account (the home page is for guests, who are sent on from it), so it leads there. --}}
            @php($tabs = [
                ['label' => 'Home', 'href' => $me ? route($me->homeRoute()) : route('home'), 'icon' => 'home', 'active' => $me ? $mine : request()->routeIs('home'), 'dusk' => 'tab-home', 'coach' => 'my-trips'],
                ['label' => 'Explore', 'href' => route('trips.index'), 'icon' => 'compass', 'active' => request()->routeIs('trips.*'), 'dusk' => 'tab-explore', 'coach' => 'explore'],
                ['label' => 'Actions', 'icon' => 'apps', 'action' => true, 'click' => 'more = true', 'dusk' => 'tab-actions', 'coach' => 'actions'],
                ['label' => 'Discover', 'href' => route('discover'), 'icon' => 'discover', 'active' => request()->routeIs('discover'), 'dusk' => 'tab-discover', 'coach' => 'discover'],
                $me
                    ? ['label' => 'Account', 'href' => route('profile'), 'icon' => 'user', 'active' => request()->routeIs('profile'), 'dusk' => 'tab-account', 'coach' => 'account']
                    : ['label' => 'Log in', 'href' => route('login'), 'icon' => 'login', 'active' => false, 'dusk' => 'tab-login'],
            ])
            @php($links = match (true) {
                ! $me => [$hosts, $go('Host your trips', route('register', ['role' => 'host']), $ico['plus']), $go('Sign up', route('register'), $ico['account'])],
                $me->isHost() => [$go('Post a trip', route('host.trips.create'), $ico['plus']), $go('My trips', route('host.trips.index'), $ico['list']), $hosts],
                $me->role === 'joiner' => [$go('Your Philippines', route('my.map'), $ico['pin']), $hosts],
                default => [$hosts],
            })
        @else
            @php($links = [
                ...($me->isHost()
                    ? [$go('Dashboard', route('host.dashboard'), $ico['console']), $go('My trips', route('host.trips.index'), $ico['list'])]
                    : [$go('Your trips', route('my.trips'), $ico['trips'], $mine)]),
                $go('Explore', route('trips.index'), $ico['explore'], request()->routeIs('trips.*')),
                $go('Discover', route('discover'), $ico['discover']),
                $hosts,
                $go('Settings', route('profile'), $ico['account']),
            ])
        @endif

        <div x-data="{ more: false }" x-on:open-menu.window="more = true" x-on:keydown.escape.window="more = false"
             x-on:resize.window="if (window.innerWidth >= 768) more = false">
            @if($showTabbar)
                <x-tabbar :tabs="$tabs" tone="light" name="site" label="Main" />
            @endif
            <x-more-sheet :label="$showTabbar ? 'Actions' : 'Menu'" :dusk="$showTabbar ? 'actions-sheet' : 'menu-sheet'" :public-site="false" :logout="(bool) $me" :links="$links" />
        </div>
    @endif

    @livewireScripts
</body>
</html>
