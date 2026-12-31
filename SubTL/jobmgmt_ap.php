<?php
// Helper functions
function formatDateTime($datetime, $format = 'd-m-Y H:i') {
    if (empty($datetime) || $datetime == '0000-00-00 00:00:00' || $datetime == '0000-00-00') return '—';
    $dateObj = DateTime::createFromFormat('Y-m-d H:i:s', $datetime);
    if (!$dateObj) $dateObj = DateTime::createFromFormat('Y-m-d', $datetime);
    return $dateObj ? $dateObj->format($format) : '—';
}

function formatDateOnly($date, $format = 'd-m-Y') {
    if (empty($date) || $date == '0000-00-00' || $date == '0000-00-00 00:00:00') return '—';
    $dateObj = DateTime::createFromFormat('Y-m-d', $date);
    if (!$dateObj) $dateObj = DateTime::createFromFormat('Y-m-d H:i:s', $date);
    return $dateObj ? $dateObj->format($format) : '—';
}

require 'db.php';
require_once __DIR__ . '/../includes/ap_member_status_helper.php';
session_start();

// Ensure report_hold_days table exists & handle H-column AJAX update
$mysqli->query("CREATE TABLE IF NOT EXISTS report_hold_days (
    report_type VARCHAR(20) NOT NULL,
    record_id INT NOT NULL,
    h_days INT NOT NULL DEFAULT 0,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (report_type, record_id)
)");
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_h_days') {
    header('Content-Type: application/json');
    $rec_id = (int)($_POST['record_id'] ?? 0);
    $h_val = max(0, (int)($_POST['h_days'] ?? 0));
    if ($rec_id > 0) {
        $stmt_h = $mysqli->prepare("INSERT INTO report_hold_days (report_type, record_id, h_days) VALUES ('ap', ?, ?) ON DUPLICATE KEY UPDATE h_days = VALUES(h_days)");
        if ($stmt_h) {
            $stmt_h->bind_param("ii", $rec_id, $h_val);
            $ok = $stmt_h->execute();
            $stmt_h->close();
            echo json_encode(['status' => $ok ? 'success' : 'error']);
            exit;
        }
    }
    echo json_encode(['status' => 'error']);
    exit;
}
$h_days_map = [];
$res_h_map = $mysqli->query("SELECT record_id, h_days FROM report_hold_days WHERE report_type = 'ap'");
if ($res_h_map) {
    while ($h_r = $res_h_map->fetch_assoc()) {
        $h_days_map[(int)$h_r['record_id']] = (int)$h_r['h_days'];
    }
}

function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES); }

$current_user = $_SESSION['username'] ?? '';
if (!$current_user) {
    echo "<div class='alert alert-danger'>Session expired. Please log in again.</div>";
    exit;
}

// Filters
$q = trim($_GET['q'] ?? '');
$filter_client = trim($_GET['client'] ?? '');
$filter_status = trim($_GET['status'] ?? '');
$from_date = $_GET['from_date'] ?? '';
$to_date = $_GET['to_date'] ?? '';

// Build WHERE conditions
$where = ["1=1"];
$params = [];
$types  = '';

if ($q) {
    $where[] = "(client LIKE ? OR mail_subject LIKE ? OR articles LIKE ?)";
    $params = array_merge($params, ["%$q%", "%$q%", "%$q%"]);
    $types .= "sss";
}

if ($filter_client) {
    $where[] = "client LIKE ?";
    $params[] = "%$filter_client%";
    $types .= "s";
}

if ($filter_status) {
    $where[] = "status = ?";
    $params[] = $filter_status;
    $types .= "s";
}

if ($from_date) {
    $where[] = "date >= ?";
    $params[] = $from_date;
    $types .= "s";
}
if ($to_date) {
    $where[] = "date <= ?";
    $params[] = $to_date;
    $types .= "s";
}

$where_sql = "WHERE " . implode(" AND ", $where);

// SAFE QUERY for AP Report
$sql = "SELECT *, (SELECT word_count FROM jobs WHERE jobs.job_id = ap_assign.job_id) as article_count FROM ap_assign $where_sql ORDER BY date DESC, id DESC";
$stmt = $mysqli->prepare($sql);
if ($params) $stmt->bind_param($types, ...$params);
$stmt->execute();
$results = $stmt->get_result();

