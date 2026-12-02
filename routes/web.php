<?php

use App\Http\Controllers\ExploreController;
use App\Http\Controllers\Scheduling\EditorScheduleController;
use App\Http\Controllers\Scheduling\FacultyRequirementsController;
use App\Http\Controllers\Scheduling\PublicScheduleController;
use App\Http\Controllers\Scheduling\RegistrarSessionController;
use App\Http\Controllers\Scheduling\ScheduleReleaseController;
use App\Http\Controllers\Scheduling\TransferDataController;
use App\Http\Controllers\Scheduling\TransferTimetableController;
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

Route::prefix('/schedules/terms/{term}/transfer')->group(function () {
    Route::get('/timetable', TransferTimetableController::class);
    Route::get('/data', [TransferDataController::class, 'download']);
    Route::post('/review', [TransferDataController::class, 'review']);
    Route::post('/apply', [TransferDataController::class, 'apply']);
});

Route::prefix('/schedules/terms/{term}/faculty-requirements')->group(function () {
    Route::get('/', [FacultyRequirementsController::class, 'show']);
    Route::put('/preferences', [FacultyRequirementsController::class, 'preferences']);
    Route::put('/planning', [FacultyRequirementsController::class, 'planning']);
    Route::post('/requests', [FacultyRequirementsController::class, 'submit']);
    Route::put('/requests/{assessment}', [FacultyRequirementsController::class, 'submit'])->whereUuid('assessment');
    Route::delete('/requests/{assessment}', [FacultyRequirementsController::class, 'withdraw'])->whereUuid('assessment');
    Route::put('/requests/{assessment}/card', [FacultyRequirementsController::class, 'link'])->whereUuid('assessment');
});
