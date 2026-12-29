<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require 'db.php';
require 'header.php';
$wk_ce_is_tl = true;
require __DIR__ . '/../includes/wk_ce/wk_production_report_view.php';
