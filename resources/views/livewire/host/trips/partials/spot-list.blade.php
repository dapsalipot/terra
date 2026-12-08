{{--
    The pickup points or the drop-off points a trip has chosen, and the search that chooses more.

    A trip does not hold typed-in spots. Each row is a copy of one of the host's saved points (the points pages make and change them),
    shown as it will be read, with the only thing that belongs to this trip: its time. Under the rows a search lists the saved points not
    chosen yet and ends in "add a new one", which opens the same form as the points page without leaving the trip.

    Passed in: $kind (pickup|dropoff), $prop (meetups|dropoffs), $rows (that list), $choices (saved points not chosen),
    $noun, $timeLabel and $dusk (the prefix of the row's dusk names).
--}}
@php($id = $kind.'-search')

@if($rows !== [])
    <ul class="divide-y divide-ink/10" aria-label="Chosen {{ $noun }}s">
        @foreach($rows as $i => $row)
            {{-- a row is always whole here, whatever put it in the form --}}
            @php($row = [...\App\Livewire\Host\Trips\Create::BLANK_SPOT, ...$row])
            @php($where = $this->spotAddress($row, $philippine))
            <li class="py-4 first:pt-0" wire:key="{{ $kind }}-{{ $i }}-{{ md5($row['label'].'|'.$row['municipality_id']) }}" dusk="{{ $dusk }}-{{ $i }}">
                <div class="flex items-start gap-3">
                    <svg viewBox="0 0 24 24" class="mt-0.5 h-5 w-5 shrink-0 text-terra" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><path d="M12 21s7-6.4 7-11a7 7 0 1 0-14 0c0 4.6 7 11 7 11z"/><circle cx="12" cy="10" r="2.4"/></svg>
                    <div class="min-w-0 flex-1">
                        <p class="font-semibold leading-snug">{{ $row['label'] }}</p>
                        @if($where !== '')<p class="text-sm text-ink/65">{{ $where }}</p>@endif
                        @if(filled($row['note']))<p class="text-sm text-ink/65">{{ $row['note'] }}</p>@endif
                        @if(filled($row['lat']) && filled($row['lng']))<p class="text-xs font-semibold text-moss">Pinned on the map</p>@endif
                    </div>
                    <button type="button" wire:click="removeSpot('{{ $kind }}', {{ $i }})" dusk="{{ $dusk }}-{{ $i }}-remove" aria-label="Remove {{ $row['label'] }}"
                            class="-mr-2 -mt-1 grid h-11 w-11 shrink-0 place-items-center rounded-lg text-ink/65 hover:bg-ink/5 hover:text-terra focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss/60">
                        <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
                    </button>
                </div>

                <label class="mt-3 block pl-8">
                    <span class="field-label">{{ $timeLabel }}</span>
                    {{-- Choosing or removing a point makes the server change this whole list, and Livewire swaps a list it changes. A time typed
                         in the meantime would go with the old one, so the boxes wait for the answer; what was typed before it is sent with it. --}}
                    <input wire:model="{{ $prop }}.{{ $i }}.time" type="time" dusk="{{ $dusk }}-{{ $i }}-time" class="field w-40 disabled:opacity-60"
                           wire:loading.attr="disabled" wire:target="addSpot,removeSpot,pointSaved">
                    @error($prop.'.'.$i.'.time')<p class="mt-1 text-xs text-terra">{{ $message }}</p>@enderror
                </label>

                {{-- A point saved before towns were asked for has none. It is picked here, for this trip; the saved point is as it was. --}}
                @if($philippine && blank($row['municipality_id']))
                    <div class="mt-4 pl-8">
                        <p class="mb-2 text-sm text-ink/70">This point has no town saved. Pick it for this trip.</p>
                        <x-location-picker province-path="{{ $prop }}.{{ $i }}.province" municipality-path="{{ $prop }}.{{ $i }}.municipality_id"
                                           :province="$row['province'] ?? ''" :municipality="$row['municipality_id'] ?? ''" :towns="$towns[$row['province'] ?? ''] ?? []" dusk="{{ $dusk }}-{{ $i }}" />
                    </div>
                @endif
            </li>
        @endforeach
    </ul>
@endif

{{-- The search. The host types to narrow their saved points, or to name a new one. --}}
<div x-data="spotSearch({ kind: '{{ $kind }}' })" x-on:click.outside="hide()" @class(['mt-4' => $rows !== []])>
    <label for="{{ $id }}" class="field-label">Add a {{ $noun }}</label>
    <input id="{{ $id }}" type="text" dusk="{{ $id }}" autocomplete="off" role="combobox"
           x-model="query" x-on:focus="show()" x-on:input="typed()"
           x-on:keydown.arrow-down.prevent="move(1)" x-on:keydown.arrow-up.prevent="move(-1)"
           x-on:keydown.enter.prevent="enter()" x-on:keydown.escape="escape($event)"
           aria-autocomplete="list" aria-controls="{{ $id }}-list" x-bind:aria-expanded="open ? 'true' : 'false'" x-bind:aria-activedescendant="active"
           placeholder="{{ $choices === [] ? 'Type a name to add one' : 'Search, or type a new name' }}"
           class="field">
    <p class="sr-only" aria-live="polite" x-text="open ? status() : ''"></p>

    <ul id="{{ $id }}-list" role="listbox" aria-label="Saved {{ $noun }}s" x-ref="list" x-show="open" x-cloak
        class="mt-2 max-h-72 overflow-y-auto rounded-xl border border-ink/12 bg-white p-1">
        @foreach($choices as $c)
            <li id="{{ $kind }}-option-{{ $c['id'] }}" role="option" data-id="{{ $c['id'] }}" dusk="{{ $kind }}-point-{{ $c['id'] }}"
                data-text="{{ \Illuminate\Support\Str::lower($c['label'].' '.$c['where']) }}"
                x-show="fits($el)" x-on:mousedown.prevent x-on:click="choose($el)" x-on:mousemove="active = $el.id"
                x-bind:aria-selected="active === $el.id ? 'true' : 'false'" x-bind:class="active === $el.id ? 'bg-moss/10' : ''"
                class="flex min-h-[44px] cursor-pointer items-start gap-3 rounded-lg px-3 py-2.5">
                <svg viewBox="0 0 24 24" class="mt-0.5 h-5 w-5 shrink-0 text-terra" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><path d="M12 21s7-6.4 7-11a7 7 0 1 0-14 0c0 4.6 7 11 7 11z"/><circle cx="12" cy="10" r="2.4"/></svg>
                <span class="min-w-0">
                    <span class="block font-semibold leading-snug">{{ $c['label'] }}</span>
                    @if($c['where'])<span class="block truncate text-sm text-ink/65">{{ $c['where'] }}</span>@endif
                </span>
            </li>
        @endforeach

        <li id="{{ $kind }}-option-new" role="option" data-new dusk="{{ $kind }}-new"
            x-on:mousedown.prevent x-on:click="choose($el)" x-on:mousemove="active = $el.id"
            x-bind:aria-selected="active === $el.id ? 'true' : 'false'" x-bind:class="active === $el.id ? 'bg-moss/10' : ''"
            @class(['flex min-h-[44px] cursor-pointer items-center gap-3 rounded-lg px-3 py-2.5', 'mt-1 border-t border-ink/10 pt-3' => $choices !== []])>
            <span class="grid h-5 w-5 shrink-0 place-items-center text-moss">
                <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
            </span>
            <span class="min-w-0 font-semibold text-pine"
                  x-text="query.trim() ? 'Add “' + query.trim() + '” as a new {{ $noun }}' : 'Add a new {{ $noun }}'">Add a new {{ $noun }}</span>
        </li>
    </ul>

    <livewire:host.point-dialog :kind="$kind" :philippine="$philippine" :key="'point-'.$kind" />
</div>
