<?php

namespace App\Livewire\Admin;

use App\Mail\HostCheckMail;
use App\Models\HostVerification;
use App\Support\PaymentDetails;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Livewire\Component;
use Livewire\WithPagination;

/** The console's Verify tab: each waiting ID check beside the accounts whose names it has to match. Oldest first. */
class HostChecks extends Component
{
    use WithPagination;

    /** @var array<int, string> check id => why it is not approved */
    public array $reason = [];

    public function mount(): void
    {
        $this->guard();
    }

    /** @param  string  $fingerprint  of the accounts as they were drawn, so what is approved is what was looked at */
    public function approve(int $id, string $fingerprint): void
    {
        $this->guard();

        $done = DB::transaction(function () use ($id, $fingerprint) {
            $check = HostVerification::lockForUpdate()->find($id);
            $profile = $check?->user->hostProfile()->lockForUpdate()->first();

            if ($check?->status !== 'pending' || ! $profile || PaymentDetails::fingerprint($profile->payment_methods) !== $fingerprint) {
                return null;
            }

            $check->update(['status' => 'approved', 'reviewed_by' => Auth::id(), 'reviewed_at' => now()]);
            $profile->forceFill(['verified_at' => now()])->save();

            return $check;
        });

        if (! $done) {
            $this->addError('check', 'That check or its accounts changed. Look again before deciding.');

            return;
        }

        $this->tell($done, 'Approved.');
    }

    public function reject(int $id): void
    {
        $this->guard();

        $this->validate(
            ["reason.$id" => ['required', 'string', 'max:200']],
            ['required' => 'Say why, so the host can fix it.', 'max' => 'Keep it to 200 characters.'],
        );

        // Same lock as approve, so of two admins deciding at once only the first is heard.
        $check = DB::transaction(function () use ($id) {
            $check = HostVerification::lockForUpdate()->find($id);

            if ($check?->status !== 'pending') {
                return null;
            }

            $check->update(['status' => 'rejected', 'reason' => trim($this->reason[$id]), 'reviewed_by' => Auth::id(), 'reviewed_at' => now()]);

            return $check;
        });

        if (! $check) {
            $this->addError('check', 'That check or its accounts changed. Look again before deciding.');

            return;
        }

        $check->deletePhotos();
        unset($this->reason[$id]);

        $this->tell($check, 'Not approved.');
    }

    /** The route is an admin's, but an action is its own request. */
    private function guard(): void
    {
        abort_unless(Auth::user()?->isAdmin(), 403);
    }

    private function tell(HostVerification $check, string $said): void
    {
        // The decision stands even when mail is down.
        rescue(fn () => Mail::to($check->user->email)->send(new HostCheckMail($check)));

        $this->dispatch('notify', $said);
    }

    public function render()
    {
        return view('livewire.admin.host-checks', [
            'checks' => HostVerification::where('status', 'pending')->with('user.hostProfile')->oldest()->paginate(10),
        ]);
    }
}
