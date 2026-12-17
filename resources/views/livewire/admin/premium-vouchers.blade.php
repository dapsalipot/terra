{{-- Voucher links: a few months of Premium each, for one account each. Give them out in chat; opening one claims nothing, the person taps to claim. --}}
<div class="mb-6" dusk="vouchers">
    <x-card title="Voucher links" :sub="'Each link gives one host or joiner account '.\App\Models\PremiumVoucher::MONTHS.' months of free Premium, once. Paste one into a chat; the person signs up or in and taps Claim.'">
        <form wire:submit="generate" class="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-end">
            <label class="block text-sm font-semibold text-ink/70">How many
                <input type="number" min="1" max="50" wire:model="count" dusk="voucher-count" class="field mt-1.5 font-normal text-ink sm:w-28">
            </label>
            <label class="block text-sm font-semibold text-ink/70">Note <span class="font-normal">(optional, for you)</span>
                <input type="text" maxlength="80" wire:model="label" dusk="voucher-label" placeholder="Who or where these go" class="field mt-1.5 font-normal text-ink sm:w-64">
            </label>
            <button type="submit" dusk="voucher-generate" class="con-btn con-btn-primary">Make links</button>
            @if($unusedLinks)
                <button type="button" dusk="voucher-copy-all" class="con-btn"
                        x-data="{ done: false }" x-on:click="navigator.clipboard.writeText(@js(implode("\n", $unusedLinks))); done = true; setTimeout(() => done = false, 1500)"
                        x-text="done ? 'Copied' : 'Copy all unused ({{ count($unusedLinks) }})'"></button>
            @endif
        </form>
        @error('count')<p class="mt-2 text-sm text-terra-deep" role="alert">Pick a number from 1 to 50.</p>@enderror

        @if($vouchers->isNotEmpty())
            <ul class="mt-5 divide-y divide-ink/10 text-sm">
                @foreach($vouchers as $voucher)
                    <li wire:key="voucher-{{ $voucher->id }}" class="flex flex-wrap items-center gap-x-3 gap-y-2 py-2.5" dusk="voucher-{{ $voucher->id }}">
                        @if($voucher->isClaimed())
                            <x-badge tone="moss">Claimed</x-badge>
                            <span class="min-w-0 flex-1 break-all text-ink/70">{{ $voucher->redeemer?->name ?? 'A deleted account' }}@if($voucher->redeemer) · {{ $voucher->redeemer->email }}@endif · {{ $voucher->redeemed_at->timezone('Asia/Manila')->format('j M Y') }}@if($voucher->label) · {{ $voucher->label }}@endif</span>
                        @else
                            <x-badge tone="amber" dot>Unused</x-badge>
                            <span class="min-w-0 flex-1 break-all text-ink/70">{{ $voucher->label ?: 'No note' }}</span>
                            <button type="button" class="con-btn" x-data="{ done: false }"
                                    x-on:click="navigator.clipboard.writeText(@js($voucher->url())); done = true; setTimeout(() => done = false, 1500)"
                                    x-text="done ? 'Copied' : 'Copy link'"></button>
                            <button type="button" wire:click="revoke({{ $voucher->id }})" wire:confirm="Take this link back? It will stop working." class="con-btn">Take back</button>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </x-card>
</div>
