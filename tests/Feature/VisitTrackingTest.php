<?php

use App\Livewire\Admin\Dashboard;
use App\Models\User;
use App\Models\Visit;
use App\Services\VisitReport;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

const PERSON = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Safari/604.1';

it('counts a person once a day and adds up the pages they open', function () {
    $this->withHeader('User-Agent', PERSON)->get(route('trips.index'))->assertOk();
    $this->withHeader('User-Agent', PERSON)->get(route('hosts.index'))->assertOk();

    expect(DB::table('visits')->count())->toBe(1)->and((int) DB::table('visits')->value('views'))->toBe(2);
});

it('counts two browsers as two visitors', function () {
    $this->withHeader('User-Agent', PERSON)->get(route('trips.index'));
    $this->withHeader('User-Agent', PERSON.' Other')->get(route('trips.index'));

    expect(DB::table('visits')->count())->toBe(2);
});

it('keeps no address, only a code that is different every day', function () {
    $this->withHeader('User-Agent', PERSON)->get(route('trips.index'), ['REMOTE_ADDR' => '203.0.113.9']);
    $row = DB::table('visits')->first();

    expect(json_encode($row))->not->toContain('203.0.113.9')->and(strlen($row->visitor))->toBe(64)
        ->and(Visit::code('203.0.113.9', PERSON, '2026-12-10'))->not->toBe(Visit::code('203.0.113.9', PERSON, '2026-12-11'));
});

it('leaves out crawlers, previews, empty browsers, other methods and pages that are not 200', function () {
    $this->withHeader('User-Agent', 'Googlebot/2.1')->get(route('trips.index'));
    $this->withHeader('User-Agent', 'facebookexternalhit/1.1')->get(route('trips.index'));
    $this->get(route('trips.index'));
    $this->withHeader('User-Agent', PERSON)->get('/this-handle-does-not-exist-anywhere');
    $this->withHeader('User-Agent', PERSON)->post(route('magic.send'), ['email' => 'a@example.test']);

    expect(DB::table('visits')->count())->toBe(0);
});

it('leaves out staff and the admin area', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $this->actingAs($admin)->withHeader('User-Agent', PERSON)->get(route('trips.index'));
    $this->actingAs($admin)->withHeader('User-Agent', PERSON)->get(route('admin.dashboard'));

    expect(DB::table('visits')->count())->toBe(0);
});

it('notes the account of a signed-in visitor', function () {
    $joiner = User::factory()->create(['role' => 'joiner']);

    $this->withHeader('User-Agent', PERSON)->get(route('trips.index'));
    $this->actingAs($joiner)->withHeader('User-Agent', PERSON)->get(route('trips.index'));

    expect(DB::table('visits')->count())->toBe(1)->and((int) DB::table('visits')->value('user_id'))->toBe($joiner->id);
});

it('sums the days, and counts a signed-in account once', function () {
    $joiner = User::factory()->create(['role' => 'joiner']);

    $this->travelTo(now('Asia/Manila')->subDays(2));
    Visit::record('1.1.1.1', 'A', $joiner->id);
    Visit::record('2.2.2.2', 'B', null);
    $this->travelBack();
    Visit::record('1.1.1.1', 'A', $joiner->id);
    Visit::record('1.1.1.1', 'A', $joiner->id);

    $report = VisitReport::summary();

    expect($report['today'])->toBe(['visitors' => 1, 'views' => 2])
        ->and($report['week'])->toBe(['visitors' => 3, 'views' => 4])
        ->and($report['accountsWeek'])->toBe(1);
});

it('shows the figures on the admin overview', function () {
    Visit::record('1.1.1.1', 'A', null);

    Livewire::actingAs(User::factory()->create(['role' => 'admin']))->test(Dashboard::class)->assertSee('Visitors')->assertSee('1 page opened');
});
