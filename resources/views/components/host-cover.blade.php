@props(['url' => null, 'eager' => false])
{{-- A host's cover: their photo, or ridges to lay over their accent. It fills its parent; whoever puts words on it shades it. --}}
@if($url)
    <img src="{{ $url }}" alt="" aria-hidden="true" @unless($eager) loading="lazy" @endunless {{ $attributes->class('absolute inset-0 h-full w-full object-cover') }}>
@else
    <svg viewBox="0 0 400 200" preserveAspectRatio="xMidYMax slice" aria-hidden="true" {{ $attributes->class('absolute inset-0 h-full w-full') }}>
        <path d="M0 140 L70 80 L125 122 L200 55 L270 125 L330 85 L400 130 V200 H0Z" fill="#F4E2AE" opacity=".16"/>
        <path d="M0 175 L95 125 L175 168 L255 115 L335 162 L400 135 V200 H0Z" fill="#1F1C15" opacity=".35"/>
    </svg>
@endif
