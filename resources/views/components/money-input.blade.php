{{-- `label` is nullable: inside a card already titled "Price", repeating it is noise. --}}
@props(['currency' => 'PHP', 'suffix' => 'per person', 'label' => null])

{{--
    The price, set large. It is the one figure on the pricing page a joiner reads first, so it is the one a host types biggest: the
    currency and "per person" sit small on the baseline either side of it. One field, no chrome inside it.
--}}
<div>
    @if($label)
        <span class="block text-sm font-semibold text-ink/70 mb-1.5">{{ $label }}</span>
    @endif
    <div class="flex items-baseline gap-3 rounded-2xl bg-white px-5 py-4 ring-1 ring-ink/15 transition-shadow focus-within:ring-2 focus-within:ring-moss">
        <span class="text-xl font-semibold text-ink/70">{{ $currency }}</span>
        <input {{ $attributes->merge(['class' => 'min-w-0 flex-1 border-0 bg-transparent p-0 text-4xl sm:text-5xl font-semibold leading-tight tracking-tight tabular-nums placeholder:text-ink/50 focus:ring-0']) }}
               type="text" inputmode="decimal" aria-label="Price {{ $suffix }} in {{ $currency }}" placeholder="2,000">
        <span class="whitespace-nowrap text-sm text-ink-soft">{{ $suffix }}</span>
    </div>
</div>
