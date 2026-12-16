<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsureRole
{
    public function handle(Request $request, Closure $next, string $role)
    {
        $user = $request->user();
        abort_unless($user && $user->role === $role, 403);
        if ($role === 'patient' && ! $user->linkedPatient()) {
            abort(403, 'Accesso al portale revocato o non associato.');
        }

        return $next($request);
    }
}
