<?php

namespace App\Services;

use App\Models\Visit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * How many people opened the site, from the visits table. A person counts once for each day they came, so a week is the sum of its
 * days: someone who came on three days is three. Signed-in accounts are the exception, counted once however many days they came.
 */
class VisitReport
{
    /**
     * @return array{today: array{visitors: int, views: int}, week: array{visitors: int, views: int}, month: array{visitors: int, views: int}, accountsWeek: int, accountsMonth: int}
     */
    public static function summary(): array
    {
        $today = Carbon::parse(Visit::today());

        return [
            'today' => self::between($today, $today),
            'week' => self::between($today->copy()->subDays(6), $today),
            'month' => self::between($today->copy()->subDays(29), $today),
            'accountsWeek' => self::accounts($today->copy()->subDays(6), $today),
            'accountsMonth' => self::accounts($today->copy()->subDays(29), $today),
        ];
    }

    /** @return array{visitors: int, views: int} */
    private static function between(Carbon $from, Carbon $to): array
    {
        $row = DB::table('visits')->whereBetween('day', [$from->toDateString(), $to->toDateString()])
            ->selectRaw('count(*) as visitors, coalesce(sum(views), 0) as views')->first();

        return ['visitors' => (int) $row->visitors, 'views' => (int) $row->views];
    }

    private static function accounts(Carbon $from, Carbon $to): int
    {
        return (int) DB::table('visits')->whereBetween('day', [$from->toDateString(), $to->toDateString()])
            ->whereNotNull('user_id')->distinct()->count('user_id');
    }
}
