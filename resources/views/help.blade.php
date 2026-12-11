{{--
    Help: how joinr.ph works in plain words, and what its few special words mean.

    Public, so a guest can read it before signing up. It opens in the shell of whoever is signed in, as account settings does: a host's
    console, an admin's, or the public site for a joiner or a guest, with that shell's own navigation around it. The reader's own guide
    comes first. Each guide is a real order of steps, so its steps are numbered; the words are the Glossary, the same lines the "?" beside
    a setting shows.
--}}
@php($me = auth()->user())
@php($console = $me && ($me->isAdmin() || $me->isHost()))
@php($shell = $me?->isAdmin() ? 'layouts.admin' : ($me?->isHost() ? 'layouts.host' : 'layouts.site'))
@php($block = $console ? 'card' : 'flat-section')
@php($hours = \App\Support\PaymentTerms::describeHours(\App\Models\Trip::DEFAULT_PROOF_HOURS))
@php($free = \App\Support\HostPlaceLimit::free())

{{-- A step is [what it is, what to do, and optionally a way there: [label, address]]. A host's ways lead into the console, so only a host is shown them. --}}
@php($guides = [
    'joiner' => [
        'title' => 'Joining a trip',
        'sub' => 'From finding a trip to the day you travel.',
        'steps' => [
            ['Find a trip', "Search Explore by place, type and date, or swipe through Discover. Open a host's page to see their other trips and to follow them.", ['Explore trips', route('trips.index')]],
            ['Pick a date and join', 'Open a trip, choose a date and tap Join this trip. You need an account to book, and making one takes a minute. If a date is full, join its waitlist and you get an email when a seat opens.', null],
            ['Say who is going', 'Give a mobile number, then a name, birthday, gender and emergency contact for each seat. Save emergency contacts once in Account settings and pick them on every booking. Some trips also ask for an ID photo.', null],
            ['Pay the host directly', 'joinr.ph takes no cut and holds no money. Your booking page lists the ways the host takes payment, so pay them through one of those.', null],
            ['Send proof of payment', 'On your booking page, send the reference number from your payment, and a screenshot if you have one. On an Automatic trip your seat is confirmed straight away, and released if no proof arrives by the deadline your booking shows.', null],
            ['Get your QR pass', 'When the host marks you as paid, your booking page shows your QR pass, and you get an email for each update. To change a traveller or cancel, use the same page.', null],
            ['Travel', 'Show your QR pass at check-in. Chat with your group from your booking page, and rate the trip and your host afterwards. Your trips shows every booking on a calendar, and Your Philippines maps where you have been.', null],
        ],
    ],
    'host' => [
        'title' => 'Hosting trips',
        'sub' => 'From getting paid to running the day.',
        'steps' => [
            ['Say where you get paid', 'In Payments, add at least one payout account: a payment method, an account number and the name on the account. Until you do, your trips stay hidden from everyone.', ['Payout accounts', route('host.payments', ['tab' => 'accounts'])]],
            ['Finish your page', 'Joiners choose a host by their page, so add a photo, a short bio and a few tags. It lives at joinr.ph/yourname.', ['Your page', route('host.profile')]],
            ['Post a trip', "A new trip takes six short steps: where, the trip, what's included, logistics, pricing and publish. Your draft saves as you go. Copy a past trip to start from it, or add many dates at once. A free host can run trips to {$free} places at a time, with any number of dates.", ['New trip', route('host.trips.create')]],
            ['Choose how bookings are confirmed', "Automatic gives a joiner their seat at once, then {$hours} to send proof of payment unless you set another time. I confirm first makes each booking a request that you accept before the joiner sees how to pay. Deadlines for a down payment or the balance are optional.", null],
            ['Share it', 'Once it is published, share the trip as a link, a Facebook post or a QR code from My trips. How widely it is listed is your choice: everyone, followers first, or link only.', ['My trips', route('host.trips.index')]],
            ['Confirm payments', 'When a joiner sends proof you get an email, and it waits under Payments to confirm. Check the reference against your account, then confirm or reject it. Confirming issues their QR pass.', ['Payments', route('host.payments')]],
            ['Run the trip', "Open a date's roster to see who is coming, add walk-in guests and mark refunds. On the day, scan QR passes to check joiners in. Chat with your group, and reply to reviews afterwards.", null],
        ],
    ],
])

{{-- Whose guide comes first: a host's own, otherwise a joiner's (most people who read this before signing up are looking for a trip). --}}
@php($order = $me?->isHost() ? ['host', 'joiner'] : ['joiner', 'host'])
@php($sections = collect($order)->mapWithKeys(fn ($key) => [$key => $guides[$key]['title']])->all() + ['words' => 'Words we use'])
@php($crumbs = $me?->isAdmin() ? [['Overview', route('admin.dashboard')]] : ($me?->isHost() ? [['Dashboard', route('host.dashboard')]] : []))

{{-- As on the account page: the console's phone top bar scrolls away, so its strip sticks to the top of the screen; the site's header stays, and its
     strip sticks under that. And how far a jump leaves the part from the top. --}}
@php($top = $console ? 'top-0 lg:top-8' : 'top-[68px] lg:top-24')
@php($jump = $console ? 'scroll-mt-24 lg:scroll-mt-8' : 'scroll-mt-[9rem] lg:scroll-mt-28')

<x-dynamic-component :component="$shell" title="Help · joinr.ph" active="help" :meta="\App\Support\PageMeta::help()">
    <div @class(['mx-auto max-w-5xl px-5 py-8 sm:px-6 md:py-12' => ! $console])>
        <x-page-header title="Help" :crumbs="$crumbs" :quiet="$console" :bar="$console">
            How joinr.ph works, in plain words.
            {{-- The tour of the navigation, again, for whoever skipped it or wants it back. A guest has no account to find their way round, and
                 an admin is staff who know the place, so Coach has no stops for either and there is nothing to start. --}}
            @if(\App\Support\Coach::stops($me))
                <x-slot:actions>
                    <button type="button" x-data x-on:click="$dispatch('coach-start')" class="con-btn" dusk="help-tour">Take the tour</button>
                </x-slot:actions>
            @endif
        </x-page-header>

        <div class="items-start lg:grid lg:grid-cols-[11rem_minmax(0,1fr)] lg:gap-12">
            <x-section-nav :sections="$sections" label="Sections of the help page" dusk="help-sections" :top="$top" :bg="$console ? 'bg-white/90' : 'bg-canvas/90'" rail />

            <div @class(['min-w-0 max-w-3xl', 'space-y-4' => $console])>
                @foreach($order as $key)
                    <x-dynamic-component :component="$block" :id="$key" data-spy :title="$guides[$key]['title']" :sub="$guides[$key]['sub']" :class="$jump">
                        <ol class="divide-y divide-ink/10 border-t border-ink/10" dusk="guide-{{ $key }}">
                            @foreach($guides[$key]['steps'] as [$heading, $text, $way])
                                <li class="flex gap-3.5 py-4">
                                    {{-- The number is what the list already says to a screen reader, so it is only drawn. --}}
                                    <span class="mt-0.5 grid h-7 w-7 shrink-0 place-items-center rounded-full bg-pine text-[13px] font-semibold tabular-nums text-cream" aria-hidden="true">{{ $loop->iteration }}</span>
                                    <div class="min-w-0">
                                        <h3 class="font-semibold leading-7">{{ $heading }}</h3>
                                        <p class="text-sm leading-relaxed text-ink/70">{{ $text }}</p>
                                        @if($way && ($key === 'joiner' || $me?->isHost()))
                                            {{-- Padding with an equal negative margin: a 44px target that takes no more room than the words. --}}
                                            <a href="{{ $way[1] }}" wire:navigate
                                               class="-my-1.5 mt-1 inline-flex items-center gap-1 py-3 text-sm font-semibold text-pine underline-offset-4 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss/60">
                                                {{ $way[0] }}
                                                <svg viewBox="0 0 24 24" class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 6l6 6-6 6"/></svg>
                                            </a>
                                        @endif
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                    </x-dynamic-component>
                @endforeach

                <x-dynamic-component :component="$block" id="words" data-spy title="Words we use" sub="The few terms worth knowing. The ? beside a setting shows the same line." :class="$jump">
                    <dl class="divide-y divide-ink/10 border-t border-ink/10" dusk="glossary">
                        @foreach(\App\Support\Glossary::all() as $slug => $entry)
                            <div id="g-{{ $slug }}" class="py-4 {{ $console ? 'scroll-mt-24 lg:scroll-mt-8' : 'scroll-mt-[9rem] lg:scroll-mt-28' }}">
                                <dt class="font-semibold">{{ $entry['term'] }}</dt>
                                <dd class="mt-1 text-sm leading-relaxed text-ink/70">{{ $entry['text'] }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </x-dynamic-component>

                <p class="px-1 text-sm text-ink/65" dusk="help-legal">The small print: <a href="{{ route('terms') }}" class="font-semibold text-pine underline underline-offset-4">Terms and conditions</a> and <a href="{{ route('privacy') }}" class="font-semibold text-pine underline underline-offset-4">Privacy</a>.</p>
            </div>
        </div>
    </div>
</x-dynamic-component>
