<?php

use App\Support\Provinces;
use App\Support\SignupTour;
use Illuminate\Support\Str;
use Livewire\Volt\Volt;

// Word for word from the spec, in its order: step title => features.
const JOINER_TOUR = [
    'Find your trip' => [
        'Search trips and filter by province, type and more',
        'Visit host pages and follow the hosts you like',
    ],
    'Book your seat' => [
        'Book for yourself or your group',
        'Join the waitlist when a date is full',
        'Add an ID when a trip asks for one',
        'Pay your host directly and send proof before the deadline',
        'Get email updates on your booking',
        'Change travellers or cancel from your booking page',
        'Bring in bookings you made before signing up',
    ],
    'Trip day' => [
        'Your QR pass for check-in',
        'Chat with your group',
        'My trips on a calendar, with holidays',
        "Add trips to your phone's calendar",
    ],
    'Your Philippines' => [
        'Your map fills in as you travel, deeper where you go more',
        'Share it as a story picture',
        'Rate your trips and hosts',
    ],
];

const HOST_TOUR = [
    'Your own page' => [
        'Your own page at joinr.ph/yourname',
        'Pick its colour, backdrop and vibe tags',
        'Post photos and gain followers',
        'Add payment accounts and QR codes that joiners see when they pay',
    ],
    'Post your trips' => [
        'Several stops, with a day-by-day plan',
        'Trail details and difficulty grades',
        "What's included, with photos, and a packing list",
        'Pickup and drop-off points with map pins',
        'Early-bird prices, down payments and payment deadlines',
        'Many dates at once, or copy a past trip',
        'Your draft saves as you go',
        "Add a place that isn't listed yet",
    ],
    'Fill your seats' => [
        'Share by link, Facebook or QR code',
        'Show a trip to everyone, to followers first, or only by link',
        'The waitlist gets an email when a seat opens',
    ],
    'Run the trip' => [
        'Get an email when someone sends payment proof',
        'Check payments and mark who has paid or been refunded',
        'Add walk-in bookings',
        'Scan QR passes to check joiners in',
        'See your dates on a calendar',
        'Chat with your group and pin a message',
        'Reply to reviews',
        'joinr.ph takes no cut: joiners pay you directly',
    ],
];

function tourXPath(string $html): DOMXPath
{
    $dom = new DOMDocument;
    libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
    libxml_clear_errors();

    return new DOMXPath($dom);
}

/** @return array<string, list<string>> step title => the features under it, in one placement of the tour */
function tourLists(string $html, string $placement): array
{
    $xpath = tourXPath($html);
    $lists = [];

    foreach ($xpath->query("//*[@data-tour='{$placement}']//*[@data-tour-step]") as $step) {
        $title = trim($xpath->query('.//*[@data-tour-title]', $step)->item(0)->textContent);
        $lists[$title] = array_map(
            fn (DOMNode $item) => trim($item->textContent),
            iterator_to_array($xpath->query('.//ul[@data-tour-features]/li', $step)),
        );
    }

    return $lists;
}

it('lists the picked side\'s features and none of the other\'s, in the wide panel and the trays', function () {
    $page = Volt::test('pages.auth.register');

    foreach ([['joiner', JOINER_TOUR], ['host', HOST_TOUR], ['joiner', JOINER_TOUR]] as [$role, $expected]) {
        $html = $page->set('role', $role)->html();
        expect(tourLists($html, 'panel'))->toBe($expected)
            ->and(tourLists($html, 'trays'))->toBe($expected);
    }
});

it('opens on the host tour from a host sign-up link', function () {
    $html = $this->get('/register?role=host')->assertOk()->getContent();

    expect(tourLists($html, 'panel'))->toBe(HOST_TOUR)->and(tourLists($html, 'trays'))->toBe(HOST_TOUR);
});

