{{--
    The panel's script, as on Your Philippines: open() draws a stamp's panel, brings it into view (it is below the stamps on a phone)
    and gives its title the focus; close() hands the focus back to the stamp that opened it. A timer, not an animation frame: those
    stop while a tab is hidden.
--}}
<div class="mx-auto w-full max-w-6xl px-5 py-8 sm:px-8"
     x-data="{
        opener: null,
        async open(id, opener) {
            this.opener = opener;
            await this.$wire.select(id);
            setTimeout(() => {
                const panel = this.$refs.panel;
                panel.querySelector('[data-panel-title]')?.focus({ preventScroll: true });
                panel.scrollIntoView({ block: 'nearest', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
            });
        },
        async close() {
            if (this.$wire.selected === null) return;
            const inside = this.$refs.panel.contains(document.activeElement);
            await this.$wire.select(null);
            if (inside) setTimeout(() => this.opener?.focus());
        },
     }"
     x-on:keydown.escape.window="close()">

    <header class="mb-6">
        <h1 class="mb-1 text-3xl font-semibold tracking-tight">Your passport</h1>
        <a href="{{ route('my.map') }}" wire:navigate dusk="passport-map" class="float-right inline-flex min-h-[44px] items-center text-sm font-semibold text-terra-deep underline underline-offset-4">Your Philippines</a>
        @if($stamps->isNotEmpty())
            <p class="text-ink/65" dusk="passport-count">{{ $stamps->count() }} {{ \Illuminate\Support\Str::plural('stamp', $stamps->count()) }}</p>
        @endif
    </header>

    @if($stamps->isEmpty())
        <div dusk="passport-empty" class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border-2 border-dashed border-ink/15 px-5 py-4">
            <p class="font-semibold">Your first stamp comes after your first trip</p>
            <a href="{{ route('trips.index') }}" wire:navigate dusk="passport-explore"
               class="inline-flex min-h-[48px] items-center rounded-full bg-pine px-6 font-semibold text-cream transition-colors hover:bg-pine/90">Explore trips</a>
        </div>
    @else
        <div class="lg:grid lg:grid-cols-[minmax(0,1fr)_22rem] lg:items-start lg:gap-8">
            <ul class="grid grid-cols-2 gap-3 sm:grid-cols-4 sm:gap-4" aria-label="Your stamps">
                @foreach($stamps as $stamp)
                    <li wire:key="stamp-{{ $stamp['place_id'] }}">
                        <button type="button" dusk="passport-stamp-{{ $stamp['place_id'] }}" x-on:click="open({{ $stamp['place_id'] }}, $el)"
                                aria-label="{{ $stamp['name'] }}, last there {{ $stamp['last']->format('F Y') }}"
                                @if($selected === $stamp['place_id']) aria-current="true" @endif
                                class="block w-full rounded-full p-1 transition hover:scale-[1.03] aria-[current=true]:bg-ink/5 motion-reduce:transition-none motion-reduce:hover:scale-100">
                            <x-passport-stamp :name="$stamp['name']" :when="$stamp['when']" :inked="$stamp['inked']" :tilt="$stamp['tilt']" />
                        </button>
                    </li>
                @endforeach
                {{-- A phone has two across, so it needs fewer rings to finish a row: six places at the least. --}}
                @php($onPhone = max(6, (int) ceil($stamps->count() / 2) * 2))
                @for($i = 0; $i < $blanks; $i++)
                    <li wire:key="blank-{{ $i }}" @class(['p-1', 'max-sm:hidden' => $stamps->count() + $i >= $onPhone])>
                        <x-passport-stamp empty />
                        <span class="sr-only">Your next place</span>
                    </li>
                @endfor
            </ul>

            <section x-ref="panel" aria-label="Selected stamp"
                     class="mt-6 scroll-mb-24 scroll-mt-24 lg:sticky lg:top-[calc(var(--nav-h)+1.5rem)] lg:mt-0 lg:max-h-[calc(100vh-var(--nav-h)-3rem)] lg:overflow-y-auto">
                @if($open)
                    <div wire:key="panel-{{ $open['place_id'] }}" dusk="passport-panel" class="rounded-2xl border border-ink/10 bg-surface p-5">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <h2 data-panel-title tabindex="-1" class="break-words text-xl font-semibold tracking-tight">{{ $open['name'] }}</h2>
                                <p class="text-sm text-ink/65">
                                    {{ $open['province'] ? $open['province'].' · ' : '' }}{{ $open['trips'] }} {{ \Illuminate\Support\Str::plural('trip', $open['trips']) }}
                                </p>
                            </div>
                            <button type="button" x-on:click="close()" aria-label="Close" dusk="passport-close"
                                    class="-mr-2 -mt-2 grid h-11 w-11 shrink-0 place-items-center rounded-full text-ink/65 transition-colors hover:bg-ink/5 hover:text-ink">
                                <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
                            </button>
                        </div>

                        <ul class="mt-3 divide-y divide-ink/10">
                            @foreach($open['bookings'] as $booking)
                                <li wire:key="booking-{{ $booking['token'] }}" class="flex flex-wrap items-center justify-between gap-x-3 py-2.5">
                                    <span class="min-w-0">
                                        <span class="block break-words font-semibold">{{ $booking['title'] }}</span>
                                        <span class="block text-sm text-ink/65">{{ $booking['date'] }}</span>
                                    </span>
                                    <a href="{{ route('reservations.show', $booking['token']) }}" wire:navigate
                                       class="inline-flex min-h-[44px] items-center text-sm font-semibold text-terra-deep underline underline-offset-4">Open booking</a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @else
                    <p class="hidden text-sm text-ink/65 lg:block">Pick a stamp to see your trips there.</p>
                @endif
            </section>
        </div>
    @endif
</div>
