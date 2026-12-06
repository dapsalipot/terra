<?php

use App\Livewire\Admin\Dashboard;
use App\Models\HostProfile;
use App\Models\Reservation;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;

/*
 * The admin's Finance tab: what hosts have booked and been paid, read off the same bookings and recorded payments the hosts'
 * own money sections use. It holds no money and keeps no ledger, so these tests set up bookings and read the page.
 */

beforeEach(function () {
    $this->actingAs(User::factory()->create(['role' => 'admin']));
});

function adminFinanceHost(string $name, string $currency = 'PHP'): User
{
    $host = User::factory()->create(['role' => 'host', 'name' => $name, 'handle' => Str::slug($name)]);
    HostProfile::factory()->for($host)->create(['currency' => $currency]);

    return $host;
}

/** A booking on a new departure of the host's trip, priced $price a seat; $paid is what the host recorded as received. */
function adminFinanceBooking(User $host, array $set = [], float $paid = 0, float $price = 2000, string $title = 'A trip'): Reservation
{
    $trip = Trip::factory()->published()->create(['host_id' => $host->id, 'price' => $price, 'deposit_amount' => 0, 'title' => $title]);
    $departure = TripDeparture::factory()->create(['trip_id' => $trip->id, 'starts_at' => now()->addWeek(), 'capacity' => 20]);
    $booking = Reservation::factory()->create(array_merge(['trip_departure_id' => $departure->id, 'status' => 'confirmed', 'party_size' => 2], $set));

    if ($paid > 0) {
        $booking->paymentSubmissions()->create(['reference_no' => '1', 'amount' => $paid, 'submitted_at' => now(), 'confirmed_at' => now()]);
    }

    return $booking;
}

function adminFinancePage(string $tab = 'finance')
{
    return Livewire::withQueryParams(['tab' => $tab])->test(Dashboard::class);
}

/** Two hosts in PHP, one in dollars: 12,000 booked, 4,000 received, 8,000 still to arrive, a booking overdue and a refund owed. */
function adminFinanceWorld(): array
{
    $ridgeline = adminFinanceHost('Ridgeline Treks');
    $islands = adminFinanceHost('Island Hoppers');
    $abroad = adminFinanceHost('Abroad Tours', 'USD');

    adminFinanceBooking($ridgeline, [], 1000, 2000, 'Pulag Weekend');                                          // 4000 booked, 3000 to arrive
    adminFinanceBooking($ridgeline, ['party_size' => 1, 'full_payment_due_at' => now()->subDay(),
        'contact_first_name' => 'Maria', 'contact_last_name' => 'Santos'], 0, 2000, 'Mayon Climb');             // 2000 booked, overdue
    adminFinanceBooking($islands, [], 3000, 3000, 'Coron Escape');                                             // 6000 booked, 3000 to arrive
    adminFinanceBooking($islands, ['status' => 'cancelled', 'refund_due' => 700], 0, 3000);                    // 700 owed back
    adminFinanceBooking($islands, ['status' => 'cancelled', 'refund_due' => 300, 'refunded_at' => now()], 0, 3000);   // 300 sent
    adminFinanceBooking($abroad, [], 100, 100);                                                                // not in PHP

    return compact('ridgeline', 'islands', 'abroad');
}

it('opens only for staff', function () {
    auth()->logout();
    $this->get('/admin?tab=finance')->assertRedirect('/login');

    $this->actingAs(User::factory()->create(['role' => 'joiner']))->get('/admin?tab=finance')->assertNotFound();
    $this->actingAs(adminFinanceHost('Ridgeline'))->get('/admin?tab=finance')->assertNotFound();
});

it('says what hosts have booked, been paid, and have still to receive, in pesos', function () {
    adminFinanceWorld();

    $page = adminFinancePage()->assertSee('Finance')
        ->assertSee('Booked')->assertSee('PHP 12,000')
        ->assertSee('Received')->assertSee('PHP 4,000')
        ->assertSee('Still to arrive')->assertSee('PHP 8,000')
        ->assertSee('Refunds to send')->assertSee('PHP 700')
        ->assertSee('1 overdue')->assertSee('PHP 2,000');

    expect($page->viewData('money'))->toMatchArray([
        'booked' => 12000.0, 'collected' => 4000.0, 'owed' => 8000.0, 'overdue' => 1,
        'refunds_owed' => 700.0, 'refunds_owed_count' => 1, 'refunds_sent' => 300.0, 'collected_month' => 4000.0,
    ]);
});

it('leaves a host who prices in another currency out of the totals, and says so', function () {
    adminFinanceWorld();

    adminFinancePage()->assertSee('1 host prices in another currency and is left out of these figures.');

    // with no such host there is nothing to say
    User::query()->whereHas('hostProfile', fn ($p) => $p->where('currency', 'USD'))->each(fn ($u) => $u->hostProfile->update(['currency' => 'PHP']));
    adminFinancePage()->assertDontSee('another currency');
});

