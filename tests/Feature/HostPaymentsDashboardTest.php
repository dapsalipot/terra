<?php

use App\Livewire\Host\Payments;
use App\Models\HostProfile;
use App\Models\PaymentSubmission;
use App\Models\Reservation;
use App\Models\ReservationParticipant;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\User;
use Livewire\Livewire;

/*
 * The Payments page as a dashboard and a worklist: the proofs joiners sent, in the order they arrived, for the host to open,
 * accept or refuse, with the number still waiting worn by the sidebar. Everything is scoped to the signed-in host's own trips.
 */

function paidHost(): User
{
    static $n = 0;

    $host = User::factory()->create(['role' => 'host', 'handle' => 'cashhost'.++$n, 'name' => 'Cash Host']);
    HostProfile::factory()->for($host)->create([
        'currency' => 'PHP',
        'payment_methods' => [['label' => 'GCash', 'name' => 'Cash Host', 'detail' => '0917 000 0000']],
    ]);

    return $host;
}

/** A confirmed booking on one of the host's trips with a proof sent for it. */
function proof(User $host, array $payment = [], array $booking = [], ?Trip $trip = null): PaymentSubmission
{
    $trip ??= Trip::factory()->published()->create(['host_id' => $host->id, 'title' => 'Pulag Traverse', 'price' => 1000]);
    $departure = TripDeparture::factory()->for($trip)->create(['capacity' => 10, 'starts_at' => now()->addMonth()]);
    $reservation = Reservation::factory()->confirmed()->for($departure, 'departure')->create($booking + [
        'party_size' => 2, 'contact_first_name' => 'Lia', 'contact_last_name' => 'Santos', 'contact_email' => 'lia@example.com',
    ]);
    ReservationParticipant::factory()->count(2)->create(['reservation_id' => $reservation->id]);

    return PaymentSubmission::factory()->create($payment + ['reservation_id' => $reservation->id, 'submitted_at' => now()->subHour()]);
}

it('counts only proofs waiting on this host, newest of each booking, on a booking that can still take one', function () {
    $host = paidHost();
    $waiting = proof($host);
    proof($host, ['confirmed_at' => now(), 'amount' => 500]);
    proof($host, ['rejected_reason' => 'Blurry']);
    proof(paidHost());

    // a booking that sent a second proof is waiting on that one, not on the first
    PaymentSubmission::factory()->create(['reservation_id' => $waiting->reservation_id, 'submitted_at' => now()]);

    // a cancelled booking cannot take a proof any more
    proof($host, [], ['status' => 'cancelled']);

    expect(PaymentSubmission::pendingCountFor($host->id))->toBe(1);
});

it('wears the waiting count in the sidebar, and says nothing when none is waiting', function () {
    $host = paidHost();
    $this->actingAs($host)->get(route('host.dashboard'))->assertDontSeeHtml('dusk="nav-pending-payments"');

    proof($host);
    proof($host);

    $this->actingAs($host)->get(route('host.dashboard'))
        ->assertSeeHtml('dusk="nav-pending-payments"')
        ->assertSeeHtml('>2<span class="sr-only"> waiting for review</span>');
});

it('opens on the waiting proofs when there are some, and on every payment when there are none', function () {
    $host = paidHost();
    $done = proof($host, ['confirmed_at' => now(), 'amount' => 800], ['contact_first_name' => 'Dana']);

    Livewire::actingAs($host)->test(Payments::class)->set('tab', 'payments')
        ->assertSee('Dana')
        ->assertSee('Confirmed');

    proof($host, [], ['contact_first_name' => 'Rey']);

    Livewire::actingAs($host)->test(Payments::class)->set('tab', 'payments')
        ->assertSee('Rey')->assertDontSee('Dana')
        ->set('filter', 'confirmed')->assertSee('Dana')->assertDontSee('Rey')
        ->set('filter', 'all')->assertSee('Dana')->assertSee('Rey');
});

it('finds a payment by who paid, a traveller, the trip or the reference', function () {
    $host = paidHost();
    $a = proof($host, ['reference_no' => 'REF-ALPHA'], ['contact_first_name' => 'Mara', 'contact_last_name' => 'Cruz']);
    ReservationParticipant::query()->where('reservation_id', $a->reservation_id)->first()->update(['first_name' => 'Zeke']);
    proof($host, ['reference_no' => 'REF-BETA'], ['contact_first_name' => 'Noel'], Trip::factory()->published()->create(['host_id' => $host->id, 'title' => 'Mayon Climb']));

    $page = Livewire::actingAs($host)->test(Payments::class)->set('tab', 'payments')->set('filter', 'all');

    $page->set('search', 'Mara')->assertSee('Mara')->assertDontSee('Noel')
        ->set('search', 'Zeke')->assertSee('Mara')->assertDontSee('Noel')
        ->set('search', 'Mayon')->assertSee('Noel')->assertDontSee('Mara')
        ->set('search', 'REF-BETA')->assertSee('Noel')->assertDontSee('Mara')
        ->set('search', 'nobody here')->assertSee('No payment matches that');
});

it('limits the list to a period', function () {
    $host = paidHost();
    proof($host, ['submitted_at' => now()->subYears(2)], ['contact_first_name' => 'Olden']);
    proof($host, ['submitted_at' => now()->subHour()], ['contact_first_name' => 'Fresh']);

    Livewire::actingAs($host)->test(Payments::class)->set('tab', 'payments')->set('filter', 'all')
        ->assertSee('Olden')->assertSee('Fresh')
        ->set('period', 'month')->assertSee('Fresh')->assertDontSee('Olden');
});

