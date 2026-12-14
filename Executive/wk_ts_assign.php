<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
ini_set('display_errors', 1);
error_reporting(E_ALL);

require 'db.php';

$current_username = trim((string)($_SESSION['username'] ?? ''));
$current_folder = basename(__DIR__);
$is_tl_or_subtl = ($current_folder === 'Team_Lead' || $current_folder === 'SubTL');
if (isset($_SESSION['role']) && stripos((string)$_SESSION['role'], 'executive') !== false && stripos((string)$_SESSION['role'], 'subtl') === false) {
    $is_tl_or_subtl = false;
}

// Auto-create table if not already created
$mysqli->query("CREATE TABLE IF NOT EXISTS `wk_ts` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `job_id` INT(11) DEFAULT NULL,
  `qc_completed_date` DATE DEFAULT NULL,
  `pag_completed_date` DATE DEFAULT NULL,
  `received_date` DATE DEFAULT NULL,
  `issue` VARCHAR(255) DEFAULT NULL,
  `articles` VARCHAR(255) DEFAULT NULL,
  `pages` VARCHAR(50) DEFAULT '0',
  `assigned_pag` VARCHAR(100) DEFAULT NULL,
  `pag_status` VARCHAR(50) DEFAULT 'Need to Assign',
  `pag_start_time` TIME DEFAULT NULL,
  `pag_end_time` TIME DEFAULT NULL,
  `assigned_qc` VARCHAR(100) DEFAULT NULL,
  `qc_status` VARCHAR(50) DEFAULT 'Need to Assign',
  `qc_start_time` TIME DEFAULT NULL,
  `qc_end_time` TIME DEFAULT NULL,
  `due_date` DATE DEFAULT NULL,
  `r_tat` VARCHAR(50) DEFAULT NULL,
  `status1` VARCHAR(100) DEFAULT 'In Progress',
  `file_path` VARCHAR(500) DEFAULT NULL,
  `status2` VARCHAR(100) DEFAULT 'In Progress',
  `remarks` VARCHAR(255) DEFAULT NULL,
  `tat` VARCHAR(50) DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `last_updated` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

function h($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES);
}

// User Info
$current_user_id = $_SESSION['uid'] ?? 0;
$reporting_manager = '';
$current_user_name = '';
if ($current_user_id) {
    $stmt = $mysqli->prepare("SELECT employee_name, reporting_manager FROM employee_master WHERE employee_id = ?");
    if ($stmt) {
        $stmt->bind_param("i", $current_user_id);
        $stmt->execute();
        $stmt->bind_result($current_user_name, $reporting_manager);
        $stmt->fetch();
        $stmt->close();
    }
}

// Determine effective reporting manager (if user is TL/Admin without RM, use their own name)
$effective_manager = !empty($reporting_manager) ? $reporting_manager : $current_user_name;

// Fetch active TMs
$tms = [];
if ($effective_manager) {
    $tm_query = "SELECT em.employee_id, em.employee_username, em.employee_name 
                 FROM employee_master em 
                 JOIN user_role_master ur ON em.user_role_id = ur.role_id
                 WHERE (em.reporting_manager = ? OR em.reporting_manager = ?) 
                 AND em.status = 'Active' 
                 ORDER BY em.employee_name";
    $stmt = $mysqli->prepare($tm_query);
    if ($stmt) {
        $stmt->bind_param("ss", $effective_manager, $current_user_name);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($tm = $res->fetch_assoc()) {
            $tms[] = $tm;
        }
        $stmt->close();
    }
}

// AJAX: Update Status (PAG or QC)
if (isset($_POST['ajax']) && $_POST['ajax'] == 'update_status') {
    header('Content-Type: application/json');
    $id = (int)$_POST['id'];
    $stage = $_POST['stage']; // 'pag' or 'qc'
    $status = trim($_POST['status']);

    $col_status = ($stage === 'pag') ? 'pag_status' : 'qc_status';
    $col_start  = ($stage === 'pag') ? 'pag_start_time' : 'qc_start_time';
    $col_end    = ($stage === 'pag') ? 'pag_end_time' : 'qc_end_time';

    // Auto-record Start/End times on status change (manual timing boxes removed)
    if ($status === 'Completed') {
        $stmt = $mysqli->prepare("UPDATE wk_ts SET $col_status = ?, $col_start = COALESCE(NULLIF($col_start, '00:00:00'), CURTIME()), $col_end = CURTIME(), last_updated = NOW() WHERE id = ?");
    } elseif ($status === 'In Progress') {
        $stmt = $mysqli->prepare("UPDATE wk_ts SET $col_status = ?, $col_start = COALESCE(NULLIF($col_start, '00:00:00'), CURTIME()), $col_end = NULL, last_updated = NOW() WHERE id = ?");
    } else {
        $stmt = $mysqli->prepare("UPDATE wk_ts SET $col_status = ?, $col_start = NULL, $col_end = NULL, last_updated = NOW() WHERE id = ?");
    }
    $stmt->bind_param("si", $status, $id);
    if ($stmt->execute()) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => $mysqli->error]);
    }
    exit;
}

