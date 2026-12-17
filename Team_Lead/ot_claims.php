<?php
require 'db.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$teamleader_username = $_SESSION['username'] ?? '';
$safe_tl_username = $mysqli->real_escape_string($teamleader_username);
$tl_query = "SELECT team_id, employee_name FROM employee_master WHERE employee_username = '$safe_tl_username' LIMIT 1";
$tl_result = $mysqli->query($tl_query);
$teamleader_data = $tl_result ? $tl_result->fetch_assoc() : [];
$teamleader_team_id = (int)($teamleader_data['team_id'] ?? 0);
$teamleader_name = trim((string)($teamleader_data['employee_name'] ?? ''));
$safe_tl_name = $mysqli->real_escape_string($teamleader_name);

$tl_match_parts = [];
if ($safe_tl_name !== '') {
    $tl_match_parts[] = "TRIM(em.reporting_manager) = '$safe_tl_name'";
}
if ($safe_tl_username !== '') {
    $tl_match_parts[] = "TRIM(em.reporting_manager) = '$safe_tl_username'";
}
if ($teamleader_team_id > 0) {
    $tl_match_parts[] = "(em.team_id > 0 AND em.team_id = '$teamleader_team_id')";
}
$tl_member_condition = !empty($tl_match_parts) ? '(' . implode(' OR ', $tl_match_parts) . ')' : '1=0';

$ot_scope_sql = "$tl_member_condition AND em.user_role_id IN (4, 11)";
$ot_back_url = 'teamleader_ot_approval.php';
$ot_scope_label = 'Monthly OT hours summary for your team members.';

include 'header.php';
include __DIR__ . '/../includes/ot_claims_view.php';
