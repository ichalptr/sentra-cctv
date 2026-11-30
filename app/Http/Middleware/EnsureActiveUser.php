<?php

namespace App\Http\Middleware;

use App\Support\SecurityAudit;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveUser
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->is_active) {
            SecurityAudit::record('session.revoked');
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return ($request->expectsJson() || $request->is('nvr-stream/*', 'nvr-recording/*'))
                ? response()->json(['message' => 'Akun tidak aktif. Hubungi Administrator IT.'], 401)
                : redirect()->route('login')->withErrors(['email' => 'Akun tidak aktif. Hubungi Administrator IT.']);
        }

        return $next($request);
    }
}
