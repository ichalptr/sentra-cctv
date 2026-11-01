<?php

namespace App\Http\Middleware;

use App\Support\SecurityAudit;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AdministratorOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->isAdministrator()) {
            SecurityAudit::record('access.denied', $request->route()?->getName());
            abort(403, 'Tindakan ini hanya untuk Administrator IT.');
        }

        return $next($request);
    }
}
