<?php
// -------------------------------------------------------------
// FILE: teamleader_ot_approval.php
// PURPOSE: Team Leader interface to Approve/Reject OT claims
// -------------------------------------------------------------

require 'db.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if user is logged in and is a Team Leader
$teamleader_username = $_SESSION['username'] ?? '';
$teamleader_id = $_SESSION['uid'] ?? 0;

// Get team leader's team and name
$safe_tl_username = $mysqli->real_escape_string($teamleader_username);
$tl_query = "SELECT team_id, employee_name FROM employee_master WHERE employee_username = '$safe_tl_username'";
$tl_result = $mysqli->query($tl_query);
$teamleader_data = $tl_result ? $tl_result->fetch_assoc() : [];
$teamleader_team_id = (int)($teamleader_data['team_id'] ?? 0);
$teamleader_name = trim((string)($teamleader_data['employee_name'] ?? ''));
$safe_tl_name = $mysqli->real_escape_string($teamleader_name);
$tl_approver_label = $teamleader_name !== '' ? "$teamleader_name ($teamleader_username)" : $teamleader_username;
$safe_tl_approver = $mysqli->real_escape_string($tl_approver_label);

$tl_match_parts = [];
$tl_match_parts_em2 = [];
if ($safe_tl_name !== '') {
    $tl_match_parts[] = "TRIM(em.reporting_manager) = '$safe_tl_name'";
    $tl_match_parts_em2[] = "TRIM(em2.reporting_manager) = '$safe_tl_name'";
}
if ($safe_tl_username !== '') {
    $tl_match_parts[] = "TRIM(em.reporting_manager) = '$safe_tl_username'";
    $tl_match_parts_em2[] = "TRIM(em2.reporting_manager) = '$safe_tl_username'";
}
if ($teamleader_team_id > 0) {
    $tl_match_parts[] = "(em.team_id > 0 AND em.team_id = '$teamleader_team_id')";
    $tl_match_parts_em2[] = "(em2.team_id > 0 AND em2.team_id = '$teamleader_team_id')";
}
$tl_member_condition = !empty($tl_match_parts) ? '(' . implode(' OR ', $tl_match_parts) . ')' : '1=0';
$tl_member_condition_em2 = !empty($tl_match_parts_em2) ? '(' . implode(' OR ', $tl_match_parts_em2) . ')' : '1=0';

// --- 1. HANDLE APPROVAL/REJECTION ---
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action']) && isset($_POST['ot_id'])) {
        $ot_id = $_POST['ot_id'];
        $action = $_POST['action'];
        $admin_remarks = $mysqli->real_escape_string($_POST['admin_remarks'] ?? '');
        
        // Verify OT claim belongs to team member in same team
        $verify_query = "SELECT la.*, em.team_id 
                         FROM leave_applications la
                         JOIN employee_master em ON la.employee_username = em.employee_username
                         WHERE la.id = '$ot_id' 
                         AND $tl_member_condition 
                         AND em.user_role_id IN (4, 11) 
                         AND la.request_type IN ('Leave', 'OT_Claim', 'Comp_Off_Leave', 'Permission')";
        $verify_result = $mysqli->query($verify_query);
        
        if ($verify_result->num_rows > 0) {
            $status = ($action == 'approve') ? 'Approved' : 'Rejected';
            
            $update_sql = "UPDATE leave_applications 
                          SET status = '$status', 
                              admin_remarks = '$admin_remarks',
                              approved_by = '$safe_tl_approver',
                              approved_at = NOW()
                          WHERE id = '$ot_id'";
            
            if ($mysqli->query($update_sql)) {
                $msg = "OT claim " . strtolower($status) . " successfully!";
                $msg_type = "success";
            } else {
                $msg = "Error: " . $mysqli->error;
                $msg_type = "danger";
            }
        } else {
            $msg = "You are not authorized to modify this OT claim!";
            $msg_type = "danger";
        }
    }
    
    // Handle bulk actions (only for pending claims)
    if (isset($_POST['bulk_action']) && isset($_POST['selected_claims'])) {
        $bulk_action = $_POST['bulk_action'];
        $selected_ids = $_POST['selected_claims'];
        $bulk_remarks = $mysqli->real_escape_string($_POST['bulk_remarks'] ?? '');
        
        $status = ($bulk_action == 'approve') ? 'Approved' : 'Rejected';
        $ids_str = implode(',', array_map('intval', $selected_ids));
        
        // Verify all selected claims belong to team members AND are pending
        $verify_query = "SELECT la.id 
                         FROM leave_applications la
                         JOIN employee_master em ON la.employee_username = em.employee_username
                         WHERE la.id IN ($ids_str) 
                         AND $tl_member_condition 
                         AND em.user_role_id IN (4, 11) 
                         AND la.request_type IN ('Leave', 'OT_Claim', 'Comp_Off_Leave', 'Permission')
                         AND la.status = 'Pending'";
        $verify_result = $mysqli->query($verify_query);
        
        if ($verify_result->num_rows > 0) {
            $update_sql = "UPDATE leave_applications 
                          SET status = '$status', 
                              admin_remarks = CONCAT(COALESCE(admin_remarks, ''), ' [Bulk: $bulk_remarks]'),
                              approved_by = '$safe_tl_approver',
                              approved_at = NOW()
                          WHERE id IN ($ids_str) 
                          AND status = 'Pending'";
            
            if ($mysqli->query($update_sql)) {
                $msg = "Bulk action completed! " . $verify_result->num_rows . " claims " . strtolower($status);
                $msg_type = "success";
            } else {
                $msg = "Error in bulk update: " . $mysqli->error;
                $msg_type = "danger";
            }
        } else {
            $msg = "No valid pending claims found for bulk action!";
            $msg_type = "warning";
        }
    }
}

