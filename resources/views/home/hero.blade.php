{{-- The home page's first screen: a full view of joiners crossing the Mount Pulag ridge above the clouds, with the
     search on it. The top bar sits clear over the photo until the page is scrolled (see the site layout).
     Kept quiet on purpose: the logo, one calm line, the search, the kinds of trip, the ways in, and a row of
     links down the page. The logo lives here and the top bar holds the sign alone. --}}
<section class="relative isolate flex min-h-[100svh] flex-col items-center overflow-hidden bg-pine px-5 pb-3 pt-[calc(68px+1.5svh)] text-center" aria-labelledby="hero-title" data-hero dusk="home-hero">
    <img src="{{ asset('images/stock/pulag-climb.jpg') }}" alt="Hikers crossing a ridge above a sea of clouds on Mount Pulag"
         width="1600" height="1071" fetchpriority="high" class="absolute inset-0 -z-20 h-full w-full object-cover object-[50%_65%]">
    {{-- Darker at the top for the bar and at the foot for the links, and a soft pool behind the words, as the clouds
         there are near white. The contrast audit skips text over a picture, so keep these measured by hand. --}}
    <div class="absolute inset-0 -z-10 bg-gradient-to-b from-ink/60 via-ink/20 to-ink/55" aria-hidden="true"></div>
    <div class="absolute inset-0 -z-10 bg-[radial-gradient(ellipse_100%_42%_at_50%_37%,rgba(31,28,21,.75),rgba(31,28,21,0)_100%)] md:bg-[radial-gradient(ellipse_75%_40%_at_50%_44%,rgba(31,28,21,.72),rgba(31,28,21,0)_100%)]" aria-hidden="true"></div>
    <div class="absolute inset-x-0 bottom-0 -z-10 h-[60%] bg-gradient-to-t from-ink/80 via-ink/50 via-[55%] to-transparent md:h-[35%]" aria-hidden="true"></div>

    {{-- The first and the last block carry an auto margin, so what is between them sits in the middle of the screen. --}}
    <x-wordmark tone="dark" size="xl" class="mb-4 mt-auto [filter:drop-shadow(0_2px_12px_rgba(31,28,21,.5))]" />

    <h1 id="hero-title" class="max-w-4xl text-balance text-xl font-medium leading-tight tracking-tight text-cream/90 [text-shadow:0_2px_24px_rgba(31,28,21,.55)] sm:text-2xl lg:text-3xl">Find your next group trip</h1>

    <div class="mt-5 w-full max-w-2xl" data-hero-search>
        @include('home.search')
    </div>

    @if(count($types))
        {{-- On a phone the kinds share one tray, each an icon over its name, so they never wrap. --}}
        <nav aria-label="Trip types" class="mt-2.5 w-full max-w-2xl sm:mt-4">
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

    {{-- Sign-up and hosting, out loud on the first screen: two solid buttons, stacked on a phone and side by side from
         768px, and a quieter one under them for someone who has an account but is not signed in (the top bar has no
         room for Log in on a phone). Anyone signed in is sent on to their own dashboard before this page loads. --}}
    <div class="mt-[clamp(20px,5svh,36px)] w-full max-w-md md:mt-9" data-hero-actions dusk="hero-cta">
        <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
            <a href="{{ route('register') }}" class="inline-flex min-h-[48px] w-full items-center justify-center whitespace-nowrap rounded-full bg-terra px-3 text-sm font-semibold text-cream shadow-lg shadow-ink/30 transition hover:bg-terra-deep active:scale-[.98] md:px-8">Create an account</a>
            <a href="{{ route('register', ['role' => 'host']) }}" class="inline-flex min-h-[48px] w-full items-center justify-center whitespace-nowrap rounded-full bg-cream px-3 text-sm font-semibold text-ink shadow-lg shadow-ink/30 transition hover:bg-surface active:scale-[.98] md:px-8">Host your Trips</a>
            <a href="{{ route('login') }}" class="inline-flex min-h-[48px] w-full items-center justify-center rounded-full border border-cream/50 bg-ink/45 px-3 text-sm font-semibold text-cream backdrop-blur transition hover:bg-ink/65 active:scale-[.98] md:col-span-2 md:mx-auto md:w-1/2" dusk="hero-login">Log in</a>
        </div>
    </div>

    {{-- The way down the page, at the foot of the first screen: the rows, then the two sections after them. A row that
         has nothing to show is left out. --}}
    <nav aria-label="On this page" class="mt-auto flex w-full flex-wrap justify-center gap-x-5 pt-8 md:gap-x-8" dusk="hero-jumps">
        @foreach(array_filter([
            $soon->isNotEmpty() ? ['#departing', 'Departing soon'] : null,
            $hosts->isNotEmpty() ? ['#top-hosts', 'Top hosts'] : null,
            ['#joiners', 'For joiners'],
            ['#hosts', 'For hosts'],
        ]) as [$to, $words])
            <a href="{{ $to }}" class="inline-flex min-h-[44px] items-center text-[13px] font-medium text-cream/90 underline decoration-cream/35 underline-offset-[5px] transition hover:text-cream hover:decoration-cream [text-shadow:0_1px_8px_rgba(31,28,21,.9)] md:text-sm">{{ $words }}</a>
        @endforeach
    </nav>
</section>
