<?php

use App\Http\Controllers\Api\DraftResourceController;
use App\Http\Controllers\Api\PublicApiController;
use App\Http\Controllers\Scheduling\RegistrarSessionController;
use App\Http\Middleware\ApiJsonInput;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/health', [PublicApiController::class, 'health']);
Route::view('/docs', 'api-docs');
Route::get('/openapi.yaml', fn () => response()->file(base_path('docs/03-api/openapi.yaml'), ['Content-Type' => 'application/yaml']));

Route::middleware(['web', ApiJsonInput::class])->prefix('v1')->group(function () {
    Route::get('/auth/session', fn (Request $request) => ['csrfToken' => $request->session()->token()]);
    Route::post('/auth/login', [RegistrarSessionController::class, 'store'])->middleware('throttle:6,1');
    Route::delete('/auth/session', [RegistrarSessionController::class, 'destroy']);
    Route::get('/terms', [PublicApiController::class, 'terms']);
    Route::get('/terms/{term}/weekly', [PublicApiController::class, 'weekly'])->whereUuid('term');

    Route::prefix('/terms/{term}/{resource}')->where(['term' => '[a-fA-F0-9-]{36}', 'resource' => 'cards|placements', 'id' => '.+'])->group(function () {
        Route::get('/', [DraftResourceController::class, 'index']);
        Route::post('/', [DraftResourceController::class, 'write']);
        Route::get('/{id}', [DraftResourceController::class, 'show']);
        Route::put('/{id}', [DraftResourceController::class, 'write']);
        Route::delete('/{id}', [DraftResourceController::class, 'write']);
    });
});
