@props([
    // key => caption.
    'options',
    // The key that is on now, as a string.
    'value',
    // The Livewire property the pick is written to.
    'set',
    // Dusk hooks are `{dusk}-{key}`.
    'dusk' => null,
    // What the group is called to a screen reader.
    'label' => '',
])

{{--
    A few choices, one of them on: a grey track with the chosen one lifted out of it, white and outlined in pine.

    Always two across, so four options are a tidy 2 by 2 whatever width the card has. The form column is narrow beside the console's
    sidebar, and "After I confirm" does not fit four across until the screen is far wider than most hosts have. Each is 44px tall to tap.
--}}
<div role="group" aria-label="{{ $label }}" {{ $attributes->class('grid grid-cols-2 gap-1 rounded-2xl bg-fog p-1') }}>
    @foreach($options as $key => $caption)
        @php($on = $value === (string) $key)
        <button type="button" wire:click="$set('{{ $set }}', '{{ $key }}')" aria-pressed="{{ $on ? 'true' : 'false' }}"
                @if($dusk) dusk="{{ $dusk }}-{{ $key }}" @endif
                class="min-h-[44px] rounded-xl px-3 text-sm font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss/60
                       {{ $on ? 'bg-white text-ink shadow-sm ring-2 ring-pine' : 'text-ink/75 hover:bg-white/70' }}">{{ $caption }}</button>
    @endforeach
</div>
