<?php

namespace App\Http\Controllers\Scheduling;

use App\Scheduling\Tuki\Attachments;
use App\Scheduling\Tuki\AttachmentStorage;
use App\Scheduling\Tuki\IntakeJobs;
use Illuminate\Http\Request;

class TukiAttachmentController
{
    public function store(Request $request, string $term, string $chat, Attachments $files)
    {
        $owner = RegistrarSessionController::requireRegistrar($request);
        abort_unless(config('tuki.worker_available'), 503, IntakeJobs::WORKER_UNAVAILABLE);
        $input = $request->validate(['file' => 'required|file|max:'.Attachments::maxKib()]);

        return response()->json(['attachment' => $files->upload($owner, $term, $chat, $input['file'])], 201)
            ->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, string $term, string $chat, string $attachment, Attachments $files, AttachmentStorage $storage)
    {
        $file = $files->find(RegistrarSessionController::requireRegistrar($request), $term, $chat, $attachment);

        return $storage->download($file);
    }

    public function destroy(Request $request, string $term, string $chat, string $attachment, Attachments $files)
    {
        $owner = RegistrarSessionController::requireRegistrar($request);
        abort_unless(config('tuki.worker_available'), 503, IntakeJobs::WORKER_UNAVAILABLE);
        $files->remove($owner, $term, $chat, $attachment);

        return response()->noContent();
    }
}
