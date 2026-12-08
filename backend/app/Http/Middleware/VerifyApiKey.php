<?php

namespace App\Http\Middleware;

use App\Models\ApiKey;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\Response;

class VerifyApiKey
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->getUser();
        $secret = $request->getPassword();

        if (! $key || ! $secret) {
            return response()->json(['message' => 'API key required'], 401);
        }

        $apiKey = ApiKey::where('key', $key)->where('is_active', true)->first();

        if (! $apiKey || ! Hash::check($secret, $apiKey->secret_hash)) {
            return response()->json(['message' => 'Invalid API key'], 401);
        }

        $apiKey->update(['last_used_at' => now()]);

        return $next($request);
    }
}
