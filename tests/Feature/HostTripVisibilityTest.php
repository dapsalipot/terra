<?php

use App\Livewire\Host\Trips\Index as HostTripsIndex;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\User;
use App\Services\ModerationService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Str;
use Livewire\Livewire;

/*
 * Who can find a trip, changed from My trips: one control on each offering that writes all of its schedules at
 * once, and a chip on each schedule that says so when the trip is not listed to everyone.
 */

/** `$schedules` published trips of `$host` that share a group, as My trips shows one offering, each with a date to run. */
function myTripsOffering(User $host, int $schedules = 2, array $attrs = []): Collection
{
    $group = Str::uuid()->toString();

    return Collection::times($schedules, function ($n) use ($host, $group, $attrs) {
        $trip = Trip::factory()->published()->create($attrs + [
            'host_id' => $host->id,
            'trip_group_id' => $group,
            'title' => 'Pulag Sunrise',
        ]);
        TripDeparture::factory()->for($trip)->create(['starts_at' => now()->addWeeks($n)]);

        return $trip;
    });
}

/** What the schedules of `$group` say about who can find them, as [visibilities, opening dates], each de-duplicated. */
function myTripsListing(string $group): array
{
    $trips = Trip::where('trip_group_id', $group)->get();

    return [
        $trips->pluck('visibility')->unique()->values()->all(),
        $trips->map(fn ($t) => $t->public_at?->toDateTimeString())->unique()->values()->all(),
    ];
}

/**
 * An offering of two dates, the one that already ran and the one still to come, so that the Past tab shows one of
 * them and Apply writes both. [the offering's group, the schedule the tab shows, the schedule it hides]
 */
function myTripsHalfHidden(User $host, string $title = 'Pulag Sunrise'): array
{
    $group = Str::uuid()->toString();
    $ran = Trip::factory()->published()->create(['host_id' => $host->id, 'trip_group_id' => $group, 'title' => $title]);
    TripDeparture::factory()->for($ran)->create(['starts_at' => now()->subWeek()]);
    $coming = Trip::factory()->published()->create(['host_id' => $host->id, 'trip_group_id' => $group, 'title' => $title]);
    TripDeparture::factory()->for($coming)->create(['starts_at' => now()->addWeek()]);

    return [$group, $ran, $coming];
}

/** The rows of the "Next departures" list on a host's page, as html. The cards further down the page say the same things, so only this list is read. */
function hostPageDepartureRows(string $html): array
{
    preg_match('#<section[^>]*dusk="upcoming".*?</section>#s', $html, $section);
    preg_match_all('#<li>.*?</li>#s', $section[0] ?? '', $rows);

    return $rows[0];
}

/** The row of the "Next departures" list that names `$trip`; null when the list does not. */
function hostPageDepartureRow(string $html, Trip $trip): ?string
{
    return collect(hostPageDepartureRows($html))->first(fn ($row) => str_contains($row, $trip->title));
}

it('sets one visibility on every schedule of an offering', function () {
    $host = newWizardHost();
    $offering = myTripsOffering($host, 3);
    $group = $offering->first()->trip_group_id;
    $neighbour = myTripsOffering($host);   // another offering of the same host, left alone

    Livewire::actingAs($host)->test(HostTripsIndex::class)->call('setVisibility', $group, 'followers:1w');

    [$visibility, $opens] = myTripsListing($group);

    // one shared opening date, a week out, rather than three that merely look alike
    expect($visibility)->toBe(['followers'])
        ->and($opens)->toHaveCount(1)
        ->and(Carbon::parse($opens[0])->between(now()->addDays(7)->subMinute(), now()->addDays(7)->addMinute()))->toBeTrue()
        ->and(myTripsListing($neighbour->first()->trip_group_id))->toBe([['public'], [null]]);
});

