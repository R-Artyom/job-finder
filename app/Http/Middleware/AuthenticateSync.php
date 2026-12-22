<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateSync
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = config('services.sync.token');

        if (!is_string($token) || trim($token) === ''
            || !preg_match('/^Bearer +([^\s,]+)$/iD', $request->header('Authorization', ''), $matches)
            || !hash_equals($token, $matches[1])) {
            return response()->json(['message' => 'Unauthorized'], 401, ['WWW-Authenticate' => 'Bearer']);
        }

        return $next($request);
    }
}
