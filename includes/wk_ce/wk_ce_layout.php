<?php
/**
 * Shared WK-CE Layout, Sub-Navbar, Styles & Employee Helper
 * Used by both Team_Lead/wk_ce*.php and wk_ce_executives/wk_ce*.php
 */
if (!function_exists('wk_h')) {
    function wk_h($s) {
        return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    }
}

$wk_ce_page = basename($_SERVER['PHP_SELF'] ?? 'wk_ce.php');
$wk_ce_is_tl = $wk_ce_is_tl ?? false;

// Load all active employees from employee_master
$wk_employees = [];
$wk_emp_map = [];
if (isset($mysqli) && $mysqli instanceof mysqli) {
    $emp_res = @$mysqli->query("SELECT employee_username, employee_name FROM employee_master WHERE status = 'Active' ORDER BY employee_name ASC");
    if ($emp_res) {
        while ($er = $emp_res->fetch_assoc()) {
            $u = trim((string)($er['employee_username'] ?? ''));
            $n = trim((string)($er['employee_name'] ?? ''));
            if ($u !== '') {
                $wk_employees[] = ['username' => $u, 'name' => $n ?: $u];
                $wk_emp_map[$u] = $n ?: $u;
            }
        }
    }
}

$ce_jobs_pages = [
    'wk_ce_summary.php',
    'wk_ce_process.php',
    'wk_ce_status.php',
    'wk_ce_queries.php',
    'wk_ce_upload.php',
    'wk_ce_notifications.php',
];
$is_ce_jobs_active = in_array($wk_ce_page, $ce_jobs_pages, true);
$is_reports_active = ($wk_ce_page === 'wk_client_report.php');

// Shared dropdown options across WK-CE sheets
$wk_remarks_options = [
    'Hold',
    'Ignore',
    'Query',
    'Query - Mail sent',
    'Query Resolved',
    'Hold Released',
    'Chk mail',
    'Chk new ins',
    'Notification mail not rcvd',
    'New source',
    'New FP',
    'New source/FP',
    'Notification through mail',
    'New zip file',
    'Offline',
    'Editorial',
    'Revised File',
    'Reprocess',
    'Raise query for unnumber ref',
    'APA Style Ref',
    'Able to download',
    'Abstract file',
];
$wk_jow_mail_options = ['Mail', 'JOW', 'JOW+Mail'];
$wk_process_options  = ['TE+CE', 'TE Only'];
$wk_us_uk_options    = ['US', 'UK'];
$wk_status_options   = ['Uploaded', 'Uploaded - Mail', 'Uploaded - FTP'];

if (!function_exists('wk_calc_tat_days')) {
    /**
     * Calculate TAT in days: targetDate - (revisedDate ?: recDate).
     */
    function wk_calc_tat_days($targetDate, $recDate, $revDate = '') {
        $base = trim((string)$revDate) !== '' ? trim((string)$revDate) : trim((string)$recDate);
        $tgt  = trim((string)$targetDate);
        if ($base === '' || $tgt === '') return '';
        $t1 = strtotime($base);
        $t2 = strtotime($tgt);
        if ($t1 === false || $t2 === false) return '';
        return (int)round(($t2 - $t1) / 86400);
    }
}

if (!function_exists('wk_extract_journal_from_article')) {
    /**
     * Extract journal name/code prefix from an Article ID (e.g. "ijves_216_26" -> "ijves").
     */
    function wk_extract_journal_from_article($articleId): string {
        $art = trim((string)$articleId);
        if ($art === '') return '';
        if (strpos($art, '_') !== false) {
            $part = trim(explode('_', $art, 2)[0]);
            if ($part !== '') return $part;
        }
        if (preg_match('/^([A-Za-z]+)/', $art, $m)) {
            return $m[1];
        }
        return '';
    }
}

