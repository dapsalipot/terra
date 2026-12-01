@props(['compact' => false])

{{-- The sign-in pages' form column, with the logo on top where the photo column is not shown. Sign-up asks for it compact:
     below 1024px it is that page's second screen, under the first screen, which has the logo. --}}
<div {{ $attributes->class([
    'flex min-w-0 flex-col items-center bg-canvas px-6',
    'justify-center py-8' => ! $compact,
    'justify-start pb-8 pt-6 max-lg:min-h-screen max-lg:border-t max-lg:border-ink/10 lg:justify-center lg:py-8' => $compact,
]) }}>
    @unless($compact)
        <a href="{{ route('home') }}" class="mb-6 inline-flex items-center lg:hidden">
            <x-wordmark size="lg" />
        </a>
    @endunless
    <div class="w-full max-w-sm">
        {{ $slot }}
    </div>
</div>
