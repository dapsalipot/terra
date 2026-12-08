{{-- A free host's place count in the wizard, with a warning as soon as this trip would take them past it. --}}
@if($limit = $this->placeLimit)
    @php($free = \App\Support\HostPlaceLimit::free())
    {{-- Plain words while it is only a count; a tinted box only once it is a warning. --}}
    <div dusk="place-limit" class="mt-4 {{ $limit['over'] ? 'rounded-2xl border border-terra/40 bg-terra/5 px-5 py-4' : '' }}">
        <p class="text-sm {{ $limit['over'] ? 'font-semibold' : 'text-ink/65' }}">{{ $limit['used'] > $free ? "{$limit['used']} places in use. Free includes {$free}." : "{$limit['used']} of {$free} places used" }}</p>

        @if($limit['over'])
            <p class="mt-1 text-sm text-ink/70">This would take you to {{ $limit['wouldBe'] }} places. Free includes {{ $free }}.</p>
            <p class="text-sm text-ink/70">Premium lets you post trips to any number of places.</p>
            <div class="mt-3">
                <livewire:premium.go-button :key="'go-premium-'.$step" />
            </div>
        @endif
    </div>
@endif
