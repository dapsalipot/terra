@props([
    'user',
    'size' => 'md',   // sm: a line in a short list · md: a row
])

@php($box = $size === 'sm' ? 'h-9 w-9 text-xs' : 'h-12 w-12 text-sm')

{{-- Their photo when they have one, else their initials, as everywhere else in the app. --}}
@if($user->avatar_url)
    <img src="{{ $user->avatar_url }}" alt="" width="48" height="48" loading="lazy" decoding="async" class="{{ $box }} shrink-0 rounded-full bg-sand object-cover">
@else
    <span class="{{ $box }} grid shrink-0 place-items-center rounded-full bg-moss/15 font-semibold text-pine" aria-hidden="true">{{ $user->initials }}</span>
@endif
