<?php

namespace App\Support;

/**
 * Whether a host has told joiners where to send the money.
 *
 * Joiners pay the host directly, so a trip whose host has nowhere to be paid cannot take a booking. A host is ready
 * once one payment method carries a name, an account number and the name on the account (a joiner checks that name
 * against the e-wallet's own confirmation screen before any money moves). A QR is a convenience and never required.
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

    /** @param  array<string, mixed>  $method */
    public static function methodReady(array $method): bool
    {
        return self::lacking($method) === [];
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
        $closest = collect($methods)
            ->filter(fn ($m) => is_array($m))
            ->map(fn (array $m) => self::lacking($m))
            ->sortBy(fn (array $lacking) => count($lacking))
            ->first();

        return match (true) {
            $closest === [] => [],
            $closest === null, count($closest) === count(self::REQUIRED) => ['payment method'],
            default => $closest,
        };
    }

    /** @return list<string> the names of the required fields this method leaves blank */
    private static function lacking(array $method): array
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
