<?php
// Start a session if one is not already active
if (session_status() === PHP_SESSION_NONE) {
    session_start();
    if(isset($_SESSION['uid'])) $exeid=$_SESSION['uid'];
}
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require 'db.php';
require_once __DIR__ . '/../includes/master_excel_helper.php';

function h($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES);
}

function normalize_process($p){
    if(!$p) return '';
    $parts = array_map('trim', explode('+', strtoupper(str_replace(' ', '', $p))));
    sort($parts);
    return implode('+', $parts);
}

function canDoStage($empStages,$stage,$hier){
    foreach($empStages as $es){
        if(isset($hier[$es]) && in_array($stage,$hier[$es])) return true;
    }
    return false;
}

function redirect_to($params = []) {
    $url = 'jobs.php';
    if (!empty($params)) {
        $url .= '?' . http_build_query($params);
    }
    header("Location: $url");
    exit;
}

function formatDate($date, $format = 'd-m-Y') {
    if (!$date) return '';
    $dateObj = DateTime::createFromFormat('Y-m-d', $date);
    return $dateObj ? $dateObj->format($format) : $date;
}

if (isset($_GET['export_excel'])) {
    $rows = [];
    $res = $mysqli->query("
        SELECT j.job_id, j.job_date, cm.client_name, jm.job_name AS process_name, j.article, j.pages, j.assigned_to, j.due_date
        FROM jobs j
        LEFT JOIN client_master cm ON j.client_id = cm.client_id
        LEFT JOIN job_master jm ON j.process_id = jm.job_id
        ORDER BY j.job_id DESC
    ");
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $rows[] = [$r['job_id'], formatDate($r['job_date']), $r['client_name'] ?? '', $r['process_name'] ?? '', $r['article'] ?? '', $r['pages'] ?? '', $r['assigned_to'] ?? '', formatDate($r['due_date'])];
        }
    }
    tapasi_output_excel_xls('jobs_' . date('Ymd') . '.xls', ['Job ID', 'Job Date', 'Client', 'Process', 'Article', 'Pages', 'Assigned To', 'Due Date'], $rows);
}