it('opens a followers-first window the preset length from now', function (string $window, string $opensAt) {
    $this->travelTo('2026-11-26 09:00:00');
    $host = newWizardHost();
    $group = myTripsOffering($host)->first()->trip_group_id;

    Livewire::actingAs($host)->test(HostTripsIndex::class)->call('setVisibility', $group, "followers:{$window}");

    expect(myTripsListing($group))->toBe([['followers'], [$opensAt]]);
})->with([
    '1 day' => ['1d', '2026-11-27 09:00:00'],
    '3 days' => ['3d', '2026-11-29 09:00:00'],
    '1 week' => ['1w', '2026-12-03 09:00:00'],
]);

it('clears the opening date for everyone and for link only', function () {
    $host = newWizardHost();
    $group = myTripsOffering($host, 2, ['visibility' => 'followers', 'public_at' => now()->addDays(3)])->first()->trip_group_id;
    $page = Livewire::actingAs($host)->test(HostTripsIndex::class);

    $page->call('setVisibility', $group, 'link');
    expect(myTripsListing($group))->toBe([['link'], [null]]);

    $page->call('setVisibility', $group, 'followers:3d')->call('setVisibility', $group, 'public');
    expect(myTripsListing($group))->toBe([['public'], [null]]);
});

it('takes a single-schedule offering by its solo key', function () {
    $host = newWizardHost();
    $one = Trip::factory()->published()->create(['host_id' => $host->id]);
    $beside = Trip::factory()->published()->create(['host_id' => $host->id]);

    Livewire::actingAs($host)->test(HostTripsIndex::class)->call('setVisibility', 'solo-'.$one->id, 'link');

    expect($one->fresh()->visibility)->toBe('link')->and($beside->fresh()->visibility)->toBe('public');
});

it('ignores a choice it does not offer', function (string $choice) {
    $host = newWizardHost();
    // followers first with a date, so that accepting any of these would change the visibility or lose the date
    $opens = now()->addDays(3);
    $group = myTripsOffering($host, 2, ['visibility' => 'followers', 'public_at' => $opens])->first()->trip_group_id;

    Livewire::actingAs($host)->test(HostTripsIndex::class)->call('setVisibility', $group, $choice);

    expect(myTripsListing($group))->toBe([['followers'], [$opens->toDateTimeString()]]);
})->with(['', 'bogus', 'followers', 'followers:', 'followers:2w', 'followers:1D', 'public:1d', 'link:3d', 'Link', ' link']);

it('ignores a group that belongs to another host', function () {
    $host = newWizardHost();
    $offering = myTripsOffering($host);
    $solo = Trip::factory()->published()->create(['host_id' => $host->id]);
    $other = newWizardHost();

    Livewire::actingAs($other)->test(HostTripsIndex::class)
        ->call('setVisibility', $offering->first()->trip_group_id, 'link')
        ->call('setVisibility', 'solo-'.$solo->id, 'followers:1w');

    expect(myTripsListing($offering->first()->trip_group_id))->toBe([['public'], [null]])
        ->and($solo->fresh()->visibility)->toBe('public');
});

it('shows the chip to the trip\'s host and to nobody else', function () {
    $this->travelTo('2026-11-26 09:00:00');
    $trip = Trip::factory()->published()->linkOnly()->create();
    $chip = fn (Trip $t) => trim(Blade::render('<x-visibility-chip :trip="$t" />', ['t' => $t]));

    // the guest first, then a signed-in stranger, then the host: actingAs() holds for the rest of the test
    expect($chip($trip))->toBe('');

    $this->actingAs(User::factory()->create());
    expect($chip($trip))->toBe('');

    $this->actingAs($trip->host);
    expect($chip($trip))->toContain('Link only')
        ->and($chip(Trip::factory()->published()->followersFirst(now()->addDays(3))->create(['host_id' => $trip->host_id])))
        ->toContain('Followers first until 29 Nov');
});

it('has no chip for a trip that everyone can find', function () {
    $open = Trip::factory()->published()->create();
    $opened = Trip::factory()->published()->followersFirst(now()->subHour())->create(['host_id' => $open->host_id]);   // window already over

    $this->actingAs($open->host);

    foreach ([$open, $opened] as $trip) {
        expect(trim(Blade::render('<x-visibility-chip :trip="$t" />', ['t' => $trip])))->toBe('');
    }
});

