<?php

use App\Http\Controllers\MonitorOAuthController as Monitor;
use App\Http\Middleware\MonitorOAuth;
use Illuminate\Support\Facades\Route;
use Laravel\Passport\Http\Controllers\AccessTokenController;
use Laravel\Passport\Http\Controllers\ApproveAuthorizationController;
use Laravel\Passport\Http\Controllers\AuthorizationController;
use Laravel\Passport\Http\Controllers\DenyAuthorizationController;

if (! config('monitoring.mcp_oauth')) {
    return;
}
Route::get('/.well-known/oauth-protected-resource', [Monitor::class, 'resource']);
Route::get('/.well-known/oauth-protected-resource/{path}', [Monitor::class, 'resource'])->where('path', 'mcp')->name('mcp.oauth.protected-resource.nested');
Route::get('/.well-known/oauth-authorization-server/{path?}', [Monitor::class, 'metadata'])->where('path', 'mcp');
Route::post('/oauth/register', [Monitor::class, 'register'])->middleware('throttle:20,1');
Route::post('/oauth/token', [AccessTokenController::class, 'issueToken'])->middleware(['throttle:60,1', MonitorOAuth::class]);
Route::middleware(['web', 'auth:web', MonitorOAuth::class])->group(function () {
    Route::get('/oauth/authorize', [AuthorizationController::class, 'authorize'])->name('passport.authorizations.authorize');
    Route::post('/oauth/authorize', [ApproveAuthorizationController::class, 'approve'])->name('passport.authorizations.approve');
    Route::delete('/oauth/authorize', [DenyAuthorizationController::class, 'deny'])->name('passport.authorizations.deny');
    Route::get('/oauth/connections', [Monitor::class, 'connections']);
    Route::delete('/oauth/connections/{client}', [Monitor::class, 'revoke'])->whereUuid('client');
});
