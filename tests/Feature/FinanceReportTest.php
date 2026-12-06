<?php

use App\Models\HostProfile;
use App\Models\Reservation;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\User;
use App\Services\FinanceReport;

/*
 * Joiners pay the host directly, so the platform keeps no ledger: the report is read off the same
 * bookings and recorded payment amounts the roster's money column uses, and has to agree with it.
 */

function financeHost(string $handle = 'fin'): User
{
    $host = User::factory()->create(['role' => 'host', 'handle' => $handle]);
    HostProfile::factory()->for($host)->create();

    return $host;
}

/** One departure of the host's, priced 2000 a seat, 500 up front. */
function financeDeparture(User $host): TripDeparture
{
    $trip = Trip::factory()->published()->create(['host_id' => $host->id, 'price' => 2000, 'deposit_amount' => 500]);

    return TripDeparture::factory()->create(['trip_id' => $trip->id, 'starts_at' => now()->addWeek(), 'capacity' => 20]);
}

function financeBooking(TripDeparture $d, array $set = []): Reservation
{
    return Reservation::factory()->create(array_merge([
        'trip_departure_id' => $d->id, 'status' => 'confirmed', 'party_size' => 2,
    ], $set));
}

function receive(Reservation $r, float $amount, $when = null): void
{
    $r->paymentSubmissions()->create(['reference_no' => '1', 'amount' => $amount, 'submitted_at' => $when ?? now(), 'confirmed_at' => $when ?? now()]);
}

it('adds up what is booked, received and still to arrive', function () {
    $d = financeDeparture($host = financeHost());
    receive(financeBooking($d), 1000);                  // 4000 booked, 1000 in
    receive(financeBooking($d, ['party_size' => 1]), 500);  // 2000 booked, 500 in

    expect(FinanceReport::totals([$host->id]))->toMatchArray([
        'booked' => 6000.0, 'collected' => 1500.0, 'owed' => 4500.0, 'overdue' => 0,
    ]);
});

it('counts only what a host has recorded as received this month, and nothing from before amounts were recorded', function () {
    $d = financeDeparture($host = financeHost());
    $r = financeBooking($d);
    receive($r, 1000);                                  // this month
    receive($r, 400, now()->subMonths(2));              // not this month
    $r->paymentSubmissions()->create(['reference_no' => '2', 'submitted_at' => now(), 'confirmed_at' => now()]);   // an old proof, no amount

    expect(FinanceReport::totals([$host->id])['collected_month'])->toBe(1000.0);
});

it('flags a confirmed booking past its payment deadline, and what it still owes', function () {
    $d = financeDeparture($host = financeHost());
    receive(financeBooking($d, ['full_payment_due_at' => now()->subDay()]), 1000);
    receive(financeBooking($d, ['full_payment_due_at' => now()->addWeek()]), 1000);

    expect(FinanceReport::totals([$host->id]))->toMatchArray(['overdue' => 1, 'overdue_amount' => 3000.0]);
});

it('separates refunds still owed from refunds sent, and leaves a cancelled booking out of what is booked', function () {
    $d = financeDeparture($host = financeHost());
    financeBooking($d, ['status' => 'cancelled', 'refund_due' => 700]);
    financeBooking($d, ['status' => 'cancelled', 'refund_due' => 300, 'refunded_at' => now()]);
    financeBooking($d, ['status' => 'cancelled']);     // nothing was paid, so nothing is owed back

    expect(FinanceReport::totals([$host->id]))->toMatchArray([
        'booked' => 0.0, 'refunds_owed' => 700.0, 'refunds_owed_count' => 1, 'refunds_sent' => 300.0,
    ]);
});

it('keeps one host\'s money out of another\'s and sums every host when asked for all', function () {
    $mine = financeDeparture($a = financeHost('a'));
    $theirs = financeDeparture($b = financeHost('b'));
    receive(financeBooking($mine), 1000);
    receive(financeBooking($theirs, ['party_size' => 1]), 500);

    expect(FinanceReport::totals([$a->id])['booked'])->toBe(4000.0)
        ->and(FinanceReport::totals([$b->id])['booked'])->toBe(2000.0)
        ->and(FinanceReport::totals()['booked'])->toBe(6000.0);
});
