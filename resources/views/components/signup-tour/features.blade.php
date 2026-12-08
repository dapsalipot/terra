@props(['step', 'listClass' => 'space-y-1.5'])

{{-- A step's features, and for a Premium part, what is free. The words take the colour of the tour around them. --}}
<div {{ $attributes }}>
    <ul class="{{ $listClass }}" data-tour-features>
        @foreach($step['features'] as $feature)
            <li class="flex gap-2"><x-icon.check class="mt-0.5 h-4 w-4 shrink-0" />{{ $feature }}</li>
        @endforeach
    </ul>
    @isset($step['premium'])
        <p class="mt-3" data-tour-premium><span class="mr-1 inline-block rounded-full bg-terra px-2 py-0.5 text-[11px] font-bold uppercase leading-tight tracking-wide text-cream">Premium</span> {{ str_replace(':places', \App\Support\HostPlaceLimit::free(), $step['premium']) }}</p>
    @endisset
</div>
