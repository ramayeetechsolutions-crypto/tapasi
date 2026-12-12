<?php
date_default_timezone_set('Asia/Kolkata');
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

if (!isset($_SESSION['uid'])) {
    header("Location: ../index.php");
    exit;
}

require 'db.php';
$mysqli->query("SET time_zone = '+05:30'");

if (!function_exists('h')) {
    function h($s) {
        return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    }
}

// Ensure wk_jats_jobs table exists (isolated table for WK JATS Process)
$mysqli->query("CREATE TABLE IF NOT EXISTS `wk_jats_jobs` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `rec_date` DATE DEFAULT NULL,
    `journal_name` VARCHAR(255) DEFAULT NULL,
    `year_volume_issue` VARCHAR(100) DEFAULT NULL,
    `pubcode` VARCHAR(100) DEFAULT NULL,
    `issn` VARCHAR(100) DEFAULT NULL,
    `pages` INT(11) NOT NULL DEFAULT 0,
    `path` TEXT DEFAULT NULL,
    `pes` VARCHAR(150) DEFAULT NULL,
    `mail_reference` TEXT DEFAULT NULL,
    `status` VARCHAR(100) DEFAULT 'Need to Assign',
    `published_date` VARCHAR(150) DEFAULT NULL,
    `process_type` VARCHAR(100) DEFAULT 'JATS',
    `image_user` VARCHAR(255) DEFAULT NULL,
    `eq_permalink_user` VARCHAR(255) DEFAULT NULL,
    `reference_user` VARCHAR(255) DEFAULT NULL,
    `content_user` VARCHAR(255) DEFAULT NULL,
    `qc_user` VARCHAR(255) DEFAULT NULL,
    `des_date` DATE DEFAULT NULL,
    `tat` VARCHAR(50) DEFAULT NULL,
    `billed` VARCHAR(50) DEFAULT NULL,
    `created_by` VARCHAR(50) DEFAULT NULL,
    `pubcode_id` INT(11) DEFAULT NULL,
    `is_deleted` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_pubcode_id` (`pubcode_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Ensure pubcode_id & is_deleted columns exist on existing wk_jats_jobs table
foreach ([
    'pubcode_id' => 'INT(11) DEFAULT NULL',
    'is_deleted' => 'TINYINT(1) NOT NULL DEFAULT 0'
] as $_col => $_def) {
    $_chk_col = $mysqli->query("SHOW COLUMNS FROM `wk_jats_jobs` LIKE '$_col'");
    if ($_chk_col && $_chk_col->num_rows === 0) {
        $mysqli->query("ALTER TABLE `wk_jats_jobs` ADD COLUMN `$_col` $_def");
    }
}
$_chk_idx = $mysqli->query("SHOW INDEX FROM `wk_jats_jobs` WHERE Key_name = 'uniq_pubcode_id'");
if ($_chk_idx && $_chk_idx->num_rows === 0) {
    @$mysqli->query("ALTER TABLE `wk_jats_jobs` ADD UNIQUE KEY `uniq_pubcode_id` (`pubcode_id`)");
}

// Sample Excel Download
if (isset($_GET['action']) && $_GET['action'] === 'download_sample') {
    header("Content-Type: application/vnd.ms-excel; charset=utf-8");
    header("Content-Disposition: attachment; filename=\"Sample_WK_JATS_Process_Import.xls\"");
    header("Pragma: no-cache");
    header("Expires: 0");

    echo '<html xmlns:x="urn:schemas-microsoft-com:office:excel"><head><meta http-equiv="content-type" content="text/plain; charset=UTF-8"/></head><body>';
    echo '<table border="1" style="font-family: Calibri, sans-serif; font-size: 11pt;">';
    echo '<tr style="background-color: #bcbcbc; font-weight: bold; text-align: center;">';
    $sampleHeaders = [
        'Rec. Date', 'Journal', 'Year_Volume_Issue', 'Pubcode', 'ISSN', 'Pages',
        'Path', "PE's", 'Mail Reference', 'Status', 'Published Date', 'Process',
        'Image', 'EQ/Permalink', 'Reference', 'Content', 'QC', 'Des. Date', 'TAT', 'Billed'
    ];
    foreach ($sampleHeaders as $sh) {
        echo '<th>' . h($sh) . '</th>';
    }
    echo '</tr><tr style="text-align: center;">';
    echo '<td>' . date('Y-m-d') . '</td><td>AYUHOM</td><td>2026_13_02</td><td>AYUH</td><td>2349-2422</td><td>56</td>';
    echo '<td>/path/to/files</td><td>Pallavi</td><td>AYUH_Apr_Jun_26</td><td>Uploaded</td><td>26th November 2026</td><td>JATS</td>';
    echo '<td></td><td></td><td></td><td></td><td></td><td>' . date('Y-m-d') . '</td><td>1</td><td></td>';
    echo '</tr></table></body></html>';
    exit;
}

// Current user & TL permission
$current_user = $_SESSION['username'] ?? '';
$can_assign = true;
if ($current_user !== '') {
    $st_u = $mysqli->prepare("SELECT user_role_id, employee_name FROM employee_master WHERE employee_username = ? LIMIT 1");
    if ($st_u) {
        $st_u->bind_param("s", $current_user);
        $st_u->execute();
        if ($ur = $st_u->get_result()->fetch_assoc()) {
            $role_id = (int)($ur['user_role_id'] ?? 0);
            if ($role_id > 0 && !in_array($role_id, [1, 2, 3, 11], true)) {
                $can_assign = false;
            }
        }
        $st_u->close();
    }
}

// Fetch active XML team members for Assign TM dropdowns
$emp_list = [];
$emp_lookup = [];
$er = $mysqli->query("SELECT employee_username, employee_name FROM employee_master WHERE status = 'Active' ORDER BY employee_name ASC");
if ($er) {
    while ($r = $er->fetch_assoc()) {
        $u = trim((string)$r['employee_username']);
        $n = trim((string)$r['employee_name']);
        if ($u !== '') {
            $emp_lookup[$u] = $n;
            $emp_list[] = ['username' => $u, 'name' => $n];
        }
    }
}

function formatShortDate($d) {
    $d = trim((string)$d);
    if ($d === '' || $d === '0000-00-00') return '—';
    $ts = strtotime($d);
    return $ts ? date('d-M-Y', $ts) : h($d);
}

function parseFlexDate($val) {
    $val = trim((string)$val);
    if ($val === '' || $val === '0000-00-00' || $val === '-') return null;
    if (is_numeric($val) && (float)$val > 25000 && (float)$val < 70000) {
        // Excel serial date
        $ts = ((int)$val - 25569) * 86400;
        return gmdate('Y-m-d', $ts);
    }
    $ts = strtotime(str_replace('/', '-', $val));
    return $ts ? date('Y-m-d', $ts) : null;
}

function getStageBadgeClass($val) {
    $v = trim((string)$val);
    if ($v === '' || $v === '-') return '';
    if (strtoupper($v) === 'N/A' || strtoupper($v) === 'NA') return 'text-muted';
    if (strpos($v, '✓') !== false || stripos($v, 'done') !== false || stripos($v, 'completed') !== false) {
        return 'bg-cell-completed';
    }
    return 'bg-cell-assigned';
}

// =========================================================================
// HANDLE POST ACTIONS (Add, Edit, Delete, Assign TM, Import Excel JSON)
// =========================================================================
$flash_msg = trim($_GET['msg'] ?? '');
$flash_type = trim($_GET['type'] ?? 'info');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['action'] ?? '';

    if ($act === 'save_job') {
        $id                = (int)($_POST['id'] ?? 0);
        $rec_date          = parseFlexDate($_POST['rec_date'] ?? '') ?: date('Y-m-d');
        $journal_name      = trim($_POST['journal_name'] ?? '');
        $year_volume_issue = trim($_POST['year_volume_issue'] ?? '');
        $pubcode           = trim($_POST['pubcode'] ?? '');
        $issn              = trim($_POST['issn'] ?? '');
        $pages             = (int)($_POST['pages'] ?? 0);
        $path              = trim($_POST['path'] ?? '');
        $pes               = trim($_POST['pes'] ?? '');
        $mail_reference    = trim($_POST['mail_reference'] ?? '');
        $status            = trim($_POST['status'] ?? 'Need to Assign');
        $published_date    = trim($_POST['published_date'] ?? '');
        $process_type      = trim($_POST['process_type'] ?? 'JATS');
        $des_date          = parseFlexDate($_POST['des_date'] ?? '');
        $tat               = trim($_POST['tat'] ?? '');
        $billed            = trim($_POST['billed'] ?? '');

        if ($id > 0) {
            $st = $mysqli->prepare("UPDATE wk_jats_jobs SET rec_date=?, journal_name=?, year_volume_issue=?, pubcode=?, issn=?, pages=?, path=?, pes=?, mail_reference=?, status=?, published_date=?, process_type=?, des_date=?, tat=?, billed=? WHERE id=?");
            $st->bind_param("sssssisssssssssi", $rec_date, $journal_name, $year_volume_issue, $pubcode, $issn, $pages, $path, $pes, $mail_reference, $status, $published_date, $process_type, $des_date, $tat, $billed, $id);
            $st->execute();
            $st->close();
            header("Location: wk_jats_process.php?msg=" . urlencode("WK JATS job updated successfully.") . "&type=success");
            exit;
        } else {
            $st = $mysqli->prepare("INSERT INTO wk_jats_jobs (rec_date, journal_name, year_volume_issue, pubcode, issn, pages, path, pes, mail_reference, status, published_date, process_type, des_date, tat, billed, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $st->bind_param("sssssissssssssss", $rec_date, $journal_name, $year_volume_issue, $pubcode, $issn, $pages, $path, $pes, $mail_reference, $status, $published_date, $process_type, $des_date, $tat, $billed, $current_user);
            $st->execute();
            $st->close();
            header("Location: wk_jats_process.php?msg=" . urlencode("New WK JATS job added successfully.") . "&type=success");
            exit;
        }
    }

    if ($act === 'delete_job') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $st = $mysqli->prepare("UPDATE wk_jats_jobs SET is_deleted = 1 WHERE id = ?");
            $st->bind_param("i", $id);
            $st->execute();
            $st->close();
        }
        header("Location: wk_jats_process.php?msg=" . urlencode("Job deleted successfully.") . "&type=warning");
        exit;
    }

    if ($act === 'assign_tm') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $image_user        = trim($_POST['image_user'] ?? '');
            $eq_permalink_user = trim($_POST['eq_permalink_user'] ?? '');
            $reference_user    = trim($_POST['reference_user'] ?? '');
            $content_user      = trim($_POST['content_user'] ?? '');
            $qc_user           = trim($_POST['qc_user'] ?? '');
            $new_status        = trim($_POST['assign_status'] ?? '');

            if ($new_status !== '') {
                $st = $mysqli->prepare("UPDATE wk_jats_jobs SET image_user=?, eq_permalink_user=?, reference_user=?, content_user=?, qc_user=?, status=? WHERE id=?");
                $st->bind_param("ssssssi", $image_user, $eq_permalink_user, $reference_user, $content_user, $qc_user, $new_status, $id);
            } else {
                $st = $mysqli->prepare("UPDATE wk_jats_jobs SET image_user=?, eq_permalink_user=?, reference_user=?, content_user=?, qc_user=? WHERE id=?");
                $st->bind_param("sssssi", $image_user, $eq_permalink_user, $reference_user, $content_user, $qc_user, $id);
            }
            $st->execute();
            $st->close();
        }
        header("Location: wk_jats_process.php?msg=" . urlencode("Team members assigned successfully.") . "&type=success");
        exit;
    }

    if ($act === 'import_excel_json') {
        $raw_json = $_POST['rows_json'] ?? '[]';
        $rows = json_decode($raw_json, true);
        $imported = 0;
        if (is_array($rows) && count($rows) > 1) {
            $st = $mysqli->prepare("INSERT INTO wk_jats_jobs (rec_date, journal_name, year_volume_issue, pubcode, issn, pages, path, pes, mail_reference, status, published_date, process_type, image_user, eq_permalink_user, reference_user, content_user, qc_user, des_date, tat, billed, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            foreach ($rows as $idx => $r) {
                if ($idx === 0) continue; // Skip header row
                $journal = trim((string)($r[1] ?? ''));
                $pubcode = trim((string)($r[3] ?? ''));
                if ($journal === '' && $pubcode === '') continue;

                $rec_dt  = parseFlexDate($r[0] ?? '') ?: date('Y-m-d');
                $yvi     = trim((string)($r[2] ?? ''));
                $issn    = trim((string)($r[4] ?? ''));
                $pages   = (int)($r[5] ?? 0);
                $path    = trim((string)($r[6] ?? ''));
                $pes     = trim((string)($r[7] ?? ''));
                $mailref = trim((string)($r[8] ?? ''));
                $status  = trim((string)($r[9] ?? '')) ?: 'Need to Assign';
                $pubdt   = trim((string)($r[10] ?? ''));
                $proc    = trim((string)($r[11] ?? '')) ?: 'JATS';
                $img_u   = trim((string)($r[12] ?? ''));
                $eq_u    = trim((string)($r[13] ?? ''));
                $ref_u   = trim((string)($r[14] ?? ''));
                $cnt_u   = trim((string)($r[15] ?? ''));
                $qc_u    = trim((string)($r[16] ?? ''));
                $des_dt  = parseFlexDate($r[17] ?? '');
                $tat     = trim((string)($r[18] ?? ''));
                $billed  = trim((string)($r[19] ?? ''));

                $st->bind_param("sssssisssssssssssssss", $rec_dt, $journal, $yvi, $pubcode, $issn, $pages, $path, $pes, $mailref, $status, $pubdt, $proc, $img_u, $eq_u, $ref_u, $cnt_u, $qc_u, $des_dt, $tat, $billed, $current_user);
                if ($st->execute()) {
                    $imported++;
                }
            }
            $st->close();
        }
        header("Location: wk_jats_process.php?msg=" . urlencode("Imported {$imported} WK JATS job(s) successfully.") . "&type=success");
        exit;
    }
}

