{{--
    How a phone reaches the rest of the site: the tab bar, and the Actions tray its middle button opens, which holds the pages the bar has
    no room for (Home, Explore, Discover and the account are already on it). Shared by the site layout and the sign-in layout, so every
    page of the public site carries the same bar; only the home page and sign-up, which are a photo that fills the screen, go without.
--}}
@php($me = auth()->user())
@php($ico = [
    'console' => 'M4 4h6.6v8H4zM13.4 4H20v4.6h-6.6zM13.4 11.6H20V20h-6.6zM4 15.4h6.6V20H4z',
    'list' => 'M4 6h16M4 12h16M4 18h10',
    'hosts' => 'M9 5.2a3.2 3.2 0 1 0 0 6.4 3.2 3.2 0 0 0 0-6.4zM3.4 19.6c0-3.1 2.5-5 5.6-5s5.6 1.9 5.6 5M15.6 5.4a3 3 0 0 1 0 6M17.4 14.9c2 .5 3.2 2.1 3.2 4.7',
    'account' => 'M12 4.5a3.7 3.7 0 1 0 0 7.4 3.7 3.7 0 0 0 0-7.4zM4.6 20.2c0-4.1 3.4-6.2 7.4-6.2s7.4 2.1 7.4 6.2',
    'plus' => 'M12 5.5v13M5.5 12h13',
    'pin' => 'M12 21s7-6.4 7-11a7 7 0 1 0-14 0c0 4.6 7 11 7 11z',
    'map' => 'M9 5 4.5 7v12L9 17l6 2 4.5-2V5L15 7zM9 5v12M15 7v12',
    'passport' => 'M10 13V9.5C10 8 9 7.5 9 6a3 3 0 0 1 6 0c0 1.500-1 2-1 3.500V13h4a2 2 0 0 1 2 2v2H4v-2a2 2 0 0 1 2-2zM5 21h14',
])
@php($go = fn (string $label, string $href, string $icon, bool $active = false) => compact('label', 'href', 'icon', 'active'))
@php($hosts = $go('Hosts', route('hosts.index'), $ico['hosts'], request()->routeIs('hosts.*')))
{{-- A host has their own console, so a joiner's pages are never lit for them. --}}
@php($mine = ! $me?->isHost() && request()->routeIs('my.trips', 'my.map', 'my.passport', 'reservations.*', 'chat.*'))

{{-- Home is the dashboard once there is an account (the home page is for guests, who are sent on from it), so it leads there. --}}
@php($tabs = [
    ['label' => 'Home', 'href' => $me ? route($me->homeRoute()) : route('home'), 'icon' => 'home', 'active' => $me ? $mine : request()->routeIs('home'), 'dusk' => 'tab-home', 'coach' => 'my-trips'],
    ['label' => 'Explore', 'href' => route('trips.index'), 'icon' => 'compass', 'active' => request()->routeIs('trips.*'), 'dusk' => 'tab-explore', 'coach' => 'explore'],
    ['label' => 'Actions', 'icon' => 'apps', 'action' => true, 'click' => 'more = true', 'dusk' => 'tab-actions', 'coach' => 'actions'],
    ['label' => 'Discover', 'href' => route('discover'), 'icon' => 'discover', 'active' => request()->routeIs('discover'), 'dusk' => 'tab-discover', 'coach' => 'discover'],
    $me
        ? ['label' => 'Account', 'href' => route('profile'), 'icon' => 'user', 'active' => request()->routeIs('profile'), 'dusk' => 'tab-account', 'coach' => 'account']
        : ['label' => 'Log in', 'href' => route('login'), 'icon' => 'login', 'active' => request()->routeIs('login'), 'dusk' => 'tab-login'],
])
@php($map = $go('Trip map', route('trips.map'), $ico['map'], request()->routeIs('trips.map')))
@php($links = match (true) {
    ! $me => [$map, $hosts, $go('Host your trips', route('register', ['role' => 'host']), $ico['plus']), $go('Sign up', route('register'), $ico['account'])],
    $me->isHost() => [$map, $go('Post a trip', route('host.trips.create'), $ico['plus']), $go('My trips', route('host.trips.index'), $ico['list']), $hosts],
    $me->role === 'joiner' => [$map, $go('Your Philippines', route('my.map'), $ico['pin']), $go('Your passport', route('my.passport'), $ico['passport']), $hosts],
    default => [$map, $hosts],
})

<div x-data="{ more: false }" x-on:keydown.escape.window="more = false" x-on:resize.window="if (window.innerWidth >= 768) more = false">
    <x-tabbar :tabs="$tabs" tone="light" name="site" label="Main" />
    <x-more-sheet label="Actions" dusk="actions-sheet" :public-site="false" :logout="(bool) $me" :links="$links" />
</div>