it('names the day a followers-first window ends in Manila, not on the server clock', function () {
    // 18:00 UTC on the 29th is already 02:00 on the 30th in the Philippines
    $this->travelTo(Carbon::parse('2026-11-25 00:00:00', 'UTC'));
    $trip = Trip::factory()->published()->followersFirst(Carbon::parse('2026-11-29 18:00:00', 'UTC'))->create();
    $this->actingAs($trip->host);

    expect(trim(Blade::render('<x-visibility-chip :trip="$t" />', ['t' => $trip->fresh()])))->toContain('Followers first until 30 Nov');
});

it('has no chip for a taken-down trip, which nobody can find however it was listed', function () {
    $trip = Trip::factory()->published()->linkOnly()->create();
    $chip = fn () => trim(Blade::render('<x-visibility-chip :trip="$t" />', ['t' => $trip->fresh()]));
    $this->actingAs($trip->host);

    // the control: it is there while the trip is up
    expect($chip())->toContain('Link only');

    app(ModerationService::class)->unpublish($trip);

    expect($chip())->toBe('');
});

it('puts the chip on the trip card and the trip tile for the host only', function () {
    $trip = Trip::factory()->published()->linkOnly()->create();
    $render = fn (string $component) => Blade::render("<x-{$component} :trip=\"\$t\" />", ['t' => $trip->fresh()]);

    expect($render('trip-card'))->not->toContain('Link only')
        ->and($render('trip-tile'))->not->toContain('Link only');

    $this->actingAs($trip->host);

    expect($render('trip-card'))->toContain('Link only')
        ->and($render('trip-tile'))->toContain('Link only');
});

it('shows the chip on the host\'s own page and not to a visitor', function () {
    $host = newWizardHost();
    $trip = Trip::factory()->published()->linkOnly()->create(['host_id' => $host->id, 'title' => 'Hidden Ridge Walk']);

    $this->get(route('hosts.show', $host))->assertDontSee('Link only')->assertDontSee($trip->title);

    $this->actingAs($host)->get(route('hosts.show', $host))->assertSee('Link only')->assertSee($trip->title);
});

it('says how a trip is listed on its row in the host\'s next departures, to the host and to nobody else', function () {
    $this->travelTo('2026-11-26 09:00:00');
    $host = newWizardHost();
    $link = Trip::factory()->published()->linkOnly()->create(['host_id' => $host->id, 'title' => 'Hidden Ridge Walk']);
    $early = Trip::factory()->published()->followersFirst(now()->addDays(3))->create(['host_id' => $host->id, 'title' => 'Early Bird Hike']);
    $open = Trip::factory()->published()->create(['host_id' => $host->id, 'title' => 'Open Summit Climb']);
    foreach ([$link, $early, $open] as $week => $trip) {
        TripDeparture::factory()->for($trip)->create(['starts_at' => now()->addWeeks($week + 1)]);
    }
    $follower = User::factory()->create();
    $follower->follow($host);
    $page = fn () => $this->get(route('hosts.show', $host))->getContent();

    // A visitor is shown the one trip anyone can find, and it carries nothing about how it is listed.
    $guest = $page();
    expect(hostPageDepartureRows($guest))->toHaveCount(1)
        ->and(hostPageDepartureRow($guest, $open))->not->toContain('Link only')->not->toContain('Followers first');

    // A follower is also shown the head start, and still not told how the host listed it.
    $this->actingAs($follower);
    $member = $page();
    expect(hostPageDepartureRows($member))->toHaveCount(2)
        ->and(hostPageDepartureRow($member, $early))->not->toBeNull()->not->toContain('Followers first');

    // The host sees all three, and the two that are not for everyone say so in the list itself, where they head their own page.
    $this->actingAs($host);
    $owner = $page();
    expect(hostPageDepartureRows($owner))->toHaveCount(3)
        ->and(hostPageDepartureRow($owner, $link))->toContain('Link only')
        ->and(hostPageDepartureRow($owner, $early))->toContain('Followers first until 29 Nov')
        ->and(hostPageDepartureRow($owner, $open))->not->toContain('Link only')->not->toContain('Followers first');
});

