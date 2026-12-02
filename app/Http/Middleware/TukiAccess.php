<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Scheduling\RegistrarSessionController;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TukiAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(config('tuki.enabled'), 404);
        RegistrarSessionController::requireRegistrar($request);

        return $next($request);
    }
}
