{{--
    The calendar a list of date ranges shares: a sheet that rises from the bottom on a phone and a centred panel from sm up, one month
    at a time, the first day and then the last.

    It is not a component of its own: it draws what the `dateRange` Alpine data (resources/js/date-range.js) on an ancestor holds,
    so it has to sit inside that x-data. A row's dates field opens it with `show(row)`.

    It is teleported to <body>, the way components/confirm-action is, so a card's overflow cannot clip it and the tab bar cannot bury
    it, and it follows the same rules: no x-transition (Alpine's do not survive a teleport; the entrance is the .confirm-pop
    keyframe), and x-trap starts two frames after it shows ($afterShow), when it is on screen. Nothing in it is drawn by the server, so
    there is no Livewire output for a teleported copy to miss.

    Touch targets are 44px: the day cells, the month arrows, Done and the close button. The numbers on the days are drawn in a disc
    inside the cell, so the cell is the target and the disc is only what you see. A day before the earliest one is `disabled`.
--}}
<template x-teleport="body">
    <div x-show="sheet" x-cloak tabindex="-1" data-date-sheet dusk="date-sheet"
         x-trap.inert="held"
         x-on:keydown.escape.stop="close()"
         {{-- Toggling both ways, so closing the sheet gives the page its scroll back. --}}
         x-effect="document.body.classList.toggle('overflow-hidden', sheet); sheet ? $afterShow(() => { held = sheet; land(); }) : held = false"
         x-on:livewire:navigating.window="document.body.classList.remove('overflow-hidden')"
         class="fixed inset-0 z-[60] flex items-end justify-center focus:outline-none sm:items-center"
         role="dialog" aria-modal="true" aria-label="Choose dates">

        <div x-on:click="close()" class="absolute inset-0 bg-ink/50 backdrop-blur-[2px]" aria-hidden="true"></div>

        <div class="confirm-pop relative w-full rounded-t-3xl bg-white px-4 pb-[max(1rem,env(safe-area-inset-bottom))] pt-4 shadow-2xl sm:m-4 sm:max-w-[22rem] sm:rounded-2xl sm:pb-4">

            {{-- The two ends of the range, and which one the next tap sets. Tapping one is how a host changes only that end. --}}
            <div class="flex items-center gap-2">
                <div class="grid min-w-0 flex-1 grid-cols-2 gap-2">
                    <button type="button" x-on:click="aim('start')" dusk="cal-starts"
                            :aria-pressed="target === 'start' ? 'true' : 'false'"
                            :class="target === 'start' ? 'border-pine ring-1 ring-pine' : 'border-ink/15 hover:border-ink/30'"
                            class="min-h-[56px] rounded-xl border px-3 py-1.5 text-left transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss/60">
                        <span class="block text-xs font-semibold text-ink/70">Starts</span>
                        <span class="block truncate text-[15px]" :class="start ? 'font-semibold text-ink' : 'text-ink/70'" x-text="start ? named(start) : 'Select'"></span>
                    </button>
                    <button type="button" x-on:click="aim('end')" dusk="cal-ends" :disabled="!start"
                            :aria-pressed="target === 'end' ? 'true' : 'false'"
                            :class="target === 'end' ? 'border-pine ring-1 ring-pine' : 'border-ink/15 hover:border-ink/30'"
                            class="min-h-[56px] rounded-xl border px-3 py-1.5 text-left transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss/60 disabled:opacity-60">
                        <span class="block text-xs font-semibold text-ink/70">Ends</span>
                        <span class="block truncate text-[15px]" :class="end ? 'font-semibold text-ink' : 'text-ink/70'" x-text="end ? named(end) : (start ? 'Same day' : 'Select')"></span>
                    </button>
                </div>
                <button type="button" x-on:click="close()" aria-label="Close" dusk="cal-close"
                        class="-mr-1 grid h-11 w-11 shrink-0 place-items-center rounded-xl text-ink/65 transition-colors hover:bg-ink/5 hover:text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss/60">
                    <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
                </button>
            </div>

            <div class="mt-2 flex items-center justify-between">
                <button type="button" x-on:click="go(-1)" :disabled="!canGoBack" aria-label="Previous month" dusk="cal-prev"
                        class="grid h-11 w-11 place-items-center rounded-xl text-ink/75 transition-colors hover:bg-ink/5 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss/60 disabled:opacity-30 disabled:hover:bg-transparent">
                    <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg>
                </button>
                <p class="text-base font-semibold" aria-live="polite" x-text="title"></p>
                <button type="button" x-on:click="go(1)" aria-label="Next month" dusk="cal-next"
                        class="grid h-11 w-11 place-items-center rounded-xl text-ink/75 transition-colors hover:bg-ink/5 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss/60">
                    <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg>
                </button>
            </div>

            <div class="grid grid-cols-7 text-center text-xs font-semibold text-ink/70" aria-hidden="true">
                @foreach(['Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su'] as $weekday)
                    <span class="py-1.5">{{ $weekday }}</span>
                @endforeach
            </div>

            <div role="grid" :aria-label="title" x-on:mouseleave="hover = ''">
                <template x-for="(week, w) in weeks" :key="w">
                    <div role="row" class="grid grid-cols-7">
                        <template x-for="(cell, c) in week" :key="w * 7 + c">
                            <div role="gridcell" class="h-11"
                                 :class="{ 'bg-moss/15': kind(cell.day) === 'between', 'cal-band-first': kind(cell.day) === 'first', 'cal-band-last': kind(cell.day) === 'last' }">
                                <button type="button" x-on:click="pick(cell.day)" x-on:mouseenter="hover = cell.day" x-on:keydown="move($event, cell.day)"
                                        :data-day="cell.day" :dusk="'day-' + cell.day" :disabled="!enabled(cell.day)"
                                        :tabindex="cell.day === cursor ? 0 : -1"
                                        :aria-label="words(cell.day)" :aria-pressed="['first', 'last', 'only'].includes(kind(cell.day)) ? 'true' : 'false'"
                                        class="group grid h-11 w-full place-items-center focus-visible:outline-none">
                                    <span class="relative grid h-10 w-10 place-items-center rounded-full text-[15px] font-medium tabular-nums transition-colors group-focus-visible:ring-2 group-focus-visible:ring-moss group-focus-visible:ring-offset-1"
                                          :class="{
                                              'text-ink/35': tone(cell.day) === 'off',
                                              'bg-white text-ink ring-2 ring-pine': tone(cell.day) === 'guess',
                                              'bg-pine text-cream': tone(cell.day) === 'edge',
                                              'text-ink': tone(cell.day) === 'between',
                                              'text-ink/70 hover:bg-ink/[.06]': tone(cell.day) === 'outer',
                                              'text-ink hover:bg-ink/[.06]': tone(cell.day) === 'plain',
                                          }">
                                        <span x-text="cell.n"></span>
                                        <span x-show="cell.day === today" class="absolute bottom-1 h-1 w-1 rounded-full bg-terra" aria-hidden="true"></span>
                                    </span>
                                </button>
                            </div>
                        </template>
                    </div>
                </template>
            </div>

            <div class="mt-3 flex items-center gap-3 border-t border-ink/10 pt-3">
                <p class="min-w-0 flex-1 text-[13px] leading-snug text-ink/70" aria-live="polite" x-text="hint"></p>
                <button type="button" x-on:click="commit()" :disabled="!start" dusk="cal-done"
                        class="min-h-[44px] rounded-full bg-pine px-6 text-sm font-semibold text-cream transition-colors hover:bg-pine/90 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss/60 focus-visible:ring-offset-2 disabled:opacity-40">
                    Done
                </button>
            </div>
        </div>
    </div>
</template>
