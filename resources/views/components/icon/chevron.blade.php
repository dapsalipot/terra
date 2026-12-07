@props(['class' => 'w-5 h-5'])
{{-- Points right; `rotate-180` points it left. --}}
<svg {{ $attributes->merge(['class' => $class]) }} viewBox="0 0 24 24" fill="none"
     stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    <path d="M9.5 5.5 16 12l-6.5 6.5"/>
</svg>
