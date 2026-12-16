<?php

namespace App\Support;

/**
 * Whether a host has told joiners where to send the money.
 *
 * Joiners pay the host directly, so a trip whose host has nowhere to be paid cannot take a booking. A host is ready
 * once one payment method carries a name, an account number and the name on the account (a joiner checks that name
 * against the e-wallet's own confirmation screen before any money moves). A QR is a convenience and never required.
 *
 * A method can be switched off (`active` false) to keep it without showing it. Off, it is as if it were not there: it does not make a host
 * ready, joiners are not shown it and cannot pay to it. A method saved before the switch existed has no `active` and is on.
 *
 * HostProfile stores the answer beside the methods (`payments_ready`); every listing asks that column.
 */
final class PaymentDetails
{
    /** What one method needs before a joiner can pay it: key => what a host calls it. */
    public const REQUIRED = [
        'label' => 'method name',
        'detail' => 'account number',
        'name' => 'account name',
    ];

    /** Whether the host has this method switched on. @param  array<string, mixed>  $method */
    public static function isActive(array $method): bool
    {
        return ($method['active'] ?? true) !== false;
    }

    /**
     * The methods that are switched on: what joiners are shown.
     *
     * @param  array<int, mixed>|null  $methods
     * @return list<array<string, mixed>>
     */
    public static function active(?array $methods): array
    {
        return collect($methods)->filter(fn ($m) => is_array($m) && self::isActive($m))->values()->all();
    }

    /** @param  array<string, mixed>  $method */
    public static function methodReady(array $method): bool
    {
        return self::isActive($method) && self::lacking($method) === [];
    }

    /** At least one method a joiner could pay. @param  array<int, mixed>|null  $methods */
    public static function complete(?array $methods): bool
    {
        return collect($methods)->contains(fn ($m) => is_array($m) && self::methodReady($m));
    }

    /**
     * What the host still has to fill in, on the method that is closest to done; empty once they are ready.
     * A host who has filled in nothing at all is told to add a method rather than to fill in three blanks.
     *
     * @param  array<int, mixed>|null  $methods
     * @return list<string>
     */
    public static function missing(?array $methods): array
    {
        $closest = collect(self::active($methods))
            ->map(fn (array $m) => self::lacking($m))
            ->sortBy(fn (array $lacking) => count($lacking))
            ->first();

        return match (true) {
            $closest === [] => [],
            $closest === null, count($closest) === count(self::REQUIRED) => ['payment method'],
            default => $closest,
        };
    }

    /**
     * Where money can go: one string for each method, from everything a joiner would pay by, in no particular order. A method switched
     * off still counts, so switching it back on is nothing new. Blank rows are not places.
     *
     * @param  array<int, mixed>|null  $methods
     * @return list<string>
     */
    public static function destinations(?array $methods): array
    {
        return collect($methods)
            ->filter(fn ($m) => is_array($m))
            ->map(fn (array $m) => array_map(fn (string $key) => trim((string) ($m[$key] ?? '')), ['label', 'detail', 'name', 'qr']))
            ->filter(fn (array $parts) => implode('', $parts) !== '')
            ->map(fn (array $parts) => json_encode($parts))
            ->sort()->values()->all();
    }

    /** One short value that changes when destinations() does. @param  array<int, mixed>|null  $methods */
    public static function fingerprint(?array $methods): string
    {
        return sha1(implode("\n", self::destinations($methods)));
    }

    /** @return list<string> the names of the required fields this method leaves blank, whether or not it is switched on */
    public static function lacking(array $method): array
    {
        $lacking = [];

        foreach (self::REQUIRED as $key => $name) {
            if (trim((string) ($method[$key] ?? '')) === '') {
                $lacking[] = $name;
            }
        }

        return $lacking;
    }
}
