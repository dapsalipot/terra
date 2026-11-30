<?php

namespace App\Support;

use App\Models\User;

/** Premium is arranged by email, not paid in the app: the app writes the email, and staff switch Premium on. */
class Premium
{
    /** Today in the Philippines, which is where Premium's days are counted. */
    public static function today(): string
    {
        return now('Asia/Manila')->toDateString();
    }

    /** The email that asks joinr.ph for Premium, filled in with the account. Null until the address is set. */
    public static function mailto(User $user): ?string
    {
        $address = config('joinr.premium_email');

        if (! $address) {
            return null;
        }

        $side = $user->isHost() ? 'host' : 'joiner';
        $body = implode("\r\n", [
            "Hi joinr.ph, I'd like Premium.", '', "Name: {$user->name}", "Email: {$user->email}", "Account: {$side}",
        ]);

        return 'mailto:'.$address.'?subject='.rawurlencode("joinr.ph Premium ({$side})").'&body='.rawurlencode($body);
    }
}
