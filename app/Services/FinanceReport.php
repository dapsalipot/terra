<?php

namespace App\Services;

use App\Models\HostProfile;
use App\Models\PaymentSubmission;
use App\Models\Reservation;
use App\Models\User;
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
    /** What the admin's page adds up. Hosts set their own currency, and a sum across currencies would mean nothing. */
    public const CURRENCY = 'PHP';

    /** Where a month starts for the people reading the figures: the Philippines, not the server's UTC. */
    public const ZONE = 'Asia/Manila';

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
            ->with(['departure.trip.priceTiers', 'departure.trip.host', 'paymentSubmissions', 'latestPayment'])
            ->get();
    }

    /**
     * The standing position of a set of bookings, worked out from the bookings alone (no query of its own).
     *
     * bookings   how many confirmed bookings there are
     * booked     the full value of every confirmed booking
     * collected  what hosts have recorded as received against them
     * owed       booked less collected: still to arrive
     * overdue    confirmed bookings past a payment deadline with money owing (a count; the amount is in overdue_amount)
     * refunds_*  money joiners paid on a booking that was then cancelled: owed back, or already sent
     *
     * @param  Collection<int, Reservation>  $reservations
     * @return array{bookings: int, booked: float, collected: float, owed: float, overdue: int, overdue_amount: float, refunds_owed: float, refunds_owed_count: int, refunds_sent: float}
     */
    public static function standing(Collection $reservations): array
    {
        $confirmed = $reservations->where('status', 'confirmed');
        $money = $confirmed->map(fn (Reservation $r) => $r->money());
        $overdue = $confirmed->filter(fn (Reservation $r) => $r->paymentOverdue());
        $owing = $reservations->filter(fn (Reservation $r) => $r->owesRefund());

        return [
            'bookings' => $confirmed->count(),
            'booked' => (float) $money->sum('total'),
            'collected' => (float) $money->sum('paid'),
            'owed' => (float) $money->sum('due'),
            'overdue' => $overdue->count(),
            'overdue_amount' => (float) $overdue->sum(fn (Reservation $r) => $r->money()['due']),
            'refunds_owed' => (float) $owing->sum('refund_due'),
            'refunds_owed_count' => $owing->count(),
            'refunds_sent' => (float) $reservations->whereNotNull('refunded_at')->sum('refund_due'),
        ];
    }

    /**
     * The standing position, plus what arrived this month (by the Manila calendar).
     *
     * @param  array<int>|null  $hostIds
     * @return array{bookings: int, booked: float, collected: float, owed: float, overdue: int, overdue_amount: float, refunds_owed: float, refunds_owed_count: int, refunds_sent: float, collected_month: float}
     */
    public static function totals(?array $hostIds = null, ?Collection $reservations = null): array
    {
        $month = now(self::ZONE)->startOfMonth();

        return self::standing($reservations ?? self::reservations($hostIds)) + [
            'collected_month' => self::collectedBetween($month->copy()->utc(), $month->copy()->endOfMonth()->utc(), $hostIds),
        ];
    }

    /**
     * What arrived in each of the last $count months, oldest first, every month present even when nothing came.
     *
     * Months are Manila's, and are bucketed here rather than in SQL, because the database stores UTC and the two
     * engines this runs on group a month in different ways.
     *
     * @param  array<int>|null  $hostIds
     * @return array<string, float> 'Y-m' => what hosts recorded as received that month
     */
    public static function months(int $count = 12, ?array $hostIds = null): array
    {
        $first = now(self::ZONE)->startOfMonth()->subMonths($count - 1);
        $months = [];

        for ($i = 0; $i < $count; $i++) {
            $months[$first->copy()->addMonths($i)->format('Y-m')] = 0.0;
        }

        PaymentSubmission::query()
            ->whereNotNull('confirmed_at')
            ->whereNotNull('amount')
            ->where('confirmed_at', '>=', $first->copy()->utc())
            ->when($hostIds !== null, fn ($q) => $q->whereHas('reservation.departure.trip', fn ($t) => $t->whereIn('host_id', $hostIds)))
            ->get(['confirmed_at', 'amount'])
            ->each(function (PaymentSubmission $p) use (&$months) {
                $key = $p->confirmed_at->copy()->setTimezone(self::ZONE)->format('Y-m');

                if (isset($months[$key])) {
                    $months[$key] += (float) $p->amount;
                }
            });

        return $months;
    }

    /**
     * The standing of each host's bookings, the host with the most still to arrive first.
     *
     * @param  Collection<int, Reservation>  $reservations
     * @return Collection<int, array<string, mixed>> keyed by host id; each is standing() plus the 'host'
     */
    public static function byHost(Collection $reservations): Collection
    {
        return $reservations
            ->filter(fn (Reservation $r) => $r->departure?->trip !== null)
            ->groupBy(fn (Reservation $r) => $r->departure->trip->host_id)
            ->map(fn (Collection $group) => self::standing($group) + ['host' => $group->first()->departure->trip->host])
            ->sortByDesc(fn (array $row) => [$row['owed'], $row['booked']]);
    }

    /**
     * Confirmed bookings past a payment deadline with money still owing, the one that has waited longest first.
     *
     * @param  Collection<int, Reservation>  $reservations
     * @return Collection<int, Reservation>
     */
    public static function overdue(Collection $reservations): Collection
    {
        return $reservations
            ->filter(fn (Reservation $r) => $r->paymentOverdue())
            ->sortBy(fn (Reservation $r) => $r->nextPaymentDue()->getTimestamp())
            ->values()
            ->load('joiner');
    }

    /**
     * The hosts whose prices are in CURRENCY: a host with no profile yet is priced in it, as everywhere else.
     *
     * @return array<int>
     */
    public static function hostsPricedIn(): array
    {
        return User::query()
            ->where('role', 'host')
            ->where(fn ($q) => $q->whereDoesntHave('hostProfile')
                ->orWhereHas('hostProfile', fn ($profile) => $profile->where('currency', self::CURRENCY)))
            ->pluck('id')
            ->all();
    }

    /** How many hosts the report leaves out because they price their trips in another currency. */
    public static function hostsInOtherCurrencies(): int
    {
        return HostProfile::query()->where('currency', '!=', self::CURRENCY)->count();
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
