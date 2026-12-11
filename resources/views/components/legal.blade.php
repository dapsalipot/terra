@props([
    'title',
    // The day the text last changed, written out.
    'updated',
    'meta' => null,
])

{{--
    A page of the small print, Privacy and Terms. Public, so a guest can read it before signing up. It opens in the shell of whoever is signed in, the
    way Help does: a host's console, an admin's, or the public site for a joiner or a guest. The words are plain paragraphs under numbered-free headings; the
    classes below give them their look, so a page of this kind is only its text.
--}}
@php($me = auth()->user())
@php($console = $me && ($me->isAdmin() || $me->isHost()))
@php($shell = $me?->isAdmin() ? 'layouts.admin' : ($me?->isHost() ? 'layouts.host' : 'layouts.site'))

<x-dynamic-component :component="$shell" :title="$title.' · joinr.ph'" :meta="$meta">
    <div @class(['mx-auto max-w-3xl px-5 py-8 sm:px-6 md:py-12' => ! $console])>
        <x-page-header :title="$title" :quiet="$console" :bar="$console">Last updated {{ $updated }}.</x-page-header>

        <article @class([
            'space-y-4 text-[15px] leading-relaxed text-ink/80',
            'mt-6' => ! $console,
            'mx-auto mt-6 max-w-3xl px-5' => $console,
            '[&_h2]:mt-10 [&_h2]:text-lg [&_h2]:font-semibold [&_h2]:leading-7 [&_h2]:tracking-tight [&_h2]:text-ink',
            '[&_ul]:list-disc [&_ul]:space-y-1.5 [&_ul]:pl-5',
            '[&_a]:font-semibold [&_a]:text-pine [&_a]:underline [&_a]:underline-offset-4',
        ]) dusk="legal">
            {{ $slot }}
        </article>
    </div>
</x-dynamic-component>