// Auto-sync active entries from pubcode master into wk_jats_jobs (without touching pubcode.php)
$chk_pc = $mysqli->query("SHOW TABLES LIKE 'pubcode'");
if ($chk_pc && $chk_pc->num_rows > 0) {
    $sync_sql = "INSERT IGNORE INTO wk_jats_jobs (pubcode_id, rec_date, journal_name, pubcode, pages, path, pes, status, process_type, created_by)
                 SELECT p.journal_id, COALESCE(DATE(p.created_date), CURDATE()), p.journal_name, p.pubcode,
                        COALESCE(p.avg_pages_per_issue, 0), COALESCE(p.url, ''), COALESCE(p.new_pe, ''),
                        'Need to Assign', 'JATS', ?
                 FROM pubcode p
                 WHERE p.status = 'Active'";
    $st_sync = $mysqli->prepare($sync_sql);
    if ($st_sync) {
        $st_sync->bind_param("s", $current_user);
        $st_sync->execute();
        $st_sync->close();
    }
}

// =========================================================================
// FILTERS & FETCH RECORDS
// =========================================================================
$f_search     = trim($_GET['search'] ?? '');
$f_process    = trim($_GET['process'] ?? '');
$f_status     = trim($_GET['status'] ?? '');
$f_month      = trim($_GET['month'] ?? '');
$f_start_date = trim($_GET['start_date'] ?? '');
$f_end_date   = trim($_GET['end_date'] ?? '');

