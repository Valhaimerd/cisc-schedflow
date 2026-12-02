<?php

use App\Http\Controllers\Scheduling\TukiWorkerController;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\PrivateWorkspace;
use App\Http\Middleware\SchedulingRequestLog;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            Route::post('/internal/tuki/{task}', TukiWorkerController::class)->whereIn('task', ['work', 'prune']);
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SchedulingRequestLog::class);
        $middleware->web(append: [
            HandleInertiaRequests::class,
            PrivateWorkspace::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*', 'schedules/terms/*/tuki/*', 'internal/tuki/*') || $request->expectsJson());
        $exceptions->render(\App\Http\ApiErrors::render(...));
        $exceptions->respond(\App\Http\ApiErrors::workspace(...));
    })
    ->create();
