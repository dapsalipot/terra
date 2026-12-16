<?php

namespace App\Livewire\Host;

use App\Models\HostVerification;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithFileUploads;

/** The host's ID check, a card on Payments > Accounts. Its own component, as that page is one form and a form cannot hold another. */
class IdCheck extends Component
{
    use WithFileUploads;

    public string $idType = '';

    public $idPhoto = null;

    public $selfie = null;

    public bool $consent = false;

    public function mount(): void
    {
        abort_unless(Auth::user()->isHost(), 403);
    }

    /** The accounts decide what this card says, so it is drawn again when they are saved. */
    #[On('accounts-saved')]
    public function refresh(): void {}

    public function send(): void
    {
        $host = $this->host();

        // The page hides the form in every one of these cases; a request made by hand does not.
        abort_unless($host->isHost() && $host->hostProfile?->payments_ready && ! in_array($this->state($host), ['verified', 'waiting'], true), 403);

        $this->validate([
            'idType' => ['required', 'in:'.implode(',', array_keys(HostVerification::ID_TYPES))],
            'idPhoto' => ['required', 'image', 'max:5120'],
            'selfie' => ['required', 'image', 'max:5120'],
            'consent' => ['accepted'],
        ], [
            'idType.required' => 'Choose which ID this is.',
            'idPhoto.required' => 'Add a photo of your ID.',
            'selfie.required' => 'Add a selfie of you holding the ID.',
            'consent.accepted' => 'Tick this so we may check your ID.',
        ]);

        $folder = HostVerification::folder($host->id);

        // Locked on the profile, so two tabs sending together leave one waiting check, not two.
        DB::transaction(function () use ($host, $folder) {
            $host->hostProfile()->lockForUpdate()->first();
            abort_if($host->hostVerifications()->where('status', 'pending')->exists(), 403);

            $host->hostVerifications()->create([
                'id_type' => $this->idType,
                'id_path' => $this->idPhoto->store($folder, 'local'),
                'selfie_path' => $this->selfie->store($folder, 'local'),
                'consented_at' => now(),
            ]);
        });

        // store() copies; the upload itself would otherwise sit there for a day or more.
        $this->idPhoto->delete();
        $this->selfie->delete();

        $this->reset('idType', 'idPhoto', 'selfie', 'consent');
        $this->dispatch('notify', 'Sent. We will email you once it is checked.');
    }

    private function host(): User
    {
        return Auth::user()->fresh(['hostProfile', 'latestHostVerification']);
    }

    /** verified, waiting, rejected, changed (approved once, but the accounts have moved on) or none. */
    private function state(User $host): string
    {
        return match (true) {
            (bool) $host->hostProfile?->isVerified() => 'verified',
            default => match ($host->latestHostVerification?->status) {
                'pending' => 'waiting',
                'rejected' => 'rejected',
                'approved' => 'changed',
                default => 'none',
            },
        };
    }

    public function render()
    {
        $host = $this->host();

        return view('livewire.host.id-check', [
            'state' => $this->state($host),
            'ready' => (bool) $host->hostProfile?->payments_ready,
            'reason' => $host->latestHostVerification?->reason,
        ]);
    }
}
