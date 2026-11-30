<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#FBF9F4">
    <link rel="preload" href="/fonts/geist.woff2" as="font" type="font/woff2" crossorigin>
    <x-brand-head />
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>{{ config('app.name', 'joinr.ph') }}</title>
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-full font-sans antialiased text-ink">
        <div class="min-h-screen lg:grid lg:grid-cols-2">
            {{-- Brand panel: the home page's photo, so signing in reads as the next step from it. It stays in view while a
                 long form scrolls. The contrast audit skips text over a picture, so keep these words measured by hand.
                 A page that brings its own main heading passes ownHeading, and this line steps down to plain text. --}}
            @php($brandTag = ($ownHeading ?? false) ? 'p' : 'h1')
            <div class="relative hidden overflow-hidden bg-pine lg:sticky lg:top-0 lg:block lg:h-screen lg:self-start">
                <img src="{{ asset('images/stock/pulag-climb.jpg') }}" alt="" class="absolute inset-0 h-full w-full object-cover object-[48%_65%]">
                <div class="absolute inset-0 bg-gradient-to-t from-ink/90 via-ink/40 to-ink/45" aria-hidden="true"></div>
                <div class="relative z-10 h-full flex flex-col p-12">
                    <a href="{{ route('home') }}" class="inline-flex items-center self-start">
                        <x-wordmark tone="dark" size="lg" />
                    </a>
                    <div class="mt-auto">
                        <{{ $brandTag }} class="tracking-tight font-semibold text-4xl text-cream leading-tight">Join ka na</{{ $brandTag }}>
                        <p class="text-cream mt-3 max-w-sm">Hikes, islands and everywhere between, led by people who know the way.</p>
                        <ul class="mt-6 space-y-3 text-sm font-medium text-cream">
                            @foreach(['Reserve a seat with a local host', 'Keep your bookings and mark them on your Philippines map', 'List trips to 3 places free, and joinr.ph takes no cut'] as $point)
                                <li class="flex items-center gap-3"><x-icon.check class="h-5 w-5 shrink-0" />{{ $point }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            </div>

            {{-- Form panel --}}
            <div class="flex flex-col justify-center items-center px-6 py-8 bg-canvas">
                <a href="{{ route('home') }}" class="lg:hidden mb-6 inline-flex items-center">
                    <x-wordmark size="lg" />
                </a>
                <div class="w-full max-w-sm">
                    {{ $slot }}
                </div>
            </div>
        </div>
    </body>
</html>
