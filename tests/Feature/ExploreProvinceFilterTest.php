<?php

use App\Livewire\Trips\Index;
use App\Models\Place;
use App\Models\Trip;
use App\Models\User;
use Livewire\Livewire;

/*
 * Explore narrowed to one province: the select in its filter bar, and the `?province=` link the Your
 * Philippines map offers for a province not visited yet, which may well have no trips at all.
 */

/** A trip anyone can find, at a place in `$province`. */
function exploreTrip(string $province, string $title = 'Weekend Away'): Trip
{
    return Trip::factory()->published()->create(['title' => $title, 'place_id' => Place::factory()->inProvince($province)]);
}

function exploreDom(string $html): DOMXPath
{
    $document = new DOMDocument;
    $document->loadHTML('<?xml encoding="utf-8">'.$html, LIBXML_NOERROR);

    return new DOMXPath($document);
}

/** @return array<string, string> the province select as the page draws it: value => label, in order */
function exploreOptions(string $html): array
{
    $options = [];
    foreach (exploreDom($html)->query('//select[@aria-label="Filter by province"]/option') as $option) {
        $options[$option->getAttribute('value')] = trim($option->textContent);
    }

    return $options;
}

/** Gives `$trip` a second stop after its own place, at a new place in `$province`. */
function exploreAddStop(Trip $trip, string $province): void
{
    $trip->syncDestinations([
        ['place_id' => $trip->place_id],
        ['place_id' => Place::factory()->inProvince($province)->create()->id],
    ]);
}

/** Where the empty state's way back goes; null when it is not on the page. */
function exploreWayBack(string $html): ?string
{
    return exploreDom($html)->query('//a[normalize-space()="See all trips"]/@href')->item(0)?->nodeValue;
}

it('filters Explore to one province', function () {
    $palawan = exploreTrip('palawan');
    exploreTrip('benguet');

    Livewire::test(Index::class, ['province' => 'palawan'])
        ->assertViewHas('trips', fn ($p) => $p->pluck('id')->all() === [$palawan->id]);
});

it('reads the province from the address the map links to', function () {
    exploreTrip('palawan', 'Lagoon Hopping');
    exploreTrip('benguet', 'Summit Sunrise');

    $this->get(route('trips.index', ['province' => 'palawan']))
        ->assertOk()
        ->assertSee('Lagoon Hopping')
        ->assertDontSee('Summit Sunrise');
});

it('ignores an unknown province and shows everything', function () {
    exploreTrip('palawan');
    exploreTrip('benguet');

    $page = Livewire::withQueryParams(['province' => 'atlantis'])->test(Index::class)
        ->assertViewHas('trips', fn ($p) => $p->count() === 2);

    expect(exploreOptions($page->html()))->not->toHaveKey('atlantis');
});

it('keeps the plain empty state for an unknown province', function () {
    // Nothing is listed at all, so the empty state is on show, and it must not name a place.
    $page = Livewire::withQueryParams(['province' => 'atlantis'])->test(Index::class)
        ->assertSee('Be the first to host a trip here')
        ->assertDontSee('No trips match');

    expect(exploreWayBack($page->html()))->toBeNull();
});

it('only offers provinces that have a listed trip, in the order the map lists them', function () {
    // Made out of order, to see them come back in the catalogue's.
    exploreTrip('palawan');
    exploreTrip('benguet');
    exploreTrip('palawan'); // a second trip is still one option

    Trip::factory()->create(['place_id' => Place::factory()->inProvince('cebu')]); // still a draft
    Trip::factory()->published()->linkOnly()->create(['place_id' => Place::factory()->inProvince('bohol')]);
    Place::factory()->inProvince('iloilo')->create(); // a place no trip goes to
    Trip::factory()->published()->create(); // a place with no province, like any abroad
    // Abroad, whatever its province column says: the map does not count it either.
    Trip::factory()->published()->create(['place_id' => Place::factory()->create(['country' => 'Japan', 'province' => 'leyte'])]);

    $page = Livewire::test(Index::class);

    expect(exploreOptions($page->html()))->toBe(['' => 'All provinces', 'benguet' => 'Benguet', 'palawan' => 'Palawan']);
    // The list changes as provinces are picked, and a browser only keeps the right one picked if each is keyed.
    $page->assertSeeHtml('wire:key="province-benguet"')->assertSeeHtml('wire:key="province-palawan"');
});

