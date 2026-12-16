<!doctype html>
<html lang="en" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#2C3826">
    <link rel="preload" href="/fonts/geist.woff2" as="font" type="font/woff2" crossorigin>
    <x-brand-head />
    <title>{{ $title ?? 'joinr.ph · Admin' }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
{{-- The admin console's own shell, cut from the host console's: staff work in a tool, not in the public site's chrome, so
     there is one place to move between sections and one way back out. Its page is pure white, and a part of a page is an
     off-white card on it (.card), so there is no ambient wash behind anything. --}}
<body class="min-h-full font-sans antialiased bg-white text-ink has-tabbar">
@php($u = auth()->user())
@php($active = $active ?? 'overview')

{{-- One nav definition: the desktop sidebar lists all of it, the phone splits it between the tab bar and the More sheet. --}}
@php($nav = [
    ['overview', 'Overview', 'M4 4h6.6v8H4zM13.4 4H20v4.6h-6.6zM13.4 11.6H20V20h-6.6zM4 15.4h6.6V20H4z', null],
    ['finance', 'Finance', 'M4.8 6.5h14.4a2 2 0 0 1 2 2v7a2 2 0 0 1-2 2H4.8a2 2 0 0 1-2-2v-7a2 2 0 0 1 2-2zM12 9.5a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5zM6.2 9.8h.01M17.8 14.2h.01', null],
    ['trips', 'Trips', 'M9 5 4.5 7v12L9 17l6 2 4.5-2V5L15 7zM9 5v12M15 7v12', 'Moderate'],
    ['hosts', 'Hosts', 'M9 11.6a3.2 3.2 0 1 0 0-6.4 3.2 3.2 0 0 0 0 6.4zM3.4 19.6c0-3.1 2.5-5 5.6-5s5.6 1.9 5.6 5M15.6 5.4a3 3 0 0 1 0 6M17.4 14.9c2 .5 3.2 2.1 3.2 4.7', null],
    ['verify', 'Verify', 'M12 3.5 5 6v5.5c0 4.2 2.9 7.6 7 9 4.1-1.4 7-4.8 7-9V6zM8.8 12l2.2 2.2 4.2-4.4', null],
    ['bookings', 'Bookings', 'M7 3.5v3M17 3.5v3M4.5 8.5h15M6 5h12a1.5 1.5 0 0 1 1.5 1.5v12A1.5 1.5 0 0 1 18 20H6a1.5 1.5 0 0 1-1.5-1.5v-12A1.5 1.5 0 0 1 6 5zM9 14.2l2 2 4-4.2', null],
    ['reviews', 'Reviews', 'm12 4.4 2.3 4.8 5.3.7-3.9 3.7 1 5.2-4.7-2.6-4.7 2.6 1-5.2-3.9-3.7 5.3-.7z', null],
    ['places', 'Places', 'M12 21s7-6.4 7-11a7 7 0 1 0-14 0c0 4.6 7 11 7 11z', 'Manage'],
    ['premium', 'Premium', 'M12 3.8l1.9 5.3 5.3 1.9-5.3 1.9L12 18.2l-1.9-5.3L4.8 11l5.3-1.9z', null],
])
@php($waiting = \App\Models\HostVerification::where('status', 'pending')->count())
@php($href = fn ($key) => $key === 'overview' ? route('admin.dashboard') : route('admin.dashboard', ['tab' => $key]))

<a href="#admin-main" class="sr-only focus:not-sr-only focus:fixed focus:z-50 focus:top-3 focus:left-3 focus:rounded-full focus:bg-cream focus:text-pine focus:px-4 focus:py-2 focus:text-sm focus:font-semibold">Skip to content</a>

{{-- The More menu is a phone's: from md up it is hidden, so it closes there, or its focus trap would keep the keyboard. --}}
<div class="min-h-screen md:grid md:grid-cols-[248px_1fr]" x-data="{ more: false }" @keydown.escape.window="more = false"
     x-on:resize.window="if (window.innerWidth >= 768) more = false">

    {{-- ══ DESKTOP SIDEBAR ══ --}}
    <aside class="hidden md:flex flex-col bg-pine text-cream/90 sticky top-0 h-screen">
        <div class="px-6 h-[68px] flex items-center border-b border-cream/10">
            <a href="{{ $href('overview') }}" wire:navigate class="inline-flex min-h-[44px] items-center gap-2.5">
                <x-wordmark tone="dark" size="sm" />
                <span class="rounded-full bg-cream/15 px-2.5 py-0.5 text-[11px] font-semibold text-cream">Admin</span>
            </a>
        </div>

        <nav class="flex-1 overflow-y-auto px-3 py-4" aria-label="Admin">
            @foreach($nav as [$key, $label, $path, $group])
                @if($group)
                    <p class="px-3 pb-1.5 pt-5 text-[11px] font-semibold uppercase tracking-widest text-cream/65">{{ $group }}</p>
                @endif
                <a href="{{ $href($key) }}" wire:navigate @if($active === $key) aria-current="page" @endif dusk="tab-{{ $key }}"
                   class="mb-0.5 flex min-h-[44px] items-center gap-3 rounded-xl px-3 text-sm font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cream/70
                          {{ $active === $key ? 'bg-cream/12 text-cream' : 'text-cream/80 hover:bg-cream/10 hover:text-cream' }}">
                    <svg viewBox="0 0 24 24" class="h-[18px] w-[18px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $path }}"/></svg>
                    {{ $label }}
                    @if($key === 'verify' && $waiting)
                        <span class="ml-auto rounded-full bg-terra px-2 text-[11px] font-semibold leading-5 text-white">{{ $waiting }}<span class="sr-only"> waiting</span></span>
                    @endif
                </a>
            @endforeach
        </nav>

        <div class="p-3 border-t border-cream/10">
            {{-- Account settings are not a tab of the dashboard, so they are down here with the person they belong to. --}}
            <a href="{{ route('profile') }}" wire:navigate @if($active === 'account') aria-current="page" @endif dusk="tab-account"
               class="mb-0.5 flex min-h-[44px] items-center gap-3 rounded-xl px-3 text-sm font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cream/70
                      {{ $active === 'account' ? 'bg-cream/12 text-cream' : 'text-cream/80 hover:bg-cream/10 hover:text-cream' }}">
                <svg viewBox="0 0 24 24" class="h-[18px] w-[18px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 12.6a3.7 3.7 0 1 0 0-7.4 3.7 3.7 0 0 0 0 7.4zM4.6 20.2c0-4.1 3.4-6.2 7.4-6.2s7.4 2.1 7.4 6.2"/></svg>
                Account settings
            </a>
            <a href="{{ route('help') }}" wire:navigate @if($active === 'help') aria-current="page" @endif dusk="side-help"
               class="mb-0.5 flex min-h-[44px] items-center gap-3 rounded-xl px-3 text-sm font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cream/70
                      {{ $active === 'help' ? 'bg-cream/12 text-cream' : 'text-cream/80 hover:bg-cream/10 hover:text-cream' }}">
                <svg viewBox="0 0 24 24" class="h-[18px] w-[18px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3.4a8.6 8.6 0 1 0 0 17.2 8.6 8.6 0 0 0 0-17.2zM9.6 9.6a2.5 2.5 0 0 1 4.8.9c0 1.6-2.4 2-2.4 3.5M12 16.8v.1"/></svg>
                Help
            </a>
            <a href="{{ route('trips.index') }}" class="mb-1 flex min-h-[44px] items-center gap-3 rounded-xl px-3 text-sm font-semibold text-cream/80 transition-colors hover:bg-cream/10 hover:text-cream focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cream/70">
                <svg viewBox="0 0 24 24" class="h-[18px] w-[18px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 11.2 12 4.6l8 6.6V19a1.6 1.6 0 0 1-1.6 1.6H5.6A1.6 1.6 0 0 1 4 19z"/></svg>
                View public site
            </a>
            <div class="flex items-center gap-3 px-3 py-1">
                <span class="grid place-items-center w-9 h-9 rounded-full bg-cream/15 font-semibold text-sm shrink-0">{{ strtoupper(substr($u?->name ?? 'A', 0, 1)) }}</span>
                <span class="min-w-0 flex-1 truncate text-sm font-semibold text-cream">{{ $u?->name }}</span>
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
        {{-- phone top bar: the brand and where you are, centred, with no fill of its own. It scrolls away with the page, as the host's does.
             The way to the public site is in the More sheet. --}}
        <div class="md:hidden relative z-30 flex h-12 items-center justify-center px-4">
            <a href="{{ $href('overview') }}" wire:navigate class="inline-flex min-h-[44px] items-center gap-2">
                <x-wordmark size="sm" />
                <span class="rounded-full bg-pine/10 px-2.5 py-0.5 text-[11px] font-semibold text-pine">Admin</span>
            </a>
        </div>

        <main id="admin-main" class="console-main">{{ $slot }}</main>
        <x-notice />
        <x-toast />
    </div>

    {{-- ══ PHONE: tab bar + the "More" sheet ══ --}}
    @php($tabs = [
        ['label' => 'Overview', 'href' => $href('overview'), 'icon' => 'grid', 'active' => $active === 'overview', 'dusk' => 'mtab-overview'],
        ['label' => 'Trips', 'href' => $href('trips'), 'icon' => 'map', 'active' => $active === 'trips', 'dusk' => 'mtab-trips'],
        ['label' => 'Hosts', 'href' => $href('hosts'), 'icon' => 'users', 'active' => $active === 'hosts', 'dusk' => 'mtab-hosts'],
        ['label' => 'Finance', 'href' => $href('finance'), 'icon' => 'finance', 'active' => $active === 'finance', 'dusk' => 'mtab-finance'],
        ['label' => 'More', 'icon' => 'dots', 'click' => 'more = true', 'active' => in_array($active, ['verify', 'bookings', 'reviews', 'places', 'premium', 'account', 'help'], true), 'dusk' => 'tab-more', 'badge' => $waiting],
    ])
    @php($moreLinks = collect($nav)
        ->filter(fn ($n) => in_array($n[0], ['verify', 'bookings', 'reviews', 'places', 'premium'], true))
        ->map(fn ($n) => ['href' => $href($n[0]), 'label' => $n[1], 'icon' => $n[2], 'active' => $active === $n[0], 'badge' => $n[0] === 'verify' ? $waiting : 0])
        ->push(['href' => route('profile'), 'label' => 'Account settings', 'icon' => 'M12 12.6a3.7 3.7 0 1 0 0-7.4 3.7 3.7 0 0 0 0 7.4zM4.6 20.2c0-4.1 3.4-6.2 7.4-6.2s7.4 2.1 7.4 6.2', 'active' => $active === 'account'])
        ->all())

    <x-tabbar :tabs="$tabs" tone="dark" name="admin" label="Admin" />

    <x-more-sheet :links="$moreLinks" />
</div>

@livewireScripts
</body>
</html>
