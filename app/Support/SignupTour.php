<?php

namespace App\Support;

/**
 * The sign-up page's tour: what a joiner and a host can do, a step at a time. Every line is a feature the app has, and
 * a Premium line says what is free.
 */
class SignupTour
{
    /** @var array<string, list<array{key: string, tab: string, title: string, summary: string, icon: string, features: list<string>, premium?: string}>> */
    public const STEPS = [
        'joiner' => [
            ['key' => 'find', 'tab' => 'Find', 'title' => 'Find your trip', 'summary' => 'Search trips and follow hosts', 'icon' => 'search', 'features' => [
                'Search trips and filter by province, type and more',
                'Visit host pages and follow the hosts you like',
            ]],
            ['key' => 'book', 'tab' => 'Book', 'title' => 'Book your seat', 'summary' => 'Reserve, pay your host, send proof', 'icon' => 'ticket', 'features' => [
                'Book for yourself or your group',
                'Join the waitlist when a date is full',
                'Add an ID when a trip asks for one',
                'Pay your host directly and send proof before the deadline',
                'Get email updates on your booking',
                'Change travellers or cancel from your booking page',
                'Bring in bookings you made before signing up',
            ]],
            ['key' => 'day', 'tab' => 'Trip day', 'title' => 'Trip day', 'summary' => 'QR pass, group chat, calendar', 'icon' => 'calendar', 'features' => [
                'Your QR pass for check-in',
                'Chat with your group',
                'My trips on a calendar, with holidays',
                "Add trips to your phone's calendar",
            ]],
            ['key' => 'map', 'tab' => 'Your map', 'title' => 'Your Philippines', 'summary' => 'Your latest trips on a map, to share', 'icon' => 'pin', 'features' => [
                'Your map fills in as you travel, deeper where you go more',
                'Share it as a story picture',
                'Rate your trips and hosts',
            ], 'premium' => 'Free shows your latest 3 trips on the map; Premium shows them all, plus two more picture styles.'],
        ],
        'host' => [
            ['key' => 'page', 'tab' => 'Your page', 'title' => 'Your own page', 'summary' => 'Your link, photos and followers', 'icon' => 'user', 'features' => [
                'Your own page at joinr.ph/yourname',
                'Pick its colour, backdrop and vibe tags',
                'Post photos and gain followers',
                'Add payment accounts and QR codes that joiners see when they pay',
            ]],
            ['key' => 'post', 'tab' => 'Post', 'title' => 'Post your trips', 'summary' => 'Stops, prices and dates', 'icon' => 'mountain', 'features' => [
                'Several stops, with a day-by-day plan',
                'Trail details and difficulty grades',
                "What's included, with photos, and a packing list",
                'Pickup and drop-off points with map pins',
                'Early-bird prices, down payments and payment deadlines',
                'Many dates at once, or copy a past trip',
                'Your draft saves as you go',
                "Add a place that isn't listed yet",
            ], 'premium' => 'Free is trips to :places places at a time, with any number of dates; Premium is any number of places.'],
            ['key' => 'seats', 'tab' => 'Fill seats', 'title' => 'Fill your seats', 'summary' => 'Share links and a waitlist', 'icon' => 'share', 'features' => [
                'Share by link, Facebook or QR code',
                'Show a trip to everyone, to followers first, or only by link',
                'The waitlist gets an email when a seat opens',
            ]],
            ['key' => 'run', 'tab' => 'Run it', 'title' => 'Run the trip', 'summary' => 'Payments, check-in and chat', 'icon' => 'check', 'features' => [
                'Get an email when someone sends payment proof',
                'Check payments and mark who has paid or been refunded',
                'Add walk-in bookings',
                'Scan QR passes to check joiners in',
                'See your dates on a calendar',
                'Chat with your group and pin a message',
                'Reply to reviews',
                'joinr.ph takes no cut: joiners pay you directly',
            ]],
        ],
    ];
}
