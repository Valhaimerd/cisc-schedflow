<?php

namespace App\Http\Controllers\Scheduling;

use App\Scheduling\Tuki\Proposals;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TukiPlanController
{
    public function __invoke(Request $request, string $term, string $chat, Proposals $proposals): JsonResponse
    {
        $owner = RegistrarSessionController::requireRegistrar($request);
        $selection = $request->validate([
            'requestId' => 'required|uuid', 'sourceRequestId' => 'required|uuid',
            'optionId' => 'required|regex:/\A[a-f0-9]{64}\z/', 'editorRevision' => 'required|integer|min:0',
        ]);
        $selection['editorRevision'] = (int) $selection['editorRevision'];

        return response()->json(['proposal' => $proposals->stagePlan($owner, $term, $chat, $selection)])
            ->header('Cache-Control', 'private, no-store');
    }
}
