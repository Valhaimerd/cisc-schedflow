<?php

namespace App\Http\Controllers\Scheduling;

use App\Scheduling\Tuki\ProposalReview;
use Illuminate\Http\Request;

class TukiProposalController
{
    public function index(Request $request, string $term, ProposalReview $review): array
    {
        return $review->list(RegistrarSessionController::requireRegistrar($request), $term);
    }

    public function decision(Request $request, string $term, string $proposal, ProposalReview $review): array
    {
        $input = $request->validate(['requestId' => 'required|uuid', 'version' => 'required|integer|min:1', 'decision' => 'required|in:approve,decline']);

        return ['receipt' => $review->decide(RegistrarSessionController::requireRegistrar($request),
            $term, $proposal, $input['requestId'], (int) $input['version'], $input['decision'])];
    }

    public function refresh(Request $request, string $term, string $proposal, ProposalReview $review): array
    {
        $input = $request->validate(['version' => 'required|integer|min:1']);

        return ['pending' => $review->refresh(RegistrarSessionController::requireRegistrar($request), $term, $proposal, (int) $input['version'])];
    }
}
