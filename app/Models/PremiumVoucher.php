<?php

namespace App\Models;

use App\Support\Premium;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A link that gives one account a year of Premium, for staff to hand out. Opening the link only shows it; the claim is a button on that
 * page, because chat apps and mail scanners open links on their own and must not use one up.
 */
class PremiumVoucher extends Model
{
    public const CLAIMED = 'claimed';

    public const TAKEN = 'taken';

    public const ALREADY_OPEN_ENDED = 'open-ended';

    public const STAFF = 'staff';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['redeemed_at' => 'datetime'];
    }

    public function redeemer()
    {
        return $this->belongsTo(User::class, 'redeemed_by');
    }

    public static function mint(?string $label, ?User $by): self
    {
        return self::create(['code' => Str::random(24), 'label' => $label ?: null, 'created_by' => $by?->id]);
    }

    public function isClaimed(): bool
    {
        return $this->redeemed_by !== null;
    }

    public function url(): string
    {
        return route('premium.voucher', ['code' => $this->code]);
    }

    /**
     * Give `$user` the year, once. Premium that already has an end date is extended from that date, not from today, so nothing they have is
     * lost; Premium with no end date is left alone and the voucher is not used up. The claim is one conditional update, so of two people
     * opening the same link at once only one gets the year.
     *
     * @return self::CLAIMED|self::TAKEN|self::ALREADY_OPEN_ENDED|self::STAFF
     */
    public function claimFor(User $user): string
    {
        if ($user->isAdmin()) {
            return self::STAFF;
        }

        if ($user->premium_since !== null && $user->premium_until === null) {
            return self::ALREADY_OPEN_ENDED;
        }

        $won = self::whereKey($this->id)->whereNull('redeemed_by')
            ->update(['redeemed_by' => $user->id, 'redeemed_at' => now()]);

        if ($won === 0) {
            return self::TAKEN;
        }

        $from = $user->isPremium() ? $user->premium_until->toDateString() : Premium::today();
        $until = Carbon::parse($from)->addYear()->toDateString();

        $user->forceFill(['premium_since' => $user->isPremium() ? $user->premium_since : now(), 'premium_until' => $until])->save();

        return self::CLAIMED;
    }
}
