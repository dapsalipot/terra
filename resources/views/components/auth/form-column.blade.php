{{-- The sign-in pages' form column, with the logo on top where the photo column is not shown. --}}
<div class="flex min-w-0 flex-col items-center justify-center bg-canvas px-6 py-8">
    <a href="{{ route('home') }}" class="mb-6 inline-flex items-center lg:hidden">
        <x-wordmark size="lg" />
    </a>
    <div class="w-full max-w-sm">
        {{ $slot }}
    </div>
</div>
