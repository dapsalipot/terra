@props([
    'title',
    'icon' => 'M4 7h16M4 12h16M4 17h10',   // an svg path; the default is a list
])

{{-- A list with nothing in it says why, and what to do next, instead of leaving a blank card. --}}
<div {{ $attributes->class('flex flex-col items-center px-6 py-14 text-center') }}>
    <span class="grid h-14 w-14 place-items-center rounded-full bg-moss/10 text-moss">
        <svg viewBox="0 0 24 24" class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $icon }}"/></svg>
    </span>
    <p class="mt-4 text-base font-semibold">{{ $title }}</p>
    <p class="mt-1 max-w-sm text-sm text-ink/65">{{ $slot }}</p>

    @isset($action)
        <div class="mt-5">{{ $action }}</div>
    @endisset
</div>
