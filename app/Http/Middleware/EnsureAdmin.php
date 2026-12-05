<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsureAdmin
{
    /** The admin area is for administrators; everyone else is sent to the admin log-in page. */
    public function handle(Request $request, Closure $next)
    {
        if (! $request->user()) {
            return redirect()->route('admin.login');
        }
        abort_unless($request->user()->isAdmin(), 403);

        return $next($request);
    }
}
