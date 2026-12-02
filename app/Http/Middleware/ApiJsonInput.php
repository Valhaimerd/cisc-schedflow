<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ApiJsonInput
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethodSafe() && $request->getContent() !== '') {
            abort_unless($request->isJson(), 415, 'Send the body as application/json.');
            $json = json_decode($request->getContent());
            abort_unless(is_object($json), 400, 'Send a valid JSON object.');
        }

        return $next($request);
    }
}
