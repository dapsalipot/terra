@props([
    'title',
    // A link in the corner for the full list behind this section: [label, href].
    'more' => null,
    'sub' => null,
    'subClass' => '',
])

{{--
    A part of a host page: a card with its title, a muted line and what it holds (see x-card).

    It was a heading and a hairline with no surface, because the console had boxes inside boxes and everything weighed the same. The
    answer was one surface per part and nothing boxed inside it, so a section is now that card, and it goes white while a field in it
    has focus, which is how a long form shows the part you are in.
--}}
<x-card :title="$title" :sub="$sub" :sub-class="$subClass" :more="$more" lift {{ $attributes->class('mt-5 first:mt-0') }}>{{ $slot }}</x-card>