it('keeps unlisted trips out when filtering', function () {
    $open = exploreTrip('palawan');
    exploreTrip('benguet');
    Trip::factory()->published()->linkOnly()->create(['place_id' => Place::factory()->inProvince('palawan')]);
    $early = Trip::factory()->published()->followersFirst()->create(['place_id' => Place::factory()->inProvince('ifugao')]);
    $follower = User::factory()->create();
    $follower->follow($early->host);

    $guest = Livewire::test(Index::class, ['province' => 'palawan'])
        ->assertViewHas('trips', fn ($p) => $p->pluck('id')->all() === [$open->id]);
    expect(exploreOptions($guest->html()))->not->toHaveKey('ifugao');

    // A follower is listed the early trip, so they are offered its province before they pick it.
    $member = Livewire::actingAs($follower)->test(Index::class);
    expect(exploreOptions($member->html()))->toHaveKey('ifugao');
    $member->set('province', 'ifugao')
        ->assertViewHas('trips', fn ($p) => $p->pluck('id')->all() === [$early->id]);
});

it('finds a trip by a later stop as well as by its own place, and offers that province', function () {
    $run = exploreTrip('benguet', 'Two Province Run');
    exploreAddStop($run, 'batanes');
    exploreTrip('palawan');

    // Offered before anyone picks it, with only a second stop there.
    expect(exploreOptions(Livewire::test(Index::class)->html()))
        ->toBe(['' => 'All provinces', 'batanes' => 'Batanes', 'benguet' => 'Benguet', 'palawan' => 'Palawan']);

    foreach (['batanes', 'benguet'] as $province) {
        Livewire::test(Index::class, ['province' => $province])
            ->assertViewHas('trips', fn ($p) => $p->pluck('id')->all() === [$run->id]);
    }
});

it('keeps unlisted trips out when a later stop is what puts them in a province', function () {
    $link = Trip::factory()->published()->linkOnly()->create(['place_id' => Place::factory()->inProvince('benguet')]);
    exploreAddStop($link, 'batanes');
    $early = Trip::factory()->published()->followersFirst()->create(['place_id' => Place::factory()->inProvince('benguet')]);
    exploreAddStop($early, 'ifugao');
    $follower = User::factory()->create();
    $follower->follow($early->host);

    expect(exploreOptions(Livewire::test(Index::class)->html()))->toBe(['' => 'All provinces']);
    foreach (['batanes', 'ifugao'] as $province) {
        Livewire::test(Index::class, ['province' => $province])->assertViewHas('trips', fn ($p) => $p->total() === 0);
    }

    // The follower is listed the early trip, by either of its provinces, and still not the link-only one.
    $member = Livewire::actingAs($follower)->test(Index::class);
    expect(exploreOptions($member->html()))->toBe(['' => 'All provinces', 'benguet' => 'Benguet', 'ifugao' => 'Ifugao']);
    $member->set('province', 'ifugao')->assertViewHas('trips', fn ($p) => $p->pluck('id')->all() === [$early->id]);
});

it('keeps a picked province with nothing listed in the select, and says so with a way back', function () {
    exploreTrip('benguet');
    // Reachable by its link and nothing else, so Batanes has nothing to show.
    Trip::factory()->published()->linkOnly()->create(['place_id' => Place::factory()->inProvince('batanes')]);

    $page = Livewire::withQueryParams(['province' => 'batanes'])->test(Index::class)
        ->assertViewHas('trips', fn ($p) => $p->total() === 0)
        ->assertSee('Be the first to host in Batanes')
        ->assertDontSee('No trips match');

    expect(exploreOptions($page->html()))->toBe(['' => 'All provinces', 'batanes' => 'Batanes', 'benguet' => 'Benguet'])
        ->and(exploreWayBack($page->html()))->toBe(route('trips.index'));

    // A province that does have a trip is named the same way when another filter is what leaves nothing.
    $page->set('province', 'benguet')->set('search', 'nothing like this')->assertSee('No trips match in Benguet yet.');
    expect(exploreWayBack($page->html()))->toBe(route('trips.index'));
});

it('sends a change of province back to the first page', function () {
    Livewire::test(Index::class)
        ->call('setPage', 2)
        ->set('province', 'palawan')
        ->assertSet('paginators.page', 1);
});
