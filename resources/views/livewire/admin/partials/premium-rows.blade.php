{{-- Who asked for Premium or has it. Staff switch it on after arranging it by email, with an end date if there is one. --}}
@foreach($rows as $account)
    @php($on = $account->isPremium())
    <x-admin.row wire:key="admin-premium-{{ $account->id }}" dusk="admin-premium-{{ $account->id }}">
        <x-slot:lead><x-admin.avatar :user="$account" /></x-slot:lead>

        <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1">
            <span class="font-semibold">{{ $account->name }}</span>
            @if($on)
                <x-badge tone="moss">{{ $account->premium_until ? 'On until '.$account->premium_until->format('j M Y') : 'On' }}</x-badge>
            @elseif($account->premium_since)
                <x-badge tone="amber" dot>Ended {{ $account->premium_until?->format('j M Y') }}</x-badge>
            @elseif($account->premium_asked_at)
                {{-- Asked and not switched on: the one state that is waiting for staff. --}}
                <x-badge tone="amber" dot>Waiting</x-badge>
            @else
                <x-badge tone="ink">Off</x-badge>
            @endif
        </div>
        <p class="mt-0.5 break-all text-sm text-ink/65">{{ $account->email }} · {{ $account->isHost() ? 'Host' : 'Joiner' }}</p>
        <p class="text-sm text-ink/65">{{ $account->premium_asked_at ? 'Asked '.$account->premium_asked_at->timezone('Asia/Manila')->format('j M Y') : 'Never asked' }}</p>

        <x-slot:below>
            <div class="flex flex-col gap-3 border-t border-ink/10 pt-4 sm:flex-row sm:flex-wrap sm:items-end">
                <label class="block text-sm font-semibold text-ink/70">Ends after <span class="font-normal">(optional)</span>
                    <input type="date" wire:model="premiumUntil.{{ $account->id }}" min="{{ \App\Support\Premium::today() }}"
                           class="field mt-1.5 font-normal text-ink sm:w-auto">
                </label>
                <button type="button" wire:click="premiumOn({{ $account->id }})" dusk="premium-on-{{ $account->id }}" class="con-btn con-btn-primary">Turn on</button>
                @if($on)
                    <button type="button" wire:click="premiumOff({{ $account->id }})" dusk="premium-off-{{ $account->id }}" class="con-btn">Turn off</button>
                @endif
            </div>
            @error("premiumUntil.{$account->id}")<p class="mt-2 text-sm text-terra-deep" role="alert">{{ $message }}</p>@enderror
        </x-slot:below>
    </x-admin.row>
@endforeach
