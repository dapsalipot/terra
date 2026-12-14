<div>
    <x-page-header title="Host dashboard">
        Welcome back, {{ Str::finish($host->name, '.') }}
        <x-slot:actions>
            {{-- On a phone the tab bar's raised "New trip" disc is this same action. --}}
            <a href="{{ route('host.trips.create') }}" wire:navigate
               class="max-md:hidden con-btn con-btn-primary">
                <svg viewBox="0 0 24 24" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                New trip
            </a>
        </x-slot:actions>
    </x-page-header>

    {{-- A new account is offered the tour of the console here, once. It reads nothing of this page and asks nothing of it. --}}
    <livewire:onboarding.welcome />

    {{-- A trip with nowhere to send the money is not shown to anybody, so say so first and say what fixes it. --}}
    @if($onHold)
        <x-host.hold-banner :missing="$missingPayment" :published="$publishedCount" />
    @endif

    {{-- Only numbers a host can act on. "0 followers" was never a task. One surface, so they read as one line of facts. --}}
    <x-stat-row compact :items="[
        ['label' => 'Confirmed guests', 'value' => $confirmedGuests, 'note' => 'across all schedules', 'href' => route('host.trips.index')],
        ['label' => 'Payments to confirm', 'value' => $toConfirm, 'note' => $toConfirm ? 'joiners waiting on you' : 'nothing waiting', 'tone' => $toConfirm ? 'terra' : null],
        ['label' => 'Holds awaiting payment', 'value' => $awaitingPayment, 'note' => 'places reserved but unpaid'],
    ]" />

    {{-- ═══ GO LIVE ═══ --}}
    {{-- The first steps stay on this card until the first trip is live and has a booking, so a new host sees what comes next, in order.
         Both are read from the figures above: no query of their own. A booking that is waiting on a payment counts, as it is a joiner who booked. --}}
    @php($hasBooking = $confirmedGuests + $toConfirm + $awaitingPayment > 0)
    @php($firstSteps = $publishedCount === 0 || ! $hasBooking)
    @if($onHold || $completeness['percent'] < 100 || $firstSteps)
        <x-section :title="$onHold ? 'Get ready to go live' : ($firstSteps ? 'Get started' : 'Finish your page')"
                   :sub="$firstSteps && ! $onHold ? 'The steps to your first booking, in order.' : 'Joiners choose a host by their page, and can only book a host who says how to be paid.'"
                   sub-class="max-sm:hidden" dusk="go-live">
            <ul class="divide-y divide-ink/10 border-t border-ink/10">
                <li class="flex items-center gap-3 py-3 sm:gap-4 sm:py-3.5">
                    <span class="max-sm:hidden grid place-items-center w-9 h-9 rounded-full shrink-0 {{ $onHold ? 'bg-terra/[.12] text-terra-deep' : 'bg-moss/[.15] text-pine' }}" aria-hidden="true">
                        <svg viewBox="0 0 24 24" class="w-[18px] h-[18px]" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $onHold ? 'M3.5 9.5h17M5 6h14a1.5 1.5 0 0 1 1.5 1.5v9A1.5 1.5 0 0 1 19 18H5a1.5 1.5 0 0 1-1.5-1.5v-9A1.5 1.5 0 0 1 5 6zM7 14.5h4' : 'M5 12.5l4.5 4.5L19 7.5' }}"/></svg>
                    </span>
                    <div class="min-w-0 flex-1">
                        <p class="font-semibold">Payment details
                            <x-badge :tone="$onHold ? 'terra' : 'moss'" class="ml-1.5 align-middle">{{ $onHold ? 'Required' : 'Saved' }}</x-badge>
                        </p>
                        <p class="text-sm text-ink/65 {{ $onHold ? '' : 'max-sm:hidden' }}">
                            {{ $onHold ? 'Still needed: '.implode(', ', $missingPayment).'.' : 'Joiners are shown where to send their payment.' }}
                        </p>
                    </div>
                    <a href="{{ route('host.payments', ['tab' => 'accounts']) }}" wire:navigate dusk="go-live-payment"
                       class="con-btn shrink-0 {{ $onHold ? 'con-btn-primary' : '' }}">{{ $onHold ? 'Add details' : 'Review' }}</a>
                </li>

                @if($completeness['percent'] < 100)
                    <li class="py-3 sm:py-3.5">
                        <div class="flex items-center gap-3 sm:gap-4">
                            <span class="max-sm:hidden grid place-items-center w-9 h-9 rounded-full bg-moss/[.15] text-pine shrink-0 text-xs font-bold tabular-nums" aria-hidden="true">{{ $completeness['percent'] }}%</span>
                            <div class="min-w-0 flex-1">
                                <p class="font-semibold"><span class="max-sm:hidden">Your page is </span>{{ $completeness['percent'] }}% complete</p>
                                <div class="mt-1.5 h-1.5 rounded-full bg-ink/10 overflow-hidden" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $completeness['percent'] }}" aria-label="Page completeness">
                                    <div class="h-full bg-moss" style="width: {{ $completeness['percent'] }}%"></div>
                                </div>
                            </div>
                            <a href="{{ route('host.profile') }}" wire:navigate class="con-btn shrink-0">Finish page</a>
                        </div>
                        <ul class="mt-2 space-y-1.5 sm:mt-3 sm:pl-[3.25rem]">
                            @foreach(array_slice($completeness['todo'], 0, 3) as $item)
                                {{-- A phone is shown the first thing to do; the page it opens has the rest. --}}
                                <li class="text-sm text-ink/70 max-sm:truncate {{ $loop->first ? '' : 'max-sm:hidden' }}"><span class="font-semibold text-ink/85">{{ $item['label'] }}</span> · {{ $item['hint'] }}</li>
                            @endforeach
                        </ul>
                    </li>
                @endif

                {{-- The two steps after the page: a trip that is live, and the first booking on it. The one to do next is the one primary button.
                     Only while they are still first steps: a host who has been booked is shown the card as it always was. --}}
                @if($firstSteps)
                @php($steps = [
                    [
                        'key' => 'trip', 'done' => $publishedCount > 0, 'title' => 'Publish your first trip',
                        'todo' => \App\Livewire\Host\Trips\Create::LAST_STEP.' short steps, and your draft saves as you go.',
                        'did' => $publishedCount.' '.\Illuminate\Support\Str::plural('trip', $publishedCount).' published.',
                        'href' => route('host.trips.create'), 'go' => 'Post a trip', 'again' => 'New trip',
                        'icon' => 'M12 21s7-6.4 7-11a7 7 0 1 0-14 0c0 4.6 7 11 7 11zM12 12.2a2.2 2.2 0 1 0 0-4.4 2.2 2.2 0 0 0 0 4.4z',
                        'primary' => ! $onHold && $publishedCount === 0,
                    ],
                    [
                        'key' => 'booking', 'done' => $hasBooking, 'title' => 'Get your first booking',
                        // A held trip is a 404 to anyone who has not booked it, so it is not live, and there is nothing to share yet.
                        'todo' => $publishedCount > 0 && ! $onHold ? 'Share the link, a Facebook post or a QR code from My trips.' : 'Comes once a trip is live.',
                        'did' => 'Guests and payments are counted above.',
                        // Once it is done there is nowhere to send them, so this row has no 'again' as the trip row does.
                        'href' => $publishedCount > 0 && ! $onHold && ! $hasBooking ? route('host.trips.index') : null, 'go' => 'Share a trip',
                        'icon' => 'M12 12.6a3.7 3.7 0 1 0 0-7.4 3.7 3.7 0 0 0 0 7.4zM4.6 20.2c0-4.1 3.4-6.2 7.4-6.2s7.4 2.1 7.4 6.2',
                        'primary' => ! $onHold && $publishedCount > 0 && ! $hasBooking,
                    ],
                ])
                @foreach($steps as $step)
                    <li class="flex items-center gap-3 py-3 sm:gap-4 sm:py-3.5">
                        <span class="max-sm:hidden grid place-items-center w-9 h-9 rounded-full shrink-0 {{ $step['done'] ? 'bg-moss/[.15] text-pine' : 'bg-ink/[.06] text-ink/70' }}" aria-hidden="true">
                            <svg viewBox="0 0 24 24" class="w-[18px] h-[18px]" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $step['done'] ? 'M5 12.5l4.5 4.5L19 7.5' : $step['icon'] }}"/></svg>
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="font-semibold">{{ $step['title'] }}
                                @if($step['done'])
                                    <x-badge tone="moss" class="ml-1.5 align-middle">Done</x-badge>
                                @endif
                            </p>
                            <p class="text-sm text-ink/65 {{ $step['done'] ? 'max-sm:hidden' : '' }}">{{ $step['done'] ? $step['did'] : $step['todo'] }}</p>
                        </div>
                        @if($step['href'])
                            <a href="{{ $step['href'] }}" wire:navigate dusk="go-live-{{ $step['key'] }}"
                               class="con-btn shrink-0 {{ $step['primary'] ? 'con-btn-primary' : '' }}">{{ $step['done'] ? $step['again'] : $step['go'] }}</a>
                        @endif
                    </li>
                @endforeach
                @endif
            </ul>
        </x-section>
    @endif

    {{-- ═══ NEEDS YOU + MONEY ═══ --}}
    {{-- "Needs you" is only there when something does, so an empty card never takes a screen of its own. A host with no trip yet
         still gets it: it is where "Start your first one" lives. Money then has the row to itself. --}}
    @php($showNeeds = count($needs) > 0 || $tripCount === 0)
    {{-- grid-cols-1, not a bare grid: an implicit column grows to its widest no-wrap line, and a long trip name pushed this
         card past a phone's edge. minmax(0, 1fr) lets the lines truncate instead. --}}
    <div class="mt-5 grid grid-cols-1 gap-x-5 {{ $showNeeds ? 'lg:grid-cols-2' : '' }}">
        @if($showNeeds)
        <x-section title="Needs you" dusk="needs-you">
            @forelse($needs as $row)
                @if($loop->first)<ul class="divide-y divide-ink/10 border-t border-ink/10">@endif
                <li>
                    <a href="{{ route('host.roster', $row['departure']) }}" wire:navigate dusk="need-{{ $row['key'] }}"
                       class="flex items-center gap-3 py-3.5 min-h-[56px] transition-colors hover:bg-ink/[.02]">
                        <span class="w-1.5 self-stretch rounded-full bg-terra" aria-hidden="true"></span>
                        <span class="min-w-0 flex-1">
                            <span class="block font-semibold">{{ $row['text'] }}</span>
                            <span class="block text-sm text-ink/65 truncate">{{ $row['departure']->trip->title }} · {{ $row['departure']->starts_at->format('D j M') }}</span>
                        </span>
                        <svg viewBox="0 0 24 24" class="w-4 h-4 text-ink/40 shrink-0" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 6l6 6-6 6"/></svg>
                    </a>
                </li>
                @if($loop->last)</ul>@endif
            @empty
                <p class="text-ink/65">
                    @if($tripCount === 0)
                        You have no trips yet.
                        <a href="{{ route('host.trips.create') }}" wire:navigate class="font-semibold text-pine underline underline-offset-4">Start your first one.</a>
                    @else
                        Nothing is waiting on you.
                    @endif
                </p>
            @endforelse
        </x-section>
        @endif

        {{-- What the roster has recorded, as a statement: joiners pay the host directly, so this is a record, not a balance held. --}}
        <x-section title="Money" :more="['Payment details', route('host.payments', ['tab' => 'accounts'])]" dusk="money" class="lg:mt-0">
            @php($fmt = fn ($n) => $currency.' '.number_format($n))
            @if($money['booked'] <= 0 && $money['refunds_owed'] <= 0)
                <p class="text-ink/65">Nothing booked yet. What joiners pay shows here once you confirm someone.</p>
            @else
                {{-- Two to a row on a phone (label, figure, note), a plain statement down the card from sm up. --}}
                <dl class="border-t border-ink/10 divide-y divide-ink/10 max-sm:grid max-sm:grid-cols-2 max-sm:divide-y-0">
                    @foreach([
                        ['Received this month', $fmt($money['collected_month']), null, false],
                        ['Received in total', $fmt($money['collected']), 'of '.$fmt($money['booked']).' booked', false],
                        ['Still to arrive', $fmt($money['owed']), $money['overdue'] ? $money['overdue'].' overdue · '.$fmt($money['overdue_amount']) : null, (bool) $money['overdue']],
                        ['Refunds to send', $fmt($money['refunds_owed']), $money['refunds_owed_count'] ? $money['refunds_owed_count'].' '.\Illuminate\Support\Str::plural('booking', $money['refunds_owed_count']) : null, $money['refunds_owed_count'] > 0],
                    ] as [$label, $amount, $note, $hot])
                        <div class="py-3 max-sm:px-3 max-sm:odd:pl-0 max-sm:even:border-l max-sm:even:border-ink/10 max-sm:even:pr-0 max-sm:[&:nth-child(-n+2)]:border-b max-sm:[&:nth-child(-n+2)]:border-ink/10
                                    sm:grid sm:grid-cols-[minmax(0,1fr)_auto] sm:items-baseline sm:gap-x-4">
                            <dt class="text-sm font-semibold text-ink/85 sm:col-start-1 sm:row-start-1">{{ $label }}</dt>
                            <dd class="mt-0.5 text-lg font-semibold tabular-nums sm:mt-0 sm:col-start-2 sm:row-start-1">{{ $amount }}</dd>
                            @if($note)<dd class="mt-0.5 text-[13px] leading-snug sm:text-sm sm:col-start-1 sm:row-start-2 {{ $hot ? 'font-semibold text-terra-deep' : 'text-ink/65' }}">{{ $note }}</dd>@endif
                        </div>
                    @endforeach
                </dl>
            @endif
        </x-section>
    </div>

    {{-- ═══ CALENDAR ═══ --}}
    <section class="card overflow-hidden mt-5" aria-label="Calendar" dusk="calendar">
        {{-- On a phone the month takes a line, and the toggle and the pager share the one under it:
             the three cannot share a 375px row without the title wrapping a word per line. --}}
        <header class="flex flex-col sm:flex-row sm:items-center gap-2 sm:gap-3 px-4 py-3 sm:px-5 sm:py-4 border-b border-ink/8">
            <h2 class="tracking-tight font-semibold text-xl sm:flex-1 sm:min-w-0">
                {{ $cursor->format('F Y') }}
                <span class="font-sans font-normal text-base text-ink/65">
                    · {{ $monthDepartures->count() }} {{ \Illuminate\Support\Str::plural('trip', $monthDepartures->count()) }}
                </span>
            </h2>

            {{-- Grid or list. Below sm the grid is unusable, so the list is forced there
                 regardless of this preference. --}}
            <div class="flex items-center justify-between gap-2 sm:contents">
            <div class="flex items-center gap-1 rounded-xl border border-ink/15 p-1 self-start sm:self-auto" role="group" aria-label="Calendar view">
                @foreach([
                    ['grid', 'Calendar', 'M7 3v3M17 3v3M3.5 9h17M4 6h16v14H4z'],
                    ['list', 'Event list', 'M4 6h16M4 12h16M4 18h16'],
                ] as [$key, $label, $icon])
                    <button type="button" wire:click="setView('{{ $key }}')" dusk="view-{{ $key }}"
                            aria-pressed="{{ $view === $key ? 'true' : 'false' }}" aria-label="{{ $label }}"
                            class="inline-flex items-center justify-center gap-1.5 rounded-lg px-3 min-h-[36px] max-sm:min-w-[40px] max-sm:px-2 text-sm font-semibold transition-colors
                                   {{ $view === $key ? 'bg-moss text-cream' : 'text-ink/70 hover:bg-ink/[.05]' }}">
                        <svg viewBox="0 0 24 24" class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $icon }}"/></svg>
                        <span class="max-sm:sr-only">{{ $label }}</span>
                    </button>
                @endforeach
            </div>

            <div class="flex items-center gap-1.5 sm:self-auto">
                <button type="button" wire:click="shiftMonth(-1)" dusk="month-prev" aria-label="Previous month"
                        class="grid place-items-center w-11 h-11 rounded-xl border border-ink/15 hover:border-ink/30 transition-colors">
                    <svg viewBox="0 0 24 24" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 6l-6 6 6 6"/></svg>
                </button>
                <button type="button" wire:click="today" dusk="month-today"
                        class="rounded-xl border border-ink/15 px-4 min-h-[44px] text-sm font-semibold hover:border-ink/30 transition-colors">Today</button>
                <button type="button" wire:click="shiftMonth(1)" dusk="month-next" aria-label="Next month"
                        class="grid place-items-center w-11 h-11 rounded-xl border border-ink/15 hover:border-ink/30 transition-colors">
                    <svg viewBox="0 0 24 24" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 6l6 6-6 6"/></svg>
                </button>
            </div>
            </div>
        </header>

        {{-- Month grid. Seven columns are unreadable on a phone, so below sm the same
             month renders as a list instead. --}}
        <div class="{{ $isList ? 'hidden' : '' }}">
            <div class="grid grid-cols-7 border-b border-ink/8">
                @foreach(['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $dow)
                    <div class="marker text-[10px] font-semibold text-ink/65 text-center py-2">{{ $dow }}</div>
                @endforeach
            </div>

            @foreach($weeks as $week)
                <div class="grid grid-cols-7 border-b border-ink/8 last:border-b-0">
                    @foreach($week as $day)
                        @php($key = $day['date']->toDateString())
                        @php($isSelected = $selectedDate === $key)
                        {{-- aspect-square, not a fixed height: the console is full-width now,
                             so a 7rem cell under a 275px column read as a squat letterbox. --}}
                        <div class="border-r border-ink/8 last:border-r-0 sm:aspect-square sm:p-1.5 sm:flex sm:flex-col {{ $day['inMonth'] ? '' : 'bg-cream/40' }}">

                            {{-- PHONE: the whole cell is a target. 48px of column will not carry
                                 a title, so it carries dots and the day's trips list below. --}}
                            @php($offNote = $day['departures']->map(fn ($d) => $d->offLabel())->filter()->countBy()->map(fn ($n, $label) => $n.' '.strtolower($label))->implode(', '))
                            <button type="button" wire:click="selectDate('{{ $key }}')"
                                    dusk="day-{{ $key }}"
                                    aria-pressed="{{ $isSelected ? 'true' : 'false' }}"
                                    aria-label="{{ $day['date']->format('j F') }}{{ $day['departures']->count() ? ', '.$day['departures']->count().' trips' : ', no trips' }}{{ $offNote ? ', '.$offNote : '' }}"
                                    class="sm:hidden w-full min-h-[3.25rem] flex flex-col items-center justify-center gap-1 transition-colors
                                           {{ $isSelected ? 'bg-moss/20' : '' }}">
                                <span class="grid place-items-center w-7 h-7 rounded-full text-xs font-semibold tabular-nums
                                             {{ $day['isToday'] ? 'bg-terra text-cream' : ($day['inMonth'] ? 'text-ink/70' : 'text-ink/65') }}">
                                    {{ $day['date']->format('j') }}
                                </span>
                                <span class="flex items-center justify-center gap-0.5 h-1.5">
                                    @foreach($day['departures']->take(3) as $dep)
                                        <span class="w-1.5 h-1.5 rounded-full {{ $dep->offLabel() ? 'bg-ink/40' : ($dep->spotsLeft() === 0 ? 'bg-terra' : 'bg-moss') }}"></span>
                                    @endforeach
                                    @if($day['departures']->count() > 3)
                                        <span class="text-[8px] font-bold text-ink/65 leading-none">+{{ $day['departures']->count() - 3 }}</span>
                                    @endif
                                </span>
                            </button>

                            {{-- TABLET AND UP: the cell has room for the cards themselves. --}}
                            <div class="hidden sm:flex sm:flex-col sm:min-h-0 sm:flex-1">
                            <div class="flex items-center justify-between px-1 mb-1">
                                <span class="text-xs font-semibold tabular-nums {{ $day['inMonth'] ? 'text-ink/70' : 'text-ink/65' }}">
                                    {{ $day['date']->format('j') }}
                                </span>
                                @if($day['isToday'])
                                    <span class="rounded-full bg-terra text-cream px-1.5 py-0.5 text-[9px] font-bold uppercase tracking-wide">Today</span>
                                @endif
                            </div>

                            {{-- scrolls rather than bursting the square when a day is busy --}}
                            <div class="space-y-1 sm:overflow-y-auto sm:min-h-0 sm:flex-1">
                                @foreach($day['departures'] as $dep)
                                    @php($full = $dep->spotsLeft() === 0)
                                    {{-- A multi-day trip appears on every day it runs, so each chip has to say
                                         which day it is. Without that, three days of one traverse read as three
                                         separate departures — the reason this used to only mark the start. --}}
                                    @php($span = $dep->spanDays())
                                    @php($dayNo = $span > 1 ? $dep->dayNumberOn($day['date']) : 0)
                                    @php($off = $dep->offLabel())
                                    <a href="{{ route('host.roster', $dep) }}" wire:navigate dusk="cal-departure-{{ $dep->id }}-{{ $day['date']->toDateString() }}"
                                       title="{{ $dep->trip->title }}{{ $dayNo ? ' — day '.$dayNo.' of '.$span : '' }} — {{ $dep->heldCount() }} of {{ $dep->capacity }} held{{ $off ? ' — '.strtolower($off) : '' }}"
                                       class="block rounded-lg px-2.5 py-2 transition-colors {{ $off ? 'bg-ink/[.06]' : ($full ? 'glass-terra' : 'glass-moss') }}
                                              {{ $dayNo > 1 ? 'rounded-l-none border-l-2 border-dashed border-pine/30' : '' }}">
                                        <span class="block text-[11px] font-bold leading-tight truncate {{ $off ? 'text-ink/65' : ($full ? 'text-ink' : 'text-pine') }}">
                                            {{ $dep->trip->title }}
                                        </span>
                                        @if($off)
                                            <span class="block text-[10px] font-bold text-terra-deep">{{ $off }}</span>
                                        @endif
                                        <span class="block text-[10px] font-semibold tabular-nums {{ $off ? 'text-ink/65' : ($full ? 'text-ink/70' : 'text-pine') }}">
                                            @if($dayNo)
                                                Day {{ $dayNo }}/{{ $span }} ·
                                            @endif
                                            {{ $dep->heldCount() }}/{{ $dep->capacity }}{{ $full ? ' · full' : '' }}
                                        </span>
                                    </a>
                                @endforeach
                            </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endforeach

            {{-- PHONE: the selected day's trips, in full. --}}
            <div class="sm:hidden border-t border-ink/8">
                @forelse($selectedDepartures as $dep)
                    @php($full = $dep->spotsLeft() === 0)
                    @php($off = $dep->offLabel())
                    <a href="{{ route('host.roster', $dep) }}" wire:navigate dusk="day-trip-{{ $dep->id }}"
                       class="flex items-center gap-3 px-4 py-3 border-b border-ink/8 last:border-b-0">
                        <span class="w-1 self-stretch rounded-full {{ $off ? 'bg-ink/40' : ($full ? 'bg-terra' : 'bg-moss') }}"></span>
                        <span class="min-w-0 flex-1">
                            <span class="block font-semibold truncate">{{ $dep->trip->title }}</span>
                            <span class="block text-sm text-ink/65 tabular-nums">
                                {{-- The whole span, so a trip listed under the 25th does not look like it
                                     starts there when it actually began on the 24th. --}}
                                {{ $dep->starts_at->format('D j M') }}@if($dep->isMultiDay()) – {{ $dep->ends_at->format('D j M') }}@endif
                                · {{ $dep->heldCount() }}/{{ $dep->capacity }}{{ $full ? ' · full' : '' }}
                            </span>
                            @if($off)
                                <x-badge tone="terra" class="mt-1">{{ $off }}</x-badge>
                            @endif
                        </span>
                        <svg viewBox="0 0 24 24" class="w-4 h-4 text-ink/40 shrink-0" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 6l6 6-6 6"/></svg>
                    </a>
                @empty
                    <p class="px-4 py-6 text-center text-sm text-ink/65">
                        {{ $monthDepartures->isEmpty() ? 'Nothing scheduled in '.$cursor->format('F').'.' : 'Tap a marked day to see its trips.' }}
                    </p>
                @endforelse
            </div>

            @if($monthDepartures->isEmpty())
                <p class="hidden sm:block px-5 py-6 text-center text-sm text-ink/65 border-t border-ink/8">
                    Nothing scheduled in {{ $cursor->format('F Y') }}.
                </p>
            @endif
        </div>

        {{-- List: only when chosen. The phone keeps the calendar now. --}}
        <div class="{{ $isList ? '' : 'hidden' }} divide-y divide-ink/8">
            @forelse($monthDepartures as $dep)
                @php($full = $dep->spotsLeft() === 0)
                @php($off = $dep->offLabel())
                <a href="{{ route('host.roster', $dep) }}" wire:navigate dusk="list-departure-{{ $dep->id }}"
                   class="flex flex-wrap items-center gap-4 px-5 py-4 hover:bg-ink/[.02] transition-colors">
                    <div class="text-center shrink-0 w-12">
                        <div class="marker text-[10px] font-semibold text-ink/65">{{ $dep->starts_at->format('M') }}</div>
                        <div class="tracking-tight font-bold text-2xl leading-none tabular-nums">{{ $dep->starts_at->format('j') }}</div>
                    </div>

                    <div class="min-w-0 flex-1">
                        <div class="font-semibold truncate">{{ $dep->trip->title }}</div>
                        <div class="text-sm text-ink/65 truncate">
                            {{ $dep->starts_at->format('l') }}
                            @if($dep->trip->place)<span class="text-ink/65">·</span> {{ $dep->trip->place->name }}@endif
                            <span class="text-ink/65">·</span> {{ $dep->starts_at->diffForHumans() }}
                        </div>
                    </div>

                    {{-- The list has room the grid cell does not, so it says more. --}}
                    <div class="hidden sm:flex items-center gap-3 w-48 shrink-0">
                        <div class="flex-1 h-1.5 rounded-full bg-ink/10 overflow-hidden">
                            <div class="h-full {{ $off ? 'bg-ink/40' : ($full ? 'bg-terra' : 'bg-moss') }}" style="width: {{ $dep->capacity ? min(100, (int) round($dep->heldCount() / $dep->capacity * 100)) : 0 }}%"></div>
                        </div>
                        <span class="text-sm font-bold tabular-nums shrink-0">{{ $dep->heldCount() }}/{{ $dep->capacity }}</span>
                    </div>
                    <span class="sm:hidden text-sm text-ink/65 tabular-nums">{{ $dep->heldCount() }}/{{ $dep->capacity }} held</span>

                    {{-- Seats left would read as open for booking, and a date that is off takes none. --}}
                    @if($off)
                        <x-badge tone="terra" class="shrink-0">{{ $off }}</x-badge>
                    @else
                        <span class="shrink-0 rounded-full px-3 py-1 text-xs font-bold {{ $full ? 'bg-terra/15 text-ink' : 'bg-moss/15 text-pine' }}">
                            {{ $full ? 'Full' : $dep->spotsLeft().' left' }}
                        </span>
                    @endif

                    <svg viewBox="0 0 24 24" class="w-4 h-4 text-ink/40 shrink-0" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 6l6 6-6 6"/></svg>
                </a>
            @empty
                <p class="px-5 py-8 text-center text-ink/65">Nothing scheduled in {{ $cursor->format('F Y') }}.</p>
            @endforelse
        </div>
    </section>

    {{-- ═══ NEXT UP ═══ --}}
    @if($nextUp->isNotEmpty())
        <x-section title="Next up" :more="['All trips', route('host.trips.index')]">
            <ul class="divide-y divide-ink/10 border-t border-ink/10 -mb-2">
                @foreach($nextUp as $dep)
                    @php($down = $dep->trip->isTakenDown())
                    @php($pct = $dep->capacity ? min(100, (int) round($dep->heldCount() / $dep->capacity * 100)) : 0)
                    <li>
                        <a href="{{ route('host.roster', $dep) }}" wire:navigate dusk="next-up-{{ $dep->id }}"
                           class="flex items-center gap-3 py-3 min-h-[72px] transition-colors hover:bg-ink/[.02] sm:gap-4">
                            {{-- The date as a tile, so the row does not have to say it twice. --}}
                            <span class="shrink-0 w-12 rounded-xl border border-ink/10 bg-white py-1.5 text-center" aria-hidden="true">
                                <span class="marker block text-[10px] font-semibold text-terra-deep">{{ $dep->starts_at->format('M') }}</span>
                                <span class="block tracking-tight font-bold text-xl leading-tight tabular-nums">{{ $dep->starts_at->format('j') }}</span>
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block font-semibold leading-snug line-clamp-2 sm:truncate">{{ $dep->trip->title }}</span>
                                <span class="block text-sm text-ink/65">{{ $dep->starts_at->format('D j M'.($dep->starts_at->isCurrentYear() ? '' : ' Y')) }} · {{ $dep->starts_at->diffForHumans() }}</span>
                                {{-- Its bookings are still the host's to run, so it stays here, but it must not read as a trip filling up. --}}
                                @if($down)
                                    <x-badge tone="terra" class="mt-1">Taken down</x-badge>
                                @endif
                                {{-- A phone has no room beside the text, so the seats go under it. --}}
                                <span class="sm:hidden mt-1.5 flex items-center gap-2">
                                    <span class="flex-1 h-1.5 rounded-full bg-ink/10 overflow-hidden">
                                        <span class="block h-full {{ $down ? 'bg-ink/40' : 'bg-moss' }}" style="width: {{ $pct }}%"></span>
                                    </span>
                                    <span class="text-[13px] font-bold text-ink/70 shrink-0 tabular-nums">{{ $dep->heldCount() }}/{{ $dep->capacity }}</span>
                                </span>
                            </span>
                            <span class="hidden sm:flex items-center gap-3 w-44 shrink-0">
                                <span class="flex-1 h-1.5 rounded-full bg-ink/10 overflow-hidden">
                                    <span class="block h-full {{ $down ? 'bg-ink/40' : 'bg-moss' }}" style="width: {{ $pct }}%"></span>
                                </span>
                                <span class="text-sm font-bold text-ink/70 shrink-0 tabular-nums">{{ $dep->heldCount() }}/{{ $dep->capacity }}</span>
                            </span>
                            <svg viewBox="0 0 24 24" class="w-4 h-4 text-ink/40 shrink-0" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 6l6 6-6 6"/></svg>
                        </a>
                    </li>
                @endforeach
            </ul>
        </x-section>
    @endif
</div>
