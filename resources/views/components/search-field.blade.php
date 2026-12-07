@props(['placeholder' => 'Search', 'label' => null])

{{-- The box a list is searched from. The page keeps what is typed in its `search` property, and the list narrows a moment after
     the typing stops. Name the box for a test or a link with `dusk`. --}}
<label class="relative block w-full sm:max-w-xs">
    <span class="sr-only">{{ $label ?? $placeholder }}</span>
    <svg viewBox="0 0 24 24" class="pointer-events-none absolute left-4 top-1/2 h-4 w-4 -translate-y-1/2 text-ink/65" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="m16 16 4 4"/></svg>
    <input wire:model.live.debounce.300ms="search" type="search" autocomplete="off" placeholder="{{ $placeholder }}"
           {{ $attributes->class('min-h-[44px] w-full rounded-xl border border-ink/15 bg-surface pl-11 pr-4 text-[15px] transition-colors placeholder:text-ink/65 focus:border-moss focus:ring-2 focus:ring-moss/25') }}>
</label>
