@props([
    'title',
    'home' => false,   // the overview is the top of the console, so it has no way up to itself
])

{{-- Where this is, and what it is for. The line above the title says "Admin", so every page of the console says what it is. --}}
<header {{ $attributes->class('mb-6') }}>
    <p class="text-sm font-semibold text-ink/65">
        @if($home)
            Admin
        @else
            {{-- Padding and an equal negative margin: a 44px target that takes no more room than the word. --}}
            <a href="{{ route('admin.dashboard') }}" wire:navigate class="-my-3.5 inline-block py-3.5 underline-offset-4 hover:text-ink hover:underline">Admin</a>
        @endif
    </p>
    <h1 class="mt-1 text-3xl font-semibold tracking-tight">{{ $title }}</h1>
    @if(trim((string) $slot) !== '')
        <p class="mt-1.5 max-w-2xl text-ink/65">{{ $slot }}</p>
    @endif
</header>
