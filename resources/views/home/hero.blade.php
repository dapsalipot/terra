{{-- The home page's first screen: a full view of joiners crossing the Mount Pulag ridge above the clouds, with the
     search on it. The top bar sits clear over the photo until the page is scrolled (see the site layout). --}}
<section class="relative isolate flex min-h-[100svh] flex-col items-center overflow-hidden bg-pine px-5 pb-24 pt-[calc(68px+4svh)] text-center max-md:min-h-[100svh] max-md:pb-3 max-md:pt-[calc(68px+1.5svh)] md:pb-24 md:pt-[calc(68px+9svh)]" aria-labelledby="hero-title" data-hero dusk="home-hero">
    <img src="{{ asset('images/stock/pulag-climb.jpg') }}" alt="Hikers crossing a ridge above a sea of clouds on Mount Pulag"
         width="1600" height="1071" fetchpriority="high" class="absolute inset-0 -z-20 h-full w-full object-cover object-[50%_65%]">
    {{-- Darker at the top for the bar and at the foot for the cue, and a soft pool behind the words, as the clouds
         there are near white. The contrast audit skips text over a picture, so keep these measured by hand. --}}
    <div class="absolute inset-0 -z-10 bg-gradient-to-b from-ink/60 via-ink/20 to-ink/55" aria-hidden="true"></div>
    <div class="absolute inset-0 -z-10 bg-[radial-gradient(ellipse_100%_42%_at_50%_37%,rgba(31,28,21,.75),rgba(31,28,21,0)_100%)] md:bg-[radial-gradient(ellipse_75%_40%_at_50%_31%,rgba(31,28,21,.72),rgba(31,28,21,0)_100%)]" aria-hidden="true"></div>
    {{-- On a phone the sign-up buttons and the note sit over the lower part, so it is darker there. --}}
    <div class="absolute inset-x-0 bottom-0 -z-10 h-[60%] bg-gradient-to-t from-ink/80 via-ink/50 via-[55%] to-transparent sm:hidden" aria-hidden="true"></div>

    {{-- A phone's top bar holds the sign alone, so the whole logo is here. From 768px the bar has the full one. --}}
    <x-wordmark tone="dark" size="xl" class="mb-4 md:hidden [filter:drop-shadow(0_2px_12px_rgba(31,28,21,.5))]" />

    <h1 id="hero-title" class="max-w-4xl text-balance text-5xl font-semibold tracking-tight text-cream [text-shadow:0_2px_24px_rgba(31,28,21,.55)] max-sm:text-[length:clamp(1.625rem,7.4vw,2rem)] max-sm:leading-[1.1] sm:text-6xl lg:text-7xl">Find your next group trip</h1>
    {{-- Cut on a phone: the headline and the search say it. --}}
    <p class="mt-4 max-w-xl text-pretty text-base text-cream [text-shadow:0_1px_14px_rgba(31,28,21,.7)] max-md:hidden md:text-lg">Join a departure led by a local host. Pick a trip, reserve a seat, and show up.</p>

    <div class="mt-8 w-full max-w-2xl max-sm:mt-5" data-hero-search>
        @include('home.search')
    </div>

    @if(count($types))
        {{-- On a phone the kinds share one tray, each an icon over its name, so they never wrap. --}}
        <nav aria-label="Trip types" class="mt-5 w-full max-w-2xl max-sm:mt-2.5">
            <ul class="flex flex-wrap justify-center gap-2 max-sm:grid max-sm:grid-flow-col max-sm:auto-cols-fr max-sm:gap-0 max-sm:rounded-[18px] max-sm:border max-sm:border-cream/20 max-sm:bg-ink/50 max-sm:p-0.5 max-sm:backdrop-blur">
                @foreach($types as $type)
                    <li>
                        <a href="{{ route('trips.index', ['category' => $type['key']]) }}"
                           class="inline-flex min-h-[44px] items-center gap-2 rounded-full border border-cream/25 bg-ink/45 px-4 text-sm font-semibold text-cream backdrop-blur transition hover:bg-ink/65 max-sm:flex max-sm:min-h-[48px] max-sm:flex-col max-sm:justify-center max-sm:gap-0.5 max-sm:rounded-2xl max-sm:border-0 max-sm:bg-transparent max-sm:px-0 max-sm:py-1 max-sm:text-[11px] max-sm:backdrop-blur-none">
                            <svg viewBox="0 0 24 24" class="h-5 w-5 max-sm:h-[18px] max-sm:w-[18px]" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $type['icon'] }}"/></svg>
                            {{ $type['label'] }}
                        </a>
                    </li>
                @endforeach
            </ul>
        </nav>
    @endif

    {{-- Sign-up and hosting, out loud on the first screen: two solid buttons set apart from the see-through type
         chips, each over a link down the page to what its side gets. This page is for someone without an account: anyone
         with one is sent on to their own dashboard before it loads. --}}
    @php($cta = 'inline-flex min-h-[56px] w-full items-center justify-center whitespace-nowrap rounded-full px-3 text-[15px] font-semibold shadow-lg shadow-ink/30 max-md:min-h-[48px] max-md:text-sm transition active:scale-[.98] max-[359px]:px-1 max-[359px]:text-[13.5px] md:px-8 md:text-base')
    @php($more = 'inline-flex max-md:hidden min-h-[46px] w-full items-center justify-center gap-1.5 whitespace-nowrap rounded-full border border-cream/60 bg-ink/55 px-2 text-[13.5px] font-semibold text-cream backdrop-blur transition hover:bg-ink/70 focus:outline-none focus-visible:ring-2 focus-visible:ring-cream md:min-h-[48px] md:gap-2 md:text-[15px]')
    @php($pairs = [
        [route('register'), 'Create an account', 'bg-terra text-cream hover:bg-terra-deep', 'joiners', 'For Joiners'],
        [route('register', ['role' => 'host']), 'Host your Trips', 'bg-cream text-ink hover:bg-surface', 'hosts', 'For Hosts'],
    ])
    <div class="mt-[18px] w-full max-w-md max-sm:mt-[clamp(20px,5svh,36px)] md:mt-14" data-hero-actions dusk="hero-cta">
        <div class="flex flex-wrap justify-center gap-3 max-[359px]:gap-2 max-md:grid max-md:grid-cols-1">
            @foreach($pairs as [$href, $label, $look, $section, $words])
                <div class="flex flex-1 basis-36 flex-col gap-2 max-[359px]:basis-0 md:min-w-[13rem] md:flex-none md:gap-2.5">
                    <a href="{{ $href }}" class="{{ $cta }} {{ $look }}">{{ $label }}</a>
                    <a href="#{{ $section }}" class="{{ $more }}" dusk="hero-{{ $section }}">{{ $words }}
                        <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
                    </a>
                </div>
            @endforeach
        </div>
        {{-- From 640px up it has its own shade, because on tall screens this line lands on bright cloud. On a phone
             the darker foot carries it, so it is plain words and not one more rounded box. --}}
        <p class="mx-auto mt-3 w-fit max-w-full max-md:hidden rounded-2xl bg-ink/45 px-4 py-1.5 text-sm font-medium text-cream backdrop-blur max-sm:mt-3.5 max-sm:rounded-none max-sm:bg-transparent max-sm:p-0 max-sm:text-[13.5px] max-sm:leading-[19px] max-sm:backdrop-blur-none max-sm:[text-shadow:0_1px_8px_rgba(31,28,21,.9)]">
            <span class="block sm:inline">Sign up for free.</span>
        </p>
    </div>

    {{-- A phone's way down the page, at the foot of the first screen: the rows and the two sections after them. A row
         that has nothing to show is left out. --}}
    <nav aria-label="On this page" class="mt-auto flex w-full flex-wrap justify-center gap-x-5 pt-8 md:hidden" dusk="hero-jumps">
        @foreach(array_filter([
            $soon->isNotEmpty() ? ['#departing', 'Departing soon'] : null,
            $hosts->isNotEmpty() ? ['#top-hosts', 'Top hosts'] : null,
            ['#joiners', 'For joiners'],
            ['#hosts', 'For hosts'],
        ]) as [$to, $words])
            <a href="{{ $to }}" class="inline-flex min-h-[44px] items-center text-[13px] font-medium text-cream/90 underline decoration-cream/35 underline-offset-[5px] [text-shadow:0_1px_8px_rgba(31,28,21,.9)]">{{ $words }}</a>
        @endforeach
    </nav>

    <a href="#below-hero" data-hero-cue class="absolute bottom-[5.5rem] left-1/2 inline-flex max-md:hidden min-h-[44px] -translate-x-1/2 items-center gap-2 whitespace-nowrap text-sm font-semibold text-cream [text-shadow:0_1px_10px_rgba(31,28,21,.7)] md:bottom-6">
        Where to next?
        <svg viewBox="0 0 24 24" class="h-4 w-4 animate-bounce motion-reduce:animate-none" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
    </a>
</section>
