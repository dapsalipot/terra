<?php

namespace App\Livewire\Host;

use App\Models\HostProfile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Where a host's trip money goes: the accounts joiners send to, and the currency prices are in.
 *
 * It used to be the last part of Your page. It gates everything else (until one account carries a method, an account number and
 * the name on it, none of the host's trips is shown), so it has a page and a place in the sidebar of its own.
 */
class Payments extends Component
{
    use WithFileUploads;

    public string $currency = 'PHP';

    /** Each: label, name, detail, qr (stored path). */
    public array $payment_methods = [];

    /** Staged QR uploads, keyed by payment-method index. Merged into payment_methods on save. */
    public array $payment_qr = [];

    public function mount(): void
    {
        $profile = Auth::user()->hostProfile;

        $this->currency = $profile?->currency ?: 'PHP';
        $this->payment_methods = $profile?->payment_methods ?: [['label' => '', 'name' => '', 'detail' => '', 'qr' => null]];
    }

    public function addPaymentMethod(): void
    {
        $this->payment_methods[] = ['label' => '', 'name' => '', 'detail' => '', 'qr' => null];
    }

    public function removePaymentMethod(int $i): void
    {
        unset($this->payment_methods[$i], $this->payment_qr[$i]);
        $this->payment_methods = array_values($this->payment_methods);
        $this->payment_qr = array_values($this->payment_qr);
    }

    /** Drop a saved QR without touching the rest of the method. */
    public function removeQr(int $i): void
    {
        if ($path = $this->payment_methods[$i]['qr'] ?? null) {
            $this->deleteIfOwned($path);
        }

        $this->payment_methods[$i]['qr'] = null;
        unset($this->payment_qr[$i]);
    }

    public function save(): void
    {
        $this->validate([
            'currency' => ['required', 'string', 'size:3'],
            'payment_methods.*.label' => ['nullable', 'string', 'max:40'],
            'payment_methods.*.detail' => ['nullable', 'string', 'max:80'],
            // The account name. A joiner sending to "0917 000 0000" has no way to check they
            // are paying the right person; e-wallets show the name before the money moves.
            'payment_methods.*.name' => ['nullable', 'string', 'max:80'],
            'payment_qr.*' => ['nullable', 'image', 'max:5120'],
        ]);

        $user = Auth::user();
        $profile = $user->hostProfile ?: new HostProfile(['user_id' => $user->id]);

        $profile->fill([
            'user_id' => $user->id,
            'currency' => strtoupper($this->currency),
            // drop rows the host left blank
            'payment_methods' => array_values(array_filter(
                $this->withStagedQrCodes(),
                fn ($m) => filled($m['label'] ?? null) || filled($m['detail'] ?? null),
            )),
        ])->save();

        // Said in the toast, which sits where the host is looking: the Save button is at the bottom of the page.
        $this->dispatch('notify', 'Payment details saved.');
    }

    /**
     * Store any staged QR uploads and fold their paths back into the payment methods,
     * keeping whatever was already saved when no new file was chosen.
     */
    private function withStagedQrCodes(): array
    {
        // Mutate the component's own array, not a copy: if in-memory state drifts from what
        // was persisted, a later removeQr() sees a null path and orphans the file on disk.
        foreach ($this->payment_qr as $i => $file) {
            if (! $file || ! isset($this->payment_methods[$i])) {
                continue;
            }

            $this->deleteIfOwned($this->payment_methods[$i]['qr'] ?? null);
            $this->payment_methods[$i]['qr'] = $file->store('qr', 'public');
        }

        $this->reset('payment_qr');

        return $this->payment_methods;
    }

    /** Remove a superseded upload so old QR codes don't pile up on disk. */
    private function deleteIfOwned(?string $path): void
    {
        if ($path && Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }
    }

    public function render()
    {
        $user = Auth::user()->fresh('hostProfile');

        return view('livewire.host.payments', [
            // What joiners are held to: the saved answer, not what is typed and not yet saved.
            'paymentsReady' => (bool) $user->hostProfile?->payments_ready,
            'publishedCount' => $user->trips()->published()->count(),
        ])->layout('components.layouts.host', ['title' => 'joinr.ph · Payments']);
    }
}
