@props([
    // [['href' => '/host/presets', 'label' => 'Meetup points', 'icon' => 'M12 21s7-…', 'active' => false]]: the pages that did not fit on the tab bar.
    'links' => [],   // a link may carry 'badge' => a count of things waiting
    'label' => 'More',          // what the sheet is called to a screen reader
    'dusk' => 'more-sheet',
    'publicSite' => true,       // the consoles end on a way out to the public site; the public site is already there
    'logout' => true,           // a guest has nothing to log out of
    'help' => true,             // every phone menu ends its own pages with the way to Help, so no page has to remember it
])

{{--
    The "More" sheet a console's tab bar opens on a phone, shared by the host console and the admin one, and the "Menu" the
    public site's top bar opens on a phone page that has no tab bar of its own.

    It lives inside the layout's own x-data, which owns `more` (whether it is open): the tab bar's More button sets it, and
    the layout closes it when the window grows past a phone, because from md up this sheet is hidden and its focus trap
    would keep the keyboard.
--}}
<div x-show="more" x-cloak class="md:hidden fixed inset-0 z-50" role="dialog" aria-modal="true" aria-label="{{ $label }}" dusk="{{ $dusk }}">
    <div x-show="more" x-transition.opacity.duration.200ms @click="more = false" class="absolute inset-0 bg-ink/50"></div>

    {{-- Drag the sheet down to dismiss it, as every native sheet allows. x-trap keeps the keyboard in the menu, hides the
         page behind from screen readers, and gives the focus back to More on closing. It starts once the menu is on
         screen ($nextTick waits for the slide-up to show it), so the focus can move to the first link. --}}
    <div x-show="more"
         x-effect="if (more) $nextTick(() => onScreen = more); else onScreen = false"
         x-trap.inert="onScreen"
         x-transition:enter="transition ease-out duration-300" x-transition:enter-start="translate-y-[calc(100%+3rem)]" x-transition:enter-end="translate-y-0"
         x-transition:leave="transition ease-in duration-200" x-transition:leave-start="translate-y-0" x-transition:leave-end="translate-y-[calc(100%+3rem)]"
         x-data="{ dy: 0, y0: null, onScreen: false }"
         @touchstart.passive="y0 = $event.touches[0].clientY"
         @touchmove.passive="if (y0 !== null) dy = Math.max(0, $event.touches[0].clientY - y0)"
         @touchend="if (dy > 90) more = false; dy = 0; y0 = null"
         :style="dy ? `transform: translateY(${dy}px); transition: none` : ''"
         class="absolute inset-x-3 bottom-[calc(0.75rem+env(safe-area-inset-bottom))] rounded-3xl bg-canvas text-ink shadow-[0_24px_60px_-18px_rgba(31,28,21,.55)] ring-1 ring-ink/10 pb-2">
        <div class="pt-3 pb-2 grid place-items-center"><span class="h-1 w-10 rounded-full bg-ink/20"></span></div>

        {{-- The page's own sections, when it marks any ([data-jump], see resources/js/jump.js): read each time the tray opens, so
             they match what is on the page now, and above the site's links because they are what someone on this page wants. --}}
        <div x-data="{ items: [] }" x-effect="items = more ? $jumps() : items" x-show="items.length" x-cloak role="group" aria-label="On this page"
             dusk="jump-list" class="px-3 pb-1 mb-1 border-b border-ink/8">
            <p class="px-3 pt-1 pb-1 marker text-[11px] font-semibold text-ink/70">On this page</p>
            <template x-for="item in items" :key="item.label">
                <button type="button" @click="more = false; $nextTick(() => $jump(item))" :dusk="'jump-' + (item.id || item.open)"
                        class="flex items-center gap-3 w-full px-3 min-h-[52px] rounded-xl text-left text-[15px] font-semibold active:bg-ink/5">
                    <svg viewBox="0 0 24 24" class="w-5 h-5 shrink-0 text-ink/65" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path :d="item.icon"/></svg>
                    <span x-text="item.label"></span>
                </button>
            </template>
        </div>

        <nav class="px-3" aria-label="{{ $label }}">
            @foreach($links as $link)
                <a href="{{ $link['href'] }}" wire:navigate @click="more = false" @if(! empty($link['active'])) aria-current="page" @endif
                   class="flex items-center gap-3 px-3 min-h-[52px] rounded-xl text-[15px] font-semibold active:bg-ink/5 {{ ! empty($link['active']) ? 'bg-ink/5' : '' }}">
                    <svg viewBox="0 0 24 24" class="w-5 h-5 shrink-0 text-ink/65" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $link['icon'] }}"/></svg>
                    {!! $link['label'] !!}
                    @if(! empty($link['badge']))
                        <span class="ml-auto grid min-w-[24px] place-items-center rounded-full bg-terra px-2 text-xs font-semibold leading-6 text-white tabular-nums">{{ $link['badge'] }}<span class="sr-only"> waiting for review</span></span>
                    @endif
                </a>
            @endforeach
            @if($help)
                <a href="{{ route('help') }}" wire:navigate @click="more = false" @if(request()->routeIs('help')) aria-current="page" @endif dusk="more-help"
                   class="flex items-center gap-3 px-3 min-h-[52px] rounded-xl text-[15px] font-semibold active:bg-ink/5 {{ request()->routeIs('help') ? 'bg-ink/5' : '' }}">
                    <svg viewBox="0 0 24 24" class="w-5 h-5 shrink-0 text-ink/65" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="8.6"/><path d="M9.6 9.6a2.5 2.5 0 0 1 4.8.9c0 1.6-2.4 2-2.4 3.5M12 16.8v.1"/></svg>
                    Help
                </a>
            @endif
            @if($publicSite)
                <a href="{{ route('trips.index') }}" class="flex items-center gap-3 px-3 min-h-[52px] rounded-xl text-[15px] font-semibold active:bg-ink/5">
                    <svg viewBox="0 0 24 24" class="w-5 h-5 shrink-0 text-ink/65" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 11.2 12 4.6l8 6.6V19a1.6 1.6 0 0 1-1.6 1.6H5.6A1.6 1.6 0 0 1 4 19z"/></svg>
                    View public site
                </a>
            @endif
        </nav>

        @if($logout)
            <form method="POST" action="{{ route('logout') }}" class="px-3 mt-1 pt-1 border-t border-ink/8">
                @csrf
                <button class="flex items-center gap-3 w-full px-3 min-h-[52px] rounded-xl text-[15px] font-semibold text-terra-deep active:bg-terra/5" dusk="more-logout">
                    <svg viewBox="0 0 24 24" class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 4h3.5A1.5 1.5 0 0 1 20 5.5v13a1.5 1.5 0 0 1-1.5 1.5H15M10 12h9M16 8l4 4-4 4"/></svg>
                    Log out
                </button>
            </form>
        @endif
    </div>
</div>
