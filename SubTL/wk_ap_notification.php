<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
ob_start(); // lets the page send export / redirect headers after header.php
require 'db.php';
require 'header.php';
require_once __DIR__ . '/../includes/wk_ap/wk_ap_notifications.php';
wk_ap_notifications();
