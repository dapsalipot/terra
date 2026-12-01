@props(['compact' => false])

{{-- The sign-in pages' form column, with the logo on top where the photo column is not shown. Sign-up asks for it compact,
     so that on a phone its form starts high on the screen. --}}
<div @class(['flex min-w-0 flex-col items-center justify-center bg-canvas px-6', 'py-8' => ! $compact, 'py-2.5 lg:py-8' => $compact])>
    <a href="{{ route('home') }}" @class(['inline-flex items-center lg:hidden', 'mb-6' => ! $compact, 'mb-1.5' => $compact])>
        <x-wordmark :size="$compact ? 'sm' : 'lg'" />
    </a>
    <div class="w-full max-w-sm">
        {{ $slot }}
    </div>
</div>
