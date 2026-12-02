{{-- Everyone who runs trips: who they are, how much they run, and whether they still can. --}}
@foreach($rows as $h)
    <x-admin.row wire:key="admin-host-{{ $h->id }}" dusk="admin-host-{{ $h->id }}">
        <x-slot:lead><x-admin.avatar :user="$h" /></x-slot:lead>

        <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1">
            @if($h->handle)
                <a href="{{ route('hosts.show', $h) }}" class="font-semibold underline-offset-4 hover:underline">{{ $h->name }}</a>
            @else
                <span class="font-semibold">{{ $h->name }}</span>
            @endif
            @if($h->isSuspended())
                <x-badge tone="terra" dot>Suspended</x-badge>
            @else
                <x-badge tone="moss">Active</x-badge>
            @endif
        </div>
        <p class="mt-0.5 break-all text-sm text-ink/65">{{ $h->email }}</p>
        <p class="text-sm text-ink/65">
            Joined {{ $h->created_at->timezone('Asia/Manila')->format('j M Y') }}
            @if($h->isSuspended()) · Suspended {{ $h->suspended_at->timezone('Asia/Manila')->format('j M Y') }} @endif
        </p>

        <x-slot:actions>
            <a href="{{ route('admin.dashboard', ['tab' => 'trips', 'host' => $h->id]) }}" wire:navigate class="con-btn" dusk="host-trips-{{ $h->id }}">
                {{ $h->trips_count }} {{ \Illuminate\Support\Str::plural('trip', $h->trips_count) }}@if($h->trips_count) · {{ $h->live_trips_count }} live @endif
            </a>
            @if($h->isSuspended())
                <button type="button" wire:click="unsuspend({{ $h->id }})" dusk="unsuspend-{{ $h->id }}" class="con-btn">Lift suspension</button>
            @else
                <x-confirm-action
                    action="suspend({{ $h->id }})"
                    title="Suspend {{ $h->name }}?"
                    body="Their trips stop appearing publicly. Bookings already made stay reachable for the joiners on them — suspension is not deletion."
                    confirm-label="Yes, suspend"
                    cancel-label="Not yet"
                    tone="terra" icon="warning"
                    dusk="suspend-{{ $h->id }}"
                    class="con-btn con-btn-danger">Suspend</x-confirm-action>
            @endif
        </x-slot:actions>
    </x-admin.row>
@endforeach
