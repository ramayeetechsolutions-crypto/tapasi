<?php
// ap_progress.php - Display ALL AP Records
require 'db.php';
require_once __DIR__ . '/../includes/master_excel_helper.php';
if (session_status() === PHP_SESSION_NONE) { 
    session_start(); 
}

if (isset($_GET['export_excel'])) {
    $rows = [];
    $res = $mysqli->query("SELECT ap_id, article_no, title, status, qc_status, tat_minutes, created_at FROM ap_progress ORDER BY id DESC");
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $rows[] = [$r['ap_id'] ?? '', $r['article_no'] ?? '', $r['title'] ?? '', $r['status'] ?? '', $r['qc_status'] ?? '', $r['tat_minutes'] ?? '', $r['created_at'] ?? ''];
        }
    }
    tapasi_output_excel_xls('ap_progress_' . date('Ymd') . '.xls', ['AP ID', 'Article No', 'Title', 'Status', 'QC Status', 'TAT (Minutes)', 'Created At'], $rows);
}

if (isset($_GET['sample_excel'])) {
    tapasi_output_csv('ap_progress_sample.csv', ['AP ID', 'Article No', 'Title', 'Status', 'QC Status', 'TAT (Minutes)'], [['1', 'ART-01', 'Sample Article Title', 'Completed', 'Passed', '45']]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'import_excel') {
    if (empty($_FILES['excel_file']['tmp_name'])) {
        header("Location: ap_progress.php?msg=" . urlencode('Please select an Excel/CSV file.') . "&type=danger");
        exit;
    }
    $parsed = tapasi_parse_spreadsheet($_FILES['excel_file']['tmp_name'], $_FILES['excel_file']['name'] ?? '');
    if (!$parsed['ok']) {
        header("Location: ap_progress.php?msg=" . urlencode($parsed['error']) . "&type=danger");
        exit;
    }
    $added = 0; $skipped = 0;
    foreach ($parsed['rows'] as $idx => $r) {
        if ($idx === 0) continue;
        $apid = (int)($r[0] ?? 0);
        $artno = trim((string)($r[1] ?? ''));
        $title = trim((string)($r[2] ?? ''));
        $st = trim((string)($r[3] ?? 'Pending')) ?: 'Pending';
        $qc = trim((string)($r[4] ?? 'Pending')) ?: 'Pending';
        $tat = (int)($r[5] ?? 0);
        if ($apid <= 0 || $artno === '') { $skipped++; continue; }
        $ins = @$mysqli->prepare("INSERT INTO ap_progress (ap_id, article_no, title, status, qc_status, tat_minutes) VALUES (?, ?, ?, ?, ?, ?)");
        if ($ins) {
            $ins->bind_param("issssi", $apid, $artno, $title, $st, $qc, $tat);
            if ($ins->execute()) $added++; else $skipped++;
            $ins->close();
        } else {
            $skipped++;
        }
    }
    header("Location: ap_progress.php?msg=" . urlencode("Import completed: $added added, $skipped skipped.") . "&type=" . ($added > 0 ? 'success' : 'warning'));
    exit;
}

// Get employees for reference
$employees_query = $mysqli->query("SELECT employee_username, employee_name FROM employee_master WHERE status = 'Active' ORDER BY employee_name");
$employees = [];
if ($employees_query) {
    while ($row = $employees_query->fetch_assoc()) {
        $employees[$row['employee_username']] = $row['employee_name'];
    }
}

// Fetch ALL AP details
$ap_query = $mysqli->query("SELECT * FROM ap_details ORDER BY id DESC");
$all_ap_records = [];
if ($ap_query) {
    $all_ap_records = $ap_query->fetch_all(MYSQLI_ASSOC);
}

// Fetch ALL progress records
$progress_query = $mysqli->query("
    SELECT ap.* 
    FROM ap_progress ap 
    ORDER BY ap.id ASC
");
$progress_records = [];
if ($progress_query) {
    $progress_records = $progress_query->fetch_all(MYSQLI_ASSOC);
}

// Group progress records by AP ID
$progress_by_ap = [];
foreach ($progress_records as $progress) {
    $ap_id = $progress['ap_id'];
    if (!isset($progress_by_ap[$ap_id])) {
        $progress_by_ap[$ap_id] = [];
    }
    $progress_by_ap[$ap_id][] = $progress;
}

// Calculate statistics for ALL APs
$total_articles = count($progress_records);
$completed_articles = 0;
$total_tat = 0;
$qc_passed = 0;
$qc_failed = 0;

foreach ($progress_records as $progress) {
    if ($progress['status'] == 'Completed') {
        $completed_articles++;
        $total_tat += $progress['tat_minutes'];
    }
    if ($progress['qc_status'] == 'Passed') {
        $qc_passed++;
    } elseif ($progress['qc_status'] == 'Failed') {
        $qc_failed++;
    }
}

$completion_rate = $total_articles > 0 ? round(($completed_articles / $total_articles) * 100, 2) : 0;
$avg_tat = $completed_articles > 0 ? round($total_tat / $completed_articles, 2) : 0;
$qc_pass_rate = $total_articles > 0 ? round(($qc_passed / $total_articles) * 100, 2) : 0;

include 'header.php';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>All AP Progress Tracking</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Global Tapasi Stylesheet -->
    <link rel="stylesheet" href="../custom_style.css">
    <style>
        body { background-color: #f8f9fa; }
        .card { box-shadow: 0 2px 8px rgba(15, 23, 42, 0.05); border: 1px solid #e2e8f0; border-radius: 10px; }
        .complexity-badge {
            display: inline-flex;
            align-items: center;
            font-size: 0.72rem;
            font-weight: 600;
            padding: 3px 9px;
            border-radius: 9999px;
            background-color: #f1f5f9;
            color: #334155;
            border: 1px solid #cbd5e1;
            white-space: nowrap;
        }
        .complexity-AP_CRX { background-color: #ecfeff; color: #0e7490; border-color: #a5f3fc; }
        .complexity-PAG_QC { background-color: #ecfdf5; color: #047857; border-color: #a7f3d0; }
        .complexity-AP_QC { background-color: #fffbeb; color: #b45309; border-color: #fde68a; }
        .complexity-CE_REF { background-color: #f3e8ff; color: #6b21a8; border-color: #d8b4fe; }
        .ap-header { background-color: #707981 !important; color: white !important; }
        .card-header {
            background-color: #707981 !important;
            color: white !important;
            border-top-left-radius: 10px !important;
            border-top-right-radius: 10px !important;
        }
        .card-header h5, .card-header i {
            color: white !important;
        }
        .employee-badge {
            background-color: #f1f5f9;
            color: #1e293b;
            border: 1px solid #cbd5e1;
            font-size: 0.73rem;
            font-weight: 600;
            padding: 3px 9px;
            border-radius: 9999px;
            display: inline-flex;
            align-items: center;
            white-space: nowrap;
        }
        .location-badge {
            background-color: #eff6ff;
            color: #1d4ed8;
            border: 1px solid #bfdbfe;
            font-size: 0.72rem;
            font-weight: 600;
            padding: 3px 9px;
            border-radius: 9999px;
            display: inline-block;
            white-space: nowrap;
        }
        .tat-pill {
            background-color: #f1f5f9;
            color: #334155;
            border: 1px solid #cbd5e1;
            font-size: 0.72rem;
            font-weight: 600;
            font-variant-numeric: tabular-nums;
            padding: 3px 9px;
            border-radius: 9999px;
            display: inline-block;
            white-space: nowrap;
        }
        .delta-pill {
            display: inline-flex;
            align-items: center;
            font-size: 0.68rem;
            font-weight: 600;
            padding: 2px 7px;
            border-radius: 9999px;
            border: 1px solid transparent;
            white-space: nowrap;
        }
        .delta-early { background: #ecfdf5; color: #047857; border-color: #a7f3d0; }
        .delta-late { background: #fef2f2; color: #b91c1c; border-color: #fecaca; }
        .delta-ontime { background: #eff6ff; color: #1d4ed8; border-color: #bfdbfe; }
        .view-only-badge {
            background-color: #fef2f2;
            color: #b91c1c;
            border: 1px solid #fecaca;
            padding: 5px 12px;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 600;
        }
        .ap-summary-card,
        .ap-summary-completed,
        .ap-summary-progress,
        .ap-summary-pending {
            border-radius: 10px;
            transition: transform 0.16s ease, box-shadow 0.16s ease;
        }
        .ap-summary-card:hover,
        .ap-summary-completed:hover,
        .ap-summary-progress:hover,
        .ap-summary-pending:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 14px rgba(15, 23, 42, 0.08);
        }
        .ap-summary-card { border-left: 4px solid #3b82f6; }
        .ap-summary-completed { border-left: 4px solid #10b981; }
        .ap-summary-progress { border-left: 4px solid #f59e0b; }
        .ap-summary-pending { border-left: 4px solid #64748b; }
        .progress-count { font-size: 1.2rem; font-weight: bold; }

        /* AP Progress Table Proportions */
        .ap-progress-table {
            width: 100%;
            margin-bottom: 0;
        }
        .ap-progress-table thead th {
            position: sticky;
            top: 0;
            z-index: 2;
            background-color: var(--ash, #6c757d) !important;
            color: #ffffff !important;
            font-size: 0.73rem !important;
            font-weight: 600 !important;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            white-space: nowrap !important;
            padding: 10px 10px !important;
            border-bottom: none;
        }
        .ap-progress-table tbody td {
            font-size: 0.78rem !important;
            vertical-align: middle !important;
            padding: 9px 10px !important;
            color: #1e293b;
        }
        .ap-progress-table th.col-sno,
        .ap-progress-table td.col-sno {
            width: 52px;
            min-width: 52px;
            text-align: center;
            font-weight: 600;
            color: #475569;
        }
        .ap-progress-table th.col-apid,
        .ap-progress-table td.col-apid {
            white-space: nowrap !important;
        }
        .ap-progress-table th.col-client,
        .ap-progress-table td.col-client {
            min-width: 145px;
            max-width: 185px;
            word-break: break-word;
            font-weight: 600;
            color: #0f172a;
            line-height: 1.35;
        }
        .ap-progress-table th.col-article,
        .ap-progress-table td.col-article {
            width: 120px;
            min-width: 105px;
            max-width: 125px;
            word-break: break-word;
            overflow-wrap: anywhere;
            font-weight: 500;
            color: #0f172a;
        }
        .ap-progress-table th.col-datetime,
        .ap-progress-table td.col-datetime {
            min-width: 132px;
            white-space: nowrap !important;
            font-variant-numeric: tabular-nums;
            font-weight: 500;
            color: #334155;
        }
        .ap-progress-table th.col-dispatch,
        .ap-progress-table td.col-dispatch {
            min-width: 155px;
            white-space: nowrap !important;
            font-variant-numeric: tabular-nums;
            font-weight: 500;
            color: #334155;
        }
        .ap-progress-table th.col-remarks,
        .ap-progress-table td.col-remarks {
            min-width: 150px;
            max-width: 220px;
            word-break: break-word;
        }
        html body .sys-kpi-card.kpi-blue { background: linear-gradient(135deg, #eef2ff 0%, #e0e7ff 100%) !important; background-color: #eef2ff !important; }
        html body .sys-kpi-card.kpi-indigo { background: linear-gradient(135deg, #f3e8ff 0%, #e9d5ff 100%) !important; background-color: #f3e8ff !important; }
        html body .sys-kpi-card.kpi-emerald { background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%) !important; background-color: #ecfdf5 !important; }
        html body .sys-kpi-card.kpi-amber { background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%) !important; background-color: #fffbeb !important; }
    </style>
</head>
<body>
    <?php include 'header.php'; ?>
    
    <div class="container-fluid mt-4">
        <!-- Main Header Card -->
        <div class="card mb-4 ap-header border-0" style="background-color: #6c757d !important; background: #6c757d !important; color: #ffffff !important; border-radius: 12px !important;">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h4 class="mb-1 text-white" style="color: #ffffff !important;"><i class="fas fa-file-alt me-2" style="color: #ffffff !important;"></i>All AP Progress Tracking</h4>
                        <h5 class="mb-0 text-white" style="color: #ffffff !important;">Complete AP Management Dashboard</h5>
                        <p class="mb-0 small opacity-75">
                            Showing <?= count($all_ap_records) ?> AP records with <?= $total_articles ?> total articles
                        </p>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <a href="ap_progress.php?export_excel=1" class="btn btn-success btn-sm fw-semibold"><i class="fas fa-file-excel me-1"></i> Export Excel</a>
                        <button type="button" class="btn btn-info btn-sm fw-semibold text-white" data-bs-toggle="modal" data-bs-target="#importApModal"><i class="fas fa-file-import me-1"></i> Import Excel</button>
                        <span class="view-only-badge">
                            <i class="fas fa-eye me-1"></i> View Only Mode
                        </span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Statistics Cards -->
        <div class="sys-kpi-grid">
            <div class="sys-kpi-card kpi-blue">
                <div class="sys-kpi-icon">
                    <i class="fas fa-folder"></i>
                </div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">Total APs</div>
                    <div class="sys-kpi-value"><?= count($all_ap_records) ?></div>
                    <div class="sys-kpi-sub">Tracked AP projects</div>
                </div>
            </div>
            <div class="sys-kpi-card kpi-indigo">
                <div class="sys-kpi-icon">
                    <i class="fas fa-file-alt"></i>
                </div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">Total Articles</div>
                    <div class="sys-kpi-value"><?= $total_articles ?></div>
                    <div class="sys-kpi-sub">All progress items</div>
                </div>
            </div>
            <div class="sys-kpi-card kpi-emerald">
                <div class="sys-kpi-icon">
                    <i class="fas fa-check-circle"></i>
                </div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">Completed Articles</div>
                    <div class="sys-kpi-value"><?= $completed_articles ?></div>
                    <div class="sys-kpi-sub"><?= $completion_rate ?>% completion</div>
                </div>
            </div>
            <div class="sys-kpi-card kpi-amber">
                <div class="sys-kpi-icon">
                    <i class="fas fa-clock"></i>
                </div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">QC Pass Rate</div>
                    <div class="sys-kpi-value"><?= $qc_pass_rate ?>%</div>
                    <div class="sys-kpi-sub">Quality benchmark</div>
                </div>
            </div>
        </div>

        <!-- AP List Summary -->
        <div class="card mb-4">
            <!-- <div class="card-header bg-secondary text-white"> -->
                <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-list me-2"></i>AP Summary List (<?= count($all_ap_records) ?> APs)</h5>
            </div>
            <div class="card-body">
                <div class="row">
                    <?php if (empty($all_ap_records)): ?>
                        <div class="col-12 text-center py-4 text-muted">
                            <i class="fas fa-folder-open fa-3x mb-3"></i>
                            <h5>No AP records found</h5>
                            <p>No AP details have been created yet</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($all_ap_records as $ap): ?>
                            <?php
                            // Get progress records for this AP
                            $ap_progress = isset($progress_by_ap[$ap['id']]) ? $progress_by_ap[$ap['id']] : [];
                            $ap_article_count = count($ap_progress);
                            $ap_completed = 0;
                            foreach ($ap_progress as $progress) {
                                if ($progress['status'] == 'Completed') {
                                    $ap_completed++;
                                }
                            }
                            $ap_completion_rate = $ap_article_count > 0 ? round(($ap_completed / $ap_article_count) * 100, 2) : 0;
                            
                            // Determine card class based on status
                            $card_class = 'ap-summary-card';
                            if ($ap['status'] == 'Completed') {
                                $card_class = 'ap-summary-completed';
                            } elseif ($ap['status'] == 'In Progress') {
                                $card_class = 'ap-summary-progress';
                            } elseif ($ap['status'] == 'Pending') {
                                $card_class = 'ap-summary-pending';
                            }
                            ?>
                            <div class="col-md-4 mb-3">
                                <div class="card h-100 <?= $card_class ?>">
                                    <div class="card-body">
                                        <h6 class="card-title">
                                            AP #<?= $ap['id'] ?>: <?= htmlspecialchars($ap['client_name']) ?>
                                        </h6>
                                        <p class="card-text small mb-2">
                                            <i class="fas fa-newspaper me-1"></i> 
                                            Issue: <?= htmlspecialchars($ap['issue']) ?>
                                        </p>
                                        <p class="card-text small mb-2">
                                            <i class="fas fa-calendar-day me-1"></i>
                                            Due: <?= date('d-M-Y', strtotime($ap['due_date'])) ?>
                                        </p>
                                        <div class="d-flex justify-content-between align-items-center mb-2">
                                            <?php
                                                $apPriority = $ap['priority'] ?? '';
                                                $apPrioPill = 'sev-neutral';
                                                if ($apPriority === 'High') $apPrioPill = 'sev-high';
                                                elseif ($apPriority === 'Medium') $apPrioPill = 'sev-medium';
                                                elseif ($apPriority === 'Low') $apPrioPill = 'sev-low';

                                                $apStatus = $ap['status'] ?? '';
                                                $apStatusPill = 'sev-neutral';
                                                if ($apStatus === 'Completed') $apStatusPill = 'st-closed';
                                                elseif ($apStatus === 'In Progress') $apStatusPill = 'st-reviewed';
                                                elseif ($apStatus === 'Pending') $apStatusPill = 'st-pending';
                                                elseif ($apStatus === 'On Hold') $apStatusPill = 'st-long-pending';
                                            ?>
                                            <span class="ui-pill <?= $apPrioPill ?>">
                                                <?= htmlspecialchars($apPriority) ?>
                                            </span>
                                            <span class="ui-pill <?= $apStatusPill ?>">
                                                <?= htmlspecialchars($apStatus) ?>
                                            </span>
                                        </div>
                                        <div class="progress mb-2" style="height: 6px;">
                                            <div class="progress-bar bg-success" role="progressbar" 
                                                 style="width: <?= $ap_completion_rate ?>%" 
                                                 aria-valuenow="<?= $ap_completion_rate ?>" 
                                                 aria-valuemin="0" aria-valuemax="100"></div>
                                        </div>
                                        <div class="d-flex justify-content-between small text-muted">
                                            <span><?= $ap_article_count ?> articles</span>
                                            <span><?= $ap_completion_rate ?>% complete</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- All Progress Records Table -->
        <div class="card">
            <!-- <div class="card-header bg-dark text-white"> -->
                <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-tasks me-2"></i>All Article Progress Details (<?= $total_articles ?> Articles)</h5>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive" style="max-height: 600px; overflow-y: auto;">
                    <table class="table table-hover align-middle mb-0 ap-progress-table">
                        <thead class="table-light" style="position: sticky; top: 0; z-index: 1;">
                            <tr>
                                <th class="col-sno">S.No</th>
                                <th class="col-apid">AP ID</th>
                                <th class="col-client">Client</th>
                                <th class="col-article">Article</th>
                                <th>Complexity</th>
                                <th>Employee</th>
                                <th>Location</th>
                                <th class="col-datetime">Start Time</th>
                                <th class="col-datetime">End Time</th>
                                <th>TAT</th>
                                <th class="col-dispatch">Dispatch</th>
                                <th>Status</th>
                                <th>QC Status</th>
                                <th>QC By</th>
                                <th class="col-remarks">Remarks</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($progress_records)): ?>
                                <tr>
                                    <td colspan="15" class="text-center py-4 text-muted">
                                        <i class="fas fa-tasks fa-3x mb-3"></i>
                                        <h5>No progress records found</h5>
                                        <p>No article progress has been tracked yet</p>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php $counter = 1; ?>
                                <?php foreach ($progress_records as $progress): ?>
                                    <?php
                                    // Get AP details for this progress record
                                    $ap_info = null;
                                    foreach ($all_ap_records as $ap) {
                                        if ($ap['id'] == $progress['ap_id']) {
                                            $ap_info = $ap;
                                            break;
                                        }
                                    }
                                    
                                    // Format TAT
                                    $tat_hours = floor($progress['tat_minutes'] / 60);
                                    $tat_min = $progress['tat_minutes'] % 60;
                                    $tat_display = $progress['tat_minutes'] > 0 ? 
                                        sprintf("%dh %02dm", $tat_hours, $tat_min) : '-';
                                    
                                    // Format times
                                    $start_time_display = $progress['start_time'] ? 
                                        date('d-M-Y H:i', strtotime($progress['start_time'])) : '-';
                                    $end_time_display = $progress['end_time'] ? 
                                        date('d-M-Y H:i', strtotime($progress['end_time'])) : '-';
                                    
                                    // Get employee name
                                    $employee_name = '';
                                    if ($progress['employee_username'] && isset($employees[$progress['employee_username']])) {
                                        $employee_name = $employees[$progress['employee_username']];
                                    }
                                    
                                    // Check dispatch vs due date
                                    $dispatch_info = '';
                                    if ($progress['dispatch_date'] && $ap_info) {
                                        $dispatch_date = new DateTime($progress['dispatch_date']);
                                        $due_date = new DateTime($ap_info['due_date']);
                                        $interval = $due_date->diff($dispatch_date);
                                        $days_diff = $interval->days * ($interval->invert ? -1 : 1);
                                        
                                        if ($days_diff < 0) {
                                            $dispatch_info = '<span class="delta-pill delta-early ms-1">' . abs($days_diff) . 'd early</span>';
                                        } elseif ($days_diff > 0) {
                                            $dispatch_info = '<span class="delta-pill delta-late ms-1">+' . $days_diff . 'd late</span>';
                                        } else {
                                            $dispatch_info = '<span class="delta-pill delta-ontime ms-1">On time</span>';
                                        }
                                    }
                                    ?>
                                    <tr>
                                        <td class="col-sno"><?= $counter++ ?></td>
                                        <td class="col-apid">
                                            <span class="member-id-chip">
                                                <span class="member-id-dot"><i class="fas fa-hashtag"></i></span>
                                                <span class="member-id-code">AP #<?= $progress['ap_id'] ?></span>
                                            </span>
                                        </td>
                                        <td class="col-client">
                                            <?php if ($ap_info): ?>
                                                <?= htmlspecialchars($ap_info['client_name']) ?>
                                            <?php else: ?>
                                                <span class="text-muted">Unknown</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="col-article" title="<?= htmlspecialchars($progress['article_name']) ?>"><?= htmlspecialchars($progress['article_name']) ?></td>
                                        <td>
                                            <span class="complexity-badge complexity-<?= str_replace('/', '_', $progress['complexity']) ?>">
                                                <?= $progress['complexity'] ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if ($employee_name): ?>
                                                <span class="employee-badge">
                                                    <?= htmlspecialchars($employee_name) ?>
                                                </span>
                                            <?php elseif ($progress['employee_username']): ?>
                                                <span class="employee-badge">
                                                    <?= htmlspecialchars($progress['employee_username']) ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($progress['location']): ?>
                                                <span class="location-badge"><?= htmlspecialchars($progress['location']) ?></span>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="col-datetime"><?= $start_time_display ?></td>
                                        <td class="col-datetime"><?= $end_time_display ?></td>
                                        <td><span class="tat-pill"><?= $tat_display ?></span></td>
                                        <td class="col-dispatch">
                                            <?php if ($progress['dispatch_date']): ?>
                                                <?= date('d-M-Y', strtotime($progress['dispatch_date'])) ?>
                                                <?= $dispatch_info ?>
                                            <?php else: ?>
                                                -
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php
                                                $pStatus = $progress['status'] ?? '';
                                                $pStatusPill = 'sev-neutral';
                                                if ($pStatus === 'Completed') $pStatusPill = 'st-closed';
                                                elseif ($pStatus === 'In Progress') $pStatusPill = 'st-reviewed';
                                                elseif ($pStatus === 'Pending') $pStatusPill = 'st-pending';
                                                elseif ($pStatus === 'On Hold') $pStatusPill = 'st-long-pending';
                                            ?>
                                            <span class="ui-pill <?= $pStatusPill ?>">
                                                <?= htmlspecialchars($pStatus) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php
                                                $qcStatus = $progress['qc_status'] ?? '';
                                                $qcPill = 'sev-neutral';
                                                if ($qcStatus === 'Passed') $qcPill = 'st-closed';
                                                elseif ($qcStatus === 'Failed') $qcPill = 'st-long-pending';
                                                elseif ($qcStatus === 'Pending') $qcPill = 'st-pending';
                                            ?>
                                            <span class="ui-pill <?= $qcPill ?>">
                                                <?= htmlspecialchars($qcStatus ?: 'Pending') ?>
                                            </span>
                                        </td>
                                        <td class="small">
                                            <?= htmlspecialchars($progress['qc_checked_by'] ?: '-') ?>
                                        </td>
                                        <td class="col-remarks small">
                                            <div class="mb-1">
                                                <?= htmlspecialchars($progress['remarks'] ?: '-') ?>
                                            </div>
                                            <?php if ($progress['qc_remarks']): ?>
                                                <div>
                                                    <small class="text-danger">QC: <?= htmlspecialchars($progress['qc_remarks']) ?></small>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Summary Statistics -->
        <div class="row mt-4">
            <div class="col-md-12">
                <div class="card">
                    <!-- <div class="card-header bg-info text-white"> -->
                        <div class="card-header">
                        <h5 class="mb-0"><i class="fas fa-chart-bar me-2"></i>Summary Statistics</h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-3 text-center">
                                <div class="display-4 text-primary"><?= count($all_ap_records) ?></div>
                                <div class="text-muted">Total APs</div>
                            </div>
                            <div class="col-md-3 text-center">
                                <div class="display-4 text-success"><?= $total_articles ?></div>
                                <div class="text-muted">Total Articles</div>
                            </div>
                            <div class="col-md-3 text-center">
                                <div class="display-4 text-warning"><?= $completion_rate ?>%</div>
                                <div class="text-muted">Overall Completion Rate</div>
                            </div>
                            <div class="col-md-3 text-center">
                                <div class="display-4 text-danger"><?= $avg_tat ?> min</div>
                                <div class="text-muted">Average TAT</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php tapasi_render_import_modal('importApModal', 'Import AP Progress', 'ap_progress.php?sample_excel=1', ['AP ID', 'Article No', 'Title', 'Status', 'QC Status', 'TAT (Minutes)']); ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>