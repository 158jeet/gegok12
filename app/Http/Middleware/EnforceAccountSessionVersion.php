<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnforceAccountSessionVersion
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (!$user) {
            return $next($request);
        }

        $status = strtolower((string) ($user->status ?? 'active'));
        if (in_array($status, ['inactive', 'disabled', 'exit'], true)) {
            return $this->expire($request);
        }

        $currentVersion = (int) ($user->auth_version ?? 1);
        $sessionVersion = $request->session()->get('tagore_auth_version');

        if ($sessionVersion === null) {
            $request->session()->put('tagore_auth_version', $currentVersion);
        } elseif ((int) $sessionVersion !== $currentVersion) {
            return $this->expire($request);
        }

        return $next($request);
    }

    private function expire(Request $request): Response
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->guest(route('login'));
    }
}