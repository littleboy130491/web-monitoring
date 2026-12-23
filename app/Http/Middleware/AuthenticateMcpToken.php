<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateMcpToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = (string) config('monitoring.mcp_token');
        $bearer = (string) $request->bearerToken();
        if ($token !== '' && hash_equals($token, $bearer)) {
            return $next($request);
        }
        if (! config('monitoring.mcp_oauth') && $token === '') {
            abort(404);
        }
        if (config('monitoring.mcp_oauth') && $bearer !== '' && substr_count($bearer, '.') === 2) {
            $user = $request->user('api');
            if ($user && $user->tokenCan('mcp:use') && $user->canAccessPanel(\Filament\Facades\Filament::getPanel('admin'))) {
                return $next($request);
            }
        }

        return response()->json(['error' => 'Unauthorized'], 401);
    }
}
