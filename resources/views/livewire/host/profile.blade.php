{{--
    Your page: what joiners see of you. Where they send the money is the Payments page.

    The page is five parts down the left, one of them open on the right. The top of the page (cover, photo, name, town, tagline, colour
    and pattern) is edited on a copy of it; the rest are short editors. Each part says what it is for and which of the three places a
    joiner meets you (your page, the directory card, a trip page) draw it, and under the editor the same three places say what they draw
    of it, next to your card as it stands.

    On a phone it is two screens, the list and then the part tapped, with a way back; resources/js/trip-list.js does the moves, as on
    My trips. The parts are ProfileParts::CATALOG.
--}}
<div x-data>
    <x-page-header title="Your page" icon="M12 12.6a3.7 3.7 0 1 0 0-7.4 3.7 3.7 0 0 0 0 7.4zM4.6 20.2c0-4.1 3.4-6.2 7.4-6.2s7.4 2.1 7.4 6.2">
        Everything here is public at
        {{-- &commat; not a literal @, which Blade would read as the start of a directive --}}
        <a href="{{ $user->handle ? route('hosts.show', $user) : '#' }}" class="font-semibold text-ink underline decoration-ink/25 underline-offset-4">joinr.ph/&commat;{{ $handle ?: 'your-handle' }}</a>.

        <x-slot:actions>
            {{-- The saved handle, not the one being typed: until it is saved there is no page at that address to share. --}}
            @if(filled($user->handle))
                <x-share-panel class="[&>button]:rounded-xl" :url="route('hosts.handle', $user)" :title="$user->name" :qr="route('host.profile.qr')" />
                <a href="{{ route('hosts.show', $user) }}" target="_blank" rel="noopener" class="con-btn">View my page<span aria-hidden="true">↗</span><span class="sr-only"> (opens in a new tab)</span></a>
            @endif
        </x-slot:actions>
    </x-page-header>

    @php($part = $parts[$current])
    <div x-data="tripList" class="lg:grid lg:grid-cols-[17rem_minmax(0,1fr)] lg:items-start lg:gap-8 xl:grid-cols-[19rem_minmax(0,1fr)]">
        <nav aria-label="Parts of your page" @class(['-m-1 p-1 lg:sticky lg:top-6', 'max-lg:hidden' => $chosen])>
            @include('livewire.host.profile.payment-link')

            <div class="mt-4 px-1" dusk="completeness">
                <div class="flex items-baseline justify-between gap-3">
                    <h2 class="text-sm font-semibold">Page completeness</h2>
                    <span class="text-sm font-semibold tabular-nums">{{ $completeness['percent'] }}%</span>
                </div>
                <div class="mt-2 h-2 rounded-full bg-ink/10" role="progressbar" aria-valuenow="{{ $completeness['percent'] }}" aria-valuemin="0" aria-valuemax="100" aria-label="Page completeness">
                    <div class="h-2 rounded-full bg-pine transition-all duration-500" style="width: {{ $completeness['percent'] }}%"></div>
                </div>
            </div>

            <ul class="mt-3 space-y-1">
                @foreach($parts as $key => $row)
                    <li wire:key="rail-row-{{ $key }}">
                        <button type="button" id="rail-{{ $key }}" dusk="part-{{ $key }}" @if($key === $current) aria-current="true" @endif
                                @click="pick('{{ $key }}', $el)"
                                @class([
                                    'flex w-full items-center gap-3 rounded-2xl p-2.5 text-left transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss/60',
                                    'bg-canvas ring-1 ring-ink/15' => $key === $current,
                                    'hover:bg-ink/[.04]' => $key !== $current,
                                ])>
                            <span @class(['grid h-10 w-10 shrink-0 place-items-center rounded-xl', 'bg-moss/[.12] text-pine' => $row['done'], 'bg-ink/[.06] text-ink/70' => ! $row['done']])>
                                <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $row['icon'] !!}</svg>
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate font-semibold leading-snug">{{ $row['title'] }}</span>
                                <span class="block truncate text-sm text-ink-soft">{{ $row['summary'] ?: 'Not set yet' }}</span>
                            </span>
                            @if($row['gain'])
                                <span class="shrink-0 text-xs font-semibold tabular-nums text-terra-deep" aria-hidden="true">+{{ $row['gain'] }}%</span>
                                <span class="sr-only">Adds {{ $row['gain'] }} percent to your page.</span>
                            @else
                                <svg viewBox="0 0 24 24" class="h-4 w-4 shrink-0 text-pine" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" role="img" aria-label="Done"><path d="M5 12.6l4.6 4.6L19 7.4"/></svg>
                            @endif
                            <svg viewBox="0 0 24 24" class="h-4 w-4 shrink-0 text-ink/65 lg:hidden" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg>
                        </button>
                    </li>
                @endforeach
            </ul>
        </nav>

        <section wire:key="part-{{ $current }}" aria-labelledby="offering-title-{{ $current }}" @class(['min-w-0', 'max-lg:hidden' => ! $chosen])>
            <button type="button" dusk="all-parts" class="con-btn mb-4 lg:hidden" @click="leave('{{ $current }}')">
                <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg>
                All parts
            </button>

            <form wire:submit="save">
                <div class="card card-lift p-5 sm:p-6">
                    <header class="mb-6 flex items-start gap-3.5">
                        <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-ink/[.06] text-ink/75">
                            <svg viewBox="0 0 24 24" class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $part['icon'] !!}</svg>
                        </span>
                        <div class="min-w-0">
                            <h2 id="offering-title-{{ $current }}" tabindex="-1" class="text-xl font-semibold leading-tight tracking-tight focus:outline-none">{{ $part['title'] }}</h2>
                            <p class="mt-0.5 text-sm text-ink-soft">{{ $part['blurb'] }}</p>
                        </div>
                    </header>

                    @include('livewire.host.profile.editor-'.$current)
                </div>

                <section class="card mt-5 p-5 sm:p-6" aria-labelledby="where-{{ $current }}" dusk="where-it-shows">
                    <h3 id="where-{{ $current }}" class="text-base font-semibold tracking-tight">Where this shows</h3>
                    <div class="mt-4 grid gap-6 xl:grid-cols-[minmax(0,1fr)_17rem]">
                        <dl class="space-y-4">
                            @foreach(\App\Support\ProfileParts::PLACES as $place => $placeLabel)
                                @php($drawn = $part['where'][$place] ?? null)
                                <div class="flex gap-3">
                                    <span @class(['mt-0.5 grid h-8 w-8 shrink-0 place-items-center rounded-lg', 'bg-moss/[.12] text-pine' => $drawn, 'bg-ink/[.06] text-ink/55' => ! $drawn])>
                                        <x-profile.place-icon :place="$place" class="h-4 w-4" />
                                    </span>
                                    <div class="min-w-0">
                                        <dt class="text-sm font-semibold">{{ $placeLabel }}</dt>
                                        <dd @class(['text-sm', 'text-ink/75' => $drawn, 'text-ink-soft' => ! $drawn])>{{ $drawn ?? 'Not shown here.' }}</dd>
                                    </div>
                                </div>
                            @endforeach
                        </dl>
                        <div>
                            <p class="mb-2 text-xs font-semibold text-ink/70">Your directory card, as it stands</p>
                            <x-host-card :host="$previewHost" preview />
                        </div>
                    </div>
                </section>

                <x-profile.save-bar :dirty="$dirty" />
            </form>
        </section>
    </div>
</div>
