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
            <form action="{{ route('trips.index') }}" method="get" role="search" class="flex h-11 min-w-0 flex-1 items-center rounded-full border border-ink/10 bg-surface pl-4 shadow-sm">
                <input type="search" name="search" placeholder="Explore trips" aria-label="Explore trips" autocomplete="off" class="w-full min-w-0 border-0 bg-transparent p-0 text-sm text-ink placeholder:text-ink/65 focus:ring-0" dusk="nav-search">
                {{-- A thumb's width to tap, with a smaller circle drawn inside the field. --}}
                <button type="submit" aria-label="Search trips" class="grid h-11 w-11 shrink-0 place-items-center rounded-full transition active:scale-95">
                    <span class="grid h-9 w-9 place-items-center rounded-full bg-terra text-cream">
                        <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="6.6"/><path d="M15.8 15.8l4.7 4.7"/></svg>
                    </span>
                </button>
            </form>
            <a href="{{ route('discover') }}" aria-label="Discover" class="grid h-11 w-11 shrink-0 md:hidden place-items-center rounded-full text-pine hover:bg-ink/5">
                <svg viewBox="0 0 24 24" class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7.6 3.6h8.8a4 4 0 0 1 4 4v8.8a4 4 0 0 1-4 4H7.6a4 4 0 0 1-4-4V7.6a4 4 0 0 1 4-4zM10.2 8.8l5 3.2-5 3.2z"/></svg>
            </a>
        </div>
        @endif
        <div class="ml-auto flex items-center gap-2 md:gap-4" @if($overlayNav ?? false) :class="{ 'max-md:hidden': find }" @endif>
            @auth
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

    <main id="main">{{ $slot }}</main>
    <x-notice />
    {{-- What a joiner's action did ("Booking cancelled."), said once it is done and announced to a screen reader. --}}
    <x-toast />
    {{-- The tour of the navigation a new joiner is offered: nothing is drawn until it is started. --}}
    <x-coach />

    @if($footer ?? true)
    {{-- A link per line, so each is a target of its own: a thumb's height on a phone, a lighter row beside a pointer. --}}
    @php($footerLink = 'inline-flex min-h-[44px] items-center hover:text-ink hover:underline underline-offset-4 sm:min-h-[28px]')
    {{-- On a phone the link lists sit three across and the kinds of trip are left out, so the foot is half a screen. --}}
    <footer class="mt-20 max-md:mt-12 border-t border-ink/10 bg-sand/60">
        <div class="mx-auto grid max-w-7xl gap-10 px-6 py-12 text-sm max-sm:grid-cols-3 max-sm:gap-x-3 max-sm:gap-y-1 max-sm:py-3 sm:grid-cols-2 lg:grid-cols-4">
            <div class="max-sm:col-span-3">
                <a href="{{ route('home') }}" class="inline-flex min-h-[44px] items-center"><x-wordmark /></a>
                <p class="mt-3 max-w-xs text-ink/65 max-sm:hidden">Group trips led by local hosts. Hikes, islands and everywhere in between.</p>
            </div>

            <nav aria-label="Explore">
                <h2 class="font-semibold">Explore</h2>
                <ul class="mt-3 space-y-2 text-ink/70 max-sm:space-y-0">
                    <li><a href="{{ route('trips.index') }}" class="{{ $footerLink }}">All trips</a></li>
                    <li><a href="{{ route('discover') }}" class="{{ $footerLink }}">Discover</a></li>
                    @foreach(\App\Support\PlaceCategories::HEADLINE as $key)
                        <li class="max-sm:hidden"><a href="{{ route('trips.index', ['category' => $key]) }}" class="{{ $footerLink }}">{{ \App\Support\PlaceCategories::label($key) }} trips</a></li>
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
            <div class="mx-auto flex max-w-7xl flex-col px-6 py-2 text-sm text-ink/65 max-sm:text-xs sm:flex-row sm:items-center sm:justify-between sm:gap-x-8">
                <p class="flex flex-wrap items-center gap-x-1.5 py-1.5 sm:py-3"><span>&copy; {{ date('Y') }} joinr.ph</span> <a href="{{ route('privacy') }}" class="inline-flex min-h-[44px] items-center px-1.5 underline underline-offset-4 hover:text-ink">Privacy</a> <a href="{{ route('terms') }}" class="inline-flex min-h-[44px] items-center px-1.5 underline underline-offset-4 hover:text-ink">Terms</a></p>
                {{-- Where the places and their towns come from. Each name is a link and each link a target of its own. --}}
                @php($creditLink = 'inline-flex min-h-[44px] items-center underline underline-offset-4 hover:text-ink')
                <p class="flex flex-wrap items-center gap-x-1.5"><span>Place data from</span> <a href="https://www.openstreetmap.org/copyright" class="{{ $creditLink }}">OpenStreetMap contributors</a> <span>(ODbL), the</span> <a href="https://psa.gov.ph/classification/psgc" class="{{ $creditLink }}">Philippine Statistics Authority</a> <span>and</span> <a href="https://www.geoboundaries.org" class="{{ $creditLink }}">geoBoundaries</a> <span>(CC BY 3.0 IGO)</span></p>
            </div>
        </div>
    </footer>
    @endif

    @if($showTabbar)
        <x-site-tabbar />
    @endif
    @livewireScripts
</body>
</html>
