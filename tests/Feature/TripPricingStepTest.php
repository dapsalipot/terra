<?php

use App\Livewire\Host\Trips\Create;
use App\Models\Place;
use Illuminate\Support\Carbon;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

/*
 * Pricing is a step of its own: the price, how it is paid, the deadlines and the early-bird windows on a page apart from the trip's
 * name and photos. These cover what that page says and shows, and the words the schedule and the review find for a deadline.
 * What a price does once it is saved is in TripPricingTest, and the deadlines' storage in TripPayOnTripDayTest.
 */

/** The wizard on its pricing step, with a stop and a first date two months out, so a day count can land on the calendar. */
function pricingStep(array $set = []): Testable
{
    $wizard = Livewire::actingAs(newWizardHost())->test(Create::class)
        ->call('addDestination', Place::factory()->create()->id)
        ->set('title', 'Pricing Step Trip')
        ->set('departures', [['starts_at' => now()->addMonths(2)->toDateString(), 'ends_at' => '', 'capacity' => 9]])
        ->call('goToStep', 5);

    foreach ($set as $property => $value) {
        $wizard->set($property, $value);
    }

    return $wizard;
}

/** The first date of the form, as the page counts back from it. */
function firstTripDay(): Carbon
{
    return now()->addMonths(2)->startOfDay();
}

it('puts the pricing on a page of its own, apart from the trip step', function () {
    pricingStep()
        ->assertSeeHtml('dusk="pricing"')
        ->assertSee('Price per person')->assertSee('How joiners pay')->assertSee('Payment deadlines')->assertSee('Early-bird prices')
        ->assertSee('What joiners see')
        ->assertSeeHtml('dusk="trip-price"')
        ->call('goToStep', 2)
        ->assertDontSeeHtml('dusk="pricing"')
        ->assertDontSeeHtml('dusk="trip-price"')
        ->assertDontSee('Price per person')
        ->assertSeeHtml('dusk="trip-title"');
});

it('lets the review send a host back to the pricing step to change a figure', function () {
    wizardAtReview(newWizardHost())
        ->assertSeeHtml('dusk="edit-step-5"')
        ->call('goToStep', 5)
        ->assertSet('step', 5)
        ->assertSeeHtml('dusk="pricing"');
});

it('shows which way it is paid, and what holds a place when it is a down payment', function () {
    $html = pricingStep(['price' => '2000'])->html();

    expect($html)->toMatch('/aria-pressed="true"\s+dusk="pay-full"/')
        ->and($html)->toMatch('/aria-pressed="false"\s+dusk="pay-deposit"/')
        ->and($html)->not->toContain('How much holds a place');

    $html = pricingStep(['price' => '2000', 'deposit' => '600'])->html();

    expect($html)->toMatch('/aria-pressed="true"\s+dusk="pay-deposit"/')
        ->and($html)->toMatch('/aria-pressed="true"\s+dusk="deposit-30"/')
        ->and($html)->toMatch('/aria-pressed="false"\s+dusk="deposit-20"/')
        ->and($html)->toContain('How much holds a place')
        ->and($html)->toContain('PHP 400')->toContain('PHP 1,000');
});

it('says at once that a down payment cannot be more than the price', function () {
    // unescaped: the apostrophe is in the template as typed
    pricingStep(['price' => '2000', 'deposit' => '3000'])
        ->assertSee("A down payment can't be more than the full price of PHP 2,000.", false);

    pricingStep(['price' => '2000', 'deposit' => '500'])
        ->assertDontSee("A down payment can't be more than", false)
        ->assertSee('to hold a place, then')->assertSee('PHP 1,500');
});

it('asks about the down payment deadline only when there is a down payment', function () {
    pricingStep(['price' => '2000'])
        ->assertDontSeeHtml('dusk="terms-downpayment"')
        ->assertSee('Full payment due')->assertDontSee('Balance due')
        ->set('deposit', '500')
        ->assertSeeHtml('dusk="terms-downpayment"')
        ->assertSee('Down payment due')->assertSee('Balance due')->assertDontSee('Full payment due');
});

