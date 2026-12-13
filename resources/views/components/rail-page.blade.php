@props([
    'title',            // the browser tab's title
    'heading',          // the page header's words
    'active',           // which entry of the shell's navigation is lit
    'sections',         // [id => label] for the rail: each id is a part in the slot that carries data-spy
    'navLabel',         // what the rail is called to a screen reader
    'navDusk' => null,
    'meta' => null,
])

{{--
    A page read in parts, with a rail of jump links beside them (a strip above on a phone): account settings and Help.

    It opens in the shell of whoever is signed in, so it is one more page of the place they already work in (a host's console, an admin's, or
    the public site for a joiner or a guest), with that place's navigation around it, not a second website. The slot is the column of parts.
    A part the rail links to carries `rail-part`, so a jump leaves it clear of whatever bar stays at the top (see app.css).
--}}
@php($me = auth()->user())
@php($console = $me && ($me->isAdmin() || $me->isHost()))
@php($shell = $me?->isAdmin() ? 'layouts.admin' : ($me?->isHost() ? 'layouts.host' : 'layouts.site'))
@php($crumbs = $me?->isAdmin() ? [['Overview', route('admin.dashboard')]] : ($me?->isHost() ? [['Dashboard', route('host.dashboard')]] : []))

<x-dynamic-component :component="$shell" :title="$title" :active="$active" :meta="$meta">
    {{-- A console's header is a bar across the column, so it sits outside the width the parts are held to; the public site's stays in its page. --}}
    <div @class(['mx-auto max-w-5xl px-5 py-8 sm:px-6 md:py-12' => ! $console])>
        <x-page-header :title="$heading" :crumbs="$crumbs" :quiet="$console" :bar="$console">
            {{ $intro }}
            @isset($actions)
                <x-slot:actions>{{ $actions }}</x-slot:actions>
            @endisset
        </x-page-header>

        {{-- The console's phone top bar scrolls away, so its strip sticks to the top of the screen; the site's header stays, and its strip
             sticks under that. --}}
        <div @class(['items-start lg:grid lg:grid-cols-[11rem_minmax(0,1fr)] lg:gap-12', 'rail-console' => $console])>
            <x-section-nav :sections="$sections" :label="$navLabel" :dusk="$navDusk" rail
                           :top="$console ? 'top-0 lg:top-8' : 'top-[68px] lg:top-24'" :bg="$console ? 'bg-white/90' : 'bg-canvas/90'" />
            {{ $slot }}
        </div>
    </div>
</x-dynamic-component>
