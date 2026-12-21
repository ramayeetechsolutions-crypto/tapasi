<?php
require 'db.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['uid'])) {
    header("Location: ../index.php");
    exit;
}

require __DIR__ . '/../includes/team_system_details_view.php';
