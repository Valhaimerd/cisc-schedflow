<?php

return [
    'enabled' => env('SCHEDFLOW_SCHEDULING_ENABLED', false),
    'standard_cards' => env('SCHEDFLOW_STANDARD_CARDS', true),
    'faculty_enabled' => env('SCHEDFLOW_FACULTY_ENABLED', false),
    'registrar_email' => 'registrar1@cisc.schedflow',
    'registrar_id' => env('SCHEDFLOW_REGISTRAR_ID'),
    'supabase_url' => env('SUPABASE_URL'),
    'supabase_key' => env('SUPABASE_PUBLISHABLE_KEY'),
];
