@props(['kind'])

{{-- A painted landscape (sunrise, sea or falls) standing in for a trip's photo: the tour adds no pictures. --}}
<span {{ $attributes->class(['tour-show-art', $kind]) }}><i class="sun"></i><i class="r1"></i><i class="r2"></i></span>
