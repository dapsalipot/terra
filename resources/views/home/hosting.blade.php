{{-- ═══════════════════════════════ HOSTING ═══════════════════════════════
     Organisers do not know they can register and post for free, so this section says so over the home page's photo, and
     shows everything a host account does. A guest is invited to host; a host is offered their next trip; a joiner chose
     their side. --}}
@php($hostViewer = auth()->user())
@if(! $hostViewer || $hostViewer->role === 'host')
    <section id="hosts" class="mx-auto mt-16 max-w-7xl scroll-mt-20 px-3 md:mt-24 md:px-6" aria-labelledby="hosting-title" dusk="home-hosting">
        <div class="relative isolate overflow-hidden rounded-[26px] bg-pine px-5 py-8 text-cream md:rounded-[32px] md:px-14 md:py-12" data-over-photo>
            <img src="{{ asset('images/stock/pulag-climb.jpg') }}" alt="" loading="lazy" class="absolute inset-0 -z-20 h-full w-full object-cover object-[48%_65%]">
            {{-- Flat, so the words read against any part of the photo: HomeFeaturesTest holds it to that. --}}
            <div class="absolute inset-0 -z-10 bg-ink/[.76]" aria-hidden="true" data-photo-veil></div>

            <div class="grid items-center gap-8 lg:grid-cols-[1.1fr_.9fr]">
                <div class="text-center lg:text-left">
                    <p class="text-[13px] font-bold uppercase tracking-[0.18em] text-cream/80">For hosts</p>
                    <h2 id="hosting-title" class="mt-3 text-balance text-3xl font-semibold tracking-tight md:text-5xl">{{ $hostViewer ? 'Create your next trip' : 'Host your Trips on joinr.ph' }}</h2>
                    <p class="mx-auto mt-4 max-w-md text-cream/90 lg:mx-0">{{ $hostViewer ? 'Post it in a few minutes. Joiners reserve with you and pay you directly.' : 'List trips to 3 places free, fill your seats, and get paid directly by your guests. joinr.ph takes no cut.' }}</p>

                    <div class="mt-7 flex flex-wrap items-center justify-center gap-x-6 gap-y-3 lg:justify-start">
                        @if($hostViewer)
                            <a href="{{ route('host.trips.create') }}"
                               class="inline-flex items-center rounded-full bg-terra px-7 py-3.5 font-semibold text-cream transition hover:bg-terra-deep active:scale-[.98]">Create a trip</a>
                        @else
                            <a href="{{ route('register', ['role' => 'host']) }}"
                               class="inline-flex items-center rounded-full bg-terra px-7 py-3.5 font-semibold text-cream transition hover:bg-terra-deep active:scale-[.98]">Host your Trips</a>
                            {{-- No counts while there is little to count: "0 hosts" tells an organiser the place is empty. --}}
                            @if($sparse)
                                <p class="text-sm text-cream/80">Be one of the first hosts joiners see.</p>
                            @else
                                <p class="text-sm text-cream/80">
                                    <span class="font-semibold text-cream tabular-nums" data-count="{{ $stats['hosts'] }}">{{ $stats['hosts'] }}</span> {{ Str::plural('host', $stats['hosts']) }} already {{ $stats['hosts'] === 1 ? 'runs' : 'run' }}
                                    <span class="font-semibold text-cream tabular-nums" data-count="{{ $stats['trips'] }}">{{ $stats['trips'] }}</span> open {{ Str::plural('trip', $stats['trips']) }} here.
                                </p>
                            @endif
                        @endif
                    </div>
                </div>

                {{-- One picture of the hosts' side; below 1024px each tab has its own. --}}
                <div class="home-showcase hidden lg:block">
                    <x-signup-tour.showcase.host-page />
                </div>
            </div>

            <x-home.steps role="host" />
        </div>
    </section>
@endif
