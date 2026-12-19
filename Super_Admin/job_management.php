<?php
// Add these helper functions at the top
function formatDateTime($datetime, $format = 'd-m-Y H:i') {
    if (empty($datetime) || 
        $datetime == '0000-00-00 00:00:00' || 
        $datetime == '0000-00-00' ||
        $datetime == '30-11--0001 00:00' ||
        $datetime == '30-11--0001') {
        return '—';
    }
    
    $dateObj = DateTime::createFromFormat('Y-m-d H:i:s', $datetime);
    if (!$dateObj) {
        $dateObj = DateTime::createFromFormat('Y-m-d', $datetime);
    }
    
    return $dateObj ? $dateObj->format($format) : '—';
}

function formatDateOnly($date, $format = 'd-m-Y') {
    if (empty($date) || 
        $date == '0000-00-00' || 
        $date == '0000-00-00 00:00:00' ||
        $date == '30-11--0001 00:00' ||
        $date == '30-11--0001') {
        return '—';
    }
    
    $dateObj = DateTime::createFromFormat('Y-m-d', $date);
    if (!$dateObj) {
        $dateObj = DateTime::createFromFormat('Y-m-d H:i:s', $date);
    }
    
    return $dateObj ? $dateObj->format($format) : '—';
}

require 'db.php';
require_once __DIR__ . '/../includes/master_excel_helper.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES); }

$current_user = $_SESSION['username'] ?? '';
$uid = $_SESSION['uid'] ?? '';
if (!$current_user) {
    echo "<div class='alert alert-danger'>Session expired. Please log in again.</div>";
    exit;
}

if (isset($_GET['export_excel'])) {
    $rows = [];
    $res = $mysqli->query("
        SELECT j.job_id, j.job_date, cm.client_name, jm.job_name AS process_name, j.article, j.pages, j.assigned_to, j.due_date
        FROM jobs j
        LEFT JOIN client_master cm ON j.client_id = cm.client_id
        LEFT JOIN job_master jm ON j.process_id = jm.job_id
        ORDER BY j.job_date DESC, j.job_id DESC
    ");
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $rows[] = [$r['job_id'], formatDateOnly($r['job_date']), $r['client_name'] ?? '', $r['process_name'] ?? '', $r['article'] ?? '', $r['pages'] ?? '', $r['assigned_to'] ?? '', formatDateOnly($r['due_date'])];
        }
    }
    tapasi_output_excel_xls('team_wise_jobs_' . date('Ymd') . '.xls', ['Job ID', 'Job Date', 'Client', 'Process', 'Article', 'Pages', 'Assigned To', 'Due Date'], $rows);
}