it('offers the picks for each way of counting a deadline', function () {
    $hours = pricingStep(['price' => '2000', 'fullDueMode' => 'relative', 'confirmMode' => 'manual'])->html();
    expect($hours)->toContain('dusk="full-hours-72"')->toContain('dusk="full-hours"')->toContain('1 week')
        ->and($hours)->toContain('Counted from the moment you accept someone');

    $days = pricingStep(['price' => '2000', 'fullDueMode' => 'before', 'fullDueDays' => '14'])->html();
    expect($days)->toContain('dusk="full-days"')->toContain('dusk="full-days-30"')
        ->and($days)->toMatch('/aria-pressed="true"\s+dusk="full-days-14"/');

    pricingStep(['price' => '2000', 'fullDueMode' => 'tripday'])->assertSeeHtml('dusk="full-tripday-note"');
});

it('turns a typed number of hours into days where it can, and says what it comes to', function () {
    pricingStep(['price' => '2000', 'fullDueMode' => 'relative', 'fullDueHours' => '72', 'confirmMode' => 'manual'])
        ->assertSee('3 days')->assertSee('from the moment you accept someone')
        ->set('fullDueHours', '36')
        ->assertSee('36 hours');
});

it('words each deadline as the schedule and the review read it', function () {
    $day = firstTripDay();
    $wizard = pricingStep(['downpaymentDueMode' => 'relative', 'downpaymentDueHours' => '48', 'fullDueMode' => 'before', 'fullDueDays' => '7', 'confirmMode' => 'manual']);
    $form = $wizard->instance();

    expect($form->dueWords('downpayment'))->toBe('within 2 days of your go-ahead')
        ->and($form->dueWords('full'))->toBe('7 days before the trip ('.$day->copy()->subDays(7)->format('j M').')');

    $wizard->set('downpaymentDueMode', 'tripday')->set('fullDueMode', 'none');

    expect($wizard->instance()->dueWords('downpayment'))->toBe('on trip day')
        ->and($wizard->instance()->dueWords('full'))->toBe('no deadline');

    // a mode with nothing in it yet is no deadline, not a sentence with a hole in it
    $wizard->set('fullDueMode', 'before')->set('fullDueDays', '');
    expect($wizard->instance()->dueWords('full'))->toBe('no deadline');

    $wizard->set('fullDueDays', '1');
    expect($wizard->instance()->dueWords('full'))->toStartWith('1 day before the trip');
});

it('counts a deadline back from the first date, and from nothing while there is no date', function () {
    $day = firstTripDay();
    $form = pricingStep()->instance();

    expect($form->dayBefore('30'))->toBe($day->copy()->subDays(30)->format('j M'))
        ->and($form->dayBefore('0'))->toBe($day->format('j M'))
        ->and($form->dayBefore(''))->toBeNull()
        ->and($form->dayBefore('soon'))->toBeNull()
        ->and($form->dayBefore('-3'))->toBeNull();

    $undated = Livewire::actingAs(newWizardHost())->test(Create::class)->call('goToStep', 5);

    expect($undated->instance()->dayBefore('30'))->toBeNull()
        ->and($undated->set('fullDueMode', 'before')->set('fullDueDays', '30')->instance()->dueWords('full'))->toBe('30 days before the trip');
});

it('refuses to word a deadline it does not have', function () {
    pricingStep()->instance()->dueWords('refund');
})->throws(HttpException::class);

it('adds, shows and removes an early-bird window', function () {
    $wizard = pricingStep(['price' => '2000'])
        ->assertSee('Add an early-bird rate')->assertSeeHtml('dusk="add-tier"')
        ->assertDontSeeHtml('dusk="tier-0"')
        ->call('addTier')
        ->assertSeeHtml('dusk="tier-0"')->assertSeeHtml('dusk="tier-0-label"')->assertSeeHtml('dusk="tier-0-amount"')
        ->assertSeeHtml('dusk="tier-0-until"')->assertSeeHtml('dusk="tier-0-until-30"')
        ->assertSee('Add another window')->assertSee('Starts when booking opens');

    $wizard->call('removeTier', 0)->assertDontSeeHtml('dusk="tier-0"')->assertSee('Add an early-bird rate');
});

