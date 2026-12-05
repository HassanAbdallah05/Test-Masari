<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EnsureAdmin
{
    /**
     * The admin area is for administrators. While the admin log-in is switched off (local
     * development only, see config masari.admin.open) every visit acts as the administrator
     * account for that one request; nothing is written to the session, so a student who is
     * logged in on the same browser stays logged in on the student site.
     */
    public function handle(Request $request, Closure $next)
    {
        if (config('masari.admin.open') && ! $request->user()?->isAdmin()) {
            $adminId = User::where('role', 'admin')->value('id');
            if ($adminId) {
                Auth::onceUsingId($adminId);
            }
        }
        if (! $request->user()) {
            return redirect()->route('admin.login');
        }
        abort_unless($request->user()->isAdmin(), 403);

        return $next($request);
    }
}