if (isset($_GET['sample_excel'])) {
    tapasi_output_csv('team_wise_jobs_sample.csv', ['Job Date (YYYY-MM-DD)', 'Client Name', 'Process Name', 'Article', 'Pages', 'Assigned To', 'Due Date (YYYY-MM-DD)'], [[date('Y-m-d'), 'Sample Client', 'XML', 'ART-001', '12', 'M. Selvarani', date('Y-m-d', strtotime('+3 days'))]]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'import_excel') {
    if (empty($_FILES['excel_file']['tmp_name'])) {
        header("Location: job_management.php?msg=" . urlencode('Please select an Excel/CSV file.') . "&type=danger");
        exit;
    }
    $parsed = tapasi_parse_spreadsheet($_FILES['excel_file']['tmp_name'], $_FILES['excel_file']['name'] ?? '');
    if (!$parsed['ok']) {
        header("Location: job_management.php?msg=" . urlencode($parsed['error']) . "&type=danger");
        exit;
    }
    $cMap = [];
    $cres = $mysqli->query("SELECT client_id, client_name FROM client_master");
    if ($cres) { while ($cr = $cres->fetch_assoc()) $cMap[strtolower(trim($cr['client_name']))] = (int)$cr['client_id']; }
    $pMap = [];
    $pres = $mysqli->query("SELECT job_id, job_name FROM job_master");
    if ($pres) { while ($pr = $pres->fetch_assoc()) $pMap[strtolower(trim($pr['job_name']))] = (int)$pr['job_id']; }

    $added = 0; $skipped = 0;
    foreach ($parsed['rows'] as $idx => $r) {
        if ($idx === 0) continue;
        $jdate = trim((string)($r[0] ?? '')) ?: date('Y-m-d');
        $cname = strtolower(trim((string)($r[1] ?? '')));
        $pname = strtolower(trim((string)($r[2] ?? '')));
        $art   = trim((string)($r[3] ?? ''));
        $pages = (int)($r[4] ?? 0);
        $ass   = trim((string)($r[5] ?? ''));
        $ddate = trim((string)($r[6] ?? '')) ?: $jdate;
        $cid   = $cMap[$cname] ?? 0;
        $pid   = $pMap[$pname] ?? 0;
        if ($cid <= 0 || $pid <= 0 || $art === '') { $skipped++; continue; }
        $ins = $mysqli->prepare("INSERT INTO jobs (job_date, client_id, process_id, article, pages, assigned_to, due_date) VALUES (?, ?, ?, ?, ?, ?, ?)");
        if ($ins) {
            $ins->bind_param("siisiss", $jdate, $cid, $pid, $art, $pages, $ass, $ddate);
            if ($ins->execute()) $added++; else $skipped++;
            $ins->close();
        } else {
            $skipped++;
        }
    }
    header("Location: job_management.php?msg=" . urlencode("Import completed: $added added, $skipped skipped.") . "&type=" . ($added > 0 ? 'success' : 'warning'));
    exit;
}

// Get all Team Leaders (user_role_id = 3)
$team_leaders = [];
$tl_query = "SELECT em.employee_id, em.employee_username, em.employee_name 
             FROM employee_master em 
             WHERE em.user_role_id = 3 
             AND em.status = 'Active'
             ORDER BY em.employee_name";
$tl_result = $mysqli->query($tl_query);
if ($tl_result) {
    while ($tl = $tl_result->fetch_assoc()) {
        $team_leaders[] = $tl;
    }
}

// Filters
$q = trim($_GET['q'] ?? '');
$filter_client = trim($_GET['client'] ?? '');
$filter_process = trim($_GET['process'] ?? '');
$from_date = $_GET['from_date'] ?? '';
$to_date = $_GET['to_date'] ?? '';
$selected_tl = trim($_GET['selected_tl'] ?? ''); // New: Selected Team Leader
$sort = $_GET['sort'] ?? 'j.job_date';
$dir  = $_GET['dir'] ?? 'DESC';
$dir  = strtoupper($dir)==='ASC' ? 'ASC' : 'DESC';

$valid_sorts = ['job_id','j.job_date','client_name','journal_issue','process','qc.dispatch_date'];
if (!in_array($sort, $valid_sorts)) $sort = 'j.job_date';

// Process stage mapping
$processStageMap = [
    'CE' => ['CE', 'LE'],
    'PAG' => ['PAG', 'QC'],
    'CE+PAG' => ['CE', 'LE', 'PAG', 'QC'],
    'CE+PAG+XML' => ['CE', 'LE', 'PAG', 'QC', 'XML'],
    'CE+XML' => ['CE', 'LE', 'XML'],
    'PAG+XML' => ['PAG', 'QC', 'XML'],
    'XML' => ['XML'],
];

// WHERE conditions
$where = [];
$params = [];
$types  = '';

// 1. Team Leader filter (if selected)
if (!empty($selected_tl)) {
    $where[] = "j.assigned_to = ?";
    $params[] = $selected_tl;
    $types .= 's';
}

// 2. Fetch employee processes (based on logged in user)
$emp_sql = "
    SELECT e.process, e.process1, pm.process_name
    FROM employee_master e
    LEFT JOIN process_master pm ON pm.process_id IN (e.process, e.process1)
    WHERE e.employee_username = ?
";
$stmt = $mysqli->prepare($emp_sql);
$stmt->bind_param("s", $current_user);
$stmt->execute();
$res = $stmt->get_result();

$allowed_process_ids = [];

while ($row = $res->fetch_assoc()) {
    $pname = strtoupper($row['process_name']);

    if (strpos($pname, 'CE') !== false) {
        $allowed_process_ids = array_merge($allowed_process_ids, [1,4,5,37]);
    }
    if (strpos($pname, 'PAG') !== false) {
        $allowed_process_ids = array_merge($allowed_process_ids, [2,4,5]);
    }
    if (strpos($pname, 'XML') !== false) {
        $allowed_process_ids = array_merge($allowed_process_ids, [3,5,37]);
    }
}

// 3. Remove duplicates and apply process filter
$allowed_process_ids = array_unique($allowed_process_ids);
if (!empty($allowed_process_ids)) {
    // Sanitize to ensure only integers are passed in the IN clause
    $clean_ids = array_map('intval', $allowed_process_ids);
    $where[] = "j.process_id IN (" . implode(',', $clean_ids) . ")";
}

// 4. Search query filter
if ($q) {
    $where[] = "(c.client_name LIKE ? OR j.journal_issue LIKE ? OR j.article LIKE ?)";
    $params = array_merge($params, ["%$q%", "%$q%", "%$q%"]);
    $types .= "sss";
}

// 5. Client filter
if ($filter_client) {
    $where[] = "c.client_name LIKE ?";
    $params[] = "%$filter_client%";
    $types .= "s";
}

// 6. Process filter
if ($filter_process) {
    $where[] = "jm.job_name = ?";
    $params[] = $filter_process;
    $types .= "s";
}

// 7. Date range filters
if ($from_date) {
    $where[] = "j.job_date >= ?";
    $params[] = $from_date;
    $types .= "s";
}
if ($to_date) {
    $where[] = "j.job_date <= ?";
    $params[] = $to_date;
    $types .= "s";
}

// Build WHERE SQL
$where_sql = !empty($where) ? "WHERE " . implode(" AND ", $where) : "";

// Main query - updated to include dispatch_date from jobs and data from job_uploads
$sql = "SELECT 
    j.job_id, j.job_date, c.client_name, j.journal_issue, j.article,
    jm.job_name AS process, j.dispatch_date, j.file_path as jfile_path, j.assigned_to,
    ce.eq as ce_eq, ce.ref as ce_ref, ce.images as ce_images, ce.tables_count as ce_tables,
    ce.ce_date, ce.done_by AS ce_done_by, ce.status AS ce_status,
    le.le_date, le.done_by AS le_done_by, le.status AS le_status,
    pag.pag_date, pag.done_by AS pag_done_by, pag.status AS pag_status,
    qc.qc_date, qc.done_by AS qc_done_by, qc.status AS qc_status,
    pag.pages, pag.images, pag.tables_count, j.due_date, qc.rtat, qc.atat,
    
    -- From job_uploads table
    ju.upload_date, ju.upload_by, ju.file_path 

FROM jobs j
JOIN client_master c ON j.client_id=c.client_id
JOIN job_master jm ON j.process_id=jm.job_id

LEFT JOIN ce  ON ce.job_id=j.job_id
LEFT JOIN le  ON le.job_id=j.job_id
LEFT JOIN pag ON pag.job_id=j.job_id
LEFT JOIN qc  ON qc.job_id=j.job_id

-- Join with job_uploads table to get upload information
LEFT JOIN (
    SELECT job_id, upload_date, upload_by, file_path
    FROM job_uploads 
    WHERE id IN (
        SELECT MAX(id) FROM job_uploads GROUP BY job_id
    )
) ju ON ju.job_id = j.job_id

$where_sql
ORDER BY $sort $dir";

$stmt = $mysqli->prepare($sql);
if (!$stmt) die("Prepare failed: ".$mysqli->error);
if ($params) $stmt->bind_param($types, ...$params);
$stmt->execute();
$results = $stmt->get_result();

// Calculate final status counts for dashboard
$status_counts = [
    'Need to Assign' => 0,
    'In Progress' => 0,
    'Completed' => 0,
    'Total' => 0
];

$all_jobs = [];
if ($results->num_rows > 0) {
    $results->data_seek(0); // Reset pointer
    while($row = $results->fetch_assoc()) {
        $process_name = $row['process'];
        $normalized_process = strtoupper(str_replace(' ', '', $process_name));
        $required_stages = $processStageMap[$normalized_process] ?? [];
        
        // Determine final status based on required stages
        $all_completed = true;
        $has_in_progress = false;
        $has_need_to_assign = false;
        $final_status = 'Completed';
        
        foreach ($required_stages as $stage) {
            $status_field = strtolower($stage) . '_status';
            $stage_status = $row[$status_field] ?? 'Need to Assign';
            
            if ($stage_status !== 'Completed') {
                $all_completed = false;
                
                if ($stage_status === 'In Progress') {
                    $has_in_progress = true;
                } elseif ($stage_status === 'Need to Assign') {
                    $has_need_to_assign = true;
                }
            }
        }
        
        // Determine final status
        if ($all_completed) {
            $final_status = 'Completed';
        } elseif ($has_in_progress) {
            $final_status = 'In Progress';
        } elseif ($has_need_to_assign) {
            $final_status = 'Need to Assign';
        } else {
            $final_status = 'In Progress';
        }
        
        $status_counts[$final_status]++;
        $status_counts['Total']++;
        
        // Store for table display
        $row['final_status'] = $final_status;
        $all_jobs[] = $row;
    }
}

?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css"/>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css"/>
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

table td,th { vertical-align: middle; padding: 8px 10px; font-size: 0.8rem; }

/* --- Vibrant Color Scheme --- */
.status-in-progress {
    background-color: #FF6347; 
    color: white; 
    font-weight: 600;
    border-radius: 12px;
    padding: 0.3em 0.8em;
    font-size: 0.9em;
    display: inline-block;
}

.status-completed {
    background-color: #009688; 
    color: white; 
    font-weight: 600;
    border-radius: 12px;
    padding: 0.3em 0.8em;
    font-size: 0.9em;
    display: inline-block;
}

.status-need-to-assign {
    background-color: #FFA500; 
    color: white; 
    font-weight: 600;
    border-radius: 12px;
    padding: 0.3em 0.8em;
    font-size: 0.9em;
    display: inline-block;
}

.badge {
    font-size: 0.75rem;
}

/* Dashboard Cards */
.dashboard-card {
    border-radius: 10px;
    padding: 15px;
    margin-bottom: 15px;
    color: white;
    text-align: center;
    box-shadow: 0 4px 6px rgba(0,0,0,0.1);
}
.card-total { background: linear-gradient(45deg, #667eea, #764ba2); }
.card-completed { background: linear-gradient(45deg, #11998e, #38ef7d); }
.card-progress { background: linear-gradient(45deg, #ff8c00, #ff2d00); }
.card-pending { background: linear-gradient(45deg, #f46b45, #eea849); }

.dashboard-card .count {
    font-size: 2rem;
    font-weight: bold;
    margin-bottom: 5px;
}
.dashboard-card .label {
    font-size: 0.9rem;
    opacity: 0.9;
}

/* Senior UI Team Leader Pill & Job Progress Table */
.team-leader-badge {
    background: #eef2ff;
    color: #3730a3;
    border: 1px solid #c7d2fe;
    border-radius: 9999px;
    padding: 3px 10px;
    font-size: 0.74rem;
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    gap: 5px;
    white-space: nowrap;
}

.jobs-filter-card {
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    box-shadow: 0 1px 3px rgba(15, 23, 42, 0.05);
}

.jobs-table-card {
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    overflow: hidden;
    box-shadow: 0 2px 8px rgba(15, 23, 42, 0.06);
}

.process-chip {
    display: inline-block;
    padding: 3px 8px;
    border-radius: 6px;
    background: #f1f5f9;
    border: 1px solid #cbd5e1;
    color: #334155;
    font-size: 0.72rem;
    font-weight: 600;
    white-space: nowrap;
}

.server-path-chip {
    background: #fef2f2;
    color: #b91c1c;
    border: 1px solid #fecaca;
    border-radius: 6px;
    padding: 2px 7px;
    font-size: 0.68rem;
    font-weight: 500;
    display: inline-block;
    max-width: 190px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
</style>
<?php require 'header.php';?>
<style>
#jobTable {
    width: 100%;
    margin-bottom: 0;
}
#jobTable thead th {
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
    border-color: rgba(255, 255, 255, 0.14) !important;
}
#jobTable tbody td {
    font-size: 0.78rem !important;
    vertical-align: middle !important;
    padding: 9px 10px !important;
    color: #1e293b;
}
#jobTable th.col-sno,
#jobTable td.col-sno {
    width: 52px !important;
    min-width: 52px !important;
    text-align: center !important;
    font-weight: 600;
    color: #475569;
    white-space: nowrap !important;
}
#jobTable th.col-date,
#jobTable td.col-date {
    width: 112px !important;
    min-width: 112px !important;
    white-space: nowrap !important;
    font-variant-numeric: tabular-nums;
    font-weight: 500;
    color: #334155;
}
#jobTable th.col-datetime,
#jobTable td.col-datetime {
    min-width: 132px !important;
    white-space: nowrap !important;
    font-variant-numeric: tabular-nums;
    color: #475569;
}
#jobTable th.col-client,
#jobTable td.col-client {
    min-width: 150px !important;
    max-width: 185px !important;
    white-space: normal !important;
    word-break: break-word;
    font-weight: 600;
    color: #0f172a;
    line-height: 1.35;
}
#jobTable th.col-issue,
#jobTable td.col-issue {
    min-width: 115px !important;
    max-width: 145px !important;
    white-space: normal !important;
    word-break: break-word;
    overflow-wrap: anywhere;
    color: #334155;
}
#jobTable th.col-article,
#jobTable td.col-article {
    width: 120px !important;
    min-width: 105px !important;
    max-width: 125px !important;
    white-space: normal !important;
    word-break: break-word;
    overflow-wrap: anywhere;
    font-weight: 500;
    color: #0f172a;
}
#jobTable th.col-num,
#jobTable td.col-num {
    text-align: center !important;
    white-space: nowrap !important;
    font-variant-numeric: tabular-nums;
}
#jobTable th.tl-column,
#jobTable td.tl-column {
    min-width: 135px !important;
    white-space: nowrap !important;
}
html body .sys-kpi-card.kpi-blue { background: linear-gradient(135deg, #eef2ff 0%, #e0e7ff 100%) !important; background-color: #eef2ff !important; }
html body .sys-kpi-card.kpi-emerald { background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%) !important; background-color: #ecfdf5 !important; }
html body .sys-kpi-card.kpi-amber { background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%) !important; background-color: #fffbeb !important; }
html body .sys-kpi-card.kpi-rose { background: linear-gradient(135deg, #fef2f2 0%, #fee2e2 100%) !important; background-color: #fef2f2 !important; }
</style>

<div class="container-fluid">
    <div class="page-title-container">
        <h2 class="mb-0 text-white">Team-wise Job</h2>
        <div class="d-flex gap-2">
            <a href="job_management.php?export_excel=1" class="btn btn-success btn-sm fw-semibold"><i class="fas fa-file-excel me-1"></i> Export Excel</a>
            <button type="button" class="btn btn-info btn-sm fw-semibold text-white" data-bs-toggle="modal" data-bs-target="#importTeamJobsModal"><i class="fas fa-file-import me-1"></i> Import Excel</button>
        </div>
    </div>
    <?php if (!empty($_GET['msg'])): ?>
    <div class="alert alert-<?= h($_GET['type'] ?? 'info') ?> alert-dismissible fade show" role="alert">
        <?= h($_GET['msg']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

    <!-- Dashboard Cards -->
    <div class="sys-kpi-grid">
        <div class="sys-kpi-card kpi-blue">
            <div class="sys-kpi-icon">
                <i class="fas fa-briefcase"></i>
            </div>
            <div class="sys-kpi-body">
                <div class="sys-kpi-label">Total Jobs</div>
                <div class="sys-kpi-value"><?= $status_counts['Total'] ?></div>
                <div class="sys-kpi-sub">All tracked jobs</div>
            </div>
        </div>
        <div class="sys-kpi-card kpi-emerald">
            <div class="sys-kpi-icon">
                <i class="fas fa-check-circle"></i>
            </div>
            <div class="sys-kpi-body">
                <div class="sys-kpi-label">Completed</div>
                <div class="sys-kpi-value"><?= $status_counts['Completed'] ?></div>
                <div class="sys-kpi-sub">Finished stages</div>
            </div>
        </div>
        <div class="sys-kpi-card kpi-amber">
            <div class="sys-kpi-icon">
                <i class="fas fa-spinner"></i>
            </div>
            <div class="sys-kpi-body">
                <div class="sys-kpi-label">In Progress</div>
                <div class="sys-kpi-value"><?= $status_counts['In Progress'] ?></div>
                <div class="sys-kpi-sub">Active workflow</div>
            </div>
        </div>
        <div class="sys-kpi-card kpi-rose">
            <div class="sys-kpi-icon">
                <i class="fas fa-clock"></i>
            </div>
            <div class="sys-kpi-body">
                <div class="sys-kpi-label">Need to Assign</div>
                <div class="sys-kpi-value"><?= $status_counts['Need to Assign'] ?></div>
                <div class="sys-kpi-sub">Awaiting assignment</div>
            </div>
        </div>
    </div>

    <!-- Filter Form with Team Leader Dropdown -->
    <div class="card jobs-filter-card mb-4">
        <div class="card-body py-3">
            <form method="get" class="row g-2 align-items-end">
                <!-- Team Leader Dropdown -->
                <div class="col-md-2">
                    <label class="form-label small mb-1">Select Team Leader</label>
                    <select name="selected_tl" class="form-select form-select-sm">
                        <option value="">All Teams</option>
                        <?php foreach ($team_leaders as $tl): ?>
                            <option value="<?= h($tl['employee_name']) ?>" <?= $selected_tl === $tl['employee_name'] ? 'selected' : '' ?>>
                                <?= h($tl['employee_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-2">
                    <label class="form-label small mb-1">Search</label>
                    <input type="text" name="q" placeholder="Client/Issue/Article" value="<?=h($q)?>" class="form-control form-control-sm">
                </div>
                
                <div class="col-md-2">
                    <label class="form-label small mb-1">Client</label>
                    <input type="text" name="client" placeholder="Client" value="<?=h($filter_client)?>" class="form-control form-control-sm">
                </div>
                
                <div class="col-md-1">
                    <label class="form-label small mb-1">Process</label>
                    <select name="process" class="form-select form-select-sm">
                        <option value="">All</option>
                        <option value="PAG" <?=$filter_process==='PAG'?'selected':''?>>TS</option>
                        <option value="CE+PAG" <?=$filter_process==='CE+PAG'?'selected':''?>>CE+TS</option>
                        <option value="CE" <?=$filter_process==='CE'?'selected':''?>>CE</option>
                        <option value="LE" <?=$filter_process==='LE'?'selected':''?>>LE</option>
                        <option value="QC" <?=$filter_process==='QC'?'selected':''?>>QC</option>
                    </select>
                </div>
                
                <div class="col-md-1">
                    <label class="form-label small mb-1">From Date</label>
                    <input type="date" name="from_date" value="<?= h($from_date) ?>" class="form-control form-control-sm">
                </div>
                
                <div class="col-md-1">
                    <label class="form-label small mb-1">To Date</label>
                    <input type="date" name="to_date" value="<?= h($to_date) ?>" class="form-control form-control-sm">
                </div>
                
                <div class="col-md-1">
                    <label class="form-label small mb-1">Sort By</label>
                    <select name="sort" class="form-select form-select-sm">
                        <option value="j.job_date" <?=$sort==='j.job_date'?'selected':''?>>Date</option>
                        <option value="client_name" <?=$sort==='client_name'?'selected':''?>>Client</option>
                        <option value="journal_issue" <?=$sort==='journal_issue'?'selected':''?>>Issue</option>
                        <option value="process" <?=$sort==='process'?'selected':''?>>Process</option>
                        <option value="qc.dispatch_date" <?=$sort==='qc.dispatch_date'?'selected':''?>>Dispatch Date</option>
                    </select>
                </div>
                
                <!-- <div class="col-md-1">
                    <label class="form-label small mb-1">Order</label>
                    <select name="dir" class="form-select form-select-sm">
                        <option value="DESC" <?=$dir==='DESC'?'selected':''?>>Desc</option>
                        <option value="ASC" <?=$dir==='ASC'?'selected':''?>>Asc</option>
                    </select>
                </div> -->
                
                <div class="col-md-2 d-flex align-items-center gap-2">
                    <button class="btn btn-primary btn-sm text-nowrap" type="submit">
                        <i class="fas fa-filter me-1"></i> Apply Filters
                    </button>
                    <a href="job_management.php" class="btn btn-outline-secondary btn-sm text-nowrap">
                        <i class="fas fa-undo me-1"></i> Reset
                    </a>
                </div>
            </form>
            
            <?php if ($selected_tl): ?>
                <div class="mt-3">
                    <span class="team-leader-badge">
                        <i class="fas fa-user-tie me-1"></i> Showing jobs for: <?= h($selected_tl) ?>
                    </span>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Table -->
    <div class="card jobs-table-card">
        <div class="card-body p-0">
            <div class="table-responsive" style="max-height:650px; overflow:auto;">
                <table class="table table-hover align-middle mb-0" id="jobTable">
                    <thead class="table-light">
                        <tr>
                            <th class="col-sno">S.No</th>
                            <th class="col-date">Date</th>
                            <th class="col-client">Client</th>
                            <th class="col-issue">Issue</th>
                            <th class="col-article">Article</th>
                            <th>Process</th>
                            <th class="tl-column">Assigned TL</th>
                            <th>CE Status</th>
                            <th class="col-num">CE EQN</th>
                            <th class="col-num">CE REF</th>
                            <th class="col-num">CE Images</th>
                            <th class="col-num">CE Tables</th>
                            <th class="col-datetime">CE Date</th>
                            <th>CE By</th>
                            <th>LE Status</th>
                            <th class="col-datetime">LE Date</th>
                            <th>LE By</th>
                            <th>TS Status</th>
                            <th class="col-datetime">TS Date</th>
                            <th>TS By</th>
                            <th>QC Status</th>
                            <th class="col-datetime">QC Date</th>
                            <th>QC By</th>
                            <th class="col-num">Pages</th>
                            <th class="col-num">Images</th>
                            <th class="col-num">Tables</th>
                            <th class="col-date">Due Date</th>
                            <th class="col-num">R-TAT</th>
                            <th class="col-num">A-TAT</th>
                            <th class="col-datetime">Dispatch Date</th>
                            <th class="col-datetime">Upload Date</th>
                            <th>Upload By</th>
                            <th>File Path</th>
                            <th>Final Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($all_jobs) > 0): 
                            $i=1; 
                            foreach($all_jobs as $row): 
                                $process_name = $row['process'];
                                $normalized_process = strtoupper(str_replace(' ', '', $process_name));
                                $required_stages = $processStageMap[$normalized_process] ?? [];
                                
                                $final_status = $row['final_status'];
                                $status_class = 'ui-pill st-pending';
                                if ($final_status === 'Completed') {
                                    $status_class = 'ui-pill st-closed';
                                } elseif ($final_status === 'In Progress') {
                                    $status_class = 'ui-pill st-reviewed';
                                }
                        ?>
                        <tr>
                            <td class="col-sno"><?=$i++?></td>
                            <td class="col-date"><?= formatDateTime($row['job_date'], 'd-m-Y') ?></td>
                            <td class="col-client"><?=h($row['client_name'])?></td>
                            <td class="col-issue"><?=h($row['journal_issue'])?></td>
                            <td class="col-article" title="<?=h($row['article'])?>"><?=h($row['article'])?></td>
                            <td><span class="process-chip"><?=h($row['process'])?></span></td>
                            
                            <!-- Assigned Team Leader Column -->
                            <td class="tl-column">
                                <?php if (!empty($row['assigned_to'])): ?>
                                    <span class="team-leader-badge">
                                        <i class="fas fa-user-tie me-1"></i>
                                        <?= h($row['assigned_to']) ?>
                                    </span>
                                <?php else: ?>
                                    <span class="ui-pill sev-neutral">Not Assigned</span>
                                <?php endif; ?>
                            </td>

                            <!-- CE Status, Date, By -->
                            <td>
                                <?php if (in_array('CE', $required_stages)): ?>
                                    <span class="ui-pill <?= $row['ce_status'] === 'Completed' ? 'st-closed' : ($row['ce_status'] === 'In Progress' ? 'st-reviewed' : 'st-pending') ?>">
                                        <?= h($row['ce_status'] ?? 'Need to Assign') ?>
                                    </span>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>
                            <td class="col-num"><?=$row['ce_eq']?></td>
                            <td class="col-num"><?=$row['ce_ref']?></td>
                            <td class="col-num"><?=$row['ce_images']?></td>
                            <td class="col-num"><?=$row['ce_tables']?></td>

                            <td class="col-datetime"><?= formatDateTime($row['ce_date'], 'd-m-Y H:i') ?></td>
                            <td><?=h($row['ce_done_by']??'—')?></td>

                            <!-- LE Status, Date, By -->
                            <td>
                                <?php if (in_array('LE', $required_stages)): ?>
                                    <span class="ui-pill <?= $row['le_status'] === 'Completed' ? 'st-closed' : ($row['le_status'] === 'In Progress' ? 'st-reviewed' : 'st-pending') ?>">
                                        <?= h($row['le_status'] ?? 'Need to Assign') ?>
                                    </span>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>
                            <td class="col-datetime"><?= formatDateTime($row['le_date'], 'd-m-Y H:i') ?></td>
                            <td><?=h($row['le_done_by']??'—')?></td>

                            <!-- PAG Status, Date, By -->
                            <td>
                                <?php if (in_array('PAG', $required_stages)): ?>
                                    <span class="ui-pill <?= $row['pag_status'] === 'Completed' ? 'st-closed' : ($row['pag_status'] === 'In Progress' ? 'st-reviewed' : 'st-pending') ?>">
                                        <?= h($row['pag_status'] ?? 'Need to Assign') ?>
                                    </span>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>
                            <td class="col-datetime"><?= formatDateTime($row['pag_date'], 'd-m-Y H:i') ?></td>
                            <td><?=h($row['pag_done_by']??'—')?></td>

                            <!-- QC Status, Date, By -->
                            <td>
                                <?php if (in_array('QC', $required_stages)): ?>
                                    <span class="ui-pill <?= $row['qc_status'] === 'Completed' ? 'st-closed' : ($row['qc_status'] === 'In Progress' ? 'st-reviewed' : 'st-pending') ?>">
                                        <?= h($row['qc_status'] ?? 'Need to Assign') ?>
                                    </span>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>
                            <td class="col-datetime"><?= formatDateTime($row['qc_date'], 'd-m-Y H:i') ?></td>
                            <td><?=h($row['qc_done_by']??'—')?></td>

                            <td class="col-num"><?=$row['pages']?></td>
                            <td class="col-num"><?=$row['images']?></td>
                            <td class="col-num"><?=$row['tables_count']?></td>
                            <td class="col-date"><?= formatDateOnly($row['due_date'], 'd-m-Y') ?></td>
                            <td class="col-num"><?=intval($row['rtat'])?></td>
                            <td class="col-num"><?=intval($row['atat'])?></td>

                            <!-- Dispatch Date from jobs table -->
                            <td class="col-datetime">
                                <?php if (!empty($row['dispatch_date']) && $row['dispatch_date'] != '0000-00-00 00:00:00' && $row['dispatch_date'] != '30-11--0001 00:00'): ?>
                                    <span class="ui-pill st-closed">
                                        <?= formatDateTime($row['dispatch_date'], 'd-m-Y H:i') ?>
                                    </span>
                                <?php else: ?>
                                    <span class="ui-pill sev-neutral">Not Yet Dispatched</span>
                                <?php endif; ?>
                            </td>

                            <!-- Upload information from job_uploads table -->
                            <td class="col-datetime"><?= formatDateTime($row['upload_date'], 'd-m-Y H:i') ?></td>
                            <td><?= h($row['upload_by'] ?? '—') ?></td>
                            <td>
                                <?php if (!empty($row['file_path'])): ?>
                                    <a href="<?= h($row['file_path']) ?>" target="_blank" class="btn btn-sm btn-outline-primary">
                                        <i class="fas fa-download"></i> <?= basename($row['file_path']) ?>
                                    </a>
                                    <!-- Recommended Option -->
                                    <div class="small mt-1 text-center">
                                        <span class="server-path-chip" title="<?= h("TPS Server Path: " . $row['jfile_path']) ?>">
                                            <?= "TPS Server Path: " . $row['jfile_path'] ?>
                                        </span>
                                    </div>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>

                            <!-- Final Status -->
                            <td>
                                <span class="<?= $status_class ?>">
                                    <?= h($final_status) ?>
                                </span>
                            </td>
                        </tr>
                        <?php endforeach; else: ?>
                        <tr><td colspan="33" class="text-center">No jobs found.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php tapasi_render_import_modal('importTeamJobsModal', 'Import Team-wise Jobs', 'job_management.php?sample_excel=1', ['Job Date (YYYY-MM-DD)', 'Client Name', 'Process Name', 'Article', 'Pages', 'Assigned To', 'Due Date (YYYY-MM-DD)']); ?>
<script>
function exportTableToExcel(tableID, filename=''){
  var table = document.getElementById(tableID);
  var html = table.outerHTML.replace(/ /g, '%20');
  var downloadLink = document.createElement("a");
  filename = filename ? filename + '.xls' : 'export.xls';
  downloadLink.href = 'data:application/vnd.ms-excel,' + html;
  downloadLink.download = filename;
  document.body.appendChild(downloadLink);
  downloadLink.click();
  document.body.removeChild(downloadLink);
}
</script>