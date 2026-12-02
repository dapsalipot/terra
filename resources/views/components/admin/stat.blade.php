@props([
    'label',
    'value',
    'note' => null,    // what is new, or the size of its parts
    'href' => null,    // where the number is a list, so it opens it
])

{{-- A number on the overview. Where there is a list behind it, the whole tile is the way in. --}}
@if($href)
    <a href="{{ $href }}" wire:navigate {{ $attributes->class('glass-card glass-interactive group relative block px-5 py-4 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss/60') }}>
        <svg viewBox="0 0 24 24" class="absolute right-4 top-4 h-4 w-4 text-ink/65 transition-transform group-hover:translate-x-0.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>
        <p class="text-sm font-semibold text-ink/70">{{ $label }}</p>
        <p class="mt-1 text-3xl font-semibold tabular-nums tracking-tight">{{ number_format($value) }}</p>
        @if($note)<p class="mt-1 text-sm text-ink/65">{{ $note }}</p>@endif
    </a>
@else
    <div {{ $attributes->class('glass-card px-5 py-4') }}>
        <p class="text-sm font-semibold text-ink/70">{{ $label }}</p>
        <p class="mt-1 text-3xl font-semibold tabular-nums tracking-tight">{{ number_format($value) }}</p>
        @if($note)<p class="mt-1 text-sm text-ink/65">{{ $note }}</p>@endif
    </div>
@endif
