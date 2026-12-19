{{-- The wishlist on Your trips: the dates first, then what is saved. Rows, not chips. --}}
<div dusk="wish-list">
    @if($shown)
        @php($watching = $saves->isNotEmpty() || $follows)

        <section class="mb-6">
            <h2 class="marker text-[11px] font-semibold text-ink/70 mb-3">New for you</h2>

            @if($offerings->isNotEmpty())
                <ul class="divide-y divide-ink/10 rounded-2xl border border-ink/10 bg-surface px-4">
                    @foreach($offerings as $offering)
                        @php($trip = $offering['trip'])
                        <li wire:key="offering-{{ $trip->id }}">
                            <a href="{{ route('trips.show', $trip) }}" wire:navigate class="group flex min-h-[56px] items-center gap-3 py-3">
                                <span class="min-w-0 flex-1">
                                    <span class="flex flex-wrap items-center gap-x-2">
                                        <span class="break-words font-semibold underline-offset-4 group-hover:underline">{{ $trip->title }}</span>
                                        @if(array_intersect($offering['ids'], $new))
                                            <span dusk="wish-new" class="rounded-full bg-terra-deep px-2 py-0.5 text-[11px] font-bold text-cream">New</span>
                                        @endif
                                    </span>
                                    <span class="block text-sm text-ink/65">{{ $trip->place->name }} · {{ $offering['dates'] > 1 ? $offering['dates'].' dates' : $trip->departures->min('starts_at')->format('D j M Y') }} · {{ $trip->host->name }}</span>
                                </span>
                                <svg viewBox="0 0 24 24" class="h-4 w-4 shrink-0 text-ink/40 group-hover:text-ink" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @elseif($watching)
                <p class="text-sm text-ink/70">Nothing yet. We will tell you.</p>
            @else
                <p class="text-sm text-ink/70">Save a place and we will tell you when there are dates you can book.</p>
                <div class="mt-1 flex flex-wrap gap-x-5">
                    <a href="{{ route('trips.index') }}" wire:navigate class="inline-flex min-h-[44px] items-center text-sm font-semibold underline underline-offset-4">Explore trips</a>
                    <a href="{{ route('my.map') }}" wire:navigate class="inline-flex min-h-[44px] items-center text-sm font-semibold underline underline-offset-4">Your Philippines</a>
                </div>
            @endif
        </section>

        @if($watching)
            <section class="mb-8">
                <h2 class="marker text-[11px] font-semibold text-ink/70 mb-1">Your wishlist</h2>

                <ul class="divide-y divide-ink/10">
                    @foreach($saves as $save)
                        @php($name = $save->place?->name ?? \App\Support\Provinces::label($save->province))
                        <li wire:key="save-{{ $save->id }}" class="flex items-center justify-between gap-3">
                            <span class="min-w-0 break-words">{{ $name }}</span>
                            <button type="button" wire:click="remove({{ $save->id }})" aria-label="Remove {{ $name }}"
                                    class="inline-flex min-h-[44px] min-w-[44px] shrink-0 items-center justify-end text-sm font-semibold text-terra-deep underline-offset-4 hover:underline">Remove</button>
                        </li>
                    @endforeach
                </ul>

                <div class="flex items-center justify-between gap-3 border-t border-ink/10 pt-1">
                    <span id="wish-emails-label" class="text-sm font-semibold">Email me new dates</span>
                    <button type="button" role="switch" aria-checked="{{ $emails ? 'true' : 'false' }}" aria-labelledby="wish-emails-label" wire:click="toggleEmails" dusk="wish-emails"
                            class="grid h-11 w-14 shrink-0 place-items-center rounded-lg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss/60">
                        <span @class(['relative h-6 w-11 rounded-full transition-colors', 'bg-pine' => $emails, 'bg-ink/30' => ! $emails])>
                            <span @class(['absolute left-0 top-0.5 h-5 w-5 rounded-full bg-white shadow transition-transform', 'translate-x-[22px]' => $emails, 'translate-x-0.5' => ! $emails])></span>
                        </span>
                    </button>
                </div>
            </section>
        @endif
    @endif
</div>
