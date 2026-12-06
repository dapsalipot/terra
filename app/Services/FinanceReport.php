<?php

namespace App\Services;

use App\Models\PaymentSubmission;
use App\Models\Reservation;
use Illuminate\Support\Collection;

/**
 * What hosts' bookings are worth, what has actually arrived, and what is still outstanding.
 *
 * Read-only and derived: joiners pay the host directly, so the platform holds no money and keeps no
 * ledger of its own. Every figure here comes from the same place the roster's money column does,
 * `Reservation::money()` over the recorded payment amounts, so a host's dashboard and an admin's
 * finance page cannot disagree about the same booking.
 */
final class FinanceReport
{
    /**
     * The bookings that move money: confirmed ones, which are owed, and cancelled ones that owe a refund.
     *
     * Eager-loaded for everything money() and paymentOverdue() read, so a report over a few hundred
     * bookings is a handful of queries, not a handful per booking.
     *
     * @param  array<int>|null  $hostIds  null is every host
     * @return Collection<int, Reservation>
     */
    public static function reservations(?array $hostIds = null): Collection
    {
        return Reservation::query()
            ->where(fn ($q) => $q->where('status', 'confirmed')->orWhere('refund_due', '>', 0))
            ->when($hostIds !== null, fn ($q) => $q->whereHas('departure.trip', fn ($t) => $t->whereIn('host_id', $hostIds)))
            ->with(['departure.trip.priceTiers', 'paymentSubmissions', 'latestPayment'])
            ->get();
    }

    /**
     * The standing position, plus what arrived this month.
     *
     * booked     the full value of every confirmed booking
     * collected  what hosts have recorded as received against them
     * owed       booked less collected: still to arrive
     * overdue    confirmed bookings past a payment deadline with money owing (a count; the amount is in overdue_amount)
     * refunds_*  money joiners paid on a booking that was then cancelled: owed back, or already sent
     *
     * @param  array<int>|null  $hostIds
     * @return array{booked: float, collected: float, owed: float, overdue: int, overdue_amount: float, refunds_owed: float, refunds_owed_count: int, refunds_sent: float, collected_month: float}
     */
    public static function totals(?array $hostIds = null, ?Collection $reservations = null): array
    {
        $reservations ??= self::reservations($hostIds);

        $confirmed = $reservations->where('status', 'confirmed');
        $money = $confirmed->map(fn (Reservation $r) => $r->money());
        $overdue = $confirmed->filter(fn (Reservation $r) => $r->paymentOverdue());
        $owing = $reservations->filter(fn (Reservation $r) => $r->owesRefund());

        return [
            'booked' => (float) $money->sum('total'),
            'collected' => (float) $money->sum('paid'),
            'owed' => (float) $money->sum('due'),
            'overdue' => $overdue->count(),
            'overdue_amount' => (float) $overdue->sum(fn (Reservation $r) => $r->money()['due']),
            'refunds_owed' => (float) $owing->sum('refund_due'),
            'refunds_owed_count' => $owing->count(),
            'refunds_sent' => (float) $reservations->whereNotNull('refunded_at')->sum('refund_due'),
            'collected_month' => self::collectedBetween(now()->startOfMonth(), now()->endOfMonth(), $hostIds),
        ];
    }

    /**
     * What hosts recorded as received in a window, by the day they confirmed it.
     *
     * A submission with no amount predates amounts being recorded and says nothing about how much
     * arrived, so it adds nothing rather than a guess.
     *
     * @param  array<int>|null  $hostIds
     */
    public static function collectedBetween($from, $to, ?array $hostIds = null): float
    {
        return (float) PaymentSubmission::query()
            ->whereNotNull('confirmed_at')
            ->whereNotNull('amount')
            ->whereBetween('confirmed_at', [$from, $to])
            ->when($hostIds !== null, fn ($q) => $q->whereHas('reservation.departure.trip', fn ($t) => $t->whereIn('host_id', $hostIds)))
            ->sum('amount');
    }
}