it('says how each offering is listed on its own button, and flags only a schedule that differs', function () {
    $host = newWizardHost();
    [$first, $second] = myTripsOffering($host, 2, ['title' => 'Mount Pulag Traverse']);
    $first->update(['visibility' => 'link']);
    $solo = Trip::factory()->published()->followersFirst()->create(['host_id' => $host->id]);
    $group = $first->trip_group_id;

    // One offering is open at a time, so each is looked at in turn.
    $page = Livewire::actingAs($host)->test(HostTripsIndex::class)->set('filter', 'all')->set('open', $group)
        // the two schedules are listed differently, so the one that is link only says so itself, and the public one says nothing
        ->assertSeeHtml('dusk="chip-'.$first->id.'"')
        ->assertDontSeeHtml('dusk="chip-'.$second->id.'"')
        // one choice group per offering, named for what it reaches, with each choice once and the three windows under Followers first
        ->assertSeeHtml('dusk="visibility-'.$group.'"')
        ->assertSeeHtml('aria-label="Who can see it, for all 2 schedules of Mount Pulag Traverse"')
        ->assertSeeHtmlInOrder([
            'value="public"',
            'value="followers:1d"',
            'value="followers:3d"',
            'value="followers:1w"',
            'value="link"',
        ]);

    $text = fn (string $dusk) => preg_replace('/\s+/', ' ', trim(strip_tags(Str::between($page->html(), 'dusk="'.$dusk.'"', '</button>'))));

    expect($text('visibility-state-'.$group))->toContain('Differs by schedule');

    // an offering whose schedules agree says it once, on its button, and not again on every row
    $page->set('open', 'solo-'.$solo->id)
        ->assertDontSeeHtml('dusk="chip-'.$solo->id.'"')
        ->assertSeeHtml('dusk="visibility-solo-'.$solo->id.'"');

    expect($text('visibility-state-solo-'.$solo->id))->toContain('Followers first until');
});

it('says Everyone on the button of an offering listed to everyone', function () {
    $host = newWizardHost();
    $group = myTripsOffering($host)->first()->trip_group_id;

    $html = Livewire::actingAs($host)->test(HostTripsIndex::class)->html();

    expect(preg_replace('/\s+/', ' ', strip_tags(Str::between($html, 'dusk="visibility-state-'.$group.'"', '</button>'))))
        ->toContain('Who can see it Everyone');
});

it('holds a pick in the choices and applies it only from the Apply button', function () {
    $host = newWizardHost();
    $group = myTripsOffering($host, 2, ['title' => 'Mount Pulag Traverse'])->first()->trip_group_id;
    $solo = Trip::factory()->published()->create(['host_id' => $host->id]);

    $page = Livewire::actingAs($host)->test(HostTripsIndex::class)->set('filter', 'all')->set('open', $group)
        // On Windows and Linux every arrow key on a radio group changes the pick, so a control that saved on
        // change would flip a private trip to Everyone on a stray keystroke. It only holds the pick.
        ->assertDontSeeHtml('wire:change')
        ->assertSeeHtml('x-model="choice"')
        // One Apply per offering, off until something is picked, named for its offering, sending the pick and
        // then clearing it, so the choices never claim to be the state (the offering's button says that).
        ->assertSeeHtml('dusk="visibility-apply-'.$group.'"')
        ->assertSeeHtml('aria-label="Apply to all 2 schedules of Mount Pulag Traverse"')
        ->assertSeeHtml('type="button"')
        ->assertSeeHtml(':disabled="choice === \'\'"')
        ->assertSeeHtml("\$wire.setVisibility('{$group}', choice); choice = ''")
        // Each offering is its own morph unit, so a pick pending on one cannot carry onto another when the
        // open trip changes.
        ->assertSeeHtml('wire:key="offering-'.$group.'"')
        ->assertDontSeeHtml('wire:key="offering-solo-'.$solo->id.'"');

    $page->set('open', 'solo-'.$solo->id)
        ->assertSeeHtml('dusk="visibility-apply-solo-'.$solo->id.'"')
        ->assertSeeHtml("\$wire.setVisibility('solo-{$solo->id}', choice); choice = ''")
        ->assertSeeHtml('wire:key="offering-solo-'.$solo->id.'"')
        ->assertDontSeeHtml('wire:key="offering-'.$group.'"');
});