it('tags only the Premium parts, and says what is free', function (string $role, string $key, string $says) {
    $xpath = tourXPath(Volt::test('pages.auth.register')->set('role', $role)->html());

    foreach (['panel', 'trays'] as $placement) {
        $tagged = $xpath->query("//*[@data-tour='{$placement}']//*[@data-tour-step][.//*[@data-tour-premium]]");
        expect($tagged->length)->toBe(1)->and($tagged->item(0)->getAttribute('data-tour-step'))->toBe($key);

        $note = $xpath->query('.//*[@data-tour-premium]', $tagged->item(0))->item(0);
        expect(Str::squish($note->textContent))->toBe("Premium {$says}");
    }
})->with([
    ['joiner', 'map', 'Free shows your latest 3 trips on the map; Premium shows them all, plus two more picture styles.'],
    ['host', 'post', 'Free is trips to 3 places at a time, with any number of dates; Premium is any number of places.'],
]);

it('leaves the log-in page as it was, and gives the sign-up panel to the tour', function () {
    $this->get('/login')->assertSee('Hikes, islands and everywhere between, led by people who know the way.')
        ->assertSee('Reserve a seat with a local host')
        ->assertDontSee('data-tour', false);

    $this->get('/register')->assertSee('data-tour="panel"', false)
        ->assertDontSee('Reserve a seat with a local host')
        ->assertDontSee('Hikes, islands and everywhere between');
});

it('draws each step as an example picture with nothing to click', function (string $role) {
    $xpath = tourXPath(Volt::test('pages.auth.register')->set('role', $role)->html());

    foreach (['panel', 'cards'] as $placement) {
        foreach (SignupTour::STEPS[$role] as ['key' => $key]) {
            $figures = $xpath->query("//*[@data-tour='{$placement}']//*[@data-tour-step='{$key}']//figure[@data-tour-screen='{$role}-{$key}']");
            expect($figures->length)->toBe(1);

            $drawing = $xpath->query('.//*[@data-tour-drawing and @aria-hidden="true"]', $figures->item(0));
            expect($drawing->length)->toBe(1)
                ->and($xpath->query('.//*[self::a or self::button or self::input or self::select or self::textarea or @tabindex]', $drawing->item(0))->length)->toBe(0)
                // the label sits outside the hidden drawing
                ->and($xpath->query('.//*[not(*) and normalize-space()="Example" and not(ancestor-or-self::*[@aria-hidden="true"])]', $figures->item(0))->length)->toBe(1);
        }
    }

    // a tray opens over its step, so it needs no picture of its own
    expect($xpath->query("//*[@data-tour='trays']//figure")->length)->toBe(0);
})->with(['joiner', 'host']);

it('adds no new picture, and credits the example map where it shows it', function () {
    $joiner = tourXPath(Volt::test('pages.auth.register')->html());
    $host = tourXPath(Volt::test('pages.auth.register')->set('role', 'host')->html());

    expect($host->query('//*[@data-tour]//img')->length)->toBe(0);

    foreach ($joiner->query('//*[@data-tour]//img') as $img) {
        expect($img->getAttribute('src'))->toEndWith('images/ph-map-teaser.svg');
    }

    foreach (['panel', 'cards'] as $placement) {
        $map = "//*[@data-tour='{$placement}']//*[@data-tour-step='map']";
        expect($joiner->query("{$map}//img")->length)->toBeGreaterThan(0)
            ->and($joiner->query("{$map}//figcaption[contains(., 'NAMRIA, PSA and OCHA via geoBoundaries')]//a[@href='https://creativecommons.org/licenses/by/3.0/igo/']")->length)->toBe(1);
    }
});

// The one line on each step's card, from the phone design, in the steps' order.
const JOINER_LINES = ['Search trips and follow hosts', 'Reserve, pay your host, send proof', 'QR pass, group chat, calendar', 'Your latest trips on a map, to share'];

const HOST_LINES = ['Your link, photos and followers', 'Stops, prices and dates', 'Share links and a waitlist', 'Payments, check-in and chat'];

