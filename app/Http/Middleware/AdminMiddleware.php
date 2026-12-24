<?php

namespace App\Http\Middleware;

use App\Models\Admin;
use Closure;

class AdminMiddleware
{
    public function handle($request, Closure $next)
    {
        if (! $admin = Admin::current()) {
            return redirect()->route('admin.login')->with('error', 'Log in to open the admin pages.');
        }
        // The header shows the admin menu when this is set.
        $request->attributes->set('admin', $admin);

        return $next($request);
    }
}
