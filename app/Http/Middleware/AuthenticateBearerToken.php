<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateBearerToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $plainTextToken = $request->bearerToken();

        if (! $plainTextToken) {
            return response()->json([
                'success' => false,
                'data' => null,
                'message' => 'Authentification requise.',
            ], 401);
        }

        $apiToken = ApiToken::query()
            ->where('token_hash', hash('sha256', $plainTextToken))
            ->first();

        if (! $apiToken) {
            return response()->json([
                'success' => false,
                'data' => null,
                'message' => 'Token invalide.',
            ], 401);
        }

        $request->attributes->set('authenticated_user_id', $apiToken->user_id);

        return $next($request);
    }
}