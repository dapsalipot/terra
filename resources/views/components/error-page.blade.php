@props(['code', 'title', 'line'])

{{--
    A page that is not there, or not for this person, inside the site's own shell: a phone shows the bar, so there is somewhere to go
    from a dead end that is not the browser's back button. Only for the two errors a person reaches by following a link; the server-failure
    pages (419, 429, 500, 503) stay Laravel's own, because a failing server should not be asked to draw the full site around them.
--}}
<x-layouts.site :title="$code.' · joinr.ph'">
    <main id="main" class="mx-auto flex min-h-[60vh] w-full max-w-xl flex-col items-start justify-center px-6 py-16">
        <p class="marker text-[11px] font-semibold text-ink/70">{{ $code }}</p>
        <h1 class="mt-2 text-3xl font-semibold tracking-tight">{{ $title }}</h1>
        <p class="mt-2 text-ink/70">{{ $line }}</p>
        <div class="mt-6 flex flex-wrap gap-3">
            <a href="{{ route('trips.index') }}" class="inline-flex min-h-[44px] items-center rounded-full bg-pine px-6 text-sm font-semibold text-cream hover:bg-pine/90">Explore trips</a>
            <a href="{{ auth()->check() ? route(auth()->user()->homeRoute()) : route('home') }}" class="inline-flex min-h-[44px] items-center rounded-full border border-ink/20 px-6 text-sm font-semibold hover:border-ink/40">Go home</a>
        </div>
    </main>
</x-layouts.site>
