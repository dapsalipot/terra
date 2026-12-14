<?php

namespace App\Support;

/**
 * The steps between being given a seat and holding a QR pass, as the booking page lays them out for someone who has just been given
 * one. Most newcomers do not know that they pay the host themselves and then send proof, so the page says it in order, and says which
 * step they are on.
 *
 * Pure on purpose: what it says depends on three facts, so a test can pin each reading without a page. The page decides when to show
 * it (only while the first payment is still to come); this only decides what the steps are.
 */
class BookingSteps
{
    public const DONE = 'done';

    public const NOW = 'now';

    public const NEXT = 'next';

    /**
     * @param  bool  $manual  the host confirms each booking, so the joiner first asked and was then accepted; on an Automatic trip they are booked at once
     * @param  bool  $proofSent  proof of payment is with the host, who has not looked at it yet
     * @param  string  $host  the host's name, for the words under the strip
     * @return list<array{key: string, label: string, state: string, note: ?string}> in order; exactly one is NOW, and only it carries a note
     */
    public static function for(bool $manual, bool $proofSent, string $host): array
    {
        $steps = $manual
            ? [['request', 'Requested', self::DONE], ['seat', 'Accepted', self::DONE]]
            : [['book', 'Booked', self::DONE]];

        // Paying happens off the site, so there is nothing to tell the two steps apart until proof is sent: until then it is "pay".
        $steps[] = ['pay', 'Pay the host', $proofSent ? self::DONE : self::NOW];
        $steps[] = ['proof', 'Send proof', $proofSent ? self::DONE : self::NEXT];
        $steps[] = ['pass', 'QR pass', $proofSent ? self::NOW : self::NEXT];

        return array_map(fn (array $step) => [
            'key' => $step[0],
            'label' => $step[1],
            'state' => $step[2],
            'note' => $step[2] === self::NOW ? self::note($step[0], $host) : null,
        ], $steps);
    }

    /** What to do on the step they are on. */
    private static function note(string $key, string $host): string
    {
        return match ($key) {
            'pass' => "{$host} checks your payment and marks it paid. Your QR pass then shows on this page, and you get an email.",
            default => "Pay {$host} directly with one of the ways on this page, then send the reference number and a screenshot as proof of payment. joinr.ph takes no cut and holds no money.",
        };
    }
}
