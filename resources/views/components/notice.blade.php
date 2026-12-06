{{-- A one-time message after a redirect, such as why Google signed someone in to the account they already had. It stays
     until closed, and never moves or fades by itself. Not the 'status' key, which holds codes some pages read. --}}
@if(session('notice'))
    <div x-data="{ open: true }" x-show="open" role="status" dusk="notice"
         class="fixed inset-x-4 bottom-[calc(var(--tabbar-top)+0.75rem)] z-50 mx-auto flex max-w-md items-start gap-2 rounded-2xl bg-ink py-1.5 pl-4 pr-1.5 text-sm text-cream shadow-lg md:bottom-6">
        <p class="flex-1 py-2.5">{{ session('notice') }}</p>
        <button type="button" x-on:click="open = false" aria-label="Close"
                class="grid h-11 w-11 shrink-0 place-items-center rounded-xl text-cream/80 hover:text-cream focus:outline-none focus-visible:ring-2 focus-visible:ring-cream">
            <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
        </button>
    </div>
@endif
