<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Totp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The administrator's Settings page and two-factor authentication. Name, email and password are
 * saved by AccountController, the same as for students.
 */
class SettingsController extends Controller
{
    public function show(Request $request): View
    {
        $user = $request->user();

        return view('admin.settings', [
            'user' => $user,
            'twoFactorOn' => $user->two_factor_confirmed_at !== null,
            'setupKey' => $user->two_factor_confirmed_at === null ? $user->two_factor_secret : null,
            'setupUri' => $user->two_factor_secret && $user->two_factor_confirmed_at === null ? Totp::uri($user->two_factor_secret, $user->email) : null,
            'codesLeft' => count($user->two_factor_recovery_codes ?? []),
        ]);
    }

    /** Starts the set-up: a new secret is kept, but nothing is asked at log-in until a code from the app confirms it. */
    public function startTwoFactor(Request $request): RedirectResponse
    {
        abort_if($request->user()->two_factor_confirmed_at !== null, 409);
        $request->user()->forceFill(['two_factor_secret' => Totp::secret(), 'two_factor_recovery_codes' => null])->save();

        return $this->back();
    }

    public function confirmTwoFactor(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_if($user->two_factor_secret === null || $user->two_factor_confirmed_at !== null, 409);
        $data = $request->validate(['code' => ['required', 'string', 'max:12']]);
        if (! Totp::verify($user->two_factor_secret, $data['code'])) {
            throw ValidationException::withMessages(['code' => __('That code is not right. Enter the current code from your app.')]);
        }
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();

        return $this->back(__('Two-factor authentication is on.'))->with('recovery_codes', $this->newCodes($user));
    }

    public function newRecoveryCodes(Request $request): RedirectResponse
    {
        abort_if($request->user()->two_factor_confirmed_at === null, 409);

        return $this->back(__('New recovery codes created. The old ones no longer work.'))->with('recovery_codes', $this->newCodes($request->user()));
    }

    /** Cancels a set-up that was never confirmed, or turns two-factor off. Turning it off asks for the password. */
    public function stopTwoFactor(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($user->two_factor_confirmed_at !== null) {
            $data = $request->validate(['two_factor_password' => ['required', 'string']]);
            if (! Hash::check($data['two_factor_password'], $user->password)) {
                throw ValidationException::withMessages(['two_factor_password' => __('The current password is not correct.')]);
            }
        }
        $wasOn = $user->two_factor_confirmed_at !== null;
        $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();

        return $this->back($wasOn ? __('Two-factor authentication is off.') : null);
    }

    /**
     * Eight single-use codes for when the authenticator app is not at hand.
     *
     * @return array<int,string>
     */
    private function newCodes(User $user): array
    {
        $codes = collect(range(1, 8))->map(fn () => Str::lower(Str::random(5).'-'.Str::random(5)))->all();
        $user->forceFill(['two_factor_recovery_codes' => $codes])->save();

        return $codes;
    }

    private function back(?string $message = null): RedirectResponse
    {
        $redirect = redirect()->to(route('admin.settings').'#two-factor');

        return $message ? $redirect->with('status', $message) : $redirect;
    }
}
