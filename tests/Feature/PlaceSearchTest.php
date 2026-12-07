<?php

use App\Livewire\Host\Trips\Create;
use App\Livewire\Host\Trips\PlaceSearch;
use App\Models\Municipality;
use App\Models\Place;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

it('finds places from two letters, at most eight, exact name first', function () {
    Place::factory()->count(12)->sequence(fn ($s) => ['name' => 'Mount Test '.$s->index])->create();
    $pulag = Place::factory()->create(['name' => 'Pulag']);

    Livewire::actingAs(newWizardHost())->test(PlaceSearch::class, ['chosen' => []])
        ->set('q', 'p')->assertDontSee('Pulag')
        ->set('q', 'pu')->assertSee('Pulag')
        ->set('q', 'mount test')->assertViewHas('results', fn ($r) => $r->count() === 8);
});

it('puts the exact name first, then the names that start with it', function () {
    Place::factory()->create(['name' => 'North Pulag Ridge']);
    Place::factory()->create(['name' => 'Pulag Summit']);
    $exact = Place::factory()->create(['name' => 'Pulag']);

    Livewire::actingAs(newWizardHost())->test(PlaceSearch::class, ['chosen' => []])
        ->set('q', 'pulag')
        ->assertViewHas('results', fn ($r) => $r->pluck('name')->all() === ['Pulag', 'Pulag Summit', 'North Pulag Ridge'] && $r->first()->is($exact));
});

it('leaves out the places already on the trip', function () {
    $ulap = Place::factory()->create(['name' => 'Mt. Ulap']);

    Livewire::actingAs(newWizardHost())->test(PlaceSearch::class, ['chosen' => [$ulap->id]])->set('q', 'ulap')->assertDontSee('Mt. Ulap');
});

it('asks the database once, and loads no town per row', function () {
    Place::factory()->count(30)->create();
    $search = Livewire::actingAs(newWizardHost())->test(PlaceSearch::class, ['chosen' => []]);
    DB::enableQueryLog();
    $search->set('q', 'mount');

    expect(collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'from "places"'))->count())->toBe(1)
        ->and(collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'from "municipalities"'))->count())->toBeLessThanOrEqual(1);
});

it('reads an apostrophe, a percent sign and an underscore as text', function () {
    $kapitan = Place::factory()->create(['name' => "Kapitan's Peak"]);
    Place::factory()->count(3)->create();

    Livewire::actingAs(newWizardHost())->test(PlaceSearch::class, ['chosen' => []])
        ->set('q', "kapitan's")->assertSee("Kapitan's Peak")
        ->set('q', '%_')->assertViewHas('results', fn ($r) => $r->isEmpty())
        ->set('q', 'Peñablanca')->assertHasNoErrors();
});

it('hands a pick to the form, and offers the add form or an email', function () {
    $place = Place::factory()->create(['name' => 'Mt. Ulap']);

    Livewire::actingAs(newWizardHost())->test(PlaceSearch::class, ['chosen' => []])->set('q', 'ulap')
        ->assertSeeHtml('dusk="add-place-open"')->call('pick', $place->id)->assertDispatched('place-added', placeId: $place->id)
        ->assertSet('q', '');

    config(['joinr.allow_unlisted_places' => false]);
    Livewire::actingAs(newWizardHost())->test(PlaceSearch::class, ['chosen' => []])->set('q', 'ulap')
        ->assertDontSeeHtml('dusk="add-place-open"')->assertSee('Not on the list? Email')->assertSeeHtml('href="mailto:'.config('mail.from.address').'"');
});

it('offers the add form with nothing found, and shows nothing below two letters', function () {
    Livewire::actingAs(newWizardHost())->test(PlaceSearch::class, ['chosen' => []])
        ->assertDontSeeHtml('dusk="add-place-open"')
        ->set('q', 'p')->assertDontSeeHtml('dusk="add-place-open"')
        ->set('q', 'zzzz')->assertSeeHtml('dusk="add-place-open"')->assertSee('No places found');
});

it('says in words how many places it found, for a screen reader', function () {
    Place::factory()->create(['name' => 'Mt. Ulap']);
    Place::factory()->count(9)->sequence(fn ($s) => ['name' => 'Mount Test '.$s->index])->create();

    Livewire::actingAs(newWizardHost())->test(PlaceSearch::class, ['chosen' => []])
        ->set('q', 'ulap')->assertSeeHtml('aria-live="polite"')->assertSeeText('1 place found')
        ->set('q', 'mount test')->assertSeeText('8 places shown');
});

