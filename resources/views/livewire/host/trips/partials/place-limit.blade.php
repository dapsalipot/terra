{{-- A free host's place count in the wizard, with a warning as soon as this trip would take them past it. --}}
@if($limit = $this->placeLimit)
    @php($free = \App\Support\HostPlaceLimit::FREE)
    <div dusk="place-limit" class="mt-4 rounded-2xl border px-5 py-4 {{ $limit['over'] ? 'border-terra/40 bg-terra/5' : 'border-ink/12 bg-surface' }}">
        <p class="text-sm font-semibold">{{ $limit['used'] > $free ? "{$limit['used']} places in use. Free includes {$free}." : "{$limit['used']} of {$free} places used" }}</p>

        @if($limit['over'])
            <p class="mt-1 text-sm text-ink/70">This would take you to {{ $limit['wouldBe'] }} places. Free includes {{ $free }}.</p>
            <p class="text-sm text-ink/70">Premium lets you post trips to any number of places.</p>
            <div class="mt-3">
                <livewire:premium.go-button :key="'go-premium-'.$step" />
            </div>
        @endif
    </div>
@endif
