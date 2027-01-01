<?php
require_once __DIR__ . '/session_bootstrap.php';
td_start_session();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$script = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
$base_url = '/';
if (stripos($script, '/includes/') !== false) {
    $parts = preg_split('~/includes/~i', $script);
    $base_url = ($parts[0] ?? '') . '/';
}

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode([
        'ok' => false,
        'code' => 'SESSION_EXPIRED',
        'message' => 'Your session has expired. Please log in again.',
        'login_url' => $base_url . 'login.php',
    ]);
    exit;
}

$_SESSION['_last_ping'] = time();
echo json_encode([
    'ok' => true,
    'ts' => $_SESSION['_last_ping'],
]);
exit;