// --- 2. FILTERS (STATUS, TYPE, EMPLOYEE) ---
$status_filter = $_GET['status'] ?? 'all'; // all, pending, approved, rejected
$status_condition = "";
if ($status_filter == 'pending') {
    $status_condition = "AND la.status = 'Pending'";
} elseif ($status_filter == 'approved') {
    $status_condition = "AND la.status = 'Approved'";
} elseif ($status_filter == 'rejected') {
    $status_condition = "AND la.status = 'Rejected'";
}

$type_filter = $_GET['type'] ?? 'all'; // all, Leave, OT_Claim, Permission
$type_condition = "";
if ($type_filter == 'Leave' || $type_filter == 'leave') {
    $type_condition = "AND la.request_type = 'Leave'";
} elseif ($type_filter == 'OT_Claim' || $type_filter == 'ot') {
    $type_condition = "AND la.request_type = 'OT_Claim'";
} elseif ($type_filter == 'Permission' || $type_filter == 'permission') {
    $type_condition = "AND la.request_type = 'Permission'";
}

$employee_filter = $_GET['employee'] ?? 'all';
$employee_condition = "";
if ($employee_filter != 'all' && !empty($employee_filter)) {
    $safe_emp = $mysqli->real_escape_string($employee_filter);
    $employee_condition = "AND la.employee_username = '$safe_emp'";
}

$month_filter = $_GET['month'] ?? 'all';
$month_condition = "";
if ($month_filter != 'all' && is_numeric($month_filter) && (int)$month_filter >= 1 && (int)$month_filter <= 12) {
    $month_condition = "AND MONTH(la.from_date) = " . (int)$month_filter;
}

// Fetch employee list for filter dropdown
$emp_dropdown_query = "SELECT DISTINCT em.employee_username, em.employee_name 
                      FROM employee_master em 
                      WHERE ($tl_member_condition AND em.user_role_id IN (4, 11))
                         OR em.employee_username IN (
                             SELECT DISTINCT la.employee_username 
                             FROM leave_applications la 
                             JOIN employee_master em2 ON la.employee_username = em2.employee_username 
                             WHERE $tl_member_condition_em2 
                             AND la.request_type IN ('Leave', 'OT_Claim', 'Comp_Off_Leave', 'Permission')
                         )
                      ORDER BY em.employee_name ASC";
$emp_dropdown_result = $mysqli->query($emp_dropdown_query);
$employee_list = [];
if ($emp_dropdown_result && $emp_dropdown_result->num_rows > 0) {
    while ($emp_row = $emp_dropdown_result->fetch_assoc()) {
        $employee_list[] = $emp_row;
    }
}

// Helper query params for tab links
$type_param = ($type_filter != 'all' && !empty($type_filter)) ? '&type=' . urlencode($type_filter) : '';
$emp_param = ($employee_filter != 'all' && !empty($employee_filter)) ? '&employee=' . urlencode($employee_filter) : '';
$month_param = ($month_filter != 'all' && !empty($month_filter)) ? '&month=' . urlencode($month_filter) : '';

// --- 3. HANDLE EXCEL DOWNLOAD ---
if (isset($_GET['download']) && $_GET['download'] == 'excel') {
    // Fetch data for Excel
    $excel_query = "SELECT 
                    la.from_date as Date,
                    em.employee_name as 'Employee Name',
                    em.employee_username as 'Employee ID',
                    la.request_type as 'Type',
                    pm.process_name as Process,
                    la.article as Article,
                    la.count as Count,
                    la.start_time as 'Start Time',
                    la.end_time as 'End Time',
                    la.total_hours as 'Total Hours',
                    la.reason as Reason,
                    la.status as Status,
                    la.admin_remarks as Remarks,
                    la.approved_by as 'Approved By',
                    DATE_FORMAT(la.approved_at, '%d-%b-%Y %H:%i') as 'Approved Date'
                   FROM leave_applications la
                   JOIN employee_master em ON la.employee_username = em.employee_username
                   LEFT JOIN process_master pm ON la.process = pm.process_id
                   WHERE $tl_member_condition 
                   AND em.user_role_id IN (4, 11) 
                   AND la.request_type IN ('Leave', 'OT_Claim', 'Comp_Off_Leave', 'Permission')
                   $status_condition
                   $type_condition
                   $employee_condition
                   $month_condition
                   ORDER BY la.from_date DESC, la.id DESC";
    
    $excel_result = $mysqli->query($excel_query);
    
    // Generate Excel content without external libraries
    header('Content-Type: application/vnd.ms-excel');
    header('Content-Disposition: attachment; filename="OT_Claims_Team_' . $teamleader_team_id . '_' . date('Y-m-d') . '.xls"');
    
    echo '<table border="1">';
    echo '<tr><th colspan="15" style="background-color:#4CAF50;color:white;font-size:16px;">OT CLAIMS REPORT - TEAM ' . $teamleader_team_id . '</th></tr>';
    echo '<tr><th colspan="15">Generated on: ' . date('d-M-Y H:i:s') . ' | Generated by: ' . $teamleader_username . '</th></tr>';
    echo '<tr>';
    
    // Headers
    if ($excel_result && $excel_result->num_rows > 0) {
        $row = $excel_result->fetch_assoc();
        foreach (array_keys($row) as $header) {
            echo '<th style="background-color:#f2f2f2;font-weight:bold;">' . $header . '</th>';
        }
        
        // Reset pointer
        $excel_result->data_seek(0);
        
        // Data rows
        while ($row = $excel_result->fetch_assoc()) {
            echo '<tr>';
            foreach ($row as $cell) {
                echo '<td>' . htmlspecialchars($cell ?? '') . '</td>';
            }
            echo '</tr>';
        }
    } else {
        echo '<tr><td colspan="15" style="text-align:center;">No data available</td></tr>';
    }
    
    echo '</table>';
    exit();
}

