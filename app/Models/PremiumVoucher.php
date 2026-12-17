<?php

namespace App\Models;

use App\Support\Premium;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A link that gives one account a few months of Premium (MONTHS), for staff to hand out. Opening the link only shows it; the claim is a button on that
 * page, because chat apps and mail scanners open links on their own and must not use one up. One with a `side` is for that kind of
 * account only.
 */
class PremiumVoucher extends Model
{
    /** How long a claim lasts. The voucher page, the admin panel and the terms all read it. */
    public const MONTHS = 3;

    public const CLAIMED = 'claimed';

    public const TAKEN = 'taken';

    public const ALREADY_OPEN_ENDED = 'open-ended';

    public const STAFF = 'staff';

    public const WRONG_SIDE = 'wrong-side';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['redeemed_at' => 'datetime'];
    }

    public function redeemer()
    {
        return $this->belongsTo(User::class, 'redeemed_by');
    }

    public static function mint(?string $label, ?User $by, ?string $side = null): self
    {
        return self::create(['code' => Str::random(24), 'label' => $label ?: null, 'created_by' => $by?->id, 'side' => $side]);
    }

    public function isClaimed(): bool
    {
        return $this->redeemed_by !== null;
    }

    /** Whether this voucher is kept for the other kind of account. Staff are answered by their own message. */
    public function refuses(User $user): bool
    {
        return $this->side !== null && ! $user->isAdmin() && $user->role !== $this->side;
    }

    public function url(): string
    {
        return route('premium.voucher', ['code' => $this->code]);
    }

    /**
     * Give `$user` the months, once. Premium that already has an end date is extended from that date, not from today, so nothing they have is
     * lost; Premium with no end date is left alone and the voucher is not used up. The claim is one conditional update, so of two people
     * opening the same link at once only one gets them.
     *
     * @return self::CLAIMED|self::TAKEN|self::ALREADY_OPEN_ENDED|self::STAFF|self::WRONG_SIDE
     */
    public function claimFor(User $user): string
    {
        if ($user->isAdmin()) {
            return self::STAFF;
        }

        if ($this->refuses($user)) {
            return self::WRONG_SIDE;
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
        $until = Carbon::parse($from)->addMonthsNoOverflow(self::MONTHS)->toDateString();

        $user->forceFill(['premium_since' => $user->isPremium() ? $user->premium_since : now(), 'premium_until' => $until])->save();

        return self::CLAIMED;
    }
}
