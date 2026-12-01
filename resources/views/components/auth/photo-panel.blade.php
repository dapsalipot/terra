{{-- The default veil darkens its middle on short windows, where the log-in headline reaches up to the clouds. The top
     colour is said again there, because Tailwind's via- resets it to clear. --}}
@props(['veil' => 'bg-gradient-to-t from-ink/90 via-ink/40 to-ink/45 [@media(max-height:640px)]:via-ink/60 [@media(max-height:640px)]:to-ink/45', 'padding' => 'p-12'])

{{-- The sign-in pages' photo column: the home page's photo, so signing in reads as the next step from it. It stays in
     view while a long form scrolls. The contrast audit skips text over a picture, so words here are checked another way:
     by hand on log-in, and by SignupTourFlowTest on sign-up, whose flat veil it can measure against any photo. --}}
<div class="relative hidden overflow-hidden bg-pine lg:sticky lg:top-0 lg:block lg:h-screen lg:self-start" data-photo-panel>
    <img src="{{ asset('images/stock/pulag-climb.jpg') }}" alt="" class="absolute inset-0 h-full w-full object-cover object-[48%_65%]">
    <div class="absolute inset-0 {{ $veil }}" aria-hidden="true" data-photo-veil></div>
    <div class="relative z-10 flex h-full flex-col {{ $padding }}">
        <a href="{{ route('home') }}" class="inline-flex items-center self-start">
            <x-wordmark tone="dark" size="lg" />
        </a>
        {{ $slot }}
    </div>
</div>
