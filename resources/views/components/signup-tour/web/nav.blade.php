@props(['on' => null])

{{-- The site's top menu as a signed-in joiner sees it (layouts/site). Only Explore or Hosts is ever marked as the page
     they are on. --}}
<div class="tour-web-nav">
    <span class="tour-web-logo font-brand">joinr<i>.ph</i></span>
    @foreach(['Explore', 'Hosts'] as $item)
        <span @class(['is-on' => $item === $on])>{{ $item }}</span>
    @endforeach
    <span class="tour-web-account">Your trips</span>
    <span>Log out</span>
</div>
