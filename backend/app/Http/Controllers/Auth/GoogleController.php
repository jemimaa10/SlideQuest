<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;
use Throwable;

/**
 * Log in with Google (Laravel Socialite). A Google account whose email already has
 * an account here is linked to it; otherwise a new account and profile are made.
 * Only on when GOOGLE_CLIENT_ID and GOOGLE_CLIENT_SECRET are set.
 */
class GoogleController extends Controller
{
    public static function enabled(): bool
    {
        return filled(config('services.google.client_id')) && filled(config('services.google.client_secret'));
    }

    /** Off to Google's sign-in page. */
    public function redirect(): SymfonyRedirect
    {
        abort_unless(self::enabled(), 404);

        return $this->google()->redirect();
    }

    /** The Google driver, coming back to this site's own callback address. */
    private function google(): \Laravel\Socialite\Contracts\Provider
    {
        $driver = Socialite::driver('google');

        return $driver->redirectUrl(config('services.google.redirect') ?: route('google.callback'));
    }

    /** Google sends the user back here. */
    public function callback(Request $request): RedirectResponse
    {
        abort_unless(self::enabled(), 404);

        if ($request->filled('error')) {
            return redirect()->route('login')->withErrors(['login' => __('app.auth.google_cancelled')]);
        }
        try {
            $google = $this->google()->user();
        } catch (Throwable $e) {
            report($e);

            return redirect()->route('login')->withErrors(['login' => __('app.auth.google_failed')]);
        }

        $email = mb_strtolower(trim((string) $google->getEmail()));
        if ($email === '') {
            return redirect()->route('login')->withErrors(['login' => __('app.auth.google_failed')]);
        }

        $verified = self::emailVerified($google);
        $user = User::where('google_id', $google->getId())->first();
        if ($user === null) {
            // linking by email is only safe when Google has checked the address
            if (! $verified) {
                return redirect()->route('login')->withErrors(['login' => __('app.auth.google_unverified')]);
            }
            $user = User::where('email', $email)->first();
            // never verified, or tied to another Google account: whoever set that
            // account up may not own this address
            $doubtful = $user !== null && ($user->email_verified_at === null
                || ($user->google_id !== null && $user->google_id !== $google->getId()));
            if ($doubtful) {
                self::lockOutOthers($user);
            }
        }
        $isNew = $user === null;
        if ($isNew) {
            $user = DB::transaction(function () use ($google, $email) {
                $user = User::create([
                    'name' => $google->getName() ?: Str::before($email, '@'),
                    'username' => self::freeUsername($email),
                    'email' => $email,
                    'password' => null,
                ]);
                $user->profile()->create(['locale' => App::getLocale()]);

                return $user;
            });
        }
        // the address counts as verified only if it is the one Google just checked
        $nowVerified = $verified && $user->email === $email;
        $user->forceFill([
            'google_id' => $google->getId(),
            'avatar' => $google->getAvatar(),
            'email_verified_at' => $user->email_verified_at ?? ($nowVerified ? now() : null),
        ])->save();

        Auth::login($user, remember: true);
        $request->session()->regenerate();
        $request->session()->put('locale', $user->profileOrNew()->locale);

        return redirect()->intended(route('dashboard'))
            ->with('status', __($isNew ? 'app.auth.welcome' : 'app.auth.welcome_back', ['name' => $user->name]));
    }

    /** Google's own "email_verified" claim; a missing claim counts as not verified. */
    private static function emailVerified(\Laravel\Socialite\Contracts\User $google): bool
    {
        $raw = method_exists($google, 'getRaw') ? $google->getRaw() : [];

        return filter_var($raw['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * An account whose email was never verified is about to be linked to the real owner
     * of that address. Whoever typed that email in (maybe not the owner) may know its
     * password, so the password, the "keep me logged in" token and other logins all go.
     * The owner can set a new password on the profile page.
     */
    private static function lockOutOthers(User $user): void
    {
        $user->forceFill(['password' => null, 'remember_token' => Str::random(60)])->save();
        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))
                ->table(config('session.table', 'sessions'))
                ->where('user_id', $user->id)
                ->delete();
        }
    }

    /** A username from the email ("budi.s@gmail.com" -> "budi.s"), with a number if taken. */
    public static function freeUsername(string $email): string
    {
        $base = Str::of(Str::before($email, '@'))->lower()->replaceMatches('/[^a-z0-9_.]/', '')->limit(24, '')->toString();
        $base = strlen($base) >= 3 ? $base : 'user'.$base;
        $name = $base;
        for ($n = 2; User::where('username', $name)->exists(); $n++) {
            $name = $base.$n;
        }

        return $name;
    }
}