it('shows each step on the first screen with its one line, its features and a button for them', function (string $role, array $lines, array $tour) {
    $html = Volt::test('pages.auth.register')->set('role', $role)->html();
    $xpath = tourXPath($html);
    $cards = $xpath->query("//*[@data-tour='cards']//*[@role='tabpanel'][@data-tour-step]");

    // which of them show is the screen's height to decide (SignupTourFlowTest)
    expect($cards->length)->toBe(4)
        ->and(tourLists($html, 'cards'))->toBe($tour);

    foreach ($cards as $i => $card) {
        $more = $xpath->query(".//button[starts-with(normalize-space(), 'See all features')]", $card);

        expect(trim($xpath->query('.//*[@data-tour-summary]', $card)->item(0)->textContent))->toBe($lines[$i])
            ->and($more->length)->toBe(1)
            ->and($more->item(0)->getAttribute('aria-haspopup'))->toBe('dialog');
    }
})->with([['joiner', JOINER_LINES, JOINER_TOUR], ['host', HOST_LINES, HOST_TOUR]]);

it('puts the phone\'s first screen on the photo, under a flat shade', function () {
    $xpath = tourXPath($this->get('/register')->assertOk()->getContent());

    expect($xpath->query("//*[@data-signup-intro]/img[contains(@src, 'images/stock/pulag-climb.jpg')]")->length)->toBe(1)
        ->and($xpath->query('//*[@data-signup-intro]/*[@data-photo-veil]')->length)->toBe(1);
});

it('puts the phone\'s first screen before the form, with Register Now leading to it', function () {
    $html = $this->get('/register?role=host')->assertOk()->getContent();
    $xpath = tourXPath($html);

    expect(strpos($html, 'data-signup-intro'))->toBeLessThan(strpos($html, 'id="signup-form"'))
        ->and($xpath->query('//*[@data-signup-intro]//a[@dusk="register-now"][@href="#signup-form"]')->length)->toBe(1)
        ->and($xpath->query('//*[@id="signup-form"]//h1[@tabindex="-1"]')->length)->toBe(1)
        ->and($xpath->query("//*[@data-tour='rows' or @data-tour-bar]")->length)->toBe(0);

    // two radio groups on the page, one choice
    foreach (['role', 'intro-role'] as $name) {
        $radios = $xpath->query("//input[@type='radio'][@name='{$name}']");
        expect($radios->length)->toBe(2);

        foreach ($radios as $radio) {
            expect($radio->getAttribute('wire:model.live'))->toBe('role');
        }
    }
});

it('draws a tray for each step: a closed modal dialog named by the step, with Close and Register Now', function (string $role) {
    $xpath = tourXPath(Volt::test('pages.auth.register')->set('role', $role)->html());
    $trays = $xpath->query("//*[@data-tour='trays']/*[@role='dialog']");

    expect($trays->length)->toBe(4);

    foreach (SignupTour::STEPS[$role] as $i => ['title' => $title]) {
        $tray = $trays->item($i);
        $name = $xpath->query("//*[@id='{$tray->getAttribute('aria-labelledby')}']")->item(0);

        expect($tray->getAttribute('aria-modal'))->toBe('true')
            ->and($tray->hasAttribute('x-cloak'))->toBeTrue()
            ->and(trim($name->textContent))->toBe($title)
            ->and($xpath->query('.//button[@aria-label="Close"]', $tray)->length)->toBe(1)
            ->and($xpath->query('.//a[@href="#signup-form"][contains(., "Register Now")]', $tray)->length)->toBe(1);
    }
})->with(['joiner', 'host']);

/** The words on one wide step's picture. */
function drawnText(string $role, string $key): string
{
    $xpath = tourXPath(Volt::test('pages.auth.register')->set('role', $role)->html());

    return Str::squish($xpath->query("//*[@data-tour='panel']//*[@data-tour-step='{$key}']//*[@data-tour-drawing]")->item(0)->textContent);
}

it('counts the example map\'s provinces as the picture colours them', function () {
    // each coloured shape is one province; the framed dot belongs to Palawan
    $coloured = preg_match_all('/<path d="[^"]+" fill="#(7E2D13|C9603A|ECA98C)"/', file_get_contents(public_path('images/ph-map-teaser.svg')));

    expect($coloured)->toBe(7)
        ->and(drawnText('joiner', 'map'))->toContain($coloured.' of '.count(Provinces::keys()).' provinces', '1 trip', '5 or more trips');
});