it('lists each host with what is booked, received and still to arrive, most to arrive first, each opening their trips', function () {
    $world = adminFinanceWorld();

    $page = adminFinancePage()
        ->assertSeeInOrder(['Ridgeline Treks', 'PHP 6,000', 'PHP 1,000', 'PHP 5,000', 'Island Hoppers', 'PHP 6,000', 'PHP 3,000', 'PHP 3,000'])
        ->assertDontSee('Abroad Tours')
        ->assertSeeHtml('href="'.e(route('admin.dashboard', ['tab' => 'trips', 'host' => $world['ridgeline']->id])).'"')
        ->assertSeeHtml('href="'.e(route('admin.dashboard', ['tab' => 'trips', 'host' => $world['islands']->id])).'"');

    expect($page->viewData('byHost')->keys()->all())->toBe([$world['ridgeline']->id, $world['islands']->id]);
});

it('lists the bookings that are past a deadline, with who owes what to whom', function () {
    adminFinanceWorld();

    adminFinancePage()->assertSee('Overdue payments')
        ->assertSee('Maria Santos')->assertSee('Mayon Climb')->assertSee('Ridgeline Treks')
        ->assertSee('Payment overdue')->assertSee('PHP 2,000');
});

it('shows the five that have waited longest, and says how many more there are', function () {
    $host = adminFinanceHost('Ridgeline');

    foreach (range(1, 7) as $n) {
        adminFinanceBooking($host, ['full_payment_due_at' => now()->subDays($n), 'contact_first_name' => "Joiner{$n}", 'contact_last_name' => 'Late'], 0, 2000, "Trip {$n}");
    }

    $page = adminFinancePage()->assertSeeInOrder(['Joiner7 Late', 'Joiner6 Late', 'Joiner5 Late', 'Joiner4 Late', 'Joiner3 Late', 'And 2 more.'])
        ->assertDontSee('Joiner2 Late')->assertDontSee('Joiner1 Late');

    expect($page->viewData('overdue'))->toHaveCount(7);
});

it('says nothing is overdue, rather than showing an empty list', function () {
    adminFinanceBooking(adminFinanceHost('Ridgeline'), [], 1000);

    adminFinancePage()->assertSee('Nothing is overdue');
});

it('shows each of the last twelve months, with what arrived in the current one', function () {
    adminFinanceWorld();

    $now = now('Asia/Manila');
    adminFinancePage()->assertSee($now->format('M Y'))->assertSee($now->copy()->subMonths(11)->format('M Y'))
        ->assertDontSee($now->copy()->subMonths(12)->format('M Y'))
        ->assertSeeHtml('<th scope="row"');
});

it('counts Premium accounts without showing any money for them', function () {
    $waiting = User::factory()->create(['role' => 'joiner']);
    $waiting->noteAskedForPremium();
    User::factory()->create(['role' => 'joiner'])->turnPremiumOn(null);

    $page = adminFinancePage()->assertSee('Premium')
        ->assertSeeHtml('href="'.e(route('admin.dashboard', ['tab' => 'premium', 'filter' => 'waiting'])).'"')
        ->assertSeeHtml('href="'.e(route('admin.dashboard', ['tab' => 'premium', 'filter' => 'on'])).'"');

    expect($page->viewData('premium'))->toMatchArray(['waiting' => 1, 'on' => 1]);
});

it('says no money has moved yet when nothing is booked, and draws no host table', function () {
    adminFinanceHost('Ridgeline');

    adminFinancePage()->assertSee('No money has moved yet')->assertDontSee('Still to arrive');
});

it('does not run a query for every host or booking', function () {
    $count = function () {
        DB::flushQueryLog();
        DB::enableQueryLog();
        adminFinancePage();

        return count(DB::getQueryLog());
    };

    adminFinanceBooking(adminFinanceHost('First'), ['full_payment_due_at' => now()->subDay()], 500);
    $few = $count();

    foreach (range(1, 4) as $n) {
        adminFinanceBooking(adminFinanceHost("Host {$n}"), ['full_payment_due_at' => now()->subDays($n)], 500);
        adminFinanceBooking(adminFinanceHost("Other {$n}"), [], 500);
    }

    expect($count())->toBe($few);
});

it('puts Finance in the sidebar and on the phone bar, with Reviews behind More', function () {
    $html = $this->get('/admin?tab=finance')->assertOk()->getContent();

    expect($html)->toContain('dusk="tab-finance"')->toContain('dusk="mtab-finance"')->not->toContain('dusk="mtab-reviews"')
        ->and(Str::between($html, 'dusk="more-sheet"', 'dusk="more-logout"'))->toContain(route('admin.dashboard', ['tab' => 'reviews']));
    expect($html)->toMatch('/aria-current="page"\s+dusk="tab-finance"/');
});

it('puts a summary of the money on the overview, opening the finance page', function () {
    adminFinanceWorld();

    $page = adminFinancePage('overview')->assertSee('Host money')
        ->assertSee('Received this month')->assertSee('PHP 4,000')
        ->assertSee('Still to arrive')->assertSee('PHP 8,000')->assertSee('1 overdue');

    // both figures open the finance page, from inside the card rather than only from the sidebar
    $card = Str::between($page->html(), 'id="card-host-money"', '</section>');
    expect(substr_count($card, 'href="'.route('admin.dashboard', ['tab' => 'finance']).'"'))->toBe(2);
});

it('treats an address that names no section as the overview, finance included in the ones it knows', function () {
    expect(Dashboard::TABS)->toHaveKey('finance');

    adminFinancePage('nonsense')->assertSet('tab', 'overview');
    adminFinancePage('finance')->assertSet('tab', 'finance');
});