it('shows the trip, the people and the proof when a payment is opened', function () {
    $host = paidHost();
    $p = proof($host, ['method' => 'GCash', 'reference_no' => 'REF-777', 'proof_image' => 'proofs/x.png']);

    Livewire::actingAs($host)->test(Payments::class)->set('tab', 'payments')
        ->call('review', $p->id)
        ->assertSeeHtml('dusk="payment-dialog"')
        ->assertSee('Lia Santos')->assertSee('Pulag Traverse')->assertSee('REF-777')->assertSee($p->reservation->joiner->email)
        ->assertSeeHtml(route('host.proof', $p))
        ->assertSee('Travellers', false);
});

it('confirms a payment with the amount typed, and records who it settles', function () {
    $host = paidHost();
    $p = proof($host);
    $people = $p->reservation->participants;

    Livewire::actingAs($host)->test(Payments::class)->set('tab', 'payments')
        ->call('review', $p->id)
        ->set('payAmount', '1000')
        ->set('payFor', [$people[0]->id])
        ->call('confirmPayment')
        ->assertHasNoErrors()
        ->assertSet('reviewing', null)
        ->assertDispatched('notify', 'Payment confirmed.');

    $p->refresh();
    expect($p->confirmed_at)->not->toBeNull()
        ->and((float) $p->amount)->toBe(1000.0)
        ->and($p->confirmed_by)->toBe($host->id)
        ->and($p->participants->pluck('id')->all())->toBe([$people[0]->id])
        ->and(PaymentSubmission::pendingCountFor($host->id))->toBe(0);
});

it('asks how much arrived before it confirms', function () {
    $host = paidHost();
    $p = proof($host);

    Livewire::actingAs($host)->test(Payments::class)->call('review', $p->id)
        ->set('payAmount', '')->call('confirmPayment')
        ->assertHasErrors(['payAmount'])
        ->set('payAmount', '0')->call('confirmPayment')->assertHasErrors(['payAmount']);

    expect($p->fresh()->confirmed_at)->toBeNull();
});

it('rejects a proof with the reason, and the booking keeps its seat', function () {
    $host = paidHost();
    $p = proof($host);

    Livewire::actingAs($host)->test(Payments::class)->call('review', $p->id)
        ->set('rejectReason', 'Reference does not match')
        ->call('rejectPayment')
        ->assertSet('reviewing', null)
        ->assertDispatched('notify');

    expect($p->fresh()->rejected_reason)->toBe('Reference does not match')
        ->and($p->reservation->fresh()->status)->toBe('confirmed')
        ->and(PaymentSubmission::pendingCountFor($host->id))->toBe(0);
});

it('lets a rejected proof still be confirmed, and gives past ones no buttons', function () {
    $host = paidHost();
    $rejected = proof($host, ['rejected_reason' => 'Blurry']);
    $done = proof($host, ['confirmed_at' => now(), 'amount' => 900]);

    Livewire::actingAs($host)->test(Payments::class)->call('review', $rejected->id)->assertSeeHtml('dusk="confirm-payment"');
    Livewire::actingAs($host)->test(Payments::class)->call('review', $done->id)
        ->assertDontSeeHtml('dusk="confirm-payment"')->assertDontSeeHtml('dusk="reject-payment"')->assertSee('Amount recorded');
});

it('keeps another host out of a payment, and out of acting on a stale one', function () {
    $host = paidHost();
    $stranger = proof(paidHost());

    expect(fn () => Livewire::actingAs($host)->test(Payments::class)->call('review', $stranger->id))
        ->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class);

    $old = proof($host);
    PaymentSubmission::factory()->create(['reservation_id' => $old->reservation_id, 'submitted_at' => now()]);

    Livewire::actingAs($host)->test(Payments::class)->call('review', $old->id)
        ->assertDontSeeHtml('dusk="confirm-payment"')
        ->set('payAmount', '500')->call('confirmPayment')->assertForbidden();
});

it('draws the dashboard from the host\'s own bookings, and says so plainly when there is nothing yet', function () {
    $host = paidHost();

    Livewire::actingAs($host)->test(Payments::class)->assertSeeHtml('dusk="payments-empty"');

    proof($host, ['confirmed_at' => now(), 'amount' => 1500, 'method' => 'GCash']);
    proof($host);

    Livewire::actingAs($host)->test(Payments::class)
        ->assertDontSeeHtml('dusk="payments-empty"')
        ->assertSeeHtml('dusk="chart-months"')->assertSeeHtml('dusk="chart-split"')->assertSeeHtml('dusk="chart-trips"')->assertSeeHtml('dusk="chart-methods"')
        ->assertSee('PHP 1,500')
        ->assertSee('Waiting for review');
});

it('sends a host without a payout account to the accounts tab from the other two', function () {
    $host = User::factory()->create(['role' => 'host']);
    HostProfile::factory()->for($host)->create(['payment_methods' => []]);

    Livewire::actingAs($host)->test(Payments::class)->assertSeeHtml('dusk="payout-banner"')
        ->set('tab', 'accounts')->assertDontSeeHtml('dusk="payout-banner"');
});
