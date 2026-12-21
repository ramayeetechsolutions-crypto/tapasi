<?php
require 'db.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['uid'])) {
    header("Location: ../index.php");
    exit;
}

// Restrict to XML TL login
$uid = (int)$_SESSION['uid'];
$user_role_id = 0;
$r_stmt = $mysqli->prepare("SELECT user_role_id FROM employee_master WHERE employee_id = ?");
if ($r_stmt) {
    $r_stmt->bind_param("i", $uid);
    $r_stmt->execute();
    $r_stmt->bind_result($user_role_id);
    $r_stmt->fetch();
    $r_stmt->close();
}
if ((int)$user_role_id !== 3) {
    header("Location: my_system_details.php");
    exit;
}

require __DIR__ . '/../includes/team_system_details_view.php';
