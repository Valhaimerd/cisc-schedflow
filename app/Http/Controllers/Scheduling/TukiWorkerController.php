<?php

namespace App\Http\Controllers\Scheduling;

use App\Scheduling\Tuki\Attachments;
use App\Scheduling\Tuki\AttachmentStorage;
use App\Scheduling\Tuki\IntakeJobs;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class TukiWorkerController
{
    public function __invoke(Request $request, string $task, IntakeJobs $jobs, Attachments $attachments, AttachmentStorage $storage): Response
    {
        $token = config('tuki.worker_token');
        $timestamp = $request->header('X-Tuki-Timestamp', '');
        $nonce = $request->header('X-Tuki-Nonce', '');
        $signature = $request->header('X-Tuki-Signature', '');
        abort_unless(config('scheduling.enabled') && config('tuki.enabled') && AttachmentStorage::backend() === 'supabase'
            && is_string($token) && $token !== '' && ctype_digit($timestamp)
            && abs(now()->timestamp - (int) $timestamp) <= 120 && Str::isUuid($nonce)
            && hash_equals(hash_hmac('sha256', "$task:$timestamp:$nonce", $token), $signature), 404);
        abort_unless(Cache::add("tuki-worker:$nonce", true, now()->addMinutes(5)), 404);

        if ($task === 'prune') {
            $jobs->prune();
            $attachments->purge();
            $storage->purgeOrphans(100);
        } else {
            $jobs->workOnce();
        }

        return response()->noContent()->header('Cache-Control', 'private, no-store');
    }
}
