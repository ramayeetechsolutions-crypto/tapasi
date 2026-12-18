<?php
require 'db.php';
session_start();

function h($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES);
}

$current_user = $_SESSION['username'] ?? '';
if (!$current_user) {
    echo "<div class='alert alert-danger'>Session expired. Please log in again.</div>";
    exit;
}

// Auto-create summary storage tables if missing
$mysqli->query("CREATE TABLE IF NOT EXISTS `summary_resources` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `month_key` VARCHAR(7) NOT NULL,
    `dept` VARCHAR(50) NOT NULL,
    `requirement` INT NOT NULL DEFAULT 0,
    `recruited` INT NOT NULL DEFAULT 0,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_month_dept` (`month_key`, `dept`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$mysqli->query("CREATE TABLE IF NOT EXISTS `summary_opening` (
    `month_key` VARCHAR(7) PRIMARY KEY,
    `ce_opening` INT NOT NULL DEFAULT 0,
    `le_opening` INT NOT NULL DEFAULT 0,
    `pag_opening` INT NOT NULL DEFAULT 0,
    `ap_opening` INT NOT NULL DEFAULT 0,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Ensure le_opening & overall_target columns exist for existing installations
$le_col_chk = $mysqli->query("SHOW COLUMNS FROM `summary_opening` LIKE 'le_opening'");
if ($le_col_chk && $le_col_chk->num_rows === 0) {
    $mysqli->query("ALTER TABLE `summary_opening` ADD COLUMN `le_opening` INT NOT NULL DEFAULT 0 AFTER `ce_opening`");
}
if ($le_col_chk) $le_col_chk->free();
$ot_col_chk = $mysqli->query("SHOW COLUMNS FROM `summary_opening` LIKE 'overall_target'");
if ($ot_col_chk && $ot_col_chk->num_rows === 0) {
    $mysqli->query("ALTER TABLE `summary_opening` ADD COLUMN `overall_target` INT NOT NULL DEFAULT 0 AFTER `ap_opening`");
}
if ($ot_col_chk) $ot_col_chk->free();

// CE Meeting-style filter parameters
$start_date   = trim($_GET['start_date'] ?? '');
$end_date     = trim($_GET['end_date'] ?? '');
$filter_week  = trim($_GET['week'] ?? '');
$filter_month = trim($_GET['month'] ?? '');
$filter_year  = trim($_GET['year'] ?? '');

if ($start_date !== '' && $end_date !== '') {
    $range_start = $start_date;
    $range_end   = $end_date;
} elseif ($filter_week !== '' && preg_match('/^(\d{4})-W(\d{2})$/', $filter_week, $m)) {
    $dto = new DateTime();
    $dto->setISODate((int)$m[1], (int)$m[2]);
    $range_start = $dto->format('Y-m-d');
    $dto->modify('+6 days');
    $range_end   = $dto->format('Y-m-d');
} elseif ($filter_month !== '' && ctype_digit($filter_month)) {
    $yr = ($filter_year !== '' && ctype_digit($filter_year)) ? (int)$filter_year : (int)date('Y');
    $mo = max(1, min(12, (int)$filter_month));
    $range_start = sprintf('%04d-%02d-01', $yr, $mo);
    $range_end   = date('Y-m-t', strtotime($range_start));
} elseif ($filter_year !== '' && ctype_digit($filter_year)) {
    $yr = (int)$filter_year;
    $range_start = sprintf('%04d-01-01', $yr);
    $range_end   = sprintf('%04d-12-31', $yr);
} else {
    $range_start = date('Y-m-01');
    $range_end   = date('Y-m-t');
    $filter_month = date('n');
    $filter_year  = date('Y');
}

if (strtotime($range_end) < strtotime($range_start)) {
    $tmp = $range_start;
    $range_start = $range_end;
    $range_end = $tmp;
}

$period_key = substr($range_start, 0, 7);

// Handle AJAX saves for Resources Required & Opening Pending
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    $action = $_POST['action'];
    $month_key = trim((string)($_POST['month_key'] ?? ''));
    if (!preg_match('/^\d{4}-\d{2}$/', $month_key)) {
        if ($action === 'save_overall_target') {
        $overall_t = max(0, (int)($_POST['overall_target'] ?? 0));
        $stmt = $mysqli->prepare("INSERT INTO summary_opening (month_key, overall_target)
            VALUES (?, ?)
            ON DUPLICATE KEY UPDATE overall_target = VALUES(overall_target)");
        $stmt->bind_param("si", $month_key, $overall_t);
        $ok = $stmt->execute();
        $stmt->close();
        echo json_encode(['success' => (bool)$ok]);
        exit;
    }

    http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid period']);
        exit;
    }

    if ($action === 'save_resource') {
        $dept = trim((string)($_POST['dept'] ?? ''));
        $allowed_depts = ['CE', 'LE', 'Pagination + QC', 'AP'];
        if (!in_array($dept, $allowed_depts, true)) {
            if ($action === 'save_overall_target') {
        $overall_t = max(0, (int)($_POST['overall_target'] ?? 0));
        $stmt = $mysqli->prepare("INSERT INTO summary_opening (month_key, overall_target)
            VALUES (?, ?)
            ON DUPLICATE KEY UPDATE overall_target = VALUES(overall_target)");
        $stmt->bind_param("si", $month_key, $overall_t);
        $ok = $stmt->execute();
        $stmt->close();
        echo json_encode(['success' => (bool)$ok]);
        exit;
    }

    http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Invalid department']);
            exit;
        }
        $req = max(0, (int)($_POST['requirement'] ?? 0));
        $rec = max(0, (int)($_POST['recruited'] ?? 0));

        $stmt = $mysqli->prepare("INSERT INTO summary_resources (month_key, dept, requirement, recruited)
            VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE requirement = VALUES(requirement), recruited = VALUES(recruited)");
        $stmt->bind_param("ssii", $month_key, $dept, $req, $rec);
        $ok = $stmt->execute();
        $stmt->close();
        echo json_encode(['success' => (bool)$ok, 'balance' => $req - $rec]);
        exit;
    }

    if ($action === 'save_opening') {
        $ce_op  = (int)($_POST['ce_opening'] ?? 0);
        $le_op  = (int)($_POST['le_opening'] ?? 0);
        $pag_op = (int)($_POST['pag_opening'] ?? 0);
        $ap_op  = (int)($_POST['ap_opening'] ?? 0);

        $stmt = $mysqli->prepare("INSERT INTO summary_opening (month_key, ce_opening, le_opening, pag_opening, ap_opening)
            VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE ce_opening = VALUES(ce_opening), le_opening = VALUES(le_opening), pag_opening = VALUES(pag_opening), ap_opening = VALUES(ap_opening)");
        $stmt->bind_param("siiii", $month_key, $ce_op, $le_op, $pag_op, $ap_op);
        $ok = $stmt->execute();
        $stmt->close();
        echo json_encode(['success' => (bool)$ok]);
        exit;
    }

    if ($action === 'save_overall_target') {
        $overall_t = max(0, (int)($_POST['overall_target'] ?? 0));
        $stmt = $mysqli->prepare("INSERT INTO summary_opening (month_key, overall_target)
            VALUES (?, ?)
            ON DUPLICATE KEY UPDATE overall_target = VALUES(overall_target)");
        $stmt->bind_param("si", $month_key, $overall_t);
        $ok = $stmt->execute();
        $stmt->close();
        echo json_encode(['success' => (bool)$ok]);
        exit;
    }

    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Unknown action']);
    exit;
}

// Build daily buckets and week mapping for selected date range
$daily = [];
$weeks_in_range = [];
$cur_dt = new DateTime($range_start);
$end_dt = new DateTime($range_end);
while ($cur_dt <= $end_dt) {
    $dt = $cur_dt->format('Y-m-d');
    $wk_label = 'W' . (int)$cur_dt->format('W');
    if (!in_array($wk_label, $weeks_in_range, true)) {
        $weeks_in_range[] = $wk_label;
    }
    $daily[$dt] = [
        'date' => $dt,
        'display_date' => $cur_dt->format('j-M'),
        'week' => $wk_label,
        'ce_rcd' => 0, 'ce_wci' => 0, 'ce_upld' => 0, 'ce_wco' => 0, 'ce_pending' => 0,
        'le_rcd' => 0, 'le_upld' => 0, 'le_file_rcd' => 0, 'le_file_upld' => 0, 'le_pending' => 0,
        'pag_rcd' => 0, 'pag_upld' => 0, 'pag_pages' => 0, 'pag_pending' => 0,
        'ap_rcd' => 0, 'ap_upld' => 0, 'ap_pending' => 0,
    ];
    $cur_dt->modify('+1 day');
}

function fetchDateMap($mysqli, $sql, $start, $end) {
    $out = [];
    $stmt = $mysqli->prepare($sql);
    if (!$stmt) return $out;
    $stmt->bind_param("ss", $start, $end);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        if (!empty($r['dt'])) {
            $out[$r['dt']] = $r;
        }
    }
    $stmt->close();
    return $out;
}

// 1. CE-Team Received & Uploaded
$ce_rcd_map = fetchDateMap($mysqli,
    "SELECT DATE(j.job_date) AS dt, COUNT(*) AS cnt, COALESCE(SUM(j.word_count), 0) AS wc
     FROM jobs j
     WHERE j.process_id IN (1,4,5,37)
       AND DATE(j.job_date) BETWEEN ? AND ?
     GROUP BY DATE(j.job_date)",
    $range_start, $range_end
);
foreach ($ce_rcd_map as $dt => $r) {
    if (isset($daily[$dt])) {
        $daily[$dt]['ce_rcd'] = (int)$r['cnt'];
        $daily[$dt]['ce_wci'] = (int)$r['wc'];
    }
}

$ce_upld_map = fetchDateMap($mysqli,
    "SELECT DATE(COALESCE(CASE WHEN YEAR(c.ce_comp_date) > 0 THEN c.ce_comp_date END, CASE WHEN YEAR(c.ce_date) > 0 THEN c.ce_date END, c.last_updated)) AS dt,
            COUNT(*) AS cnt,
            COALESCE(SUM(CAST(COALESCE(NULLIF(c.fqa_count, ''), '0') AS UNSIGNED)), 0) AS wc
     FROM ce c
     JOIN jobs j ON j.job_id = c.job_id
     WHERE (LOWER(TRIM(COALESCE(c.status,''))) LIKE '%completed%' OR LOWER(TRIM(COALESCE(c.ce_status,''))) LIKE '%completed%')
       AND DATE(COALESCE(CASE WHEN YEAR(c.ce_comp_date) > 0 THEN c.ce_comp_date END, CASE WHEN YEAR(c.ce_date) > 0 THEN c.ce_date END, c.last_updated)) BETWEEN ? AND ?
     GROUP BY dt",
    $range_start, $range_end
);
foreach ($ce_upld_map as $dt => $r) {
    if (isset($daily[$dt])) {
        $daily[$dt]['ce_upld'] = (int)$r['cnt'];
        $daily[$dt]['ce_wco']  = (int)$r['wc'];
    }
}

// 2. LE-Team Received (Word Count) & Uploaded (WC-ExRef)
$le_rcd_map = fetchDateMap($mysqli,
    "SELECT DATE(COALESCE(CASE WHEN YEAR(l.date) > 0 THEN l.date END, l.created_at, j.job_date)) AS dt,
            COUNT(*) AS cnt,
            COALESCE(SUM(COALESCE(NULLIF(CAST(COALESCE(NULLIF(TRIM(l.word_count), ''), '0') AS UNSIGNED), 0), j.word_count, 0)), 0) AS wc
     FROM le l
     JOIN jobs j ON j.job_id = l.job_id
     WHERE DATE(COALESCE(CASE WHEN YEAR(l.date) > 0 THEN l.date END, l.created_at, j.job_date)) BETWEEN ? AND ?
     GROUP BY dt",
    $range_start, $range_end
);
foreach ($le_rcd_map as $dt => $r) {
    if (isset($daily[$dt])) {
        $daily[$dt]['le_rcd']      = (int)$r['wc'];
        $daily[$dt]['le_file_rcd'] = (int)$r['cnt'];
    }
}

$le_upld_map = fetchDateMap($mysqli,
    "SELECT DATE(COALESCE(CASE WHEN YEAR(l.le_comp_date) > 0 THEN l.le_comp_date END, CASE WHEN YEAR(l.le_date) > 0 THEN l.le_date END, l.last_updated)) AS dt,
            COUNT(*) AS cnt,
            COALESCE(SUM(CAST(COALESCE(NULLIF(TRIM(l.wc_exref), ''), '0') AS UNSIGNED)), 0) AS exref
     FROM le l
     WHERE (LOWER(TRIM(COALESCE(l.status,''))) LIKE '%completed%' OR LOWER(TRIM(COALESCE(l.status,''))) LIKE '%done%')
       AND DATE(COALESCE(CASE WHEN YEAR(l.le_comp_date) > 0 THEN l.le_comp_date END, CASE WHEN YEAR(l.le_date) > 0 THEN l.le_date END, l.last_updated)) BETWEEN ? AND ?
     GROUP BY dt",
    $range_start, $range_end
);
foreach ($le_upld_map as $dt => $r) {
    if (isset($daily[$dt])) {
        $daily[$dt]['le_upld']      = (int)$r['exref'];
        $daily[$dt]['le_file_upld'] = (int)$r['cnt'];
    }
}

// 3. Pagination Received & Uploaded + Pages
$pag_rcd_map = fetchDateMap($mysqli,
    "SELECT DATE(COALESCE(CASE WHEN YEAR(p.date) > 0 THEN p.date END, p.created_at, j.job_date)) AS dt, COUNT(*) AS cnt
     FROM pag p
     JOIN jobs j ON j.job_id = p.job_id
     WHERE DATE(COALESCE(CASE WHEN YEAR(p.date) > 0 THEN p.date END, p.created_at, j.job_date)) BETWEEN ? AND ?
     GROUP BY dt",
    $range_start, $range_end
);
foreach ($pag_rcd_map as $dt => $r) {
    if (isset($daily[$dt])) {
        $daily[$dt]['pag_rcd'] = (int)$r['cnt'];
    }
}

$pag_upld_map = fetchDateMap($mysqli,
    "SELECT DATE(COALESCE(CASE WHEN YEAR(p.pag_date) > 0 THEN p.pag_date END, p.last_updated)) AS dt,
            COUNT(*) AS cnt
     FROM pag p
     JOIN jobs j ON j.job_id = p.job_id
     WHERE LOWER(TRIM(COALESCE(p.status,''))) LIKE '%completed%'
       AND DATE(COALESCE(CASE WHEN YEAR(p.pag_date) > 0 THEN p.pag_date END, p.last_updated)) BETWEEN ? AND ?
     GROUP BY dt",
    $range_start, $range_end
);
foreach ($pag_upld_map as $dt => $r) {
    if (isset($daily[$dt])) {
        $daily[$dt]['pag_upld']  = (int)$r['cnt'];
    }
}

$qc_pages_map = fetchDateMap($mysqli,
    "SELECT DATE(COALESCE(CASE WHEN YEAR(q.qc_date) > 0 THEN q.qc_date END, q.last_updated, q.created_at)) AS dt,
            COALESCE(SUM(COALESCE(NULLIF(p.pages, 0), j.page_count, 0)), 0) AS pages
     FROM qc q
     JOIN jobs j ON j.job_id = q.job_id
     LEFT JOIN pag p ON p.job_id = q.job_id
     WHERE DATE(COALESCE(CASE WHEN YEAR(q.qc_date) > 0 THEN q.qc_date END, q.last_updated, q.created_at)) BETWEEN ? AND ?
     GROUP BY dt",
    $range_start, $range_end
);
foreach ($qc_pages_map as $dt => $r) {
    if (isset($daily[$dt])) {
        $daily[$dt]['pag_pages'] = (int)$r['pages'];
    }
}

// 4. AP-Team Received & Uploaded
$ap_rcd_map = fetchDateMap($mysqli,
    "SELECT DATE(COALESCE(CASE WHEN YEAR(a.date) > 0 THEN a.date END, a.created_at)) AS dt, COUNT(*) AS cnt
     FROM ap_assign a
     WHERE DATE(COALESCE(CASE WHEN YEAR(a.date) > 0 THEN a.date END, a.created_at)) BETWEEN ? AND ?
     GROUP BY dt",
    $range_start, $range_end
);
foreach ($ap_rcd_map as $dt => $r) {
    if (isset($daily[$dt])) {
        $daily[$dt]['ap_rcd'] = (int)$r['cnt'];
    }
}

$ap_upld_map = fetchDateMap($mysqli,
    "SELECT DATE(COALESCE(CASE WHEN YEAR(a.dispatch_date) > 0 THEN a.dispatch_date END, a.last_updated)) AS dt, COUNT(*) AS cnt
     FROM ap_assign a
     WHERE (LOWER(TRIM(COALESCE(a.status,''))) LIKE '%completed%' OR LOWER(TRIM(COALESCE(a.status,''))) LIKE '%done%')
       AND DATE(COALESCE(CASE WHEN YEAR(a.dispatch_date) > 0 THEN a.dispatch_date END, a.last_updated)) BETWEEN ? AND ?
     GROUP BY dt",
    $range_start, $range_end
);
foreach ($ap_upld_map as $dt => $r) {
    if (isset($daily[$dt])) {
        $daily[$dt]['ap_upld'] = (int)$r['cnt'];
    }
}

// Load Opening Pending & Overall Target
$ce_opening = 0; $le_opening = 0; $pag_opening = 0; $ap_opening = 0; $overall_target = 0;
$op_stmt = $mysqli->prepare("SELECT ce_opening, le_opening, pag_opening, ap_opening, overall_target FROM summary_opening WHERE month_key = ?");
$op_stmt->bind_param("s", $period_key);
$op_stmt->execute();
$op_res = $op_stmt->get_result()->fetch_assoc();
$op_stmt->close();

if ($op_res) {
    $ce_opening     = (int)$op_res['ce_opening'];
    $le_opening     = (int)$op_res['le_opening'];
    $pag_opening    = (int)$op_res['pag_opening'];
    $ap_opening     = (int)$op_res['ap_opening'];
    $overall_target = (int)($op_res['overall_target'] ?? 0);
} else {
    $r1 = $mysqli->prepare("SELECT COUNT(*) AS c FROM ce c JOIN jobs j ON j.job_id=c.job_id WHERE DATE(j.job_date) < ? AND LOWER(TRIM(COALESCE(c.status,''))) NOT LIKE '%completed%'");
    if ($r1) { $r1->bind_param("s", $range_start); $r1->execute(); $ce_opening = (int)($r1->get_result()->fetch_assoc()['c'] ?? 0); $r1->close(); }
    $r_le = $mysqli->prepare("SELECT COUNT(*) AS c FROM le l JOIN jobs j ON j.job_id=l.job_id WHERE DATE(COALESCE(CASE WHEN YEAR(l.date) > 0 THEN l.date END, l.created_at, j.job_date)) < ? AND LOWER(TRIM(COALESCE(l.status,''))) NOT LIKE '%completed%' AND LOWER(TRIM(COALESCE(l.status,''))) NOT LIKE '%done%'");
    if ($r_le) { $r_le->bind_param("s", $range_start); $r_le->execute(); $le_opening = (int)($r_le->get_result()->fetch_assoc()['c'] ?? 0); $r_le->close(); }
    $r2 = $mysqli->prepare("SELECT COUNT(*) AS c FROM pag p JOIN jobs j ON j.job_id=p.job_id WHERE DATE(COALESCE(CASE WHEN YEAR(p.date) > 0 THEN p.date END, p.created_at, j.job_date)) < ? AND LOWER(TRIM(COALESCE(p.status,''))) NOT LIKE '%completed%'");
    if ($r2) { $r2->bind_param("s", $range_start); $r2->execute(); $pag_opening = (int)($r2->get_result()->fetch_assoc()['c'] ?? 0); $r2->close(); }
    $r3 = $mysqli->prepare("SELECT COUNT(*) AS c FROM ap_assign a WHERE DATE(COALESCE(CASE WHEN YEAR(a.date) > 0 THEN a.date END, a.created_at)) < ? AND LOWER(TRIM(COALESCE(a.status,''))) NOT LIKE '%completed%'");
    if ($r3) { $r3->bind_param("s", $range_start); $r3->execute(); $ap_opening = (int)($r3->get_result()->fetch_assoc()['c'] ?? 0); $r3->close(); }
}

// Compute rolling daily pending & weekly totals + grand total
$ce_run = $ce_opening;
$le_run = $le_opening;
$pag_run = $pag_opening;
$ap_run = $ap_opening;

$weekly = [];
foreach ($weeks_in_range as $wk) {
    $weekly[$wk] = [
        'ce_rcd' => 0, 'ce_wci' => 0, 'ce_upld' => 0, 'ce_wco' => 0, 'ce_pending' => 0,
        'le_rcd' => 0, 'le_upld' => 0, 'le_file_rcd' => 0, 'le_file_upld' => 0, 'le_pending' => 0,
        'pag_rcd' => 0, 'pag_upld' => 0, 'pag_pages' => 0, 'pag_pending' => 0,
        'ap_rcd' => 0, 'ap_upld' => 0, 'ap_pending' => 0,
    ];
}
$gt = [
    'ce_rcd' => 0, 'ce_wci' => 0, 'ce_upld' => 0, 'ce_wco' => 0, 'ce_pending' => 0,
    'le_rcd' => 0, 'le_upld' => 0, 'le_pending' => 0,
    'pag_rcd' => 0, 'pag_upld' => 0, 'pag_pages' => 0, 'pag_pending' => 0,
    'ap_rcd' => 0, 'ap_upld' => 0, 'ap_pending' => 0,
];

$today_date = date('Y-m-d');
foreach ($daily as $dt => &$row) {
    if ($dt <= $today_date) {
        $ce_run  = max(0, $ce_run + $row['ce_rcd'] - $row['ce_upld']);
        $le_run  = max(0, $le_run + $row['le_file_rcd'] - $row['le_file_upld']);
        $pag_run = max(0, $pag_run + $row['pag_rcd'] - $row['pag_upld']);
        $ap_run  = max(0, $ap_run + $row['ap_rcd'] - $row['ap_upld']);

        $row['ce_pending']  = $ce_run;
        $row['le_pending']  = $le_run;
        $row['pag_pending'] = $pag_run;
        $row['ap_pending']  = $ap_run;
    } else {
        $row['ce_pending']  = 0;
        $row['le_pending']  = 0;
        $row['pag_pending'] = 0;
        $row['ap_pending']  = 0;
    }

    $wk = $row['week'];
    foreach (['ce_rcd','ce_wci','ce_upld','ce_wco','le_rcd','le_upld','pag_rcd','pag_upld','pag_pages','ap_rcd','ap_upld'] as $k) {
        $weekly[$wk][$k] += $row[$k];
        $gt[$k] += $row[$k];
    }
    if ($dt <= $today_date) {
        $weekly[$wk]['ce_pending']  = $ce_run;
        $weekly[$wk]['le_pending']  = $le_run;
        $weekly[$wk]['pag_pending'] = $pag_run;
        $weekly[$wk]['ap_pending']  = $ap_run;
    }
}
unset($row);

$gt['ce_pending']  = $ce_run;
$gt['le_pending']  = $le_run;
$gt['pag_pending'] = $pag_run;
$gt['ap_pending']  = $ap_run;

$uq_monthly_achievement = (int)($gt['ce_upld'] + $gt['pag_upld'] + $gt['ap_upld']);
$uq_opening_backlog     = (int)($ce_opening + $le_opening + $pag_opening + $ap_opening);
$uq_total_input         = (int)($gt['ce_rcd'] + $gt['pag_rcd'] + $gt['ap_rcd']);
$uq_closing_backlog     = (int)($gt['ce_pending'] + $gt['le_pending'] + $gt['pag_pending'] + $gt['ap_pending']);
$uq_period_label        = date('M Y', strtotime($range_start));

function initTatWeeks($weeks) {
    $arr = [];
    foreach ($weeks as $w) {
        $arr[$w] = ['total' => 0, 'on' => 0, 'missed' => 0];
    }
    return $arr;
}

function populateTat($mysqli, $sql, $start, $end, $weeks) {
    $out = initTatWeeks($weeks);
    $stmt = $mysqli->prepare($sql);
    if (!$stmt) return $out;
    $stmt->bind_param("ss", $start, $end);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $wk = 'W' . (int)$r['wk'];
        if (!isset($out[$wk])) continue;
        $tot = (int)$r['tot'];
        $on  = (int)$r['on_tat'];
        $out[$wk]['total']  += $tot;
        $out[$wk]['on']     += $on;
        $out[$wk]['missed'] += max(0, $tot - $on);
    }
    $stmt->close();
    return $out;
}

// Client TAT Report
$client_tat = populateTat($mysqli,
    "SELECT WEEK(COALESCE(CASE WHEN YEAR(q.dispatch_date) > 0 THEN q.dispatch_date END, CASE WHEN YEAR(j.dispatch_date) > 0 THEN j.dispatch_date END, q.qc_date, j.job_date), 1) AS wk,
            COUNT(*) AS tot,
            SUM(CASE
                WHEN j.due_date IS NOT NULL AND YEAR(j.due_date) > 0
                     AND DATE(COALESCE(CASE WHEN YEAR(q.dispatch_date) > 0 THEN q.dispatch_date END, CASE WHEN YEAR(j.dispatch_date) > 0 THEN j.dispatch_date END, q.qc_date)) <= DATE(j.due_date) THEN 1
                WHEN (j.due_date IS NULL OR YEAR(j.due_date) = 0) AND COALESCE(q.atat, 0) <= COALESCE(NULLIF(q.rtat, 0), 5) THEN 1
                ELSE 0
            END) AS on_tat
     FROM jobs j
     LEFT JOIN qc q ON q.job_id = j.job_id
     WHERE (q.dispatch_date IS NOT NULL OR j.dispatch_date IS NOT NULL OR LOWER(TRIM(COALESCE(q.status,''))) LIKE '%completed%')
       AND DATE(COALESCE(CASE WHEN YEAR(q.dispatch_date) > 0 THEN q.dispatch_date END, CASE WHEN YEAR(j.dispatch_date) > 0 THEN j.dispatch_date END, q.qc_date, j.job_date)) BETWEEN ? AND ?
     GROUP BY wk",
    $range_start, $range_end, $weeks_in_range
);

$client_tot_all = array_sum(array_column($client_tat, 'total'));
$client_on_all  = array_sum(array_column($client_tat, 'on'));
$overall_tat_pct = $client_tot_all > 0 ? round(($client_on_all / $client_tot_all) * 100, 2) : 0;

// Individual Stage TAT Reports
$stage_tats = [
    'CE' => populateTat($mysqli,
        "SELECT WEEK(COALESCE(CASE WHEN YEAR(c.ce_comp_date) > 0 THEN c.ce_comp_date END, CASE WHEN YEAR(c.ce_date) > 0 THEN c.ce_date END, c.last_updated), 1) AS wk,
                COUNT(*) AS tot,
                SUM(CASE WHEN j.due_date IS NULL OR YEAR(j.due_date) = 0 OR DATE(COALESCE(CASE WHEN YEAR(c.ce_comp_date) > 0 THEN c.ce_comp_date END, CASE WHEN YEAR(c.ce_date) > 0 THEN c.ce_date END, c.last_updated)) <= DATE(j.due_date) THEN 1 ELSE 0 END) AS on_tat
         FROM ce c JOIN jobs j ON j.job_id = c.job_id
         WHERE LOWER(TRIM(COALESCE(c.status,''))) LIKE '%completed%'
           AND DATE(COALESCE(CASE WHEN YEAR(c.ce_comp_date) > 0 THEN c.ce_comp_date END, CASE WHEN YEAR(c.ce_date) > 0 THEN c.ce_date END, c.last_updated)) BETWEEN ? AND ?
         GROUP BY wk",
        $range_start, $range_end, $weeks_in_range
    ),
    'LE' => populateTat($mysqli,
        "SELECT WEEK(COALESCE(CASE WHEN YEAR(l.le_comp_date) > 0 THEN l.le_comp_date END, CASE WHEN YEAR(l.le_date) > 0 THEN l.le_date END, l.last_updated), 1) AS wk,
                COUNT(*) AS tot,
                SUM(CASE WHEN COALESCE(l.due_date, j.due_date) IS NULL OR DATE(COALESCE(CASE WHEN YEAR(l.le_comp_date) > 0 THEN l.le_comp_date END, CASE WHEN YEAR(l.le_date) > 0 THEN l.le_date END, l.last_updated)) <= DATE(COALESCE(l.due_date, j.due_date)) THEN 1 ELSE 0 END) AS on_tat
         FROM le l JOIN jobs j ON j.job_id = l.job_id
         WHERE (LOWER(TRIM(COALESCE(l.status,''))) LIKE '%completed%' OR LOWER(TRIM(COALESCE(l.status,''))) LIKE '%done%')
           AND DATE(COALESCE(CASE WHEN YEAR(l.le_comp_date) > 0 THEN l.le_comp_date END, CASE WHEN YEAR(l.le_date) > 0 THEN l.le_date END, l.last_updated)) BETWEEN ? AND ?
         GROUP BY wk",
        $range_start, $range_end, $weeks_in_range
    ),
    'PAG' => populateTat($mysqli,
        "SELECT WEEK(COALESCE(CASE WHEN YEAR(p.pag_date) > 0 THEN p.pag_date END, p.last_updated), 1) AS wk,
                COUNT(*) AS tot,
                SUM(CASE WHEN COALESCE(p.a_tat, 0) <= COALESCE(NULLIF(p.r_tat, 0), 5) THEN 1 ELSE 0 END) AS on_tat
         FROM pag p
         WHERE LOWER(TRIM(COALESCE(p.status,''))) LIKE '%completed%'
           AND DATE(COALESCE(CASE WHEN YEAR(p.pag_date) > 0 THEN p.pag_date END, p.last_updated)) BETWEEN ? AND ?
         GROUP BY wk",
        $range_start, $range_end, $weeks_in_range
    ),
    'QC' => populateTat($mysqli,
        "SELECT WEEK(COALESCE(CASE WHEN YEAR(q.dispatch_date) > 0 THEN q.dispatch_date END, CASE WHEN YEAR(q.qc_date) > 0 THEN q.qc_date END, q.last_updated), 1) AS wk,
                COUNT(*) AS tot,
                SUM(CASE WHEN COALESCE(q.atat, 0) <= COALESCE(NULLIF(q.rtat, 0), 5) THEN 1 ELSE 0 END) AS on_tat
         FROM qc q
         WHERE LOWER(TRIM(COALESCE(q.status,''))) LIKE '%completed%'
           AND DATE(COALESCE(CASE WHEN YEAR(q.dispatch_date) > 0 THEN q.dispatch_date END, CASE WHEN YEAR(q.qc_date) > 0 THEN q.qc_date END, q.last_updated)) BETWEEN ? AND ?
         GROUP BY wk",
        $range_start, $range_end, $weeks_in_range
    ),
    'AP' => populateTat($mysqli,
        "SELECT WEEK(COALESCE(CASE WHEN YEAR(a.dispatch_date) > 0 THEN a.dispatch_date END, a.last_updated), 1) AS wk,
                COUNT(*) AS tot,
                SUM(CASE WHEN LOWER(TRIM(COALESCE(a.status,''))) LIKE '%completed%' OR LOWER(TRIM(COALESCE(a.status,''))) LIKE '%done%' THEN 1 ELSE 0 END) AS on_tat
         FROM ap_assign a
         WHERE (LOWER(TRIM(COALESCE(a.status,''))) LIKE '%completed%' OR LOWER(TRIM(COALESCE(a.status,''))) LIKE '%done%')
           AND DATE(COALESCE(CASE WHEN YEAR(a.dispatch_date) > 0 THEN a.dispatch_date END, a.last_updated)) BETWEEN ? AND ?
         GROUP BY wk",
        $range_start, $range_end, $weeks_in_range
    ),
];

// Load Resources Required
$resource_depts = ['CE', 'LE', 'Pagination + QC', 'AP'];
$resources = [];
foreach ($resource_depts as $dname) {
    $resources[$dname] = ['requirement' => 0, 'recruited' => 0];
}
$res_stmt = $mysqli->prepare("SELECT dept, requirement, recruited FROM summary_resources WHERE month_key = ?");
$res_stmt->bind_param("s", $period_key);
$res_stmt->execute();
$res_rows = $res_stmt->get_result();
while ($rr = $res_rows->fetch_assoc()) {
    if (isset($resources[$rr['dept']])) {
        $resources[$rr['dept']] = [
            'requirement' => (int)$rr['requirement'],
            'recruited'   => (int)$rr['recruited'],
        ];
    }
}
$res_stmt->close();

// Build week options for Select Week dropdown (matching CE Meeting)
$cur_yr = (int)date('Y');
$week_options = [];
for ($w = 1; $w <= 53; $w++) {
    $val = sprintf('%04d-W%02d', $cur_yr, $w);
    $dto = new DateTime();
    $dto->setISODate($cur_yr, $w);
    $week_options[$val] = "Week $w (" . $dto->format('d-m-Y') . ")";
}
?>
<?php require 'header.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Production & TAT Summary</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background-color: #f5f7fa; }
        .page-title-container {
            background-color: #6c757d; color: #fff; padding: 14px 22px; border-radius: 12px;
            margin-bottom: 18px; display: flex; align-items: center; justify-content: space-between;
            box-shadow: 0 2px 8px rgba(15, 23, 42, 0.08);
        }
        .tat-panel-card {
            border: 1px solid #e2e8f0 !important;
            border-radius: 12px !important;
            overflow: hidden;
            box-shadow: 0 2px 8px rgba(15, 23, 42, 0.05) !important;
            background: #ffffff;
        }
        .tat-panel-card > .card-header {
            background: #ffffff !important;
            border-bottom: 1px solid #e2e8f0 !important;
            padding: 10px 16px !important;
            color: #1e293b !important;
            font-size: 0.86rem !important;
            font-weight: 700 !important;
        }
        .summary-cards-strip {
            display: grid;
            grid-template-columns: repeat(10, minmax(0, 1fr));
            gap: 8px;
            margin-bottom: 12px;
        }
        @media (max-width: 1199.98px) {
            .summary-cards-strip {
                grid-template-columns: repeat(5, minmax(0, 1fr));
            }
        }
        @media (max-width: 575.98px) {
            .summary-cards-strip {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }
        .summary-mini-kpi {
            border-radius: 8px;
            padding: 7px 6px;
            text-align: center;
            border: 1px solid rgba(15, 23, 42, 0.06);
            border-left: 3px solid transparent;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
            min-width: 0;
        }
        .summary-mini-kpi:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 14px rgba(15, 23, 42, 0.1);
        }
        .summary-mini-kpi .sm-icon {
            width: 24px;
            height: 24px;
            border-radius: 6px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 11px;
            margin-bottom: 3px;
        }
        .summary-mini-kpi .sm-val {
            font-size: 0.9rem;
            font-weight: 700;
            color: #0f172a;
            line-height: 1.15;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .summary-mini-kpi .sm-label {
            font-size: 0.62rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.02em;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            margin-top: 2px;
        }
        .summary-mini-kpi .sm-sub {
            font-size: 0.64rem;
            font-weight: 600;
            color: #475569;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            margin-top: 1px;
        }
        #prodTabs.nav-pills {
            background: #f1f5f9;
            padding: 3px;
            border-radius: 8px;
            gap: 4px;
        }
        #prodTabs .nav-link {
            border-radius: 6px;
            font-size: 0.78rem;
            font-weight: 600;
            color: #475569;
            padding: 5px 12px !important;
        }
        #prodTabs .nav-link.active {
            background: #2563eb;
            color: #ffffff;
            box-shadow: 0 1px 3px rgba(37, 99, 235, 0.3);
        }
        .indiv-tat-tabs {
            border-bottom: none !important;
            gap: 4px;
            margin-top: 6px;
        }
        .indiv-tat-tabs .nav-link {
            border: 1px solid transparent !important;
            border-radius: 6px !important;
            font-size: 0.74rem !important;
            font-weight: 600 !important;
            color: #475569 !important;
            padding: 4px 10px !important;
        }
        .indiv-tat-tabs .nav-link:hover {
            background: #f1f5f9 !important;
            color: #0f172a !important;
        }
        .indiv-tat-tabs .nav-link.active {
            background: #eff6ff !important;
            color: #1d4ed8 !important;
            border-color: #bfdbfe !important;
            font-weight: 700 !important;
        }
        .summary-table th, .summary-table td {
            padding: 5px 4px !important;
            vertical-align: middle;
            text-align: center;
            white-space: nowrap;
            font-size: 0.76rem;
            font-variant-numeric: tabular-nums;
            border-color: #e2e8f0 !important;
        }
        .summary-table tbody tr:not(.row-week):not(.row-gt):not(.row-tat-blue):nth-child(even) td:not(.indiv-stage-cell) {
            background-color: #f8fafc !important;
        }
        .summary-table tbody tr:not(.row-week):not(.row-gt):not(.row-tat-blue):hover td:not(.indiv-stage-cell) {
            background-color: #eff6ff !important;
        }
        .indiv-stage-cell {
            background-color: #f1f5f9 !important;
            color: #0f172a !important;
            font-weight: 700 !important;
            vertical-align: middle !important;
        }
        html.erp-unified-font-portal body table.summary-table thead th.th-ce { border-bottom: 3px solid #3b82f6 !important; }
        html.erp-unified-font-portal body table.summary-table thead th.th-le { border-bottom: 3px solid #8b5cf6 !important; }
        html.erp-unified-font-portal body table.summary-table thead th.th-pag { border-bottom: 3px solid #06b6d4 !important; }
        html.erp-unified-font-portal body table.summary-table thead th.th-ap { border-bottom: 3px solid #f59e0b !important; }
        .row-week, .row-week > td { background-color: #eef2ff !important; color: #1e293b !important; font-weight: 700; }
        .row-gt, .row-gt > td { background-color: #000000 !important; color: #ffffff !important; font-weight: 700; --bs-table-bg: #000000 !important; --bs-table-striped-bg: #000000 !important; --bs-table-hover-bg: #000000 !important; --bs-table-accent-bg: #000000 !important; box-shadow: none !important; border-color: #334155 !important; }
        .tat-badge { padding: 3px 8px !important; border-radius: 6px !important; font-weight: 600 !important; }
        .row-tat-blue, .row-tat-blue > td, table.summary-table tbody tr.row-tat-blue > td { background-color: #dbeafe !important; color: #1e3a8a !important; font-weight: 700 !important; --bs-table-bg: #dbeafe !important; --bs-table-striped-bg: #dbeafe !important; --bs-table-hover-bg: #dbeafe !important; --bs-table-accent-bg: #dbeafe !important; box-shadow: none !important; border-color: #93c5fd !important; }
        .opening-input { width: 52px; font-size: 0.76rem !important; padding: 2px 4px !important; text-align: center; display: inline-block; border-radius: 6px !important; }
        .res-input { width: 64px; font-size: 0.78rem !important; padding: 3px 6px !important; text-align: center; margin: 0 auto; border-radius: 6px !important; }
        .sticky-col-table thead th:first-child,
        .sticky-col-table tbody td:first-child {
            position: sticky;
            left: 0;
            z-index: 2;
            box-shadow: 2px 0 6px rgba(15, 23, 42, 0.06);
        }
        .sticky-col-table thead th:first-child { z-index: 5; }
        .sticky-col-table tbody tr:not(.row-week):not(.row-gt):nth-child(odd) td:first-child { background-color: #ffffff !important; }
        .sticky-col-table tbody tr:not(.row-week):not(.row-gt):nth-child(even) td:first-child { background-color: #f8fafc !important; }
        .sticky-col-table tbody tr:not(.row-week):not(.row-gt):hover td:first-child { background-color: #eff6ff !important; }
        .sticky-col-table tbody tr.row-week td:first-child { background-color: #eef2ff !important; }
        .sticky-col-table tbody tr.row-gt td,
        .sticky-col-table tbody tr.row-gt:hover td {
            position: sticky;
            bottom: 0;
            z-index: 4;
            background-color: #000000 !important; color: #ffffff !important; --bs-table-bg: #000000 !important; --bs-table-striped-bg: #000000 !important; --bs-table-hover-bg: #000000 !important; --bs-table-accent-bg: #000000 !important; box-shadow: 0 -2px 6px rgba(0, 0, 0, 0.25) !important;
        }
        .sticky-col-table tbody tr.row-gt td:first-child {
            left: 0;
            z-index: 6;
        }
        html body .sys-kpi-card.kpi-blue {
            background: linear-gradient(135deg, #eef2ff 0%, #e0e7ff 100%) !important;
            background-color: #eef2ff !important;
        }
        html body .sys-kpi-card.kpi-indigo {
            background: linear-gradient(135deg, #f3e8ff 0%, #e9d5ff 100%) !important;
            background-color: #f3e8ff !important;
        }
        html body .sys-kpi-card.kpi-cyan {
            background: linear-gradient(135deg, #ecfeff 0%, #cffafe 100%) !important;
            background-color: #ecfeff !important;
        }
        html body .sys-kpi-card.kpi-amber {
            background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%) !important;
            background-color: #fffbeb !important;
        }
        html body .sys-kpi-card.kpi-emerald {
            background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%) !important;
            background-color: #ecfdf5 !important;
        }
        html body .summary-kpi-card .sys-kpi-label {
            text-transform: none !important;
        }
        html.tl-portal body .tat-panel-card table.summary-table tbody tr.row-tat-blue,
        html.tl-portal body .tat-panel-card table.summary-table tbody tr.row-tat-blue > td,
        html body .tat-panel-card table.summary-table tbody tr.row-tat-blue,
        html body .tat-panel-card table.summary-table tbody tr.row-tat-blue > td {
            background: #dbeafe !important;
            background-color: #dbeafe !important;
            color: #1e3a8a !important;
            --bs-table-bg: #dbeafe !important;
            --bs-table-striped-bg: #dbeafe !important;
            --bs-table-hover-bg: #dbeafe !important;
            --bs-table-accent-bg: #dbeafe !important;
            box-shadow: none !important;
            border-color: #93c5fd !important;
        }
    </style>
</head>
<body>
<div class="container-fluid px-3 py-3">
    <div class="page-title-container">
        <div>
            <h5 class="mb-0"><i class="fas fa-chart-bar me-2"></i>Production &amp; TAT Summary</h5>
            <small class="opacity-75">Range: <?= h(date('d-m-Y', strtotime($range_start))) ?> to <?= h(date('d-m-Y', strtotime($range_end))) ?></small>
        </div>
        <button type="button" class="btn btn-success btn-sm" onclick="exportSummaryExcel()">
            <i class="fas fa-file-excel me-1"></i> Export Excel
        </button>
    </div>

    <!-- CE Meeting-Style Filter Bar -->
    <div class="card tat-panel-card mb-3">
        <div class="card-body py-3">
            <form method="get" class="row g-2 align-items-end">
                <div class="col-md-2">
                    <label class="form-label small mb-1 fw-semibold">Start Date</label>
                    <input type="date" name="start_date" value="<?= h($start_date) ?>" class="form-control form-control-sm">
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1 fw-semibold">End Date</label>
                    <input type="date" name="end_date" value="<?= h($end_date) ?>" class="form-control form-control-sm">
                </div>
                <div class="col-md-3">
                    <label class="form-label small mb-1 fw-semibold">Select Week</label>
                    <select name="week" class="form-select form-select-sm">
                        <option value="">Select Week</option>
                        <?php foreach ($week_options as $wk_val => $wk_lbl): ?>
                            <option value="<?= h($wk_val) ?>" <?= $filter_week === $wk_val ? 'selected' : '' ?>><?= h($wk_lbl) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1 fw-semibold">Select Month</label>
                    <select name="month" class="form-select form-select-sm">
                        <option value="">Select Month</option>
                        <?php for ($m = 1; $m <= 12; $m++): ?>
                            <option value="<?= $m ?>" <?= ((string)$filter_month === (string)$m) ? 'selected' : '' ?>><?= date('F', mktime(0, 0, 0, $m, 1)) ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
                <div class="col-md-1">
                    <label class="form-label small mb-1 fw-semibold">Select Year</label>
                    <select name="year" class="form-select form-select-sm">
                        <option value="">Year</option>
                        <?php for ($y = $cur_yr - 2; $y <= $cur_yr + 1; $y++): ?>
                            <option value="<?= $y ?>" <?= ((string)$filter_year === (string)$y) ? 'selected' : '' ?>><?= $y ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
                <div class="col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm flex-grow-1"><i class="fas fa-filter me-1"></i> Apply Filters</button>
                    <a href="summary.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-undo me-1"></i> Reset</a>
                </div>
            </form>
        </div>
    </div>

    <!-- 10 Compact One-Line KPI Cards -->
    <div class="summary-cards-strip">
        <div class="summary-mini-kpi" style="background:linear-gradient(135deg,#ecfeff 0%,#cffafe 100%); border-left-color:#06b6d4;">
            <div class="sm-icon" style="background:#a5f3fc; color:#0e7490;"><i class="fas fa-bullseye"></i></div>
            <div class="sm-val" id="overallTargetCardVal"><?= number_format($overall_target) ?></div>
            <div class="sm-label" style="color:#0e7490;">Overall Target</div>
            <div class="sm-sub" title="<?= h($uq_period_label) ?>"><?= h($uq_period_label) ?></div>
        </div>
        <div class="summary-mini-kpi" style="background:linear-gradient(135deg,#ecfdf5 0%,#d1fae5 100%); border-left-color:#10b981;">
            <div class="sm-icon" style="background:#a7f3d0; color:#059669;"><i class="fas fa-trophy"></i></div>
            <div class="sm-val"><?= number_format($uq_monthly_achievement) ?></div>
            <div class="sm-label" style="color:#059669;">Monthly Achv</div>
            <div class="sm-sub">Completed</div>
        </div>
        <div class="summary-mini-kpi" style="background:linear-gradient(135deg,#f3e8ff 0%,#e9d5ff 100%); border-left-color:#8b5cf6;">
            <div class="sm-icon" style="background:#ddd6fe; color:#6d28d9;"><i class="fas fa-hourglass-half"></i></div>
            <div class="sm-val"><?= number_format($uq_opening_backlog) ?></div>
            <div class="sm-label" style="color:#6d28d9;">Opening Backlog</div>
            <div class="sm-sub">Prior Month</div>
        </div>
        <div class="summary-mini-kpi" style="background:linear-gradient(135deg,#eef2ff 0%,#e0e7ff 100%); border-left-color:#3b82f6;">
            <div class="sm-icon" style="background:#c7d2fe; color:#1d4ed8;"><i class="fas fa-inbox"></i></div>
            <div class="sm-val"><?= number_format($uq_total_input) ?></div>
            <div class="sm-label" style="color:#1d4ed8;">Total Input</div>
            <div class="sm-sub" title="<?= h($uq_period_label) ?>"><?= h($uq_period_label) ?></div>
        </div>
        <div class="summary-mini-kpi" style="background:linear-gradient(135deg,#fffbeb 0%,#fef3c7 100%); border-left-color:#f59e0b;">
            <div class="sm-icon" style="background:#fde68a; color:#b45309;"><i class="fas fa-flag"></i></div>
            <div class="sm-val"><?= number_format($uq_closing_backlog) ?></div>
            <div class="sm-label" style="color:#b45309;">Closing Backlog</div>
            <div class="sm-sub">Current Balance</div>
        </div>
        <div class="summary-mini-kpi" style="background:linear-gradient(135deg,#eef2ff 0%,#e0e7ff 100%); border-left-color:#3b82f6;">
            <div class="sm-icon" style="background:#c7d2fe; color:#1d4ed8;"><i class="fas fa-edit"></i></div>
            <div class="sm-val" style="font-size:0.78rem;" title="<?= number_format($gt['ce_rcd']) ?> Rcd | <?= number_format($gt['ce_upld']) ?> Upld"><?= number_format($gt['ce_rcd']) ?> | <?= number_format($gt['ce_upld']) ?></div>
            <div class="sm-label" style="color:#1d4ed8;">CE-Team</div>
            <div class="sm-sub" title="Pending: <?= number_format($gt['ce_pending']) ?> • WC: <?= number_format($gt['ce_wco']) ?>">Pend: <?= number_format($gt['ce_pending']) ?> &bull; WC: <?= number_format($gt['ce_wco']) ?></div>
        </div>
        <div class="summary-mini-kpi" style="background:linear-gradient(135deg,#f3e8ff 0%,#e9d5ff 100%); border-left-color:#8b5cf6;">
            <div class="sm-icon" style="background:#ddd6fe; color:#6d28d9;"><i class="fas fa-spell-check"></i></div>
            <div class="sm-val" style="font-size:0.78rem;" title="<?= number_format($gt['le_rcd']) ?> Rcd | <?= number_format($gt['le_upld']) ?> Upld"><?= number_format($gt['le_rcd']) ?> | <?= number_format($gt['le_upld']) ?></div>
            <div class="sm-label" style="color:#6d28d9;">LE-Team</div>
            <div class="sm-sub">Pending: <?= number_format($gt['le_pending']) ?></div>
        </div>
        <div class="summary-mini-kpi" style="background:linear-gradient(135deg,#ecfeff 0%,#cffafe 100%); border-left-color:#06b6d4;">
            <div class="sm-icon" style="background:#a5f3fc; color:#0e7490;"><i class="fas fa-file-alt"></i></div>
            <div class="sm-val" style="font-size:0.78rem;" title="<?= number_format($gt['pag_rcd']) ?> Rcd | <?= number_format($gt['pag_upld']) ?> Upld"><?= number_format($gt['pag_rcd']) ?> | <?= number_format($gt['pag_upld']) ?></div>
            <div class="sm-label" style="color:#0e7490;">Pagination (TS)</div>
            <div class="sm-sub" title="Pages: <?= number_format($gt['pag_pages']) ?> • Pending: <?= number_format($gt['pag_pending']) ?>">Pg: <?= number_format($gt['pag_pages']) ?> &bull; Pend: <?= number_format($gt['pag_pending']) ?></div>
        </div>
        <div class="summary-mini-kpi" style="background:linear-gradient(135deg,#fffbeb 0%,#fef3c7 100%); border-left-color:#f59e0b;">
            <div class="sm-icon" style="background:#fde68a; color:#b45309;"><i class="fas fa-layer-group"></i></div>
            <div class="sm-val" style="font-size:0.78rem;" title="<?= number_format($gt['ap_rcd']) ?> Rcd | <?= number_format($gt['ap_upld']) ?> Upld"><?= number_format($gt['ap_rcd']) ?> | <?= number_format($gt['ap_upld']) ?></div>
            <div class="sm-label" style="color:#b45309;">AP-Team</div>
            <div class="sm-sub">Pending: <?= number_format($gt['ap_pending']) ?></div>
        </div>
        <div class="summary-mini-kpi" style="background:linear-gradient(135deg,#ecfdf5 0%,#d1fae5 100%); border-left-color:#10b981;">
            <div class="sm-icon" style="background:#a7f3d0; color:#059669;"><i class="fas fa-check-circle"></i></div>
            <div class="sm-val"><?= $overall_tat_pct ?>%</div>
            <div class="sm-label" style="color:#059669;">Overall Client TAT</div>
            <div class="sm-sub">On TAT: <?= number_format($client_on_all) ?> / <?= number_format($client_tot_all) ?></div>
        </div>
    </div>

    <!-- Main 2-Column Layout -->
    <div class="row g-3 align-items-stretch">
        <!-- Left: Daily & Weekly Production Table -->
        <div class="col-lg-8">
            <div class="card tat-panel-card" id="leftProdCard">
                <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <ul class="nav nav-pills nav-pills-sm" id="prodTabs" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active py-1 px-3" data-bs-toggle="tab" data-bs-target="#dailyPane" type="button">Daily View</button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link py-1 px-3" data-bs-toggle="tab" data-bs-target="#weeklyPane" type="button">Weekly Summary</button>
                        </li>
                    </ul>
                </div>
                <div class="card-body p-0">
                    <div class="tab-content">
                        <!-- Daily View -->
                        <div class="tab-pane fade show active" id="dailyPane">
                            <div id="dailyScrollWrap" style="overflow-x: auto;">
                                <table id="summaryProdTable" class="table table-bordered table-hover summary-table sticky-col-table mb-0 w-100">
                                    <thead class="sticky-top bg-light">
                                        <tr>
                                            <th rowspan="2" class="bg-dark text-white" style="min-width: 64px; vertical-align: middle;">
                                                <div class="d-flex flex-column align-items-center justify-content-center gap-1">
                                                    <input type="number" min="0" step="1" id="overallTargetInput"
                                                           class="form-control form-control-sm text-center fw-bold"
                                                           style="width: 58px; height: 24px; padding: 1px 3px; font-size: 11px; background: #fff; color: #0f172a; border: 1px solid #94a3b8;"
                                                           value="<?= (int)$overall_target ?>"
                                                           title="Overall Target"
                                                           oninput="updateOverallTargetCard(this.value)"
                                                           onchange="saveOverallTarget(this.value)">
                                                    <span style="font-size: 10px; letter-spacing: 0.4px;">DATE</span>
                                                </div>
                                            </th>
                                            <th colspan="5" class="th-ce">CE-Team <span class="badge bg-light ms-1" style="font-size:10px; color:#1d4ed8 !important;" title="Files in Hand"><span id="opCe"><?= $ce_opening ?></span></span></th>
                                            <th colspan="3" class="th-le">LE-Team <span class="badge bg-light ms-1" style="font-size:10px; color:#6d28d9 !important;" title="Files in Hand"><span id="opLe"><?= $le_opening ?></span></span></th>
                                            <th colspan="4" class="th-pag">PAGINATION <span class="badge bg-light ms-1" style="font-size:10px; color:#0f766e !important;" title="Files in Hand"><span id="opPag"><?= $pag_opening ?></span></span></th>
                                            <th colspan="3" class="th-ap">AP-Team <span class="badge bg-light ms-1" style="font-size:10px; color:#b45309 !important;" title="Files in Hand"><span id="opAp"><?= $ap_opening ?></span></span></th>
                                        </tr>
                                        <tr>
                                            <th class="th-ce">Rcd (CE)</th>
                                            <th class="th-ce">WC (I)</th>
                                            <th class="th-ce">Upld (CE)</th>
                                            <th class="th-ce">WC (O)</th>
                                            <th class="th-ce">Pending</th>
                                            <th class="th-le">Rcd (LE)</th>
                                            <th class="th-le">Upld (LE)</th>
                                            <th class="th-le">Pending</th>
                                            <th class="th-pag">Rcd (F)</th>
                                            <th class="th-pag">Upld (F)</th>
                                            <th class="th-pag">Pages (F)</th>
                                            <th class="th-pag">Pending</th>
                                            <th class="th-ap">Rcd (C)</th>
                                            <th class="th-ap">Upld (C)</th>
                                            <th class="th-ap">Pending</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($daily as $r): ?>
                                        <tr>
                                            <td class="fw-semibold"><?= h($r['display_date']) ?></td>
                                            <td><?= $r['ce_rcd'] ?></td>
                                            <td><?= number_format($r['ce_wci']) ?></td>
                                            <td><?= $r['ce_upld'] ?></td>
                                            <td><?= number_format($r['ce_wco']) ?></td>
                                            <td class="fw-semibold"><?= $r['ce_pending'] ?></td>
                                            <td><?= number_format($r['le_rcd']) ?></td>
                                            <td><?= number_format($r['le_upld']) ?></td>
                                            <td class="fw-semibold"><?= $r['le_pending'] ?></td>
                                            <td><?= $r['pag_rcd'] ?></td>
                                            <td><?= $r['pag_upld'] ?></td>
                                            <td><?= number_format($r['pag_pages']) ?></td>
                                            <td class="fw-semibold"><?= $r['pag_pending'] ?></td>
                                            <td><?= $r['ap_rcd'] ?></td>
                                            <td><?= $r['ap_upld'] ?></td>
                                            <td class="fw-semibold"><?= $r['ap_pending'] ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                        <?php foreach ($weekly as $wk => $wr): ?>
                                        <tr class="row-week">
                                            <td><?= h($wk) ?></td>
                                            <td><?= $wr['ce_rcd'] ?></td>
                                            <td><?= number_format($wr['ce_wci']) ?></td>
                                            <td><?= $wr['ce_upld'] ?></td>
                                            <td><?= number_format($wr['ce_wco']) ?></td>
                                            <td><?= $wr['ce_pending'] ?></td>
                                            <td><?= number_format($wr['le_rcd']) ?></td>
                                            <td><?= number_format($wr['le_upld']) ?></td>
                                            <td><?= $wr['le_pending'] ?></td>
                                            <td><?= $wr['pag_rcd'] ?></td>
                                            <td><?= $wr['pag_upld'] ?></td>
                                            <td><?= number_format($wr['pag_pages']) ?></td>
                                            <td><?= $wr['pag_pending'] ?></td>
                                            <td><?= $wr['ap_rcd'] ?></td>
                                            <td><?= $wr['ap_upld'] ?></td>
                                            <td><?= $wr['ap_pending'] ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                        <tr class="row-gt" style="background-color: #000000 !important; color: #ffffff !important;">
                                            <?php $gt_style = 'background-color: #000000 !important; color: #ffffff !important;'; ?>
                                            <td style="<?= $gt_style ?>">GT</td>
                                            <td style="<?= $gt_style ?>"><?= number_format($gt['ce_rcd']) ?></td>
                                            <td style="<?= $gt_style ?>"><?= number_format($gt['ce_wci']) ?></td>
                                            <td style="<?= $gt_style ?>"><?= number_format($gt['ce_upld']) ?></td>
                                            <td style="<?= $gt_style ?>"><?= number_format($gt['ce_wco']) ?></td>
                                            <td style="<?= $gt_style ?>"><?= number_format($gt['ce_pending']) ?></td>
                                            <td style="<?= $gt_style ?>"><?= number_format($gt['le_rcd']) ?></td>
                                            <td style="<?= $gt_style ?>"><?= number_format($gt['le_upld']) ?></td>
                                            <td style="<?= $gt_style ?>"><?= number_format($gt['le_pending']) ?></td>
                                            <td style="<?= $gt_style ?>"><?= number_format($gt['pag_rcd']) ?></td>
                                            <td style="<?= $gt_style ?>"><?= number_format($gt['pag_upld']) ?></td>
                                            <td style="<?= $gt_style ?>"><?= number_format($gt['pag_pages']) ?></td>
                                            <td style="<?= $gt_style ?>"><?= number_format($gt['pag_pending']) ?></td>
                                            <td style="<?= $gt_style ?>"><?= number_format($gt['ap_rcd']) ?></td>
                                            <td style="<?= $gt_style ?>"><?= number_format($gt['ap_upld']) ?></td>
                                            <td style="<?= $gt_style ?>"><?= number_format($gt['ap_pending']) ?></td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Weekly Summary Only -->
                        <div class="tab-pane fade" id="weeklyPane">
                            <div class="table-responsive">
                                <table class="table table-bordered summary-table sticky-col-table mb-0">
                                    <thead>
                                        <tr>
                                            <th rowspan="2" class="bg-dark text-white">Week</th>
                                            <th colspan="5" class="th-ce">CE-Team <span class="badge bg-light ms-1" style="font-size:10px; color:#1d4ed8 !important;" title="Files in Hand"><?= $ce_opening ?></span></th>
                                            <th colspan="3" class="th-le">LE-Team <span class="badge bg-light ms-1" style="font-size:10px; color:#6d28d9 !important;" title="Files in Hand"><?= $le_opening ?></span></th>
                                            <th colspan="4" class="th-pag">PAGINATION <span class="badge bg-light ms-1" style="font-size:10px; color:#0f766e !important;" title="Files in Hand"><?= $pag_opening ?></span></th>
                                            <th colspan="3" class="th-ap">AP-Team <span class="badge bg-light ms-1" style="font-size:10px; color:#b45309 !important;" title="Files in Hand"><?= $ap_opening ?></span></th>
                                        </tr>
                                        <tr>
                                            <th class="th-ce">Rcd</th><th class="th-ce">WC (I)</th><th class="th-ce">Upld</th><th class="th-ce">WC (O)</th><th class="th-ce">Pending</th>
                                            <th class="th-le">Rcd</th><th class="th-le">Upld</th><th class="th-le">Pending</th>
                                            <th class="th-pag">Rcd</th><th class="th-pag">Upld</th><th class="th-pag">Pages</th><th class="th-pag">Pending</th>
                                            <th class="th-ap">Rcd</th><th class="th-ap">Upld</th><th class="th-ap">Pending</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($weekly as $wk => $wr): ?>
                                        <tr class="row-week">
                                            <td><?= h($wk) ?></td>
                                            <td><?= $wr['ce_rcd'] ?></td>
                                            <td><?= number_format($wr['ce_wci']) ?></td>
                                            <td><?= $wr['ce_upld'] ?></td>
                                            <td><?= number_format($wr['ce_wco']) ?></td>
                                            <td><?= $wr['ce_pending'] ?></td>
                                            <td><?= number_format($wr['le_rcd']) ?></td>
                                            <td><?= number_format($wr['le_upld']) ?></td>
                                            <td><?= $wr['le_pending'] ?></td>
                                            <td><?= $wr['pag_rcd'] ?></td>
                                            <td><?= $wr['pag_upld'] ?></td>
                                            <td><?= number_format($wr['pag_pages']) ?></td>
                                            <td><?= $wr['pag_pending'] ?></td>
                                            <td><?= $wr['ap_rcd'] ?></td>
                                            <td><?= $wr['ap_upld'] ?></td>
                                            <td><?= $wr['ap_pending'] ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                        <tr class="row-gt" style="background-color: #000000 !important; color: #ffffff !important;">
                                            <?php $gt_style = 'background-color: #000000 !important; color: #ffffff !important;'; ?>
                                            <td style="<?= $gt_style ?>">GT</td>
                                            <td style="<?= $gt_style ?>"><?= number_format($gt['ce_rcd']) ?></td>
                                            <td style="<?= $gt_style ?>"><?= number_format($gt['ce_wci']) ?></td>
                                            <td style="<?= $gt_style ?>"><?= number_format($gt['ce_upld']) ?></td>
                                            <td style="<?= $gt_style ?>"><?= number_format($gt['ce_wco']) ?></td>
                                            <td style="<?= $gt_style ?>"><?= number_format($gt['ce_pending']) ?></td>
                                            <td style="<?= $gt_style ?>"><?= number_format($gt['le_rcd']) ?></td>
                                            <td style="<?= $gt_style ?>"><?= number_format($gt['le_upld']) ?></td>
                                            <td style="<?= $gt_style ?>"><?= number_format($gt['le_pending']) ?></td>
                                            <td style="<?= $gt_style ?>"><?= number_format($gt['pag_rcd']) ?></td>
                                            <td style="<?= $gt_style ?>"><?= number_format($gt['pag_upld']) ?></td>
                                            <td style="<?= $gt_style ?>"><?= number_format($gt['pag_pages']) ?></td>
                                            <td style="<?= $gt_style ?>"><?= number_format($gt['pag_pending']) ?></td>
                                            <td style="<?= $gt_style ?>"><?= number_format($gt['ap_rcd']) ?></td>
                                            <td style="<?= $gt_style ?>"><?= number_format($gt['ap_upld']) ?></td>
                                            <td style="<?= $gt_style ?>"><?= number_format($gt['ap_pending']) ?></td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Right: Client TAT, Individual TAT, Resources Required -->
        <div class="col-lg-4 d-flex flex-column gap-3" id="rightTatCol">
            <!-- Client TAT Report -->
            <div class="card tat-panel-card">
                <div class="card-header bg-white fw-bold">
                    <i class="fas fa-clock me-1 text-primary"></i> Client TAT Report
                </div>
                <div class="card-body p-0">
                    <div style="overflow: visible;">
                        <table id="clientTatTable" class="table table-bordered summary-table mb-0" style="table-layout: fixed; width: 100%;">
                            <thead class="table-light">
                                <tr>
                                    <th>Metric</th>
                                    <?php foreach ($weeks_in_range as $wk): ?><th><?= h($wk) ?></th><?php endforeach; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td class="fw-semibold">TOTAL</td>
                                    <?php foreach ($weeks_in_range as $wk): ?><td><?= $client_tat[$wk]['total'] ?></td><?php endforeach; ?>
                                </tr>
                                <tr>
                                    <td class="fw-semibold text-success">ON TAT</td>
                                    <?php foreach ($weeks_in_range as $wk): ?><td><?= $client_tat[$wk]['on'] ?></td><?php endforeach; ?>
                                </tr>
                                <tr>
                                    <td class="fw-semibold text-danger">MISSED TAT</td>
                                    <?php foreach ($weeks_in_range as $wk): ?><td><?= $client_tat[$wk]['missed'] ?></td><?php endforeach; ?>
                                </tr>
                                <tr class="row-tat-blue">
                                    <td class="fw-semibold">TAT (%)</td>
                                    <?php foreach ($weeks_in_range as $wk):
                                        $t = $client_tat[$wk]['total'];
                                        $pct = $t > 0 ? round(($client_tat[$wk]['on'] / $t) * 100, 2) : null;
                                    ?>
                                        <td><?= $pct !== null ? $pct . '%' : '—' ?></td>
                                    <?php endforeach; ?>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Individual Stage TAT Report -->
            <div class="card tat-panel-card">
                <div class="card-header text-center fw-bold" style="background:#1e3a8a !important; color:#ffffff !important;">
                    <i class="fas fa-layer-group me-1"></i> Individual TAT Report
                </div>
                <div class="card-body p-0">
                    <div style="overflow: visible;">
                        <table class="table table-bordered summary-table mb-0 indiv-tat-table" style="table-layout: fixed; width: 100%;">
                            <thead class="table-light">
                                <tr>
                                    <th colspan="2"></th>
                                    <?php foreach ($weeks_in_range as $wk): ?><th><?= h($wk) ?></th><?php endforeach; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($stage_tats as $st_name => $st_data): ?>
                                <tr>
                                    <td rowspan="4" class="indiv-stage-cell"><?= h($st_name) ?></td>
                                    <td class="fw-semibold">TOTAL</td>
                                    <?php foreach ($weeks_in_range as $wk): ?><td><?= $st_data[$wk]['total'] ?></td><?php endforeach; ?>
                                </tr>
                                <tr>
                                    <td class="fw-semibold text-success">ON TAT</td>
                                    <?php foreach ($weeks_in_range as $wk): ?><td><?= $st_data[$wk]['on'] ?></td><?php endforeach; ?>
                                </tr>
                                <tr>
                                    <td class="fw-semibold text-danger">MISSED TAT</td>
                                    <?php foreach ($weeks_in_range as $wk): ?><td><?= $st_data[$wk]['missed'] ?></td><?php endforeach; ?>
                                </tr>
                                <tr class="row-tat-blue">
                                    <td class="fw-semibold">TAT (%)</td>
                                    <?php foreach ($weeks_in_range as $wk):
                                        $t = $st_data[$wk]['total'];
                                        $pct = $t > 0 ? round(($st_data[$wk]['on'] / $t) * 100, 2) : null;
                                    ?>
                                        <td><?= $pct !== null ? $pct . '%' : '—' ?></td>
                                    <?php endforeach; ?>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <?php
                $sum_achieved = (int)($gt['pag_pages'] ?? 0);
                $sum_balance = max(0, (int)$overall_target - $sum_achieved);
                $end_dt_obj = new DateTime($range_end);
                $today_dt_obj = new DateTime(date('Y-m-d'));
                $rem_days = 1;
                if ($today_dt_obj < $end_dt_obj) {
                    $rem_days = max(1, (int)$today_dt_obj->diff($end_dt_obj)->days + 1);
                }
                $sum_per_day = $sum_balance > 0 ? (int)ceil($sum_balance / $rem_days) : 0;
                $sum_approx_page = $sum_balance > 0 ? (int)ceil($sum_balance / 10) : 0;
            ?>
            <!-- Target Progress Box (Achieved / Balance / Per Day / Approximate Page) -->
            <div class="card tat-panel-card flex-grow-1 d-flex flex-column overflow-hidden">
                <div class="card-header text-center fw-bold" style="background:#1e3a8a !important; color:#ffffff !important;">
                    <i class="fas fa-bullseye me-1"></i> Target Summary
                </div>
                <div class="card-body p-0 d-flex flex-column flex-grow-1">
                    <table class="table table-bordered summary-table mb-0 h-100" style="table-layout: fixed; width: 100%;">
                        <tbody>
                            <tr>
                                <td class="fw-bold ps-3 py-2 align-middle text-start" style="background-color: #ecfdf5 !important; color: #166534; border: 1px solid #cbd5e1 !important;">ACHIEVED</td>
                                <td class="fw-bold text-end pe-3 py-2 align-middle" id="boxAchievedVal" style="background-color: #ecfdf5 !important; color: #15803d; border: 1px solid #cbd5e1 !important;"><?= number_format($sum_achieved) ?></td>
                            </tr>
                            <tr>
                                <td class="fw-bold ps-3 py-2 align-middle text-start" style="background-color: #fffbeb !important; color: #92400e; border: 1px solid #cbd5e1 !important;">BALANCE</td>
                                <td class="fw-bold text-end pe-3 py-2 align-middle" id="boxBalanceVal" style="background-color: #fffbeb !important; color: #b45309; border: 1px solid #cbd5e1 !important;"><?= number_format($sum_balance) ?></td>
                            </tr>
                            <tr>
                                <td class="fw-bold ps-3 py-2 align-middle text-start" style="background-color: #eff6ff !important; color: #1e40af; border: 1px solid #cbd5e1 !important;">PER DAY</td>
                                <td class="fw-bold text-end pe-3 py-2 align-middle" id="boxPerDayVal" style="background-color: #eff6ff !important; color: #1d4ed8; border: 1px solid #cbd5e1 !important;"><?= number_format($sum_per_day) ?></td>
                            </tr>
                            <tr>
                                <td class="fw-bold ps-3 py-2 align-middle text-start" style="background-color: #dbeafe !important; color: #1e3a8a; border: 1px solid #cbd5e1 !important;">Approximate page</td>
                                <td class="fw-bold text-end pe-3 py-2 align-middle" id="boxApproxPageVal" style="background-color: #dbeafe !important; color: #1e3a8a; border: 1px solid #cbd5e1 !important;"><?= number_format($sum_approx_page) ?></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
const PERIOD_KEY = <?= json_encode($period_key) ?>;

function syncDailyHeightToTat() {
    const dailyWrap = document.getElementById('dailyScrollWrap');
    if (dailyWrap) {
        dailyWrap.style.maxHeight = 'none';
    }
}
window.addEventListener('load', syncDailyHeightToTat);
window.addEventListener('resize', syncDailyHeightToTat);
document.addEventListener('DOMContentLoaded', syncDailyHeightToTat);

function updateOverallTargetCard(val) {
    const num = Math.max(0, parseInt(val || '0', 10) || 0);
    const el = document.getElementById('overallTargetCardVal');
    if (el) el.textContent = num.toLocaleString();
    const achieved = <?= (int)($gt['pag_pages'] ?? 0) ?>;
    const remDays = <?= (int)max(1, $rem_days ?? 1) ?>;
    const bal = Math.max(0, num - achieved);
    const perDay = bal > 0 ? Math.ceil(bal / remDays) : 0;
    const approx = bal > 0 ? Math.ceil(bal / 10) : 0;
    const balEl = document.getElementById('boxBalanceVal');
    const pdEl = document.getElementById('boxPerDayVal');
    const apEl = document.getElementById('boxApproxPageVal');
    if (balEl) balEl.textContent = bal.toLocaleString();
    if (pdEl) pdEl.textContent = perDay.toLocaleString();
    if (apEl) apEl.textContent = approx.toLocaleString();
}

function saveOverallTarget(val) {
    const num = Math.max(0, parseInt(val || '0', 10) || 0);
    updateOverallTargetCard(num);
    const fd = new FormData();
    fd.append('action', 'save_overall_target');
    fd.append('month_key', PERIOD_KEY);
    fd.append('overall_target', num);
    fetch(window.location.href, { method: 'POST', body: fd });
}

function saveOpening() {
    const fd = new FormData();
    fd.append('action', 'save_opening');
    fd.append('month_key', PERIOD_KEY);
    fd.append('ce_opening', parseInt(document.getElementById('opCe').value, 10) || 0);
    fd.append('le_opening', parseInt(document.getElementById('opLe').value, 10) || 0);
    fd.append('pag_opening', parseInt(document.getElementById('opPag').value, 10) || 0);
    fd.append('ap_opening', parseInt(document.getElementById('opAp').value, 10) || 0);

    fetch(window.location.href, { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => { if (d.success) window.location.reload(); });
}

function cloneTableWithValues(tableEl) {
    const clone = tableEl.cloneNode(true);
    const origInputs = tableEl.querySelectorAll('input');
    const cloneInputs = clone.querySelectorAll('input');
    origInputs.forEach((inp, idx) => {
        if (cloneInputs[idx]) {
            const span = document.createElement('span');
            span.textContent = inp.value;
            cloneInputs[idx].parentNode.replaceChild(span, cloneInputs[idx]);
        }
    });
    return clone.outerHTML;
}

function exportSummaryExcel() {
    const weeks = <?= json_encode($weeks_in_range) ?>;
    const daily = <?= json_encode(array_values($daily)) ?>;
    const weekly = <?= json_encode($weekly) ?>;
    const gt = <?= json_encode($gt) ?>;
    const clientTat = <?= json_encode($client_tat) ?>;
    const stageTats = <?= json_encode($stage_tats) ?>;
    const resources = <?= json_encode($resources) ?>;
    const op = {
        ce: <?= (int)$ce_opening ?>,
        le: <?= (int)$le_opening ?>,
        pag: <?= (int)$pag_opening ?>,
        ap: <?= (int)$ap_opening ?>
    };

    const tdStyle = 'border:1px solid #94a3b8;padding:4px 6px;text-align:center;font-family:Calibri,Arial,sans-serif;font-size:11pt;';
    const fmt = n => Number(n || 0).toLocaleString('en-IN');
    const pctCell = (on, tot) => {
        if (!tot) return `<td style="${tdStyle}background:#f1f5f9;color:#64748b;">—</td>`;
        const p = (on / tot * 100).toFixed(2);
        const bg = p >= 95 ? '#d1e7dd' : (p >= 85 ? '#fff3cd' : '#f8d7da');
        const fg = p >= 95 ? '#0f5132' : (p >= 85 ? '#664d03' : '#842029');
        return `<td style="${tdStyle}background:${bg};color:${fg};font-weight:bold;">${p}%</td>`;
    };

    // Build Right-Side rows (TAT Report, Individual TAT, Resources Required)
    const rightRows = [];
    const wkHeaders = weeks.map(w => `<th style="${tdStyle}background:#334155;color:#fff;font-weight:bold;">${w}</th>`).join('');
    rightRows.push(`<td colspan="2" style="${tdStyle}background:#1e3a8a;color:#fff;font-weight:bold;">TAT Report</td>${wkHeaders}`);
    rightRows.push(`<td rowspan="4" style="${tdStyle}background:#f8fafc;font-weight:bold;">CLIENT</td><td style="${tdStyle}font-weight:bold;">TOTAL</td>` + weeks.map(w => `<td style="${tdStyle}">${clientTat[w].total}</td>`).join(''));
    rightRows.push(`<td style="${tdStyle}color:#15803d;font-weight:bold;">ON TAT</td>` + weeks.map(w => `<td style="${tdStyle}">${clientTat[w].on}</td>`).join(''));
    rightRows.push(`<td style="${tdStyle}color:#b91c1c;font-weight:bold;">MISSED TAT</td>` + weeks.map(w => `<td style="${tdStyle}">${clientTat[w].missed}</td>`).join(''));
    rightRows.push(`<td style="${tdStyle}font-weight:bold;">TAT (%)</td>` + weeks.map(w => pctCell(clientTat[w].on, clientTat[w].total)).join(''));
    rightRows.push(`<td colspan="${2 + weeks.length}"></td>`);
    rightRows.push(`<td colspan="${2 + weeks.length}" style="${tdStyle}background:#1e3a8a;color:#fff;font-weight:bold;">Individual TAT Report</td>`);
    rightRows.push(`<td colspan="2" style="${tdStyle}background:#e2e8f0;font-weight:bold;">Stage / Metric</td>` + wkHeaders);

    Object.keys(stageTats).forEach(st => {
        const d = stageTats[st];
        rightRows.push(`<td rowspan="4" style="${tdStyle}background:#f1f5f9;font-weight:bold;">${st}</td><td style="${tdStyle}font-weight:bold;">TOTAL</td>` + weeks.map(w => `<td style="${tdStyle}">${d[w].total}</td>`).join(''));
        rightRows.push(`<td style="${tdStyle}color:#15803d;font-weight:bold;">ON TAT</td>` + weeks.map(w => `<td style="${tdStyle}">${d[w].on}</td>`).join(''));
        rightRows.push(`<td style="${tdStyle}color:#b91c1c;font-weight:bold;">MISSED TAT</td>` + weeks.map(w => `<td style="${tdStyle}">${d[w].missed}</td>`).join(''));
        rightRows.push(`<td style="${tdStyle}font-weight:bold;">TAT (%)</td>` + weeks.map(w => pctCell(d[w].on, d[w].total)).join(''));
    });

    // Build Left-Side rows (Opening + Header + Daily + Weekly + GT)
    const leftRows = [];
    leftRows.push(
        `<td style="${tdStyle}background:#15803d;color:#fff;font-weight:bold;">${fmt(gt.ce_upld + gt.le_upld + gt.pag_upld + gt.ap_upld)}</td>` +
        `<td colspan="5" style="${tdStyle}background:#1d4ed8;color:#fff;font-weight:bold;">CE-Team (Open: ${op.ce} | WC: ${fmt(gt.ce_wco)})</td>` +
        `<td colspan="3" style="${tdStyle}background:#6d28d9;color:#fff;font-weight:bold;">LE-Team (Open: ${op.le})</td>` +
        `<td colspan="4" style="${tdStyle}background:#0f766e;color:#fff;font-weight:bold;">PAGINATION (Open: ${op.pag})</td>` +
        `<td colspan="3" style="${tdStyle}background:#b45309;color:#fff;font-weight:bold;">AP-Team (Open: ${op.ap})</td>`
    );
    leftRows.push(
        `<th style="${tdStyle}background:#334155;color:#fff;font-weight:bold;">Date</th>` +
        `<th style="${tdStyle}background:#1d4ed8;color:#fff;">Rcd (CE)</th><th style="${tdStyle}background:#1d4ed8;color:#fff;">WC (I)</th><th style="${tdStyle}background:#1d4ed8;color:#fff;">Upld (CE)</th><th style="${tdStyle}background:#1d4ed8;color:#fff;">WC (O)</th><th style="${tdStyle}background:#1d4ed8;color:#fff;">Pending</th>` +
        `<th style="${tdStyle}background:#6d28d9;color:#fff;">Rcd (LE)</th><th style="${tdStyle}background:#6d28d9;color:#fff;">Upld (LE)</th><th style="${tdStyle}background:#6d28d9;color:#fff;">Pending</th>` +
        `<th style="${tdStyle}background:#0f766e;color:#fff;">Rcd (F)</th><th style="${tdStyle}background:#0f766e;color:#fff;">Upld (F)</th><th style="${tdStyle}background:#0f766e;color:#fff;">Pages (F)</th><th style="${tdStyle}background:#0f766e;color:#fff;">Pending</th>` +
        `<th style="${tdStyle}background:#b45309;color:#fff;">Rcd (C)</th><th style="${tdStyle}background:#b45309;color:#fff;">Upld (C)</th><th style="${tdStyle}background:#b45309;color:#fff;">Pending</th>`
    );

    const makeProdRow = (label, r, bg) =>
        `<td style="${tdStyle}${bg}font-weight:bold;">${label}</td>` +
        `<td style="${tdStyle}${bg}">${r.ce_rcd}</td><td style="${tdStyle}${bg}">${fmt(r.ce_wci)}</td><td style="${tdStyle}${bg}">${r.ce_upld}</td><td style="${tdStyle}${bg}">${fmt(r.ce_wco)}</td><td style="${tdStyle}${bg}font-weight:bold;">${r.ce_pending}</td>` +
        `<td style="${tdStyle}${bg}">${r.le_rcd}</td><td style="${tdStyle}${bg}">${r.le_upld}</td><td style="${tdStyle}${bg}font-weight:bold;">${r.le_pending}</td>` +
        `<td style="${tdStyle}${bg}">${r.pag_rcd}</td><td style="${tdStyle}${bg}">${r.pag_upld}</td><td style="${tdStyle}${bg}">${fmt(r.pag_pages)}</td><td style="${tdStyle}${bg}font-weight:bold;">${r.pag_pending}</td>` +
        `<td style="${tdStyle}${bg}">${r.ap_rcd}</td><td style="${tdStyle}${bg}">${r.ap_upld}</td><td style="${tdStyle}${bg}font-weight:bold;">${r.ap_pending}</td>`;

    daily.forEach(r => leftRows.push(makeProdRow(r.display_date || r.date, r, '')));
    weeks.forEach(w => leftRows.push(makeProdRow(w, weekly[w], 'background:#eef2ff;')));
    leftRows.push(makeProdRow('GT', gt, 'background:#000000;color:#ffffff;font-weight:bold;'));

    const totalRows = Math.max(leftRows.length, rightRows.length);
    let html = '<html xmlns:x="urn:schemas-microsoft-com:office:excel"><head><meta charset="UTF-8"></head><body><table>';
    for (let i = 0; i < totalRows; i++) {
        const l = leftRows[i] || '<td colspan="16"></td>';
        const r = rightRows[i] || '';
        html += `<tr>${l}<td></td>${r}</tr>`;
    }
    html += '</table></body></html>';

    const blob = new Blob([html], { type: 'application/vnd.ms-excel' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = 'Production_TAT_Summary_' + PERIOD_KEY + '.xls';
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
}
</script>
</body>
</html>
