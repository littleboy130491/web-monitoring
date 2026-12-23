<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\AuthCode;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\RefreshToken;

class MonitorOAuthController extends Controller
{
    private function issuer(): string
    {
        return rtrim(config('app.url'), '/');
    }

    public function resource()
    {
        return response()->json(['resource' => $this->issuer().'/mcp', 'authorization_servers' => [$this->issuer()], 'scopes_supported' => ['mcp:use'], 'bearer_methods_supported' => ['header']]);
    }

    public function metadata()
    {
        $base = $this->issuer();

        return response()->json(['issuer' => $base, 'authorization_endpoint' => $base.'/oauth/authorize', 'token_endpoint' => $base.'/oauth/token', 'registration_endpoint' => $base.'/oauth/register', 'response_types_supported' => ['code'], 'grant_types_supported' => ['authorization_code', 'refresh_token'], 'token_endpoint_auth_methods_supported' => ['none'], 'scopes_supported' => ['mcp:use'], 'code_challenge_methods_supported' => ['S256']]);
    }

    public function register(Request $r, ClientRepository $clients)
    {
        $uris = $r->input('redirect_uris');
        $name = $r->input('client_name', 'MCP Client');
        if (! is_array($uris) || ! array_is_list($uris) || ! count($uris) || count($uris) > 8 || ! is_string($name) || ! trim($name) || mb_strlen($name) > 120 || $r->input('token_endpoint_auth_method', 'none') !== 'none') {
            return response()->json(['error' => 'invalid_client_metadata'], 400);
        }
        foreach ($uris as $uri) {
            if (! is_string($uri) || strlen($uri) > 1024 || ! preg_match('~^(?:https://(?:claude\.ai|claude\.com|chatgpt\.com|chat\.openai\.com|platform\.openai\.com|vscode\.dev|insiders\.vscode\.dev)|http://(?:localhost|127\.0\.0\.1|\[::1\])(?::[0-9]{1,5})?|(?:cursor|vscode|vscode-insiders|claude)://[a-zA-Z0-9.-]+)(?:/[a-zA-Z0-9._/+%=-]*)?$~D', $uri) || ! parse_url($uri)) {
                return response()->json(['error' => 'invalid_redirect_uri'], 400);
            }
        }
        $client = $clients->createAuthorizationCodeGrantClient(trim($name), $uris, false);

        return response()->json(['client_id' => $client->id, 'client_name' => $client->name, 'redirect_uris' => $uris, 'token_endpoint_auth_method' => 'none', 'grant_types' => ['authorization_code', 'refresh_token'], 'response_types' => ['code'], 'scope' => 'mcp:use'], 201);
    }

    public function connections(Request $request)
    {
        $clients = $request->user()->tokens()->where('revoked', false)->with('client')->get()->pluck('client')->filter()->unique('id');

        return view('oauth.connections', compact('clients'));
    }

    public function revoke(Request $request, string $client)
    {
        DB::transaction(function () use ($request, $client) {
            $tokens = $request->user()->tokens()->where('client_id', $client);
            $ids = (clone $tokens)->lockForUpdate()->pluck('id');
            RefreshToken::whereIn('access_token_id', $ids)->update(['revoked' => true]);
            AuthCode::where('user_id', $request->user()->id)->where('client_id', $client)->update(['revoked' => true]);
            $tokens->update(['revoked' => true]);
        });

        return redirect('/oauth/connections');
    }
}
