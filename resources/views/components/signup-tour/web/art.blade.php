@props(['kind'])

{{-- A painted landscape (sunrise, sea or falls) standing in for a trip's photo: the tour adds no pictures. --}}
<div {{ $attributes->class(['tour-web-art', $kind]) }}><span class="sun"></span><span class="r1"></span><span class="r2"></span></div>
