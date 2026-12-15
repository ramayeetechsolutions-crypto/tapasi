<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
ini_set('display_errors', 1);
error_reporting(E_ALL);
date_default_timezone_set('Asia/Kolkata');

if (!isset($_SESSION['username'])) {
    header("Location: ../index.php");
    exit;
}

require 'db.php';

if (!function_exists('h')) {
    function h($s) {
        return htmlspecialchars((string)$s, ENT_QUOTES);
    }
}

$current_username = $_SESSION['username'] ?? '';
$current_user_id  = (int)($_SESSION['uid'] ?? 0);
$current_user_name = '';
$reporting_manager = '';

if ($current_user_id > 0) {
    $u_stmt = $mysqli->prepare("SELECT employee_name, reporting_manager FROM employee_master WHERE employee_id = ?");
    if ($u_stmt) {
        $u_stmt->bind_param("i", $current_user_id);
        $u_stmt->execute();
        $u_stmt->bind_result($current_user_name, $reporting_manager);
        $u_stmt->fetch();
        $u_stmt->close();
    }
}

$effective_manager = !empty($reporting_manager) ? $reporting_manager : $current_user_name;

// Fetch active team members dynamically based on reporting_manager (UI placeholder rows)
$team_members = [];
$tm_stmt = $mysqli->prepare("SELECT employee_username, employee_name, joining_date
                             FROM employee_master
                             WHERE status = 'Active'
                               AND user_role_id != 3
                               AND (
                                   TRIM(reporting_manager) = ?
                                   OR TRIM(reporting_manager) = ?
                                   OR EXISTS (
                                       SELECT 1 FROM employee_master rm
                                       WHERE TRIM(rm.employee_name) = ?
                                         AND TRIM(employee_master.reporting_manager) COLLATE utf8mb4_general_ci = TRIM(rm.employee_username) COLLATE utf8mb4_general_ci
                                   )
                               )
                             ORDER BY employee_name ASC");
if ($tm_stmt) {
    $tm_stmt->bind_param("sss", $effective_manager, $current_username, $effective_manager);
    $tm_stmt->execute();
    $res_tm = $tm_stmt->get_result();
    while ($row = $res_tm->fetch_assoc()) {
        $team_members[] = $row;
    }
    $tm_stmt->close();
}

$filter_week = trim($_GET['week'] ?? '');
$filter_emp  = trim($_GET['employee'] ?? '');
$from_date   = trim($_GET['from_date'] ?? '');
$to_date     = trim($_GET['to_date'] ?? '');

require 'header.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Production Report</title>
    <style>
        .pr-page {
            background: #f4f6f9;
            min-height: calc(100vh - 60px);
        }
        .pr-header-bar {
            background: #6c757d;
            color: #ffffff;
            border-radius: 10px;
            padding: 12px 20px;
            margin-bottom: 18px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
        }
        .pr-header-bar h4,
        .pr-header-bar h4 i {
            margin: 0;
            font-weight: 700;
            font-size: 1.2rem;
            color: #ffffff !important;
        }
        @keyframes prCardFadeUp {
            from { opacity: 0; transform: translateY(10px); }
            to   { opacity: 1; transform: translateY(0); }
        }
        .pr-kpi-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 16px;
            margin-bottom: 18px;
        }
        @media (max-width: 992px) {
            .pr-kpi-grid { grid-template-columns: repeat(2, 1fr); }
        }
        @media (max-width: 576px) {
            .pr-kpi-grid { grid-template-columns: 1fr; }
        }
        .pr-kpi-card {
            border-radius: 12px;
            padding: 16px 18px;
            display: flex;
            align-items: center;
            gap: 14px;
            box-shadow: 0 2px 8px rgba(15, 23, 42, 0.06);
            border-left: 4px solid transparent;
            transition: transform 0.22s ease, box-shadow 0.22s ease;
            animation: prCardFadeUp 0.4s ease both;
        }
        .pr-kpi-card:nth-child(2) { animation-delay: 0.06s; }
        .pr-kpi-card:nth-child(3) { animation-delay: 0.12s; }
        .pr-kpi-card:nth-child(4) { animation-delay: 0.18s; }
        .pr-kpi-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 8px 20px rgba(15, 23, 42, 0.12);
        }
        .pr-kpi-card.kpi-members { background: #eef2ff; border-left-color: #4f46e5; }
        .pr-kpi-card.kpi-points  { background: #ecfdf5; border-left-color: #10b981; }
        .pr-kpi-card.kpi-prod    { background: #fffbeb; border-left-color: #f59e0b; }
        .pr-kpi-card.kpi-errors  { background: #fef2f2; border-left-color: #ef4444; }
        .pr-kpi-icon {
            width: 44px;
            height: 44px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
            color: #ffffff;
            flex-shrink: 0;
            transition: transform 0.22s ease;
        }
        .pr-kpi-card:hover .pr-kpi-icon {
            transform: scale(1.08);
        }
        .kpi-members .pr-kpi-icon { background: #4f46e5; }
        .kpi-points  .pr-kpi-icon { background: #10b981; }
        .kpi-prod    .pr-kpi-icon { background: #f59e0b; }
        .kpi-errors  .pr-kpi-icon { background: #ef4444; }
        .pr-kpi-label {
            font-size: 0.72rem;
            font-weight: 700;
            text-transform: uppercase;
            color: #64748b;
            letter-spacing: 0.4px;
        }
        .pr-kpi-value {
            font-size: 1.5rem;
            font-weight: 800;
            color: #0f172a;
            line-height: 1.2;
        }
        .pr-kpi-sub {
            font-size: 0.74rem;
            color: #64748b;
        }
        .pr-filter-card {
            background: #ffffff;
            border-radius: 10px;
            padding: 14px 18px;
            margin-bottom: 18px;
            box-shadow: 0 1px 4px rgba(15, 23, 42, 0.05);
        }
        .pr-table-card {
            background: #ffffff;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(15, 23, 42, 0.06);
            overflow: hidden;
        }
        .pr-table {
            margin-bottom: 0;
            font-size: 0.8rem;
            white-space: nowrap;
        }
        .pr-table thead tr.pr-group-row th {
            background: #495057;
            color: #ffffff;
            text-align: center;
            font-weight: 700;
            font-size: 0.76rem;
            border: 1px solid rgba(255, 255, 255, 0.2);
            padding: 6px 8px;
        }
        .pr-table thead tr.pr-col-row th {
            background: #6c757d;
            color: #ffffff;
            text-align: center;
            font-weight: 600;
            font-size: 0.74rem;
            border: 1px solid rgba(255, 255, 255, 0.2);
            padding: 8px 10px;
            position: sticky;
            top: 0;
            z-index: 10;
        }
        .pr-table tbody td {
            text-align: center;
            vertical-align: middle;
            padding: 8px 10px;
            border: 1px solid #e2e8f0;
        }
        .pr-table tbody td.text-start {
            text-align: left;
            font-weight: 600;
            color: #0f172a;
        }
        .pr-cell-highlight {
            background-color: #ecfdf5 !important;
            font-weight: 700;
            color: #065f46;
        }
        .pr-cell-total-pct {
            background-color: #d1fae5 !important;
            font-weight: 800;
            color: #064e3b;
        }
    </style>
</head>
<body>
<div class="container-fluid px-4 py-3 pr-page">
    <!-- Page Header -->
    <div class="pr-header-bar">
        <div>
            <h4><i class="fas fa-chart-bar me-2"></i>Production Report</h4>
        </div>
    </div>

    <!-- KPI Cards -->
    <div class="pr-kpi-grid">
        <div class="pr-kpi-card kpi-members">
            <div class="pr-kpi-icon"><i class="fas fa-users"></i></div>
            <div>
                <div class="pr-kpi-label">Team Members</div>
                <div class="pr-kpi-value"><?= count($team_members) ?></div>
                <div class="pr-kpi-sub">Active Image Team</div>
            </div>
        </div>
        <div class="pr-kpi-card kpi-points">
            <div class="pr-kpi-icon"><i class="fas fa-star"></i></div>
            <div>
                <div class="pr-kpi-label">Total Points</div>
                <div class="pr-kpi-value">0.00</div>
                <div class="pr-kpi-sub">Selected week points</div>
            </div>
        </div>
        <div class="pr-kpi-card kpi-prod">
            <div class="pr-kpi-icon"><i class="fas fa-percentage"></i></div>
            <div>
                <div class="pr-kpi-label">Avg Production %</div>
                <div class="pr-kpi-value">0.00%</div>
                <div class="pr-kpi-sub">Team average</div>
            </div>
        </div>
        <div class="pr-kpi-card kpi-errors">
            <div class="pr-kpi-icon"><i class="fas fa-exclamation-circle"></i></div>
            <div>
                <div class="pr-kpi-label">Total Errors %</div>
                <div class="pr-kpi-value">0.00%</div>
                <div class="pr-kpi-sub">Quality deductions</div>
            </div>
        </div>
    </div>

    <!-- Filter Bar -->
    <div class="pr-filter-card">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">From Date</label>
                <input type="date" name="from_date" class="form-control form-control-sm" value="<?= h($from_date) ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">To Date</label>
                <input type="date" name="to_date" class="form-control form-control-sm" value="<?= h($to_date) ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">Select Week</label>
                <select name="week" class="form-select form-select-sm">
                    <option value="">All Weeks</option>
                    <?php for ($w = 1; $w <= 52; $w++): ?>
                        <option value="<?= $w ?>" <?= $filter_week === (string)$w ? 'selected' : '' ?>>Week <?= $w ?></option>
                    <?php endfor; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold mb-1">Employee</label>
                <select name="employee" class="form-select form-select-sm">
                    <option value="">All Employees</option>
                    <?php foreach ($team_members as $tm): ?>
                        <option value="<?= h($tm['employee_username']) ?>" <?= $filter_emp === $tm['employee_username'] ? 'selected' : '' ?>>
                            <?= h($tm['employee_name']) ?> (<?= h($tm['employee_username']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm">
                    <i class="fas fa-filter me-1"></i> Apply Filters
                </button>
                <a href="production_report.php" class="btn btn-outline-secondary btn-sm">
                    <i class="fas fa-undo me-1"></i> Reset
                </a>
            </div>
        </form>
    </div>

    <!-- Weekly Production Table -->
    <div class="pr-table-card">
        <div class="table-responsive" style="max-height: 68vh; overflow: auto;">
            <table class="table table-hover table-bordered pr-table">
                <thead>
                    <tr class="pr-group-row">
                        <th colspan="4">Employee Details</th>
                        <th colspan="4">Pagination &amp; AP Crx</th>
                        <th colspan="2">Image XML</th>
                        <th colspan="2">Cover</th>
                        <th colspan="6">Weekly Summary</th>
                    </tr>
                    <tr class="pr-col-row">
                        <th>Id No.</th>
                        <th>Name</th>
                        <th>DOJ</th>
                        <th>Target</th>
                        <th>MK Image Pag</th>
                        <th>Uni Image Pag</th>
                        <th>AP Crx</th>
                        <th>Points</th>
                        <th>Image XML</th>
                        <th>Points</th>
                        <th>Cover</th>
                        <th>Points</th>
                        <th>Total Points</th>
                        <th>Production (%)</th>
                        <th>Errors %</th>
                        <th>Total Production (%)</th>
                        <th>Leaves</th>
                        <th>Remarks</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($team_members)): ?>
                        <tr>
                            <td colspan="18" class="text-center text-muted py-4">No team members found.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($team_members as $tm):
                            if ($filter_emp !== '' && $filter_emp !== $tm['employee_username']) continue;
                            $doj_raw = trim((string)($tm['joining_date'] ?? ''));
                            $doj_disp = ($doj_raw !== '' && $doj_raw !== '0000-00-00') ? date('d-M-Y', strtotime($doj_raw)) : '—';
                        ?>
                            <tr>
                                <td><span class="badge bg-secondary"><?= h($tm['employee_username']) ?></span></td>
                                <td class="text-start"><?= h($tm['employee_name']) ?></td>
                                <td><?= h($doj_disp) ?></td>
                                <td>0</td>
                                <td class="pr-cell-highlight">0</td>
                                <td class="pr-cell-highlight">0</td>
                                <td class="pr-cell-highlight">0</td>
                                <td>0.00</td>
                                <td class="pr-cell-highlight">0</td>
                                <td>0.00</td>
                                <td class="pr-cell-highlight">0</td>
                                <td>0.00</td>
                                <td><strong>0.00</strong></td>
                                <td class="pr-cell-highlight">0.00</td>
                                <td>0</td>
                                <td class="pr-cell-total-pct">0.00</td>
                                <td>—</td>
                                <td>—</td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
</body>
</html>
