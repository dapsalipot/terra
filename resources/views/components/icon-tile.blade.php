@props(['icon'])
{{-- The mark beside a title: one of x-icon.*, on a soft moss square. It says "this is a heading", so it is used for nothing else. --}}
<span {{ $attributes->class('grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-moss/12 text-pine') }} aria-hidden="true">
    <x-dynamic-component :component="'icon.'.$icon" class="h-[22px] w-[22px]" />
</span>
