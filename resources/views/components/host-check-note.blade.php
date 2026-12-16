@props(['profile' => null, 'short' => false])

{{-- Shown wherever a host's payment options are: whether their ID was checked, and that joinr.ph is not holding the money. --}}
@php($checked = (bool) $profile?->isVerified())

<div {{ $attributes->class('space-y-2') }} dusk="host-check-note">
    <p @class(['flex items-start gap-2 rounded-xl px-3.5 py-3 text-sm', 'bg-moss/12 text-pine' => $checked, 'bg-terra/10 text-terra-deep' => ! $checked])>
        <svg viewBox="0 0 24 24" class="mt-0.5 h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M12 3.5 5 6v5.5c0 4.2 2.9 7.6 7 9 4.1-1.4 7-4.8 7-9V6z"/>
            <path d="{{ $checked ? 'M8.8 12l2.2 2.2 4.2-4.4' : 'M12 8.5v4.2M12 15.8v.1' }}"/>
        </svg>
        <span>{{ $checked ? 'ID checked by joinr.ph. The account names matched their ID.' : "joinr.ph hasn't checked this host's ID. Only send money if you know and trust them." }}</span>
    </p>
    <p class="text-xs text-ink/70">{{ $short ? "joinr.ph doesn't hold payments." : "joinr.ph doesn't hold or refund payments. Check the account name in your payment app before you send." }}</p>
</div>
