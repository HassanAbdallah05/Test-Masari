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

    /**
     * Who the person is, asked the same way whether or not sign-in is open.
     *
     * @return array<string,array<int,mixed>>
     */
    private function identityRules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:40'],
            'last_name' => ['required', 'string', 'max:40'],
            'username' => ['required', 'string', 'min:3', 'max:30', 'regex:/^[\pL\pN._-]+$/u', 'unique:users,username'],
        ];
    }

    public function register(Request $request)
    {
        $request->merge(['username' => Str::lower(trim((string) $request->input('username')))]);
        $open = config('masari.open_access');
        // Everyone accepts the Terms and Privacy Policy before an account is created.
        $data = $request->validate($this->identityRules() + ['terms' => ['accepted']] + ($open ? [] : [
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
        ]), ['username.regex' => __('Use letters, numbers, dots, dashes or underscores only.'), 'username.unique' => __('This username is taken. Choose another, or log in.'), 'terms.accepted' => __('Accept the Terms and Privacy Policy to create an account.')]);

        // Public sign-up always creates a student; the role column is never read from the request.
        $user = User::create([
            'first_name' => $data['first_name'], 'last_name' => $data['last_name'], 'name' => trim($data['first_name'].' '.$data['last_name']),
            'username' => $data['username'], 'email' => $data['email'] ?? null,
            // Open access asks for no password, so the account gets one nobody knows.
            'password' => $data['password'] ?? Str::random(40), 'locale' => app()->getLocale(),
        ]);
        $user->forceFill(['terms_accepted_at' => now()])->save();
        Auth::login($user, $open);
        $request->session()->regenerate();
        $request->session()->put('locale', $user->locale);

        // The next step asks for the grade level.
        return redirect()->route('grade');
    }

    public function login(Request $request)
    {
        if (! config('masari.open_access')) {
            return $this->attempt($request, admin: false);
        }

        // Open access: the username alone opens the account. No email format check and no password.
        $typed = Str::lower(trim((string) $request->validate(['username' => ['required', 'string', 'max:190']])['username']));
        $user = User::where('username', $typed)->orWhere('email', $typed)->first();
        if ($user?->isAdmin()) {
            throw ValidationException::withMessages(['username' => __('These details do not match an account.')]);
        }
        if (! $user) {
            return redirect()->route('register')->withInput(['username' => $typed])
                ->with('status', __('No account uses that username yet. Create one below.'));
        }

        Auth::login($user, true);
        $request->session()->regenerate();
        $request->session()->put('locale', $user->locale);

        return redirect()->intended(route('dashboard'));
    }

    public function adminLogin(Request $request)
    {
        // Open access (temporary): the admin area opens without an email or password.
        if (config('masari.open_access')) {
            $admin = User::where('role', 'admin')->orderBy('id')->firstOrFail();
            Auth::login($admin);
            $request->session()->regenerate();
            $request->session()->put('locale', $admin->locale);

            return redirect()->route('admin.dashboard');
        }

        return $this->attempt($request, admin: true);
    }

    private function attempt(Request $request, bool $admin)
    {
        $credentials = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            throw ValidationException::withMessages(['email' => __('These details do not match an account.')]);
        }

        // Each door only opens for its own role, with the same error so roles are not revealed.
        if ($request->user()->isAdmin() !== $admin) {
            Auth::logout();
            throw ValidationException::withMessages(['email' => __('These details do not match an account.')]);
        }

        $request->session()->regenerate();
        $request->session()->put('locale', $request->user()->locale);

        return $admin ? redirect()->route('admin.dashboard') : redirect()->intended(route('dashboard'));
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
