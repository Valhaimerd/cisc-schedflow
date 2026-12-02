<?php

namespace App\Http\Controllers\Scheduling;

use App\Scheduling\Tuki\Attachments;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class TukiAttachmentController
{
    public function store(Request $request, string $term, string $chat, Attachments $files)
    {
        $owner = RegistrarSessionController::requireRegistrar($request);
        $input = $request->validate(['file' => 'required|file|max:'.Attachments::MAX_KIB]);

        return response()->json(['attachment' => $files->upload($owner, $term, $chat, $input['file'])], 201)
            ->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, string $term, string $chat, string $attachment, Attachments $files)
    {
        $file = $files->find(RegistrarSessionController::requireRegistrar($request), $term, $chat, $attachment);
        $disk = Storage::disk('local');
        abort_unless($disk->exists(Attachments::path($attachment)), 404);

        return $disk->download(Attachments::path($attachment), $file->name, [
            'Content-Type' => $file->media_type, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }

    public function destroy(Request $request, string $term, string $chat, string $attachment, Attachments $files)
    {
        $files->remove(RegistrarSessionController::requireRegistrar($request), $term, $chat, $attachment);

        return response()->noContent();
    }
}
