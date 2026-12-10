<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * A visitor's day on the site: how many pages they opened. See the migration for what is and is not kept.
 */
class Visit extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    /** Today in the Philippines, which is where the days are counted. */
    public static function today(): string
    {
        return now('Asia/Manila')->toDateString();
    }

    /** The code for a visitor on a day: keyed with the app key, and different every day, so it follows nobody. */
    public static function code(string $ip, string $agent, string $day): string
    {
        return hash_hmac('sha256', $ip.'|'.$agent.'|'.$day, (string) config('app.key'));
    }

    public static function record(string $ip, string $agent, ?int $userId): void
    {
        $day = self::today();
        $visitor = self::code($ip, $agent, $day);

        // The first page of the day is the row; every later one only adds to it.
        $new = DB::table('visits')->insertOrIgnore(['day' => $day, 'visitor' => $visitor, 'user_id' => $userId, 'views' => 1, 'created_at' => now()]);

        if ($new === 0) {
            $row = DB::table('visits')->where('day', $day)->where('visitor', $visitor);
            (clone $row)->increment('views');

            if ($userId !== null) {
                (clone $row)->whereNull('user_id')->update(['user_id' => $userId]);
            }
        }
    }
}