$where = ["is_deleted = 0"];
$params = [];
$types = "";

if ($f_search !== '') {
    $where[] = "(journal_name LIKE ? OR pubcode LIKE ? OR issn LIKE ? OR mail_reference LIKE ? OR pes LIKE ?)";
    $like = "%{$f_search}%";
    array_push($params, $like, $like, $like, $like, $like);
    $types .= "sssss";
}
if ($f_process !== '') {
    $where[] = "process_type = ?";
    $params[] = $f_process;
    $types .= "s";
}
if ($f_status !== '') {
    $where[] = "status = ?";
    $params[] = $f_status;
    $types .= "s";
}
if ($f_month !== '') {
    $where[] = "DATE_FORMAT(rec_date, '%Y-%m') = ?";
    $params[] = $f_month;
    $types .= "s";
}
if ($f_start_date !== '' && $f_end_date !== '') {
    $where[] = "rec_date BETWEEN ? AND ?";
    $params[] = $f_start_date;
    $params[] = $f_end_date;
    $types .= "ss";
}

$sql = "SELECT * FROM wk_jats_jobs WHERE " . implode(" AND ", $where) . " ORDER BY rec_date DESC, id DESC";
$jobs = [];
$st_list = $mysqli->prepare($sql);
if ($st_list) {
    if ($types !== '') {
        $st_list->bind_param($types, ...$params);
    }
    $st_list->execute();
    $jobs = $st_list->get_result()->fetch_all(MYSQLI_ASSOC);
    $st_list->close();
}

