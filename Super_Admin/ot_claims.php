<?php
require 'db.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Super Admin sees: All TL, Sales TL (SM), Sales TM, IT, Admin, HR
$ot_scope_sql = "urm.role_name IN ('TL', 'Sub TL', 'SM', 'sales', 'Sales', 'Sales Executive', 'sales executive', 'SALES -EXE', 'Sales - Exe', 'IT', 'Admin', 'HR')
                 OR em.user_role_id IN (2, 3, 8, 9, 10, 18)
                 OR em.team_id IN (8, 9)";
$ot_back_url = 'ot_approval.php';
$ot_scope_label = 'Monthly OT hours summary for All TL, Sales TL, Sales TM, IT, Admin & HR.';

include 'header.php';
include __DIR__ . '/../includes/ot_claims_view.php';
