<?php

return [
    'enabled' => env('SCHEDFLOW_TUKI_ENABLED', false),
    'pilot_term' => env('TUKI_FICTIONAL_TERM_ID'),
    'gemini_model' => env('TUKI_GEMINI_MODEL'),
    'requests_per_hour' => (int) env('TUKI_REQUESTS_PER_HOUR', 12),
    'timeout' => 15,
    'intake_lease_seconds' => (int) env('TUKI_INTAKE_LEASE_SECONDS', 45),
    'semester_budget_ms' => (int) env('TUKI_SEMESTER_BUDGET_MS', 2000),
];