include 'header.php';
?>

<style>
    /* Status Badges */
    .status-Pending { background-color: #fff3cd; color: #856404; border: 1px solid #ffeeba; }
    .status-Approved { background-color: #d1e7dd; color: #0f5132; border: 1px solid #badbcc; }
    .status-Rejected { background-color: #f8d7da; color: #842029; border: 1px solid #f5c2c7; }
    
    /* Type Badges */
    .badge-ot { background-color: #6f42c1; color: white; }
    .badge-comp { background-color: #198754; color: white; }
    .badge-permission { background-color: #0dcaf0; color: #000; }

    /* Highlight rows */
    .table-hover tbody tr:hover { background-color: rgba(0,123,255,0.1); }
    
    /* Checkbox column */
    .select-checkbox { width: 30px; }
    
    /* Action buttons (transparent with semantic color at rest, filled on hover) */
    .btn-approve,
    .btn-reject {
        background: transparent !important;
        background-color: transparent !important;
        border: 1px solid transparent !important;
        font-weight: 600 !important;
        font-size: 0.8rem !important;
        padding: 4px 10px !important;
        border-radius: 6px !important;
        display: inline-flex !important;
        align-items: center !important;
        gap: 5px !important;
        box-shadow: none !important;
        transition: background-color 0.18s ease, color 0.18s ease, border-color 0.18s ease, box-shadow 0.18s ease !important;
    }
    .btn-approve,
    .btn-approve i {
        color: #198754 !important;
    }
    .btn-approve:hover {
        background-color: #198754 !important;
        border-color: #198754 !important;
        color: #ffffff !important;
        box-shadow: 0 2px 6px rgba(25, 135, 84, 0.28) !important;
    }
    .btn-approve:hover i {
        color: #ffffff !important;
    }
    .btn-reject,
    .btn-reject i {
        color: #dc3545 !important;
    }
    .btn-reject:hover {
        background-color: #dc3545 !important;
        border-color: #dc3545 !important;
        color: #ffffff !important;
        box-shadow: 0 2px 6px rgba(220, 53, 69, 0.28) !important;
    }
    .btn-reject:hover i {
        color: #ffffff !important;
    }
    
    /* Disabled action buttons */
    .btn-disabled { 
        background: transparent !important;
        background-color: transparent !important; 
        color: #6c757d !important;
        border: 1px solid transparent !important;
        cursor: not-allowed;
        opacity: 0.75;
        font-size: 0.8rem !important;
        padding: 4px 10px !important;
    }
    
    /* Bulk action panel */
    .bulk-panel {
        background-color: var(--ash, #6c757d) !important;
        color: white;
        border-radius: 8px;
        padding: 15px;
        margin-bottom: 20px;
    }
    
    /* Team stats cards */
    .stat-card {
        background: white;
        border-radius: 8px;
        padding: 16px 20px;
        box-shadow: 0 2px 4px rgba(0,0,0,0.08);
        margin-bottom: 15px;
        display: flex !important;
        flex-direction: column !important;
        align-items: flex-start !important;
        justify-content: center !important;
    }
    
    .stat-card .stat-number {
        font-size: 24px;
        font-weight: bold;
        color: #2196F3;
        line-height: 1.2;
        margin: 0 0 6px 0 !important;
        display: block;
    }
    
    .stat-card .stat-label {
        font-size: 12px;
        color: #666;
        text-transform: uppercase;
        font-weight: 700;
        letter-spacing: 0.5px;
        margin: 0;
        display: block;
    }
    
    /* Status filter tabs */
    .status-filter .nav-link {
        color: #6c757d;
        border: none;
        border-bottom: 2px solid transparent;
    }
    
    .status-filter .nav-link:hover {
        color: #495057;
    }
    
    .status-filter .nav-link.active {
        color: #0d6efd;
        border-bottom: 2px solid #0d6efd;
        font-weight: bold;
    }
    
    /* Approved row styling */
    .row-approved {
        background-color: #f8fff9;
    }
    
    /* Rejected row styling */
    .row-rejected {
        background-color: #fff8f8;
    }
    
    /* Readonly remarks for non-pending */
    .remarks-readonly {
        background-color: #f8f9fa;
        border: 1px solid #dee2e6;
        border-radius: 0.25rem;
        padding: 0.375rem 0.75rem;
        font-size: 0.875rem;
        min-height: calc(1.5em + 0.75rem);
        word-break: break-word;
    }

    /* Ash Page Header Banner (Matching Navbar Color) */
    .page-title-container {
        background: var(--ash, #6c757d);
        color: white;
        padding: 12px 20px;
        border-radius: 12px;
        margin-bottom: 20px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
    }
    .page-title-container h1, .page-title-container h4 {
        margin: 0;
        font-size: 1.15rem;
        font-weight: 600;
        color: white;
        display: flex;
        align-items: center;
        gap: 8px;
    }

    /* Scrollable Container with Sticky Table Header */
    .table-responsive {
        max-height: 60vh !important;
        overflow-y: auto !important;
        overflow-x: auto !important;
        position: relative !important;
        scrollbar-color: #6c757d #f1f1f1 !important;
        scrollbar-width: thin !important;
    }
    .table-responsive::-webkit-scrollbar {
        width: 10px !important;
        height: 10px !important;
    }
    .table-responsive::-webkit-scrollbar-track {
        background: #f1f1f1 !important;
        border-radius: 4px;
    }
    .table-responsive::-webkit-scrollbar-thumb {
        background: #6c757d !important;
        border-radius: 4px;
    }
    .table-responsive::-webkit-scrollbar-thumb:hover {
        background: #5a6268 !important;
    }

    table thead,
    .table thead {
        position: sticky !important;
        top: 0 !important;
        z-index: 100 !important;
        background-color: #5e6b77 !important;
    }

    table thead th,
    .table thead th,
    .table thead tr:first-child th,
    .table-responsive table thead th,
    .table-responsive table thead tr:first-child th,
    .table-container table thead th,
    .table-container table thead tr:first-child th,
    .table > :not(caption) > thead > * > *,
    .table > thead > tr > th {
        position: sticky !important;
        top: 0 !important;
        z-index: 100 !important;
        background-color: #5e6b77 !important;
        color: #ffffff !important;
        font-weight: 700 !important;
        font-size: 0.82rem !important;
        text-transform: uppercase !important;
        letter-spacing: 0.03em !important;
        padding: 0.75rem 0.5rem !important;
        border: 1px solid #dee2e6 !important;
        box-shadow: 0 2px 4px rgba(0, 0, 0, 0.15) !important;
        white-space: nowrap !important;
    }
    .table {
        border-collapse: separate !important;
        border-spacing: 0 !important;
        width: 100% !important;
        margin-bottom: 0 !important;
    }
    .table tbody td,
    table tbody td {
        border-bottom: 1px solid #dee2e6 !important;
    }
    .table tbody tr:nth-child(even) td,
    table tbody tr:nth-child(even) td {
        background-color: #f2f4f6 !important;
    }
    .table tbody tr:nth-child(odd) td,
    table tbody tr:nth-child(odd) td {
        background-color: #ffffff !important;
    }
    .table tbody tr:hover td,
    table tbody tr:hover td {
        background-color: #e9ecef !important;
    }
    /* Highlight rows for employees with more than 2 permissions in a month */
    .table tbody tr.row-permission-warning:nth-child(n) td,
    table tbody tr.row-permission-warning:nth-child(n) td {
        --bs-table-bg: #fff9c4 !important;
        --bs-table-accent-bg: #fff9c4 !important;
        background-color: #fff9c4 !important;
    }
    .table tbody tr.row-permission-warning:nth-child(n):hover td,
    table tbody tr.row-permission-warning:nth-child(n):hover td {
        --bs-table-bg: #fff3b0 !important;
        --bs-table-accent-bg: #fff3b0 !important;
        background-color: #fff3b0 !important;
    }
    .card-header {
        background-color: var(--ash, #5e6b77) !important;
        color: white !important;
    }
    html body .sys-kpi-card.kpi-amber {
        background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%) !important;
        background-color: #fffbeb !important;
    }
    html body .sys-kpi-card.kpi-emerald {
        background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%) !important;
        background-color: #ecfdf5 !important;
    }
    html body .sys-kpi-card.kpi-rose {
        background: linear-gradient(135deg, #fef2f2 0%, #fee2e2 100%) !important;
        background-color: #fef2f2 !important;
    }
    html body .sys-kpi-card.kpi-blue {
        background: linear-gradient(135deg, #eef2ff 0%, #e0e7ff 100%) !important;
        background-color: #eef2ff !important;
    }
    .table tfoot,
    .table tfoot td,
    .table-responsive table tfoot td {
        position: sticky !important;
        bottom: 0 !important;
        z-index: 90 !important;
        background-color: #f8f9fa !important;
        box-shadow: 0 -2px 4px rgba(0, 0, 0, 0.1) !important;
    }
</style>

<div class="container-fluid main-content py-4" style="margin-top: 70px;">

    <!-- Ash Page Header Banner (Matching Navbar Color) -->
    <div class="page-title-container">
        <div>
            <h1 class="mb-0">
                <i class="fas fa-check-circle"></i> Leave, OT & Permission Approvals
            </h1>
            <p class="mb-0 small opacity-75">Review and manage OT claims from your team members.</p>
        </div>
        <div class="d-flex gap-2">
            <a href="ot_claims.php" class="btn btn-light btn-sm fw-semibold shadow-sm px-3 py-2">
                <i class="fas fa-clock me-1 text-primary"></i> OT Claims
            </a>
        </div>
    </div>

    <!-- Feedback Message -->
    <?php if(isset($msg)): ?>
        <div class="alert alert-<?= $msg_type ?> alert-dismissible fade show" role="alert">
            <?= $msg ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Team Statistics -->
    <div class="row mb-4">
        <?php
        // Get team statistics
        $stats_query = "SELECT 
                        COUNT(CASE WHEN la.status = 'Pending' THEN 1 END) as pending_count,
                        COUNT(CASE WHEN la.status = 'Approved' THEN 1 END) as approved_count,
                        COUNT(CASE WHEN la.status = 'Rejected' THEN 1 END) as rejected_count,
                        SUM(CASE WHEN la.status = 'Approved' THEN la.total_hours ELSE 0 END) as total_approved_hours,
                        COUNT(DISTINCT la.employee_username) as team_members
                       FROM leave_applications la
                       JOIN employee_master em ON la.employee_username = em.employee_username
                       WHERE $tl_member_condition 
                       AND em.user_role_id IN (4, 11) 
                       AND la.request_type IN ('Leave', 'OT_Claim', 'Comp_Off_Leave', 'Permission')";
        
        $stats_result = $mysqli->query($stats_query);
        $stats = $stats_result->fetch_assoc();
        ?>
        
        <div class="col-md-3 col-sm-6 mb-3">
            <div class="sys-kpi-card kpi-amber">
                <div class="sys-kpi-icon"><i class="fas fa-hourglass-half"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">Pending Claims</div>
                    <div class="sys-kpi-value"><?= $stats['pending_count'] ?? 0 ?></div>
                    <div class="sys-kpi-sub">Awaiting review</div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6 mb-3">
            <div class="sys-kpi-card kpi-emerald">
                <div class="sys-kpi-icon"><i class="fas fa-check-circle"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">Approved Claims</div>
                    <div class="sys-kpi-value"><?= $stats['approved_count'] ?? 0 ?></div>
                    <div class="sys-kpi-sub">Confirmed OT</div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6 mb-3">
            <div class="sys-kpi-card kpi-rose">
                <div class="sys-kpi-icon"><i class="fas fa-times-circle"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">Rejected Claims</div>
                    <div class="sys-kpi-value"><?= $stats['rejected_count'] ?? 0 ?></div>
                    <div class="sys-kpi-sub">Declined requests</div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6 mb-3">
            <div class="sys-kpi-card kpi-blue">
                <div class="sys-kpi-icon"><i class="fas fa-clock"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">Total Approved Hours</div>
                    <div class="sys-kpi-value"><?= round($stats['total_approved_hours'] ?? 0, 1) ?></div>
                    <div class="sys-kpi-sub">Logged OT hours</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Status Filter Tabs & Filter Controls -->
    <div class="card mb-4 border-0 shadow-sm">
        <div class="card-body py-2">
            <div class="d-flex flex-wrap flex-xl-nowrap justify-content-between align-items-center gap-2">
                <div class="status-filter">
                    <ul class="nav nav-tabs border-0 mb-0">
                        <li class="nav-item">
                            <a class="nav-link <?= $status_filter == 'all' ? 'active' : '' ?>" href="?status=all<?= $type_param ?><?= $emp_param ?><?= $month_param ?>">
                                All Claims (<?= ($stats['pending_count'] + $stats['approved_count'] + $stats['rejected_count']) ?? 0 ?>)
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= $status_filter == 'pending' ? 'active' : '' ?>" href="?status=pending<?= $type_param ?><?= $emp_param ?><?= $month_param ?>">
                                Pending (<?= $stats['pending_count'] ?? 0 ?>)
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= $status_filter == 'approved' ? 'active' : '' ?>" href="?status=approved<?= $type_param ?><?= $emp_param ?><?= $month_param ?>">
                                Approved (<?= $stats['approved_count'] ?? 0 ?>)
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= $status_filter == 'rejected' ? 'active' : '' ?>" href="?status=rejected<?= $type_param ?><?= $emp_param ?><?= $month_param ?>">
                                Rejected (<?= $stats['rejected_count'] ?? 0 ?>)
                            </a>
                        </li>
                    </ul>
                </div>

                <!-- Filter Controls Form -->
                <form method="GET" action="" class="d-flex flex-wrap flex-xl-nowrap align-items-center gap-2 m-0" id="filterForm">
                    <!-- Type Filter -->
                    <div class="d-flex align-items-center gap-1">
                        <label class="small text-muted fw-bold mb-0 text-nowrap"><i class="fas fa-filter text-secondary me-1"></i>Type:</label>
                        <select name="type" class="form-select form-select-sm" style="width: auto; min-width: 90px;" onchange="this.form.submit()">
                            <option value="all" <?= $type_filter == 'all' ? 'selected' : '' ?>>All Types</option>
                            <option value="Leave" <?= ($type_filter == 'Leave' || $type_filter == 'leave') ? 'selected' : '' ?>>Leave</option>
                            <option value="OT_Claim" <?= ($type_filter == 'OT_Claim' || $type_filter == 'ot') ? 'selected' : '' ?>>OT Claim</option>
                            <option value="Permission" <?= ($type_filter == 'Permission' || $type_filter == 'permission') ? 'selected' : '' ?>>Permission</option>
                        </select>
                    </div>

                    <!-- Status Filter -->
                    <div class="d-flex align-items-center gap-1">
                        <label class="small text-muted fw-bold mb-0 text-nowrap">Status:</label>
                        <select name="status" class="form-select form-select-sm" style="width: auto; min-width: 90px;" onchange="this.form.submit()">
                            <option value="all" <?= $status_filter == 'all' ? 'selected' : '' ?>>All Status</option>
                            <option value="pending" <?= $status_filter == 'pending' ? 'selected' : '' ?>>Pending</option>
                            <option value="approved" <?= $status_filter == 'approved' ? 'selected' : '' ?>>Approved</option>
                            <option value="rejected" <?= $status_filter == 'rejected' ? 'selected' : '' ?>>Rejected</option>
                        </select>
                    </div>

                    <!-- Employee Filter -->
                    <div class="d-flex align-items-center gap-1">
                        <label class="small text-muted fw-bold mb-0 text-nowrap">Employee:</label>
                        <select name="employee" class="form-select form-select-sm" style="width: auto; min-width: 120px; max-width: 160px;" onchange="this.form.submit()">
                            <option value="all">All Employees</option>
                            <?php foreach ($employee_list as $emp): ?>
                                <option value="<?= htmlspecialchars($emp['employee_username']) ?>" <?= $employee_filter == $emp['employee_username'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($emp['employee_name']) ?> (<?= htmlspecialchars($emp['employee_username']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <!-- Month Filter -->
                    <div class="d-flex align-items-center gap-1">
                        <label class="small text-muted fw-bold mb-0 text-nowrap">Month:</label>
                        <select name="month" class="form-select form-select-sm" style="width: auto; min-width: 90px;" onchange="this.form.submit()">
                            <option value="all" <?= $month_filter == 'all' ? 'selected' : '' ?>>All Months</option>
                            <?php
                            $months_list = ['1'=>'January','2'=>'February','3'=>'March','4'=>'April','5'=>'May','6'=>'June','7'=>'July','8'=>'August','9'=>'September','10'=>'October','11'=>'November','12'=>'December'];
                            foreach ($months_list as $m_num => $m_name):
                            ?>
                                <option value="<?= $m_num ?>" <?= (string)$month_filter === (string)$m_num ? 'selected' : '' ?>><?= $m_name ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <?php if ($status_filter != 'all' || ($type_filter != 'all' && !empty($type_filter)) || ($employee_filter != 'all' && !empty($employee_filter)) || ($month_filter != 'all' && !empty($month_filter))): ?>
                        <a href="<?= basename($_SERVER['PHP_SELF']) ?>" class="btn btn-outline-secondary btn-sm py-1 px-2" title="Reset Filters">
                            <i class="fas fa-undo me-1"></i> Reset
                        </a>
                    <?php endif; ?>
                </form>
            </div>
        </div>
    </div>

    <!-- Bulk Action Panel (Only shown for pending claims) -->
    <?php if ($status_filter == 'all' || $status_filter == 'pending'): ?>
    <div class="bulk-panel" id="bulkPanel" style="display: none;">
        <form method="POST" action="" id="bulkForm">
            <div class="row align-items-center">
                <div class="col-md-3">
                    <strong>Bulk Action for <span id="selectedCount">0</span> pending claims:</strong>
                </div>
                <div class="col-md-3">
                    <select name="bulk_action" class="form-select" required>
                        <option value="" selected disabled>-- Select Action --</option>
                        <option value="approve">Approve Selected</option>
                        <option value="reject">Reject Selected</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <input type="text" name="bulk_remarks" class="form-control" placeholder="Remarks for bulk action" required>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-light w-100">Apply</button>
                    <button type="button" class="btn btn-outline-light w-100 mt-1" onclick="clearSelection()">Cancel</button>
                </div>
            </div>
            <input type="hidden" name="selected_claims[]" id="selectedClaims">
        </form>
    </div>
    <?php endif; ?>

    <!-- OT CLAIMS TABLE -->
    <div class="card border-0 shadow-sm rounded-3">
        <div class="card-header text-white py-3" style="background-color: var(--ash, #6c757d) !important;">
            <h6 class="mb-0 fw-bold">
                OT Approvals - Team <?= $teamleader_team_id ?> 
                <span class="float-end">
                    <?php
                    $showing_parts = [ucfirst($status_filter)];
                    if ($type_filter != 'all') {
                        $showing_parts[] = ($type_filter == 'OT_Claim' ? 'OT Claim' : $type_filter);
                    }
                    if ($employee_filter != 'all') {
                        $emp_display_name = $employee_filter;
                        foreach ($employee_list as $emp_item) {
                            if ($emp_item['employee_username'] == $employee_filter) {
                                $emp_display_name = $emp_item['employee_name'];
                                break;
                            }
                        }
                        $showing_parts[] = htmlspecialchars($emp_display_name);
                    }
                    $showing_text = implode(' | ', $showing_parts);
                    ?>
                    <small>Showing: <?= $showing_text ?></small>
                </span>
            </h6>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <?php if ($status_filter == 'all' || $status_filter == 'pending'): ?>
                            <th class="select-checkbox">
                                <input type="checkbox" id="selectAll" onclick="toggleAllSelection()">
                            </th>
                            <?php else: ?>
                            <th class="select-checkbox" style="width: 30px;"></th>
                            <?php endif; ?>
                            <th>Date</th>
                            <th>Employee</th>
                            <th>Type</th>
                            <th>Process</th>
                            <th>Article</th>
                            <th>Time & Duration</th>
                            <th>Count</th>
                            <th>Reason</th>
                            <th>Status</th>
                            <th>Remarks</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        // Fetch OT claims from same team with status, type, and employee filters
                        $query = "SELECT 
                                la.*,
                                em.employee_name,
                                em.process as emp_process,
                                pm.process_name
                               FROM leave_applications la
                               JOIN employee_master em ON la.employee_username = em.employee_username
                               LEFT JOIN process_master pm ON la.process = pm.process_id
                               WHERE $tl_member_condition 
                               AND em.user_role_id IN (4, 11) 
                               AND la.request_type IN ('Leave', 'OT_Claim', 'Comp_Off_Leave', 'Permission')
                               $status_condition
                               $type_condition
                               $employee_condition
                   $month_condition
                               ORDER BY la.from_date DESC, la.id DESC";
                        
                        $perm_minutes_by_emp_month = [];
                        $perm_count_sql = "SELECT la.employee_username, DATE_FORMAT(la.from_date, '%Y-%m') AS perm_month,
                                                  SUM(FLOOR(COALESCE(la.total_hours, 0)) * 60 + ROUND((COALESCE(la.total_hours, 0) - FLOOR(COALESCE(la.total_hours, 0))) * 100)) AS perm_minutes
                                           FROM leave_applications la
                                           JOIN employee_master em ON la.employee_username = em.employee_username
                                           WHERE $tl_member_condition
                                           AND em.user_role_id IN (4, 11)
                                           AND la.request_type = 'Permission'
                                           AND la.status = 'Approved'
                                           GROUP BY la.employee_username, DATE_FORMAT(la.from_date, '%Y-%m')";
                        $perm_count_res = $mysqli->query($perm_count_sql);
                        if ($perm_count_res) {
                            while ($pc_row = $perm_count_res->fetch_assoc()) {
                                $perm_minutes_by_emp_month[$pc_row['employee_username'] . '|' . $pc_row['perm_month']] = (int)$pc_row['perm_minutes'];
                            }
                        }

                        $result = $mysqli->query($query);
                        $table_total_minutes = 0;

                        if ($result && $result->num_rows > 0) {
                            while ($row = $result->fetch_assoc()) {
                                $th_parts = explode('.', number_format((float)($row['total_hours'] ?? 0), 2, '.', ''));
                                $table_total_minutes += ((int)$th_parts[0] * 60) + (int)$th_parts[1];
                                $type_label = str_replace('_', ' ', $row['request_type']);
                                $ot_date = date('d-M-Y', strtotime($row['from_date']));
                                if ($row['request_type'] === 'Leave' || strcasecmp(trim((string)($row['process'] ?? '')), 'N/A') === 0) {
                                    $process_display = 'N/A';
                                } else {
                                    $process_display = !empty($row['process_name']) ? $row['process_name'] : $row['emp_process'];
                                }
                                $is_pending = ($row['status'] == 'Pending');
                                $row_month = !empty($row['from_date']) ? date('Y-m', strtotime($row['from_date'])) : '';
                                $emp_perm_minutes = $perm_minutes_by_emp_month[$row['employee_username'] . '|' . $row_month] ?? 0;
                                $is_over_permission_limit = ($row['request_type'] == 'Permission' && $row['status'] == 'Approved' && $emp_perm_minutes > 120);
                                if ($is_over_permission_limit) {
                                    $row_class = 'row-permission-warning';
                                } else {
                                    $row_class = $is_pending ? '' : ($row['status'] == 'Approved' ? 'row-approved' : 'row-rejected');
                                }
                                $total_perm_hrs_label = sprintf('%d.%02d', intdiv($emp_perm_minutes, 60), $emp_perm_minutes % 60);
                                $row_title = $is_over_permission_limit
                                    ? ' title="' . htmlspecialchars('Approved permissions in ' . date('M Y', strtotime($row['from_date'])) . " exceed 2 hrs ($total_perm_hrs_label hrs total)") . '"'
                                    : '';
                                ?>
                                <tr id="row-<?= $row['id'] ?>" class="<?= $row_class ?>"<?= $row_title ?>>
    <?php if ($status_filter == 'all' || $status_filter == 'pending'): ?>
    <td class="select-checkbox">
        <?php if ($is_pending): ?>
            <input type="checkbox" class="claim-checkbox" value="<?= $row['id'] ?>" onchange="updateSelection()">
        <?php else: ?>
            <!-- Empty cell for non-pending claims -->
        <?php endif; ?>
    </td>
    <?php else: ?>
    <td class="select-checkbox"></td>
    <?php endif; ?>
    
    <td class="fw-bold"><?= $ot_date ?></td>
    <td>
        <div class="fw-bold"><?= htmlspecialchars((string)($row['employee_name'] ?? '')) ?></div>
        <div class="small text-muted"><?= htmlspecialchars((string)($row['employee_username'] ?? '')) ?></div>
    </td>
    <td>
        <span class="badge <?= $row['request_type'] == 'Leave' ? 'bg-primary' : ($row['request_type'] == 'OT_Claim' ? 'badge-ot' : ($row['request_type'] == 'Permission' ? 'badge-permission' : 'badge-comp')) ?>">
            <?= $type_label ?>
        </span>
    </td>
    <td>
        <span class="badge bg-info"><?= htmlspecialchars((string)($process_display ?? '')) ?></span>
    </td>
    <td>
        <?php if (!empty($row['article'])): ?>
            <span class="badge bg-success"><?= htmlspecialchars((string)($row['article'] ?? '')) ?></span>
        <?php else: ?>
            <span class="text-muted">-</span>
        <?php endif; ?>
    </td>
    <td>
        <div class="small">
            <?php if (!empty($row['start_time']) && !empty($row['end_time'])): ?>
                <?= date('g:i A', strtotime($row['start_time'])) ?> to 
                <?= date('g:i A', strtotime($row['end_time'])) ?>
            <?php endif; ?>
        </div>
        <?php if (!empty($row['total_hours'])): ?>
            <span class="badge bg-warning text-dark"><?= $row['total_hours'] ?> hrs</span>
        <?php endif; ?>
    </td>
    <td class="fw-bold"><?= !empty($row['count']) ? number_format($row['count']) : '-' ?></td>
    <td class="small text-secondary" style="max-width: 200px;">
        <?= htmlspecialchars((string)($row['reason'] ?? '')) ?>
    </td>
    <td>
        <span class="badge status-<?= $row['status'] ?>">
            <?= $row['status'] ?>
        </span>
    </td>
    <td>
        <?php if ($is_pending): ?>
            <input type="text" 
                   class="form-control form-control-sm remarks-input" 
                   id="remarks-<?= $row['id'] ?>" 
                   placeholder="Enter remarks">
        <?php else: ?>
            <div class="remarks-readonly small">
                <?= !empty($row['admin_remarks']) ? htmlspecialchars((string)($row['admin_remarks'] ?? '')) : '-' ?>
                <?php if (!empty($row['approved_by'])): ?>
                    <div class="text-muted mt-1">
                        <small>By: <?= $row['approved_by'] ?></small>
                        <?php if (!empty($row['approved_at'])): ?>
                            <br><small><?= date('d-M-y H:i', strtotime($row['approved_at'])) ?></small>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </td>
                                    <td>
                                        <?php if ($is_pending): ?>
                                            <div class="btn-group btn-group-sm">
                                                <button class="btn btn-approve" onclick="approveClaim(<?= $row['id'] ?>)">
                                                    <i class="fa fa-check"></i> Approve
                                                </button>
                                                <button class="btn btn-reject" onclick="rejectClaim(<?= $row['id'] ?>)">
                                                    <i class="fa fa-times"></i> Reject
                                                </button>
                                            </div>
                                        <?php else: ?>
                                            <div class="btn-group btn-group-sm">
                                                <button class="btn btn-disabled" disabled>
                                                    <i class="fa fa-check"></i> Approved
                                                </button>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php
                            }
                        } else {
                            $colspan = ($status_filter == 'all' || $status_filter == 'pending') ? 12 : 11;
                            echo '<tr><td colspan="' . $colspan . '" class="text-center py-4 text-muted">No OT claims found.</td></tr>';
                        }
                        ?>
                                        </tbody>
                    <?php if ($result && $result->num_rows > 0): ?>
                    <tfoot>
                        <tr class="table-light fw-bold">
                            <td colspan="6" class="text-end">Total</td>
                            <td><span class="badge bg-primary"><?= sprintf('%d.%02d', intdiv($table_total_minutes, 60), $table_total_minutes % 60) ?> hrs</span></td>
                            <td colspan="5"></td>
                        </tr>
                    </tfoot>
                    <?php endif; ?>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Hidden form for single actions -->
<form method="POST" action="" id="actionForm" style="display: none;">
    <input type="hidden" name="ot_id" id="otId">
    <input type="hidden" name="action" id="actionType">
    <input type="hidden" name="admin_remarks" id="actionRemarks">
</form>

<!-- Scripts -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Single claim approval/rejection (only for pending claims)
    function approveClaim(otId) {
        const remarks = document.getElementById('remarks-' + otId).value;
        if (confirm('Are you sure you want to approve this OT claim?')) {
            document.getElementById('otId').value = otId;
            document.getElementById('actionType').value = 'approve';
            document.getElementById('actionRemarks').value = remarks;
            document.getElementById('actionForm').submit();
        }
    }
    
    function rejectClaim(otId) {
        const remarks = document.getElementById('remarks-' + otId).value;
        if (!remarks) {
            alert('Please enter remarks for rejection');
            document.getElementById('remarks-' + otId).focus();
            return;
        }
        if (confirm('Are you sure you want to reject this OT claim?')) {
            document.getElementById('otId').value = otId;
            document.getElementById('actionType').value = 'reject';
            document.getElementById('actionRemarks').value = remarks;
            document.getElementById('actionForm').submit();
        }
    }
    
    // Bulk selection functions (only for pending claims)
    let selectedClaims = [];
    
    function updateSelection() {
        selectedClaims = [];
        const checkboxes = document.querySelectorAll('.claim-checkbox:checked');
        
        checkboxes.forEach(checkbox => {
            selectedClaims.push(checkbox.value);
        });
        
        document.getElementById('selectedCount').textContent = selectedClaims.length;
        document.getElementById('selectedClaims').value = selectedClaims.join(',');
        
        // Show/hide bulk panel
        const bulkPanel = document.getElementById('bulkPanel');
        if (bulkPanel && selectedClaims.length > 0) {
            bulkPanel.style.display = 'block';
        } else if (bulkPanel) {
            bulkPanel.style.display = 'none';
        }
        
        // Update select all checkbox
        const allCheckboxes = document.querySelectorAll('.claim-checkbox');
        const selectAll = document.getElementById('selectAll');
        if (selectAll) {
            selectAll.checked = (selectedClaims.length === allCheckboxes.length);
        }
    }
    
    function toggleAllSelection() {
        const selectAll = document.getElementById('selectAll');
        if (!selectAll) return;
        
        const checkboxes = document.querySelectorAll('.claim-checkbox');
        
        checkboxes.forEach(checkbox => {
            checkbox.checked = selectAll.checked;
        });
        
        updateSelection();
    }
    
    function clearSelection() {
        const checkboxes = document.querySelectorAll('.claim-checkbox');
        checkboxes.forEach(checkbox => {
            checkbox.checked = false;
        });
        
        const selectAll = document.getElementById('selectAll');
        if (selectAll) {
            selectAll.checked = false;
        }
        
        selectedClaims = [];
        const bulkPanel = document.getElementById('bulkPanel');
        if (bulkPanel) {
            bulkPanel.style.display = 'none';
        }
        
        // Reset bulk form
        const bulkForm = document.getElementById('bulkForm');
        if (bulkForm) {
            bulkForm.reset();
        }
    }
    
    // Initialize
    document.addEventListener('DOMContentLoaded', function() {
        // Set today's date max for filters if any
        const today = new Date().toISOString().split('T')[0];
        
        // Auto-hide alerts after 5 seconds
        setTimeout(() => {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                const bsAlert = new bootstrap.Alert(alert);
                bsAlert.close();
            });
        }, 5000);
    });
</script>