it('announces the new setting for a screen reader', function () {
    $this->travelTo('2026-11-26 09:00:00');
    $host = newWizardHost();
    $group = myTripsOffering($host, 2, ['title' => 'Mount Pulag Traverse'])->first()->trip_group_id;

    $page = Livewire::actingAs($host)->test(HostTripsIndex::class)
        // the live region is on the page from the start, empty, so there is something for the words to arrive in
        ->assertSeeHtml('role="status" aria-live="polite"')
        ->assertSetStrict('announcement', '');

    $page->call('setVisibility', $group, 'link')
        ->assertSet('announcement', 'Who can see all 2 schedules of Mount Pulag Traverse: Link only.')
        ->assertSeeHtml('>Who can see all 2 schedules of Mount Pulag Traverse: Link only.</p>');

    $page->call('setVisibility', $group, 'followers:1w')
        ->assertSet('announcement', 'Who can see all 2 schedules of Mount Pulag Traverse: Followers first until 3 Dec.');

    $page->call('setVisibility', $group, 'public')
        ->assertSet('announcement', 'Who can see all 2 schedules of Mount Pulag Traverse: Everyone.');
});

it('announces nothing when a choice changed nothing', function () {
    $host = newWizardHost();
    $group = myTripsOffering($host)->first()->trip_group_id;

    Livewire::actingAs($host)->test(HostTripsIndex::class)->call('setVisibility', $group, 'bogus')->assertSetStrict('announcement', '');
    Livewire::actingAs(newWizardHost())->test(HostTripsIndex::class)->call('setVisibility', $group, 'link')->assertSetStrict('announcement', '');
});

it('names every schedule an offering\'s control reaches, the ones the tab hides included', function () {
    $host = newWizardHost();
    [$group] = myTripsHalfHidden($host);

    $page = Livewire::actingAs($host)->test(HostTripsIndex::class)->set('filter', 'past');

    // The header keeps counting what the tab shows, the one date, while Apply writes both: the choices say so
    // in words of their own rather than by the header's number.
    expect(preg_replace('/\s+/', ' ', strip_tags($page->html())))->toContain('1 schedule')->toContain('Applies to all 2 schedules of Pulag Sunrise.');

    foreach (['past', 'upcoming'] as $tab) {
        $page->set('filter', $tab)
            ->assertSeeHtml('dusk="visibility-'.$group.'"')
            ->assertSeeHtml('aria-label="Who can see it, for all 2 schedules of Pulag Sunrise"')
            ->assertSeeHtml('aria-label="Apply to all 2 schedules of Pulag Sunrise"');
    }
});

it('announces every schedule a change reached, the ones the tab hides included', function () {
    $host = newWizardHost();
    [$group, $ran, $coming] = myTripsHalfHidden($host);

    Livewire::actingAs($host)->test(HostTripsIndex::class)->set('filter', 'past')
        ->call('setVisibility', $group, 'link')
        ->assertSet('announcement', 'Who can see all 2 schedules of Pulag Sunrise: Link only.')
        ->assertSeeHtml('>Who can see all 2 schedules of Pulag Sunrise: Link only.</p>');

    // and it was true: the date the tab hid was written too
    expect($ran->fresh()->visibility)->toBe('link')->and($coming->fresh()->visibility)->toBe('link');
});

