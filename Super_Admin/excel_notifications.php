<?php
date_default_timezone_set('Asia/Kolkata');
require 'db.php';
require_once __DIR__ . '/../includes/excel_activity_logger.php';
require_once __DIR__ . '/../includes/master_excel_helper.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

tapasi_ensure_excel_logs_table($mysqli);

function h($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function formatModuleName($page) {
    $p = strtolower(trim((string)$page));
    $map = [
        'dashboard_md.php' => 'Dashboard',
        'dashboard_exec.php' => 'Executive Dashboard',
        'dashboard_tl.php' => 'Team Lead Dashboard',
        'dashboard_hr.php' => 'HR Dashboard',
        'dashboard.php' => 'Dashboard',
        'summary.php' => 'Summary Report',
        'upload_xml.php' => 'Upload Status (XML)',
        'bankstatement.php' => 'Bank Transactions',
        'paypalstatement.php' => 'PayPal Transactions',
        'expenses.php' => 'Cash Expenses',
        'commission.php' => 'Commission',
        'invoices1.php' => 'Invoice Management',
        'payment.php' => 'Payment Reconciliation',
        'tds.php' => 'TDS Deduction Report',
        'jobs.php' => 'Jobs',
        'job_management.php' => 'Team-wise Job',
        'ap_progress.php' => 'AP Progress',
        'client_data.php' => 'Client Data',
        'client_templates.php' => 'Client Management',
        'client_invoices.php' => 'Client Invoices',
        'client_master.php' => 'Client Master',
        'employee_master.php' => 'Employee Profile',
        'employee_performance.php' => 'Employee Performance',
        'employee_logs.php' => 'Employee Logs',
        'system_inventory.php' => 'Team System Details',
        'ticketmanagementexecutive.php' => 'System Complaints',
        'company_master.php' => 'Company Master',
        'language_master.php' => 'Language Master',
        'currency_master.php' => 'Currency Master',
        'user_role_master.php' => 'User Role Master',
        'team_master.php' => 'Team Master',
        'designation_master.php' => 'Designation Master',
        'job_master.php' => 'Job Master',
        'process_master.php' => 'Process Master',
        'users.php' => 'User Management',
        'tds_master.php' => 'TDS Members',
        'expenses_master.php' => 'Expenses Master',
        'excel_notifications.php' => 'Excel Notifications',
    ];
    if (isset($map[$p])) {
        return $map[$p];
    }
    $clean = preg_replace('/\.php$/i', '', (string)$page);
    $clean = str_replace(['_', '-'], ' ', $clean);
    return ucwords(trim($clean)) ?: 'General';
}

// Filters
$q       = trim($_GET['q'] ?? '');
$fteam   = trim($_GET['team'] ?? '');
$faction = trim($_GET['action_type'] ?? '');
$fdate   = trim($_GET['date'] ?? '');

$cond = ["role_name != 'Super Admin'"];
$params = [];
$types = '';

if ($q !== '') {
    $cond[] = "(employee_name LIKE ? OR employee_username LIKE ? OR page_name LIKE ? OR file_name LIKE ?)";
    $like = "%$q%";
    $params[] = $like; $params[] = $like; $params[] = $like; $params[] = $like;
    $types .= 'ssss';
}
if ($fteam !== '') {
    $cond[] = "team_name = ?";
    $params[] = $fteam;
    $types .= 's';
}
if ($faction === 'Import' || $faction === 'Export') {
    $cond[] = "action_type = ?";
    $params[] = $faction;
    $types .= 's';
}
if ($fdate !== '') {
    $cond[] = "DATE(created_at) = ?";
    $params[] = $fdate;
    $types .= 's';
}

$sql = "SELECT id, employee_id, employee_username, employee_name, role_name, team_name, action_type, page_name, file_name, records_count, ip_address, created_at FROM excel_activity_logs";
if (!empty($cond)) {
    $sql .= " WHERE " . implode(" AND ", $cond);
}
$sql .= " ORDER BY id DESC LIMIT 500";

$logs = [];
if (!empty($params)) {
    $stmt = $mysqli->prepare($sql);
    if ($stmt) {
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) $logs[] = $r;
        $stmt->close();
    }
} else {
    $res = $mysqli->query($sql);
    if ($res) {
        while ($r = $res->fetch_assoc()) $logs[] = $r;
    }
}

