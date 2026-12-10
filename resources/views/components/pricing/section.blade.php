@props([
    // The number in the badge: the order the parts are worked through.
    'n',
    'title',
    // One quiet line saying what the part is for.
    'sub' => null,
    // Shows an "Optional" tag, for a part that can be skipped.
    'optional' => false,
    // A Glossary slug: a "?" beside the title that says in a few words what the part's own word means (see x-hint).
    'hint' => null,
])

{{--
    One part of the pricing page: a white card on the grey, with its title, a quiet line about it and a number.

    The number is not decoration: the parts are a real order (the price, how it is paid, when it falls due, what an early booker pays),
    and each one only makes sense once the one before it is set. A part that can be skipped says so in its header, so a host does not
    read four parts as four things they must fill in.
--}}
@php($id = 'pricing-'.\Illuminate\Support\Str::slug($title))
<section {{ $attributes->class('rounded-2xl bg-white p-4 shadow-[0_1px_2px_rgba(16,24,40,.05)] ring-1 ring-ink/[.07] sm:p-6') }} aria-labelledby="{{ $id }}">
    <header class="flex items-start gap-3.5">
        <span class="mt-px grid h-7 w-7 shrink-0 place-items-center rounded-full bg-pine text-[13px] font-semibold text-cream" aria-hidden="true">{{ $n }}</span>
        <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1">
                <h2 id="{{ $id }}" class="text-lg font-semibold leading-7 tracking-tight">{{ $title }}</h2>
                @if($optional)
                    <span class="rounded-full bg-fog px-2.5 py-0.5 text-xs font-semibold text-ink/70">Optional</span>
                @endif
                @if($hint)
                    <x-hint :term="$hint" />
                @endif
            </div>
            @if($sub)
                <p class="mt-0.5 max-w-2xl text-sm leading-5 text-ink-soft">{{ $sub }}</p>
            @endif
        </div>
    </header>

    {{-- From a tablet up the body lines up with the title, not the badge. On a phone it takes the card's whole width. --}}
    <div class="mt-5 sm:pl-[2.625rem]">{{ $slot }}</div>
</section>
