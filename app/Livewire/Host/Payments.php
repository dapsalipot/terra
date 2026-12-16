<?php

namespace App\Livewire\Host;

use App\Models\HostProfile;
use App\Models\PaymentSubmission;
use App\Services\HostPaymentReport;
use App\Services\ReservationService;
use App\Support\PaymentDetails;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

/**
 * A host's money, in three parts: how it is going (charts), every payment that was sent (to look at, accept or refuse), and where
 * joiners send it (the payout accounts and the currency).
 *
 * The accounts used to be the last part of Your page. They gate everything else (until one carries a method, an account number and
 * the name on it, none of the host's trips is shown), so the page has a place in the sidebar of its own, and the proofs joiners
 * send to those accounts are worked here too instead of one roster at a time.
 */
class Payments extends Component
{
    use WithFileUploads;
    use WithPagination;

    public const TABS = ['overview' => 'Overview', 'payments' => 'Payments', 'accounts' => 'Accounts'];

    public const FILTERS = ['pending' => 'Needs review', 'confirmed' => 'Confirmed', 'rejected' => 'Rejected', 'all' => 'All'];

    public const PERIODS = ['any' => 'All time', 'month' => 'This month', 'quarter' => 'Last 3 months', 'year' => 'This year'];

    #[Url(as: 'tab', except: 'overview')]
    public string $tab = 'overview';

    /** Which proofs the list shows. Empty is "whatever needs attention": the waiting ones when there are any, else every one. */
    #[Url(as: 'show', except: '')]
    public string $filter = '';

    #[Url(as: 'when', except: 'any')]
    public string $period = 'any';

    /** What is typed to find a payment: who paid, who is on the booking, the trip, the method or the reference. */
    #[Url(as: 'q', except: '')]
    public string $search = '';

    /** The payment open in the dialog. */
    public ?int $reviewing = null;

    /** The form in that dialog: what arrived, which travellers it settles, and why a proof was refused. */
    public string $payAmount = '';

    public array $payFor = [];

    public string $rejectReason = '';

    public string $currency = 'PHP';

    /** Each: label, name, detail, qr (stored path). */
    public array $payment_methods = [];

    /** Staged QR uploads, keyed by payment-method index. Merged into payment_methods on save. */
    public array $payment_qr = [];

    public function mount(): void
    {
        $profile = Auth::user()->hostProfile;

        $this->currency = $profile?->currency ?: 'PHP';
        $this->payment_methods = $profile?->payment_methods ?: [['label' => '', 'name' => '', 'detail' => '', 'qr' => null, 'active' => true]];
    }

    public function updatedFilter(): void
    {
        $this->resetPage();
    }

