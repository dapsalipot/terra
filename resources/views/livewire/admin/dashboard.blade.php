<div>
    @if($tab === 'overview')
        @include('livewire.admin.partials.overview')
    @elseif($tab === 'finance')
        @include('livewire.admin.partials.finance')
    @elseif($tab === 'verify')
        <livewire:admin.host-checks />
    @else
        @php
            // [title, what it is for, the search box's hint, what an empty list says (nothing matched, nothing yet, what comes next), the empty list's icon]
            [$title, $about, $hint, $empty, $icon] = [
                'trips' => ['Trips', 'Every trip on joinr.ph. Taking one out of discovery hides it from the public; its bookings and their pages are untouched.', 'Search by trip, host or place',
                    ['No trips match that', 'No trips yet', 'A trip appears here as soon as a host publishes it.'], 'M9 5 4.5 7v12L9 17l6 2 4.5-2V5L15 7zM9 5v12M15 7v12'],
                'hosts' => ['Hosts', 'Everyone who runs trips. Suspending a host takes their trips out of discovery; joiners already booked keep their pages.', 'Search by name, email or @handle',
                    ['No hosts match that', 'No hosts yet', 'Hosts appear here when they sign up.'], 'M9 11.6a3.2 3.2 0 1 0 0-6.4 3.2 3.2 0 0 0 0 6.4zM3.4 19.6c0-3.1 2.5-5 5.6-5s5.6 1.9 5.6 5M15.6 5.4a3 3 0 0 1 0 6M17.4 14.9c2 .5 3.2 2.1 3.2 4.7'],
                'bookings' => ['Bookings', 'Every booking on joinr.ph. Move one to another date of its trip: its seats, payments and passes stay as they are, and the joiner and the host are emailed.', 'Search joiner, trip or host',
                    ['No bookings match that', 'No bookings yet', 'A booking appears here as soon as someone asks to join a trip.'], 'M7 3.5v3M17 3.5v3M4.5 8.5h15M6 5h12a1.5 1.5 0 0 1 1.5 1.5v12A1.5 1.5 0 0 1 18 20H6a1.5 1.5 0 0 1-1.5-1.5v-12A1.5 1.5 0 0 1 6 5z'],
                'reviews' => ['Reviews', 'What joiners wrote. A hidden review stops showing and stops counting toward the rating; its words are kept.', 'Search by words, joiner or trip',
                    ['No reviews match that', 'No reviews yet', 'Reviews appear here as joiners write them after a trip.'], 'm12 4.4 2.3 4.8 5.3.7-3.9 3.7 1 5.2-4.7-2.6-4.7 2.6 1-5.2-3.9-3.7 5.3-.7z'],
                'places' => ['Places', 'Places that hosts added while writing a trip. Each waits here for a look: confirm one that is right, fix its name or town, merge a duplicate into the right place, or delete one that nothing uses. Merging and deleting cannot be undone.', 'Search by place, town or province',
                    ['No places match that', 'No places added yet', 'When a host adds a place while writing a trip, it appears here to rename, merge or delete.'], 'M12 21s7-6.4 7-11a7 7 0 1 0-14 0c0 4.6 7 11 7 11z'],
                'premium' => ['Premium', 'Premium is arranged by email. Switch it on here once it is agreed, with an end date if there is one.', 'Find any account by name or email',
                    ['No account matches that', 'No one has asked for Premium yet', 'Search by name or email to switch it on for any account.'], 'M12 3.8l1.9 5.3 5.3 1.9-5.3 1.9L12 18.2l-1.9-5.3L4.8 11l5.3-1.9z'],
            ][$tab];

            // What an empty list says when it was narrowed by a chip alone: nothing needs doing, which is good news, not a failed search.
            $quiet = [
                'trips' => ['live' => ['No trips are live', 'Nothing is showing in discovery right now.'], 'down' => ['Nothing is taken down', 'Every trip is live.']],
                'hosts' => ['suspended' => ['No one is suspended', 'Every host can publish trips.']],
                'bookings' => ['owing' => ['Nobody owes anything', 'Every live booking is paid in full.'], 'ended' => ['Nothing is cancelled', 'Every booking is still on.']],
                'reviews' => [
                    'hidden' => ['No review is hidden', 'Every review is showing.'],
                    'low' => ['No review is rated low', 'Nothing has one or two stars.'],
                ],
                'places' => ['review' => ['Every place is checked', 'Nothing is waiting for a look.'], 'unused' => ['Every place is in use', 'Each one has a trip.']],
                'premium' => [
                    'waiting' => ['Nobody is waiting', 'Every request has an answer.'],
                    'on' => ['No one has Premium now', 'Switch it on from a request.'],
                    'ended' => ['No Premium has ended', 'Ended Premium shows up here.'],
                ],
            ][$tab][$filter] ?? null;

            $narrowed = trim($search) !== '' || $filter !== 'all' || $host;

            // Every page of the console can say where it sits and take you up a level: a host's trips sit under Hosts.
            $crumbs = [['Overview', route('admin.dashboard')]];

            if ($tab === 'trips' && $host) {
                $crumbs[] = ['Hosts', route('admin.dashboard', ['tab' => 'hosts'])];
            }

            [$emptyTitle, $emptyBody, $emptyIcon] = match (true) {
                $quiet !== null && trim($search) === '' && ! $host => [...$quiet, 'm5 12.5 4.5 4.5L19 7.5'],
                (bool) $narrowed => [$empty[0], 'Try another word, or show everything.', $icon],
                default => [$empty[1], $empty[2], $icon],
            };
        @endphp

        <x-page-header :title="$title" :crumbs="$crumbs" quiet>
            {{ $about }}
            @isset($premiumTotals)
                <span class="whitespace-nowrap font-semibold text-ink/80">{{ $premiumTotals['asked'] }} asked · {{ $premiumTotals['on'] }} with Premium now</span>
            @endisset
        </x-page-header>
        <div>
            @if($tab === 'premium')
                <livewire:admin.premium-vouchers />
            @endif

            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <x-filter-chips :options="\App\Livewire\Admin\Dashboard::FILTERS[$tab]" :counts="$filterCounts" :current="$filter" />
                <x-search-field :placeholder="$hint" dusk="admin-search" />
            </div>

            @if($tab === 'trips' && $host)
                <p class="mb-4 flex flex-wrap items-center gap-2 text-sm text-ink/70">
                    Showing the trips of
                    <span class="inline-flex items-center gap-1 rounded-full bg-moss/[.12] py-1 pl-3 pr-1 font-semibold text-pine">
                        {{ $hostName ?? 'a host that is gone' }}
                        <button type="button" wire:click="$set('host', null)" aria-label="Show every host's trips" dusk="clear-host"
                                class="grid h-9 w-9 place-items-center rounded-full hover:bg-pine/10 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss/60">
                            <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
                        </button>
                    </span>
                </p>
            @endif

            @if($tab === 'places')
                @foreach(['place', 'mergeInto'] as $key)
                    @error($key)<p class="mb-4 rounded-xl border border-terra/30 bg-terra/5 px-4 py-3 text-sm text-terra-deep" role="alert">{{ $message }}</p>@enderror
                @endforeach
            @endif

            <x-card flush wire:loading.class="opacity-60" wire:target="search,filter,host,gotoPage,nextPage,previousPage">
                @if($rows->isEmpty())
                    <x-admin.empty :icon="$emptyIcon" :title="$emptyTitle">
                        {{ $emptyBody }}
                        @if($narrowed)
                            <x-slot:action>
                                <button type="button" wire:click="clear" dusk="clear-filters" class="con-btn">Show everything</button>
                            </x-slot:action>
                        @endif
                    </x-admin.empty>
                @else
                    <ul class="divide-y divide-ink/10">
                        @include('livewire.admin.partials.'.$tab.'-rows')
                    </ul>
                @endif
            </x-card>

            @if($rows->hasPages())
                <div class="mt-6">{{ $rows->links() }}</div>
            @endif

            {{-- The move dialog, in the page only while a booking is being moved (so it is not teleported: what the server draws in it,
                 a date that filled or an error, has to keep updating). --}}
            @if($tab === 'bookings' && $moving)
                <x-form-dialog title="Move to another date" close="cancelMove" dusk="move-dialog"
                               :sub="$moving->displayName().' · '.$moving->departure->trip->title.' · now '.$moving->departure->starts_at->format('D, j M Y')">
                    <form id="move-form" wire:submit="confirmMove" class="space-y-5">
                        @if($movableDates->isEmpty())
                            <p class="rounded-xl bg-canvas px-4 py-3 text-sm text-ink/80">This trip has no other date to move to. Its host can add one from the trip.</p>
                        @else
                            <fieldset>
                                <legend class="field-label">New date</legend>
                                <div class="mt-1.5 space-y-2">
                                    @foreach($movableDates as $d)
                                        @php($room = $d->spotsLeft() >= $moving->party_size)
                                        <label class="flex min-h-[52px] items-center gap-3 rounded-xl border px-4 py-2.5 {{ $room ? 'cursor-pointer border-ink/15 has-[:checked]:border-pine has-[:checked]:bg-moss/[.08]' : 'border-ink/10 bg-canvas text-ink/65' }}">
                                            <input type="radio" wire:model="moveTo" value="{{ $d->id }}" @disabled(! $room) dusk="move-date-{{ $d->id }}" class="h-4 w-4 border-ink/30 text-pine focus:ring-moss/40">
                                            <span class="min-w-0 flex-1 font-semibold">
                                                <span class="whitespace-nowrap">{{ $d->starts_at->format('D, j M Y') }}</span>
                                                @if($d->isMultiDay()) <span class="whitespace-nowrap font-normal text-ink-soft">→ {{ $d->ends_at->format('j M') }}</span> @endif
                                            </span>
                                            <span class="text-sm {{ $room ? 'text-ink-soft' : 'font-semibold text-terra-deep' }}">
                                                {{ $room ? $d->spotsLeft().' '.\Illuminate\Support\Str::plural('spot', $d->spotsLeft()).' left' : 'Full' }}
                                            </span>
                                        </label>
                                    @endforeach
                                </div>
                                @error('moveTo')<p class="mt-2 text-sm text-terra-deep" role="alert" dusk="move-error">{{ $message }}</p>@enderror
                            </fieldset>

                            <div>
                                <label for="move-reason" class="field-label">Note for the joiner <span class="font-normal text-ink-soft">(optional)</span></label>
                                <textarea id="move-reason" wire:model="moveReason" rows="2" maxlength="200" dusk="move-reason" class="field" placeholder="Why the date changed"></textarea>
                                @error('moveReason')<p class="mt-1.5 text-sm text-terra-deep" role="alert">{{ $message }}</p>@enderror
                            </div>

                            <p class="text-sm text-ink-soft">Everything stays as it is: {{ $moving->seatsLabel() }}, payments and passes. The joiner and the host are emailed.</p>
                        @endif
                    </form>

                    <x-slot:footer>
                        <button type="button" x-on:click="quit()" class="con-btn" dusk="cancel-move">Cancel</button>
                        @unless($movableDates->isEmpty())
                            <button type="submit" form="move-form" wire:loading.attr="disabled" wire:target="confirmMove" dusk="confirm-move" class="con-btn con-btn-primary">Move booking</button>
                        @endunless
                    </x-slot:footer>
                </x-form-dialog>
            @endif
        </div>
    @endif
</div>
