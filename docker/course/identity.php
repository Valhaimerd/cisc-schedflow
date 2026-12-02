<?php

// Publicly documented demo accounts for fictional data on the private course network.
$accounts = [
    'registrar1@cisc.schedflow' => ['cb55c534-4939-40c7-8e11-000000000001', '$2y$12$nypgPLHkMr3NNzz9Cibzb.FfrW.SVdfTmpVHXrx7ndGGKPii/Hm8W'],
    'faculty1@cisc.schedflow' => ['cb55c534-4939-40c7-8e11-000000000002', '$2y$12$bTAXouBBrsoDjOfgnmhV5eN898Qnmthx1TqbrqdKnbJnSPN8X/txu'],
];
header('Content-Type: application/json');
header('Cache-Control: no-store');
$login = json_decode(file_get_contents('php://input'), true);
$email = $login['email'] ?? '';
$password = $login['password'] ?? null;
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $_SERVER['REQUEST_URI'] !== '/auth/v1/token?grant_type=password'
    || ! is_string($email) || ! isset($accounts[$email]) || ! is_string($password) || ! password_verify($password, $accounts[$email][1])) {
    http_response_code(401);
    echo '{"error":"Invalid demo sign-in"}';

    return;
}
echo json_encode(['expires_in' => 3600, 'user' => ['id' => $accounts[$email][0], 'email' => $email, 'email_confirmed_at' => '2026-10-20T00:00:00Z']]);