    public function updatedPeriod(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    /** Back to every payment: the way out of a search or a period that matched nothing. */
    public function clear(): void
    {
        $this->reset('search', 'period');
        $this->filter = 'all';
        $this->resetPage();
    }

    /** A proof of this host's, with what the dialog and the money sums read; another host's id is a 404. */
    private function submission(int $id): PaymentSubmission
    {
        return PaymentSubmission::query()->forHost(Auth::id())->with([
            'participants',
            'reservation.joiner',
            'reservation.participants',
            'reservation.paymentSubmissions.participants',
            'reservation.latestPayment',
            'reservation.departure.trip.priceTiers',
            'reservation.departure.trip.place',
        ])->findOrFail($id);
    }

    /** Whether the host can accept or refuse it: the newest proof of a booking that still takes one, and not already accepted. */
    private function canAct(PaymentSubmission $payment): bool
    {
        return $payment->confirmed_at === null
            && $payment->reservation->latestPayment?->id === $payment->id
            && in_array($payment->reservation->status, PaymentSubmission::ACTIONABLE, true);
    }

    /**
     * Open one payment, with the form already filled in as the roster's is: what this booking owes next (the deposit while one is
     * outstanding, the balance after) and every unpaid traveller ticked, since "all of them" is what a host usually means.
     */
    public function review(int $id): void
    {
        $payment = $this->submission($id);
        $reservation = $payment->reservation;

        $this->reviewing = $payment->id;
        $this->rejectReason = '';
        $this->payAmount = (string) ($payment->amount ?? $reservation->nextPaymentAmount());
        $this->payFor = $reservation->participants->reject(fn ($p) => $reservation->participantIsPaid($p))->pluck('id')->all();
        $this->resetErrorBag();
    }

    public function closeReview(): void
    {
        $this->reset('reviewing', 'payAmount', 'payFor', 'rejectReason');
        $this->resetErrorBag();
    }

    public function confirmPayment(ReservationService $service): void
    {
        $payment = $this->submission((int) $this->reviewing);
        abort_unless($this->canAct($payment), 403);

        $this->validate(
            ['payAmount' => ['required', 'numeric', 'min:0.01']],
            ['payAmount.required' => 'How much arrived?', 'payAmount.numeric' => 'Type the amount as a number.', 'payAmount.min' => 'That has to be more than zero.'],
        );

        $service->verifyPayment($payment->reservation, Auth::user(), (float) $this->payAmount, array_map('intval', $this->payFor));

        $this->closeReview();
        $this->dispatch('notify', 'Payment confirmed.');
    }

    public function rejectPayment(ReservationService $service): void
    {
        $payment = $this->submission((int) $this->reviewing);
        abort_unless($this->canAct($payment), 403);

        $this->validate(['rejectReason' => ['nullable', 'string', 'max:200']]);

        $service->reject($payment->reservation, Auth::user(), trim($this->rejectReason) ?: 'Payment could not be verified');

        $this->closeReview();
        $this->dispatch('notify', 'Payment rejected. The joiner is asked to send another.');
    }

    public function addPaymentMethod(): void
    {
        $this->payment_methods[] = ['label' => '', 'name' => '', 'detail' => '', 'qr' => null, 'active' => true];
    }

    /** Switch an account on or off without deleting it. Like the other fields it takes effect when the host saves. */
    public function togglePaymentMethod(int $i): void
    {
        if (isset($this->payment_methods[$i])) {
            $this->payment_methods[$i]['active'] = ! PaymentDetails::isActive($this->payment_methods[$i]);
        }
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

        // Read again under a lock: an ID approval landing mid-save must be seen, or its tick would cover the new accounts.
        DB::transaction(function () use ($user) {
            $profile = $user->hostProfile()->lockForUpdate()->first() ?: new HostProfile(['user_id' => $user->id]);

            $profile->fill([
                'user_id' => $user->id,
                'currency' => strtoupper($this->currency),
                // drop rows the host left blank
                'payment_methods' => array_values(array_filter(
                    $this->withStagedQrCodes(),
                    fn ($m) => filled($m['label'] ?? null) || filled($m['detail'] ?? null),
                )),
            ])->save();

            $user->setRelation('hostProfile', $profile);
        });

        // Said in the toast, which sits where the host is looking: the Save button is at the bottom of the page.
        $this->dispatch('notify', 'Payment details saved.');
        $this->dispatch('accounts-saved');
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

    /** The list's rows for the filter, period and search in force, newest first. */
    private function rows(int $hostId, string $filter)
    {
        $term = trim($this->search);
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';
        $since = match ($this->period) {
            'month' => now()->startOfMonth(),
            'quarter' => now()->subMonths(3),
            'year' => now()->startOfYear(),
            default => null,
        };

        return PaymentSubmission::query()->forHost($hostId)
            ->with(['reservation.joiner', 'reservation.participants', 'reservation.departure.trip'])
            ->when($filter === 'pending', fn (Builder $q) => $q->pending())
            ->when($filter === 'confirmed', fn (Builder $q) => $q->accepted())
            ->when($filter === 'rejected', fn (Builder $q) => $q->refused())
            ->when($since, fn (Builder $q) => $q->where('submitted_at', '>=', $since))
            ->when($term !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('reference_no', 'like', $like)->orWhere('method', 'like', $like)
                ->orWhereHas('reservation', fn ($r) => $r
                    ->where('contact_first_name', 'like', $like)->orWhere('contact_last_name', 'like', $like)
                    ->orWhere('guest_name', 'like', $like)->orWhere('contact_email', 'like', $like)
                    ->orWhereHas('joiner', fn ($j) => $j->where('name', 'like', $like))
                    ->orWhereHas('participants', fn ($p) => $p->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like))
                    ->orWhereHas('departure.trip', fn ($t) => $t->where('title', 'like', $like)))))
            ->orderByDesc('submitted_at')->orderByDesc('id')
            ->paginate(12);
    }

    public function render()
    {
        $user = Auth::user()->fresh('hostProfile');
        $tab = array_key_exists($this->tab, self::TABS) ? $this->tab : 'overview';
        $pending = PaymentSubmission::pendingCountFor($user->id);
        $data = [
            'tab' => $tab,
            'pending' => $pending,
            'currency' => $user->hostProfile?->currency ?: 'PHP',
            // What joiners are held to: the saved answer, not what is typed and not yet saved.
            'paymentsReady' => (bool) $user->hostProfile?->payments_ready,
            'publishedCount' => $user->trips()->published()->count(),
        ];

        if ($tab === 'overview') {
            $data['report'] = HostPaymentReport::for($user);
        }

        if ($tab === 'payments') {
            $filter = array_key_exists($this->filter, self::FILTERS) ? $this->filter : ($pending > 0 ? 'pending' : 'all');
            $mine = fn () => PaymentSubmission::query()->forHost($user->id);
            $rows = $this->rows($user->id, $filter);
            $latest = PaymentSubmission::query()->whereIn('reservation_id', $rows->pluck('reservation_id'))
                ->selectRaw('max(id) as id')->groupBy('reservation_id')->pluck('id')->all();

            $data += [
                'filter' => $filter,
                'rows' => $rows,
                'latest' => $latest,
                'counts' => ['pending' => $pending, 'confirmed' => $mine()->accepted()->count(), 'rejected' => $mine()->refused()->count(), 'all' => $mine()->count()],
                'narrowed' => trim($this->search) !== '' || $this->period !== 'any',
            ];
        }

        if ($this->reviewing) {
            $payment = $this->submission($this->reviewing);
            $data += ['payment' => $payment, 'actionable' => $this->canAct($payment)];
        }

        return view('livewire.host.payments', $data)->layout('components.layouts.host', ['title' => 'joinr.ph · Payments']);
    }
}
