<?php

return [
    'enabled' => env('SCHEDFLOW_TUKI_ENABLED', false),
    'worker_available' => env('TUKI_WORKER_AVAILABLE', ! env('VERCEL', false)),
    'gemini_model' => env('TUKI_GEMINI_MODEL'),
    'timeout' => 15,
    'intake_lease_seconds' => (int) env('TUKI_INTAKE_LEASE_SECONDS', 45),
    'semester_budget_ms' => (int) env('TUKI_SEMESTER_BUDGET_MS', 2000),
];
