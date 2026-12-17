<?php
require 'db.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['salesname']) && !isset($_SESSION['uid'])) {
    header("Location: ../index.php");
    exit;
}

if (isset($_SESSION['sales_exec'])) {
    header("Location: ../Sales_Executive/dashboard.php");
    exit;
}

$teamleader_username = $_SESSION['username'] ?? '';
$displayName = $_SESSION['ename'] ?? $teamleader_username;
$tl_user_esc = $mysqli->real_escape_string($teamleader_username);
$tl_name_esc = $mysqli->real_escape_string($displayName);

$sales_team_id = 9;
$t_res = $mysqli->query("SELECT team_id FROM team_master WHERE team_name = 'Sales' LIMIT 1");
if ($t_res && $t_row = $t_res->fetch_assoc()) {
    $sales_team_id = (int)$t_row['team_id'];
}

$ot_scope_sql = "(em.team_id = '$sales_team_id' OR em.reporting_manager = '$tl_user_esc' OR em.reporting_manager = '$tl_name_esc')
                 AND em.employee_username != '$tl_user_esc'
                 AND em.team_id NOT IN (8, 9)
                 AND em.user_role_id != 18";
$ot_back_url = 'teamleader_ot_approval.php';
$ot_scope_label = 'Monthly OT hours summary for your team members.';

include 'header.php';
include __DIR__ . '/../includes/ot_claims_view.php';
