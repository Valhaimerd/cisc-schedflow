<?php

$storage = env('TUKI_ATTACHMENT_STORAGE', 'local');
$storageKey = env('TUKI_STORAGE_SECRET_KEY');
$attachmentKey = env('TUKI_ATTACHMENT_KEY');
$workerToken = env('TUKI_WORKER_TOKEN');

return [
    'enabled' => env('SCHEDFLOW_TUKI_ENABLED', false),
    'worker_available' => env('TUKI_WORKER_AVAILABLE', ! env('VERCEL', false))
        && ($storage !== 'supabase' || ($storageKey && $attachmentKey && $workerToken)),
    'storage' => $storage,
    'storage_key' => $storageKey,
    'attachment_key' => $attachmentKey,
    'worker_token' => $workerToken,
    'gemini_model' => env('TUKI_GEMINI_MODEL'),
    'timeout' => 15,
    'intake_lease_seconds' => (int) env('TUKI_INTAKE_LEASE_SECONDS', 45),
    'semester_budget_ms' => (int) env('TUKI_SEMESTER_BUDGET_MS', 2000),
];
