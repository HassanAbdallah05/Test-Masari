<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsureStudent
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->user()->isAdmin()) {
            return redirect()->route('admin.dashboard');
        }
        if (! $request->user()->profile->onboarded_at && ! $request->routeIs('onboarding*', 'logout')) {
            return redirect()->route('onboarding');
        }

        return $next($request);
    }
}
