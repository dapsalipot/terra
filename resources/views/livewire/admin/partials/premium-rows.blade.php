{{-- Who asked for Premium or has it. Staff switch it on after arranging it by email, with an end date if there is one. --}}
@forelse($premiumAccounts as $account)
    @php($on = $account->isPremium())
    <tr class="border-t border-ink/8 first:border-t-0" dusk="admin-premium-{{ $account->id }}" wire:key="admin-premium-{{ $account->id }}">
        <th scope="row" class="px-4 py-3.5 text-left align-top font-normal">
            <span class="font-semibold">{{ $account->name }}</span>
            <span class="mt-0.5 block text-xs text-ink/65">{{ $account->email }} · {{ $account->isHost() ? 'Host' : 'Joiner' }}</span>
            <span class="block text-xs text-ink/65">{{ $account->premium_asked_at ? 'Asked '.$account->premium_asked_at->timezone('Asia/Manila')->format('j M Y') : 'Never asked' }}</span>
        </th>
        <td class="whitespace-nowrap px-4 py-3.5 align-top">
            @if($on)
                <x-badge tone="moss">{{ $account->premium_until ? 'On until '.$account->premium_until->format('j M Y') : 'On' }}</x-badge>
            @elseif($account->premium_since)
                <x-badge tone="amber" dot>Ended {{ $account->premium_until?->format('j M Y') }}</x-badge>
            @else
                <x-badge tone="ink">Off</x-badge>
            @endif
        </td>
        <td class="px-4 py-3.5 align-top">
            <div class="flex flex-wrap items-end justify-end gap-2">
                <label class="flex flex-col text-xs text-ink/65">Ends after (optional)
                    <input type="date" wire:model="premiumUntil.{{ $account->id }}" min="{{ \App\Support\Premium::today() }}"
                           class="mt-1 min-h-[36px] rounded-lg border border-ink/15 bg-surface px-2 py-1 text-[13px] text-ink">
                </label>
                <button type="button" wire:click="premiumOn({{ $account->id }})" dusk="premium-on-{{ $account->id }}"
                        class="min-h-[36px] rounded-lg bg-pine px-3 text-[13px] font-semibold text-cream transition-colors hover:bg-pine/90">Turn on</button>
                @if($on)
                    <button type="button" wire:click="premiumOff({{ $account->id }})" dusk="premium-off-{{ $account->id }}"
                            class="min-h-[36px] rounded-lg border border-ink/15 px-3 text-[13px] font-semibold transition-colors hover:border-ink/35">Turn off</button>
                @endif
            </div>
            @error("premiumUntil.{$account->id}")<p class="mt-1 text-right text-sm text-terra" role="alert">{{ $message }}</p>@enderror
        </td>
    </tr>
@empty
    <tr><td class="px-4 py-10 text-center text-ink/65">{{ trim($search) === '' ? 'No one has asked for Premium yet. Search to find any account.' : 'No account matches that.' }}</td></tr>
@endforelse
