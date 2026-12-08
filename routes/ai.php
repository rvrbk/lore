<?php

use App\Http\Middleware\ScopeToCurrentUser;
use App\Mcp\Servers\LoreServer;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;

// Discovery and client registration for OAuth. Registration is open to anyone, so it is rate limited.
Route::middleware('throttle:60,1,oauth-discovery')->group(fn () => Mcp::oauthRoutes());

// Sanctum goes first: Passport's guard blanks the Authorization header when it does not recognise a token.
Mcp::web('/mcp/lore', LoreServer::class)
    ->middleware(['auth:sanctum,api', ScopeToCurrentUser::class, 'throttle:120,1'])
    ->name('mcp.lore');
