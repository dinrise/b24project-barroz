<?php
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);

require_once __DIR__ . '/utils/bitrix.php';

header('Content-Type: application/json; charset=utf-8');

set_exception_handler(function ($e) {
    echo json_encode(['error' => ['message' => 'Server exception', 'details' => $e->getMessage()]], JSON_UNESCAPED_UNICODE);
    exit;
});

$domain = $_POST['domain'] ?? ($_GET['domain'] ?? '');
$auth   = $_POST['auth_id'] ?? ($_GET['auth_id'] ?? '');
$fio    = trim($_POST['fio'] ?? ($_GET['fio'] ?? ''));
$mode   = $_POST['mode'] ?? ($_GET['mode'] ?? null);
if ($mode !== 'primary' && $mode !== 'repeat') {
    $mode = null;
}

if (!$domain || !$auth) {
    echo json_encode(['error' => ['message' => 'auth/domain missing']], JSON_UNESCAPED_UNICODE);
    exit;
}
if ($fio === '') {
    echo json_encode(['error' => ['message' => 'fio missing']], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $signed   = bx_list_ot_files($auth, $domain, $fio, 'подписано', $mode);
    $toSign   = bx_list_ot_files($auth, $domain, $fio, 'на подпись', $mode);
    echo json_encode([
        'status'  => 'ok',
        'signed'  => $signed,
        'toSign'  => $toSign,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    echo json_encode(['error' => ['message' => 'list failed', 'details' => $e->getMessage()]], JSON_UNESCAPED_UNICODE);
}
