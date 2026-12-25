<?php

namespace App\Http\Middleware;

use App\Models\Agent;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateAgent
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();

        $agent = $token ? Agent::where('token_hash', hash('sha256', $token))->whereNull('revoked_at')->first() : null;

        if (! $agent) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $request->attributes->set('agent', $agent); // controllers read it with $request->attributes->get('agent')

        return $next($request);
    }
}
