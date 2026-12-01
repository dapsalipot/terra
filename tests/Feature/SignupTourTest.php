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

    $this->get('/register')->assertSee('Join ka na')
        ->assertDontSee('Reserve a seat with a local host')
        ->assertDontSee('Hikes, islands and everywhere between');
});

it('draws each step as an example picture with nothing to click', function (string $role) {
    $xpath = tourXPath(Volt::test('pages.auth.register')->set('role', $role)->html());

    foreach (['panel', 'cards', 'trays'] as $placement) {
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
})->with(['joiner', 'host']);

it('adds no new picture, and credits the example map where it shows it', function () {
    $joiner = tourXPath(Volt::test('pages.auth.register')->html());
    $host = tourXPath(Volt::test('pages.auth.register')->set('role', 'host')->html());

    expect($host->query('//*[@data-tour]//img')->length)->toBe(0);

    foreach ($joiner->query('//*[@data-tour]//img') as $img) {
        expect($img->getAttribute('src'))->toEndWith('images/ph-map-teaser.svg');
    }

    foreach (['panel', 'cards', 'trays'] as $placement) {
        $map = "//*[@data-tour='{$placement}']//*[@data-tour-step='map']";
        expect($joiner->query("{$map}//img")->length)->toBeGreaterThan(0)
            ->and($joiner->query("{$map}//figcaption[contains(., 'NAMRIA, PSA and OCHA via geoBoundaries')]//a[@href='https://creativecommons.org/licenses/by/3.0/igo/']")->length)->toBe(1);
    }
});

// The one line on each step's card, from the phone design, in the steps' order.
const JOINER_LINES = ['Search trips and follow hosts', 'Reserve, pay your host, send proof', 'QR pass, group chat, calendar', 'Your latest trips on a map, to share'];

const HOST_LINES = ['Your link, photos and followers', 'Stops, prices and dates', 'Share links and a waitlist', 'Payments, check-in and chat'];

it('shows each step on the first screen with its one line and a button for all its features', function (string $role, array $lines) {
    $xpath = tourXPath(Volt::test('pages.auth.register')->set('role', $role)->html());
    $cards = $xpath->query("//*[@data-tour='cards']//*[@role='tabpanel'][@data-tour-step]");

    expect($cards->length)->toBe(4)
        ->and($xpath->query("//*[@data-tour='cards']//ul[@data-tour-features]")->length)->toBe(0);

    foreach ($cards as $i => $card) {
        $more = $xpath->query(".//button[starts-with(normalize-space(), 'See all features')]", $card);

        expect(trim($xpath->query('.//*[@data-tour-summary]', $card)->item(0)->textContent))->toBe($lines[$i])
            ->and($more->length)->toBe(1)
            ->and($more->item(0)->getAttribute('aria-haspopup'))->toBe('dialog');
    }
})->with([['joiner', JOINER_LINES], ['host', HOST_LINES]]);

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

const WEB_PAGES = [
    'joiner' => ['find' => 'joinr.ph/trips', 'book' => 'joinr.ph/r/your-booking', 'day' => 'joinr.ph/my-trips', 'map' => 'joinr.ph/my-map'],
    'host' => ['page' => 'joinr.ph/yourname', 'post' => 'joinr.ph/host/trips/create', 'seats' => 'joinr.ph/host/trips', 'run' => 'joinr.ph/host'],
];

/** The words drawn on one wide step's page. */
function drawnText(string $role, string $key): string
{
    $xpath = tourXPath(Volt::test('pages.auth.register')->set('role', $role)->html());

    return Str::squish($xpath->query("//*[@data-tour='panel']//*[@data-tour-step='{$key}']//*[@data-tour-drawing]")->item(0)->textContent);
}

it('draws every wide step as a website page in a browser frame', function (string $role) {
    $xpath = tourXPath(Volt::test('pages.auth.register')->set('role', $role)->html());

    foreach (WEB_PAGES[$role] as $key => $address) {
        $bar = $xpath->query("//*[@data-tour='panel']//*[@data-tour-step='{$key}']//*[@data-tour-drawing and @aria-hidden='true']/*[contains(@class, 'tour-web-bar')]/span");
        expect($bar->length)->toBe(1)->and(trim($bar->item(0)->textContent))->toBe($address);
    }

    // the phone keeps its own drawings
    expect($xpath->query("//*[@data-tour='cards' or @data-tour='trays']//*[contains(@class, 'tour-web')]")->length)->toBe(0);
})->with(['joiner', 'host']);

it('draws Find as Explore draws its trips', function () {
    $words = drawnText('joiner', 'find');

    expect($words)->toContain('Explore trips', 'Search destinations', 'All provinces', 'All trip types', 'Ridge Traverse',
        'Island Weekend', 'Twin Falls Hike', 'PHP 1,800 / person', 'No reviews yet', '@trailcrew', 'Follow')
        // the app shows this badge only at 4 seats or fewer
        ->and(substr_count($words, 'spots left'))->toBe(1)
        ->and(preg_match('/\b[1-4] spots left/', $words))->toBe(1);
});

it('counts the example map\'s provinces as the picture colours them', function () {
    // each coloured shape is one province; the framed dot belongs to Palawan
    $coloured = preg_match_all('/<path d="[^"]+" fill="#(7E2D13|C9603A|ECA98C)"/', file_get_contents(public_path('images/ph-map-teaser.svg')));

    expect($coloured)->toBe(7)
        ->and(drawnText('joiner', 'map'))->toContain($coloured.' of '.count(Provinces::keys()).' provinces',
            'Not visited', '5 or more trips', 'Palawan', '3 trips', 'Share your map');
});

it('draws Book as the booking page shows a confirmed seat', function () {
    expect(drawnText('joiner', 'book'))->toContain("You're confirmed", 'Pay by 13 Mar, 6:00pm', 'Send PHP 7,800', 'How are you paying?',
        'Bank transfer', 'Reference number', 'Screenshot', 'Submit payment', 'Paid so far', 'Still to pay', "Who's going", 'Edit', 'Remove');
});

it('draws Trip day with a pass no camera can read', function () {
    expect(drawnText('joiner', 'day'))->toContain('Your calendar', 'March 2027', 'Maundy Thursday', 'Good Friday', 'Add to your calendar',
        'check-in pass', 'Show this to Trail Crew at the meeting point', 'Pinned by host', 'Meet at the terminal at 4 AM.');

    $xpath = tourXPath(Volt::test('pages.auth.register')->html());
    // 7 by 7 squares: the smallest real QR code is 21 by 21
    expect($xpath->query("//*[@data-tour='panel']//*[@data-tour-step='day']//*[contains(@class, 'tour-web-code')]/*")->length)->toBe(49);
});

it('draws the host\'s pages in the app\'s own words', function (string $key, array $words) {
    expect(drawnText('host', $key))->toContain(...$words);
})->with([
    ['page', ['@yourname', 'Beginner friendly', 'Sunrise chasers', 'Small groups', 'Trips led', 'Guests', 'Followers', 'Reviews', 'Rating', 'Follow', 'Sunrise at the top']],
    ['post', ['Review & publish', "Where you're going", '2. Twin Falls', 'Major climb', "What's included", 'The trip', 'Logistics', 'Departures', 'Pickup points', 'pinned', 'Publish trip']],
    ['seats', ['My trips', '12 of 12', 'Full', 'Share', 'Copy', 'Facebook', 'Download QR code', 'Who can see it', 'Everyone', 'Followers first for 3 days', 'Link only', 'A seat opened on Ridge Traverse']],
    ['run', ['Host dashboard', 'Confirmed guests', 'Payments to confirm', 'Holds awaiting payment', 'March 2027', 'Money', 'Manifest', 'Check-in', 'Fully paid', 'Part paid', 'New proof', 'Add guest', 'Scan a pass']],
]);

it('draws the site menu as a signed-in joiner sees it', function (string $role, string $key, ?string $current) {
    $xpath = tourXPath(Volt::test('pages.auth.register')->set('role', $role)->html());
    $nav = $xpath->query("//*[@data-tour='panel']//*[@data-tour-step='{$key}']//*[contains(@class, 'tour-web-nav')]")->item(0);

    // layouts/site: Explore and Hosts, then Your trips and Log out; only Explore or Hosts is ever marked as the page
    expect(Str::squish($nav->textContent))->toBe('joinr.ph Explore Hosts Your trips Log out')
        ->and(array_map(fn (DOMNode $item) => trim($item->textContent), iterator_to_array($xpath->query(".//*[contains(@class, 'is-on')]", $nav))))
        ->toBe($current ? [$current] : []);
})->with([['joiner', 'find', 'Explore'], ['joiner', 'book', null], ['joiner', 'day', null], ['joiner', 'map', null], ['host', 'page', null]]);

it('lists on each drawn trip card what a real card could: up to three things, then how many more', function () {
    $xpath = tourXPath(Volt::test('pages.auth.register')->html());
    $rows = $xpath->query("//*[@data-tour='panel']//*[@data-tour-step='find']//*[contains(@class, 'tour-web-chips')]");
    expect($rows->length)->toBe(3);

    foreach ($rows as $row) {
        $chips = array_map(fn (DOMNode $chip) => Str::squish($chip->textContent), iterator_to_array($xpath->query('./span', $row)));
        $more = preg_grep('/^\+\d+ more$/', $chips);
        $listed = count($chips) - count($more);

        // components/trip-card takes three, and says "+N more" only past all three
        expect($listed)->toBeLessThanOrEqual(3);

        if ($more) {
            expect($listed)->toBe(3);
        }
    }
});
