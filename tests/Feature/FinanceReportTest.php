<?php

use App\Models\HostProfile;
use App\Models\Reservation;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\User;
use App\Services\FinanceReport;
use Illuminate\Support\Carbon;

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

/* ── what the admin's finance page is built from ─────────────────────────────────────────────── */

afterEach(fn () => Carbon::setTestNow());

it('buckets what arrived by the Manila month it was confirmed in, with every one of the last twelve present', function () {
    Carbon::setTestNow('2026-12-15 04:00:00');                          // midday on the 15th in Manila
    $d = financeDeparture($host = financeHost());
    $r = financeBooking($d);
    receive($r, 100, Carbon::parse('2026-11-30 17:00:00'));             // 1 Dec, 01:00 in Manila
    receive($r, 200, Carbon::parse('2026-11-30 15:00:00'));             // 30 Nov, 23:00 in Manila
    receive($r, 300, Carbon::parse('2025-12-31 17:00:00'));             // 1 Jan, 01:00 in Manila: the oldest month shown
    receive($r, 999, Carbon::parse('2025-12-31 15:00:00'));             // 31 Dec, 23:00 in Manila: a month too old
    $r->paymentSubmissions()->create(['reference_no' => '2', 'submitted_at' => now(), 'confirmed_at' => '2026-12-02 00:00:00']);   // no amount

    $months = FinanceReport::months(12, [$host->id]);

    expect(array_keys($months))->toBe(['2026-01', '2026-02', '2026-03', '2026-04', '2026-05', '2026-06', '2026-07', '2026-08', '2026-09', '2026-10', '2026-11', '2026-12'])
        ->and($months['2026-12'])->toBe(100.0)
        ->and($months['2026-11'])->toBe(200.0)
        ->and($months['2026-01'])->toBe(300.0)
        ->and(array_sum($months))->toBe(600.0);
});

it('keeps another host\'s arrivals out of a month when asked for one host', function () {
    $mine = financeDeparture($a = financeHost('a'));
    $theirs = financeDeparture(financeHost('b'));
    receive(financeBooking($mine), 100);
    receive(financeBooking($theirs), 900);

    expect(array_sum(FinanceReport::months(12, [$a->id])))->toBe(100.0)
        ->and(array_sum(FinanceReport::months(12)))->toBe(1000.0);
});

it('counts the month so far by the Manila calendar, so the first morning of a month belongs to it', function () {
    Carbon::setTestNow('2026-12-15 04:00:00');
    $d = financeDeparture($host = financeHost());
    $r = financeBooking($d);
    receive($r, 100, Carbon::parse('2026-11-30 17:00:00'));             // 1 Dec in Manila
    receive($r, 200, Carbon::parse('2026-11-30 15:00:00'));             // 30 Nov in Manila

    expect(FinanceReport::totals([$host->id])['collected_month'])->toBe(100.0);
});

it('groups the money host by host, the one with the most still to arrive first', function () {
    $small = financeDeparture($quiet = financeHost('quiet'));
    $large = financeDeparture($busy = financeHost('busy'));
    receive(financeBooking($small), 1000);                              // 4000 booked, 3000 to arrive
    receive(financeBooking($large, ['party_size' => 5]), 500);          // 10000 booked, 9500 to arrive
    financeBooking($large, ['party_size' => 1, 'full_payment_due_at' => now()->subDay()]);   // 2000 booked, overdue

    $rows = FinanceReport::byHost(FinanceReport::reservations());

    expect($rows->keys()->all())->toBe([$busy->id, $quiet->id])
        ->and($rows[$busy->id])->toMatchArray(['booked' => 12000.0, 'collected' => 500.0, 'owed' => 11500.0, 'overdue' => 1, 'overdue_amount' => 2000.0])
        ->and($rows[$busy->id]['host']->is($busy))->toBeTrue()
        ->and($rows[$quiet->id]['owed'])->toBe(3000.0);
});

it('lists the bookings past a payment deadline, the one waiting longest first', function () {
    $d = financeDeparture($host = financeHost());
    $late = financeBooking($d, ['full_payment_due_at' => now()->subDays(2)]);
    $later = financeBooking($d, ['full_payment_due_at' => now()->subDay()]);
    financeBooking($d, ['full_payment_due_at' => now()->addDay()]);
    financeBooking($d, ['status' => 'cancelled', 'full_payment_due_at' => now()->subDay(), 'refund_due' => 100]);

    expect(FinanceReport::overdue(FinanceReport::reservations([$host->id]))->pluck('id')->all())->toBe([$late->id, $later->id]);
});

it('leaves out the hosts who price in another currency, and counts them', function () {
    $php = financeHost('php');
    $usd = financeHost('usd');
    $usd->hostProfile->update(['currency' => 'USD']);
    $bare = User::factory()->create(['role' => 'host', 'handle' => 'bare']);          // no profile: priced in PHP, as everywhere else
    User::factory()->create(['role' => 'joiner']);

    expect(FinanceReport::hostsPricedIn())->toEqualCanonicalizing([$php->id, $bare->id])
        ->and(FinanceReport::hostsInOtherCurrencies())->toBe(1);
});
