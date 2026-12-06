{{--
    Your page: what joiners see of you, and where they send the money.

    One long form, so the way round it is a strip of jump links that follows the scroll and says which part you are in.
    The sections are divided by hairlines, not boxed, and the card on the right is the only thing here that is a preview
    of something: the host card a joiner chooses between, drawn from what is typed before it is saved.
--}}
@php($sections = ['identity' => 'Identity', 'personality' => 'Personality', 'look' => 'Look', 'links' => 'Links', 'getting-paid' => 'Getting paid'])
{{-- Where each thing on the completeness list is filled in. --}}
@php($anchors = ['avatar' => '#look', 'cover' => '#look', 'tagline' => '#identity', 'bio' => '#identity', 'location' => '#identity', 'vibes' => '#personality', 'highlights' => '#personality', 'links' => '#links'])
@php($jump = 'scroll-mt-[8.5rem] md:scroll-mt-24')

<div class="max-w-6xl" x-data>
    <x-page-header title="Your page">
        Everything here is public at
        {{-- &commat; not a literal @, which Blade would read as the start of a directive --}}
        <a href="{{ $user->handle ? route('hosts.show', $user) : '#' }}" class="font-semibold text-ink underline decoration-ink/25 underline-offset-4">joinr.ph/&commat;{{ $handle ?: 'your-handle' }}</a>.

        <x-slot:actions>
            {{-- The saved handle, not the one being typed: until it is saved there is no page at that address to share. --}}
            @if(filled($user->handle))
                <x-share-panel :url="route('hosts.handle', $user)" :title="$user->name" :qr="route('host.profile.qr')" />
                <a href="{{ route('hosts.show', $user) }}" target="_blank" rel="noopener" class="con-btn">View my page<span aria-hidden="true">↗</span><span class="sr-only"> (opens in a new tab)</span></a>
            @endif
        </x-slot:actions>
    </x-page-header>

    <div class="items-start lg:grid lg:grid-cols-[minmax(0,1fr)_20rem] lg:gap-12">
        <div class="min-w-0">

            {{-- ══════════ WHERE YOU ARE ══════════
                 A strip of jump links, sticking under the phone's top bar. The one for the part on screen is filled in, and
                 Getting paid carries a dot until it is done, because it is the one part that holds everything else back. --}}
            <nav aria-label="Sections of your page" dusk="profile-sections"
                 x-data="{ current: 'identity' }"
                 x-init="const io = new IntersectionObserver((seen) => seen.forEach((e) => { if (e.isIntersecting) current = e.target.id }), { rootMargin: '-15% 0px -75% 0px' });
                         document.querySelectorAll('[data-spy]').forEach((el) => io.observe(el));
                         {{-- Keep the current chip in the strip: on a phone the later ones sit past its edge. --}}
                         $watch('current', () => $nextTick(() => {
                             const strip = $refs.strip, chip = strip.querySelector('[aria-current]');
                             if (chip) strip.scrollBy({ left: chip.getBoundingClientRect().left - strip.getBoundingClientRect().left - (strip.clientWidth - chip.offsetWidth) / 2, behavior: 'smooth' });
                         }));"
                 class="sticky top-[56px] md:top-0 z-20 -mx-5 sm:-mx-6 md:-mx-10 lg:mx-0 mb-6 px-5 sm:px-6 md:px-10 lg:px-0 border-b border-ink/10 bg-canvas/90 backdrop-blur-sm">
                <ul x-ref="strip" class="flex gap-1 overflow-x-auto py-1.5 [scrollbar-width:none]">
                    @foreach($sections as $id => $label)
                        <li class="shrink-0">
                            <a href="#{{ $id }}" x-on:click="current = '{{ $id }}'" dusk="jump-{{ $id }}"
                               :aria-current="current === '{{ $id }}' ? 'location' : null"
                               :class="current === '{{ $id }}' ? 'bg-pine text-cream' : 'text-ink/70 hover:bg-ink/5 hover:text-ink'"
                               class="inline-flex items-center gap-2 min-h-[44px] rounded-full px-4 text-sm font-semibold whitespace-nowrap transition-colors">
                                {{ $label }}
                                @if($id === 'getting-paid' && ! $paymentsReady)
                                    <span class="w-2 h-2 rounded-full bg-terra" aria-hidden="true"></span>
                                    <span class="sr-only">— required</span>
                                @endif
                            </a>
                        </li>
                    @endforeach
                </ul>
            </nav>

            <form wire:submit="save">
                {{-- ══════════ IDENTITY ══════════ --}}
                <x-section id="identity" data-spy title="Identity" sub="Who joiners see on your page and in the host directory." :class="$jump">
                    <div class="grid sm:grid-cols-2 gap-5">
                        <label class="block">
                            <span class="field-label">Display name</span>
                            <input wire:model.live="name" type="text" autocomplete="name" class="field">
                            @error('name')<p class="text-terra-deep text-sm mt-1.5">{{ $message }}</p>@enderror
                        </label>
                        <label class="block">
                            <span class="field-label">Handle</span>
                            <div class="flex items-center rounded-xl border border-ink/15 bg-surface focus-within:border-moss focus-within:ring-1 focus-within:ring-moss">
                                <span class="pl-4 text-ink/65" aria-hidden="true">&commat;</span>
                                <input wire:model.live="handle" type="text" autocapitalize="none" autocomplete="username" class="flex-1 min-w-0 border-0 bg-transparent px-1.5 py-3 text-base focus:ring-0">
                            </div>
                            @error('handle')<p class="text-terra-deep text-sm mt-1.5">{{ $message }}</p>@enderror
                        </label>
                        <label class="block sm:col-span-2">
                            <span class="field-label">Tagline <span class="font-normal text-ink/65">· one line, shown big</span></span>
                            <input wire:model.live="tagline" type="text" placeholder="Sunrise treks &amp; island escapes" class="field">
                            @error('tagline')<p class="text-terra-deep text-sm mt-1.5">{{ $message }}</p>@enderror
                        </label>
                        <fieldset class="min-w-0 sm:col-span-2">
                            <legend class="field-label">Based in</legend>
                            @if($location !== '' && $municipality_id === '')
                                <p class="mb-3 text-sm text-ink/65">Currently: {{ $location }}. Pick your city or municipality to replace it.</p>
                            @endif
                            <x-location-picker province-path="province" municipality-path="municipality_id" :province="$province" :municipality="$municipality_id" :towns="$towns" :live="true" dusk="base" />
                        </fieldset>
                        <label class="block sm:col-span-2">
                            <span class="field-label">Bio</span>
                            <textarea wire:model.live="bio" rows="3" placeholder="Who you are and the kind of trips you run." class="field"></textarea>
                            @error('bio')<p class="text-terra-deep text-sm mt-1.5">{{ $message }}</p>@enderror
                        </label>
                    </div>
                </x-section>

                {{-- ══════════ PERSONALITY ══════════ --}}
                <x-section id="personality" data-spy title="Your personality" sub="When several hosts run the same trip, this is what joiners choose between." :class="$jump">
                    <span class="field-label">How your trips feel <span class="font-normal text-ink/65">· pick up to {{ $maxVibes }}</span></span>
                    <div class="flex flex-wrap gap-2" role="group" aria-label="How your trips feel">
                        @foreach($vibeCatalog as $key => $label)
                            @php($on = in_array($key, $vibes, true))
                            <label class="cursor-pointer">
                                <input type="checkbox" wire:model.live="vibes" value="{{ $key }}" dusk="vibe-{{ $key }}" class="peer sr-only" @disabled(! $on && count($vibes) >= $maxVibes)>
                                <span class="inline-flex items-center min-h-[44px] rounded-full border border-ink/15 px-4 text-sm font-semibold transition hover:border-ink/30 peer-checked:border-pine peer-checked:bg-pine peer-checked:text-cream peer-focus-visible:ring-2 peer-focus-visible:ring-moss peer-focus-visible:ring-offset-2 peer-disabled:cursor-not-allowed peer-disabled:opacity-40">{{ $label }}</span>
                            </label>
                        @endforeach
                    </div>
                    @error('vibes')<p class="text-terra-deep text-sm mt-2">{{ $message }}</p>@enderror
                    @error('vibes.*')<p class="text-terra-deep text-sm mt-2">{{ $message }}</p>@enderror

                    <span class="field-label mt-7">Why join you <span class="font-normal text-ink/65">· up to three short lines</span></span>
                    <div class="space-y-2.5">
                        @foreach(['Small groups, never more than 10', 'Guides who carry first aid and know the area', 'A good meal waiting at the end'] as $i => $example)
                            <input wire:model.live.debounce.400ms="highlights.{{ $i }}" type="text" maxlength="80" placeholder="{{ $example }}" aria-label="Reason {{ $i + 1 }}" dusk="highlight-{{ $i }}" class="field">
                            @error('highlights.'.$i)<p class="text-terra-deep text-sm">{{ $message }}</p>@enderror
                        @endforeach
                    </div>
                </x-section>

                {{-- ══════════ LOOK ══════════ --}}
                <x-section id="look" data-spy title="Look" sub="Your accent tints your cover, tabs and highlights." :class="$jump">
                    <span class="field-label">Accent</span>
                    <div class="flex flex-wrap gap-2.5 mb-6">
                        @foreach($palette as $key => $meta)
                            <button type="button" wire:click="$set('accent', '{{ $key }}')"
                                    aria-label="Accent {{ $meta['label'] }}" aria-pressed="{{ $accent === $key ? 'true' : 'false' }}"
                                    class="group flex items-center gap-2 min-h-[44px] rounded-full border px-4 text-sm font-semibold transition-all
                                           {{ $accent === $key ? 'border-ink/40 ring-1 ring-ink/20' : 'border-ink/15 hover:border-ink/30' }}">
                                <span class="w-4 h-4 rounded-full ring-1 ring-black/10" style="background:{{ $meta['hex'] }}"></span>
                                {{ $meta['label'] }}
                            </button>
                        @endforeach
                    </div>
                    @error('accent')<p class="text-terra-deep text-sm mb-3">{{ $message }}</p>@enderror

                    <span class="field-label">Page backdrop</span>
                    <div class="flex flex-wrap gap-2.5 mb-7">
                        @foreach($backdrops as $key => $label)
                            <button type="button" wire:click="$set('backdrop', '{{ $key }}')" aria-pressed="{{ $backdrop === $key ? 'true' : 'false' }}" dusk="backdrop-{{ $key }}"
                                    class="w-28 overflow-hidden rounded-xl border text-left transition {{ $backdrop === $key ? 'border-ink/40 ring-2 ring-ink/10' : 'border-ink/15 hover:border-ink/30' }}">
                                <span class="backdrop backdrop-{{ $key }} block h-14" style="--accent: {{ $palette[$accent]['hex'] ?? '#5E6B44' }}; background: {{ $palette[$accent]['soft'] ?? '#EDF0E6' }}" aria-hidden="true"></span>
                                <span class="block px-3 py-2 text-xs font-semibold">{{ $label }}</span>
                            </button>
                        @endforeach
                    </div>
                    @error('backdrop')<p class="text-terra-deep text-sm mb-3">{{ $message }}</p>@enderror

                    <div class="grid sm:grid-cols-2 gap-5">
                        <div>
                            <x-upload wire:model="avatar" label="Profile photo" :multiple="false" :max="1" />
                            @error('avatar')<p class="text-terra-deep text-sm mt-1.5">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <x-upload wire:model="cover" label="Cover photo" :multiple="false" :max="1"
                                      hint="Wide crop. Shown across the top of your page." />
                            @error('cover')<p class="text-terra-deep text-sm mt-1.5">{{ $message }}</p>@enderror
                        </div>
                    </div>
                </x-section>

                {{-- ══════════ LINKS ══════════ --}}
                <x-section id="links" data-spy title="Links" sub="So people can see you are real. One is enough." :class="$jump">
                    <div class="grid sm:grid-cols-3 gap-5">
                        @foreach(['instagram' => 'Instagram', 'facebook' => 'Facebook', 'website' => 'Website'] as $k => $label)
                            <label class="block">
                                <span class="field-label">{{ $label }}</span>
                                <input wire:model="links.{{ $k }}" type="text" placeholder="{{ $k === 'website' ? 'example.com' : '@yourhandle' }}" class="field">
                            </label>
                        @endforeach
                    </div>
                </x-section>

                {{--
                    ══════════ GETTING PAID ══════════

                    Where the money goes, set out like the account settings of something that handles money. Joiners pay the host
                    directly, so this is the one part of the page that gates the rest: until one account below carries a method, an
                    account number and the name on it, the host's trips are not shown to anyone. The state is stated at the top in
                    words, not left to be inferred from a red border, and each account says what it still lacks.

                    The status is the saved answer (what the listings are held to), so it changes when the form is saved, not as a
                    field is typed. The fields are deferred on purpose: a round trip per keystroke into an array the server also
                    writes would swap the whole array back under a host who is still typing.
                --}}
                <x-section id="getting-paid" data-spy title="Getting paid" sub="Joiners send money straight to you. joinr.ph never holds it." :class="$jump">
                    <div class="flex flex-wrap items-center gap-x-4 gap-y-2" dusk="payout-state">
                        @if($paymentsReady)
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-moss/12 px-3 py-1.5 text-sm font-semibold text-pine">
                                <svg viewBox="0 0 24 24" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.6l4.6 4.6L19 7.4"/></svg>
                                Ready to receive payments
                            </span>
                            <span class="text-sm text-ink/65">Your trips can show to joiners.</span>
                        @else
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-terra/10 px-3 py-1.5 text-sm font-semibold text-terra-deep">
                                <svg viewBox="0 0 24 24" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7.5v5.5M12 16.4v.1"/></svg>
                                Required to go live
                            </span>
                            <span class="text-sm text-ink/70">
                                Your trips stay hidden until one account below has a method, an account number and the name on the account.
                                @if($publishedCount > 0)
                                    {{ $publishedCount }} published {{ \Illuminate\Support\Str::plural('trip', $publishedCount) }} {{ $publishedCount === 1 ? 'is' : 'are' }} waiting on this.
                                @endif
                            </span>
                        @endif
                    </div>

                    <div class="mt-6 flex flex-wrap items-end gap-x-6 gap-y-2 pb-6 border-b border-ink/10">
                        <label class="block w-28">
                            <span class="field-label">Currency</span>
                            <input wire:model="currency" type="text" maxlength="3" autocapitalize="characters" class="field uppercase tracking-wide">
                        </label>
                        <p class="max-w-sm pb-3 text-sm text-ink/65">The currency your trip prices are in, as a three-letter code.</p>
                        @error('currency')<p class="basis-full text-terra-deep text-sm">{{ $message }}</p>@enderror
                    </div>

                    <div class="mt-6 flex flex-col gap-0.5 sm:flex-row sm:items-baseline sm:justify-between sm:gap-4">
                        <h3 class="text-[11px] font-semibold uppercase tracking-[0.09em] text-ink/65">Payout accounts</h3>
                        <p class="text-sm text-ink/65">Joiners are shown these in this order.</p>
                    </div>

                    {{-- Suggestions, not a list to be held to: a host's own wording ("BPI Savings") still wins. --}}
                    <datalist id="payout-brands">
                        @foreach(collect(\App\Support\PaymentBrands::CATALOG)->pluck(0)->unique() as $brand)
                            <option value="{{ $brand }}">
                        @endforeach
                    </datalist>

                    @if(count($payment_methods))
                        <div class="mt-2 divide-y divide-ink/10 border-y border-ink/10" dusk="payout-accounts">
                            @foreach($payment_methods as $i => $m)
                                @php($blank = ! filled($m['label'] ?? null) && ! filled($m['detail'] ?? null) && ! filled($m['name'] ?? null))
                                @php($lacking = \App\Support\PaymentDetails::missing([$m]))
                                <div class="py-6" wire:key="pm-{{ $i }}" dusk="payout-{{ $i }}">
                                    <div class="flex items-center gap-3.5">
                                        @if(filled($m['label'] ?? null))
                                            <x-pay-tile :label="$m['label']" />
                                        @else
                                            <span class="grid place-items-center w-10 h-10 rounded-lg shrink-0 bg-ink/[.06] text-ink/50" aria-hidden="true">
                                                <svg viewBox="0 0 24 24" class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7.5h16a2 2 0 0 1 2 2V18a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2zM3 7.5l11-3.2v3.2M16.5 14h.01"/></svg>
                                            </span>
                                        @endif
                                        <div class="min-w-0 flex-1">
                                            <p class="font-semibold truncate">{{ filled($m['label'] ?? null) ? $m['label'] : 'New account' }}</p>
                                            @if($lacking === [])
                                                <p class="inline-flex items-center gap-1 text-sm font-semibold text-pine">
                                                    <svg viewBox="0 0 24 24" class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.6l4.6 4.6L19 7.4"/></svg>
                                                    Ready for joiners
                                                </p>
                                            @elseif(! $blank)
                                                <p class="text-sm font-semibold text-terra-deep">Still needed: {{ implode(', ', $lacking) }}</p>
                                            @else
                                                <p class="text-sm text-ink/65">Not filled in yet</p>
                                            @endif
                                        </div>
                                        @if(! $blank || count($payment_methods) > 1)
                                            <button type="button" wire:click="removePaymentMethod({{ $i }})" aria-label="Remove {{ filled($m['label'] ?? null) ? $m['label'] : 'this account' }}"
                                                    class="grid place-items-center w-11 h-11 -mr-2 shrink-0 rounded-lg text-ink/65 hover:text-terra-deep hover:bg-ink/5">
                                                <svg viewBox="0 0 24 24" class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
                                            </button>
                                        @endif
                                    </div>

                                    <div class="mt-4 grid sm:grid-cols-[minmax(0,1fr)_minmax(0,1.3fr)] gap-x-4 gap-y-4">
                                        <label class="block">
                                            <span class="field-label">Method</span>
                                            <input wire:model="payment_methods.{{ $i }}.label" type="text" list="payout-brands" placeholder="GCash, a bank or a wallet" dusk="payout-{{ $i }}-label" class="field">
                                            @error('payment_methods.'.$i.'.label')<p class="text-terra-deep text-sm mt-1.5">{{ $message }}</p>@enderror
                                        </label>
                                        <label class="block">
                                            <span class="field-label">Account number</span>
                                            <input wire:model="payment_methods.{{ $i }}.detail" type="text" inputmode="text" placeholder="0917 000 0000" dusk="payout-{{ $i }}-detail" class="field tabular-nums">
                                            @error('payment_methods.'.$i.'.detail')<p class="text-terra-deep text-sm mt-1.5">{{ $message }}</p>@enderror
                                        </label>
                                        <label class="block sm:col-span-2">
                                            <span class="field-label">Account name</span>
                                            {{-- The name on the account, so a joiner can check the e-wallet's confirmation screen matches before they send anything. --}}
                                            <input wire:model="payment_methods.{{ $i }}.name" type="text" autocomplete="off" placeholder="As it appears on the account" dusk="payout-{{ $i }}-name" class="field">
                                            <span class="block mt-1.5 text-sm text-ink/65">Joiners check this against the confirmation screen before they send anything.</span>
                                            @error('payment_methods.'.$i.'.name')<p class="text-terra-deep text-sm mt-1.5">{{ $message }}</p>@enderror
                                        </label>
                                    </div>

                                    {{-- A QR is a convenience and never required: joiners scan it instead of typing a number. --}}
                                    <div class="mt-4 flex flex-wrap items-center gap-x-4 gap-y-3">
                                        @if($m['qr'] ?? null)
                                            <div class="flex items-center gap-3">
                                                <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($m['qr']) }}"
                                                     alt="{{ $m['label'] ?? '' }} QR code" class="w-16 h-16 rounded-lg object-cover border border-ink/10">
                                                <button type="button" wire:click="removeQr({{ $i }})" class="con-btn con-btn-danger">Remove QR</button>
                                            </div>
                                        @endif
                                        <div class="flex-1 min-w-[14rem]">
                                            <x-upload wire:model="payment_qr.{{ $i }}" label="" :multiple="false" :max="1" compact
                                                      :prompt="($m['qr'] ?? null) ? 'Replace the QR code' : 'Add a QR code'" sub="optional" />
                                            @error('payment_qr.'.$i)<p class="text-terra-deep text-sm mt-1.5">{{ $message }}</p>@enderror
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <p class="mt-2 py-6 border-y border-ink/10 text-sm text-ink/65">No accounts yet. Joiners need at least one to pay you.</p>
                    @endif

                    <button type="button" wire:click="addPaymentMethod" dusk="add-payment-method"
                            class="mt-4 inline-flex items-center gap-2 rounded-xl border border-dashed border-ink/25 px-4 min-h-[44px] text-sm font-semibold text-ink/70 hover:border-moss hover:text-pine transition-colors">
                        <svg viewBox="0 0 24 24" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                        {{ count($payment_methods) ? 'Add another account' : 'Add an account' }}
                    </button>
                </x-section>

                <div class="mt-9 pt-6 border-t border-ink/10 flex flex-wrap items-center gap-x-5 gap-y-3 pb-4">
                    <button type="submit" dusk="save-profile" wire:loading.attr="disabled"
                            class="rounded-full bg-pine text-cream px-8 min-h-[48px] font-semibold hover:bg-pine/90 transition-colors">
                        <span wire:loading.remove wire:target="save">Save changes</span>
                        <span wire:loading wire:target="save">Saving…</span>
                    </button>
                    <p class="text-sm text-ink/65">Changes show on your public page as soon as you save.</p>
                </div>
            </form>
        </div>

        {{-- ══════════ THE RAIL ══════════ --}}
        <aside class="mt-10 lg:mt-0 lg:sticky lg:top-6 lg:border-l lg:border-ink/10 lg:pl-8" aria-label="How your page looks to joiners">
            {{-- The one thing that holds everything else back, first. --}}
            <a href="#getting-paid" dusk="payout-status"
               class="-mx-3 flex items-center gap-3 rounded-xl px-3 py-3 min-h-[56px] transition-colors hover:bg-ink/5 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss/60">
                <span class="grid place-items-center w-9 h-9 shrink-0 rounded-full {{ $paymentsReady ? 'bg-moss/12 text-pine' : 'bg-terra/10 text-terra-deep' }}" aria-hidden="true">
                    @if($paymentsReady)
                        <svg viewBox="0 0 24 24" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.6l4.6 4.6L19 7.4"/></svg>
                    @else
                        <svg viewBox="0 0 24 24" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M12 7v6M12 16.4v.1"/></svg>
                    @endif
                </span>
                <span class="min-w-0 flex-1">
                    <span class="block text-sm font-semibold">Payment details</span>
                    <span class="block text-sm {{ $paymentsReady ? 'text-ink/65' : 'font-semibold text-terra-deep' }}">{{ $paymentsReady ? 'Ready. Your trips can show.' : 'Required before your trips show' }}</span>
                </span>
                <svg viewBox="0 0 24 24" class="w-4 h-4 shrink-0 text-ink/50" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>
            </a>

            <section class="mt-5 pt-5 border-t border-ink/10" dusk="completeness">
                <div class="flex items-baseline justify-between gap-3">
                    <h2 class="font-semibold">Page completeness</h2>
                    <span class="text-sm font-semibold tabular-nums">{{ $completeness['percent'] }}%</span>
                </div>
                <div class="mt-3 h-2 rounded-full bg-ink/10" role="progressbar" aria-valuenow="{{ $completeness['percent'] }}" aria-valuemin="0" aria-valuemax="100" aria-label="Page completeness">
                    <div class="h-2 rounded-full bg-pine transition-all duration-500" style="width: {{ $completeness['percent'] }}%"></div>
                </div>
                @if($completeness['todo'])
                    <ul class="mt-3 text-sm">
                        @foreach(array_slice($completeness['todo'], 0, 4, true) as $key => $item)
                            @php($href = $anchors[$key] ?? ($user->handle ? route('hosts.show', $user) : null))
                            <li>
                                <a @if($href) href="{{ $href }}" @endif class="-mx-3 block rounded-xl px-3 py-2.5 transition-colors {{ $href ? 'hover:bg-ink/5' : '' }}">
                                    <span class="block font-semibold">{{ $item['label'] }}</span>
                                    <span class="block text-ink/65">{{ $item['hint'] }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <p class="mt-4 text-sm text-ink/70">Everything is filled in. Joiners get a full picture of who you are.</p>
                @endif
            </section>

            <section class="mt-6 pt-5 border-t border-ink/10">
                <h2 class="mb-3 text-sm font-semibold text-ink/70">How you look in the directory</h2>
                <x-host-card :host="$previewHost" preview />
            </section>
        </aside>
    </div>
</div>
