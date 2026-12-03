<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Scheduling\PublicScheduleController;
use App\Scheduling\AcademicHorizon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

class PublicApiController
{
    public function health(): JsonResponse
    {
        try {
            DB::select('select 1');
            $connected = true;
        } catch (Throwable) {
            $connected = false;
        }

        return response()->json([
            'status' => $connected ? 'ok' : 'unavailable',
            'version' => config('app.version'),
            'database' => $connected ? 'connected' : 'unavailable',
        ], $connected ? 200 : 503)->header('Cache-Control', 'no-store');
    }

    public function terms(Request $request, PublicScheduleController $schedules, AcademicHorizon $horizon): array
    {
        $terms = $schedules->terms($request, $horizon)->getData(true);

        return ResourcePage::from($request, $terms['terms'], ['year', 'semester', 'id'], ['year', 'semester', 'id'])
            + ['current' => $terms['current']];
    }

    public function weekly(Request $request, string $term, PublicScheduleController $schedules, AcademicHorizon $horizon): array
    {
        $timetable = $schedules->weekly($request, $term, $horizon)->getData(true);

        return ResourcePage::from($request, $timetable['entries'], ['day', 'start', 'subject', 'id'], ['subject', 'label', 'section', 'roomLabel'])
            + ['termId' => $term, 'releaseId' => $timetable['releaseId']];
    }
}