// AJAX: Inline Edit
if (isset($_POST['ajax']) && $_POST['ajax'] == 'inline_edit') {
    header('Content-Type: application/json');
    $id = (int)$_POST['id'];
    $field = $_POST['field'];
    $val = $_POST['value'];

    $allowed = [
        'qc_completed_date', 'pag_completed_date', 'received_date', 'issue', 'articles',
        'pages', 'due_date', 'r_tat', 'status1', 'file_path', 'status2', 'remarks', 'tat',
        'pag_start_time', 'pag_end_time', 'qc_start_time', 'qc_end_time'
    ];

    if (in_array($field, $allowed)) {
        $stmt = $mysqli->prepare("UPDATE wk_ts SET $field = ?, last_updated = NOW() WHERE id = ?");
        $stmt->bind_param("si", $val, $id);
        if ($stmt->execute()) {
            if ($field === 'remarks' && in_array(strtolower(trim((string)$val)), ['query', 'query sent', 'query received'], true)) {
                require_once __DIR__ . '/../query_sync_helper.php';
                $q_wk = $mysqli->query("SELECT received_date, issue, articles FROM wk_ts WHERE id = $id")->fetch_assoc();
                syncUqRemarkToQueries(
                    $mysqli,
                    'wk_ts:' . $id,
                    $val,
                    (string)($q_wk['received_date'] ?? ''),
                    'WK',
                    (string)($q_wk['issue'] ?? ''),
                    (string)($q_wk['articles'] ?? '')
                );
            }
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'message' => $mysqli->error]);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Invalid Field']);
    }
    exit;
}

// AJAX: Quick Assign TM
if (isset($_POST['ajax']) && $_POST['ajax'] == 'quick_assign') {
    header('Content-Type: application/json');
    $id = (int)$_POST['id'];
    $type = $_POST['type']; // 'pag' or 'qc'
    $assigned_to = trim($_POST['assigned_to']);

    $col_tm = ($type === 'pag') ? 'assigned_pag' : 'assigned_qc';
    $col_st = ($type === 'pag') ? 'pag_status' : 'qc_status';

    if (!$is_tl_or_subtl) {
        $chk_res = $mysqli->query("SELECT `$col_tm` FROM wk_ts WHERE id = $id")->fetch_assoc();
        $existing_assigned = trim((string)($chk_res[$col_tm] ?? ''));
        if ($existing_assigned !== '') {
            echo json_encode(['success' => false, 'message' => 'Only SubTL and Team Lead have access to reassign members.']);
            exit;
        }
        if ($assigned_to !== $current_username) {
            echo json_encode(['success' => false, 'message' => 'Only SubTL and Team Lead have access to assign to other members.']);
            exit;
        }
    }

    $stmt = $mysqli->prepare("UPDATE wk_ts SET $col_tm = ?, $col_st = COALESCE(NULLIF($col_st, ''), 'Need to Assign'), last_updated = NOW() WHERE id = ?");
    $stmt->bind_param("si", $assigned_to, $id);
    if ($stmt->execute()) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => $mysqli->error]);
    }
    exit;
}

