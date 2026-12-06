<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class PaymentSubmission extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'submitted_at' => 'datetime',
            'confirmed_at' => 'datetime',
        ];
    }

    /**
     * The travellers this payment settles.
     *
     * Empty means the whole booking, which is what every submission made before per-participant
     * payment existed means — and what a host still gets when they accept without narrowing it.
     */
    public function participants()
    {
        return $this->belongsToMany(ReservationParticipant::class, 'participant_payment_submission');
    }

    public function reservation()
    {
        return $this->belongsTo(Reservation::class);
    }

    /** Proofs sent for one host's trips. */
    public function scopeForHost(Builder $query, int $hostId): Builder
    {
        return $query->whereHas('reservation.departure.trip', fn ($t) => $t->where('host_id', $hostId));
    }

    /**
     * The newest proof of each booking: the only one the host can act on, because accepting and refusing both work on a booking's
     * latest payment. An older one that was never looked at was replaced by the joiner sending another.
     */
    public function scopeLatestOfBooking(Builder $query): Builder
    {
        return $query->whereRaw('payment_submissions.id = (select max(ps.id) from payment_submissions as ps where ps.reservation_id = payment_submissions.reservation_id)');
    }

    /** Waiting for the host: not accepted, not refused, the newest of its booking, and on a booking that can still take it. */
    public function scopePending(Builder $query): Builder
    {
        return $query->whereNull('confirmed_at')->whereNull('rejected_reason')->latestOfBooking()
            ->whereHas('reservation', fn ($r) => $r->whereIn('status', self::ACTIONABLE));
    }

    public function scopeAccepted(Builder $query): Builder
    {
        return $query->whereNotNull('confirmed_at');
    }

    public function scopeRefused(Builder $query): Builder
    {
        return $query->whereNull('confirmed_at')->whereNotNull('rejected_reason');
    }

    /** The booking states ReservationService::verifyPayment() and reject() accept. */
    public const ACTIONABLE = ['confirmed', 'payment_submitted'];

    /**
     * What the host sees it as: pending, confirmed, rejected, or replaced (an older proof its booking has moved past).
     *
     * `$latest` is whether this is its booking's newest proof. The caller knows it from one query for a whole page of them, where
     * asking each row would be a query a row.
     */
    public function state(bool $latest = true): string
    {
        return match (true) {
            $this->confirmed_at !== null => 'confirmed',
            $this->rejected_reason !== null => 'rejected',
            ! $latest => 'replaced',
            default => 'pending',
        };
    }

    /** How many proofs are waiting for this host: the number the sidebar shows. */
    public static function pendingCountFor(int $hostId): int
    {
        return self::query()->forHost($hostId)->pending()->count();
    }
}
