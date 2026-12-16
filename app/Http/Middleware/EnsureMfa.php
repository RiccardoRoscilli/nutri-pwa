<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Se la MFA è attiva, richiede la verifica TOTP una volta per sessione. */
class EnsureMfa
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if ($user && $user->mfa_enabled_at && ! $request->session()->get('mfa_passed')) {
            return redirect()->route('mfa.challenge');
        }

        return $next($request);
    }
}
