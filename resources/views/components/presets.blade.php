@props([
    // value => caption. The value is what a tap writes.
    'options',
    // What the property holds now, as a string.
    'current' => '',
    // The Livewire property a tap writes to.
    'set',
    // Dusk hooks are `{dusk}-{value}`.
    'dusk' => null,
    'label' => '',
])

{{--
    Quick picks beside a number: the figures people actually choose, so most never type one. The one that matches is on.

    On a phone the picks share one row, as many columns as there are picks, because four chips that each size to their words do not fit
    a card's width and the fourth lands alone on a second row. From a tablet up they size to their words and wrap. 44px tall to tap.
--}}
<div role="group" aria-label="{{ $label }}" {{ $attributes->class('grid w-full gap-1.5 sm:flex sm:w-auto sm:flex-wrap sm:gap-2') }}
     style="grid-template-columns: repeat({{ count($options) }}, minmax(0, 1fr))">
    @foreach($options as $value => $caption)
        @php($on = (string) $current === (string) $value)
        <button type="button" wire:click="$set('{{ $set }}', '{{ $value }}')" aria-pressed="{{ $on ? 'true' : 'false' }}"
                @if($dusk) dusk="{{ $dusk }}-{{ $value }}" @endif
                class="min-h-[44px] whitespace-nowrap rounded-xl px-1 text-sm font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss/60 sm:px-4
                       {{ $on ? 'bg-pine text-cream' : 'bg-white text-ink ring-1 ring-ink/15 hover:ring-ink/35' }}">{{ $caption }}</button>
    @endforeach
</div>
