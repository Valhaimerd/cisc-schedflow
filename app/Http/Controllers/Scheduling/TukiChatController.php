<?php

namespace App\Http\Controllers\Scheduling;

use App\Scheduling\Tuki\Conversations;
use Illuminate\Http\Request;

class TukiChatController
{
    public function index(Request $request, string $term, Conversations $chats): array
    {
        $request->validate(['page' => 'sometimes|integer|min:1|max:100000']);

        return $chats->listing(RegistrarSessionController::requireRegistrar($request), $term, $request->integer('page', 1));
    }

    public function store(Request $request, string $term, Conversations $chats): array
    {
        $in = $request->validate(['id' => 'required|uuid']);

        return $chats->create(RegistrarSessionController::requireRegistrar($request), $term, $in['id']);
    }

    public function show(Request $request, string $term, string $chat, Conversations $chats)
    {
        $in = $request->validate(['before' => 'sometimes|integer|min:1']);

        return response()->json($chats->detail(RegistrarSessionController::requireRegistrar($request), $term, $chat, $in['before'] ?? null))
            ->header('Cache-Control', 'private, no-store');
    }
}
