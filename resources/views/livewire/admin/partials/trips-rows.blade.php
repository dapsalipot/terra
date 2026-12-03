{{-- Every trip: what it is, whose it is, and the one thing staff do to it. --}}
@foreach($rows as $t)
    @php
        $currency = $t->host?->hostProfile?->currency ?? 'PHP';
        $starts = $t->departure?->starts_at?->timezone('Asia/Manila')->format('j M Y');
    @endphp
    <x-admin.row wire:key="admin-trip-{{ $t->id }}" dusk="admin-trip-{{ $t->id }}">
        <x-slot:lead>
            <img src="{{ $t->cover_url }}" alt="" width="56" height="56" loading="lazy" decoding="async" class="h-14 w-14 rounded-xl bg-sand object-cover">
        </x-slot:lead>

        <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1">
            {{-- Only a live trip has a public page to open; a taken-down one would be a 404. --}}
            @if($t->status === 'published')
                <a href="{{ route('trips.show', $t) }}" class="font-semibold underline-offset-4 hover:underline">{{ $t->title }}</a>
            @else
                <span class="font-semibold">{{ $t->title }}</span>
            @endif
            <x-badge :tone="$t->status === 'published' ? 'moss' : ($t->status === 'archived' ? 'terra' : 'ink')" :dot="$t->status === 'archived'">
                {{ match ($t->status) { 'published' => 'Live', 'archived' => 'Taken down', default => ucfirst($t->status) } }}
            </x-badge>
        </div>
        <p class="mt-0.5 text-sm text-ink/65">
            @if($t->host)
                by <a href="{{ route('admin.dashboard', ['tab' => 'hosts', 'q' => $t->host->email]) }}" wire:navigate class="underline-offset-4 hover:text-ink hover:underline">{{ $t->host->name }}</a>
            @endif
            @if($t->place) · {{ $t->place->name }} @endif
        </p>
        <p class="text-sm text-ink/65">{{ $currency }} {{ number_format($t->price) }}@if($starts) · {{ $starts }}@endif</p>

        <x-slot:actions>
            @if($t->status === 'published')
                <x-confirm-action
                    action="unpublish({{ $t->id }})"
                    title="Take this trip out of discovery?"
                    body="{{ $t->title }} stops appearing anywhere public. Existing bookings and their pages are untouched, and you can put it back."
                    confirm-label="Yes, unpublish"
                    cancel-label="Leave it"
                    tone="terra" icon="warning"
                    dusk="unpublish-{{ $t->id }}"
                    class="con-btn con-btn-danger">Unpublish</x-confirm-action>
            @elseif($t->status === 'archived')
                <button type="button" wire:click="republish({{ $t->id }})" dusk="republish-{{ $t->id }}" class="con-btn">Republish</button>
            @endif
        </x-slot:actions>
    </x-admin.row>
@endforeach
