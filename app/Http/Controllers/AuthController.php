<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Totp;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function showLogin()
    {
        return view('auth.login', ['admin' => false]);
    }

    public function showAdminLogin()
    {
        // With the admin log-in switched off there is nothing to enter: the admin area opens directly.
        if (config('masari.admin.open')) {
            return redirect()->route('admin.dashboard');
        }

        return view('auth.login', ['admin' => true]);
    }

    public function showRegister()
    {
        return view('auth.register');
    }

    public function showForgot()
    {
        return view('auth.forgot');
    }

    public function showReset(Request $request, string $token)
    {
        return view('auth.reset', ['token' => $token, 'email' => $request->query('email')]);
    }

    public function register(Request $request)
    {
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);
        // Accepting the Terms and Privacy Policy is required. Interest profiling is a separate, optional choice.
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
            'terms' => ['accepted'],
            'profiling' => ['nullable', 'boolean'],
        ], [
            'email.unique' => __('This email already has an account. Log in instead.'),
            'terms.accepted' => __('Accept the Terms and Privacy Policy to create an account.'),
        ]);

        // Public sign-up always creates a student; the role column is never read from the request.
        $user = User::create([
            'first_name' => $data['first_name'], 'last_name' => $data['last_name'], 'name' => trim($data['first_name'].' '.$data['last_name']),
            'email' => $data['email'], 'password' => $data['password'], 'locale' => app()->getLocale(),
            'profiling_enabled' => (bool) ($data['profiling'] ?? false),
        ]);
        $user->forceFill(['terms_accepted_at' => now()])->save();
        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('locale', $user->locale);

        // The next step asks for the grade level.
        return redirect()->route('grade');
    }

    /** The log-in page takes students and administrators; each lands in their own area. */
    public function login(Request $request)
    {
        return $this->attempt($request, adminOnly: false);
    }

    /** The administrator log-in page opens the admin area only. */
    public function adminLogin(Request $request)
    {
        return $this->attempt($request, adminOnly: true);
    }

    private function attempt(Request $request, bool $adminOnly)
    {
        $credentials = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        $credentials['email'] = Str::lower(trim($credentials['email']));

        // The admin page turns a student away with the same error, so it does not reveal which accounts exist.
        $user = Auth::validate($credentials) ? Auth::getLastAttempted() : null;
        if (! $user || ($adminOnly && ! $user->isAdmin())) {
            throw ValidationException::withMessages(['email' => __('These details do not match an account.')]);
        }

        // With two-factor authentication on, the password is only the first step.
        if ($user->two_factor_confirmed_at !== null) {
            $request->session()->put('two_factor', ['id' => $user->id, 'remember' => $request->boolean('remember')]);

            return redirect()->route('two-factor');
        }

        return $this->enter($request, $user, $request->boolean('remember'));
    }

    public function showTwoFactor(Request $request)
    {
        return $request->session()->has('two_factor') ? view('auth.two-factor') : redirect()->route('login');
    }

    /** The second step: a code from the authenticator app, or one of the recovery codes (each works once). */
    public function twoFactor(Request $request)
    {
        $pending = $request->session()->get('two_factor');
        $user = $pending ? User::find($pending['id']) : null;
        if (! $user || $user->two_factor_confirmed_at === null) {
            return redirect()->route('login');
        }
        $code = trim((string) $request->validate(['code' => ['required', 'string', 'max:20']])['code']);

        if (! Totp::verify($user->two_factor_secret, $code)) {
            $codes = $user->two_factor_recovery_codes ?? [];
            $used = array_search(Str::lower($code), $codes, true);
            if ($used === false) {
                throw ValidationException::withMessages(['code' => __('That code is not right.')]);
            }
            unset($codes[$used]);
            $user->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();
        }
        $request->session()->forget('two_factor');

        return $this->enter($request, $user, (bool) $pending['remember']);
    }

    private function enter(Request $request, User $user, bool $remember)
    {
        Auth::login($user, $remember);
        $request->session()->regenerate();
        $request->session()->put('locale', $user->locale);

        return $user->isAdmin() ? redirect()->route('admin.dashboard') : redirect()->intended(route('dashboard'));
    }

    public function logout(Request $request)
    {
        $locale = app()->getLocale();
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $request->session()->put('locale', $locale);

        return redirect()->route('home');
    }

    public function sendReset(Request $request)
    {
        $request->validate(['email' => ['required', 'email']]);
        Password::sendResetLink($request->only('email'));

        // Same answer whether or not the address exists.
        return back()->with('status', __('If that address has an account, a reset link is on its way.'));
    }

    public function reset(Request $request)
    {
        $request->validate([
            'token' => ['required'], 'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
        ]);

        $status = Password::reset($request->only('email', 'password', 'password_confirmation', 'token'), function (User $user, string $password) {
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
            event(new PasswordReset($user));
        });

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => __('This reset link is no longer valid. Request a new one.')]);
        }

        return redirect()->route('login')->with('status', __('Password changed. Log in with the new one.'));
    }
}
