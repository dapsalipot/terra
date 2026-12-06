<?php

namespace App\Services;

use App\Models\PaymentSubmission;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * One host's payments as a dashboard: what has arrived, what is still to come, and where it came from.
 *
 * Built on FinanceReport, so the page and the admin's finance view add up the same bookings the same way. Everything is derived and
 * read-only: joiners pay the host directly and the platform keeps no ledger of its own.
 */
final class HostPaymentReport
{
    /**
     * @return array{
     *     totals: array<string, float|int>,
     *     months: array<string, float>,
     *     trips: Collection<int, array{title: string, booked: float, collected: float}>,
     *     methods: Collection<int, array{label: string, amount: float, count: int}>,
     *     review: array{pending: int, confirmed: int, rejected: int, hours: ?float, oldest: ?\Illuminate\Support\Carbon},
     *     overdue: Collection<int, Reservation>,
     *     split: array{collected: float, upcoming: float, overdue: float}
     * }
     */
    public static function for(User $host): array
    {
        $reservations = FinanceReport::reservations([$host->id]);
        $totals = FinanceReport::totals([$host->id], $reservations);
        $overdue = FinanceReport::overdue($reservations);

        $confirmed = $reservations->where('status', 'confirmed');

        $trips = $confirmed
            ->groupBy(fn (Reservation $r) => $r->departure->trip->id)
            ->map(function (Collection $group) {
                $money = $group->map(fn (Reservation $r) => $r->money());

                return [
                    'title' => $group->first()->departure->trip->title,
                    'booked' => (float) $money->sum('total'),
                    'collected' => (float) $money->sum('paid'),
                ];
            })
            ->sortByDesc('booked')->take(6)->values();

        $accepted = PaymentSubmission::query()->forHost($host->id)->accepted()->whereNotNull('amount')->get(['method', 'amount']);

        $methods = $accepted
            ->groupBy(fn ($p) => trim((string) $p->method) !== '' ? trim($p->method) : 'Not stated')
            ->map(fn (Collection $g, string $label) => ['label' => $label, 'amount' => (float) $g->sum('amount'), 'count' => $g->count()])
            ->sortByDesc('amount')->values();

        $mine = fn () => PaymentSubmission::query()->forHost($host->id);
        $oldest = $mine()->pending()->min('submitted_at');

        $hours = $mine()->accepted()->where('submitted_at', '>=', now()->subDays(90))->get(['submitted_at', 'confirmed_at'])
            ->map(fn ($p) => $p->submitted_at->diffInMinutes($p->confirmed_at) / 60);

        $upcoming = max(0.0, $totals['owed'] - $totals['overdue_amount']);

        return [
            'totals' => $totals,
            'months' => FinanceReport::months(12, [$host->id]),
            'trips' => $trips,
            'methods' => $methods,
            'review' => [
                'pending' => $mine()->pending()->count(),
                'confirmed' => $mine()->accepted()->count(),
                'rejected' => $mine()->refused()->count(),
                'hours' => $hours->isEmpty() ? null : round($hours->avg(), 1),
                'oldest' => $oldest ? \Illuminate\Support\Carbon::parse($oldest) : null,
            ],
            'overdue' => $overdue,
            'split' => ['collected' => $totals['collected'], 'upcoming' => $upcoming, 'overdue' => (float) $totals['overdue_amount']],
        ];
    }
}