it('shows a name with quotes as plain text, never inside a script', function () {
    $place = Place::factory()->create(['name' => "Kapitan's \"Peak\" x'+alert(1)+'"]);

    $html = Livewire::actingAs(newWizardHost())->test(PlaceSearch::class, ['chosen' => []])->set('q', 'kapitan')->html();
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="utf-8">'.$html);
    $button = (new DOMXPath($dom))->query("//button[@dusk='place-option-{$place->id}']")->item(0);

    // getAttribute() decodes entities, as the browser does before Alpine runs an expression.
    expect($button)->not->toBeNull()
        ->and($button->textContent)->toContain("Kapitan's \"Peak\"")
        ->and($button->getAttribute('wire:click'))->toBe("pick({$place->id})")
        ->and($button->hasAttribute('x-show'))->toBeFalse()
        ->and($button->hasAttribute('data-search'))->toBeFalse();
});

it('loads only the places on the trip into the wizard', function () {
    Place::factory()->count(30)->create();
    $stop = Place::factory()->create();

    Livewire::actingAs(newWizardHost())->test(Create::class)->call('addDestination', $stop->id)
        ->assertViewHas('places', fn ($places) => $places->pluck('id')->all() === [$stop->id]);
});

it('adds a picked place to the wizard as a stop, once', function () {
    $place = Place::factory()->create(['name' => 'Mt. Ulap']);

    Livewire::actingAs(newWizardHost())->test(Create::class)
        ->dispatch('place-added', placeId: $place->id)->dispatch('place-added', placeId: $place->id)
        ->assertCount('destinations', 1)->assertSet('destinations.0.place_id', $place->id);
});

it('finds a place by the town or the province it is in, not only by its own name', function () {
    $malay = Municipality::factory()->inProvince('aklan')->create(['name' => 'Malay']);
    $sanJuan = Municipality::factory()->inProvince('la-union')->create(['name' => 'San Juan']);
    $boracay = Place::factory()->inMunicipality($malay)->create(['name' => 'Boracay', 'category' => 'island']);
    $urbiztondo = Place::factory()->inMunicipality($sanJuan)->create(['name' => 'Urbiztondo Beach', 'category' => 'surf']);
    Place::factory()->inProvince('benguet')->create(['name' => 'Mount Ulap']);

    Livewire::actingAs(newWizardHost())->test(PlaceSearch::class, ['chosen' => []])
        ->set('q', 'malay')->assertViewHas('results', fn ($r) => $r->pluck('id')->all() === [$boracay->id])
        ->set('q', 'la union')->assertViewHas('results', fn ($r) => $r->pluck('id')->all() === [$urbiztondo->id])
        ->set('q', 'union beach')->assertViewHas('results', fn ($r) => $r->pluck('id')->all() === [$urbiztondo->id])
        ->set('q', 'la union island')->assertViewHas('results', fn ($r) => $r->isEmpty());
});

it('finds a place by another name people know it by', function () {
    $river = Place::factory()->inProvince('palawan')->create(['name' => 'Puerto Princesa Subterranean River', 'alias_key' => '|underground river|ppur|']);
    Place::factory()->inProvince('palawan')->create(['name' => 'Honda Bay']);

    Livewire::actingAs(newWizardHost())->test(PlaceSearch::class, ['chosen' => []])
        ->set('q', 'underground')->assertViewHas('results', fn ($r) => $r->pluck('id')->all() === [$river->id])
        ->set('q', 'PPUR')->assertViewHas('results', fn ($r) => $r->pluck('id')->all() === [$river->id])
        ->set('q', 'subterranean')->assertViewHas('results', fn ($r) => $r->pluck('id')->all() === [$river->id]);
});

it('lists the better known place first, whatever the letters', function () {
    $obscure = Place::factory()->create(['name' => 'Apo Hill']);
    $known = Place::factory()->create(['name' => 'Mount Apo', 'importance' => 3]);
    $middling = Place::factory()->create(['name' => 'Apo Reef', 'importance' => 2]);

    Livewire::actingAs(newWizardHost())->test(PlaceSearch::class, ['chosen' => []])
        ->set('q', 'apo')->assertViewHas('results', fn ($r) => $r->pluck('id')->all() === [$known->id, $middling->id, $obscure->id]);
});

it('puts a name that starts with what is typed above one that only holds it, among equally known places', function () {
    $holds = Place::factory()->create(['name' => 'Little White Beach']);
    $starts = Place::factory()->create(['name' => 'White Beach Resort Area']);
    $exact = Place::factory()->create(['name' => 'White Beach']);

    Livewire::actingAs(newWizardHost())->test(PlaceSearch::class, ['chosen' => []])
        ->set('q', 'white beach')->assertViewHas('results', fn ($r) => $r->pluck('id')->all() === [$exact->id, $starts->id, $holds->id]);
});