if (isset($_GET['export_excel'])) {
    $out = [];
    foreach ($logs as $l) {
        $out[] = [
            $l['employee_name'],
            $l['employee_username'],
            $l['team_name'],
            $l['role_name'],
            $l['action_type'],
            formatModuleName($l['page_name']),
            date('d-m-Y h:i A', strtotime($l['created_at']))
        ];
    }
    tapasi_output_excel_xls('excel_notifications_' . date('Ymd') . '.xls', ['Employee Name', 'Username', 'Team', 'Role', 'Action', 'Module', 'Date & Time'], $out);
}

// Distinct teams for filter
$teamsList = [];
$tres = $mysqli->query("SELECT DISTINCT team_name FROM excel_activity_logs WHERE team_name != '' AND role_name != 'Super Admin' ORDER BY team_name ASC");
if ($tres) {
    while ($tr = $tres->fetch_assoc()) $teamsList[] = $tr['team_name'];
}

// KPI counts (global)
$todayDate = date('Y-m-d');
$totalLogs = 0; $todayLogs = 0; $totalImports = 0; $totalExports = 0;
$kres = $mysqli->query("
    SELECT
        COUNT(*) AS total_cnt,
        SUM(CASE WHEN DATE(created_at) = '$todayDate' THEN 1 ELSE 0 END) AS today_cnt,
        SUM(CASE WHEN action_type = 'Import' THEN 1 ELSE 0 END) AS import_cnt,
        SUM(CASE WHEN action_type = 'Export' THEN 1 ELSE 0 END) AS export_cnt
    FROM excel_activity_logs
    WHERE role_name != 'Super Admin'
");
if ($kres && $kr = $kres->fetch_assoc()) {
    $totalLogs = (int)$kr['total_cnt'];
    $todayLogs = (int)$kr['today_cnt'];
    $totalImports = (int)$kr['import_cnt'];
    $totalExports = (int)$kr['export_cnt'];
}

require 'header.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Excel Download &amp; Import Notifications</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .page-title-container {
            background: var(--ash, #6c757d);
            color: white;
            padding: 12px 20px;
            border-radius: 12px;
            margin-bottom: 18px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
            flex-wrap: wrap;
            gap: 12px;
        }
        .msg-kpi-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 16px;
            margin-bottom: 18px;
        }
        @media (max-width: 992px) { .msg-kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 576px) { .msg-kpi-grid { grid-template-columns: 1fr; } }
        html body .sys-kpi-card.kpi-blue { background: linear-gradient(135deg, #eef2ff 0%, #e0e7ff 100%) !important; }
        html body .sys-kpi-card.kpi-cyan { background: linear-gradient(135deg, #ecfeff 0%, #cffafe 100%) !important; border-left: 4px solid #0891b2 !important; }
        html body .sys-kpi-card.kpi-cyan .sys-kpi-icon { background: #0891b2 !important; color: #ffffff !important; }
        html body .sys-kpi-card.kpi-cyan .sys-kpi-sub { color: #0e7490 !important; }
        html body .sys-kpi-card.kpi-emerald { background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%) !important; }
        html body .sys-kpi-card.kpi-amber { background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%) !important; }
        html body .sys-kpi-card .sys-kpi-label { color: #64748b !important; }
        html body .sys-kpi-card .sys-kpi-value { color: #0f172a !important; }
        .excel-action-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 5px 12px;
            border-radius: 999px;
            font-size: 0.78rem;
            font-weight: 600;
            letter-spacing: 0.01em;
            color: #ffffff !important;
            box-shadow: 0 2px 6px rgba(15, 23, 42, 0.12);
        }
        .excel-action-pill.is-export {
            background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%);
        }
        .excel-action-pill.is-import {
            background: linear-gradient(135deg, #16a34a 0%, #15803d 100%);
        }
        .excel-action-pill i {
            color: #ffffff !important;
        }
        .excel-module-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 10px;
            border-radius: 8px;
            background: #f1f5f9;
            border: 1px solid #cbd5e1;
            color: #1e293b;
            font-size: 0.8rem;
            font-weight: 600;
        }
    </style>
</head>
<body>
    <div class="container-fluid mt-3">
        <div class="page-title-container">
            <h4 class="mb-0 text-white"><i class="fas fa-bell me-2"></i>Excel Download &amp; Import Notifications</h4>
            <a href="excel_notifications.php?export_excel=1&<?= h(http_build_query(['q' => $q, 'team' => $fteam, 'action_type' => $faction, 'date' => $fdate])) ?>" class="btn btn-success btn-sm fw-semibold">
                <i class="fas fa-file-excel me-1"></i> Export Excel
            </a>
        </div>

        <div class="msg-kpi-grid">
            <div class="sys-kpi-card kpi-blue">
                <div class="sys-kpi-icon"><i class="fas fa-history"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">Total Activities</div>
                    <div class="sys-kpi-value"><?= $totalLogs ?></div>
                    <div class="sys-kpi-sub">All import &amp; export logs</div>
                </div>
            </div>
            <div class="sys-kpi-card kpi-cyan">
                <div class="sys-kpi-icon"><i class="fas fa-calendar-day"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">Today's Activities</div>
                    <div class="sys-kpi-value"><?= $todayLogs ?></div>
                    <div class="sys-kpi-sub"><?= date('d M Y') ?></div>
                </div>
            </div>
            <div class="sys-kpi-card kpi-emerald">
                <div class="sys-kpi-icon"><i class="fas fa-file-import"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">Total Imports</div>
                    <div class="sys-kpi-value"><?= $totalImports ?></div>
                    <div class="sys-kpi-sub">Excel uploads</div>
                </div>
            </div>
            <div class="sys-kpi-card kpi-amber">
                <div class="sys-kpi-icon"><i class="fas fa-file-export"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">Total Exports</div>
                    <div class="sys-kpi-value"><?= $totalExports ?></div>
                    <div class="sys-kpi-sub">Excel downloads</div>
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-body py-3">
                <form method="get" class="row g-2 align-items-center">
                    <div class="col-md-3">
                        <input type="text" name="q" class="form-control form-control-sm" placeholder="Search employee, page, or file..." value="<?= h($q) ?>">
                    </div>
                    <div class="col-md-2">
                        <select name="team" class="form-select form-select-sm">
                            <option value="">All Teams</option>
                            <?php foreach ($teamsList as $tm): ?>
                                <option value="<?= h($tm) ?>" <?= $fteam === $tm ? 'selected' : '' ?>><?= h($tm) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="action_type" class="form-select form-select-sm">
                            <option value="">All Actions</option>
                            <option value="Import" <?= $faction === 'Import' ? 'selected' : '' ?>>Import</option>
                            <option value="Export" <?= $faction === 'Export' ? 'selected' : '' ?>>Export</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <input type="date" name="date" class="form-control form-control-sm" value="<?= h($fdate) ?>">
                    </div>
                    <div class="col-md-3 d-flex gap-2">
                        <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-filter me-1"></i> Apply Filters</button>
                        <a href="excel_notifications.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-undo me-1"></i> Reset</a>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th width="60">S.No</th>
                                <th>Employee</th>
                                <th>Team &amp; Role</th>
                                <th>Action</th>
                                <th>Module</th>
                                <th>Date &amp; Time</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($logs)): $sno = 1; foreach ($logs as $l): ?>
                                <tr>
                                    <td class="fw-bold"><?= $sno++ ?></td>
                                    <td>
                                        <strong><?= h($l['employee_name']) ?></strong>
                                        <?php if (!empty($l['employee_username'])): ?>
                                            <small class="text-muted d-block"><?= h($l['employee_username']) ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge bg-light text-dark border"><?= h($l['team_name']) ?></span>
                                        <?php if (!empty($l['role_name'])): ?>
                                            <small class="text-muted ms-1"><?= h($l['role_name']) ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($l['action_type'] === 'Import'): ?>
                                            <span class="excel-action-pill is-import"><i class="fas fa-file-import"></i> Import</span>
                                        <?php else: ?>
                                            <span class="excel-action-pill is-export"><i class="fas fa-file-export"></i> Export</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><span class="excel-module-pill"><i class="fas fa-layer-group text-primary"></i><?= h(formatModuleName($l['page_name'])) ?></span></td>
                                    <td><small class="text-muted"><?= h(date('d-m-Y h:i A', strtotime($l['created_at']))) ?></small></td>
                                </tr>
                            <?php endforeach; else: ?>
                                <tr><td colspan="6" class="text-center py-4 text-muted">No Excel import/export activity recorded yet.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
