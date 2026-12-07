@props([
    // The Livewire property it writes, as a path: `fullDueDays`, `priceTiers.0.until_days`.
    'model',
    // What it holds now, only to tell a blank from a number.
    'value' => '',
    'min' => 0,
    'max' => 365,
    // What one step is, in the plural: the buttons say "One day less".
    'unit' => 'days',
    // Where it starts when it is blank and a plus is tapped.
    'start' => 1,
    'dusk' => null,
    // What the number is, to a screen reader.
    'label' => '',
])

{{--
    A whole number with a minus and a plus beside it. Typed or tapped, it is the same property.

    The buttons write through Alpine's $wire and read the number as it stands in the browser, so a host who taps four times quickly gets
    four steps and not one: a server round trip per tap would have each answer start from the number as it was before the others.
--}}
@php($one = str($unit)->singular())
<div {{ $attributes->class('inline-flex items-center rounded-xl bg-white ring-1 ring-ink/15 focus-within:ring-2 focus-within:ring-moss') }}>
    <button type="button"
            x-on:click="$wire.$set('{{ $model }}', String(Math.max({{ $min }}, (parseInt($wire.$get('{{ $model }}'), 10) || {{ $start }}) - 1)))"
            aria-label="One {{ $one }} less"
            class="grid h-11 w-11 shrink-0 place-items-center rounded-l-xl text-ink/75 hover:bg-fog focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss/60">
        <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M5 12h14"/></svg>
    </button>

    <input wire:model.live="{{ $model }}" type="text" inputmode="numeric" aria-label="{{ $label ?: ucfirst($unit) }}"
           @if($dusk) dusk="{{ $dusk }}" @endif
           class="h-11 w-14 border-0 bg-transparent p-0 text-center text-base font-semibold tabular-nums focus:ring-0">

    <button type="button"
            x-on:click="$wire.$set('{{ $model }}', String(Math.min({{ $max }}, (parseInt($wire.$get('{{ $model }}'), 10) || {{ $start - 1 }}) + 1)))"
            aria-label="One {{ $one }} more"
            class="grid h-11 w-11 shrink-0 place-items-center rounded-r-xl text-ink/75 hover:bg-fog focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss/60">
        <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
    </button>
</div>
