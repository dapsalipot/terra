<div>
    <x-page-header title="Verify" :crumbs="[['Overview', route('admin.dashboard')]]" quiet>
        Hosts who sent an ID. Approve when the selfie is the person on the ID and every account name is theirs. Accounts that are off count too.
    </x-page-header>

    @error('check')<p class="mb-4 rounded-xl border border-terra/30 bg-terra/5 px-4 py-3 text-sm text-terra-deep" role="alert">{{ $message }}</p>@enderror

    @forelse($checks as $check)
        @php($methods = $check->user->hostProfile?->payment_methods ?? [])
        <div class="card mb-4 p-5" wire:key="check-{{ $check->id }}" dusk="check-{{ $check->id }}">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h2 class="text-base font-semibold">{{ $check->user->name }}</h2>
                <p class="text-sm text-ink/65">{{ \App\Models\HostVerification::ID_TYPES[$check->id_type] ?? $check->id_type }} · sent {{ $check->created_at->diffForHumans() }} · {{ $check->user->email }}</p>
            </div>

            <div class="mt-4 grid gap-3 sm:grid-cols-2">
                @foreach(['id' => 'ID', 'selfie' => 'Selfie with the ID'] as $photo => $label)
                    <a href="{{ route('admin.host-check.photo', [$check, $photo]) }}" target="_blank" rel="noopener" class="block">
                        <img src="{{ route('admin.host-check.photo', [$check, $photo]) }}" alt="{{ $label }} from {{ $check->user->name }}" loading="lazy"
                             class="h-64 w-full rounded-xl border border-ink/10 bg-surface object-contain">
                        <span class="mt-1 block text-sm font-semibold">{{ $label }} <span class="sr-only">(opens full size)</span></span>
                    </a>
                @endforeach
            </div>

            <ul class="mt-4 divide-y divide-ink/10 rounded-xl border border-ink/10 bg-surface">
                @foreach($methods as $m)
                    <li class="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3 text-sm">
                        <span class="font-semibold">{{ $m['label'] ?? '' }}</span>
                        <span class="font-mono tabular-nums">{{ $m['detail'] ?? '' }}</span>
                        <span>Name: <b>{{ $m['name'] ?? '—' }}</b></span>
                        @unless(\App\Support\PaymentDetails::isActive($m))<span class="text-ink/65">Off</span>@endunless
                        @if($m['qr'] ?? null)
                            <a href="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($m['qr']) }}" target="_blank" rel="noopener"
                               class="inline-flex min-h-[44px] items-center font-semibold underline underline-offset-2">QR code</a>
                        @endif
                    </li>
                @endforeach
            </ul>

            <div class="mt-4 flex flex-wrap items-start gap-3">
                <button type="button" class="con-btn" dusk="approve-{{ $check->id }}"
                        wire:click="approve({{ $check->id }}, '{{ \App\Support\PaymentDetails::fingerprint($methods) }}')"
                        wire:confirm="Approve this host? Joiners will be told their ID was checked.">Approve</button>
                <div class="min-w-[14rem] flex-1">
                    <input type="text" wire:model="reason.{{ $check->id }}" maxlength="200" class="field" placeholder="Why not (sent to the host)" aria-label="Why not approved">
                    @error('reason.'.$check->id)<p class="mt-1.5 text-sm text-terra-deep">{{ $message }}</p>@enderror
                </div>
                <button type="button" class="con-btn con-btn-danger" wire:click="reject({{ $check->id }})" dusk="reject-{{ $check->id }}">Don't approve</button>
            </div>
        </div>
    @empty
        <x-card flush>
            <x-admin.empty icon="m5 12.5 4.5 4.5L19 7.5" title="Nobody is waiting">A host's ID check appears here as soon as they send it.</x-admin.empty>
        </x-card>
    @endforelse

    {{ $checks->links() }}
</div>