$status_counts = [
    'Need to Assign' => 0,
    'In Progress' => 0,
    'Completed' => 0,
    'Total' => 0
];

$all_jobs = [];
if ($results->num_rows > 0) {
    while($row = $results->fetch_assoc()) {
        $final_status = $row['status'] ?? 'In Process';
        
        if ($final_status === 'Completed') {
            $status_counts['Completed']++;
        } elseif ($final_status !== 'Hold' && empty($row['process_member']) && empty($row['fm_member']) && empty($row['tbl_member']) && empty($row['ref_member']) && empty($row['supplements_member']) && empty($row['supplements_member_2'])) {
            $status_counts['Need to Assign']++;
        } else {
            $status_counts['In Progress']++;
        }
        
        $status_counts['Total']++;
        $all_jobs[] = $row;
    }
}
?>

<?php require 'header.php';?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css"/>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css"/>
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />

<style>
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
            flex-wrap: wrap;
            gap: 15px;
        }

        .page-title-container h1,
        .page-title-container h2,
        .page-title-container h3,
        .page-title-container h4,
        .page-title-container h5,
        .page-title-container h6 {
            margin: 0;
            font-size: 1.25rem;
            font-weight: 600;
            color: white;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .page-title-container p {
            color: rgba(255, 255, 255, 0.85);
            margin: 0;
        }

        .page-title-container i {
            color: white;
        }

        /* Grid Table Styles - Matching xml/xml_unique_start.php */
        .table th,
        .table thead th {
            background-color: #5e6b77 !important; 
            color: #ffffff !important;
            border: 1px solid #dee2e6 !important;
            font-weight: 600;
            font-size: 12.5px;
            text-transform: uppercase;
            letter-spacing: 0.025em;
            padding: 8px 10px;
            white-space: nowrap;
            text-align: center;
            vertical-align: middle;
        }
        
        .table td,
        .table tbody td {
            vertical-align: middle;
            padding: 6px 10px;
            font-size: 12.5px;
            color: #334155;
            border: 1px solid #dee2e6 !important;
            text-align: center;
            white-space: nowrap;
        }
        
        /* Visible Zebra Striping matching xml/xml_unique_start.php */
        .table tbody tr:nth-child(even) td {
            background-color: #f2f4f6 !important;
        }
        
        .table tbody tr:nth-child(odd) td {
            background-color: #ffffff !important;
        }
        
        /* Full Row Hover Effect matching xml/xml_unique_start.php */
        .table tbody tr:hover td {
            background-color: #c4cbd3 !important;
            cursor: pointer;
            transition: background-color 0.1s ease;
        }
        
        .table tbody tr:hover td.sticky-assign-col,
        .table tbody tr:hover td.sticky-assign-cell {
            background-color: #e9ecef !important;
        }
table td { vertical-align: middle; padding: 6px 8px; font-size: 0.85rem; }
.dashboard-card { border-radius: 10px; padding: 15px; margin-bottom: 15px; color: white; text-align: center; box-shadow: 0 4px 6px rgba(0,0,0,0.1); }
.card-total { background: linear-gradient(45deg, #667eea, #764ba2); }
.card-completed { background: linear-gradient(45deg, #11998e, #38ef7d); }
.card-progress { background: linear-gradient(45deg, #ff8c00, #ff2d00); }
.card-pending { background: linear-gradient(45deg, #0d6efd, #0b5ed7); }
.dashboard-card .count { font-size: 2rem; font-weight: bold; margin-bottom: 5px; }
.dashboard-card .label { font-size: 0.9rem; opacity: 0.9; }
html body .sys-kpi-card.kpi-blue {
    background: linear-gradient(135deg, #eef2ff 0%, #e0e7ff 100%) !important;
    background-color: #eef2ff !important;
}
html body .sys-kpi-card.kpi-emerald {
    background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%) !important;
    background-color: #ecfdf5 !important;
}
html body .sys-kpi-card.kpi-cyan {
    background: linear-gradient(135deg, #ecfeff 0%, #cffafe 100%) !important;
    background-color: #ecfeff !important;
}
html body .sys-kpi-card.kpi-amber {
    background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%) !important;
    background-color: #fffbeb !important;
}
/* Full-cell status fill matching XML Process Status */
.table tbody tr td:has(.cell-st-completed),
.table tbody tr:hover td:has(.cell-st-completed) { background-color: #198754 !important; --bs-table-bg: #198754 !important; --bs-table-accent-bg: #198754 !important; box-shadow: inset 0 0 0 9999px #198754 !important; color: #ffffff !important; }
.table tbody tr td:has(.cell-st-need),
.table tbody tr:hover td:has(.cell-st-need)      { background-color: #0d6efd !important; --bs-table-bg: #0d6efd !important; --bs-table-accent-bg: #0d6efd !important; box-shadow: inset 0 0 0 9999px #0d6efd !important; color: #ffffff !important; }
.table tbody tr td:has(.cell-st-pending),
.table tbody tr:hover td:has(.cell-st-pending)   { background-color: #ffc107 !important; --bs-table-bg: #ffc107 !important; --bs-table-accent-bg: #ffc107 !important; box-shadow: inset 0 0 0 9999px #ffc107 !important; color: #212529 !important; }
.table tbody tr td:has(.cell-st-progress),
.table tbody tr:hover td:has(.cell-st-progress)  { background-color: #fd7e14 !important; --bs-table-bg: #fd7e14 !important; --bs-table-accent-bg: #fd7e14 !important; box-shadow: inset 0 0 0 9999px #fd7e14 !important; color: #ffffff !important; }
.table tbody tr td:has(.cell-st-hold),
.table tbody tr:hover td:has(.cell-st-hold)      { background-color: #dc3545 !important; --bs-table-bg: #dc3545 !important; --bs-table-accent-bg: #dc3545 !important; box-shadow: inset 0 0 0 9999px #dc3545 !important; color: #ffffff !important; }
.table tbody tr td:has(.cell-st-completed) .badge,
.table tbody tr td:has(.cell-st-need) .badge,
.table tbody tr td:has(.cell-st-pending) .badge,
.table tbody tr td:has(.cell-st-progress) .badge,
.table tbody tr td:has(.cell-st-hold) .badge { background-color: transparent !important; padding: 0 !important; font-size: 0.78rem !important; font-weight: 700 !important; }
.table tbody tr td:has(.cell-st-completed) .badge, .table tbody tr td:has(.cell-st-completed) small,
.table tbody tr td:has(.cell-st-need) .badge, .table tbody tr td:has(.cell-st-need) small,
.table tbody tr td:has(.cell-st-progress) .badge, .table tbody tr td:has(.cell-st-progress) small,
.table tbody tr td:has(.cell-st-hold) .badge, .table tbody tr td:has(.cell-st-hold) small { color: #ffffff !important; }
.table tbody tr td:has(.cell-st-pending) .badge, .table tbody tr td:has(.cell-st-pending) small { color: #212529 !important; }
.table tbody tr td:has(.ap-rep-multi-list) {
    padding: 1px !important;
    vertical-align: middle !important;
}
.ap-rep-multi-list {
    display: flex;
    flex-direction: column;
    gap: 1px;
    width: 100%;
}
.ap-rep-member-row {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 3px 4px;
    border-radius: 2px;
    font-size: 0.74rem;
    font-weight: 600;
    line-height: 1.25;
    color: #ffffff !important;
    text-align: center;
}
.ap-rep-member-row.st-need { background-color: #0d6efd !important; }
.ap-rep-member-row.st-progress { background-color: #fd7e14 !important; }
.ap-rep-member-row.st-completed { background-color: #198754 !important; }
.ap-rep-member-row .ap-rep-st-lbl {
    font-size: 0.68rem;
    font-weight: 700;
    opacity: 0.95;
}
.table tbody tr td.client-name-cell,
#jobTable tbody tr td.client-name-cell {
    color: #0d6efd !important;
    font-weight: 600 !important;
}
.table-sticky-assign,
#jobTable.table-sticky-assign {
    width: auto !important;
    min-width: 100% !important;
}
.table thead th.date-col,
.table-sticky-assign thead th.date-col,
#jobTable thead th.date-col {
    width: 66px !important;
    min-width: 62px !important;
    max-width: 70px !important;
    white-space: normal !important;
    line-height: 1.15 !important;
    text-align: center !important;
    padding: 4px 3px !important;
}
.table thead th.time-col,
.table-sticky-assign thead th.time-col,
#jobTable thead th.time-col {
    width: 50px !important;
    min-width: 46px !important;
    max-width: 54px !important;
    white-space: normal !important;
    line-height: 1.15 !important;
    text-align: center !important;
    padding: 4px 2px !important;
}
.table tbody td,
.table tbody td *,
.table tbody td .badge,
.table tbody td .fw-bold,
.table tbody td .fw-semibold {
    font-weight: 400 !important;
}
.table tbody td.text-start,
.table-sticky-assign tbody td.text-start,
#jobTable.table-sticky-assign tbody td.text-start {
    text-align: left !important;
}
</style>

<?php
function getStatusBadge($status, $username = '', $emp_map = [], $comp_date = '') {
    $st = trim((string)$status);
    $is_done = (strcasecmp($st, 'Completed') === 0 || strcasecmp($st, 'Done') === 0);
    if (empty($st) || $st === 'Need to Assign') {
        $badge = '<span class="badge cell-st-need" style="background-color: #0d6efd !important; color: white !important; padding: 2px 6px !important; border-radius: 4px !important; font-size: 0.72rem !important; font-weight: 600 !important;">Need to Assign</span>';
    } elseif ($is_done) {
        $badge = '<span class="badge cell-st-completed" style="background-color: #198754 !important; color: white !important; padding: 2px 6px !important; border-radius: 4px !important; font-size: 0.72rem !important; font-weight: 600 !important;">Completed</span>';
    } elseif (strcasecmp($st, 'Pending') === 0) {
        $badge = '<span class="badge cell-st-pending" style="background-color: #ffc107 !important; color: #212529 !important; padding: 2px 6px !important; border-radius: 4px !important; font-size: 0.72rem !important; font-weight: 600 !important;">Pending</span>';
    } else {
        $label = (strcasecmp($st, 'WIP') === 0 || strcasecmp($st, 'Inprogress') === 0) ? 'In Progress' : h($st);
        $badge = '<span class="badge cell-st-progress" style="background-color: #fd7e14 !important; color: white !important; padding: 2px 6px !important; border-radius: 4px !important; font-size: 0.72rem !important; font-weight: 600 !important;">' . $label . '</span>';
    }

    if (!empty($username)) {
        $name = $emp_map[$username] ?? '';
        $display = $name ? h($name) : h($username);
        if ($is_done) {
            $d = formatDateOnly($comp_date, 'd/m');
            if ($d !== '—' && $d !== '') {
                $display .= ' ' . h($d);
            }
            return '<span class="cell-st-completed" style="color: #ffffff !important; font-size: 0.75rem !important; font-weight: 600 !important; white-space: normal;">' . $display . '</span>';
        }
        if (strpos($badge, 'cell-st-progress') !== false) {
            return '<span class="cell-st-progress" style="color: #ffffff !important; font-size: 0.75rem !important; font-weight: 600 !important; white-space: normal;">' . $display . '</span>';
        }
        return $badge . '<br><small class="fw-bold" style="color: #6c757d; font-size: 0.72rem !important;">' . $display . '</small>';
    }
    return $badge;
}

function getApMultiStatusHtml($memberMap, $apId, $stage, $rawMembers, $fallbackStatus, $emp_map = [], $comp_date = '') {
    $members = apParseMemberList($rawMembers);
    if (count($members) <= 1) {
        $single = $members[0] ?? '';
        $st = ($single !== '') ? apGetMemberStageStatus($memberMap, $apId, $stage, $single, $fallbackStatus) : $fallbackStatus;
        return getStatusBadge($st, $single, $emp_map, $comp_date);
    }
    $html = '<div class="ap-rep-multi-list">';
    foreach ($members as $mu) {
        $name = $emp_map[$mu] ?? '';
        if ($name === '') {
            foreach ($emp_map as $ek => $ev) {
                if (strcasecmp($ek, $mu) === 0) { $name = $ev; break; }
            }
        }
        $display = $name !== '' ? h($name) : h($mu);
        $st = trim((string)apGetMemberStageStatus($memberMap, $apId, $stage, $mu, $fallbackStatus));
        $is_done = (strcasecmp($st, 'Completed') === 0 || strcasecmp($st, 'Done') === 0);
        $is_ip = (strcasecmp($st, 'In Progress') === 0 || strcasecmp($st, 'WIP') === 0 || strcasecmp($st, 'Inprogress') === 0);
        if ($is_done) {
            $cls = 'st-completed';
            $d = formatDateOnly($comp_date, 'd/m');
            $lbl = 'Completed' . (($d !== '—' && $d !== '') ? ' ' . h($d) : '');
        } elseif ($is_ip) {
            $cls = 'st-progress';
            $lbl = 'In Progress';
        } else {
            $cls = 'st-need';
            $lbl = 'Need to Assign';
        }
        $html .= '<div class="ap-rep-member-row ' . $cls . '"><span>' . $display . '</span><span class="ap-rep-st-lbl">' . $lbl . '</span></div>';
    }
    $html .= '</div>';
    return $html;
}
?>

<div class="container-fluid" style="padding-top: 0 !important; margin-top: 0 !important;">
    <div class="page-title-container" style="background-color: #6c757d !important; background: #6c757d !important; color: #ffffff !important; padding: 12px 20px !important; border-radius: 12px !important; margin-top: 0 !important; margin-bottom: 20px !important; display: flex !important; justify-content: space-between !important; align-items: center !important;">
        <h2 class="mb-0 text-white" style="color: #ffffff !important; font-size: 1.25rem !important; margin: 0 !important;">
            <i class="fas fa-file-alt me-2" style="color: #ffffff !important;"></i>AP Report
        </h2>
    </div>

    <!-- Dashboard Cards -->
    <div class="row mb-4 g-3">
        <div class="col-md-3 col-sm-6">
            <div class="sys-kpi-card kpi-blue">
                <div class="sys-kpi-icon"><i class="fas fa-clipboard-list"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">Total AP Jobs</div>
                    <div class="sys-kpi-value"><?= $status_counts['Total'] ?></div>
                    <div class="sys-kpi-sub">All AP jobs</div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="sys-kpi-card kpi-emerald">
                <div class="sys-kpi-icon"><i class="fas fa-check-circle"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">AP Completed</div>
                    <div class="sys-kpi-value"><?= $status_counts['Completed'] ?></div>
                    <div class="sys-kpi-sub">Finished jobs</div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="sys-kpi-card kpi-cyan">
                <div class="sys-kpi-icon"><i class="fas fa-spinner"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">AP In Progress</div>
                    <div class="sys-kpi-value"><?= $status_counts['In Progress'] ?></div>
                    <div class="sys-kpi-sub">Currently active</div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="sys-kpi-card kpi-amber">
                <div class="sys-kpi-icon"><i class="fas fa-hourglass-half"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">AP Need to Assign</div>
                    <div class="sys-kpi-value"><?= $status_counts['Need to Assign'] ?></div>
                    <div class="sys-kpi-sub">Awaiting assignment</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Filter Form -->
    <div class="card mb-4">
        <div class="card-body">
            <form method="get" class="row gy-2 gx-3 align-items-center">
                <div class="col-md-2">
                    <label class="form-label small mb-1">Search</label>
                    <input type="text" name="q" placeholder="Client/Mail Subject/Article" value="<?=h($q)?>" class="form-control form-control-sm">
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1">Client</label>
                    <input type="text" name="client" placeholder="Client Name" value="<?=h($filter_client)?>" class="form-control form-control-sm">
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1">Status</label>
                    <select name="status" class="form-select form-select-sm">
                        <option value="">All</option>
                        <option value="Completed" <?= $filter_status==='Completed'?'selected':'' ?>>Completed</option>
                        <option value="In Process" <?= $filter_status==='In Process'?'selected':'' ?>>In Progress</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1">From Date</label>
                    <input type="date" name="from_date" value="<?= h($from_date) ?>" class="form-control form-control-sm">
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1">To Date</label>
                    <input type="date" name="to_date" value="<?= h($to_date) ?>" class="form-control form-control-sm">
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1 d-block">&nbsp;</label>
                    <button class="btn btn-primary btn-sm" type="submit"><i class="fas fa-filter me-1"></i> Apply Filters</button>
                    <a href="jobmgmt_ap.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-undo me-1"></i> Reset</a>
                </div>
            </form>
        </div>
    </div>

    <!-- Table -->
    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive" style="max-height:650px; overflow:auto;">
                <table class="table table-striped table-bordered align-middle table-sticky-assign" style="width: max-content; min-width: 100%; border-collapse: separate; border-spacing: 0;">
                    <thead>
                        <tr>
                            <th class="date-col">Rec. Date</th>
                            <th>Client</th>
                            <th>Journal / Article</th>
                            <th class="num-col">Article Count</th>
                            <th>Process</th>
                            <th>Note</th>
                            <th>Process Members</th>
                            <th class="num-col">Supplements</th>
                            <th>IMG Members</th>
                            <th>IMG Members 2 (AP)</th>
                            <th>FM Members</th>
                            <th>TBL Members</th>
                            <th>REF Members</th>
                            <th>Path</th>
                            <th>Status</th>
                            <th>Remarks</th>
                            <th class="time-col">Start Time</th>
                            <th class="time-col">End Time</th>
                            <th class="time-col">Total Hrs</th>
                            <th class="date-col">Dispatch Date</th>
                            <th class="num-col">TAT</th>
                        </tr>
                    </thead>
                    <tbody>
                       <?php 
                       // Fetch employee names to display Name + ID
                       $emp_map = [];
                       $emp_query = $mysqli->query("SELECT employee_username, employee_name FROM employee_master");
                       if ($emp_query) {
                           while ($e = $emp_query->fetch_assoc()) {
                               $emp_map[$e['employee_username']] = $e['employee_name'];
                           }
                       }
                       
                       $ap_member_status_map = apLoadMemberStatusesMap($mysqli);
                       if (count($all_jobs) > 0): $i=1; foreach($all_jobs as $row): 
                           $p_mem = $row['process_member'];
                           $p_display = (!empty($p_mem) && isset($emp_map[$p_mem])) ? $emp_map[$p_mem] . ' (' . $p_mem . ')' : $p_mem;
                           
                           $fm_mem = $row['fm_member'] ?? '';
                           $tbl_mem = $row['tbl_member'] ?? '';
                           $ref_mem = $row['ref_member'] ?? '';

                           $img_mem = $row['img_member'] ?? '';
                           $img2_mem = $row['img_member_2'] ?? '';
                       ?>
                        <tr>
                            <td><?= formatDateOnly($row['date'], 'd M') ?></td>
                            <td class="client-name-cell"><?=h($row['client'])?></td>
                            <td class="text-start"><?=h($row['mail_subject'])?></td>
                            <td class="text-center"><?= !empty($row['article_count']) ? h($row['article_count']) : '0' ?></td>
                            <td><span class="badge bg-secondary"><?=h($row['process'])?></span></td>
                            <td class="text-start"><?=h($row['note'] ?? '—')?></td>
                            <?php $ap_comp_dt = !empty($row['dispatch_date']) ? $row['dispatch_date'] : ($row['date'] ?? ''); ?>
                            <!-- Process Members -->
                            <td>
                                <?= getApMultiStatusHtml($ap_member_status_map, $row['id'], 'process', $p_mem, $row['process_status'] ?? 'Need to Assign', $emp_map, $ap_comp_dt) ?>
                            </td>
                            <td class="text-start"><?=h($row['supplements'])?></td>
                            
                            <!-- IMG Members -->
                            <td>
                                <?= getApMultiStatusHtml($ap_member_status_map, $row['id'], 'img_member', $img_mem, $row['img_member_status'] ?? 'Need to Assign', $emp_map, $ap_comp_dt) ?>
                            </td>

                            <!-- IMG Member 2 (AP) -->
                            <td>
                                <?= getApMultiStatusHtml($ap_member_status_map, $row['id'], 'img_member_2', $img2_mem, $row['img_member_status_2'] ?? 'Need to Assign', $emp_map, $ap_comp_dt) ?>
                            </td>

                            <!-- FM Members -->
                            <td>
                                <?= getApMultiStatusHtml($ap_member_status_map, $row['id'], 'fm', $fm_mem, $row['fm_status'] ?? 'Need to Assign', $emp_map, $ap_comp_dt) ?>
                            </td>

                            <!-- TBL -->
                            <td>
                                <?= getApMultiStatusHtml($ap_member_status_map, $row['id'], 'tbl', $tbl_mem, $row['tbl_status'] ?? 'Need to Assign', $emp_map, $ap_comp_dt) ?>
                            </td>

                            <!-- REF -->
                            <td>
                                <?= getApMultiStatusHtml($ap_member_status_map, $row['id'], 'ref', $ref_mem, $row['ref_status'] ?? 'Need to Assign', $emp_map, $ap_comp_dt) ?>
                            </td>

                            <td class="text-start"><?=h($row['path'] ?? '—')?></td>
                            <td>
                                <?php 
                                    if ($row['status'] === 'Completed') echo '<span class="badge bg-success">Completed</span>';
                                    else if ($row['status'] === 'Hold') echo '<span class="badge bg-danger">Hold</span>';
                                    else if (empty($row['process_member']) && empty($row['fm_member']) && empty($row['tbl_member']) && empty($row['ref_member']) && empty($row['supplements_member']) && empty($row['supplements_member_2'])) echo '<span class="badge bg-primary">Need to Assign</span>';
                                    else echo '<span class="badge" style="background-color: #fd7e14 !important; color: white !important;">In Process</span>';
                                ?>
                            </td>
                            <td>
                                <?php if (!empty($row['remarks'])): ?>
                                    <?php if ($row['remarks'] === 'Completed'): ?>
                                        <span class="badge bg-success"><?= h($row['remarks']) ?></span>
                                    <?php else: ?>
                                        <span class="badge bg-danger"><?= h($row['remarks']) ?></span>
                                    <?php endif; ?>
                                <?php else: ?>—<?php endif; ?>
                            </td>

                            <?php
                                $ap_start_val = !empty($row['start_time']) ? $row['start_time'] : (!empty($row['process_start_time']) ? $row['process_start_time'] : (!empty($row['supplements_start_time']) ? $row['supplements_start_time'] : ($row['supplements_start_time_2'] ?? '')));
                                $ap_end_val   = !empty($row['end_time']) ? $row['end_time'] : (!empty($row['process_end_time']) ? $row['process_end_time'] : (!empty($row['supplements_end_time']) ? $row['supplements_end_time'] : ($row['supplements_end_time_2'] ?? '')));
                            ?>
                            <td><?= (!empty($ap_start_val) && $ap_start_val !== '00:00:00') ? date('H:i', strtotime($ap_start_val)) : '—' ?></td>
                            <td><?= (!empty($ap_end_val) && $ap_end_val !== '00:00:00') ? date('H:i', strtotime($ap_end_val)) : '—' ?></td>
                            
                            <?php
                                $ap_tot_disp = '—';
                                $raw_ap_hrs = trim((string)($row['total_hrs'] ?? ''));
                                if ($raw_ap_hrs !== '') {
                                    if (preg_match('/(\d+)\s*[:h]\s*(\d+)/i', $raw_ap_hrs, $hm)) {
                                        $ap_tot_disp = sprintf('%dh:%02d min', (int)$hm[1], (int)$hm[2]);
                                    } elseif (is_numeric($raw_ap_hrs)) {
                                        $ap_secs = (int)round((float)$raw_ap_hrs * 3600);
                                        $ap_tot_disp = sprintf('%dh:%02d min', intdiv($ap_secs, 3600), intdiv($ap_secs % 3600, 60));
                                    } else {
                                        $ap_tot_disp = $raw_ap_hrs;
                                    }
                                } elseif (!empty($ap_start_val) && !empty($ap_end_val) && $ap_start_val !== '00:00:00' && $ap_end_val !== '00:00:00') {
                                    $s_ap = strtotime('2000-01-01 ' . $ap_start_val);
                                    $e_ap = strtotime('2000-01-01 ' . $ap_end_val);
                                    if ($s_ap && $e_ap) {
                                        if ($e_ap < $s_ap) $e_ap += 86400;
                                        $ap_secs = $e_ap - $s_ap;
                                        $ap_tot_disp = sprintf('%dh:%02d min', intdiv($ap_secs, 3600), intdiv($ap_secs % 3600, 60));
                                    }
                                }
                            ?>
                            <td><span class="fw-bold"><?= h($ap_tot_disp) ?></span></td>

                            <td><?= formatDateOnly($row['dispatch_date'], 'd M') ?></td>
                            <?php
                                $ap_rec_id = (int)($row['id'] ?? 0);
                                $h_days = (int)($h_days_map[$ap_rec_id] ?? 0);
                                $raw_live_tat = null;
                                $live_tat = null;
                                if (!empty($row['date']) && $row['date'] !== '0000-00-00') {
                                    require_once __DIR__ . '/../includes/ap_tat_helper.php';
                                    $start = new DateTime(date('Y-m-d', strtotime($row['date'])));
                                    $end = (!empty($row['dispatch_date']) && $row['dispatch_date'] !== '0000-00-00')
                                        ? new DateTime(date('Y-m-d', strtotime($row['dispatch_date'])))
                                        : new DateTime(date('Y-m-d'));
                                    $raw_live_tat = calculateApWorkingDays($start, $end);
                                    $live_tat = max(0, $raw_live_tat - $h_days);
                                }
                                if ($live_tat === null) {
                                    $tat_badge = 'bg-light text-muted border';
                                    $tat_label = '—';
                                } else {
                                    $tat_label = $live_tat . ($live_tat === 1 ? ' Day' : ' Days');
                                    if ($live_tat <= 2) $tat_badge = 'bg-success text-white';
                                    elseif ($live_tat <= 5) $tat_badge = 'bg-warning text-dark';
                                    else $tat_badge = 'bg-danger text-white';
                                }
                            ?>
                            <td><span id="tat_badge_<?= $ap_rec_id ?>" class="badge <?= $tat_badge ?>"><?= $tat_label ?></span></td>
                        </tr>
                        <?php endforeach; else: ?>
                        <tr><td colspan="20" class="text-center">No AP jobs found.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function() {
  const filterForm = document.querySelector('form[method="get"]');
  if (filterForm) {
    filterForm.querySelectorAll('select, input[type="date"]').forEach(el => {
      el.addEventListener('change', () => filterForm.submit());
    });
    const qInput = filterForm.querySelector('input[name="q"]');
    if (qInput) {
      let searchTimer = null;
      qInput.addEventListener('input', () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => filterForm.submit(), 450);
      });
    }
  }
});
function updateHDays(el) {
  const recId = el.getAttribute('data-record-id');
  const rawTatAttr = el.getAttribute('data-raw-tat');
  const hVal = Math.max(0, parseInt(el.value || '0', 10) || 0);
  el.value = hVal;
  if (rawTatAttr !== '' && rawTatAttr !== null) {
    const newTat = Math.max(0, parseInt(rawTatAttr, 10) - hVal);
    const badge = document.getElementById('tat_badge_' + recId);
    if (badge) {
      badge.textContent = newTat + (newTat === 1 ? ' Day' : ' Days');
      badge.className = 'badge ' + (newTat <= 2 ? 'bg-success text-white' : (newTat <= 5 ? 'bg-warning text-dark' : 'bg-danger text-white'));
    }
  }
  const fd = new FormData();
  fd.append('action', 'update_h_days');
  fd.append('record_id', recId);
  fd.append('h_days', hVal);
  fetch(window.location.pathname, { method: 'POST', body: fd });
}
</script>