// Add New Job Action
if (isset($_POST['action']) && $_POST['action'] === 'add_job') {
    $rec_date   = !empty($_POST['received_date']) ? $_POST['received_date'] : date('Y-m-d');
    $issue      = trim($_POST['issue'] ?? '');
    $articles   = trim($_POST['articles'] ?? '');
    $pages      = trim($_POST['pages'] ?? '0');
    $due_date   = !empty($_POST['due_date']) ? $_POST['due_date'] : null;
    $r_tat      = trim($_POST['r_tat'] ?? '');
    $file_path  = trim($_POST['file_path'] ?? '');
    $remarks    = trim($_POST['remarks'] ?? '');

    $stmt = $mysqli->prepare("INSERT INTO wk_ts (received_date, issue, articles, pages, due_date, r_tat, file_path, remarks) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("ssssssss", $rec_date, $issue, $articles, $pages, $due_date, $r_tat, $file_path, $remarks);
    $stmt->execute();
    header("Location: wk_ts_assign.php?msg=Job added successfully&type=success");
    exit;
}

// Filter query
$search = trim($_GET['search'] ?? '');
$status_filter = trim($_GET['status'] ?? '');
$pag_tm_filter = trim($_GET['pag_tm'] ?? '');
$qc_tm_filter = trim($_GET['qc_tm'] ?? '');
$sort = trim($_GET['sort'] ?? 'id');

$where = ["1=1"];
$params = [];
$types = '';

if ($search !== '') {
    $where[] = "(issue LIKE ? OR articles LIKE ? OR remarks LIKE ? OR file_path LIKE ?)";
    $st = "%$search%";
    $params[] = $st; $params[] = $st; $params[] = $st; $params[] = $st;
    $types .= 'ssss';
}

if (!empty($status_filter)) {
    $where[] = "(pag_status = ? OR qc_status = ? OR status1 = ?)";
    $params[] = $status_filter;
    $params[] = $status_filter;
    $params[] = $status_filter;
    $types .= 'sss';
}

if (!empty($pag_tm_filter)) {
    $where[] = "assigned_pag = ?";
    $params[] = $pag_tm_filter;
    $types .= 's';
}

if (!empty($qc_tm_filter)) {
    $where[] = "assigned_qc = ?";
    $params[] = $qc_tm_filter;
    $types .= 's';
}

$where_sql = implode(' AND ', $where);
$order_sql = "ORDER BY $sort DESC";

$stmt_list = $mysqli->prepare("SELECT * FROM wk_ts WHERE $where_sql $order_sql");
if (!empty($params)) {
    $stmt_list->bind_param($types, ...$params);
}
$stmt_list->execute();
$ts_result = $stmt_list->get_result();

// Stats calculation
$stats = $mysqli->query("SELECT 
    COUNT(*) as total,
    SUM(CASE WHEN pag_status = 'Need to Assign' OR qc_status = 'Need to Assign' THEN 1 ELSE 0 END) as need_assign,
    SUM(CASE WHEN pag_status = 'In Progress' OR qc_status = 'In Progress' THEN 1 ELSE 0 END) as in_progress,
    SUM(CASE WHEN assigned_pag IS NOT NULL AND assigned_pag != '' THEN 1 ELSE 0 END) as pag_assigned,
    SUM(CASE WHEN assigned_qc IS NOT NULL AND assigned_qc != '' THEN 1 ELSE 0 END) as qc_assigned
    FROM wk_ts")->fetch_assoc();

require 'header.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>WK TS Assign</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet" />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * { font-family: 'Inter', sans-serif; }
        body { background-color: #f8fafc; }
        .page-header { background: white; border-bottom: 1px solid #e2e8f0; padding: 1rem 0; margin-bottom: 1.5rem; }
        .stats-card { border-radius: 12px; padding: 1rem; display: flex; align-items: center; gap: 1rem; border: 1px solid rgba(0,0,0,0.05); }
        .stats-card.card-total { background: #e0f2fe; }
        .stats-card.card-need { background: #fef3c7; }
        .stats-card.card-progress { background: #dbeafe; }
        .stats-card.card-content { background: #dcfce7; }
        .stats-card.card-images { background: #fae8ff; }
        .stats-icon { width: 44px; height: 44px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 1.3rem; background: rgba(255,255,255,0.7); }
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
        .tm-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
            padding: 0.2rem 0.4rem;
            border-radius: 4px;
            font-size: 0.7rem;
            white-space: nowrap;
        }
        .tm-badge.in-progress { background-color: #f3e8ff; color: #7e22ce; border: 1px solid #d8b4fe; font-weight: 600; }
        .tm-badge.completed { background-color: #dcfce7; color: #15803d; border: 1px solid #86efac; font-weight: 600; }
        .editable-input { font-size: 11px; padding: 2px 4px; }
        .loading-overlay { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(255,255,255,0.7); display: none; justify-content: center; align-items: center; z-index: 9999; }
        .loading-overlay.active { display: flex; }
        html.tl-portal body .stats-card.card-total,
        html body .stats-card.card-total {
            background: linear-gradient(135deg, #eef2ff 0%, #e0e7ff 100%) !important;
            background-color: #eef2ff !important;
        }
        html.tl-portal body .stats-card.card-need,
        html body .stats-card.card-need {
            background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%) !important;
            background-color: #fffbeb !important;
        }
        html.tl-portal body .stats-card.card-progress,
        html body .stats-card.card-progress {
            background: linear-gradient(135deg, #ecfeff 0%, #cffafe 100%) !important;
            background-color: #ecfeff !important;
        }
        html.tl-portal body .stats-card.card-content,
        html body .stats-card.card-content {
            background: linear-gradient(135deg, #f5f3ff 0%, #ede9fe 100%) !important;
            background-color: #f5f3ff !important;
        }
        html.tl-portal body .stats-card.card-images,
        html body .stats-card.card-images {
            background: linear-gradient(135deg, #fdf2f8 0%, #fce7f3 100%) !important;
            background-color: #fdf2f8 !important;
        }
    </style>
<?php
require_once __DIR__ . '/../uq_assign_cell_helper.php';
renderUqAssignAssets();
?>
</head>
<body>
<div class="loading-overlay" id="loadingOverlay">
        <div class="spinner-border text-primary" role="status"></div>
    </div>

    <div class="page-header" style="background-color: #6c757d !important; background: #6c757d !important; color: #ffffff !important; border-radius: 12px !important; padding: 12px 20px !important; margin-top: 0 !important; margin-bottom: 20px !important;">
        <div class="container-fluid px-4">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h4 class="mb-0 text-white" style="font-weight: 700; color: #ffffff !important; font-size: 1.25rem !important;">
                        <i class="fas fa-tasks me-2" style="color: #ffffff !important;"></i>WK TS Assign
                    </h4>
                </div>
                <div>
                    <button class="btn btn-primary btn-sm me-2" data-bs-toggle="modal" data-bs-target="#addJobModal">
                        <i class="fas fa-plus me-1"></i> Add WK TS Job
                    </button>
                    <a href="jobs.php" class="btn btn-outline-light text-white btn-sm me-2">
                        <i class="fas fa-arrow-left me-1"></i> Back to Jobs
                    </a>
                    <span class="badge bg-primary">
                        <i class="fas fa-users me-1"></i> <?= count($tms) ?> Team Members
                    </span>
                </div>
            </div>
        </div>
    </div>

    <div class="container-fluid px-4">
        <!-- Stats Row -->
        <div class="row g-3 mb-3">
            <div class="col-md-2">
                <div class="stats-card card-total">
                    <div class="stats-icon text-primary"><i class="fas fa-list"></i></div>
                    <div><h4 class="mb-0 fw-bold"><?= $stats['total'] ?? 0 ?></h4><small class="text-muted">Total Pending</small></div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="stats-card card-need">
                    <div class="stats-icon text-warning"><i class="fas fa-hourglass-start"></i></div>
                    <div><h4 class="mb-0 fw-bold"><?= $stats['need_assign'] ?? 0 ?></h4><small class="text-muted">Need to Assign</small></div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="stats-card card-progress">
                    <div class="stats-icon text-info"><i class="fas fa-spinner"></i></div>
                    <div><h4 class="mb-0 fw-bold"><?= $stats['in_progress'] ?? 0 ?></h4><small class="text-muted">In Progress</small></div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stats-card card-content">
                    <div class="stats-icon text-success"><i class="fas fa-user-check"></i></div>
                    <div><h4 class="mb-0 fw-bold"><?= $stats['pag_assigned'] ?? 0 ?></h4><small class="text-muted">TS Assigned</small></div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stats-card card-images">
                    <div class="stats-icon text-purple" style="color: #a21caf;"><i class="fas fa-check-double"></i></div>
                    <div><h4 class="mb-0 fw-bold"><?= $stats['qc_assigned'] ?? 0 ?></h4><small class="text-muted">QC Assigned</small></div>
                </div>
            </div>
        </div>

        <!-- Filter Section -->
        <div class="bg-white p-3 rounded-3 border mb-3 shadow-sm">
            <form method="get" class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label class="form-label small fw-semibold text-muted mb-1">Search Issue / Article</label>
                    <input type="text" name="search" class="form-control form-control-sm" placeholder="Search by Issue / Article..." value="<?= h($search) ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold text-muted mb-1">Status</label>
                    <select name="status" class="form-select form-select-sm">
                        <option value="">All Status</option>
                        <option value="Need to Assign" <?= ($status_filter === 'Need to Assign') ? 'selected' : '' ?>>Need to Assign</option>
                        <option value="In Progress" <?= ($status_filter === 'In Progress') ? 'selected' : '' ?>>In Progress</option>
                        <option value="Completed" <?= ($status_filter === 'Completed') ? 'selected' : '' ?>>Completed</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold text-muted mb-1">TS TM</label>
                    <select name="pag_tm" class="form-select form-select-sm">
                        <option value="">All</option>
                        <?php foreach ($tms as $tm): ?>
                            <option value="<?= h($tm['employee_username']) ?>" <?= ($pag_tm_filter === $tm['employee_username']) ? 'selected' : '' ?>>
                                <?= h($tm['employee_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold text-muted mb-1">QC TM</label>
                    <select name="qc_tm" class="form-select form-select-sm">
                        <option value="">All</option>
                        <?php foreach ($tms as $tm): ?>
                            <option value="<?= h($tm['employee_username']) ?>" <?= ($qc_tm_filter === $tm['employee_username']) ? 'selected' : '' ?>>
                                <?= h($tm['employee_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold text-muted mb-1">Sort By</label>
                    <select name="sort" class="form-select form-select-sm">
                        <option value="id" <?= ($sort === 'id') ? 'selected' : '' ?>>Created Date</option>
                        <option value="due_date" <?= ($sort === 'due_date') ? 'selected' : '' ?>>Due Date</option>
                        <option value="issue" <?= ($sort === 'issue') ? 'selected' : '' ?>>Issue</option>
                    </select>
                </div>
                <div class="col-12 mt-2">
                    <button type="submit" class="btn btn-primary btn-sm">
                        <i class="fas fa-filter me-1"></i> Apply Filters
                    </button>
                    <a href="wk_ts_assign.php" class="btn btn-outline-secondary btn-sm">
                        <i class="fas fa-undo me-1"></i> Reset
                    </a>
                </div>
            </form>
        </div>

        <!-- Main Format Table (Exact Format from Image 3) -->
        <div class="bg-white rounded-3 border overflow-hidden shadow-sm">
            <div class="table-responsive">
                <table class="table table-hover table-bordered mb-0 table-sticky-assign" style="min-width: 1950px; border-collapse: separate; border-spacing: 0;">
                    <thead>
                        <tr>
                            <th>QC Comp. Date</th>
                            <th>TS Comp. Date</th>
                            <th>Rec. Date</th>
                            <th>Issue</th>
                            <th class="col-article" style="width: 135px; min-width: 135px; max-width: 135px;">Articles</th>
                            <th>Pages</th>
                            <th style="min-width: 170px;">TS</th>
                            <th style="min-width: 170px;">QC</th>
                            <th>Due Date</th>
                            <th>R-TAT</th>
                            <th>STATUS</th>
                            <th>Path</th>
                            <th>Status</th>
                            <th>Remarks</th>
                            <th>TAT</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($ts_result && $ts_result->num_rows > 0): ?>
                            <?php while ($row = $ts_result->fetch_assoc()): ?>
                                <tr id="row-<?= $row['id'] ?>">
                                    <!-- 1. QC Completed Date (Editable) -->
                                    <td>
                                        <input type="date" class="form-control form-control-sm editable-input" 
                                               value="<?= h($row['qc_completed_date'] ?? '') ?>" 
                                               onchange="updateField(<?= $row['id'] ?>, 'qc_completed_date', this.value)">
                                    </td>

                                    <!-- 2. PAG Completed Date (Editable) -->
                                    <td>
                                        <input type="date" class="form-control form-control-sm editable-input" 
                                               value="<?= h($row['pag_completed_date'] ?? '') ?>" 
                                               onchange="updateField(<?= $row['id'] ?>, 'pag_completed_date', this.value)">
                                    </td>

                                    <!-- 3. Recevied Date (Editable) -->
                                    <td>
                                        <input type="date" class="form-control form-control-sm editable-input" 
                                               value="<?= h($row['received_date'] ?? '') ?>" 
                                               onchange="updateField(<?= $row['id'] ?>, 'received_date', this.value)">
                                    </td>

                                    <!-- 4. Issue (Editable) -->
                                    <td>
                                        <input type="text" class="form-control form-control-sm editable-input" style="width: 130px;"
                                               value="<?= h($row['issue'] ?? '') ?>" 
                                               onchange="updateField(<?= $row['id'] ?>, 'issue', this.value)">
                                    </td>

                                    <!-- 5. Articles (Editable) -->
                                    <td>
                                        <input type="text" class="form-control form-control-sm editable-input" style="width: 130px;"
                                               value="<?= h($row['articles'] ?? '') ?>" 
                                               onchange="updateField(<?= $row['id'] ?>, 'articles', this.value)">
                                    </td>

                                    <!-- 6. Pages (Editable) -->
                                    <td>
                                        <input type="number" class="form-control form-control-sm editable-input text-center fw-bold" style="width: 70px;"
                                               value="<?= h($row['pages'] ?? '0') ?>" 
                                               onchange="updateField(<?= $row['id'] ?>, 'pages', this.value)">
                                    </td>

                                    <!-- 7. PAG (AS per CE Assignment) -->
                                    <?php 
                                        $pag_tm = trim($row['assigned_pag'] ?? '');
                                        $pag_st = $row['pag_status'] ?? 'Need to Assign';
                                        $pag_state_cls = getUqAssignCellStateClass($pag_tm, $pag_st);
                                    ?>
                                    <td class="assignment-cell uq-assign-cell <?= $pag_state_cls ?>" data-stage="pag" data-id="<?= $row['id'] ?>">
                                        <?= renderUqAssignCellInner([
                                            'assigned_user'    => $pag_tm,
                                            'status'           => $pag_st,
                                            'is_tl_or_subtl'   => $is_tl_or_subtl,
                                            'current_username' => $current_username,
                                            'tms'              => $tms,
                                            'select_class'     => 'assign-select pag-select-' . $row['id'],
                                            'assign_onchange'  => "assignTM(" . $row['id'] . ", 'pag', this.value, this)",
                                            'ip_onchange'      => "uqWkTsToggleStatus(this, " . $row['id'] . ", 'pag', 'In Progress')",
                                            'done_onchange'    => "uqWkTsToggleStatus(this, " . $row['id'] . ", 'pag', 'Completed')",
                                            'placeholder'      => 'Select TS TM',
                                        ]) ?>
                                    </td>

                                    <!-- 8. QC (AS per CE Assignment) -->
                                    <?php 
                                        $qc_tm = trim($row['assigned_qc'] ?? '');
                                        $qc_st = $row['qc_status'] ?? 'Need to Assign';
                                        $qc_state_cls = getUqAssignCellStateClass($qc_tm, $qc_st);
                                    ?>
                                    <td class="assignment-cell uq-assign-cell <?= $qc_state_cls ?>" data-stage="qc" data-id="<?= $row['id'] ?>">
                                        <?= renderUqAssignCellInner([
                                            'assigned_user'    => $qc_tm,
                                            'status'           => $qc_st,
                                            'is_tl_or_subtl'   => $is_tl_or_subtl,
                                            'current_username' => $current_username,
                                            'tms'              => $tms,
                                            'select_class'     => 'assign-select qc-select-' . $row['id'],
                                            'assign_onchange'  => "assignTM(" . $row['id'] . ", 'qc', this.value, this)",
                                            'ip_onchange'      => "uqWkTsToggleStatus(this, " . $row['id'] . ", 'qc', 'In Progress')",
                                            'done_onchange'    => "uqWkTsToggleStatus(this, " . $row['id'] . ", 'qc', 'Completed')",
                                            'placeholder'      => 'Select QC TM',
                                        ]) ?>
                                    </td>

                                    <!-- 9. Due Date (Editable) -->
                                    <td>
                                        <input type="date" class="form-control form-control-sm editable-input" 
                                               value="<?= h($row['due_date'] ?? '') ?>" 
                                               onchange="updateField(<?= $row['id'] ?>, 'due_date', this.value)">
                                    </td>

                                    <!-- 10. R-TAT (Editable) -->
                                    <td>
                                        <input type="text" class="form-control form-control-sm editable-input text-center" style="width: 70px;"
                                               value="<?= h($row['r_tat'] ?? '') ?>" 
                                               onchange="updateField(<?= $row['id'] ?>, 'r_tat', this.value)">
                                    </td>

                                    <!-- 11. STATUS (Editable Dropdown) -->
                                    <td>
                                        <select class="form-select form-select-sm editable-input" style="width: 105px;"
                                                onchange="updateField(<?= $row['id'] ?>, 'status1', this.value)">
                                            <option value="In Progress" <?= ($row['status1'] ?? '') === 'In Progress' ? 'selected' : '' ?>>In Progress</option>
                                            <option value="Completed" <?= ($row['status1'] ?? '') === 'Completed' ? 'selected' : '' ?>>Completed</option>
                                            <option value="Hold" <?= ($row['status1'] ?? '') === 'Hold' ? 'selected' : '' ?>>Hold</option>
                                        </select>
                                    </td>

                                    <!-- 12. Path (Editable) -->
                                    <td>
                                        <input type="text" class="form-control form-control-sm editable-input" style="width: 150px;"
                                               value="<?= h($row['file_path'] ?? '') ?>" 
                                               placeholder="Folder/File Path"
                                               onchange="updateField(<?= $row['id'] ?>, 'file_path', this.value)">
                                    </td>

                                    <!-- 13. Status (Editable) -->
                                    <td>
                                        <input type="text" class="form-control form-control-sm editable-input" style="width: 90px;"
                                               value="<?= h($row['status2'] ?? 'In Progress') ?>" 
                                               onchange="updateField(<?= $row['id'] ?>, 'status2', this.value)">
                                    </td>

                                    <!-- 14. Remarks (Editable Dropdown) -->
                                    <td>
                                        <select class="form-select form-select-sm editable-input" style="width: 110px;"
                                                onchange="updateField(<?= $row['id'] ?>, 'remarks', this.value)">
                                            <option value="">Select</option>
                                            <?php 
                                            $opts = ['Hold', 'Query', 'Query Sent', 'Query Received', 'Urgent', 'Send Today', 'Client priority', 'Before 11 AM', 'Before 1 PM', 'Before 5 PM', 'Completed'];
                                            foreach($opts as $o) {
                                                $sel = (($row['remarks'] ?? '') === $o) ? 'selected' : '';
                                                echo "<option value=\"".h($o)."\" $sel>".h($o)."</option>";
                                            }
                                            ?>
                                        </select>
                                    </td>

                                    <!-- 15. TAT (Editable) -->
                                    <td>
                                        <input type="text" class="form-control form-control-sm editable-input text-center" style="width: 70px;"
                                               value="<?= h($row['tat'] ?? '') ?>" 
                                               onchange="updateField(<?= $row['id'] ?>, 'tat', this.value)">
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="15" class="text-center py-4 text-muted">
                                    <i class="fas fa-folder-open fa-2x mb-2 d-block"></i>
                                    No WK TS entries found. Click "Add WK TS Job" to insert one.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Modal to Add New WK TS Job Entry -->
    <div class="modal fade" id="addJobModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form method="post" action="wk_ts_assign.php">
                    <input type="hidden" name="action" value="add_job">
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold" style="color: #1e293b;">
                            <i class="fas fa-plus-circle text-primary me-2"></i>Add New WK TS Job Entry
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Received Date</label>
                            <input type="date" name="received_date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Due Date</label>
                            <input type="date" name="due_date" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Issue <span class="text-danger">*</span></label>
                            <input type="text" name="issue" class="form-control form-control-sm" placeholder="Enter Issue Name" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Articles <span class="text-danger">*</span></label>
                            <input type="text" name="articles" class="form-control form-control-sm" placeholder="Enter Article Name" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Pages</label>
                            <input type="number" name="pages" class="form-control form-control-sm" value="0">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">R-TAT</label>
                            <input type="text" name="r_tat" class="form-control form-control-sm" placeholder="e.g. 1 Day">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Remarks</label>
                            <select name="remarks" class="form-select form-select-sm">
                                <option value="">Select Remarks</option>
                                <option value="Hold">Hold</option>
                                <option value="Query Sent">Query Sent</option>
                                <option value="Urgent">Urgent</option>
                                <option value="Send Today">Send Today</option>
                                <option value="Client priority">Client priority</option>
                                <option value="Before 11 AM">Before 11 AM</option>
                                <option value="Before 1 PM">Before 1 PM</option>
                                <option value="Before 5 PM">Before 5 PM</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Folder / File Path</label>
                            <input type="text" name="file_path" class="form-control form-control-sm" placeholder="Enter server or folder path">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary btn-sm px-3">
                            <i class="fas fa-save me-1"></i> Save Job
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        function showLoading() { document.getElementById('loadingOverlay').classList.add('active'); }
        function hideLoading() { document.getElementById('loadingOverlay').classList.remove('active'); }

        // Field update via AJAX
        function updateField(id, field, value) {
            showLoading();
            fetch('wk_ts_assign.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `ajax=inline_edit&id=${id}&field=${encodeURIComponent(field)}&value=${encodeURIComponent(value)}`
            })
            .then(res => res.json())
            .then(data => {
                hideLoading();
                if (!data.success) {
                    alert('Error updating: ' + (data.message || ''));
                }
            })
            .catch(() => { hideLoading(); });
        }

        function uqWkTsToggleStatus(chk, id, stage, targetStatus) {
            const cell = chk.closest('td.uq-assign-cell');
            const prevState = uqGetCellPrevState(cell);
            let newStatus = targetStatus;
            if (targetStatus === 'In Progress') {
                newStatus = chk.checked ? 'In Progress' : 'Need to Assign';
            } else if (targetStatus === 'Completed') {
                newStatus = chk.checked ? 'Completed' : 'In Progress';
            }

            uqSyncCheckboxesFromState(cell, newStatus);
            const ipChk = cell ? cell.querySelector('.uq-chk-ip') : null;
            const doneChk = cell ? cell.querySelector('.uq-chk-done') : null;
            if (ipChk) ipChk.disabled = true;
            if (doneChk) doneChk.disabled = true;

            fetch('wk_ts_assign.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `ajax=update_status&id=${id}&stage=${encodeURIComponent(stage)}&status=${encodeURIComponent(newStatus)}`
            })
            .then(res => res.json())
            .then(data => {
                if (ipChk) ipChk.disabled = false;
                if (doneChk) doneChk.disabled = false;
                if (data.success) {
                    if (typeof showNotification === 'function') showNotification('success', 'Status updated successfully!');
                } else {
                    uqSyncCheckboxesFromState(cell, prevState);
                    if (typeof showNotification === 'function') showNotification('danger', data.message || 'Error updating status');
                }
            }).catch(() => {
                if (ipChk) ipChk.disabled = false;
                if (doneChk) doneChk.disabled = false;
                uqSyncCheckboxesFromState(cell, prevState);
            });
        }

        // TM Assignment via AJAX
        function assignTM(id, type, assignedTo, selectElement = null) {
            if (!assignedTo) return;
            const isTlOrSubtl = <?= $is_tl_or_subtl ? 'true' : 'false' ?>;
            showLoading();
            fetch('wk_ts_assign.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `ajax=quick_assign&id=${id}&type=${type}&assigned_to=${encodeURIComponent(assignedTo)}`
            })
            .then(res => res.json())
            .then(data => {
                hideLoading();
                if (data.success) {
                    if (selectElement) {
                        const cell = selectElement.closest('td.uq-assign-cell');
                        const selectedOpt = selectElement.options[selectElement.selectedIndex];
                        const tmName = selectedOpt ? (selectedOpt.textContent || assignedTo).trim() : assignedTo;
                        if (cell) {
                            const currSt = uqGetCellPrevState(cell);
                            const nextSt = (currSt === 'Need to Assign') ? 'Assigned' : currSt;
                            uqOnMemberAssigned(
                                cell,
                                assignedTo,
                                tmName,
                                isTlOrSubtl,
                                nextSt,
                                `uqWkTsToggleStatus(this, ${id}, '${type}', 'In Progress')`,
                                `uqWkTsToggleStatus(this, ${id}, '${type}', 'Completed')`
                            );
                        }
                    } else {
                        location.reload();
                    }
                } else {
                    if (typeof showNotification === 'function') showNotification('danger', data.message || 'Assignment failed');
                    else alert('Error: ' + data.message);
                }
            })
            .catch(() => { hideLoading(); });
        }

        // Stage Status Update (PAG / QC)
        function updateStageStatus(id, stage, status) {
            showLoading();
            fetch('wk_ts_assign.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `ajax=update_status&id=${id}&stage=${stage}&status=${encodeURIComponent(status)}`
            })
            .then(res => res.json())
            .then(data => {
                hideLoading();
                if (data.success) {
                    location.reload();
                } else {
                    showNotification('danger', data.message || 'Error updating status'); if (typeof revertLastChangedStatusSelect === 'function') revertLastChangedStatusSelect();
                }
            })
            .catch(() => { hideLoading(); });
        }
    </script>
<!-- Toast Notification Helper -->
<div id="notificationContainer" style="position: fixed; top: 20px; right: 20px; z-index: 9999; max-width: 95vw;"></div>
<script>
if (typeof window.showNotification !== 'function') {
    window.showNotification = function(type, message) {
        var container = document.getElementById('notificationContainer');
        if (!container) return;
        var n = document.createElement('div');
        n.className = 'alert alert-' + type + ' alert-dismissible fade show shadow-sm mb-2 py-2 px-3 pe-5'; n.style.whiteSpace = 'nowrap';
        n.setAttribute('role', 'alert');
        n.innerHTML = '<div class="d-flex align-items-center"><i class="fas ' + (type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle') + ' me-2"></i><div>' + message + '</div><button type="button" class="btn-close ms-3" data-bs-dismiss="alert" aria-label="Close"></button></div>';
        container.appendChild(n);
        setTimeout(function() { if (n.parentNode) n.remove(); }, 5000);
    };
}
(function() {
    window.__lastStatusSelect = null;
    document.addEventListener('focusin', function(e) {
        var el = e.target;
        if (el && el.tagName === 'SELECT') {
            el.dataset.prevVal = el.value;
        }
    });
    document.addEventListener('mousedown', function(e) {
        var el = e.target;
        if (el && el.tagName === 'SELECT') {
            el.dataset.prevVal = el.value;
        }
    });
    document.addEventListener('change', function(e) {
        var el = e.target;
        if (el && el.tagName === 'SELECT') {
            var isStat = Array.prototype.some.call(el.options, function(o) { return o.value === 'Completed'; });
            if (isStat) {
                window.__lastStatusSelect = el;
            }
        }
    }, true);
    window.revertLastChangedStatusSelect = function() {
        var el = window.__lastStatusSelect;
        if (el && el.dataset.prevVal !== undefined) {
            el.value = el.dataset.prevVal;
            if (typeof window.syncAssignStatusColorsGlobal === 'function') {
                window.syncAssignStatusColorsGlobal();
            }
        }
    };
})();
</script>
<!-- Assign TM UI Enhancement: Hide ID/Name badge & color In Progress (Orange) / Completed (Green) -->
<style>
    html body .table-sticky-assign .tm-badge,
    html body .table-sticky-assign .tm-badge ~ small,
    html body .table-sticky-assign td.assignment-cell > small,
    html body .table-sticky-assign td.assignment-cell small.text-muted,
    html body .table-sticky-assign .le-badge,
    html body .table-sticky-assign .le-badge ~ small,
    html body .table-sticky-assign .member-info-container,
    html body table .tm-badge,
    html body table .tm-badge ~ small,
    html body table td.assignment-cell > small,
    html body table td.assignment-cell small.text-muted,
    html body table .le-badge,
    html body table .le-badge ~ small,
    html body table .member-info-container {
        display: none !important;
    }
    html body table tbody td select.status-select-inprogress {
        background-color: #fd7e14 !important;
        color: #ffffff !important;
        border-color: #e8590c !important;
        font-weight: 600 !important;
    }
    html body table tbody td select.status-select-completed {
        background-color: #198754 !important;
        color: #ffffff !important;
        border-color: #146c43 !important;
        font-weight: 600 !important;
    }
    html body table tbody td select.status-select-inprogress option,
    html body table tbody td select.status-select-completed option {
        background-color: #ffffff !important;
        color: #212529 !important;
        font-weight: 500 !important;
    }
</style>
<script>
(function() {
    function styleClientColumnBlue() {
        document.querySelectorAll('table').forEach(function(tbl) {
            var ths = tbl.querySelectorAll('thead tr th');
            var clientIdx = -1;
            ths.forEach(function(th, idx) {
                var txt = (th.textContent || '').trim().toUpperCase();
                if (txt === 'CLIENT' || txt === 'CLIENT NAME') {
                    clientIdx = idx;
                }
            });
            if (clientIdx < 0) return;
            tbl.querySelectorAll('tbody tr').forEach(function(tr) {
                var td = tr.children[clientIdx];
                if (!td) return;
                td.style.setProperty('color', '#0d6efd', 'important');
                td.style.setProperty('font-weight', '600', 'important');
                td.querySelectorAll('span, div, strong, a, small').forEach(function(el) {
                    el.style.setProperty('color', '#0d6efd', 'important');
                    el.style.setProperty('font-weight', '600', 'important');
                });
            });
        });
    }
    function isStatusSelect(sel) {
        return Array.prototype.some.call(sel.options, function(opt) {
            return opt.value === 'In Progress' || opt.value === 'Completed';
        });
    }
    function syncAssignStatusColors() {
        styleClientColumnBlue();
        document.querySelectorAll('table tbody select').forEach(function(sel) {
            if (!isStatusSelect(sel)) return;
            var td = sel.closest('td');
            if (td) {
                td.querySelectorAll('.tm-badge, .le-badge, .member-info-container, small').forEach(function(el) {
                    el.style.setProperty('display', 'none', 'important');
                });
            }
            sel.classList.remove('status-select-inprogress', 'status-select-completed');
            if (sel.value === 'In Progress') {
                sel.classList.add('status-select-inprogress');
                sel.style.setProperty('background-color', '#fd7e14', 'important');
                sel.style.setProperty('color', '#ffffff', 'important');
                sel.style.setProperty('border-color', '#e8590c', 'important');
            } else if (sel.value === 'Completed') {
                sel.classList.add('status-select-completed');
                sel.style.setProperty('background-color', '#198754', 'important');
                sel.style.setProperty('color', '#ffffff', 'important');
                sel.style.setProperty('border-color', '#146c43', 'important');
            } else {
                sel.style.setProperty('background-color', '#f9f9f9', 'important');
                sel.style.setProperty('color', '#212529', 'important');
                sel.style.setProperty('border-color', '#ccc', 'important');
            }
        });
    }
    window.syncAssignStatusColorsGlobal = syncAssignStatusColors;
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', syncAssignStatusColors);
    } else {
        syncAssignStatusColors();
    }
    document.addEventListener('DOMContentLoaded', function() {
        syncAssignStatusColors();
        var observer = new MutationObserver(function() {
            syncAssignStatusColors();
        });
        observer.observe(document.body, {
            childList: true,
            subtree: true,
            attributes: true,
            attributeFilter: ['data-prev', 'data-previous', 'disabled']
        });
    });
    document.addEventListener('change', function(e) {
        var target = e.target;
        if (target && target.tagName === 'SELECT' && !isStatusSelect(target) && target.value) {
            var td = target.closest('td');
            if (td) {
                td.querySelectorAll('select').forEach(function(s) {
                    if (isStatusSelect(s) && s.value === 'Need to Assign') {
                        s.value = 'In Progress';
                    }
                });
            }
        }
        syncAssignStatusColors();
        setTimeout(syncAssignStatusColors, 250);
        setTimeout(syncAssignStatusColors, 750);
    });
})();
</script>
</body>
</html>