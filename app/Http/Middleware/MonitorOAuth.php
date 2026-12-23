<?php

namespace App\Http\Middleware;

use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;

class MonitorOAuth
{
    public function handle(Request $request, Closure $next)
    {
        $resource = $request->input('resource');
        if ($resource !== null && $resource !== rtrim(config('app.url'), '/').'/mcp') {
            return response()->json(['error' => 'invalid_target'], 400);
        }
        if ($request->is('oauth/token')) {
            if (! in_array($request->input('grant_type'), ['authorization_code', 'refresh_token'], true)) {
                return response()->json(['error' => 'unsupported_grant_type'], 400);
            }
        } else {
            abort_unless($request->user()->canAccessPanel(Filament::getPanel('admin')), 403);
            if ($request->is('oauth/authorize') && $request->isMethod('GET')) {
                if ($request->query('code_challenge_method') !== 'S256' || ! is_string($request->query('code_challenge')) || ! preg_match('/^[a-zA-Z0-9_-]{43}$/D', $request->query('code_challenge')) || ! $request->filled('redirect_uri') || $request->query('response_type') !== 'code') {
                    return response()->json(['error' => 'invalid_request'], 400);
                }
                $request->query->set('prompt', 'consent');
            }
        }
        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Frame-Options', 'DENY');

        return $response;
    }
}
