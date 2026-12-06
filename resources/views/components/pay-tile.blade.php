@props([
    // What the host called the method: "GCash", "BPI Savings". Matched to a known provider's colour, else a neutral tile.
    'label' => '',
])

{{--
    The mark of a payment method, in its provider's own colour.

    A wordmark tile rather than the official logo (see PaymentBrands), the one thing a joiner is about to open on their
    phone. Size comes from the caller's classes, so the same tile is a 40px row mark on a roster and a 28px one in a statement.
--}}
@php($brand = \App\Support\PaymentBrands::resolve($label))
<span {{ $attributes->class('grid place-items-center w-10 h-10 rounded-lg shrink-0 text-[13px] font-bold tracking-tight') }}
      style="background: {{ $brand['color'] }}; color: {{ $brand['fg'] }};" aria-hidden="true">{{ $brand['mark'] }}</span>
