<?php

namespace App\Http\Controllers;

use App\Scheduling\Tuki\Attachments;
use Inertia\Inertia;
use Inertia\Response;

class ExploreController extends Controller
{
    public function __invoke(): Response
    {
        Inertia::clearHistory();

        return Inertia::render('Explore', [
            'liveScheduling' => (bool) config('scheduling.enabled'),
            'tukiEnabled' => (bool) config('tuki.enabled'),
            'tukiWorkerAvailable' => (bool) config('tuki.worker_available'),
            'tukiAttachmentMaxKib' => Attachments::maxKib(),
        ]);
    }
}
