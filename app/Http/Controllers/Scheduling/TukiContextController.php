<?php

namespace App\Http\Controllers\Scheduling;

use App\Scheduling\Tuki\WorkspaceContext;
use Illuminate\Http\Request;

class TukiContextController
{
    public function __invoke(Request $request, string $term, WorkspaceContext $context): array
    {
        $input = $request->validate(['view' => 'sometimes|in:draft,published', 'selection' => 'sometimes|nullable|string|max:160']);

        $owner = RegistrarSessionController::requireRegistrar($request);

        return $context->projection($context->snapshot($term, $input['view'] ?? 'draft', $owner), $input['selection'] ?? null);
    }
}
