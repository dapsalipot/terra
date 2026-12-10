<?php

namespace App\Support;

use App\Models\Trip;
use InvalidArgumentException;

/**
 * The few words on joinr.ph that a new host or joiner has to be told, each said once. The Help page lists them all, and a "?" beside
 * the setting that uses one (see x-hint) opens its line, so the two cannot disagree.
 *
 * A figure the code owns (the proof window, the listing windows) is written as a :placeholder and read from that code. Copy that
 * hard-codes one goes on saying "24h" after the code moved to two days, which is how the trip page came to.
 */
class Glossary
{
    /** slug => [the word as it is shown, what it means]. A slug is also the id of its entry on the Help page (g-{slug}). */
    private const TERMS = [
        'auto-confirm' => [
            'Automatic confirmation',
            'A joiner who books an Automatic trip has their seat straight away, then :hours (or the time the host sets) to send proof of payment. If none comes, the registration is revoked and the seat goes back on sale. With I confirm first, a booking is only a request: the joiner sees how to pay once the host accepts it.',
        ],
        'proof-of-payment' => [
            'Proof of payment',
            'Joiners pay the host directly, with a payment method the host lists. Proof of payment is the reference number from that payment, and a screenshot if there is one. The joiner sends it from their booking page so the host can match it and mark them as paid.',
        ],
        'proof-window' => [
            'Proof window',
            'How long a joiner has to send proof of payment after booking an Automatic trip. The host chooses it for each trip, :hours if they leave it alone. A reminder goes out before it ends, and a seat with no proof by then is released.',
        ],
        'visibility' => [
            'Trip visibility',
            "Everyone: the trip is listed on Explore, Home and the host's page. Followers first: it is listed to the host's followers for a time the host picks (:windows), then to everyone. Link only: it is not listed anywhere. Whichever is picked, anyone with the trip's link can open it.",
        ],
        'early-bird' => [
            'Early-bird price',
            'A lower price for booking early. Each window has its own price and ends a set number of days before the trip, and the window that covers the day someone books is the price they pay.',
        ],
        'payout-accounts' => [
            'Payout accounts',
            "Where a host is paid: a payment method, an account number and the name on the account. Joiners see the accounts that are switched on, in order. A host's trips stay hidden from everyone until one account is on and complete.",
        ],
    ];

    /** @return array{term: string, text: string} */
    public static function get(string $slug): array
    {
        [$term, $text] = self::TERMS[$slug] ?? throw new InvalidArgumentException("Unknown glossary term [{$slug}].");

        return ['term' => $term, 'text' => strtr($text, self::figures())];
    }

    /** @return array<string, array{term: string, text: string}> */
    public static function all(): array
    {
        return collect(self::TERMS)->map(fn ($entry, $slug) => self::get($slug))->all();
    }

    /** @return array<string, string> placeholder => the figure the code holds today */
    private static function figures(): array
    {
        return [
            ':hours' => PaymentTerms::describeHours(Trip::DEFAULT_PROOF_HOURS),
            ':windows' => collect(Visibility::WINDOWS)->pluck(1)->join(', ', ' or '),
        ];
    }
}
