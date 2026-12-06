{{-- What a console action did, said once it is done: "Trip taken out of discovery." A Livewire component dispatches `notify`
     with the words, and they appear here. Like <x-notice> it stays until closed, and never moves or fades by itself; the
     next message replaces it. The status region is on the page from the start, so a screen reader announces the change. --}}
<div x-data="{ message: '' }"
     x-on:notify.window="const d = $event.detail; message = typeof d === 'string' ? d : (Object.values(d ?? {})[0] ?? '')"
     role="status" aria-live="polite" dusk="toast">
    <div x-show="message" x-cloak
         class="fixed inset-x-4 bottom-[calc(var(--tabbar-top)+0.75rem)] z-50 mx-auto flex max-w-md items-start gap-2 rounded-2xl bg-ink py-1.5 pl-4 pr-1.5 text-sm text-cream shadow-lg md:bottom-6">
        <p class="flex-1 py-2.5" x-text="message"></p>
        <button type="button" x-on:click="message = ''" aria-label="Close"
                class="grid h-11 w-11 shrink-0 place-items-center rounded-xl text-cream/80 hover:text-cream focus:outline-none focus-visible:ring-2 focus-visible:ring-cream">
            <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
        </button>
    </div>
</div>
