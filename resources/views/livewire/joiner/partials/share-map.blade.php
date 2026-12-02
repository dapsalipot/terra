{{--
    Share your map. The pictures are drawn in the browser (resources/js/share-map.js) from the outlines the map on this
    page shows, and a photo the traveler adds stays on their device. Livewire leaves the drawing alone (wire:ignore), so
    picking a province cannot wipe it; it shows the map as the page opened. The data goes in with @js and no other way,
    because it holds the traveler's name.
--}}
@php($chip = 'min-h-[44px] rounded-full border px-4 text-sm font-semibold transition-colors')
<div x-data="{ sharing: false }" class="mb-6">
    <div wire:ignore>
        <div x-data="shareMap(@js($share))" x-bind:data-share-ready="ready ? style : null">
            <button type="button" x-on:click="sharing = ! sharing; if (sharing) start()" x-bind:aria-expanded="sharing" aria-controls="share-panel" dusk="share-open"
                    class="inline-flex min-h-[48px] items-center gap-2 rounded-full bg-terra px-6 font-semibold text-cream transition hover:bg-terra-deep active:scale-[.98]">
                <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 15V4m0 0L8 8m4-4 4 4M5 12v6a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-6"/></svg>
                Share your map
            </button>

            <section id="share-panel" x-show="sharing" x-cloak aria-label="Share your map" class="mt-4 rounded-3xl border border-ink/10 bg-surface p-4 sm:p-6">
                <div class="flex flex-col gap-5 md:flex-row md:items-start">
                    <div class="mx-auto w-full max-w-[270px] shrink-0 overflow-hidden rounded-2xl md:mx-0" x-bind:class="{ 'see-through': style === 'sticker' }">
                        {{-- The picture itself, at its full size, scaled down to fit. --}}
                        <canvas x-ref="canvas" width="1080" height="1920" dusk="share-canvas" role="img" aria-label="Preview of your picture" class="block h-auto w-full"></canvas>
                    </div>

                    <div class="min-w-0 flex-1">
                        <p id="share-style-label" class="text-sm font-semibold text-ink/70">Style</p>
                        <div role="group" aria-labelledby="share-style-label" class="mt-2 flex flex-wrap gap-2">
                            <button type="button" x-on:click="choose('poster')" x-bind:aria-pressed="style === 'poster'" dusk="share-style-poster"
                                    class="{{ $chip }} border-ink/15 aria-pressed:border-pine aria-pressed:bg-pine aria-pressed:text-cream">Map poster</button>
                            @foreach(['photo' => 'Over a photo', 'sticker' => 'See-through sticker'] as $style => $label)
                                @if($share['premium'])
                                    <button type="button" x-on:click="choose('{{ $style }}')" x-bind:aria-pressed="style === '{{ $style }}'" dusk="share-style-{{ $style }}"
                                            class="{{ $chip }} border-ink/15 aria-pressed:border-pine aria-pressed:bg-pine aria-pressed:text-cream">{{ $label }}</button>
                                @else
                                    <button type="button" disabled dusk="share-style-{{ $style }}"
                                            class="{{ $chip }} cursor-not-allowed border-dashed border-ink/25 text-ink/65">{{ $label }} · Premium</button>
                                @endif
                            @endforeach
                        </div>

                        @if($share['premium'])
                            <div x-show="style === 'photo'" x-cloak class="mt-4">
                                <label class="inline-flex min-h-[48px] cursor-pointer items-center rounded-full border border-ink/20 px-6 font-semibold transition-colors hover:bg-ink/5 focus-within:ring-2 focus-within:ring-moss">
                                    <span>Pick a photo</span>
                                    <input class="sr-only" type="file" accept="image/*" dusk="share-photo" x-on:change="pickPhoto($event)">
                                </label>
                                <p class="mt-1.5 text-xs text-ink/65">It stays on your device. joinr.ph never receives it.</p>
                            </div>
                        @endif

                        <p x-show="error" x-text="error" x-cloak role="alert" class="mt-3 text-sm font-semibold text-terra"></p>

                        <button type="button" x-on:click="send()" x-bind:disabled="! ready" dusk="share-send"
                                class="mt-5 inline-flex min-h-[48px] items-center rounded-full bg-pine px-7 font-semibold text-cream transition-colors hover:bg-pine/90 disabled:cursor-not-allowed disabled:opacity-50">Share picture</button>
                        <p class="mt-2 text-xs text-ink/65">Opens your share menu where there is one, or saves the picture.</p>

                        {{-- After a share that failed the tap is spent, and a browser may refuse a save nobody tapped for: this is the tap. --}}
                        <div x-show="saveable" x-cloak class="mt-4">
                            <p role="alert" class="text-sm font-semibold text-terra">Sharing didn't go through. You can save the picture instead.</p>
                            <button type="button" x-on:click="download()" dusk="share-save"
                                    class="mt-2 inline-flex min-h-[48px] items-center rounded-full border border-ink/20 px-7 font-semibold transition-colors hover:bg-ink/5">Save picture</button>
                        </div>
                    </div>
                </div>
            </section>
        </div>
    </div>

    @unless($share['premium'])
        <div x-show="sharing" x-cloak class="mt-3 rounded-2xl border border-ink/10 bg-surface px-5 py-4">
            <p class="text-sm font-semibold">Premium adds the over-a-photo and see-through sticker pictures, and your full map.</p>
            <div class="mt-3"><livewire:premium.go-button key="go-premium-share" /></div>
        </div>
    @endunless
</div>
