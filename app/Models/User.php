<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Services\WishlistService;
use App\Support\Premium;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'first_name',
        'middle_name',
        'last_name',
        'email',
        'password',
        'role',
        'handle',
        'avatar',
        'suspended_at',
        'suspended_reason',
        'suspended_by',
        'phone',
        'birthday',
        'gender',
        'emergency_contact_name',
        'emergency_contact_phone',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /** Reviews written *about* this host (polymorphic target). */
    public function hostVerifications()
    {
        return $this->hasMany(HostVerification::class);
    }

    public function latestHostVerification()
    {
        return $this->hasOne(HostVerification::class)->latestOfMany();
    }

    public function reviewsReceived()
    {
        return $this->morphMany(Review::class, 'reviewable')->latest();
    }

    /** Every saved point, pickups and drop-offs both. */
    public function meetupPresets()
    {
        return $this->hasMany(HostMeetupPreset::class, 'host_id')->orderBy('label');
    }

    /** One of the two lists of saved points: 'pickup' or 'dropoff'. */
    public function pointsOf(string $kind)
    {
        return $this->meetupPresets()->where('kind', $kind);
    }

    public function getAvatarUrlAttribute(): ?string
    {
        return $this->avatar ? Storage::disk('public')->url($this->avatar) : null;
    }

    /** Cream-on-pine monogram fallback when a host has not uploaded an avatar. */
    public function getInitialsAttribute(): string
    {
        $parts = preg_split('/\s+/', trim($this->name)) ?: [];

        return strtoupper(mb_substr($parts[0] ?? '', 0, 1).(count($parts) > 1 ? mb_substr(end($parts), 0, 1) : ''));
    }

    /** Name parts when we have them, falling back to the display name. */
    public function getFullNameAttribute(): string
    {
        $parts = trim(implode(' ', array_filter([
            $this->first_name, $this->middle_name, $this->last_name,
        ])));

        return $parts ?: (string) $this->name;
    }

    protected static function booted(): void
    {
        // The database cascade takes the rows but fires no model events, so the ID photos would stay on disk.
        static::deleting(fn (User $user) => Storage::disk('local')->deleteDirectory(HostVerification::folder($user->id)));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'suspended_at' => 'datetime',
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'birthday' => 'date',
            // Premium is not mass assignable: only turnPremiumOn(), turnPremiumOff() and noteAskedForPremium() write it.
            'premium_asked_at' => 'datetime',
            'premium_since' => 'datetime',
            'premium_until' => 'date',
            // Not mass assignable either: only markWelcomed() writes it.
            'welcomed_at' => 'datetime',
            // Not mass assignable: only the wishlist's switch and its turn-off link write it.
            'wishlist_emails' => 'boolean',
        ];
    }

    /** On unless turned off. A model just created has not read the column's default yet. */
    public function wantsWishlistEmails(): bool
    {
        return $this->wishlist_emails ?? true;
    }

    /**
     * Accounts made by an email link or by Google or Facebook have no password at all. The account page asks those for a
     * new one to set, and for their email to confirm a deletion, rather than for a password they have never had.
     */
    public function hasPassword(): bool
    {
        return filled($this->getAuthPassword());
    }

    /** Switched on, and not past its end date if it has one. The days are Philippine days. */
    public function isPremium(): bool
    {
        return $this->premium_since !== null
            && ($this->premium_until === null || $this->premium_until->toDateString() >= Premium::today());
    }

    /** The accounts that are Premium today: isPremium() as a query. */
    public function scopePremiumNow($query)
    {
        return $query->whereNotNull('premium_since')->where(fn ($until) => $until
            ->whereNull('premium_until')
            ->orWhereDate('premium_until', '>=', Premium::today()));
    }

    /** On from now, ending after `$until` (a Y-m-d Philippine day), or open-ended without one. */
    public function turnPremiumOn(?string $until = null): void
    {
        $this->forceFill(['premium_since' => now(), 'premium_until' => $until])->save();
    }

    public function turnPremiumOff(): void
    {
        $this->forceFill(['premium_since' => null, 'premium_until' => null])->save();
    }

    /** The first time they asked for Premium, whether or not the email was sent. */
    public function noteAskedForPremium(): void
    {
        if ($this->premium_asked_at === null) {
            $this->forceFill(['premium_asked_at' => now()])->save();
        }
    }

    /**
     * Whether the card that offers the tour of the site is still to be answered: a host or joiner made since the tour was added, who has
     * neither taken it nor skipped it. Staff are not offered it. An account loaded without the column, by a query that picked only some,
     * is not asked either, as nothing says it has not been.
     */
    public function needsWelcome(): bool
    {
        return array_key_exists('welcomed_at', $this->attributes) && $this->welcomed_at === null && ! $this->isAdmin();
    }

    /** The first time the offer was answered, whichever way. A second answer leaves the first one's time. */
    public function markWelcomed(): void
    {
        if ($this->welcomed_at === null) {
            $this->forceFill(['welcomed_at' => now()])->save();
        }
    }

    /** The secret in this user's calendar subscription URL, minted the first time it is asked for. */
    public function calendarToken(): string
    {
        if (! $this->calendar_token) {
            $this->forceFill(['calendar_token' => Str::random(48)])->save();
        }

        return $this->calendar_token;
    }

    /** A page address from a name that no one else has: "Trail Crew" gives trail-crew, then trail-crew-2. */
    public static function uniqueHandle(string $name): string
    {
        $base = Str::slug($name) ?: 'host';
        $handle = $base;
        $i = 1;

        while (self::where('handle', $handle)->exists()) {
            $handle = $base.'-'.(++$i);
        }

        return $handle;
    }

    public function isHost(): bool
    {
        return $this->role === 'host';
    }

    /** The platform's own staff. Deliberately not a host — a moderator is not a seller. */
    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /** The page that is this account's own home: what home, the logo and a fresh sign-in all lead to. */
    public function homeRoute(): string
    {
        return match (true) {
            $this->isAdmin() => 'admin.dashboard',
            $this->isHost() => 'host.dashboard',
            default => 'my.trips',
        };
    }

    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    public function hostProfile()
    {
        return $this->hasOne(HostProfile::class);
    }

    public function trips()
    {
        return $this->hasMany(Trip::class, 'host_id');
    }

    public function posts()
    {
        return $this->hasMany(Post::class, 'host_id')->latest();
    }

    /** Hosts this user follows. */
    public function following()
    {
        return $this->belongsToMany(User::class, 'follows', 'follower_id', 'host_id')->withTimestamps();
    }

    /** Users who follow this host. */
    public function followers()
    {
        return $this->belongsToMany(User::class, 'follows', 'host_id', 'follower_id')->withTimestamps();
    }

    public function follow(User $host): void
    {
        if ($host->id === $this->id || ! $host->isHost()) {
            return;
        }
        $attached = $this->following()->syncWithoutDetaching([$host->id])['attached'];
        $host->refreshFollowerCount();

        // What the host already has up is not news to a new follower: only dates listed from now on are emailed.
        if ($attached && WishlistService::isFor($this)) {
            app(WishlistService::class)->baseline($this, ['hosts' => [$host->id]]);
        }
    }

    public function unfollow(User $host): void
    {
        $this->following()->detach($host->id);
        $host->refreshFollowerCount();
    }

    public function isFollowing(User $host): bool
    {
        return $this->following()->whereKey($host->id)->exists();
    }

    public function refreshFollowerCount(): void
    {
        $this->hostProfile?->update(['followers_count' => $this->followers()->count()]);
    }
}
