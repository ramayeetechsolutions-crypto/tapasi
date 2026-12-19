<?php
if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/excel_activity_logger.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($mysqli) && $mysqli instanceof mysqli) {
    $raw = file_get_contents('php://input');
    $data = json_decode((string)$raw, true);
    if (!is_array($data)) {
        $data = $_POST;
    }
    $actionType = trim((string)($data['action_type'] ?? 'Export'));
    $pageName   = trim((string)($data['page_name'] ?? ''));
    $fileName   = trim((string)($data['file_name'] ?? ''));
    $count      = (int)($data['records_count'] ?? 0);

    if ($pageName === '' && !empty($_SERVER['HTTP_REFERER'])) {
        $p = parse_url((string)$_SERVER['HTTP_REFERER'], PHP_URL_PATH);
        if ($p) {
            $pageName = basename($p);
        }
    }

    tapasi_log_excel_activity($mysqli, $actionType, $pageName, $fileName, $count);
}
http_response_code(204);
exit;