// KPI Counters
$kpi_total     = count($jobs);
$kpi_assign    = 0;
$kpi_progress  = 0;
$kpi_completed = 0;
$kpi_billed    = 0;
foreach ($jobs as $jb) {
    $st_l = strtolower(trim((string)($jb['status'] ?? '')));
    if (in_array($st_l, ['uploaded', 'completed', 'despatched'], true)) {
        $kpi_completed++;
    } elseif (in_array($st_l, ['in progress', 'in-process', 'inprocess'], true)) {
        $kpi_progress++;
    } else {
        $kpi_assign++;
    }
    if (trim((string)($jb['billed'] ?? '')) !== '' && strtolower(trim((string)$jb['billed'])) !== 'no') {
        $kpi_billed++;
    }
}

$pageTitle = "WK JATS Process";
$currentPage = "wk_jats_process.php";
require 'header.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>WK JATS Process</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background-color: #f4f6f9; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; font-size: 12.5px; }
        .main-content { margin-top: 72px; padding: 15px 1.2%; }
        .page-title-container {
            background-color: #6c757d; color: #fff; padding: 12px 20px; border-radius: 10px;
            margin-bottom: 14px; display: flex; align-items: center; justify-content: space-between;
            flex-wrap: wrap; gap: 10px; box-shadow: 0 2px 6px rgba(0,0,0,0.08);
        }
        @keyframes wkCardBounce {
            0% { transform: translateY(0); }
            30% { transform: translateY(-7px); }
            55% { transform: translateY(-2px); }
            80% { transform: translateY(-4px); }
            100% { transform: translateY(-3px); }
        }
        .kpi-strip { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 10px; margin-bottom: 14px; }
        .kpi-box {
            background: #fff; border-radius: 8px; padding: 10px 14px; display: flex; align-items: center; gap: 12px;
            border-left: 4px solid #6366f1; box-shadow: 0 2px 6px rgba(0,0,0,0.05);
            transition: transform 0.25s ease-out, box-shadow 0.25s ease-out; cursor: pointer;
        }
        .kpi-box:hover {
            animation: wkCardBounce 0.45s ease-in-out forwards;
            box-shadow: 0 10px 22px rgba(0,0,0,0.14);
        }
        .kpi-icon {
            width: 38px; height: 38px; border-radius: 8px; display: flex; align-items: center; justify-content: center;
            color: #fff; font-size: 15px; flex-shrink: 0;
            transition: transform 0.25s ease;
        }
        .kpi-box:hover .kpi-icon { transform: scale(1.12); }
        .filter-card { background: #fff; border-radius: 10px; padding: 12px 16px; margin-bottom: 14px; box-shadow: 0 2px 6px rgba(0,0,0,0.04); border: 1px solid #e2e8f0; }
        .table-card { background: #fff; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); border: 1px solid #e2e8f0; overflow: hidden; }
        .table-scroll { max-height: 620px; overflow: auto; }
        #wkJatsTable { border-collapse: separate; border-spacing: 0; width: 100%; font-size: 11.5px; }
        #wkJatsTable thead th {
            position: sticky; top: 0; z-index: 5; background: #5a6268; color: #fff;
            text-align: center; vertical-align: middle; font-weight: 700; padding: 8px 6px;
            border: 1px solid #495057; white-space: nowrap; font-size: 11px;
        }
        #wkJatsTable tbody td {
            padding: 6px 6px; vertical-align: middle; text-align: center;
            border: 1px solid #dee2e6; white-space: nowrap;
        }
        .bg-cell-assigned { background-color: #fff3cd !important; color: #664d03 !important; font-weight: 600; }
        .bg-cell-completed { background-color: #16a34a !important; color: #ffffff !important; font-weight: 600; }
        .act-col { position: sticky; right: 0; z-index: 3; background: #fff; border-left: 2px solid #cbd5e1 !important; }
        #wkJatsTable thead th.act-col { z-index: 6; background: #5a6268; }
    </style>
</head>
<body>

<div class="main-content">
    <div class="page-title-container">
        <div>
            <h5 class="mb-0 fw-bold"><i class="fas fa-sitemap me-2"></i>WK JATS Process</h5>
        </div>
        <div class="d-flex align-items-center gap-2">
            <button type="button" class="btn btn-success btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#importModal">
                <i class="fas fa-file-excel me-1"></i> Import Excel
            </button>
            <a href="wk_jats_process.php" class="btn btn-secondary btn-sm fw-semibold">
                <i class="fas fa-sync-alt me-1"></i> Refresh
            </a>
        </div>
    </div>

    <?php if ($flash_msg !== ''): ?>
        <div class="alert alert-<?= h($flash_type) ?> alert-dismissible fade show py-2" role="alert">
            <?= h($flash_msg) ?>
            <button type="button" class="btn-close py-2" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- KPI Strip -->
    <div class="kpi-strip">
        <div class="kpi-box" style="border-left-color:#6366f1;">
            <div class="kpi-icon" style="background:#6366f1;"><i class="fas fa-list-ul"></i></div>
            <div><div class="text-muted fw-bold" style="font-size:10px;">TOTAL RECORDS</div><div class="fs-5 fw-bold"><?= $kpi_total ?></div></div>
        </div>
        <div class="kpi-box" style="border-left-color:#f59e0b;">
            <div class="kpi-icon" style="background:#f59e0b;"><i class="fas fa-clock"></i></div>
            <div><div class="text-muted fw-bold" style="font-size:10px;">NEED TO ASSIGN</div><div class="fs-5 fw-bold"><?= $kpi_assign ?></div></div>
        </div>
        <div class="kpi-box" style="border-left-color:#0ea5e9;">
            <div class="kpi-icon" style="background:#0ea5e9;"><i class="fas fa-spinner"></i></div>
            <div><div class="text-muted fw-bold" style="font-size:10px;">IN PROGRESS</div><div class="fs-5 fw-bold"><?= $kpi_progress ?></div></div>
        </div>
        <div class="kpi-box" style="border-left-color:#16a34a;">
            <div class="kpi-icon" style="background:#16a34a;"><i class="fas fa-check-circle"></i></div>
            <div><div class="text-muted fw-bold" style="font-size:10px;">COMPLETED / UPLOADED</div><div class="fs-5 fw-bold"><?= $kpi_completed ?></div></div>
        </div>
        <div class="kpi-box" style="border-left-color:#8b5cf6;">
            <div class="kpi-icon" style="background:#8b5cf6;"><i class="fas fa-file-invoice-dollar"></i></div>
            <div><div class="text-muted fw-bold" style="font-size:10px;">BILLED JOBS</div><div class="fs-5 fw-bold"><?= $kpi_billed ?></div></div>
        </div>
    </div>

    <!-- Filter Bar -->
    <div class="filter-card">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-3">
                <input type="text" name="search" class="form-control form-control-sm" value="<?= h($f_search) ?>" placeholder="Search Journal, Pubcode, ISSN, PE's, Mail Ref...">
            </div>
            <div class="col-md-2">
                <select name="process" class="form-select form-select-sm">
                    <option value="">All Processes</option>
                    <?php foreach (['JATS', 'SSR JATS', 'DOAJ', 'OCR JATS', 'AOP JATS', 'PMC JATS'] as $pr): ?>
                        <option value="<?= h($pr) ?>" <?= $f_process === $pr ? 'selected' : '' ?>><?= h($pr) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Status</option>
                    <?php foreach (['Need to Assign', 'In Progress', 'Uploaded', 'Completed'] as $stOpt): ?>
                        <option value="<?= h($stOpt) ?>" <?= $f_status === $stOpt ? 'selected' : '' ?>><?= h($stOpt) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-1">
                <input type="month" name="month" class="form-control form-control-sm" value="<?= h($f_month) ?>" title="Filter by Month">
            </div>
            <div class="col-md-1">
                <input type="date" name="start_date" class="form-control form-control-sm" value="<?= h($f_start_date) ?>" title="Start Date">
            </div>
            <div class="col-md-1">
                <input type="date" name="end_date" class="form-control form-control-sm" value="<?= h($f_end_date) ?>" title="End Date">
            </div>
            <div class="col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-primary btn-sm flex-grow-1"><i class="fas fa-filter me-1"></i> Apply Filters</button>
                <a href="wk_jats_process.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-undo"></i> Reset</a>
            </div>
        </form>
    </div>

    <!-- Table -->
    <div class="table-card">
        <div class="table-scroll">
            <table id="wkJatsTable" class="table table-bordered table-hover mb-0">
                <thead>
                    <tr>
                        <th>S.NO</th>
                        <th>REC. DATE</th>
                        <th>JOURNAL</th>
                        <th>YEAR_VOLUME_ISSUE</th>
                        <th>PUBCODE</th>
                        <th>ISSN</th>
                        <th>PAGES</th>
                        <th>PATH</th>
                        <th>PE'S</th>
                        <th>MAIL REFERENCE</th>
                        <th>STATUS</th>
                        <th>PUBLISHED DATE</th>
                        <th>PROCESS</th>
                        <th>IMAGE</th>
                        <th>EQ/PERMALINK</th>
                        <th>REFERENCE</th>
                        <th>CONTENT</th>
                        <th>QC</th>
                        <th>DES. DATE</th>
                        <th>TAT</th>
                        <th>BILLED</th>
                        <th class="act-col">ACT.</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($jobs)): ?>
                        <tr>
                            <td colspan="22" class="text-center py-4 text-muted">
                                <i class="fas fa-inbox fa-2x mb-2 d-block"></i>
                                No WK JATS jobs found. Click <strong>Add New Job</strong> or <strong>Import Excel</strong> to get started.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php $sno = 1; foreach ($jobs as $row):
                            $rowJson = htmlspecialchars(json_encode($row), ENT_QUOTES, 'UTF-8');
                        ?>
                        <tr>
                            <td class="fw-bold"><?= $sno++ ?></td>
                            <td><?= formatShortDate($row['rec_date']) ?></td>
                            <td class="text-start fw-semibold"><?= h($row['journal_name']) ?: '—' ?></td>
                            <td><?= h($row['year_volume_issue']) ?: '—' ?></td>
                            <td><span class="badge bg-light text-dark border"><?= h($row['pubcode']) ?: '—' ?></span></td>
                            <td><?= h($row['issn']) ?: '—' ?></td>
                            <td class="fw-bold"><?= (int)$row['pages'] ?></td>
                            <td class="text-start" style="max-width:160px; overflow:hidden; text-overflow:ellipsis;" title="<?= h($row['path']) ?>"><?= h($row['path']) ?: '—' ?></td>
                            <td><?= h($row['pes']) ?: '—' ?></td>
                            <td class="text-start" style="max-width:180px; overflow:hidden; text-overflow:ellipsis;" title="<?= h($row['mail_reference']) ?>"><?= h($row['mail_reference']) ?: '—' ?></td>
                            <td>
                                <?php
                                $stBadge = 'bg-secondary';
                                $stLow = strtolower(trim((string)$row['status']));
                                if (in_array($stLow, ['uploaded', 'completed'], true)) $stBadge = 'bg-success';
                                elseif (in_array($stLow, ['in progress', 'in-process', 'inprocess'], true)) $stBadge = 'bg-primary';
                                elseif ($stLow === 'need to assign') $stBadge = 'bg-warning text-dark';
                                ?>
                                <span class="badge <?= $stBadge ?>"><?= h($row['status']) ?></span>
                            </td>
                            <td><?= h($row['published_date']) ?: '—' ?></td>
                            <td><span class="badge bg-info text-dark"><?= h($row['process_type']) ?: '—' ?></span></td>
                            <td class="<?= getStageBadgeClass($row['image_user']) ?>"><?= h($row['image_user']) ?: '—' ?></td>
                            <td class="<?= getStageBadgeClass($row['eq_permalink_user']) ?>"><?= h($row['eq_permalink_user']) ?: '—' ?></td>
                            <td class="<?= getStageBadgeClass($row['reference_user']) ?>"><?= h($row['reference_user']) ?: '—' ?></td>
                            <td class="<?= getStageBadgeClass($row['content_user']) ?>"><?= h($row['content_user']) ?: '—' ?></td>
                            <td class="<?= getStageBadgeClass($row['qc_user']) ?>"><?= h($row['qc_user']) ?: '—' ?></td>
                            <td><?= formatShortDate($row['des_date']) ?></td>
                            <td><?= h($row['tat']) !== '' ? h($row['tat']) : '—' ?></td>
                            <td><?= h($row['billed']) !== '' ? h($row['billed']) : '—' ?></td>
                            <td class="act-col">
                                <div class="d-inline-flex align-items-center gap-2">
                                    <button type="button" class="btn btn-sm p-0 border-0 bg-transparent" style="color:#0d6efd;" title="Edit" onclick='openEditModal(<?= $rowJson ?>)'>
                                        <i class="fas fa-edit" style="font-size:14px;"></i>
                                    </button>
                                    <button type="button" class="btn btn-sm p-0 border-0 bg-transparent" style="color:#dc3545;" title="Delete" onclick="openDeleteModal(<?= (int)$row['id'] ?>, '<?= h(addslashes($row['journal_name'] ?? '')) ?>')">
                                        <i class="fas fa-trash-alt" style="font-size:14px;"></i>
                                    </button>
                                    <?php if ($can_assign): ?>
                                    <button type="button" class="btn btn-sm py-0 px-2 shadow-sm" style="background-color:#ffc107 !important; border-color:#ffc107 !important; color:#000000 !important; border-radius:6px;" title="Assign TM" onclick='openAssignModal(<?= $rowJson ?>)'>
                                        <i class="fas fa-user-tag" style="color:#000000 !important;"></i>
                                    </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Add / Edit Job Modal -->
<div class="modal fade" id="jobModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="POST" class="modal-content">
            <input type="hidden" name="action" value="save_job">
            <input type="hidden" name="id" id="job_id" value="0">
            <div class="modal-header bg-dark text-white py-2">
                <h6 class="modal-title mb-0" id="jobModalTitle">Add New WK JATS Job</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-2">
                    <div class="col-md-4"><label class="form-label fw-semibold mb-0">Rec. Date</label><input type="date" name="rec_date" id="f_rec_date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>"></div>
                    <div class="col-md-4"><label class="form-label fw-semibold mb-0">Journal *</label><input type="text" name="journal_name" id="f_journal_name" class="form-control form-control-sm" required></div>
                    <div class="col-md-4"><label class="form-label fw-semibold mb-0">Year_Volume_Issue</label><input type="text" name="year_volume_issue" id="f_year_volume_issue" class="form-control form-control-sm"></div>
                    <div class="col-md-3"><label class="form-label fw-semibold mb-0">Pubcode</label><input type="text" name="pubcode" id="f_pubcode" class="form-control form-control-sm"></div>
                    <div class="col-md-3"><label class="form-label fw-semibold mb-0">ISSN</label><input type="text" name="issn" id="f_issn" class="form-control form-control-sm"></div>
                    <div class="col-md-3"><label class="form-label fw-semibold mb-0">Pages</label><input type="number" name="pages" id="f_pages" class="form-control form-control-sm" value="0"></div>
                    <div class="col-md-3"><label class="form-label fw-semibold mb-0">PE's</label><input type="text" name="pes" id="f_pes" class="form-control form-control-sm"></div>
                    <div class="col-md-6"><label class="form-label fw-semibold mb-0">Path</label><input type="text" name="path" id="f_path" class="form-control form-control-sm"></div>
                    <div class="col-md-6"><label class="form-label fw-semibold mb-0">Mail Reference</label><input type="text" name="mail_reference" id="f_mail_reference" class="form-control form-control-sm"></div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold mb-0">Process</label>
                        <select name="process_type" id="f_process_type" class="form-select form-select-sm">
                            <?php foreach (['JATS', 'SSR JATS', 'DOAJ', 'OCR JATS', 'AOP JATS', 'PMC JATS'] as $pr): ?>
                                <option value="<?= h($pr) ?>"><?= h($pr) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold mb-0">Status</label>
                        <select name="status" id="f_status" class="form-select form-select-sm">
                            <?php foreach (['Need to Assign', 'In Progress', 'Uploaded', 'Completed'] as $stOpt): ?>
                                <option value="<?= h($stOpt) ?>"><?= h($stOpt) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4"><label class="form-label fw-semibold mb-0">Published Date</label><input type="text" name="published_date" id="f_published_date" class="form-control form-control-sm" placeholder="e.g., 26th November 2026"></div>
                    <div class="col-md-4"><label class="form-label fw-semibold mb-0">Des. Date</label><input type="date" name="des_date" id="f_des_date" class="form-control form-control-sm"></div>
                    <div class="col-md-4"><label class="form-label fw-semibold mb-0">TAT</label><input type="text" name="tat" id="f_tat" class="form-control form-control-sm"></div>
                    <div class="col-md-4"><label class="form-label fw-semibold mb-0">Billed</label><input type="text" name="billed" id="f_billed" class="form-control form-control-sm"></div>
                </div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-save me-1"></i> Save Job</button>
            </div>
        </form>
    </div>
</div>

<!-- Assign TM Modal -->
<div class="modal fade" id="assignModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" class="modal-content">
            <input type="hidden" name="action" value="assign_tm">
            <input type="hidden" name="id" id="assign_job_id" value="0">
            <div class="modal-header bg-warning text-dark py-2">
                <h6 class="modal-title mb-0 fw-bold"><i class="fas fa-user-plus me-2"></i>Assign Team Members - <span id="assignJobTitle"></span></h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <datalist id="wkEmpDatalist">
                    <option value="N/A">
                    <?php foreach ($emp_list as $em): ?>
                        <option value="<?= h($em['name']) ?> (<?= h($em['username']) ?>)">
                    <?php endforeach; ?>
                </datalist>
                <div class="mb-2"><label class="form-label fw-semibold mb-0">Image</label><input type="text" name="image_user" id="a_image_user" list="wkEmpDatalist" class="form-control form-control-sm" placeholder="e.g., Saranya 11/26"></div>
                <div class="mb-2"><label class="form-label fw-semibold mb-0">EQ / Permalink</label><input type="text" name="eq_permalink_user" id="a_eq_permalink_user" list="wkEmpDatalist" class="form-control form-control-sm"></div>
                <div class="mb-2"><label class="form-label fw-semibold mb-0">Reference</label><input type="text" name="reference_user" id="a_reference_user" list="wkEmpDatalist" class="form-control form-control-sm"></div>
                <div class="mb-2"><label class="form-label fw-semibold mb-0">Content</label><input type="text" name="content_user" id="a_content_user" list="wkEmpDatalist" class="form-control form-control-sm"></div>
                <div class="mb-2"><label class="form-label fw-semibold mb-0">QC</label><input type="text" name="qc_user" id="a_qc_user" list="wkEmpDatalist" class="form-control form-control-sm"></div>
                <div class="mb-2">
                    <label class="form-label fw-semibold mb-0">Update Status</label>
                    <select name="assign_status" id="a_assign_status" class="form-select form-select-sm">
                        <option value="In Progress">In Progress</option>
                        <option value="Need to Assign">Need to Assign</option>
                        <option value="Uploaded">Uploaded</option>
                        <option value="Completed">Completed</option>
                    </select>
                </div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-warning btn-sm fw-bold">Save Assignment</button>
            </div>
        </form>
    </div>
</div>

<!-- Delete Modal -->
<div class="modal fade" id="deleteModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-sm">
        <form method="POST" class="modal-content">
            <input type="hidden" name="action" value="delete_job">
            <input type="hidden" name="id" id="del_job_id" value="0">
            <div class="modal-header bg-danger text-white py-2">
                <h6 class="modal-title mb-0">Confirm Delete</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                Are you sure you want to delete <strong id="delJobName"></strong>?
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-danger btn-sm">Delete</button>
            </div>
        </form>
    </div>
</div>

<!-- Import Excel Modal -->
<div class="modal fade" id="importModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" id="importExcelForm" class="modal-content">
            <input type="hidden" name="action" value="import_excel_json">
            <input type="hidden" name="rows_json" id="import_rows_json" value="[]">
            <div class="modal-header bg-success text-white py-2">
                <h6 class="modal-title mb-0"><i class="fas fa-file-excel me-2"></i>Import WK JATS Excel</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-semibold">Select Excel / CSV File (.xlsx, .xls, .csv)</label>
                    <input type="file" id="importExcelInput" class="form-control form-control-sm" accept=".xlsx,.xls,.csv" required>
                </div>
                <div class="alert alert-light border small mb-2">
                    <strong>Expected Columns:</strong> Rec. Date, Journal, Year_Volume_Issue, Pubcode, ISSN, Pages, Path, PE's, Mail Reference, Status, Published Date, Process, Image, EQ/Permalink, Reference, Content, QC, Des. Date, TAT, Billed
                </div>
                <a href="wk_jats_process.php?action=download_sample" class="btn btn-sm btn-outline-primary">
                    <i class="fas fa-download me-1"></i> Download Sample Excel
                </a>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-success btn-sm"><i class="fas fa-upload me-1"></i> Import</button>
            </div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.sheetjs.com/xlsx-0.20.3/package/dist/xlsx.full.min.js"></script>
<script>
function openAddModal() {
    document.getElementById('jobModalTitle').textContent = 'Add New WK JATS Job';
    document.getElementById('job_id').value = 0;
    document.getElementById('f_rec_date').value = '<?= date('Y-m-d') ?>';
    ['journal_name','year_volume_issue','pubcode','issn','path','pes','mail_reference','published_date','des_date','tat','billed'].forEach(f => {
        document.getElementById('f_' + f).value = '';
    });
    document.getElementById('f_pages').value = 0;
    document.getElementById('f_process_type').value = 'JATS';
    document.getElementById('f_status').value = 'Need to Assign';
    new bootstrap.Modal(document.getElementById('jobModal')).show();
}

function openEditModal(row) {
    document.getElementById('jobModalTitle').textContent = 'Edit WK JATS Job';
    document.getElementById('job_id').value = row.id || 0;
    document.getElementById('f_rec_date').value = row.rec_date || '';
    document.getElementById('f_journal_name').value = row.journal_name || '';
    document.getElementById('f_year_volume_issue').value = row.year_volume_issue || '';
    document.getElementById('f_pubcode').value = row.pubcode || '';
    document.getElementById('f_issn').value = row.issn || '';
    document.getElementById('f_pages').value = row.pages || 0;
    document.getElementById('f_path').value = row.path || '';
    document.getElementById('f_pes').value = row.pes || '';
    document.getElementById('f_mail_reference').value = row.mail_reference || '';
    document.getElementById('f_process_type').value = row.process_type || 'JATS';
    document.getElementById('f_status').value = row.status || 'Need to Assign';
    document.getElementById('f_published_date').value = row.published_date || '';
    document.getElementById('f_des_date').value = row.des_date || '';
    document.getElementById('f_tat').value = row.tat || '';
    document.getElementById('f_billed').value = row.billed || '';
    new bootstrap.Modal(document.getElementById('jobModal')).show();
}

function openAssignModal(row) {
    document.getElementById('assign_job_id').value = row.id || 0;
    document.getElementById('assignJobTitle').textContent = row.journal_name || row.pubcode || ('#' + row.id);
    document.getElementById('a_image_user').value = row.image_user || '';
    document.getElementById('a_eq_permalink_user').value = row.eq_permalink_user || '';
    document.getElementById('a_reference_user').value = row.reference_user || '';
    document.getElementById('a_content_user').value = row.content_user || '';
    document.getElementById('a_qc_user').value = row.qc_user || '';
    document.getElementById('a_assign_status').value = row.status || 'In Progress';
    new bootstrap.Modal(document.getElementById('assignModal')).show();
}

function openDeleteModal(id, name) {
    document.getElementById('del_job_id').value = id;
    document.getElementById('delJobName').textContent = name || ('Job #' + id);
    new bootstrap.Modal(document.getElementById('deleteModal')).show();
}

document.getElementById('importExcelForm').addEventListener('submit', async function(e) {
    e.preventDefault();
    const fileInput = document.getElementById('importExcelInput');
    if (!fileInput.files.length) return;
    if (typeof XLSX === 'undefined') {
        alert('Excel library failed to load.');
        return;
    }
    const buf = await fileInput.files[0].arrayBuffer();
    const wb = XLSX.read(buf, { type: 'array' });
    const firstSheet = wb.Sheets[wb.SheetNames[0]];
    const rows = XLSX.utils.sheet_to_json(firstSheet, { header: 1, raw: true, defval: '' });
    document.getElementById('import_rows_json').value = JSON.stringify(rows);
    this.submit();
});
</script>
</body>
</html>