it('says this schedule for an offering of one', function () {
    $host = newWizardHost();
    $solo = Trip::factory()->published()->create(['host_id' => $host->id, 'title' => 'Sagada Echo Valley']);
    TripDeparture::factory()->for($solo)->create(['starts_at' => now()->addWeek()]);

    Livewire::actingAs($host)->test(HostTripsIndex::class)
        ->assertSeeHtml('aria-label="Who can see it, for this schedule of Sagada Echo Valley"')
        ->assertSeeHtml('aria-label="Apply to this schedule of Sagada Echo Valley"')
        ->call('setVisibility', 'solo-'.$solo->id, 'link')
        ->assertSet('announcement', 'Who can see this schedule of Sagada Echo Valley: Link only.');
});

it('changes the listing from the page', function () {
    $host = newWizardHost();
    $offering = myTripsOffering($host);
    $group = $offering->first()->trip_group_id;
    $button = fn ($page) => preg_replace('/\s+/', ' ', trim(strip_tags(Str::between($page->html(), 'dusk="visibility-state-'.$group.'"', '</button>'))));

    $page = Livewire::actingAs($host)->test(HostTripsIndex::class);
    expect($button($page))->toContain('Everyone');

    $page->call('setVisibility', $group, 'link');
    expect($button($page))->toContain('Link only');

    // every schedule was written, so they agree again and none is flagged on its own
    $page->assertDontSeeHtml('dusk="chip-'.$offering->first()->id.'"')->assertDontSeeHtml('dusk="chip-'.$offering->last()->id.'"');
    expect($offering->first()->fresh()->visibility)->toBe('link')->and($offering->last()->fresh()->visibility)->toBe('link');
});

it('offers the menu on the My trips page itself', function () {
    $host = newWizardHost();
    myTripsOffering($host);

    $this->actingAs($host)->get('/host/trips')->assertOk()->assertSee('Who can see it');
});

/*
 * ── Taken-down schedules ─────────────────────────────────────────────────────────────────
 * Nobody can find a taken-down trip whatever its listing says, so the menu neither offers nor claims anything
 * about one.
 */

it('offers no menu on an offering with no schedule still up', function () {
    $host = newWizardHost();
    $offering = myTripsOffering($host);
    $group = $offering->first()->trip_group_id;
    $page = fn () => Livewire::actingAs($host)->test(HostTripsIndex::class);

    $page()->assertSeeHtml('dusk="visibility-'.$group.'"');

    $offering->each(fn (Trip $trip) => app(ModerationService::class)->unpublish($trip));

    $page()->assertDontSeeHtml('dusk="visibility-'.$group.'"')
        ->assertDontSeeHtml('dusk="visibility-apply-'.$group.'"')
        ->assertDontSee('Who can see it');
});

it('changes and announces nothing for an offering with no schedule still up', function () {
    $host = newWizardHost();
    $group = ($offering = myTripsOffering($host))->first()->trip_group_id;
    // opened before the takedown, so this page still has the menu and its Apply still arrives
    $page = Livewire::actingAs($host)->test(HostTripsIndex::class);

    $offering->each(fn (Trip $trip) => app(ModerationService::class)->unpublish($trip));

    $page->call('setVisibility', $group, 'link')->assertSetStrict('announcement', '');
    expect(myTripsListing($group))->toBe([['public'], [null]]);
});

it('counts only the schedules still up in what the menu says it reaches', function () {
    $host = newWizardHost();
    $down = myTripsOffering($host, 3, ['title' => 'Mount Pulag Traverse'])->first();
    app(ModerationService::class)->unpublish($down);

    Livewire::actingAs($host)->test(HostTripsIndex::class)
        ->assertSeeHtml('aria-label="Who can see it, for all 2 schedules of Mount Pulag Traverse"')
        ->assertSeeHtml('aria-label="Apply to all 2 schedules of Mount Pulag Traverse"')
        ->call('setVisibility', $down->trip_group_id, 'link')
        ->assertSet('announcement', 'Who can see all 2 schedules of Mount Pulag Traverse: Link only.');

    // the taken-down one takes the choice too, unannounced, so it would come back listed like the rest
    expect(myTripsListing($down->trip_group_id)[0])->toBe(['link']);
});