it('lines the windows up as the price a joiner meets, each day counted back, then the regular price', function () {
    $day = firstTripDay();
    $wizard = pricingStep(['price' => '4500', 'priceTiers' => [
        ['label' => 'Early bird', 'amount' => '3800', 'from_days' => '', 'until_days' => '30'],
        ['label' => 'Last call', 'amount' => '4900', 'from_days' => '7', 'until_days' => '0'],
        ['label' => '', 'amount' => '1000', 'from_days' => '', 'until_days' => '10'],     // no name: not a window yet
        ['label' => 'No price', 'amount' => '', 'from_days' => '', 'until_days' => '10'],  // no price: not one either
    ]]);

    expect($wizard->instance()->priceLadder())->toBe([
        ['name' => 'Early bird', 'amount' => 3800.0, 'when' => 'until 30 days before the trip ('.$day->copy()->subDays(30)->format('j M').')'],
        ['name' => 'Last call', 'amount' => 4900.0, 'when' => 'from 7 days before the trip ('.$day->copy()->subDays(7)->format('j M').') until the trip'],
        ['name' => 'Regular price', 'amount' => 4500.0, 'when' => 'all other days'],
    ]);

    $wizard->assertSeeHtml('dusk="price-ladder"')->assertSee('Early bird')->assertSee('PHP 3,800')->assertSee('Regular price')->assertSee('All other days');
});

it('has no ladder to show while there is no window, since then there is the one price', function () {
    $wizard = pricingStep(['price' => '4500']);

    expect($wizard->instance()->priceLadder())->toBe([]);
    $wizard->assertDontSeeHtml('dusk="price-ladder"')->assertDontSee('Regular price');
});

it('shows the price, the pieces and where they go in the schedule joiners will see', function () {
    pricingStep(['price' => '2000', 'deposit' => '500', 'downpaymentDueMode' => 'tripday', 'fullDueMode' => 'none'])
        ->assertSeeHtml('dusk="payment-statement"')
        ->assertSee('What joiners see')
        ->assertSee('PHP 2,000')->assertSee('PHP 500')->assertSee('PHP 1,500')
        ->assertSee('Down payment')->assertSee('Balance')->assertSee('Total per person')
        ->assertSee('on trip day')->assertSee('no deadline')
        ->assertSee('Pricing Step Trip');
});

it('names what is in the price beside the figure', function () {
    pricingStep(['price' => '2000', 'inclusions' => [
        ['label' => 'Guide', 'note' => '', 'image' => null],
        ['label' => '', 'note' => '', 'image' => null],
        ['label' => 'Permits', 'note' => '', 'image' => null],
    ]])
        ->assertSee('In the price')->assertSee('Guide')->assertSee('Permits');

    pricingStep(['price' => '2000', 'inclusions' => [['label' => '', 'note' => '', 'image' => null]]])
        ->assertDontSee('In the price');
});

it('summarises the pricing on the review, where a deadline and a window read as the host set them', function () {
    $review = wizardAtReview(newWizardHost())
        ->set('deposit', '200')
        ->set('downpaymentDueMode', 'tripday')
        ->set('fullDueMode', 'before')->set('fullDueDays', '7')
        ->set('priceTiers', [['label' => 'Early bird', 'amount' => '500', 'from_days' => '', 'until_days' => '30']]);

    $review->assertSee('Pricing')
        ->assertSee('PHP 600')->assertSee('Down payment')->assertSee('PHP 200')->assertSee('Balance')->assertSee('PHP 400')
        ->assertSee('On trip day')->assertSee('7 days before the trip')
        ->assertSee('Early-bird prices')->assertSee('Early bird')->assertSee('PHP 500')->assertSee('Regular price')
        ->assertSeeHtml('dusk="review-price"')->assertSeeHtml('dusk="review-ladder"');

    // a plain price reads as what it is
    wizardAtReview(newWizardHost())
        ->assertSee('In full')->assertSee('No deadline')
        ->assertDontSee('Early-bird prices')->assertDontSeeHtml('dusk="review-ladder"');
});

it('takes a host back to the pricing step when publishing finds the price missing', function () {
    wizardAtReview(newWizardHost())
        ->set('price', '')
        ->call('publish')
        ->assertHasErrors(['price'])
        ->assertSet('step', 5);
});

it('asks for the price and the deadlines on the pricing step, not on the trip step', function () {
    pricingStep()
        ->set('price', '')
        ->call('goToStep', 2)
        ->call('next')
        ->assertHasNoErrors()
        ->assertSet('step', 3)
        ->call('goToStep', 5)
        ->call('next')
        ->assertHasErrors(['price'])
        ->assertSet('step', 5);
});
