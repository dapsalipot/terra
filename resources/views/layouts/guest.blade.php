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
    @php($showTabbar = ! ($ownColumns ?? false))
    <body class="min-h-full font-sans antialiased text-ink {{ $showTabbar ? 'has-tabbar' : '' }}">
        {{-- Sign-up draws both columns itself (ownColumns), because its photo column follows the Joiner or Host choice and
             this layout is drawn only once. --}}
        @if($ownColumns ?? false)
            {{ $slot }}
        @else
            {{-- The bar and the padding the body keeps for it take the phone's last 88px, so the page is that much shorter than the screen and does not scroll. --}}
            <div class="min-h-screen max-md:min-h-[calc(100svh-var(--tabbar-top)-16px)] lg:grid lg:grid-cols-2">
                <x-auth.photo-panel>
                    <div class="mt-auto">
                        <h1 class="max-w-md text-balance text-3xl font-semibold leading-tight tracking-tight text-cream">Hikes, islands and everywhere between, led by people who know the way.</h1>
                        <ul class="mt-6 space-y-3 text-sm font-medium text-cream">
                            @foreach(['Reserve a seat with a local host', 'Keep your bookings and mark them on your Philippines map', 'List trips to '.\App\Support\HostPlaceLimit::free().' places free, and joinr.ph takes no cut'] as $point)
                                <li class="flex items-center gap-3"><x-icon.check class="h-5 w-5 shrink-0" />{{ $point }}</li>
                            @endforeach
                        </ul>
                    </div>
                </x-auth.photo-panel>

                <x-auth.form-column>
                    {{ $slot }}
                </x-auth.form-column>
            </div>
        @endif

        @if($showTabbar)
            <x-site-tabbar />
        @endif
    </body>
</html>
