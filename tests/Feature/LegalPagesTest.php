<?php

use App\Models\User;

it('opens Privacy and Terms to a guest', function () {
    $this->get(route('privacy'))->assertOk()->assertSee('Privacy')->assertSee('How we count visits');
    $this->get(route('terms'))->assertOk()->assertSee('Terms and conditions')->assertSee('takes no cut and holds no money');
});

it('says in Privacy that visits are counted without keeping who they are', function () {
    $this->get(route('privacy'))->assertSee('without keeping who they are')
        ->assertSee('The counts hold no IP address')
        ->assertSee('different code the next day');
});

it('says in Privacy that maps come from Google', function () {
    $this->get(route('privacy'))->assertSee('maps are shown by Google')
        ->assertSee('Google, which shows the maps')
        ->assertDontSee('There are no advertising or tracking cookies.');
});

it('opens inside the console for a host and for staff', function () {
    $this->actingAs(User::factory()->create(['role' => 'host']))->get(route('terms'))->assertOk()->assertSee('Terms and conditions');
    $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('privacy'))->assertOk()->assertSee('Privacy');
});

it('is linked from the footer, the sign-up page and Help', function () {
    $this->get(route('trips.index'))->assertSee(route('privacy'), false)->assertSee(route('terms'), false);
    $this->get('/register?role=host')->assertSee(route('privacy'), false)->assertSee(route('terms'), false);
    $this->get(route('help'))->assertSee(route('privacy'), false)->assertSee(route('terms'), false);
});

it('tells people where to write only when an address is set', function () {
    config(['joinr.contact_email' => 'hello@joinr.test', 'joinr.premium_email' => null]);
    $this->get(route('privacy'))->assertSee('mailto:hello@joinr.test', false);

    config(['joinr.contact_email' => null, 'joinr.premium_email' => null]);
    $this->get(route('privacy'))->assertDontSee('mailto:', false);
});

it('states the free place limit from config', function () {
    config(['joinr.free_places' => 7]);

    $this->get(route('terms'))->assertSee('trips to 7 places at a time');
});

it('writes to admin@joinr.ph by default, on both pages', function () {
    $this->get(route('privacy'))->assertSee('mailto:admin@joinr.ph', false);
    $this->get(route('terms'))->assertSee('mailto:admin@joinr.ph', false);
});
