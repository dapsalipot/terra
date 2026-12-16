<section class="card p-5" aria-labelledby="id-check-title" dusk="id-check">
    <h2 id="id-check-title" class="text-base font-semibold leading-6 tracking-tight">ID check</h2>
    <p class="mt-0.5 text-[13px] leading-5 text-ink-soft">Joiners see whether your ID was checked next to your payout accounts.</p>

    @if($state === 'verified')
        <p class="mt-3 inline-flex items-center gap-1.5 rounded-full bg-moss/12 px-3 py-1.5 text-sm font-semibold text-pine">
            <svg viewBox="0 0 24 24" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.6l4.6 4.6L19 7.4"/></svg>
            Your ID is checked
        </p>
    @elseif($state === 'waiting')
        <p class="mt-3 text-sm font-semibold" role="status">Your ID is waiting for review. We will email you.</p>
    @else
        @if($state === 'rejected')
            <p class="mt-3 rounded-xl bg-terra/10 px-4 py-3 text-sm text-terra-deep" role="status">Not approved: {{ $reason }}. You can send it again.</p>
        @elseif($state === 'changed')
            <p class="mt-3 rounded-xl bg-terra/10 px-4 py-3 text-sm text-terra-deep" role="status">Your accounts changed, so send it again to get the tick back.</p>
        @endif

        @if(! $ready)
            <p class="mt-3 text-sm text-ink/70">Add a payout account first: the name on it is checked against your ID.</p>
        @else
            <form wire:submit="send" class="mt-4 space-y-4">
                <label class="block max-w-sm">
                    <span class="field-label">Which ID</span>
                    <select wire:model="idType" class="field" dusk="id-type">
                        <option value="">Choose one</option>
                        @foreach(\App\Models\HostVerification::ID_TYPES as $key => $name)
                            <option value="{{ $key }}">{{ $name }}</option>
                        @endforeach
                    </select>
                    @error('idType')<span class="mt-1.5 block text-sm text-terra-deep">{{ $message }}</span>@enderror
                </label>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <x-upload wire:model="idPhoto" label="Photo of your ID" :multiple="false" :max="1" compact prompt="Add the ID photo" sub="required" />
                        @error('idPhoto')<p class="mt-1.5 text-sm text-terra-deep">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <x-upload wire:model="selfie" label="Selfie holding that ID" :multiple="false" :max="1" compact prompt="Add the selfie" sub="required" />
                        @error('selfie')<p class="mt-1.5 text-sm text-terra-deep">{{ $message }}</p>@enderror
                    </div>
                </div>

                <label class="flex items-start gap-3 text-sm">
                    <input wire:model="consent" type="checkbox" class="mt-0.5 h-5 w-5 rounded border-ink/25 text-pine focus:ring-pine" dusk="id-consent">
                    <span>I agree that joinr.ph may keep these photos to check who I am, and share them with authorities if a payment scam is reported.</span>
                </label>
                @error('consent')<p class="text-sm text-terra-deep">{{ $message }}</p>@enderror

                <button type="submit" class="con-btn" wire:loading.attr="disabled" wire:target="send,idPhoto,selfie" dusk="id-send">Send for checking</button>
            </form>
        @endif
    @endif
</section>
