@props(['card'])

{{--
    A picture of one trip to post on a story: the button and the panel it opens. The pictures are drawn in the browser
    (resources/js/share-trip.js) from `$card` (App\Support\TripCard), and a photo the viewer adds stays on their device.
    Livewire leaves the drawing alone (wire:ignore), so a re-render of the page cannot wipe it. The card goes in with
    @js and no other way, because it holds the viewer's name.

    The wrappers are display: contents, so the button joins whatever row it is placed in and the open panel takes a row
    of its own. Whose it is to see is for the page that places it to decide.
--}}
@php
    $chip = 'min-h-[44px] rounded-full border px-4 text-sm font-semibold transition-colors';
    $label = $card['as'] === 'host' ? 'Share a picture' : 'Share this trip';
@endphp
<div x-data="{ sharing: false }" class="contents">
    <div wire:ignore class="contents">
        <div x-data="shareTrip(@js($card))" x-bind:data-card-ready="ready ? style : null" x-bind:data-card-file="fileName" class="contents">
            <button type="button" x-on:click="sharing = ! sharing; if (sharing) start()" x-bind:aria-expanded="sharing" aria-controls="card-panel" dusk="card-open"
                    class="inline-flex min-h-[44px] items-center gap-1.5 rounded-full border border-ink/15 bg-surface px-4 text-sm font-semibold transition-colors hover:border-moss">
                <svg viewBox="0 0 24 24" class="h-4 w-4 text-moss" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="m21 15-5-5L5 21"/></svg>
                {{ $label }}
            </button>

            <section id="card-panel" x-show="sharing" x-cloak aria-label="{{ $label }}" class="w-full basis-full rounded-3xl border border-ink/10 bg-canvas p-4 sm:p-6">
                <div class="flex flex-col gap-5 md:flex-row md:items-start">
                    {{-- A story is tall and narrow, the sticker wide and small, so its preview is wider, on the checks that show it is see-through. --}}
                    <div class="mx-auto w-full shrink-0 overflow-hidden rounded-2xl md:mx-0" x-bind:class="style === 'sticker' ? 'see-through max-w-[380px]' : 'max-w-[270px]'">
                        {{-- The picture itself, at its full size, scaled down to fit. --}}
                        <canvas x-ref="canvas" width="1080" height="1920" dusk="card-canvas" role="img" aria-label="Preview of your picture" class="block h-auto w-full"></canvas>
                    </div>

                    <div class="min-w-0 flex-1">
                        <p id="card-style-label" class="text-sm font-semibold text-ink/70">Style</p>
                        <div role="group" aria-labelledby="card-style-label" class="mt-2 flex flex-wrap gap-2">
                            <button type="button" x-on:click="choose('poster')" x-bind:aria-pressed="style === 'poster'" dusk="card-style-poster"
                                    class="{{ $chip }} border-ink/15 aria-pressed:border-pine aria-pressed:bg-pine aria-pressed:text-cream">Poster</button>
                            <button type="button" x-on:click="choose('photo')" x-bind:aria-pressed="style === 'photo'" dusk="card-style-photo"
                                    class="{{ $chip }} border-ink/15 aria-pressed:border-pine aria-pressed:bg-pine aria-pressed:text-cream">Over a photo</button>
                            @if($card['premium'])
                                <button type="button" x-on:click="choose('sticker')" x-bind:aria-pressed="style === 'sticker'" dusk="card-style-sticker"
                                        class="{{ $chip }} border-ink/15 aria-pressed:border-pine aria-pressed:bg-pine aria-pressed:text-cream">Stats sticker</button>
                            @else
                                <button type="button" disabled dusk="card-style-sticker"
                                        class="{{ $chip }} cursor-not-allowed border-dashed border-ink/25 text-ink/65">Stats sticker · Premium</button>
                            @endif
                        </div>

                        @if($card['premium'])
                            <div x-show="style === 'sticker'" x-cloak class="mt-4">
                                <p id="card-tone-label" class="text-sm font-semibold text-ink/70">Words</p>
                                <div role="group" aria-labelledby="card-tone-label" class="mt-2 flex flex-wrap gap-2">
                                    <button type="button" x-on:click="chooseTone('light')" x-bind:aria-pressed="tone === 'light'" dusk="card-tone-light"
                                            class="{{ $chip }} border-ink/15 aria-pressed:border-pine aria-pressed:bg-pine aria-pressed:text-cream">Light</button>
                                    <button type="button" x-on:click="chooseTone('dark')" x-bind:aria-pressed="tone === 'dark'" dusk="card-tone-dark"
                                            class="{{ $chip }} border-ink/15 aria-pressed:border-pine aria-pressed:bg-pine aria-pressed:text-cream">Dark</button>
                                </div>
                                <p class="mt-1.5 text-xs text-ink/65">Light words suit a dark photo, dark words a bright one. Nothing is drawn behind them.</p>
                            </div>
                        @endif

                        <div x-show="style === 'photo'" x-cloak class="mt-4">
                            <div class="flex flex-wrap gap-2">
                                <label class="inline-flex min-h-[48px] cursor-pointer items-center rounded-full border border-ink/20 px-6 font-semibold transition-colors hover:bg-ink/5 focus-within:ring-2 focus-within:ring-moss">
                                    <span>Pick a photo</span>
                                    <input class="sr-only" type="file" accept="image/*" dusk="card-photo" x-on:change="pickPhoto($event)">
                                </label>
                                @if($card['cover'])
                                    <button type="button" x-on:click="useCover()" dusk="card-cover"
                                            class="inline-flex min-h-[48px] items-center rounded-full border border-ink/20 px-6 font-semibold transition-colors hover:bg-ink/5">Use the trip's photo</button>
                                @endif
                            </div>
                            <p class="mt-1.5 text-xs text-ink/65">A photo you pick stays on your device. joinr.ph never receives it.</p>
                        </div>

                        <p x-show="error" x-text="error" x-cloak role="alert" class="mt-3 text-sm font-semibold text-terra"></p>

                        <button type="button" x-on:click="send()" x-bind:disabled="! ready" dusk="card-send"
                                class="mt-5 inline-flex min-h-[48px] items-center rounded-full bg-pine px-7 font-semibold text-cream transition-colors hover:bg-pine/90 disabled:cursor-not-allowed disabled:opacity-50">Share picture</button>
                        <p class="mt-2 text-xs text-ink/65">Opens your share menu where there is one, or saves the picture.</p>

                        {{-- After a share that failed the tap is spent, and a browser may refuse a save nobody tapped for: this is the tap. --}}
                        <div x-show="saveable" x-cloak class="mt-4">
                            <p role="alert" class="text-sm font-semibold text-terra">Sharing didn't go through. You can save the picture instead.</p>
                            <button type="button" x-on:click="download()" dusk="card-save"
                                    class="mt-2 inline-flex min-h-[48px] items-center rounded-full border border-ink/20 px-7 font-semibold transition-colors hover:bg-ink/5">Save picture</button>
                        </div>
                    </div>
                </div>
            </section>
        </div>
    </div>

    @unless($card['premium'])
        <div x-show="sharing" x-cloak class="w-full basis-full rounded-2xl border border-ink/10 bg-surface px-5 py-4">
            <p class="text-sm font-semibold">Premium adds the stats sticker.</p>
            <div class="mt-3"><livewire:premium.go-button key="go-premium-card" /></div>
        </div>
    @endunless
</div>
