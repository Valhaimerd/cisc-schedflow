<?php

use App\Http\Controllers\ExploreController;
use App\Http\Controllers\Scheduling\EditorScheduleController;
use App\Http\Controllers\Scheduling\PublicScheduleController;
use App\Http\Controllers\Scheduling\RegistrarSessionController;
use App\Http\Controllers\Scheduling\ScheduleReleaseController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', ExploreController::class);
Route::get('/welcome', fn () => Inertia::render('Welcome'));
Route::redirect('/welcome.html', '/welcome');
Route::redirect('/staff', '/explore');
Route::get('/explore', ExploreController::class)->name('explore');
Route::get('/schedules/terms', [PublicScheduleController::class, 'terms']);
Route::get('/schedules/terms/{term}/weekly', [PublicScheduleController::class, 'weekly']);
Route::get('/schedules/terms/{term}/versions', [PublicScheduleController::class, 'versions']);
Route::post('/schedules/session', [RegistrarSessionController::class, 'store'])->middleware('throttle:6,1');
Route::delete('/schedules/session', [RegistrarSessionController::class, 'destroy']);
Route::get('/schedules/terms/{term}/editor', [EditorScheduleController::class, 'show']);
Route::post('/schedules/terms/{term}/commands', [EditorScheduleController::class, 'command']);
Route::get('/schedules/terms/{term}/release', [ScheduleReleaseController::class, 'review']);
Route::post('/schedules/terms/{term}/release', [ScheduleReleaseController::class, 'publish']);
