<?php

namespace App\Http\Controllers\Scheduling;

use App\Scheduling\Tuki\IntakeJobs;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TukiIntakeJobController
{
    public function show(Request $request, string $term, string $chat, string $job, IntakeJobs $jobs): JsonResponse
    {
        return $this->response($jobs->read(RegistrarSessionController::requireRegistrar($request), $term, $chat, $job));
    }

    public function retry(Request $request, string $term, string $chat, string $job, IntakeJobs $jobs): JsonResponse
    {
        return $this->response($jobs->retry(RegistrarSessionController::requireRegistrar($request), $term, $chat, $job));
    }

    private function response(array $job): JsonResponse
    {
        return response()->json(['job' => $job])->header('Cache-Control', 'private, no-store');
    }
}
