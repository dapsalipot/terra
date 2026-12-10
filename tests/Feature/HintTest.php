<?php

use App\Livewire\Host\Payments;
use App\Livewire\Host\Trips\Create;
use App\Models\Place;
use App\Models\User;
use App\Services\RegistrationService;
use App\Support\Glossary;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/*
 * The "?" beside a word a new host or joiner may not know. It says what the Glossary says (the Help page's own line), opens where it
 * stands, and sits at the six places a newcomer first meets one of those words. What it does when it is tapped is in Browser/HintTest.
 */

/** The wizard on its pricing step, one stop and one date out, so the whole page is on screen. */
function hintPricingStep(): Testable
{
    return Livewire::actingAs(newWizardHost())->test(Create::class)
        ->call('addDestination', Place::factory()->create()->id)
        ->set('title', 'Hint Step Trip')
        ->set('departures', [['starts_at' => now()->addMonths(2)->toDateString(), 'ends_at' => '', 'capacity' => 9]])
        ->call('goToStep', 5);
}

it('shows the glossary line behind a button that says what it opens', function () {
    $html = Blade::render('<x-hint term="proof-window" />');
    $entry = Glossary::get('proof-window');

    expect($html)
        ->toContain('aria-label="About '.e($entry['term']).'"')
        ->toContain('aria-controls="hint-proof-window"')
        ->toContain('id="hint-proof-window"')
        // closed until it is tapped
        ->toContain('aria-expanded="false"')
        ->toContain('x-show="open"')
        ->toContain(e($entry['text']))
        // 44px to hit, whatever the 20px glyph
        ->toContain('h-11 w-11');
});

it('refuses a word the glossary does not have, so a typo shows up at once and not as an empty "?"', function () {
    expect(fn () => Blade::render('<x-hint term="proof-windows" />'))->toThrow(Exception::class, 'Unknown glossary term');
});

it('only asks the glossary for words it has', function () {
    $slugs = array_keys(Glossary::all());

    $asked = collect(File::allFiles(resource_path('views')))
        ->flatMap(function ($file) {
            preg_match_all('/<x-hint\s+term="([a-z-]+)"|<x-pricing\.section[^>]*\shint="([a-z-]+)"/', $file->getContents(), $found);

            return array_filter(array_merge($found[1], $found[2]));
        })
        ->unique()
        ->values();

    expect($asked)->not->toBeEmpty()
        ->and($asked->diff($slugs)->all())->toBe([]);
});

it('sits beside Confirming bookings, the proof window and the early-bird prices on the pricing step', function () {
    hintPricingStep()
        ->assertSeeHtml('dusk="hint-auto-confirm"')
        ->assertSeeHtml('dusk="hint-proof-window"')
        ->assertSeeHtml('dusk="hint-early-bird"')
        ->assertSee(Glossary::get('early-bird')['text']);
});

it('leaves the proof window out when the host confirms each booking, because there is no window then', function () {
    hintPricingStep()->set('confirmMode', 'manual')
        ->assertSeeHtml('dusk="hint-auto-confirm"')
        ->assertDontSeeHtml('dusk="hint-proof-window"');
});

it('sits beside Who can see this trip on the last step', function () {
    wizardAtReview(newWizardHost())
        ->assertSeeHtml('dusk="hint-visibility"')
        ->assertSee(Glossary::get('visibility')['text']);
});

it('sits beside Payout accounts', function () {
    Livewire::actingAs(User::factory()->host()->create())->test(Payments::class)->set('tab', 'accounts')
        ->assertSeeHtml('dusk="hint-payout-accounts"')
        ->assertSee(Glossary::get('payout-accounts')['text']);
});

it('ends the line that asks for proof on the booking page, and not a booking nobody has asked proof of yet', function () {
    Mail::fake();

    $held = app(RegistrationService::class)->register(journeyDeparture([], ['auto_confirm' => true]), journeyRegistration())->reservation;
    $this->get(route('reservations.show', ['token' => $held->public_token]))
        ->assertOk()
        ->assertSeeHtml('dusk="hint-proof-of-payment"')
        ->assertSee(Glossary::get('proof-of-payment')['text']);

    // a request the host has not answered: nothing to prove yet
    $this->get(route('reservations.show', ['token' => journeyBooking()->public_token]))
        ->assertOk()
        ->assertDontSeeHtml('dusk="hint-proof-of-payment"');
});
