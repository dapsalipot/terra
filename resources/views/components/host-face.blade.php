@props(['host', 'eager' => false])
{{-- A host's face, cut on a slant, over their accent (--accent and --accent-soft come from the card around it). The pale layer
     under it shows as a thin line along the cut. Position and size it from outside; a text size sets the initials. --}}
<span aria-hidden="true" {{ $attributes->class('block bg-[var(--accent-soft)] font-bold tracking-tight text-cream [clip-path:polygon(0_0,100%_0,calc(100%_-_1.5rem)_100%,0_100%)]') }}>
    <span class="absolute inset-0 grid place-items-center bg-[var(--accent)] [clip-path:polygon(0_0,calc(100%_-_3px)_0,calc(100%_-_1.5rem_-_3px)_100%,0_100%)]">
        @if($host->avatar_url)<img src="{{ $host->avatar_url }}" alt="" @unless($eager) loading="lazy" @endunless class="absolute inset-0 h-full w-full object-cover">@else{{ $host->initials }}@endif
    </span>
</span>