if (isset($_GET['sample_excel'])) {
    tapasi_output_csv('jobs_sample.csv', ['Job Date (YYYY-MM-DD)', 'Client Name', 'Process Name', 'Article', 'Pages', 'Assigned To', 'Due Date (YYYY-MM-DD)'], [[date('Y-m-d'), 'Sample Client', 'XML', 'ART-001', '12', 'M. Selvarani', date('Y-m-d', strtotime('+3 days'))]]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'import_excel') {
    if (empty($_FILES['excel_file']['tmp_name'])) {
        redirect_to(['msg' => 'Please select an Excel/CSV file.', 'type' => 'danger']);
    }
    $parsed = tapasi_parse_spreadsheet($_FILES['excel_file']['tmp_name'], $_FILES['excel_file']['name'] ?? '');
    if (!$parsed['ok']) {
        redirect_to(['msg' => $parsed['error'], 'type' => 'danger']);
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
    redirect_to(['msg' => "Import completed: $added added, $skipped skipped.", 'type' => $added > 0 ? 'success' : 'warning']);
}

$processStageMap = [
    'CE'          => ['CE','LE'],
    'PAG'         => ['PAG','QC'],
    'CE+PAG'      => ['CE','LE','PAG','QC'],
    'CE+PAG+XML'  => ['CE','LE','PAG','QC','XML'],
    'CE+XML'      => ['CE','LE','XML'],
    'PAG+XML'     => ['PAG','QC','XML'],
    'XML'         => ['XML'],
];

$skillHierarchy = [
    'CE'  => ['CE','LE'],
    'PAG' => ['PAG','QC'],
    'XML' => ['XML'],
];

$logged_user = $_SESSION['username'] ?? '';
$role_name = $_SESSION['role_name'] ?? '';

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

// Get search parameters
$search_client = trim($_GET['search_client'] ?? '');
$selected_tl = trim($_GET['selected_tl'] ?? '');
$sort = $_GET['sort'] ?? 'job_id';
$dir = strtoupper($_GET['dir'] ?? 'DESC');
if (!in_array($dir, ['ASC', 'DESC'], true)) $dir = 'DESC';

$allowed_sorts = ['job_id', 'job_date', 'client_name', 'job_name', 'article', 'assigned_to', 'due_date'];
if (!in_array($sort, $allowed_sorts, true)) $sort = 'job_id';

// --- Main query to fetch job list ---
$where_clauses = [];
$params = [];
$types = '';

if (!empty($search_client)) {
    $where_clauses[] = "c.client_name LIKE ?";
    $params[] = "%$search_client%";
    $types .= 's';
}

// FILTER: Only show jobs assigned to selected Team Leader
if (!empty($selected_tl)) {
    $where_clauses[] = "j.assigned_to = ?";
    $params[] = $selected_tl;
    $types .= 's';
}

$where_sql = '';
if ($where_clauses) {
    $where_sql = 'WHERE ' . implode(' AND ', $where_clauses);
}

$sql = "SELECT j.job_id, j.job_date, j.journal_issue, j.mail_subject, j.article, 
               j.assigned_to, j.assigned_to_tm, j.notes, j.queries, j.word_count,
               j.assigned_ce, j.assigned_le, j.assigned_pag, j.assigned_qc, j.assigned_xml, 
               j.due_date, j.process_id, c.client_name, p.job_name,
               CASE 
                   WHEN p.job_name = 'CE' THEN 
                       CASE 
                           WHEN j.assigned_ce IS NULL AND j.assigned_le IS NULL THEN 'Pending'
                           WHEN j.assigned_le IS NULL THEN 'In Progress' 
                           WHEN j.assigned_ce IS NOT NULL AND j.assigned_le IS NOT NULL THEN 'Completed'
                           ELSE 'In Progress'
                       END
                   WHEN p.job_name = 'PAG' THEN 
                       CASE 
                           WHEN j.assigned_pag IS NULL AND j.assigned_qc IS NULL THEN 'Pending'
                           WHEN j.assigned_qc IS NULL THEN 'In Progress'
                           WHEN j.assigned_pag IS NOT NULL AND j.assigned_qc IS NOT NULL THEN 'Completed'
                           ELSE 'In Progress'
                       END
                   WHEN p.job_name = 'XML' THEN 
                       CASE 
                           WHEN j.assigned_xml IS NULL THEN 'Pending'
                           WHEN j.assigned_xml IS NOT NULL THEN 'Completed'
                           ELSE 'Pending'
                       END
                   WHEN p.job_name IN ('CE+PAG', 'CE+PAG+XML') THEN 
                       CASE 
                           WHEN j.assigned_ce IS NULL AND j.assigned_le IS NULL AND j.assigned_pag IS NULL AND j.assigned_qc IS NULL THEN 'Pending'
                           WHEN j.assigned_ce IS NOT NULL AND j.assigned_le IS NOT NULL AND j.assigned_pag IS NOT NULL AND j.assigned_qc IS NOT NULL THEN 'Completed'
                           ELSE 'In Progress'
                       END
                   WHEN p.job_name IN ('CE+XML', 'PAG+XML') THEN 
                       CASE 
                           WHEN (j.assigned_ce IS NULL AND j.assigned_le IS NULL AND j.assigned_xml IS NULL) OR 
                                (j.assigned_pag IS NULL AND j.assigned_qc IS NULL AND j.assigned_xml IS NULL) THEN 'Pending'
                           WHEN (j.assigned_ce IS NOT NULL AND j.assigned_le IS NOT NULL AND j.assigned_xml IS NOT NULL) OR 
                                (j.assigned_pag IS NOT NULL AND j.assigned_qc IS NOT NULL AND j.assigned_xml IS NOT NULL) THEN 'Completed'
                           ELSE 'In Progress'
                       END
                   ELSE 'Pending'
               END as status
        FROM jobs j
        JOIN client_master c ON j.client_id = c.client_id
        JOIN job_master p ON j.process_id = p.job_id
        $where_sql
        ORDER BY $sort $dir";

if ($where_sql && $types) {
    $stmt = $mysqli->prepare($sql);
    if (!$stmt) die('Error preparing jobs query: ' . $mysqli->error);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $jobs_res = $stmt->get_result();
    $stmt->close();
} else {
    $jobs_res = $mysqli->query($sql);
    if (!$jobs_res) die('Error executing jobs query: ' . $mysqli->error);
}

require 'header.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Jobs Management</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet" />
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

        .btn-brown { background-color: brown !important; color: white !important; }
        .compact-form { max-height: 80vh; overflow-y: auto; }
        .text-truncate { max-width: 140px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .text-truncate:hover { overflow: visible; white-space: normal; background: white; box-shadow: 0 2px 10px rgba(15,23,42,0.12); z-index: 1000; position: relative; border-radius: 4px; padding: 2px 6px; }

        /* Senior UI Jobs Table Layout & Proportions */
        .jobs-filter-card {
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.05);
            background: #ffffff;
        }
        .jobs-table-card {
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 2px 8px rgba(15, 23, 42, 0.06);
        }
        .jobs-table {
            width: 100%;
            margin-bottom: 0;
        }
        .jobs-table thead th {
            font-size: 0.74rem !important;
            font-weight: 600 !important;
            letter-spacing: 0.03em;
            text-transform: uppercase;
            white-space: nowrap;
            background-color: var(--ash, #6c757d) !important;
            color: #ffffff !important;
            padding: 10px 10px !important;
            border-bottom: none;
        }
        .jobs-table tbody td {
            font-size: 0.78rem !important;
            vertical-align: middle;
            padding: 10px 10px !important;
            color: #1e293b;
        }
        .jobs-table th.col-sno,
        .jobs-table td.col-sno {
            width: 52px;
            min-width: 52px;
            text-align: center;
            font-weight: 600;
            color: #475569;
        }
        .jobs-table th.col-date,
        .jobs-table td.col-date,
        .jobs-table th.col-due-date,
        .jobs-table td.col-due-date {
            width: 112px;
            min-width: 112px;
            white-space: nowrap !important;
            font-variant-numeric: tabular-nums;
            font-weight: 500;
            color: #334155;
        }
        .jobs-table th.col-client,
        .jobs-table td.col-client {
            min-width: 155px;
            max-width: 190px;
            font-weight: 600;
            color: #0f172a;
            line-height: 1.35;
            word-break: break-word;
        }
        .jobs-table th.col-journal,
        .jobs-table td.col-journal {
            min-width: 110px;
            max-width: 145px;
            word-break: break-word;
            overflow-wrap: anywhere;
            color: #334155;
        }
        .jobs-table th.col-article,
        .jobs-table td.col-article {
            width: 120px;
            min-width: 105px;
            max-width: 125px;
            word-break: break-word;
            overflow-wrap: anywhere;
            font-weight: 500;
            color: #0f172a;
        }
        .jobs-table th.col-subject,
        .jobs-table td.col-subject {
            min-width: 135px;
            max-width: 175px;
            word-break: break-word;
            overflow-wrap: anywhere;
            color: #475569;
        }
        .jobs-table th.col-process,
        .jobs-table td.col-process {
            min-width: 100px;
            max-width: 130px;
        }
        .jobs-table th.col-tm,
        .jobs-table td.col-tm,
        .jobs-table th.col-tl,
        .jobs-table td.col-tl,
        .jobs-table th.col-status,
        .jobs-table td.col-status {
            min-width: 114px;
            white-space: nowrap;
        }
        .jobs-table th.col-assign,
        .jobs-table td.col-assign {
            min-width: 118px;
        }
        .jobs-table th.col-words,
        .jobs-table td.col-words {
            min-width: 105px;
            white-space: nowrap;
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
            line-height: 1.25;
        }
        .stage-pill {
            display: inline-flex;
            align-items: center;
            padding: 2px 8px;
            margin-bottom: 3px;
            border-radius: 9999px;
            font-size: 0.7rem;
            font-weight: 600;
            line-height: 1.3;
            border: 1px solid transparent;
            white-space: nowrap;
        }
        .stage-pill:last-child { margin-bottom: 0; }
        .stage-pill.stage-ce { background: #eff6ff; color: #1d4ed8; border-color: #bfdbfe; }
        .stage-pill.stage-le { background: #ecfeff; color: #0e7490; border-color: #a5f3fc; }
        .stage-pill.stage-pag { background: #ecfdf5; color: #047857; border-color: #a7f3d0; }
        .stage-pill.stage-qc { background: #fffbeb; color: #b45309; border-color: #fde68a; }
        .stage-pill.stage-xml { background: #fef2f2; color: #b91c1c; border-color: #fecaca; }
        .stage-pill.stage-awaiting { background: #f1f5f9; color: #64748b; border-color: #cbd5e1; }
        .word-count-pill {
            display: inline-flex;
            align-items: center;
            padding: 3px 9px;
            border-radius: 9999px;
            background: #eff6ff;
            border: 1px solid #bfdbfe;
            color: #1d4ed8;
            font-size: 0.72rem;
            font-weight: 600;
            font-variant-numeric: tabular-nums;
        }
    </style>
</head>
<body>
    <div class="container-fluid py-3">
        <?php if (!empty($_GET['msg'])): ?>
            <div class="alert alert-<?= h($_GET['type'] ?? 'info') ?> alert-dismissible fade show">
                <?= h($_GET['msg']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- Main job list display -->
        <div class="page-title-container" style="background-color: #6c757d !important; background: #6c757d !important; color: #ffffff !important; padding: 12px 20px !important; border-radius: 12px !important; margin-bottom: 20px !important; display: flex !important; justify-content: space-between !important; align-items: center !important;">
            <h5 class="mb-0 text-white flex-grow-1" style="color: #ffffff !important; font-size: 1.25rem !important;"><i class="fas fa-briefcase me-2" style="color: #ffffff !important;"></i>Jobs</h5>
            <div class="d-flex gap-2">
                <a href="jobs.php?export_excel=1" class="btn btn-success btn-sm fw-semibold"><i class="fas fa-file-excel me-1"></i> Export Excel</a>
                <button type="button" class="btn btn-info btn-sm fw-semibold text-white" data-bs-toggle="modal" data-bs-target="#importJobsModal"><i class="fas fa-file-import me-1"></i> Import Excel</button>
            </div>
        </div>

        <!-- Filter form -->
        <div class="card jobs-filter-card mb-3">
            <div class="card-body py-2 px-3">
                <form method="get" class="row g-2 align-items-center">
                    <div class="col-md-3">
                        <input type="text" name="search_client" value="<?= h($search_client) ?>" placeholder="Search by client" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-3">
                        <select name="selected_tl" class="form-select form-select-sm">
                            <option value="">All Team Leaders</option>
                            <?php foreach ($team_leaders as $tl): ?>
                                <option value="<?= h($tl['employee_name']) ?>" <?= $selected_tl === $tl['employee_name'] ? 'selected' : '' ?>>
                                    <?= h($tl['employee_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <select name="sort" class="form-select form-select-sm">
                            <?php foreach ($allowed_sorts as $s): ?>
                                <option value="<?= $s ?>" <?= $sort === $s ? 'selected' : '' ?>><?= ucwords(str_replace('_', ' ', $s)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <!-- <div class="col-md-2">
                        <select name="dir" class="form-select form-select-sm">
                            <option value="ASC" <?= $dir === 'ASC' ? 'selected' : '' ?>>Asc</option>
                            <option value="DESC" <?= $dir === 'DESC' ? 'selected' : '' ?>>Desc</option>
                        </select>
                    </div> -->
                    <div class="col-md-3 d-flex align-items-center gap-2">
                        <button type="submit" class="btn btn-primary btn-sm text-nowrap"><i class="fas fa-filter me-1"></i> Apply Filters</button>
                        <a href="jobs.php" class="btn btn-outline-secondary btn-sm text-nowrap"><i class="fas fa-undo me-1"></i> Reset</a>
                    </div>
                </form>
            </div>
        </div>

        <div class="card jobs-table-card">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 jobs-table">
                        <thead class="table-light">
                            <tr>
                                <th class="col-sno">S.No</th>
                                <th class="col-date">Date</th>
                                <th class="col-client">Client</th>
                                <th class="col-journal">Journal/Issue</th>
                                <th class="col-article">Article</th>
                                <th class="col-subject">Mail Subject</th>
                                <th class="col-process">Process</th>
                                <th class="col-tm">Assigned TM</th>
                                <th class="col-assign">Job Assign</th>
                                <th class="col-status">Status</th>
                                <th class="col-notes">Notes</th>
                                <th class="col-queries">Queries</th>
                                <th class="col-words">Word Count</th>
                                <th class="col-due-date">Due Date</th>
                                <th class="col-tl">Assigned TL</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($jobs_res && $jobs_res->num_rows):
                                $i=0;
                                while ($job = $jobs_res->fetch_assoc()): 
                                $i=$i+1;
                            ?>
                                <tr>
                                    <td class="col-sno"><?= $i; ?></td>
                                    <td class="col-date"><?= formatDate($job['job_date']) ?></td>
                                    <td class="col-client"><?= h($job['client_name']) ?></td>
                                    <td class="col-journal"><?= h($job['journal_issue']) ?></td>
                                    <td class="col-article" title="<?= h($job['article']) ?>"><?= h($job['article']) ?></td>
                                    <td class="col-subject" title="<?= h($job['mail_subject']) ?>"><?= h($job['mail_subject']) ?></td>
                                    <td class="col-process"><span class="process-chip"><?= h($job['job_name']) ?></span></td>
                                    
                                    <!-- Assigned TM Column -->
                                    <td class="col-tm">
                                        <?php if (!empty($job['assigned_to_tm'])): ?>
                                            <span class="ui-pill sev-low">
                                                <?= h($job['assigned_to_tm']) ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="ui-pill sev-neutral">Not Assigned</span>
                                        <?php endif; ?>
                                    </td>
                                    
                                    <td class="col-assign">
                                        <div class="d-flex flex-column align-items-start">
                                        <?php
                                        $process_name = $job['job_name'];
                                        $norm_proc = normalize_process($process_name);
                                        $stages = $processStageMap[$norm_proc] ?? [];

                                        $stage_classes = [
                                            'CE'  => 'stage-ce',
                                            'LE'  => 'stage-le',
                                            'PAG' => 'stage-pag',
                                            'QC'  => 'stage-qc',
                                            'XML' => 'stage-xml'
                                        ];

                                        foreach ($stages as $stage):
                                            $stage_field = 'assigned_' . strtolower($stage);
                                            $stage_assigned = $job[$stage_field] ?? null;

                                            if ($stage_assigned) {
                                                $display_text = $stage . ' - ' . h($stage_assigned); 
                                                $pill_cls = $stage_classes[$stage] ?? 'stage-awaiting';
                                            } else {
                                                $display_text = $stage . ' - Awaiting'; 
                                                $pill_cls = 'stage-awaiting';
                                            }
                                        ?>
                                            <span class="stage-pill <?= $pill_cls ?>">
                                                <?= $display_text ?>
                                            </span>
                                        <?php endforeach; ?>
                                        </div>
                                    </td>
                                    
                                    <td class="col-status">
                                        <?php
                                        $status = $job['status'] ?? 'Pending';
                                        $status_pills = [
                                            'Pending' => 'st-pending',
                                            'In Progress' => 'st-reviewed',
                                            'Completed' => 'st-closed'
                                        ];
                                        $pill_class = $status_pills[$status] ?? 'sev-neutral';
                                        ?>
                                        <span class="ui-pill <?= $pill_class ?>">
                                            <?= h($status) ?>
                                        </span>
                                    </td>
                                    
                                    <!-- Notes Column -->
                                    <td class="col-notes">
                                        <?php if (!empty($job['notes'])): ?>
                                            <span class="d-inline-block text-truncate" style="max-width: 140px;" title="<?= h($job['notes']) ?>">
                                                <?= h(substr($job['notes'], 0, 50)) . (strlen($job['notes']) > 50 ? '...' : '') ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    
                                    <!-- Queries Column -->
                                    <td class="col-queries">
                                        <?php if (!empty($job['queries'])): ?>
                                            <span class="d-inline-block text-truncate" style="max-width: 140px;" title="<?= h($job['queries']) ?>">
                                                <?= h(substr($job['queries'], 0, 50)) . (strlen($job['queries']) > 50 ? '...' : '') ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    
                                    <!-- Word Count Column -->
                                    <td class="col-words">
                                        <?php if (!empty($job['word_count']) && $job['word_count'] > 0): ?>
                                            <span class="word-count-pill">
                                                <?= number_format($job['word_count']) ?> words
                                            </span>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    
                                    <td class="col-due-date"><?= formatDate($job['due_date']) ?></td>
                                    
                                    <!-- Assigned TL Column -->
                                    <td class="col-tl">
                                        <?php if (!empty($job['assigned_to'])): ?>
                                            <span class="ui-pill st-closed">
                                                <?= h($job['assigned_to']) ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="ui-pill sev-neutral">Not Assigned</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endwhile; else: ?>
                                <tr>
                                    <td colspan="15" class="text-center py-3">
                                        No jobs found.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <?php tapasi_render_import_modal('importJobsModal', 'Import Jobs', 'jobs.php?sample_excel=1', ['Job Date (YYYY-MM-DD)', 'Client Name', 'Process Name', 'Article', 'Pages', 'Assigned To', 'Due Date (YYYY-MM-DD)']); ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>