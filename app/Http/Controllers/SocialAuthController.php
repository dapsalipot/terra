<?php

namespace App\Http\Controllers;

use App\Exceptions\NoAccountYetException;
use App\Services\SocialAuthService;
use App\Support\SocialProviders;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
use RuntimeException;
use Throwable;

class SocialAuthController extends Controller
{
    /** Hand off to the provider, from a plain link as on log-in. */
    public function redirect(string $provider, SocialAuthService $service)
    {
        abort_unless(array_key_exists($provider, SocialProviders::enabled()), 404);

        // A link carries no side, so drop one left over from the sign-up page's button.
        $service->forgetSide();

        return Socialite::driver($provider)->redirect();
    }

    /** Hand off to the provider from the sign-up page's button, keeping the side chosen there. */
    public function continueSignUp(string $provider)
    {
        abort_unless(array_key_exists($provider, SocialProviders::enabled()), 404);

        return Socialite::driver($provider)->redirect();
    }

    /** Come back from the provider and turn the result into a session. */
    public function callback(string $provider, SocialAuthService $service)
    {
        abort_unless(array_key_exists($provider, SocialProviders::enabled()), 404);

        // Someone signed in who is adding a second provider, rather than signing in with it.
        $actor = Auth::user();

        // Taken before anything can fail, so a chosen side is never left over for a later sign-in.
        $side = $service->takeSide();

        try {
            $social = Socialite::driver($provider)->user();
        } catch (Throwable $e) {
            report($e);

            // A denied consent screen, an expired state token, or a provider outage all land here.
            return redirect()->route('login')->withErrors([
                'form.email' => 'We could not complete sign-in with '.SocialProviders::label($provider).'. Please try again.',
            ]);
        }

        try {
            // A side is chosen only on the sign-up page. Without one (the log-in page's plain link) a new address makes no
            // account: an account never switches sides, so it is for the person to choose theirs first.
            $user = $service->resolve($provider, $social, $actor, $side, mayCreate: $side !== null);
        } catch (NoAccountYetException $e) {
            return redirect()->route('register')->with(
                'status',
                'There is no joinr.ph account for '.$e->email.' yet. Choose Joiner or Host below, then continue with '.SocialProviders::label($provider).' again.',
            );
        } catch (RuntimeException $e) {
            return redirect()->route($actor ? 'profile' : 'login')
                ->withErrors(['form.email' => $e->getMessage()]);
        }

        if (! $actor) {
            Auth::login($user, remember: true);
            request()->session()->regenerate();   // fresh id on privilege change
        }

        // Straight to their own page, not through home: a redirect hop would use up the notice below.
        $response = redirect()->intended(route($user->homeRoute()));

        // Someone who chose one side on sign-up but already had an account on the other gets that account, and is told.
        if (! $actor && $side && ! $user->wasRecentlyCreated && $user->role !== $side) {
            $response->with('notice', "You already have a {$user->role} account with this email, so you're signed in to it. An account can't switch sides.");
        }

        return $response;
    }
}
