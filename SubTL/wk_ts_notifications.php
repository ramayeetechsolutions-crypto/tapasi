<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require 'db.php';
$wk_ts_role = 'subtl';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_SESSION['username'])) { http_response_code(401); header('Location: ../index.php'); exit; }
    $wk_ts_api_only = true;
    require __DIR__ . '/../includes/wk_ts/wk_ts_notifications_view.php';
    exit;
}
require 'header.php';
require __DIR__ . '/../includes/wk_ts/wk_ts_notifications_view.php';