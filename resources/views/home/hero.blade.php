{{-- The home page's first screen: a full view of joiners crossing the Mount Pulag ridge above the clouds, with the
     search on it. The top bar sits clear over the photo until the page is scrolled (see the site layout). --}}
<section class="relative isolate flex min-h-[100svh] flex-col items-center overflow-hidden bg-pine px-5 pb-36 pt-[calc(68px+4svh)] text-center md:pb-24 md:pt-[calc(68px+9svh)]" aria-labelledby="hero-title" dusk="home-hero">
    <img src="{{ asset('images/stock/pulag-climb.jpg') }}" alt="Hikers crossing a ridge above a sea of clouds on Mount Pulag"
         width="1600" height="1071" fetchpriority="high" class="absolute inset-0 -z-20 h-full w-full object-cover object-[50%_65%]">
    {{-- Darker at the top for the bar and at the foot for the cue, and a soft pool behind the words, as the clouds
         there are near white. The contrast audit skips text over a picture, so keep these measured by hand. --}}
    <div class="absolute inset-0 -z-10 bg-gradient-to-b from-ink/60 via-ink/20 to-ink/55" aria-hidden="true"></div>
    <div class="absolute inset-0 -z-10 bg-[radial-gradient(ellipse_100%_42%_at_50%_37%,rgba(31,28,21,.75),rgba(31,28,21,0)_100%)] md:bg-[radial-gradient(ellipse_75%_40%_at_50%_31%,rgba(31,28,21,.72),rgba(31,28,21,0)_100%)]" aria-hidden="true"></div>

    <h1 id="hero-title" class="max-w-4xl text-balance text-5xl font-semibold tracking-tight text-cream [text-shadow:0_2px_24px_rgba(31,28,21,.55)] sm:text-6xl lg:text-7xl">Find your next group trip</h1>
    <p class="mt-4 max-w-xl text-pretty text-base text-cream [text-shadow:0_1px_14px_rgba(31,28,21,.7)] md:text-lg">Join a departure led by a local host. Pick a trip, reserve a seat, and show up.</p>

    <div class="mt-8 w-full max-w-2xl">
        @include('home.search')
    </div>

    @if(count($types))
        <nav aria-label="Trip types" class="mt-5 w-full max-w-2xl">
            <ul class="flex flex-wrap justify-center gap-2">
                @foreach($types as $type)
                    <li>
                        <a href="{{ route('trips.index', ['category' => $type['key']]) }}"
                           class="inline-flex min-h-[44px] items-center gap-2 rounded-full border border-cream/25 bg-ink/45 px-4 text-sm font-semibold text-cream backdrop-blur transition hover:bg-ink/65">
                            <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $type['icon'] }}"/></svg>
                            {{ $type['label'] }}
                        </a>
                    </li>
                @endforeach
            </ul>
        </nav>
    @endif

    {{-- Sign-up and hosting, out loud on the first screen: two solid buttons set apart from the see-through type
         chips, each over a link down the page to what its side gets. Role is picked at sign-up and never switched, so
         a host is offered only their next trip, and a joiner, who has an account and chose that side, is offered
         neither. --}}
    @php($heroViewer = auth()->user())
    @if(! $heroViewer || $heroViewer->role === 'host')
        @php($cta = 'inline-flex min-h-[56px] w-full items-center justify-center whitespace-nowrap rounded-full px-3 text-[15px] font-semibold shadow-lg shadow-ink/30 transition active:scale-[.98] md:px-8 md:text-base')
        @php($more = 'inline-flex min-h-[46px] w-full items-center justify-center gap-1.5 whitespace-nowrap rounded-full border border-cream/60 bg-ink/55 px-2 text-[13.5px] font-semibold text-cream backdrop-blur transition hover:bg-ink/70 focus:outline-none focus-visible:ring-2 focus-visible:ring-cream md:min-h-[48px] md:gap-2 md:text-[15px]')
        @php($pairs = $heroViewer
            ? [[route('host.trips.create'), 'Create a trip', 'bg-terra text-cream hover:bg-terra-deep', 'hosts', 'What hosts get']]
            : [
                [route('register'), 'Create an account', 'bg-terra text-cream hover:bg-terra-deep', 'joiners', 'What joiners get'],
                [route('register', ['role' => 'host']), 'Host your Trips', 'bg-cream text-ink hover:bg-surface', 'hosts', 'What hosts get'],
            ])
        <div class="mt-[18px] w-full max-w-md md:mt-14" dusk="hero-cta">
            <div class="flex flex-wrap justify-center gap-3">
                @foreach($pairs as [$href, $label, $look, $section, $words])
                    <div class="flex flex-1 basis-36 flex-col gap-2 md:min-w-[13rem] md:flex-none md:gap-2.5">
                        <a href="{{ $href }}" class="{{ $cta }} {{ $look }}">{{ $label }}</a>
                        <a href="#{{ $section }}" class="{{ $more }}" dusk="hero-{{ $section }}">{{ $words }}
                            <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
                        </a>
                    </div>
                @endforeach
            </div>
            {{-- Its own shade, because on tall screens this line lands on bright cloud. --}}
            <p class="mx-auto mt-3 w-fit max-w-full rounded-2xl bg-ink/45 px-4 py-1.5 text-sm font-medium text-cream backdrop-blur">
                <span class="block sm:inline">{{ $heroViewer ? 'Post your next trip in a few minutes.' : 'Free to sign up. List trips to 3 places free.' }}</span>
                <span class="block sm:inline">joinr.ph takes no cut.</span>
            </p>
        </div>
    @endif

    <a href="#below-hero" class="absolute bottom-[5.5rem] left-1/2 inline-flex min-h-[44px] -translate-x-1/2 items-center gap-2 whitespace-nowrap text-sm font-semibold text-cream [text-shadow:0_1px_10px_rgba(31,28,21,.7)] md:bottom-6">
        Where to next?
        <svg viewBox="0 0 24 24" class="h-4 w-4 animate-bounce motion-reduce:animate-none" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
    </a>
</section>