it('shows each wide step as one card with nothing worded like a control', function (string $role) {
    $xpath = tourXPath(Volt::test('pages.auth.register')->set('role', $role)->html());

    foreach (SignupTour::STEPS[$role] as ['key' => $key]) {
        expect($xpath->query("//*[@data-tour='panel']//*[@data-tour-step='{$key}']//*[@data-tour-drawing]/*[contains(concat(' ', @class, ' '), ' tour-show-card ')]")->length)->toBe(1);

        $words = drawnText($role, $key);

        // what buttons, menus and fields are called on the real pages
        foreach (['Follow', 'Search destinations', 'All provinces', 'All trip types', 'Log out', 'Submit payment', 'Edit', 'Remove', 'Publish trip', 'Apply', 'Copy', 'Share your map', 'Add guest', 'Scan a pass', 'Calendar', 'Money'] as $label) {
            expect(preg_match('/\b'.preg_quote($label, '/').'\b/', $words))->toBe(0, "{$role} {$key} shows '{$label}'");
        }
    }

    expect($xpath->query("//*[contains(@class, 'tour-web')]")->length)->toBe(0)
        // the phone shows the same cards, one a step, and its trays draw nothing
        ->and($xpath->query("//*[@data-tour='cards']//*[@data-tour-drawing]/*[contains(concat(' ', @class, ' '), ' tour-show-card ')]")->length)->toBe(4)
        ->and($xpath->query("//*[@data-tour='trays']//*[contains(@class, 'tour-show')]")->length)->toBe(0);
})->with(['joiner', 'host']);

it('writes each card in the app\'s own words', function (string $role, string $key, array $words) {
    expect(drawnText($role, $key))->toContain(...$words);
})->with([
    'find' => ['joiner', 'find', ['Explore trips', 'Ridge Traverse', 'Island Weekend', 'Twin Falls Hike', 'PHP 1,800', 'per person']],
    'book' => ['joiner', 'book', ['Island Weekend · 2 seats · Sat 20 Mar', 'PHP 7,800', 'Paid straight to your host', 'Request sent', "You're confirmed", "You're all set"]],
    'day' => ['joiner', 'day', ['joinr.ph check-in pass', 'Ana Santos', 'Trip', 'Departs', 'Host', 'Meet at', 'Show this to Trail Crew at the meeting point']],
    'page' => ['host', 'page', ['TC', 'Trail Crew', '@yourname · Benguet', 'Small groups, early starts', 'Beginner friendly · Sunrise chasers · Small groups', 'Trips led', 'Followers', 'Rating']],
    'post' => ['host', 'post', ['Ridge Traverse', 'PHP 1,800', 'per person', '1. Ridge Trail', '2. Twin Falls', 'Trail · 1,900 m · 11 km · Major climb', '13 Mar · 20 Mar · 3 Apr']],
    'seats' => ['host', 'seats', ['Ridge Traverse', '12 of 12 booked · Full', 'Followers first for 3 days', 'A seat opened on Ridge Traverse']],
    'run' => ['host', 'run', ['Island Weekend', 'Sat 20 Mar · 3 bookings', 'Ana S.', 'Fully paid', 'Ben R.', 'New proof', 'Carlo D.', 'Part paid']],
]);

it('draws the pass with a code no camera can read', function () {
    // 7 by 7 squares: the smallest real QR code is 21 by 21
    expect(tourXPath(Volt::test('pages.auth.register')->html())
        ->query("//*[@data-tour='panel']//*[contains(@class, 'tour-show-code')]/*")->length)->toBe(49);
});

it('draws a full departure as twelve filled seats', function () {
    expect(tourXPath(Volt::test('pages.auth.register')->set('role', 'host')->html())
        ->query("//*[@data-tour='panel']//*[contains(@class, 'tour-show-seats')]/*")->length)->toBe(12);
});
