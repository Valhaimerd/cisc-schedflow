<?php

// Isolated stand-in for the Supabase Auth password endpoint. Bind on the rehearsal network only.
$accounts = [
    'registrar1@cisc.schedflow' => getenv('REGISTRAR_ID'),
    'faculty1@cisc.schedflow' => getenv('FACULTY_ID'),
];
$input = json_decode(file_get_contents('php://input'), true) ?? [];
$email = $input['email'] ?? '';
header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $_SERVER['REQUEST_URI'] !== '/auth/v1/token?grant_type=password'
    || ! isset($accounts[$email]) || ! hash_equals(getenv('FIXTURE_PASSWORD'), $input['password'] ?? '')) {
    http_response_code(401);
    echo '{"error":"Invalid fixture login"}';

    return;
}
echo json_encode(['expires_in' => 3600, 'user' => [
    'id' => $accounts[$email], 'email' => $email, 'email_confirmed_at' => gmdate('c'),
]]);
