<?php

namespace App\Services;

use App\Exceptions\NoAccountYetException;
use App\Models\SocialAccount;
use App\Models\User;
use App\Support\SocialProviders;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Socialite\Contracts\User as SocialUser;
use RuntimeException;

class SocialAuthService
{
    private const SIDE_KEY = 'social_side';

    /**
     * Remember the side picked on the sign-up page, as the person leaves for the provider. Only that page's button calls
     * this, through a Livewire request carrying the CSRF token, so a link from somewhere else cannot choose it. It has
     * no time limit of its own: it lasts as long as the session, like Socialite's own state, so a slow sign-in at the
     * provider never loses it.
     */
    public function chooseSide(string $side): void
    {
        session()->put(self::SIDE_KEY, $side === 'host' ? 'host' : 'joiner');
    }

    /** The side chosen before leaving. It is used once. */
    public function takeSide(): ?string
    {
        return session()->pull(self::SIDE_KEY);
    }

    public function forgetSide(): void
    {
        session()->forget(self::SIDE_KEY);
    }

    /**
     * Resolve a provider callback to a joinr.ph user, creating or linking as needed.
     *
     * Identity is the provider's subject id, never the email. An email can change hands or be
     * re-pointed at a different mailbox; the subject id is stable for the life of the provider
     * account, so it is what the social_accounts unique key is built on.
     *
     * @param  ?User  $actor  the already-signed-in user, when this is a "link another provider" flow
     * @param  ?string  $side  'host' or 'joiner' as chosen on the sign-up page; only a new account takes it
     * @param  bool  $mayCreate  false where no side was chosen (the log-in page's plain link): an account never
     *                           switches sides, so a would-be host must not be made a joiner by a button that
     *                           never asked
     *
     * @throws NoAccountYetException when the address has no account and one may not be made
     * @throws RuntimeException when the provider gives us nothing we can safely act on
     */
    public function resolve(string $provider, SocialUser $social, ?User $actor = null, ?string $side = null, bool $mayCreate = true): User
    {
        if (! SocialProviders::supports($provider)) {
            throw new RuntimeException('Unsupported sign-in provider.');
        }

        $providerId = (string) $social->getId();

        if ($providerId === '') {
            throw new RuntimeException('That provider did not identify the account.');
        }

        return DB::transaction(function () use ($provider, $providerId, $social, $actor, $side, $mayCreate) {
            $existingLink = SocialAccount::where('provider', $provider)
                ->where('provider_id', $providerId)
                ->first();

            // ── 1. Known link. The stable path, and the only one that needs no email at all.
            if ($existingLink) {
                if ($actor && $existingLink->user_id !== $actor->id) {
                    throw new RuntimeException(
                        'That '.SocialProviders::label($provider).' account is already linked to another joinr.ph account.'
                    );
                }

                $this->refreshLink($existingLink, $social);

                return $existingLink->user;
            }

            // ── 2. Signed in already: attach this provider to the current account.
            if ($actor) {
                $this->link($actor, $provider, $providerId, $social);

                return $actor;
            }

            $email = $social->getEmail() ? strtolower(trim($social->getEmail())) : null;

            /*
             * ── 3. No email. Facebook returns none for accounts registered by phone, and there is
             * nothing safe to do: we cannot match an existing user and cannot create one, since
             * email is the booking identity everywhere else in the app.
             */
            if ($email === null) {
                throw new RuntimeException(
                    SocialProviders::label($provider).' did not share an email address, which joinr.ph needs to hold a booking. '
                    .'Add an email to that account, or sign up with your email instead.'
                );
            }

            $user = User::where('email', $email)->first();

            // ── 4. Email matches an existing account: link it.
            if ($user) {
                $this->link($user, $provider, $providerId, $social);
                $this->markVerified($user, $social);

                return $user;
            }

            if (! $mayCreate) {
                throw new NoAccountYetException($email);
            }

            // ── 5. Brand new. Passwordless by design; they sign in through this provider. The side is the one chosen on
            // the sign-up page, and joining otherwise. An existing account, handled above, never changes side.
            $role = $side === 'host' ? 'host' : 'joiner';
            $name = $social->getName() ?: $social->getNickname() ?: Str::before($email, '@');

            $user = User::create([
                'name' => $name,
                'first_name' => $this->firstName($social),
                'last_name' => $this->lastName($social),
                'email' => $email,
                'password' => null,
                'role' => $role,
                'handle' => $role === 'host' ? User::uniqueHandle($name) : null,
                'avatar' => null,          // provider avatars are remote URLs; see getAvatarUrl
            ]);

            if ($role === 'host') {
                $user->hostProfile()->create(['currency' => 'PHP']);
            }

            // Not part of the create() payload: email_verified_at is intentionally absent from
            // User::$fillable so no request can mass-assign itself a verified email. Setting it
            // here keeps that protection while still honouring the provider's claim.
            $this->markVerified($user, $social);
            $this->link($user, $provider, $providerId, $social);

            return $user;
        });
    }

    private function link(User $user, string $provider, string $providerId, SocialUser $social): SocialAccount
    {
        return SocialAccount::updateOrCreate(
            ['user_id' => $user->id, 'provider' => $provider],
            [
                'provider_id' => $providerId,
                'email' => $social->getEmail(),
                'avatar' => $social->getAvatar(),
            ],
        );
    }

    private function refreshLink(SocialAccount $link, SocialUser $social): void
    {
        $link->update([
            'email' => $social->getEmail(),
            'avatar' => $social->getAvatar(),
        ]);
    }

    /**
     * Trust the provider's own verification claim, never our own inference.
     *
     * Google returns `email_verified`. Facebook does not expose a flag, so we do not invent one —
     * an unverified email must not silently become a verified one.
     */
    private function providerVerifiedEmail(SocialUser $social): bool
    {
        $raw = $social->user ?? [];

        return ($raw['email_verified'] ?? false) === true
            || ($raw['verified_email'] ?? false) === true;
    }

    private function markVerified(User $user, SocialUser $social): void
    {
        if ($user->email_verified_at !== null || ! $this->providerVerifiedEmail($social)) {
            return;
        }

        // forceFill, not update(): email_verified_at is deliberately absent from User::$fillable
        // so no request can mass-assign itself a verified email. update() would honour that guard
        // and silently drop the value, which is exactly what it did before this was fixed.
        $user->forceFill(['email_verified_at' => now()])->save();
    }

    private function firstName(SocialUser $social): ?string
    {
        $raw = $social->user ?? [];

        if (filled($raw['given_name'] ?? null)) {
            return $raw['given_name'];
        }

        $parts = preg_split('/\s+/', trim((string) $social->getName())) ?: [];

        return $parts[0] ?? null;
    }

    private function lastName(SocialUser $social): ?string
    {
        $raw = $social->user ?? [];

        if (filled($raw['family_name'] ?? null)) {
            return $raw['family_name'];
        }

        $parts = preg_split('/\s+/', trim((string) $social->getName())) ?: [];

        return count($parts) > 1 ? (string) end($parts) : null;
    }
}
