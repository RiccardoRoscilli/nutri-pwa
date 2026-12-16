<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $request): array
    {
        $user = $request->user();

        return array_merge(parent::share($request), [
            'auth' => [
                'user' => $user ? [
                    'name' => $user->name,
                    'role' => $user->role,
                    'mfa' => (bool) $user->mfa_enabled_at,
                ] : null,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'result' => fn () => $request->session()->get('result'),
            ],
            'unread' => fn () => $user ? \App\Models\InAppNotification::where('user_id', $user->id)->whereNull('read_at')->count() : 0,
        ]);
    }
}
