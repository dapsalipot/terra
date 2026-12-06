@props(['place'])

{{-- One glyph for each place a host's details are drawn: the page, the directory card, the "Hosted by" box on a trip. --}}
@php
    $paths = [
        'page' => '<rect x="4.5" y="4" width="15" height="16" rx="2.5"/><path d="M8 9h8M8 13h5"/>',
        'card' => '<rect x="4" y="6" width="16" height="12" rx="2.5"/><path d="M8 11h4M8 14h7"/>',
        'trip' => '<path d="M6 20V5M6 5.5c3-1.6 5 1.6 8 0 1.6-.8 3-.8 4 0v7c-1 .8-2.4.8-4 0-3-1.6-5 1.6-8 0"/>',
    ];
@endphp
<svg {{ $attributes->merge(['class' => 'h-3 w-3 shrink-0']) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $paths[$place] !!}</svg>
