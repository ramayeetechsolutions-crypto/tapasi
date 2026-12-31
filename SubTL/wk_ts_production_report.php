<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require 'db.php';
require 'header.php';
$wk_ts_role = 'subtl';
require __DIR__ . '/../includes/wk_ts/wk_ts_production_report_view.php';