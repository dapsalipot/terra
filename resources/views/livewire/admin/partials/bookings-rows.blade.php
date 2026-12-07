{{-- Every booking: who it is for, what it is on, and the one thing staff do to a live one. --}}
@foreach($rows as $r)
    @php
        $trip = $r->departure?->trip;
        $currency = $trip?->host?->hostProfile?->currency ?? 'PHP';
        $money = $r->money();
        $date = $r->departure?->starts_at?->timezone('Asia/Manila')->format('j M Y');
    @endphp
    <x-admin.row wire:key="admin-booking-{{ $r->id }}" dusk="admin-booking-{{ $r->id }}">
        <x-slot:lead>
            <img src="{{ $trip?->cover_url }}" alt="" width="56" height="56" loading="lazy" decoding="async" class="h-14 w-14 rounded-xl bg-sand object-cover">
        </x-slot:lead>

        <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1">
            <span class="font-semibold">{{ $r->displayName() }}</span>
            <x-badge :tone="$r->status === 'confirmed' ? 'moss' : ($r->status === 'cancelled' ? 'terra' : 'ink')" :dot="$r->status === 'cancelled'">
                {{ match ($r->status) { 'awaiting_payment' => 'Awaiting payment', 'payment_submitted' => 'Receipt sent', default => ucfirst($r->status) } }}
            </x-badge>
        </div>
        <p class="mt-0.5 text-sm text-ink/65">
            {{ $trip?->title ?? 'A trip that is gone' }}@if($trip?->host) · by {{ $trip->host->name }}@endif
        </p>
        <p class="text-sm text-ink/65">
            {{ $date }} · {{ $r->seatsLabel() }}
            @if($r->isMovable()) · {{ $currency }} {{ number_format($money['paid']) }} of {{ number_format($money['total']) }} paid @endif
        </p>

        @if($r->isMovable())
            <x-slot:actions>
                <button type="button" wire:click="moveBooking({{ $r->id }})" dusk="move-booking-{{ $r->id }}" class="con-btn">Move to another date</button>
            </x-slot:actions>
        @endif
    </x-admin.row>
@endforeach
