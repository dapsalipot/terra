<x-layouts.site title="Wishlist emails · joinr.ph">
    <div class="mx-auto flex min-h-[60vh] w-full max-w-xl flex-col items-start justify-center px-6 py-16">
        <h1 class="text-3xl font-semibold tracking-tight">Stop wishlist emails</h1>

        @if($off)
            <p role="status" class="mt-3 text-ink/70">Emails are off. Your wishlist is still on Your trips.</p>
        @else
            <p class="mt-3 text-ink/70">We will no longer email you about new dates. Your wishlist stays on Your trips.</p>
            <form method="post" action="{{ request()->getRequestUri() }}" class="mt-6">
                @csrf
                <button type="submit" dusk="stop-wishlist-emails" class="inline-flex min-h-[44px] items-center rounded-full bg-pine px-6 text-sm font-semibold text-cream transition hover:bg-pine/90 active:scale-[.98]">Turn off these emails</button>
            </form>
        @endif
    </div>
</x-layouts.site>
