<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class AgentApiController extends Controller
{
    public function heartbeat(Request $request) 
    {
        $agent = $request->attributes->get('agent'); // set by the AuthenticateAgent middleware

        $agent->forceFill(['last_seen_at' => now()])->save(); // last_seen_at isn't fillable, on purpose

        return response()->noContent();
    }
}
