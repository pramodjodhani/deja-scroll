<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets the browser extension in with the shared DEJA_INGEST_TOKEN.
 */
class IngestToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('deja.ingest_token');
        $given = (string) $request->bearerToken();

        if ($expected === '' || ! hash_equals($expected, $given)) {
            return response()->json(['message' => 'Invalid or missing token.'], 401);
        }

        return $next($request);
    }
}
