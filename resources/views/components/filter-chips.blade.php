@props([
    'options',        // key => label
    'counts' => [],   // key => how many are in it
    'current',
])

{{-- Which of a list to see, as chips with the size of each, so "Suspended 1" can be read without opening it. The page keeps the
     pick in its `filter` property. On a phone they are one row that scrolls sideways rather than two or three that wrap. --}}
<div role="group" aria-label="Show" class="-my-1 flex gap-2 py-1 max-sm:overflow-x-auto max-sm:[scrollbar-width:none] max-sm:[&::-webkit-scrollbar]:hidden sm:flex-wrap">
    @foreach($options as $key => $label)
        @php($on = $current === $key)
        <button type="button" wire:click="$set('filter', '{{ $key }}')" aria-pressed="{{ $on ? 'true' : 'false' }}" dusk="filter-{{ $key }}"
                class="inline-flex min-h-[44px] shrink-0 items-center gap-2 rounded-full border px-4 text-sm font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss/60
                       {{ $on ? 'border-pine bg-pine text-cream' : 'border-ink/15 bg-surface hover:border-ink/35' }}">
            {{ $label }}
            @isset($counts[$key])
                <span class="tabular-nums {{ $on ? 'text-cream/80' : 'text-ink/65' }}">{{ number_format($counts[$key]) }}</span>
            @endisset
        </button>
    @endforeach
</div>
