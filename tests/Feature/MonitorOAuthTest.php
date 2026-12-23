<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class MonitorOAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_discovery_and_limits(): void
    {
        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->assertUnauthorized()->assertHeader('WWW-Authenticate', 'Bearer realm="mcp", resource_metadata="http://localhost/.well-known/oauth-protected-resource/mcp"');
        $this->getJson('/.well-known/oauth-protected-resource/mcp')->assertOk()->assertJsonPath('resource', 'http://localhost/mcp');
        $this->getJson('/.well-known/oauth-authorization-server')->assertOk()->assertJsonPath('code_challenge_methods_supported.0', 'S256');
        foreach (['http://evil.test/cb', 'javascript:alert(1)', 'https://claude.ai@evil.test/path', 'https://evil.test/#fragment'] as $uri) {
            $this->postJson('/oauth/register', ['redirect_uris' => [$uri]])->assertStatus(400);
        }
        $this->get('/oauth/authorize?client_id=test')->assertRedirect('/admin/login');
    }

    public function test_consent_pkce_refresh_revoke(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        openssl_pkey_export($key, $private);
        config(['passport.private_key' => $private, 'passport.public_key' => openssl_pkey_get_details($key)['key']]);
        $user = User::factory()->create();
        $uri = 'http://127.0.0.1:1455/callback';
        $id = $this->postJson('/oauth/register', ['client_name' => 'MCP test', 'redirect_uris' => [$uri]])->assertCreated()->json('client_id');
        $this->actingAs($user);
        $q = ['client_id' => $id, 'redirect_uri' => $uri, 'state' => Str::random(32), 'response_type' => 'code', 'resource' => 'http://localhost/mcp'];
        $url = '/oauth/authorize?';
        $this->get($url.http_build_query($q))->assertStatus(400);
        $verifier = Str::random(80);
        $q += ['code_challenge_method' => 'S256', 'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=')];
        $this->get($url.http_build_query(['resource' => 'https://evil.test/mcp'] + $q))->assertStatus(400);
        $url .= http_build_query($q);
        $go = function ($deny = false) use ($url, $q) {
            $form = $this->get($url)->assertOk()->assertSee('MCP test')->assertSee('127.0.0.1');
            $r = $this->call($deny ? 'DELETE' : 'POST', '/oauth/authorize', ['auth_token' => session('authToken')])->assertRedirect();
            parse_str(parse_url($r->headers->get('Location'), PHP_URL_QUERY), $p);
            $this->assertSame($q['state'], $p['state']);

            return $p;
        };
        $this->assertSame('access_denied', $go(true)['error']);
        $params = ['grant_type' => 'authorization_code', 'client_id' => $id, 'redirect_uri' => $uri, 'code_verifier' => $verifier, 'resource' => $q['resource']];
        $this->post('/oauth/token', ['code' => $go()['code'], 'code_verifier' => Str::random(80)] + $params)->assertStatus(400);
        $params['code'] = $go()['code'];
        $tokens = $this->post('/oauth/token', $params)->assertOk()->assertJsonStructure(['access_token', 'refresh_token', 'expires_in'])->json();
        $rpc = fn ($t) => $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list', 'params' => (object) []], ['Authorization' => 'Bearer '.$t]);
        $rpc($tokens['access_token'])->assertOk()->assertJsonCount(15, 'result.tools');
        $this->post('/oauth/token', $params)->assertStatus(400);
        $fresh = $this->post('/oauth/token', ['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token'], 'client_id' => $id])->assertOk()->json();
        $this->get('/oauth/connections')->assertOk()->assertSee('MCP test');
        $this->delete('/oauth/connections/'.$id)->assertRedirect();
        app('auth')->forgetGuards();
        $rpc($fresh['access_token'])->assertUnauthorized();
        $this->post('/oauth/token', ['grant_type' => 'refresh_token', 'refresh_token' => $fresh['refresh_token'], 'client_id' => $id])->assertStatus(400);
    }
}
