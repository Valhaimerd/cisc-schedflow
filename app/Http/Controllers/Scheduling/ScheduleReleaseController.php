<?php

namespace App\Http\Controllers\Scheduling;

use App\Scheduling\PublishTerm;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ScheduleReleaseController
{
    public function review(Request $request, string $term, PublishTerm $release): JsonResponse
    {
        RegistrarSessionController::requireRegistrar($request);
        abort_unless(Str::isUuid($term), 404);

        return response()->json($release->review($term));
    }

    public function publish(Request $request, string $term, PublishTerm $release): JsonResponse
    {
        $registrar = RegistrarSessionController::requireRegistrar($request);
        abort_unless(Str::isUuid($term), 404);
        $input = $request->validate(['expectedRevision' => 'required|integer|min:0']);
        $result = $release->publish($term, (int) $input['expectedRevision'], $registrar);

        return response()->json($result, $result['created'] ? 201 : 200);
    }
}
