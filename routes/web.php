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

Route::middleware(\App\Http\Middleware\TukiAccess::class)->prefix('/schedules/terms/{term}/tuki')->group(function () {
    Route::get('/context', \App\Http\Controllers\Scheduling\TukiContextController::class);
    Route::get('/proposals', [\App\Http\Controllers\Scheduling\TukiProposalController::class, 'index']);
    Route::post('/proposals/{proposal}/decision', [\App\Http\Controllers\Scheduling\TukiProposalController::class, 'decision'])->whereUuid('proposal');
    Route::post('/proposals/{proposal}/refresh', [\App\Http\Controllers\Scheduling\TukiProposalController::class, 'refresh'])->whereUuid('proposal');
    Route::get('/chats', [\App\Http\Controllers\Scheduling\TukiChatController::class, 'index']);
    Route::post('/chats', [\App\Http\Controllers\Scheduling\TukiChatController::class, 'store']);
    Route::get('/chats/{chat}', [\App\Http\Controllers\Scheduling\TukiChatController::class, 'show'])->whereUuid(['term', 'chat']);
    Route::post('/chats/{chat}/attachments', [\App\Http\Controllers\Scheduling\TukiAttachmentController::class, 'store'])->whereUuid(['term', 'chat'])->middleware('throttle:30,1,tuki-attachment');
    Route::get('/chats/{chat}/attachments/{attachment}', [\App\Http\Controllers\Scheduling\TukiAttachmentController::class, 'show'])->whereUuid(['term', 'chat', 'attachment']);
    Route::delete('/chats/{chat}/attachments/{attachment}', [\App\Http\Controllers\Scheduling\TukiAttachmentController::class, 'destroy'])->whereUuid(['term', 'chat', 'attachment']);
    Route::get('/chats/{chat}/intake-jobs/{job}', [\App\Http\Controllers\Scheduling\TukiIntakeJobController::class, 'show'])->whereUuid(['term', 'chat', 'job']);
    Route::post('/chats/{chat}/intake-jobs/{job}/retry', [\App\Http\Controllers\Scheduling\TukiIntakeJobController::class, 'retry'])->whereUuid(['term', 'chat', 'job']);
    Route::post('/chats/{chat}/messages', \App\Http\Controllers\Scheduling\TukiMessageController::class)->whereUuid(['term', 'chat'])->middleware('throttle:90,1,tuki-chat');
    Route::post('/chats/{chat}/plan-selection', \App\Http\Controllers\Scheduling\TukiPlanController::class)->whereUuid(['term', 'chat'])->middleware('throttle:30,1,tuki-plan');
});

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
