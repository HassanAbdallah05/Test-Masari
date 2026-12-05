<?php

namespace App\Http\Controllers;

use App\Models\User;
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

        // While the check is switched off (local development only, see config masari.admin.open) the
        // admin page takes any email and password and opens the administrator account.
        $unchecked = $adminOnly && config('masari.admin.open') ? User::where('role', 'admin')->first() : null;
        if ($unchecked) {
            Auth::login($unchecked);
        } elseif (! Auth::attempt($credentials, $request->boolean('remember'))) {
            throw ValidationException::withMessages(['email' => __('These details do not match an account.')]);
        }

        // The admin page turns a student away with the same error, so it does not reveal which accounts exist.
        if ($adminOnly && ! $request->user()->isAdmin()) {
            Auth::logout();
            throw ValidationException::withMessages(['email' => __('These details do not match an account.')]);
        }

        $request->session()->regenerate();
        $request->session()->put('locale', $request->user()->locale);

        return $request->user()->isAdmin() ? redirect()->route('admin.dashboard') : redirect()->intended(route('dashboard'));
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