// Ensure wk_ce_jobs table exists for CE Process <-> CE Queries flow
if (isset($mysqli) && $mysqli instanceof mysqli) {
    $mysqli->query("CREATE TABLE IF NOT EXISTS `wk_ce_jobs` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `rec_date` VARCHAR(20) NOT NULL DEFAULT '',
        `rev_date` VARCHAR(20) NOT NULL DEFAULT '',
        `journal` VARCHAR(150) NOT NULL DEFAULT '',
        `article_id` VARCHAR(150) NOT NULL DEFAULT '',
        `jow_mail` VARCHAR(50) NOT NULL DEFAULT 'Mail',
        `wk_pe` VARCHAR(100) NOT NULL DEFAULT '',
        `process` VARCHAR(50) NOT NULL DEFAULT 'TE+CE',
        `us_uk` VARCHAR(20) NOT NULL DEFAULT 'US',
        `remarks` VARCHAR(150) NOT NULL DEFAULT '',
        `notes` TEXT,
        `notes_file` VARCHAR(255) NOT NULL DEFAULT '',
        `priority` VARCHAR(100) NOT NULL DEFAULT '',
        `ref_cnt` VARCHAR(30) NOT NULL DEFAULT '',
        `tbl_cnt` VARCHAR(30) NOT NULL DEFAULT '',
        `fm_cnt` VARCHAR(30) NOT NULL DEFAULT '',
        `content_wc` VARCHAR(30) NOT NULL DEFAULT '',
        `ce_wc` VARCHAR(30) NOT NULL DEFAULT '',
        `fqa_cnt` VARCHAR(30) NOT NULL DEFAULT '',
        `le_wc` VARCHAR(30) NOT NULL DEFAULT '',
        `le_fqa_wc` VARCHAR(30) NOT NULL DEFAULT '',
        `final_wc` VARCHAR(30) NOT NULL DEFAULT '',
        `status` VARCHAR(100) NOT NULL DEFAULT '',
        `uploaded_by` VARCHAR(150) NOT NULL DEFAULT '',
        `uploaded_dt` VARCHAR(20) NOT NULL DEFAULT '',
        `emp` VARCHAR(150) NOT NULL DEFAULT '',
        `time_info` VARCHAR(150) NOT NULL DEFAULT '',
        `stage_status` VARCHAR(50) NOT NULL DEFAULT 'Need to Assign',
        `stage_data` TEXT NULL,
        `is_query` TINYINT(1) NOT NULL DEFAULT 0,
        `is_uploaded` TINYINT(1) NOT NULL DEFAULT 0,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $sdChk = $mysqli->query("SHOW COLUMNS FROM `wk_ce_jobs` LIKE 'stage_data'");
    if ($sdChk && $sdChk->num_rows === 0) {
        @$mysqli->query("ALTER TABLE `wk_ce_jobs` ADD COLUMN `stage_data` TEXT NULL AFTER `stage_status`");
    }
    $upChk = $mysqli->query("SHOW COLUMNS FROM `wk_ce_jobs` LIKE 'is_uploaded'");
    if ($upChk && $upChk->num_rows === 0) {
        @$mysqli->query("ALTER TABLE `wk_ce_jobs` ADD COLUMN `is_uploaded` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_query`");
    }

    $cntChk = $mysqli->query("SELECT COUNT(*) AS cnt FROM `wk_ce_jobs`");
    if ($cntChk && ($cntRow = $cntChk->fetch_assoc()) && (int)$cntRow['cnt'] === 0) {
        $todayStr = date('Y-m-d');
        $seedStmt = $mysqli->prepare("INSERT INTO `wk_ce_jobs`
            (`rec_date`, `rev_date`, `journal`, `article_id`, `jow_mail`, `wk_pe`, `process`, `us_uk`, `remarks`, `notes`, `ref_cnt`, `tbl_cnt`, `fm_cnt`, `content_wc`, `ce_wc`, `fqa_cnt`, `le_wc`, `le_fqa_wc`, `final_wc`, `status`, `uploaded_by`, `uploaded_dt`, `emp`, `time_info`, `stage_status`, `is_query`)
            VALUES
            (?, '', 'IJMY', 'IJMY_68_25', 'Mail', 'Kavita', 'TE+CE', 'US', 'New source', '', '70', '5', '10', '3500', '3500', '1', '3500', '3500', '4000', 'Uploaded', 'Saranya', ?, 'V. Dharani (TPS058)', '14/12/2026 St: 05:25 PM En: 6:15 PM', 'In Process', 0),
            (?, '', 'IJMY', 'IJMY_46_25', 'Mail', 'Kavita', 'TE+CE', 'US', 'Query', 'Mail', '', '', '', '', '', '', '', '', '', '', '', '', '', '', 'Need to Assign', 0)");
        if ($seedStmt) {
            $seedStmt->bind_param("sss", $todayStr, $todayStr, $todayStr);
            $seedStmt->execute();
            $seedStmt->close();
        }
    }
}

if (!function_exists('wk_handle_note_upload')) {
    function wk_handle_note_upload(array $file): string {
        if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            return '';
        }
        $uploadDir = __DIR__ . '/../../uploads/wk_ce_notes';
        if (!is_dir($uploadDir)) {
            @mkdir($uploadDir, 0775, true);
        }
        $orig = basename((string)($file['name'] ?? 'attachment'));
        $safe = preg_replace('/[^A-Za-z0-9._-]/', '_', $orig);
        $destName = time() . '_' . mt_rand(100, 999) . '_' . $safe;
        if (@move_uploaded_file($file['tmp_name'], $uploadDir . '/' . $destName)) {
            return $destName;
        }
        return '';
    }
}
?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css"/>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"/>
<style>
.wk-ce-subnav {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 6px 14px;
    margin-bottom: 14px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 8px;
    box-shadow: 0 2px 6px rgba(15, 23, 42, 0.04);
}
.wk-ce-brand {
    font-weight: 700;
    font-size: 0.95rem;
    color: #334155;
    display: flex;
    align-items: center;
    gap: 8px;
}
.wk-ce-nav-links {
    display: flex;
    align-items: center;
    gap: 6px;
    flex-wrap: wrap;
}
.wk-ce-nav-btn {
    font-size: 0.82rem;
    font-weight: 600;
    padding: 6px 12px;
    border-radius: 7px;
    color: #475569;
    text-decoration: none;
    border: 1px solid transparent;
    transition: all 0.15s ease;
    background: transparent;
}
.wk-ce-nav-btn:hover {
    background: #f1f5f9;
    color: #0f172a;
}
.wk-ce-nav-btn.active {
    background: #475569;
    color: #ffffff !important;
}
.wk-ce-header-bar {
    background: #6c757d;
    color: #ffffff !important;
    padding: 12px 18px;
    border-radius: 10px;
    margin-bottom: 16px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 10px;
}
html body .wk-ce-header-bar h4,
html body .wk-ce-header-bar h5 {
    margin: 0;
    font-size: 1.15rem;
    font-weight: 700;
    color: #ffffff !important;
}
html body .wk-ce-header-bar h4 i,
html body .wk-ce-header-bar h5 i {
    color: #ffffff !important;
}
.wk-kpi-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 14px 16px;
    box-shadow: 0 2px 6px rgba(15, 23, 42, 0.04);
    display: flex;
    align-items: center;
    gap: 12px;
    height: 100%;
}
.wk-kpi-icon {
    width: 42px;
    height: 42px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.1rem;
    flex-shrink: 0;
}
.wk-kpi-label {
    font-size: 0.75rem;
    font-weight: 600;
    color: #64748b;
    text-transform: uppercase;
    letter-spacing: 0.03em;
}
.wk-kpi-val {
    font-size: 1.45rem;
    font-weight: 700;
    color: #0f172a;
    line-height: 1.2;
}
.wk-table-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);
    overflow: hidden;
}
.wk-table thead th {
    background: #475569 !important;
    color: #ffffff !important;
    font-size: 0.74rem;
    font-weight: 600;
    text-transform: uppercase;
    white-space: nowrap;
    vertical-align: middle;
    text-align: center;
    padding: 8px 6px;
}
.wk-table tbody td {
    font-size: 0.78rem;
    vertical-align: middle;
    text-align: center;
    padding: 6px;
}
html body table.wk-jobs-table thead th:nth-child(-n+6),
html body table.wk-jobs-table tbody td:nth-child(-n+6) {
    text-align: left !important;
}
.wk-st-inprocess { background-color: #fd7e14 !important; color: #ffffff !important; font-weight: 600; }
.wk-st-completed { background-color: #198754 !important; color: #ffffff !important; font-weight: 600; }
.wk-st-pending   { background-color: #ffc107 !important; color: #212529 !important; font-weight: 600; }
.wk-st-need      { background-color: #0d6efd !important; color: #ffffff !important; font-weight: 600; }
</style>

<div class="container-fluid pt-2 pb-4">
    <?php if (!$wk_ce_is_tl): ?>
    <div class="wk-ce-subnav">
        <div class="wk-ce-brand">
            <span class="badge bg-dark">WK-CE</span>
            <span>Wolters Kluwer — Copyediting</span>
            <span class="badge <?= $wk_ce_is_tl ? 'bg-primary' : 'bg-secondary' ?>"><?= $wk_ce_is_tl ? 'Team Lead' : 'Executive' ?></span>
        </div>
        <div class="wk-ce-nav-links">
            <a href="wk_ce.php" class="wk-ce-nav-btn <?= $wk_ce_page === 'wk_ce.php' ? 'active' : '' ?>">
                <i class="fas fa-tachometer-alt me-1"></i> Dashboard
            </a>

            <div class="dropdown">
                <button class="wk-ce-nav-btn dropdown-toggle <?= $is_ce_jobs_active ? 'active' : '' ?>" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                    <i class="fas fa-briefcase me-1"></i> CE Jobs
                </button>
                <ul class="dropdown-menu shadow-sm">
                    <li><a class="dropdown-item <?= $wk_ce_page === 'wk_ce_summary.php' ? 'active' : '' ?>" href="wk_ce_summary.php"><i class="fas fa-chart-pie me-2"></i>CE Summary</a></li>
                    <li><a class="dropdown-item <?= $wk_ce_page === 'wk_ce_process.php' ? 'active' : '' ?>" href="wk_ce_process.php"><i class="fas fa-tasks me-2"></i>CE Process (Job Entry &amp; Assign)</a></li>
                    <li><a class="dropdown-item <?= $wk_ce_page === 'wk_ce_status.php' ? 'active' : '' ?>" href="wk_ce_status.php"><i class="fas fa-palette me-2"></i>CE Job Status</a></li>
                    <li><a class="dropdown-item <?= $wk_ce_page === 'wk_ce_queries.php' ? 'active' : '' ?>" href="wk_ce_queries.php"><i class="fas fa-question-circle me-2"></i>CE Queries</a></li>
                    <li><a class="dropdown-item <?= $wk_ce_page === 'wk_ce_upload.php' ? 'active' : '' ?>" href="wk_ce_upload.php"><i class="fas fa-cloud-upload-alt me-2"></i>CE Upload</a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item <?= $wk_ce_page === 'wk_ce_notifications.php' ? 'active' : '' ?>" href="wk_ce_notifications.php"><i class="fas fa-bell me-2"></i>CE Notification</a></li>
                </ul>
            </div>

            <div class="dropdown">
                <button class="wk-ce-nav-btn dropdown-toggle <?= $is_reports_active ? 'active' : '' ?>" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                    <i class="fas fa-file-alt me-1"></i> Reports
                </button>
                <ul class="dropdown-menu shadow-sm">
                    <li><a class="dropdown-item <?= $wk_ce_page === 'wk_client_report.php' ? 'active' : '' ?>" href="wk_client_report.php"><i class="fas fa-table me-2"></i>Client Report</a></li>
                </ul>
            </div>
        </div>
    </div>
    <?php endif; ?>
