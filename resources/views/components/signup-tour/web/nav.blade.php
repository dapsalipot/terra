@props(['on' => null, 'initials' => 'MR'])

{{-- The site's top menu as a signed-in joiner sees it, with the page they are on underlined. --}}
<div class="tour-web-nav">
    <span class="tour-web-logo font-brand">joinr<i>.ph</i></span>
    @foreach(['Explore', 'Hosts', 'Your trips'] as $item)
        <span @class(['is-on' => $item === $on])>{{ $item }}</span>
    @endforeach
    <span class="tour-web-avatar">{{ $initials }}</span>
</div>
