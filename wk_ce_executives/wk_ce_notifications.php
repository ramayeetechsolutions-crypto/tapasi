<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require __DIR__ . '/../Executive/db.php';
require __DIR__ . '/header.php';
$wk_ce_is_tl = false;
require __DIR__ . '/../includes/wk_ce/wk_ce_notifications_view.php';
