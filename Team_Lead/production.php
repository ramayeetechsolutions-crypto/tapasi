<?php
require 'db.php';
session_start();

if (!function_exists('h')) {
    function h($s) {
        return htmlspecialchars((string)$s, ENT_QUOTES);
    }
}

$current_user = $_SESSION['username'] ?? '';
if (!$current_user) {
    echo "<div class='alert alert-danger'>Session expired. Please log in again.</div>";
    exit;
}

$mysqli->query("CREATE TABLE IF NOT EXISTS `summary_resources` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `month_key` VARCHAR(7) NOT NULL,
    `dept` VARCHAR(50) NOT NULL,
    `requirement` INT NOT NULL DEFAULT 0,
    `recruited` INT NOT NULL DEFAULT 0,
    UNIQUE KEY `uniq_month_dept` (`month_key`, `dept`)
)");

$mysqli->query("CREATE TABLE IF NOT EXISTS `production_daily_leaves` (
    `employee_username` VARCHAR(50) NOT NULL,
    `leave_date` DATE NOT NULL,
    `leave_code` VARCHAR(20) NOT NULL,
    `comment` TEXT NULL DEFAULT NULL,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`employee_username`, `leave_date`)
)");
$chk_dl_comm = @$mysqli->query("SHOW COLUMNS FROM `production_daily_leaves` LIKE 'comment'");
if ($chk_dl_comm && $chk_dl_comm->num_rows === 0) {
    @$mysqli->query("ALTER TABLE `production_daily_leaves` ADD COLUMN `comment` TEXT NULL DEFAULT NULL AFTER `leave_code`");
}
$chk_dl_hp = @$mysqli->query("SHOW COLUMNS FROM `production_daily_leaves` LIKE 'half_prod'");
if ($chk_dl_hp && $chk_dl_hp->num_rows === 0) {
    @$mysqli->query("ALTER TABLE `production_daily_leaves` ADD COLUMN `half_prod` INT NULL DEFAULT NULL AFTER `comment`");
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_cl_sl_given') {
    define('CL_SL_AJAX_ONLY', true);
    require __DIR__ . '/../includes/cl_sl_tab.php';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_daily_leave') {
    header('Content-Type: application/json');
    $uname = trim((string)($_POST['username'] ?? ''));
    $ldate = trim((string)($_POST['leave_date'] ?? ''));
    $lcode = trim((string)($_POST['leave_code'] ?? ''));
    $lcomment = trim((string)($_POST['leave_comment'] ?? ''));
    $half_prod_raw = trim((string)($_POST['half_prod'] ?? ''));
    $allowed_codes = ['', 'L', 'CL', 'SL', '1/2-CL', '1/2-SL', '1/2-EL', '1/2-L', 'H', 'EL', 'MBL'];
    if ($uname === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $ldate) || !in_array($lcode, $allowed_codes, true)) {
        http_response_code(400);
        echo json_encode(['success' => false]);
        exit;
    }
    $is_half_code = (stripos($lcode, '1/2-') === 0);
    $half_prod = null;
    if ($is_half_code) {
        $half_prod = ($half_prod_raw !== '' && is_numeric($half_prod_raw)) ? max(0, (int)round((float)$half_prod_raw)) : 0;
    }
    if ($lcode === '') {
        $stmt_dl = $mysqli->prepare("DELETE FROM production_daily_leaves WHERE employee_username = ? AND leave_date = ?");
        $stmt_dl->bind_param("ss", $uname, $ldate);
        $ok = $stmt_dl->execute();
        $stmt_dl->close();
    } else {
        $stmt_dl = $mysqli->prepare("INSERT INTO production_daily_leaves (employee_username, leave_date, leave_code, comment, half_prod) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE leave_code = VALUES(leave_code), comment = VALUES(comment), half_prod = VALUES(half_prod)");
        $stmt_dl->bind_param("ssssi", $uname, $ldate, $lcode, $lcomment, $half_prod);
        $ok = $stmt_dl->execute();
        $stmt_dl->close();
    }
    echo json_encode(['success' => (bool)$ok, 'half_prod' => $half_prod]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_resource') {
    header('Content-Type: application/json');
    $month_key = trim((string)($_POST['month_key'] ?? ''));
    $dept = trim((string)($_POST['dept'] ?? ''));
    $allowed_depts = ['CE', 'LE', 'Pagination + QC', 'AP'];
    if (!preg_match('/^\d{4}-\d{2}$/', $month_key) || !in_array($dept, $allowed_depts, true)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid input']);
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

// Date Range Filters (same style as summary.php, defaulting to current month)
$start_date   = trim($_GET['start_date'] ?? '');
$end_date     = trim($_GET['end_date'] ?? '');
$filter_week  = trim($_GET['week'] ?? '');
$filter_month = trim($_GET['month'] ?? '');
$filter_year  = trim($_GET['year'] ?? '');
$filter_dept  = trim($_GET['dept'] ?? '');

if ($start_date !== '' && $end_date !== '') {
    $range_start = $start_date;
    $range_end   = $end_date;
} elseif ($start_date !== '') {
    $range_start = $start_date;
    $range_end   = $start_date;
} elseif ($filter_week !== '' && preg_match('/^(\d{4})-W(\d{2})$/', $filter_week, $m)) {
    $dto = new DateTime();
    $dto->setISODate((int)$m[1], (int)$m[2]);
    $range_start = $dto->format('Y-m-d');
    $dto->modify('+5 days'); // Mon-Sat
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
    $range_start  = date('Y-m-01');
    $range_end    = date('Y-m-t');
}

if (strtotime($range_end) < strtotime($range_start)) {
    $tmp = $range_start;
    $range_start = $range_end;
    $range_end = $tmp;
}

$cur_yr = (int)date('Y');
$week_options = [];
for ($w = 1; $w <= 53; $w++) {
    $val = sprintf('%04d-W%02d', $cur_yr, $w);
    $dto = new DateTime();
    $dto->setISODate($cur_yr, $w);
    $week_options[$val] = "Week $w (" . $dto->format('d-m-Y') . ")";
}

// Build working day columns (Mon-Sat, inserting Weekly total column after each Saturday)
$columns = [];
$cur_dt = new DateTime($range_start);
$end_dt = new DateTime($range_end);
$dates_list = [];
while ($cur_dt <= $end_dt) {
    $dow = (int)$cur_dt->format('N'); // 1=Mon .. 7=Sun
    if ($dow !== 7) {
        $dt_str = $cur_dt->format('Y-m-d');
        $wk_num = (int)$cur_dt->format('W');
        $wk_key = $cur_dt->format('o') . '-W' . sprintf('%02d', $wk_num);
        $dates_list[] = $dt_str;
        $columns[] = [
            'type' => 'day',
            'date' => $dt_str,
            'day_name' => $cur_dt->format('D'),
            'label' => $cur_dt->format('j-M'),
            'week_key' => $wk_key,
            'week_label' => 'W' . $wk_num,
        ];
        if ($dow === 6) {
            $columns[] = [
                'type' => 'week',
                'week_key' => $wk_key,
                'week_label' => 'W' . $wk_num,
            ];
        }
    }
    $cur_dt->modify('+1 day');
}
// If range didn't end on a Saturday, append trailing week summary column
if (!empty($columns) && end($columns)['type'] === 'day') {
    $last = end($columns);
    $columns[] = [
        'type' => 'week',
        'week_key' => $last['week_key'],
        'week_label' => $last['week_label'],
    ];
}

// Helper: Calculate Experience from joining_date (without showing DOJ)
function calcExp($doj) {
    $doj = trim((string)$doj);
    if ($doj === '' || $doj === '0000-00-00') return '-';
    try {
        $start = new DateTime($doj);
        $now = new DateTime();
        if ($start > $now) return '0 Y 0 M';
        $diff = $start->diff($now);
        return $diff->y . ' Y ' . $diff->m . ' M';
    } catch (Exception $e) {
        return '-';
    }
}

function shortShift($shift) {
    $s = strtoupper(trim((string)$shift));
    if ($s === '' || $s === 'GENERAL' || $s === 'G') return 'G';
    if ($s === 'WFH') return 'WFH';
    if ($s === '1' || $s === 'I' || strpos($s, 'FIRST') !== false || strpos($s, 'SHIFT 1') !== false) return 'I';
    if ($s === '2' || $s === 'II' || strpos($s, 'SECOND') !== false || strpos($s, 'SHIFT 2') !== false) return 'II';
    return trim((string)$shift);
}

// Load process_master map
$proc_map = [];
if ($pr = $mysqli->query("SELECT process_id, process_name FROM process_master")) {
    while ($p = $pr->fetch_assoc()) {
        $proc_map[(string)$p['process_id']] = trim((string)$p['process_name']);
    }
    $pr->free();
}

// Load active UQ team members (team_id = 2)
$members = [];
$hasDeptCol = ($chkDept = $mysqli->query("SHOW COLUMNS FROM employee_master LIKE 'department'")) && $chkDept->num_rows > 0;
if ($chkDept) $chkDept->free();
$deptSelect = $hasDeptCol ? ", department" : "";
$emp_sql = "SELECT employee_id, employee_username, employee_name, shift, joining_date, process, user_role_id{$deptSelect}
            FROM employee_master
            WHERE status = 'Active' AND team_id = 2
            ORDER BY employee_username ASC";
if ($er = $mysqli->query($emp_sql)) {
    while ($e = $er->fetch_assoc()) {
        $uname = trim((string)$e['employee_username']);
        if ($uname === '') continue;

        $dept = strtoupper(trim((string)($e['department'] ?? '')));
        if ($dept === 'PAG') $dept = 'TS';

        $proc_names = [];
        $pids = array_filter(array_map('trim', explode(',', (string)($e['process'] ?? ''))));
        foreach ($pids as $pid) {
            if (isset($proc_map[$pid])) $proc_names[] = $proc_map[$pid];
        }
        $proc_str = !empty($proc_names) ? implode(', ', $proc_names) : ($dept ?: '-');

        // Infer team if department is blank
        if ($dept === '') {
            if ((int)$e['user_role_id'] === 3) $dept = 'TL';
            elseif ((int)$e['user_role_id'] === 11) $dept = 'Sub TL';
            else {
                $p_low = strtolower($proc_str);
                if (strpos($p_low, 'le') !== false) $dept = 'LE';
                elseif (strpos($p_low, 'pag') !== false || strpos($p_low, 'ts') !== false) $dept = 'TS';
                elseif (strpos($p_low, 'qc') !== false) $dept = 'QC';
                elseif (strpos($p_low, 'ap') !== false) $dept = 'AP';
                else $dept = 'CE';
            }
        }

        if ($filter_dept !== '' && $dept !== $filter_dept) continue;

        $raw_doj = trim((string)($e['joining_date'] ?? ''));
        $doj_fmt = ($raw_doj !== '' && $raw_doj !== '0000-00-00') ? date('d-m-Y', strtotime($raw_doj)) : '-';

        $members[$uname] = [
            'username' => $uname,
            'name' => trim((string)$e['employee_name']),
            'team' => $dept,
            'doj' => $doj_fmt,
            'shift' => shortShift($e['shift'] ?? ''),
            'exp' => calcExp($raw_doj),
            'process' => $proc_str,
            'leave_count' => 0,
            'total_p' => 0,
            'daily' => [],
            'leaves' => [],
            'leave_comments' => [],
        ];
    }
    $er->free();
}

// Sort members: CE first, then LE, TS, QC, AP, TL, Sub TL, others (by ID within each group)
$team_order = ['CE' => 1, 'LE' => 2, 'TS' => 3, 'QC' => 4, 'AP' => 5, 'TL' => 6, 'SUB TL' => 7];
uasort($members, function ($a, $b) use ($team_order) {
    $oa = $team_order[strtoupper($a['team'] ?? '')] ?? 99;
    $ob = $team_order[strtoupper($b['team'] ?? '')] ?? 99;
    if ($oa !== $ob) return $oa <=> $ob;
    return strcmp($a['username'], $b['username']);
});

// Helper to accumulate [username][date] += points (and optional department-wise totals)
$prod_points = [];
$dept_points = [
    'CE'     => [],
    'CE Ref' => [],
    'CE FQA' => [],
    'LE'     => [],
    'PAG'    => [],
    'TAB'    => [],
    'QC'     => [],
    'AP'     => [],
];
function addProd(&$prod_points, $mysqli, $sql, $start, $end, &$dept_points = null, $dept_key = null) {
    $stmt = $mysqli->prepare($sql);
    if (!$stmt) return;
    $stmt->bind_param("ss", $start, $end);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $u = trim((string)($r['uname'] ?? ''));
        $d = trim((string)($r['dt'] ?? ''));
        $p = (float)($r['pts'] ?? 0);
        if ($u !== '' && $d !== '' && $p > 0) {
            $prod_points[$u][$d] = ($prod_points[$u][$d] ?? 0) + $p;
            if ($dept_points !== null && $dept_key !== null) {
                $dept_points[$dept_key][$u] = ($dept_points[$dept_key][$u] ?? 0) + $p;
            }
        }
    }
    $stmt->close();
}

// 1. CE Production (from ce_meeting.php: Content CE, REF, FQA)
addProd($prod_points, $mysqli,
    "SELECT COALESCE(NULLIF(c.assigned_to_content,''), j.assigned_ce) AS uname,
            DATE(COALESCE(c.ce_comp_date, c.ce_date, c.date, j.job_date)) AS dt,
            COALESCE(SUM(COALESCE(NULLIF(c.word_count,0), NULLIF(j.word_count,0), 0)), 0) AS pts
     FROM jobs j
     LEFT JOIN ce c ON j.job_id = c.job_id
     WHERE COALESCE(NULLIF(c.assigned_to_content,''), j.assigned_ce, '') != ''
       AND (c.ce_status = 'Completed' OR (c.ce_status IS NULL AND c.status IN ('Completed', 'CE Done', 'CE & REF Done')))
       AND DATE(COALESCE(c.ce_comp_date, c.ce_date, c.date, j.job_date)) BETWEEN ? AND ?
     GROUP BY uname, dt",
    $range_start, $range_end, $dept_points, 'Content-CE'
);
addProd($prod_points, $mysqli,
    "SELECT c.assigned_to_img AS uname,
            DATE(COALESCE(c.ref_comp_date, c.ce_date, c.date)) AS dt,
            COALESCE(SUM(CAST(COALESCE(NULLIF(c.ref,''), 0) AS UNSIGNED)), 0) AS pts
     FROM ce c
     WHERE COALESCE(c.assigned_to_img, '') != ''
       AND (c.ref_status = 'Completed' OR (c.ref_status IS NULL AND c.status IN ('Completed', 'REF Done', 'CE & REF Done')))
       AND DATE(COALESCE(c.ref_comp_date, c.ce_date, c.date)) BETWEEN ? AND ?
     GROUP BY uname, dt",
    $range_start, $range_end, $dept_points, 'CE-REF'
);
addProd($prod_points, $mysqli,
    "SELECT c.assigned_to_ref_qc AS uname,
            DATE(COALESCE(c.ref_qc_comp_date, c.ce_date, c.date)) AS dt,
            COALESCE(SUM(CAST(COALESCE(NULLIF(c.ref,''), 0) AS UNSIGNED)), 0) AS pts
     FROM ce c
     WHERE COALESCE(c.assigned_to_ref_qc, '') != ''
       AND c.ref_qc_status = 'Completed'
       AND DATE(COALESCE(c.ref_qc_comp_date, c.ce_date, c.date)) BETWEEN ? AND ?
     GROUP BY uname, dt",
    $range_start, $range_end, $dept_points, 'REF/QC'
);
addProd($prod_points, $mysqli,
    "SELECT COALESCE(NULLIF(c.done_by,''), j.assigned_to) AS uname,
            DATE(COALESCE(c.fqa_comp_date, c.ce_date, c.date, j.job_date)) AS dt,
            COALESCE(SUM(CAST(COALESCE(NULLIF(c.fqa_count,''), 0) AS UNSIGNED)), 0) AS pts
     FROM jobs j
     LEFT JOIN ce c ON j.job_id = c.job_id
     WHERE COALESCE(NULLIF(c.done_by,''), j.assigned_to, '') != ''
       AND (c.fqa_status = 'Completed' OR (c.fqa_status IS NULL AND c.status = 'Completed'))
       AND DATE(COALESCE(c.fqa_comp_date, c.ce_date, c.date, j.job_date)) BETWEEN ? AND ?
     GROUP BY uname, dt",
    $range_start, $range_end, $dept_points, 'FQA-CE'
);

// 2. LE Production (from le_meeting.php: LE + LE-QC)
$le_col = "COALESCE(NULLIF(CAST(l.wc_exref AS UNSIGNED), 0), NULLIF(l.word_count, 0), NULLIF(c.word_count, 0), NULLIF(j.word_count, 0), 0)";
addProd($prod_points, $mysqli,
    "SELECT COALESCE(NULLIF(l.assigned_to_le,''), j.assigned_to) AS uname,
            DATE(COALESCE(l.le_comp_date, l.le_date, l.date, j.job_date)) AS dt,
            COALESCE(SUM($le_col), 0) AS pts
     FROM jobs j
     LEFT JOIN le l ON j.job_id = l.job_id
     LEFT JOIN ce c ON j.job_id = c.job_id
     WHERE COALESCE(NULLIF(l.assigned_to_le,''), j.assigned_to, '') != ''
       AND (l.status IN ('Completed', 'LE Done', 'Done', 'LE & LE-QC Done') OR l.le_comp_date IS NOT NULL)
       AND DATE(COALESCE(l.le_comp_date, l.le_date, l.date, j.job_date)) BETWEEN ? AND ?
     GROUP BY uname, dt",
    $range_start, $range_end, $dept_points, 'LE'
);
addProd($prod_points, $mysqli,
    "SELECT l.assigned_to_le_qc AS uname,
            DATE(COALESCE(l.leqc_comp_date, l.le_comp_date, l.le_date, l.date, j.job_date)) AS dt,
            COALESCE(SUM($le_col), 0) AS pts
     FROM jobs j
     LEFT JOIN le l ON j.job_id = l.job_id
     LEFT JOIN ce c ON j.job_id = c.job_id
     WHERE COALESCE(l.assigned_to_le_qc, '') != ''
       AND (l.status IN ('Completed', 'LE Done', 'Done', 'LE & LE-QC Done') OR l.leqc_comp_date IS NOT NULL)
       AND DATE(COALESCE(l.leqc_comp_date, l.le_comp_date, l.le_date, l.date, j.job_date)) BETWEEN ? AND ?
     GROUP BY uname, dt",
    $range_start, $range_end, $dept_points, 'LE-FQA'
);

// 3. TS Production (from ts_meeting.php: TS Pages, Tables, Table FQA, WP, TS FQA)
addProd($prod_points, $mysqli,
    "SELECT COALESCE(NULLIF(p.assigned_to_pag,''), NULLIF(p.done_by,''), j.assigned_to) AS uname,
            DATE(COALESCE(p.last_updated, p.created_at)) AS dt,
            COALESCE(SUM(CAST(p.pages AS UNSIGNED)), 0) AS pts
     FROM jobs j
     LEFT JOIN pag p ON j.job_id = p.job_id
     WHERE COALESCE(NULLIF(p.assigned_to_pag,''), NULLIF(p.done_by,''), j.assigned_to, '') != ''
       AND (p.pag_status_col = 'Completed' OR p.status IN ('Completed', 'Done'))
       AND DATE(COALESCE(p.last_updated, p.created_at)) BETWEEN ? AND ?
     GROUP BY uname, dt",
    $range_start, $range_end, $dept_points, 'PAG'
);
addProd($prod_points, $mysqli,
    "SELECT p.assigned_to_table AS uname,
            DATE(COALESCE(p.last_updated, p.created_at)) AS dt,
            COALESCE(SUM(CAST(p.tables_count AS UNSIGNED)), 0) AS pts
     FROM pag p
     WHERE COALESCE(p.assigned_to_table, '') != ''
       AND p.table_status = 'Completed'
       AND DATE(COALESCE(p.last_updated, p.created_at)) BETWEEN ? AND ?
     GROUP BY uname, dt",
    $range_start, $range_end, $dept_points, 'TAB/IMG'
);
addProd($prod_points, $mysqli,
    "SELECT p.assigned_to_table_fqa AS uname,
            DATE(COALESCE(p.last_updated, p.created_at)) AS dt,
            COALESCE(SUM(CAST(p.table_fqa_count AS UNSIGNED)), 0) AS pts
     FROM pag p
     WHERE COALESCE(p.assigned_to_table_fqa, '') != ''
       AND p.table_fqa_status IN ('FQA completed', 'FQA Completed', 'Completed')
       AND DATE(COALESCE(p.last_updated, p.created_at)) BETWEEN ? AND ?
     GROUP BY uname, dt",
    $range_start, $range_end, $dept_points, 'TAB/IMG'
);
addProd($prod_points, $mysqli,
    "SELECT p.assigned_to_img AS uname,
            DATE(COALESCE(p.last_updated, p.created_at)) AS dt,
            COALESCE(SUM(CAST(p.wp_count AS UNSIGNED)), 0) AS pts
     FROM pag p
     WHERE COALESCE(p.assigned_to_img, '') != ''
       AND p.word_status IN ('Completed', 'W-Complete', 'ID_Complete')
       AND DATE(COALESCE(p.last_updated, p.created_at)) BETWEEN ? AND ?
     GROUP BY uname, dt",
    $range_start, $range_end, $dept_points, 'PRE-PAG'
);
addProd($prod_points, $mysqli,
    "SELECT p.assigned_to_ts_fqa AS uname,
            DATE(COALESCE(p.last_updated, p.created_at)) AS dt,
            COALESCE(SUM(CAST(p.ts_fqa_count AS UNSIGNED)), 0) AS pts
     FROM pag p
     WHERE COALESCE(p.assigned_to_ts_fqa, '') != ''
       AND p.ts_fqa_status IN ('FQA completed', 'FQA Completed', 'Completed')
       AND DATE(COALESCE(p.last_updated, p.created_at)) BETWEEN ? AND ?
     GROUP BY uname, dt",
    $range_start, $range_end, $dept_points, 'PAG'
);

// 4. QC Production (from qc_meeting.php: QC Pages, QC FQA, PAG CRX, QC CRX)
addProd($prod_points, $mysqli,
    "SELECT COALESCE(NULLIF(q.assigned_to_qc,''), q.done_by) AS uname,
            DATE(COALESCE(q.qc_date, q.last_updated, j.job_date)) AS dt,
            COALESCE(SUM(CAST(p.pages AS UNSIGNED)), 0) AS pts
     FROM jobs j
     JOIN qc q ON j.job_id = q.job_id
     LEFT JOIN pag p ON j.job_id = p.job_id
     WHERE COALESCE(NULLIF(q.assigned_to_qc,''), q.done_by, '') != ''
       AND q.status IN ('Completed', 'Done')
       AND DATE(COALESCE(q.qc_date, q.last_updated, j.job_date)) BETWEEN ? AND ?
     GROUP BY uname, dt",
    $range_start, $range_end, $dept_points, 'QC'
);
addProd($prod_points, $mysqli,
    "SELECT q.assigned_to_qc_fqa AS uname,
            DATE(COALESCE(q.qc_date, q.last_updated, j.job_date)) AS dt,
            COALESCE(SUM(CAST(p.pages AS UNSIGNED)), 0) AS pts
     FROM jobs j
     JOIN qc q ON j.job_id = q.job_id
     LEFT JOIN pag p ON j.job_id = p.job_id
     WHERE COALESCE(q.assigned_to_qc_fqa, '') != ''
       AND q.qc_fqa_status IN ('FQA completed', 'FQA Completed', 'Completed', 'Done')
       AND DATE(COALESCE(q.qc_date, q.last_updated, j.job_date)) BETWEEN ? AND ?
     GROUP BY uname, dt",
    $range_start, $range_end, $dept_points, 'QC'
);
addProd($prod_points, $mysqli,
    "SELECT crx.pag_crx_assigned_to AS uname,
            DATE(COALESCE(crx.last_updated, crx.created_at, crx.qc_date, j.job_date)) AS dt,
            COALESCE(SUM(CAST(crx.pag_crx_count AS UNSIGNED)), 0) AS pts
     FROM jobs j
     JOIN qc_crx crx ON j.job_id = crx.job_id
     WHERE COALESCE(crx.pag_crx_assigned_to, '') != ''
       AND crx.pag_crx_stage IN ('PAG_CRX_Compelete', 'PAG_CRX_Complete', 'Completed', 'Done')
       AND DATE(COALESCE(crx.last_updated, crx.created_at, crx.qc_date, j.job_date)) BETWEEN ? AND ?
     GROUP BY uname, dt",
    $range_start, $range_end, $dept_points, 'PAG'
);
addProd($prod_points, $mysqli,
    "SELECT COALESCE(NULLIF(crx.assigned_to_qc,''), crx.done_by) AS uname,
            DATE(COALESCE(crx.qc_date, crx.last_updated, crx.created_at, j.job_date)) AS dt,
            COALESCE(SUM(CAST(p.pages AS UNSIGNED)), 0) AS pts
     FROM jobs j
     JOIN qc_crx crx ON j.job_id = crx.job_id
     LEFT JOIN pag p ON j.job_id = p.job_id
     WHERE COALESCE(NULLIF(crx.assigned_to_qc,''), crx.done_by, '') != ''
       AND crx.qc_crx_stage IN ('QC_Complete', 'QC_RECRX_COMPLETE', 'Completed', 'Done')
       AND DATE(COALESCE(crx.qc_date, crx.last_updated, crx.created_at, j.job_date)) BETWEEN ? AND ?
     GROUP BY uname, dt",
    $range_start, $range_end, $dept_points, 'QC'
);

// 5. AP Production (from ap_meeting.php: Process Member, Suppl. Member 1, Suppl. Member 2)
addProd($prod_points, $mysqli,
    "SELECT a.process_member AS uname,
            DATE(COALESCE(a.last_updated, a.date, j.job_date)) AS dt,
            COALESCE(SUM(COALESCE(NULLIF(j.word_count, 0), 0)), 0) AS pts
     FROM ap_assign a
     JOIN jobs j ON a.job_id = j.job_id
     WHERE COALESCE(a.process_member, '') != ''
       AND a.process_status = 'Completed'
       AND DATE(COALESCE(a.last_updated, a.date, j.job_date)) BETWEEN ? AND ?
     GROUP BY uname, dt",
    $range_start, $range_end, $dept_points, 'AP'
);
addProd($prod_points, $mysqli,
    "SELECT a.supplements_member AS uname,
            DATE(COALESCE(a.last_updated, a.date, j.job_date)) AS dt,
            COALESCE(SUM(COALESCE(NULLIF(j.word_count, 0), 0)), 0) AS pts
     FROM ap_assign a
     JOIN jobs j ON a.job_id = j.job_id
     WHERE COALESCE(a.supplements_member, '') != ''
       AND a.supplements_status = 'Completed'
       AND DATE(COALESCE(a.last_updated, a.date, j.job_date)) BETWEEN ? AND ?
     GROUP BY uname, dt",
    $range_start, $range_end, $dept_points, 'AP'
);
addProd($prod_points, $mysqli,
    "SELECT a.supplements_member_2 AS uname,
            DATE(COALESCE(a.last_updated, a.date, j.job_date)) AS dt,
            COALESCE(SUM(COALESCE(NULLIF(j.word_count, 0), 0)), 0) AS pts
     FROM ap_assign a
     JOIN jobs j ON a.job_id = j.job_id
     WHERE COALESCE(a.supplements_member_2, '') != ''
       AND a.supplements_status_2 = 'Completed'
       AND DATE(COALESCE(a.last_updated, a.date, j.job_date)) BETWEEN ? AND ?
     GROUP BY uname, dt",
    $range_start, $range_end, $dept_points, 'AP'
);

// 6. Approved Leaves in range
$leave_stmt = $mysqli->prepare("SELECT employee_username, request_type, from_date, to_date
    FROM leave_applications
    WHERE status = 'Approved' AND from_date <= ? AND to_date >= ?");
if ($leave_stmt) {
    $leave_stmt->bind_param("ss", $range_end, $range_start);
    $leave_stmt->execute();
    $lr = $leave_stmt->get_result();
    while ($lrow = $lr->fetch_assoc()) {
        $u = trim((string)$lrow['employee_username']);
        if (!isset($members[$u])) continue;
        $rtype = strtoupper(trim((string)($lrow['request_type'] ?? 'L')));
        if (strpos($rtype, 'MATERNITY') !== false || $rtype === 'MBL') $code = 'MBL';
        elseif (strpos($rtype, 'CASUAL') !== false || $rtype === 'CL') $code = 'CL';
        elseif (strpos($rtype, 'SICK') !== false || $rtype === 'SL') $code = 'SL';
        elseif (strpos($rtype, 'EARNED') !== false || $rtype === 'EL') $code = 'EL';
        else $code = substr($rtype, 0, 4) ?: 'L';

        $ld = new DateTime(max($range_start, $lrow['from_date']));
        $le = new DateTime(min($range_end, $lrow['to_date']));
        while ($ld <= $le) {
            if ((int)$ld->format('N') !== 7) {
                $dstr = $ld->format('Y-m-d');
                $members[$u]['leaves'][$dstr] = $code;
                $members[$u]['leave_count']++;
            }
            $ld->modify('+1 day');
        }
    }
    $leave_stmt->close();
}

// Merge manual daily leaves from production_daily_leaves
$dl_stmt = $mysqli->prepare("SELECT employee_username, leave_date, leave_code, comment, half_prod FROM production_daily_leaves WHERE leave_date BETWEEN ? AND ?");
if ($dl_stmt) {
    $dl_stmt->bind_param("ss", $range_start, $range_end);
    $dl_stmt->execute();
    $dl_res = $dl_stmt->get_result();
    while ($dl_row = $dl_res->fetch_assoc()) {
        $u = trim((string)$dl_row['employee_username']);
        if (!isset($members[$u])) continue;
        $members[$u]['leaves'][$dl_row['leave_date']] = $dl_row['leave_code'];
        $members[$u]['leave_comments'][$dl_row['leave_date']] = (string)($dl_row['comment'] ?? '');
        $members[$u]['half_prod'][$dl_row['leave_date']] = ($dl_row['half_prod'] !== null) ? (int)$dl_row['half_prod'] : null;
    }
    $dl_stmt->close();
}

// Attach daily & weekly totals to members
foreach ($members as $u => &$m) {
    $m['weekly'] = [];
    $m['base_daily'] = [];
    foreach ($dates_list as $dstr) {
        $base_pts = (int)round($prod_points[$u][$dstr] ?? 0);
        $m['base_daily'][$dstr] = $base_pts;
        $lv_code = strtoupper(trim((string)($m['leaves'][$dstr] ?? '')));
        $hp_val = $m['half_prod'][$dstr] ?? null;
        $pts = (strpos($lv_code, '1/2-') === 0 && $hp_val !== null) ? (int)$hp_val : $base_pts;
        $m['daily'][$dstr] = $pts;
        $m['total_p'] += $pts;
        $dt_obj = new DateTime($dstr);
        $wk_key = $dt_obj->format('o') . '-W' . sprintf('%02d', (int)$dt_obj->format('W'));
        $m['weekly'][$wk_key] = ($m['weekly'][$wk_key] ?? 0) + $pts;
    }
}
unset($m);
?>
<?php require 'header.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Production</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background-color: #f8fafc; font-size: 12.5px; }
        .page-title-container {
            background-color: #6c757d; color: #fff; padding: 12px 20px; border-radius: 10px;
            margin-bottom: 16px; display: flex; align-items: center; justify-content: space-between;
            flex-wrap: wrap; gap: 10px;
        }
        #productionTable { border-collapse: separate !important; border-spacing: 0 !important; }
        #productionTable thead { position: static !important; z-index: auto !important; }
        .prod-table th, .prod-table td {
            font-size: 11.5px; padding: 5px 8px; vertical-align: middle; white-space: nowrap;
            border-right: 1px solid #dee2e6; border-bottom: 1px solid #dee2e6;
        }
        #productionTable thead th {
            background-color: #6c757d !important; color: #fff !important; text-align: center; border-color: #5a6268 !important;
            position: sticky !important; top: 0 !important; z-index: 100 !important;
        }
        .th-week { background-color: #1d4ed8 !important; --bs-table-bg: #1d4ed8 !important; color: #ffffff !important; font-weight: 700; }
        #productionTable tbody tr td.td-week { background-color: #eef2ff !important; --bs-table-bg: #eef2ff !important; --bs-table-accent-bg: transparent !important; font-weight: 700 !important; color: #1e3a8a !important; text-align: right; }
        .td-total-p { background-color: #eef2ff !important; font-weight: 700; color: #1e3a8a; text-align: right; }
        .td-leave-cnt { background-color: #fee2e2 !important; --bs-table-bg: #fee2e2 !important; font-weight: 700; color: #991b1b !important; text-align: center; }
        #productionTable tbody tr td.cell-leave,
        #productionTable tbody tr:hover td.cell-leave { background-color: #ff0000 !important; --bs-table-bg: #ff0000 !important; --bs-table-accent-bg: #ff0000 !important; box-shadow: inset 0 0 0 9999px #ff0000 !important; color: #ffffff !important; font-weight: 700 !important; text-align: center; }
        #productionTable tbody tr td.cell-leave-cl,
        #productionTable tbody tr:hover td.cell-leave-cl { background-color: #bbf7d0 !important; --bs-table-bg: #bbf7d0 !important; --bs-table-accent-bg: #bbf7d0 !important; box-shadow: inset 0 0 0 9999px #bbf7d0 !important; color: #166534 !important; font-weight: 700 !important; text-align: center; }
        #productionTable tbody tr td.cell-leave-sl,
        #productionTable tbody tr:hover td.cell-leave-sl { background-color: #fde68a !important; --bs-table-bg: #fde68a !important; --bs-table-accent-bg: #fde68a !important; box-shadow: inset 0 0 0 9999px #fde68a !important; color: #92400e !important; font-weight: 700 !important; text-align: center; }
        #productionTable tbody tr td.cell-leave-mbl,
        #productionTable tbody tr:hover td.cell-leave-mbl { background-color: #9333ea !important; --bs-table-bg: #9333ea !important; --bs-table-accent-bg: #9333ea !important; box-shadow: inset 0 0 0 9999px #9333ea !important; color: #ffffff !important; font-weight: 700 !important; text-align: center; }
        #productionTable tbody tr td.cell-leave-el,
        #productionTable tbody tr:hover td.cell-leave-el { background-color: #bae6fd !important; --bs-table-bg: #bae6fd !important; --bs-table-accent-bg: #bae6fd !important; box-shadow: inset 0 0 0 9999px #bae6fd !important; color: #0369a1 !important; font-weight: 700 !important; text-align: center; }
        #productionTable tbody tr td.cell-leave-h,
        #productionTable tbody tr:hover td.cell-leave-h { background-color: #e2e8f0 !important; --bs-table-bg: #e2e8f0 !important; --bs-table-accent-bg: #e2e8f0 !important; box-shadow: inset 0 0 0 9999px #e2e8f0 !important; color: #334155 !important; font-weight: 700 !important; text-align: center; }
        .prod-day-cell { cursor: pointer; position: relative; }
        #productionTable tbody tr td.cell-half-split { padding: 0 !important; vertical-align: middle; }
        .half-split-wrap { display: flex; flex-direction: column; width: 100%; height: 100%; min-height: 30px; }
        .half-split-top { font-size: 0.65rem; font-weight: 700; line-height: 1.25; padding: 1px 3px; text-align: center; border-bottom: 1px solid rgba(15, 23, 42, 0.22); }
        .half-split-top.cell-leave { background: #dc2626; color: #fff; }
        .half-split-top.cell-leave-cl { background: #bbf7d0; color: #166534; }
        .half-split-top.cell-leave-sl { background: #fef08a; color: #854d0e; }
        .half-split-top.cell-leave-el { background: #bae6fd; color: #075985; }
        .half-split-bot { font-size: 0.72rem; font-weight: 600; line-height: 1.25; padding: 1px 4px; text-align: center; color: #0f172a; background: #ffffff; }
        .prod-day-cell.has-leave-comment::after { content: ''; position: absolute; top: 0; right: 0; width: 0; height: 0; border-top: 8px solid #dc2626; border-left: 8px solid transparent; }
        #excelCommentPopup {
            position: fixed; z-index: 99999; display: none;
            background: #fffbeb; color: #1e293b; border: 1px solid #d97706;
            border-radius: 4px; padding: 5px 10px; font-size: 0.78rem; font-weight: 500;
            box-shadow: 2px 4px 10px rgba(0,0,0,0.18); pointer-events: none;
            max-width: 280px; white-space: pre-wrap; word-break: break-word;
        }
        #excelCommentPopup::after {
            content: ''; position: absolute; top: 0; right: 0;
            border-style: solid; border-width: 0 7px 7px 0;
            border-color: transparent #dc2626 transparent transparent;
        }
        .prod-day-cell:hover { outline: 1.5px solid #2563eb; outline-offset: -1.5px; }
        #dailyLeaveMenu { position: fixed; z-index: 9999; background: #fff; border: 1px solid #cbd5e1; border-radius: 8px; box-shadow: 0 8px 24px rgba(15,23,42,0.18); padding: 8px; display: none; flex-direction: column; gap: 6px; width: 270px; }
        .dl-btn-grid { display: flex; flex-wrap: wrap; gap: 4px; }
        .td-meta-num { background-color: #f8fafc !important; font-weight: 600; color: #334155; text-align: center; }
        .cell-val { text-align: right; font-weight: 400 !important; color: #0f172a; }
        .cell-zero { text-align: center; color: #cbd5e1; }
        #productionTable tbody tr:nth-child(even) { background-color: #f8fafc; }
        #productionTable .sticky-col { position: sticky !important; z-index: 50 !important; background-color: #fff !important; --bs-table-bg: #fff !important; }
        #productionTable tbody tr:nth-child(even) .sticky-col { background-color: #f8fafc !important; --bs-table-bg: #f8fafc !important; }
        #productionTable tbody tr:hover .sticky-col { background-color: #f1f5f9 !important; --bs-table-bg: #f1f5f9 !important; }
        #productionTable tbody tr .sticky-col.td-leave-cnt { background-color: #fef2f2 !important; --bs-table-bg: #fef2f2 !important; }
        #productionTable tbody tr .sticky-col.td-total-p { background-color: #eef2ff !important; --bs-table-bg: #eef2ff !important; border-right: 2px solid #64748b !important; box-shadow: 3px 0 6px rgba(15, 23, 42, 0.08); }
        #productionTable thead th.sticky-col { z-index: 250 !important; top: 0 !important; background-color: #6c757d !important; --bs-table-bg: #6c757d !important; }
        #productionTable thead th.sticky-col.th-leave { background-color: #b91c1c !important; --bs-table-bg: #b91c1c !important; }
        #productionTable thead th.sticky-col.th-total-p { background-color: #475569 !important; --bs-table-bg: #475569 !important; border-right: 2px solid #94a3b8 !important; box-shadow: 3px 0 6px rgba(15, 23, 42, 0.12); }
        @keyframes prodFadeUp {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        @keyframes prodCardBounce {
            0%   { transform: translateY(0); }
            40%  { transform: translateY(-7px); }
            70%  { transform: translateY(-2px); }
            100% { transform: translateY(-5px); }
        }
        .page-title-container { animation: prodFadeUp 0.3s ease both; }
        .card { animation: prodFadeUp 0.38s ease both; transition: box-shadow 0.25s ease; }
        .prod-kpi-card {
            background: #ffffff; border-radius: 10px; padding: 8px 12px;
            border: 1px solid #e2e8f0; border-left: 4px solid var(--kpi-accent, #4361ee);
            box-shadow: 0 2px 6px rgba(15, 23, 42, 0.04);
            display: flex; align-items: center; gap: 10px; height: 100%;
            animation: prodFadeUp 0.35s ease both;
            transition: transform 0.24s cubic-bezier(0.22, 1, 0.36, 1), box-shadow 0.24s ease;
        }
        .prod-kpi-card.kpi-blue    { background: linear-gradient(135deg, #eef2ff 0%, #e0e7ff 100%); border-color: #c7d2fe; border-left-color: #4361ee; }
        .prod-kpi-card.kpi-emerald { background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%); border-color: #a7f3d0; border-left-color: #10b981; animation-delay: 0.06s; }
        .prod-kpi-card.kpi-amber   { background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%); border-color: #fde68a; border-left-color: #f59e0b; animation-delay: 0.12s; }
        .prod-kpi-card.kpi-rose    { background: linear-gradient(135deg, #fef2f2 0%, #fee2e2 100%); border-color: #fecaca; border-left-color: #ef4444; animation-delay: 0.18s; }
        .prod-kpi-card:hover {
            animation: prodCardBounce 0.45s ease-in-out forwards;
            box-shadow: 0 12px 26px rgba(15, 23, 42, 0.14);
        }
        .prod-kpi-icon {
            width: 32px; height: 32px; border-radius: 8px;
            display: flex; align-items: center; justify-content: center;
            color: #fff; font-size: 13px; flex-shrink: 0;
            transition: transform 0.24s cubic-bezier(0.22, 1, 0.36, 1);
        }
        .prod-kpi-card:hover .prod-kpi-icon {
            transform: scale(1.1) rotate(3deg);
        }
        #productionTable tbody tr td {
            transition: background-color 0.15s ease;
        }
        #productionTable tbody tr:hover td:not(.sticky-col):not(.td-week):not(.cell-leave):not(.cell-leave-cl):not(.cell-leave-sl):not(.cell-leave-mbl) {
            background-color: #f1f5f9 !important;
        }
        .team-summary-box {
            background: #ffffff; border: 1px solid #e2e8f0; border-radius: 10px;
            padding: 8px 10px; box-shadow: 0 1px 4px rgba(0,0,0,0.04);
            height: 100%;
        }
        .team-summary-title {
            font-size: 0.74rem; font-weight: 700; margin-bottom: 6px;
            display: flex; align-items: center; gap: 5px;
        }
        .prod-mini-kpi {
            border-radius: 7px; padding: 6px 6px; text-align: center;
            border: none;
            border-left: 3px solid transparent;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        .prod-mini-kpi:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 14px rgba(15, 23, 42, 0.1);
        }
        .prod-mini-kpi .pm-icon {
            width: 24px; height: 24px; border-radius: 6px;
            display: inline-flex; align-items: center; justify-content: center;
            font-size: 11px; margin-bottom: 3px;
        }
        .prod-mini-kpi .pm-label { font-size: 0.60rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.02em; opacity: 0.9; }
        .prod-mini-kpi .pm-val { font-size: 0.95rem; font-weight: 700; color: #0f172a; line-height: 1.15; }
        .prod-mini-kpi .pm-name { font-size: 0.66rem; font-weight: 600; color: #334155; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; margin-top: 1px; }
    </style>
</head>
<body>
<div class="container-fluid px-3 py-3">
    <div class="page-title-container">
        <div>
            <h5 class="mb-0"><i class="fas fa-industry me-2"></i>Jobs &rarr; Production</h5>
            <small class="opacity-75">Range: <?= h(date('d-m-Y', strtotime($range_start))) ?> to <?= h(date('d-m-Y', strtotime($range_end))) ?> &bull; Points synced with Weekly Meeting completion logic</small>
        </div>
        <button type="button" class="btn btn-success btn-sm" onclick="exportProductionExcel()">
            <i class="fas fa-file-excel me-1"></i> Export Excel
        </button>
    </div>

    <!-- KPI Summary Strip -->
    <?php
    $kpi_members = count($members);
    $kpi_total_points = 0;
    foreach ($members as $km) {
        $kpi_total_points += (int)($km['total_p'] ?? 0);
    }

    $period_key = substr($range_start, 0, 7);
    $resource_depts = ['CE', 'LE', 'Pagination + QC', 'AP'];
    $resources = [];
    foreach ($resource_depts as $dname) {
        $resources[$dname] = ['requirement' => 0, 'recruited' => 0];
    }
    $res_stmt = $mysqli->prepare("SELECT dept, requirement, recruited FROM summary_resources WHERE month_key = ?");
    if ($res_stmt) {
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
    }

    $dept_card_meta = [
        'CE'     => ['accent' => '#4361ee', 'bg' => 'linear-gradient(135deg,#eef2ff 0%,#e0e7ff 100%)', 'icon_bg' => '#c7d2fe'],
        'CE Ref' => ['accent' => '#f59e0b', 'bg' => 'linear-gradient(135deg,#fffbeb 0%,#fef3c7 100%)', 'icon_bg' => '#fde68a'],
        'CE FQA' => ['accent' => '#10b981', 'bg' => 'linear-gradient(135deg,#ecfdf5 0%,#d1fae5 100%)', 'icon_bg' => '#a7f3d0'],
        'LE'     => ['accent' => '#f59e0b', 'bg' => 'linear-gradient(135deg,#fffbeb 0%,#fef3c7 100%)', 'icon_bg' => '#fde68a'],
        'PAG'    => ['accent' => '#4361ee', 'bg' => 'linear-gradient(135deg,#eef2ff 0%,#e0e7ff 100%)', 'icon_bg' => '#c7d2fe'],
        'TAB'    => ['accent' => '#10b981', 'bg' => 'linear-gradient(135deg,#ecfdf5 0%,#d1fae5 100%)', 'icon_bg' => '#a7f3d0'],
        'QC'     => ['accent' => '#8b5cf6', 'bg' => 'linear-gradient(135deg,#f5f3ff 0%,#ede9fe 100%)', 'icon_bg' => '#ddd6fe'],
        'AP'     => ['accent' => '#ef4444', 'bg' => 'linear-gradient(135deg,#fef2f2 0%,#fee2e2 100%)', 'icon_bg' => '#fecaca'],
    ];
    $dept_tops = [];
    foreach ($dept_card_meta as $dk => $dmeta) {
        $top_u = '';
        $top_p = 0;
        if (!empty($dept_points[$dk])) {
            foreach ($dept_points[$dk] as $u => $pts_val) {
                if ($pts_val > $top_p) {
                    $top_p = $pts_val;
                    $top_u = $u;
                }
            }
        }
        $top_name = $top_u !== '' ? ($members[$top_u]['name'] ?? $top_u) : '—';
        $dept_tops[$dk] = ['name' => $top_name, 'pts' => (int)round($top_p), 'meta' => $dmeta];
    }
    $mbl_members_count = 0;
    foreach ($members as $mu => $mm) {
        foreach (($mm['leaves'] ?? []) as $ld => $lcode) {
            if (strtoupper(trim((string)$lcode)) === 'MBL') {
                $mbl_members_count++;
                break;
            }
        }
    }
    $team_leave_tops = [];
    foreach (['CE', 'LE', 'TS', 'QC', 'AP'] as $tkey) {
        $best_name = '—';
        $best_cnt = 0;
        foreach ($members as $mu => $mm) {
            if (strtoupper(trim((string)($mm['team'] ?? ''))) !== $tkey) continue;
            $l_cnt = 0;
            foreach (($mm['leaves'] ?? []) as $ld => $lcode) {
                $uc = strtoupper(trim((string)$lcode));
                if ($uc !== '' && $uc !== 'MBL') {
                    $l_cnt += (stripos($uc, '1/2') !== false) ? 0.5 : 1;
                }
            }
            if ($l_cnt > $best_cnt) {
                $best_cnt = $l_cnt;
                $best_name = $mm['name'] ?? $mu;
            }
        }
        $team_leave_tops[$tkey] = ['name' => $best_name, 'cnt' => $best_cnt];
    }
    ?>

    <!-- Filter Card -->
    <div class="card mb-3 shadow-sm">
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
                <div class="col-md-2">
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
                    <label class="form-label small mb-1 fw-semibold">Year</label>
                    <select name="year" class="form-select form-select-sm">
                        <option value="">Year</option>
                        <?php for ($y = $cur_yr - 2; $y <= $cur_yr + 1; $y++): ?>
                            <option value="<?= $y ?>" <?= ((string)$filter_year === (string)$y) ? 'selected' : '' ?>><?= $y ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
                <div class="col-md-1">
                    <label class="form-label small mb-1 fw-semibold">Team</label>
                    <select name="dept" class="form-select form-select-sm">
                        <option value="">All</option>
                        <?php foreach (['CE', 'LE', 'TS', 'QC', 'AP'] as $d): ?>
                            <option value="<?= $d ?>" <?= $filter_dept === $d ? 'selected' : '' ?>><?= $d ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm flex-grow-1"><i class="fas fa-filter me-1"></i> Apply Filters</button>
                    <a href="production.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-undo me-1"></i> Reset</a>
                </div>
            </form>
        </div>
    </div>

    <!-- Section Tabs -->
    <ul class="nav nav-tabs mb-2" id="prodTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active fw-semibold py-1 px-3" id="tab-metrics-btn" data-bs-toggle="tab" data-bs-target="#tab-metrics" type="button" role="tab" onclick="setTimeout(applyStickyOffsets, 50)">
                <i class="fas fa-table me-1 text-primary"></i> Team Production Metrics
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link fw-semibold py-1 px-3" id="tab-perf-btn" data-bs-toggle="tab" data-bs-target="#tab-perf" type="button" role="tab">
                <i class="fas fa-chart-pie me-1 text-success"></i> Process wise employee performance
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link fw-semibold py-1 px-3" id="tab-clsl-btn" data-bs-toggle="tab" data-bs-target="#tab-clsl" type="button" role="tab">
                <i class="fas fa-calendar-check me-1 text-info"></i> CL/SL
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link fw-semibold py-1 px-3" id="tab-res-btn" data-bs-toggle="tab" data-bs-target="#tab-res" type="button" role="tab">
                <i class="fas fa-users me-1 text-warning"></i> Resources required
            </button>
        </li>
        <li class="nav-item ms-auto d-flex align-items-center">
            <span class="badge bg-secondary">Members: <?= count($members) ?></span>
        </li>
    </ul>

    <div class="tab-content" id="prodTabsContent">
        <div class="tab-pane fade show active" id="tab-metrics" role="tabpanel">
            <!-- Production & Team Top Cards -->
            <div class="row g-2 mb-2">
                <div class="col-12 col-lg-2">
                    <div class="team-summary-box">
                        <div class="team-summary-title text-success"><i class="fas fa-chart-line"></i> Production</div>
                        <div class="prod-mini-kpi" style="background:linear-gradient(135deg,#ecfdf5 0%,#d1fae5 100%); border-left-color:#10b981;">
                            <div class="pm-icon" style="background:#a7f3d0; color:#059669;"><i class="fas fa-chart-line"></i></div>
                            <div class="pm-val"><?= number_format($kpi_total_points) ?></div>
                            <div class="pm-label" style="color:#059669;">Total Points</div>
                        </div>
                    </div>
                </div>
                <div class="col-12 col-lg-4">
                    <div class="team-summary-box">
                        <div class="team-summary-title text-primary"><i class="fas fa-trophy"></i> CE Team Top</div>
                        <div class="row g-1">
                            <?php foreach (['CE', 'CE Ref', 'CE FQA'] as $dk): $dt = $dept_tops[$dk]; ?>
                            <div class="col-4">
                                <div class="prod-mini-kpi" style="background:<?= $dt['meta']['bg'] ?>; border-left-color:<?= $dt['meta']['accent'] ?>;">
                                    <div class="pm-icon" style="background:<?= $dt['meta']['icon_bg'] ?>; color:<?= $dt['meta']['accent'] ?>;"><i class="fas fa-trophy"></i></div>
                                    <div class="pm-val"><?= number_format($dt['pts']) ?></div>
                                    <div class="pm-label" style="color:<?= $dt['meta']['accent'] ?>;"><?= h($dk) ?></div>
                                    <div class="pm-name" title="<?= h($dt['name']) ?>"><?= h($dt['name']) ?></div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
                <div class="col-12 col-lg-4">
                    <div class="team-summary-box">
                        <div class="team-summary-title text-info"><i class="fas fa-trophy"></i> TS &amp; QC Top</div>
                        <div class="row g-1">
                            <?php foreach (['PAG', 'TAB', 'QC'] as $dk): $dt = $dept_tops[$dk]; ?>
                            <div class="col-4">
                                <div class="prod-mini-kpi" style="background:<?= $dt['meta']['bg'] ?>; border-left-color:<?= $dt['meta']['accent'] ?>;">
                                    <div class="pm-icon" style="background:<?= $dt['meta']['icon_bg'] ?>; color:<?= $dt['meta']['accent'] ?>;"><i class="fas fa-trophy"></i></div>
                                    <div class="pm-val"><?= number_format($dt['pts']) ?></div>
                                    <div class="pm-label" style="color:<?= $dt['meta']['accent'] ?>;"><?= h($dk) ?></div>
                                    <div class="pm-name" title="<?= h($dt['name']) ?>"><?= h($dt['name']) ?></div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
                <div class="col-12 col-lg-2">
                    <div class="team-summary-box">
                        <div class="team-summary-title text-warning"><i class="fas fa-trophy"></i> LE &amp; AP Top</div>
                        <div class="row g-1">
                            <?php foreach (['LE', 'AP'] as $dk): $dt = $dept_tops[$dk]; ?>
                            <div class="col-6">
                                <div class="prod-mini-kpi" style="background:<?= $dt['meta']['bg'] ?>; border-left-color:<?= $dt['meta']['accent'] ?>;">
                                    <div class="pm-icon" style="background:<?= $dt['meta']['icon_bg'] ?>; color:<?= $dt['meta']['accent'] ?>;"><i class="fas fa-trophy"></i></div>
                                    <div class="pm-val"><?= number_format($dt['pts']) ?></div>
                                    <div class="pm-label" style="color:<?= $dt['meta']['accent'] ?>;"><?= h($dk) ?></div>
                                    <div class="pm-name" title="<?= h($dt['name']) ?>"><?= h($dt['name']) ?></div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
    <!-- Production Grid -->
    <div class="card shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive" style="max-height: 660px;">
                <table id="productionTable" class="table table-bordered table-hover prod-table mb-0">
                    <thead>
                        <tr>
                            <th rowspan="2" class="sticky-col" data-sticky-idx="0" style="min-width:72px;">ID</th>
                            <th rowspan="2" class="sticky-col" data-sticky-idx="1" style="min-width:155px;">Name</th>
                            <th rowspan="2" class="sticky-col" data-sticky-idx="2" style="min-width:56px;">Team</th>
                            <th rowspan="2" class="sticky-col" data-sticky-idx="3" style="min-width:84px;">DOJ</th>
                            <th rowspan="2" class="sticky-col" data-sticky-idx="4">Process</th>
                            <th rowspan="2" class="sticky-col" data-sticky-idx="5">EXP</th>
                            <th rowspan="2" class="sticky-col th-total-p" data-sticky-idx="6">Total P</th>
                            <th rowspan="2" class="sticky-col" data-sticky-idx="7" style="min-width:56px;">Shift</th>
                            <th rowspan="2" class="sticky-col" data-sticky-idx="8" style="min-width:50px;" title="Total Working Days">Total</th>
                            <th rowspan="2" class="sticky-col" data-sticky-idx="9" style="min-width:42px;">CL</th>
                            <th rowspan="2" class="sticky-col" data-sticky-idx="10" style="min-width:42px;">SL</th>
                            <th rowspan="2" class="sticky-col" data-sticky-idx="11" style="min-width:42px;">EL</th>
                            <th rowspan="2" class="sticky-col" data-sticky-idx="12" style="min-width:46px;">LOP</th>
                            <th rowspan="2" class="sticky-col th-leave" data-sticky-idx="13" style="min-width: 54px; background-color: #dc2626 !important; color: #ffffff !important;">Leave</th>
                            <?php foreach ($columns as $col): ?>
                                <?php if ($col['type'] === 'day'): ?>
                                    <th><?= h($col['day_name']) ?></th>
                                <?php else: ?>
                                    <th rowspan="2" class="th-week" style="background-color:#1d4ed8 !important; --bs-table-bg:#1d4ed8 !important; color:#ffffff !important;"><?= h($col['week_label']) ?></th>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </tr>
                        <tr>
                            <?php foreach ($columns as $col): ?>
                                <?php if ($col['type'] === 'day'): ?>
                                    <th style="font-size:10.5px; background:#6c757d;"><?= h($col['label']) ?></th>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($members)): ?>
                        <tr>
                            <td colspan="<?= 14 + count($columns) ?>" class="text-center py-4 text-muted">No active team members found.</td>
                        </tr>
                        <?php else: ?>
                            <?php foreach ($members as $m):
                                $team_badge = 'bg-secondary';
                                $team_row_bg = '#f1f5f9';
                                if ($m['team'] === 'CE') { $team_badge = 'bg-success'; $team_row_bg = '#dcfce7'; }
                                elseif ($m['team'] === 'LE') { $team_badge = 'bg-warning text-dark'; $team_row_bg = '#fef9c3'; }
                                elseif ($m['team'] === 'TS') { $team_badge = 'bg-info text-dark'; $team_row_bg = '#cffafe'; }
                                elseif ($m['team'] === 'QC') { $team_badge = 'bg-primary'; $team_row_bg = '#dbeafe'; }
                                elseif ($m['team'] === 'AP') { $team_badge = 'bg-dark'; $team_row_bg = '#f3e8ff'; }
                                $team_cell_style = "background-color: {$team_row_bg} !important; --bs-table-bg: {$team_row_bg} !important;";
                            ?>
                            <tr>
                                <td class="text-center fw-semibold sticky-col" data-sticky-idx="0" style="<?= $team_cell_style ?>"><?= h($m['username']) ?></td>
                                <td class="fw-semibold sticky-col" data-sticky-idx="1" style="<?= $team_cell_style ?>"><?= h($m['name']) ?></td>
                                <td class="text-center sticky-col" data-sticky-idx="2" style="<?= $team_cell_style ?>"><span class="badge <?= $team_badge ?>"><?= h($m['team']) ?></span></td>
                                <td class="text-center sticky-col" data-sticky-idx="3" style="<?= $team_cell_style ?>"><?= h($m['doj']) ?></td>
                                <td class="sticky-col" data-sticky-idx="4" style="<?= $team_cell_style ?>"><span title="<?= h($m['process']) ?>"><?= h(strlen($m['process']) > 26 ? substr($m['process'], 0, 24) . '...' : $m['process']) ?></span></td>
                                <td class="text-center sticky-col" data-sticky-idx="5" style="<?= $team_cell_style ?>"><?= h($m['exp']) ?></td>
                                <?php
                                    $emp_lv_total = 0;
                                    $emp_cl = 0; $emp_sl = 0; $emp_el = 0; $emp_lop = 0; $emp_h = 0;
                                    foreach (($m['leaves'] ?? []) as $ld => $lcode) {
                                        $uc = strtoupper(trim((string)$lcode));
                                        if ($uc === '') continue;
                                        $w = (stripos($uc, '1/2') !== false) ? 0.5 : 1;
                                        if ($uc === 'H') {
                                            $emp_h += 1;
                                        } elseif ($uc === 'CL' || $uc === '1/2-CL') {
                                            $emp_cl += $w;
                                            $emp_lv_total += $w;
                                        } elseif ($uc === 'SL' || $uc === '1/2-SL') {
                                            $emp_sl += $w;
                                            $emp_lv_total += $w;
                                        } elseif ($uc === 'EL' || $uc === '1/2-EL') {
                                            $emp_el += $w;
                                            $emp_lv_total += $w;
                                        } elseif ($uc === 'L' || $uc === '1/2-L') {
                                            $emp_lop += $w;
                                            $emp_lv_total += $w;
                                        } elseif ($uc !== 'MBL') {
                                            $emp_lv_total += $w;
                                        }
                                    }
                                    $fmtHalf = function($v) { return ($v == (int)$v) ? (int)$v : number_format($v, 1); };
                                    $emp_work_days = max(0, count($dates_list) - $emp_h - $emp_lv_total);
                                    $emp_lv_disp = $fmtHalf($emp_lv_total);
                                ?>
                                <td class="td-total-p sticky-col" data-sticky-idx="6"><?= number_format($m['total_p']) ?></td>
                                <td class="text-center sticky-col" data-sticky-idx="7" style="<?= $team_cell_style ?>"><?= h($m['shift'] ?: '-') ?></td>
                                <td class="td-meta-num sticky-col td-work-total" data-sticky-idx="8" data-base-days="<?= count($dates_list) ?>"><?= $fmtHalf($emp_work_days) ?></td>
                                <td class="td-meta-num sticky-col td-cl-cnt" data-sticky-idx="9"><?= $fmtHalf($emp_cl) ?></td>
                                <td class="td-meta-num sticky-col td-sl-cnt" data-sticky-idx="10"><?= $fmtHalf($emp_sl) ?></td>
                                <td class="td-meta-num sticky-col td-el-cnt" data-sticky-idx="11"><?= $fmtHalf($emp_el) ?></td>
                                <td class="td-meta-num sticky-col td-lop-cnt" data-sticky-idx="12"><?= $fmtHalf($emp_lop) ?></td>
                                <td class="text-center fw-bold sticky-col td-leave-count td-leave-cnt" data-sticky-idx="13"><?= $emp_lv_disp ?></td>
                                <?php foreach ($columns as $col): ?>
                                    <?php if ($col['type'] === 'day'):
                                        $dstr = $col['date'];
                                        $wk_attr = $col['week_key'] ?? '';
                                        $lv = $m['leaves'][$dstr] ?? null;
                                        $lv_comm = trim((string)($m['leave_comments'][$dstr] ?? ''));
                                        $comm_cls = ($lv_comm !== '') ? ' has-leave-comment' : '';
                                        $pts = $m['daily'][$dstr] ?? 0;
                                        $base_pts = $m['base_daily'][$dstr] ?? 0;
                                        $hp_val = $m['half_prod'][$dstr] ?? null;
                                        $u_lv = strtoupper(trim((string)($lv ?? '')));
                                        $lvClass = ($u_lv === 'MBL') ? 'cell-leave-mbl'
                                            : (($u_lv === 'H') ? 'cell-leave-h'
                                            : ((strpos($u_lv, 'CL') !== false) ? 'cell-leave-cl'
                                            : ((strpos($u_lv, 'SL') !== false) ? 'cell-leave-sl'
                                            : ((strpos($u_lv, 'EL') !== false) ? 'cell-leave-el'
                                            : 'cell-leave'))));
                                        if ($lv !== null && strpos($u_lv, '1/2-') === 0):
                                    ?>
                                        <td class="prod-day-cell cell-half-split<?= $comm_cls ?>" data-user="<?= h($m['username']) ?>" data-date="<?= h($dstr) ?>" data-week="<?= h($wk_attr) ?>" data-pts="<?= (int)$pts ?>" data-base-pts="<?= (int)$base_pts ?>" data-half-prod="<?= ($hp_val !== null ? (int)$hp_val : '') ?>" data-leave="<?= h($lv) ?>" data-comment="<?= h($lv_comm) ?>" onclick="openDailyLeavePicker(this, event)"><div class="half-split-wrap"><div class="half-split-top <?= $lvClass ?>"><?= h($lv) ?></div><div class="half-split-bot"><?= number_format($pts) ?></div></div></td>
                                    <?php elseif ($lv !== null && $pts == 0): ?>
                                        <td class="prod-day-cell <?= $lvClass ?><?= $comm_cls ?>" data-user="<?= h($m['username']) ?>" data-date="<?= h($dstr) ?>" data-week="<?= h($wk_attr) ?>" data-pts="<?= (int)$pts ?>" data-base-pts="<?= (int)$base_pts ?>" data-half-prod="" data-leave="<?= h($lv) ?>" data-comment="<?= h($lv_comm) ?>" onclick="openDailyLeavePicker(this, event)"><?= h($lv) ?></td>
                                    <?php elseif ($pts > 0): ?>
                                        <td class="prod-day-cell cell-val<?= $comm_cls ?>" data-user="<?= h($m['username']) ?>" data-date="<?= h($dstr) ?>" data-week="<?= h($wk_attr) ?>" data-pts="<?= (int)$pts ?>" data-base-pts="<?= (int)$base_pts ?>" data-half-prod="" data-leave="<?= h($lv ?? '') ?>" data-comment="<?= h($lv_comm) ?>" onclick="openDailyLeavePicker(this, event)"><?= number_format($pts) ?></td>
                                    <?php else: ?>
                                        <td class="prod-day-cell cell-zero<?= $comm_cls ?>" data-user="<?= h($m['username']) ?>" data-date="<?= h($dstr) ?>" data-week="<?= h($wk_attr) ?>" data-pts="0" data-base-pts="<?= (int)$base_pts ?>" data-half-prod="" data-leave="<?= h($lv ?? '') ?>" data-comment="<?= h($lv_comm) ?>" onclick="openDailyLeavePicker(this, event)">0</td>
                                    <?php endif; ?>
                                    <?php else:
                                        $wpts = $m['weekly'][$col['week_key']] ?? 0;
                                    ?>
                                        <td class="td-week" data-week="<?= h($col['week_key']) ?>"><?= number_format($wpts) ?></td>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
        </div>

        <!-- Tab 2: Resources required (cards on top, full-width table below) -->
        <?php
            $res_total_req = 0;
            $res_total_rec = 0;
            foreach ($resources as $vals) {
                $res_total_req += (int)$vals['requirement'];
                $res_total_rec += (int)$vals['recruited'];
            }
            $res_total_bal = $res_total_req - $res_total_rec;
        ?>
        <!-- Process-Wise Employee Performance Tab -->
        <?php
        $perf_procs = [
            'Content-CE', 'FQA-CE', 'REF/QC', 'CE-REF', 'Table-CE',
            'LE', 'LE-FQA',
            'PRE-PAG', 'TEMPLATE', 'PAG', 'TAB/IMG',
            'QC',
            'AP', 'AP_CRX'
        ];
        $mapProcKey = function ($raw) {
            $s = strtoupper(trim((string)$raw));
            if ($s === '') return null;
            if ($s === 'CE' || $s === 'CONTENT-CE' || $s === 'CONTENT CE' || $s === 'CE-CONTENT') return 'Content-CE';
            if ($s === 'FQA-CE' || $s === 'CE-FQA' || $s === 'CE FQA') return 'FQA-CE';
            if ($s === 'REF/QC' || $s === 'REF-QC') return 'REF/QC';
            if ($s === 'CE-REF' || $s === 'CE REF' || $s === 'REFERENCE-CE' || strpos($s, 'REF') !== false) return 'CE-REF';
            if ($s === 'TABLE-CE' || $s === 'EQUATION-CE' || $s === 'TAB/EQ' || $s === 'TABLE/EQ-CE') return 'Table-CE';
            if ($s === 'LE-FQA' || strpos($s, 'LE-QC') !== false) return 'LE-FQA';
            if ($s === 'LE' || $s === 'LE-CONTENT' || strpos($s, 'LE ') === 0) return 'LE';
            if ($s === 'PRE-PAG' || $s === 'PRE' || $s === 'WORD PROCESS-TS') return 'PRE-PAG';
            if ($s === 'TEMPLATE') return 'TEMPLATE';
            if (strpos($s, 'TAB') !== false || $s === 'IMAGE-TS') return 'TAB/IMG';
            if (strpos($s, 'PAG') !== false || $s === 'TS' || strpos($s, 'TS ') === 0) return 'PAG';
            if ($s === 'QC') return 'QC';
            if ($s === 'AP_CRX' || $s === 'AP-CRX') return 'AP_CRX';
            if (strpos($s, 'AP') !== false) return 'AP';
            return null;
        };

        $member_has_proc = [];
        foreach ($members as $mu => $mm) {
            $p_parts = array_filter(array_map('trim', explode(',', (string)($mm['process'] ?? ''))));
            foreach ($p_parts as $pp) {
                $pk = $mapProcKey($pp);
                if ($pk !== null) $member_has_proc[$mu][$pk] = true;
            }
        }

        // Count distinct ISO weeks in range for fallback scaling
        $weeks_count_in_range = 0;
        $seen_wks = [];
        foreach ($dates_list as $dl) {
            $wk_k = date('o-W', strtotime($dl));
            if (!isset($seen_wks[$wk_k])) {
                $seen_wks[$wk_k] = true;
                $weeks_count_in_range++;
            }
        }
        if ($weeks_count_in_range < 1) $weeks_count_in_range = 1;

        $proc_targets_by_user = [];
        $wt_fallback = [];
        $wt_stmt = $mysqli->prepare("SELECT tm_id, process_name, SUM(target_limit) AS tot_t
            FROM weekly_targets
            WHERE week_number > 0 AND from_date <= ? AND to_date >= ? AND target_limit > 0
            GROUP BY tm_id, process_name");
        if ($wt_stmt) {
            $wt_stmt->bind_param("ss", $range_end, $range_start);
            $wt_stmt->execute();
            $wt_res = $wt_stmt->get_result();
            while ($wr = $wt_res->fetch_assoc()) {
                $tu = trim((string)$wr['tm_id']);
                $pk = $mapProcKey($wr['process_name'] ?? '');
                if ($tu !== '' && $pk !== null) {
                    $proc_targets_by_user[$tu][$pk] = ($proc_targets_by_user[$tu][$pk] ?? 0) + (int)$wr['tot_t'];
                }
            }
            $wt_stmt->close();
        }
        // Fallback: latest target per (tm_id, process_name) if none in range
        $fb_res = $mysqli->query("SELECT t1.tm_id, t1.process_name, t1.target_limit
            FROM weekly_targets t1
            INNER JOIN (
                SELECT tm_id, process_name, MAX(id) AS max_id
                FROM weekly_targets
                WHERE target_limit > 0 AND process_name IS NOT NULL AND process_name != ''
                GROUP BY tm_id, process_name
            ) t2 ON t1.id = t2.max_id");
        if ($fb_res) {
            while ($fr = $fb_res->fetch_assoc()) {
                $tu = trim((string)$fr['tm_id']);
                $pk = $mapProcKey($fr['process_name'] ?? '');
                if ($tu !== '' && $pk !== null && !isset($proc_targets_by_user[$tu][$pk])) {
                    $proc_targets_by_user[$tu][$pk] = (int)$fr['target_limit'] * $weeks_count_in_range;
                }
            }
            $fb_res->free();
        }
        $emp_chart_labels = [];
        $emp_chart_percentages = [];
        $emp_accuracy_data = [];
        $emp_errors_map = [];
        $err_stmt = $mysqli->prepare("SELECT TRIM(team_error_made_by) AS emp_name,
            SUM(CASE WHEN LOWER(COALESCE(internal_external, '')) = 'external' THEN 1 ELSE 0 END) AS ext_cnt,
            SUM(CASE WHEN LOWER(COALESCE(internal_external, '')) != 'external' THEN 1 ELSE 0 END) AS int_cnt
            FROM article_errors
            WHERE DATE(date) BETWEEN ? AND ?
            GROUP BY TRIM(team_error_made_by)");
        if ($err_stmt) {
            $err_stmt->bind_param("ss", $range_start, $range_end);
            $err_stmt->execute();
            $err_res = $err_stmt->get_result();
            while ($er = $err_res->fetch_assoc()) {
                $emp_errors_map[strtolower(trim((string)$er['emp_name']))] = [
                    'int' => (int)$er['int_cnt'],
                    'ext' => (int)$er['ext_cnt'],
                ];
            }
            $err_stmt->close();
        }
        $proc_colors = [
            'Content-CE' => '#15803d',
            'FQA-CE'     => '#16a34a',
            'REF/QC'     => '#059669',
            'CE-REF'     => '#22c55e',
            'Table-CE'   => '#4ade80',
            'LE'         => '#8b5cf6',
            'LE-FQA'     => '#a855f7',
            'PRE-PAG'    => '#0ea5e9',
            'TEMPLATE'   => '#64748b',
            'PAG'        => '#06b6d4',
            'TAB/IMG'    => '#ec4899',
            'QC'         => '#6366f1',
            'AP'         => '#ea580c',
            'AP_CRX'     => '#fb923c',
        ];
        $emp_proc_datasets = [];
        foreach ($perf_procs as $pk) {
            $emp_proc_datasets[$pk] = [
                'label' => strtoupper($pk),
                'data' => [],
                'raw_achieved' => [],
                'raw_target' => [],
                'backgroundColor' => $proc_colors[$pk] ?? '#64748b',
                'borderRadius' => 3,
                'stack' => 'process',
            ];
        }
        ?>
        <div class="tab-pane fade" id="tab-perf" role="tabpanel">
            <!-- Most Leaves by Team -->
            <div class="team-summary-box mb-2">
                <div class="team-summary-title text-danger"><i class="fas fa-calendar-times"></i> Most Leaves (Team-wise)</div>
                <div class="row g-2">
                    <?php
                    $leave_card_styles = [
                        'CE' => ['accent' => '#ef4444', 'bg' => 'linear-gradient(135deg,#fef2f2 0%,#fee2e2 100%)', 'icon_bg' => '#fecaca'],
                        'LE' => ['accent' => '#f59e0b', 'bg' => 'linear-gradient(135deg,#fffbeb 0%,#fef3c7 100%)', 'icon_bg' => '#fde68a'],
                        'TS' => ['accent' => '#06b6d4', 'bg' => 'linear-gradient(135deg,#ecfeff 0%,#cffafe 100%)', 'icon_bg' => '#a5f3fc'],
                        'QC' => ['accent' => '#8b5cf6', 'bg' => 'linear-gradient(135deg,#f5f3ff 0%,#ede9fe 100%)', 'icon_bg' => '#ddd6fe'],
                        'AP' => ['accent' => '#e11d48', 'bg' => 'linear-gradient(135deg,#fff1f2 0%,#ffe4e6 100%)', 'icon_bg' => '#fecdd3'],
                    ];
                    foreach ($team_leave_tops as $tkey => $lt):
                        $ls = $leave_card_styles[$tkey];
                        $cnt_disp = ($lt['cnt'] == (int)$lt['cnt']) ? (int)$lt['cnt'] : number_format($lt['cnt'], 1);
                    ?>
                    <div class="col">
                        <div class="prod-mini-kpi" style="background:<?= $ls['bg'] ?>; border-left-color:<?= $ls['accent'] ?>;">
                            <div class="pm-icon" style="background:<?= $ls['icon_bg'] ?>; color:<?= $ls['accent'] ?>;"><i class="fas fa-user-clock"></i></div>
                            <div class="pm-val"><?= $cnt_disp ?></div>
                            <div class="pm-label" style="color:<?= $ls['accent'] ?>;"><?= h($tkey) ?> MOST LEAVE</div>
                            <div class="pm-name" title="<?= h($lt['name']) ?>"><?= h($lt['name']) ?></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                    <div class="col">
                        <div class="prod-mini-kpi" style="background:linear-gradient(135deg,#faf5ff 0%,#f3e8ff 100%); border-left-color:#9333ea;">
                            <div class="pm-icon" style="background:#e9d5ff; color:#9333ea;"><i class="fas fa-baby"></i></div>
                            <div class="pm-val"><?= number_format($mbl_members_count) ?></div>
                            <div class="pm-label" style="color:#9333ea;">MBL MEMBERS</div>
                            <div class="pm-name">Maternity Leave</div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="card shadow-sm">
                <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2 py-2">
                    <div>
                        <h6 class="mb-0 fw-bold d-flex align-items-center flex-wrap gap-2">
                            <span>Process-Wise Performance per Employee</span>
                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle fw-semibold" style="font-size: 11.5px;">
                                <i class="fas fa-calendar-alt me-1"></i><?= h(date('d-M-Y', strtotime($range_start))) ?> to <?= h(date('d-M-Y', strtotime($range_end))) ?>
                            </span>
                        </h6>
                        <small class="text-muted">Formula logic: SUM(ARRAYFORMULA(Achieved / Target * 100))</small>
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive" style="max-height: 660px;">
                        <table id="processPerfTable" class="table table-bordered table-striped align-middle prod-table mb-0">
                            <thead>
                                <tr>
                                    <th class="sticky-col" style="min-width: 145px; text-align: left !important;">Employee Name</th>
                                    <?php foreach ($perf_procs as $pk): ?>
                                        <th class="text-center" style="min-width: 78px; font-size: 0.68rem;"><?= h(strtoupper($pk)) ?></th>
                                    <?php endforeach; ?>
                                    <th class="table-dark text-center" style="min-width: 95px; font-size: 0.68rem;">Overall<br>Process %</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($members)): ?>
                                    <tr>
                                        <td colspan="<?= count($perf_procs) + 2 ?>" class="text-center text-muted py-4">No active team members found.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($members as $mu => $mm):
                                        $sum_of_percentages = 0;
                                        $emp_chart_labels[] = $mm['name'];
                                    ?>
                                    <tr>
                                        <td class="sticky-col" style="background: #ffffff !important; text-align: left !important;">
                                            <div class="fw-bold text-dark" style="font-size: 0.80rem;"><?= h($mm['name']) ?></div>
                                            <div class="text-muted" style="font-size: 0.68rem;">ID: <?= h($mu) ?></div>
                                        </td>
                                        <?php foreach ($perf_procs as $pk):
                                            $p_achieved = (int)round($dept_points[$pk][$mu] ?? 0);
                                            $p_total_target = (int)($proc_targets_by_user[$mu][$pk] ?? 0);
                                            $has_proc = !empty($member_has_proc[$mu][$pk]) || $p_achieved > 0 || $p_total_target > 0;

                                            $p_percent = 0;
                                            if ($p_total_target > 0) {
                                                $p_percent = ($p_achieved / $p_total_target) * 100;
                                                $sum_of_percentages += $p_percent;
                                            } elseif ($p_achieved > 0) {
                                                $p_percent = 100;
                                                $sum_of_percentages += 100;
                                            }
                                            $emp_proc_datasets[$pk]['data'][] = round($p_percent, 1);
                                            $emp_proc_datasets[$pk]['raw_achieved'][] = $p_achieved;
                                            $emp_proc_datasets[$pk]['raw_target'][] = $p_total_target;
                                            $cell_class = ($p_percent >= 100) ? 'text-success' : 'text-danger';
                                        ?>
                                        <td class="text-center">
                                            <?php if ($has_proc): ?>
                                                <div class="fw-bold <?= $cell_class ?>" style="font-size: 0.92rem;"><?= round($p_percent, 1) ?>%</div>
                                                <div class="text-muted" style="font-size: 0.68rem; white-space: nowrap;">
                                                    <?= number_format($p_achieved) ?> / <?= number_format($p_total_target) ?> * 100
                                                </div>
                                            <?php else: ?>
                                                <span class="text-muted opacity-50">—</span>
                                            <?php endif; ?>
                                        </td>
                                        <?php endforeach; ?>
                                        <?php
                                            $emp_chart_percentages[] = round($sum_of_percentages, 1);
                                            $err_info = $emp_errors_map[strtolower(trim((string)$m['name']))] ?? ['int' => 0, 'ext' => 0];
                                            $err_pts = ($err_info['int'] * 2) + ($err_info['ext'] * 4);
                                            $acc_pct = 0;
                                            if ($sum_of_percentages > 0) {
                                                $acc_pct = round((($sum_of_percentages - $err_pts) / $sum_of_percentages) * 100, 1);
                                                if ($acc_pct < 0) $acc_pct = 0;
                                                if ($acc_pct > 100) $acc_pct = 100;
                                            }
                                            $emp_accuracy_data[] = $acc_pct;
                                        ?>
                                        <td class="text-center" style="background: #f8fafc;">
                                            <div class="fw-bold text-dark" style="font-size: 0.95rem;"><?= round($sum_of_percentages, 1) ?>%</div>
                                            <div class="text-muted" style="font-size: 0.68rem;">Sum of Process %</div>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <?php
            $emp_proc_final_datasets = [];
            foreach ($emp_proc_datasets as $ds) {
                $has_any = false;
                foreach ($ds['data'] as $idx => $dv) {
                    if ($dv > 0 || ($ds['raw_achieved'][$idx] ?? 0) > 0 || ($ds['raw_target'][$idx] ?? 0) > 0) {
                        $has_any = true;
                        break;
                    }
                }
                if ($has_any) $emp_proc_final_datasets[] = $ds;
            }
            if (!empty($emp_chart_labels)) {
                $emp_proc_final_datasets[] = [
                    'label' => 'Accuracy (Meeting Report)',
                    'data' => $emp_accuracy_data,
                    'backgroundColor' => '#198754',
                    'borderRadius' => 3,
                    'stack' => 'accuracy',
                ];
            }
            $perf_period_label = date('d-M-Y', strtotime($range_start)) . ' to ' . date('d-M-Y', strtotime($range_end));
            ?>

            <!-- Employee Performance Charts Heading -->
            <div class="page-title-container mt-4 mb-3">
                <h5 class="mb-0 text-white"><i class="fas fa-chart-bar me-2"></i>Employee Performance Charts</h5>
            </div>

            <div class="row">
                <!-- Chart 1: Bar Chart -->
                <div class="col-12 mb-4">
                    <div class="card border-primary shadow-sm">
                        <div class="card-header bg-white border-primary">
                            <h6 class="mb-0 text-primary fw-bold d-flex align-items-center flex-wrap gap-2">
                                <span><i class="fas fa-bars me-2"></i>Employee Process Performance (Bar Chart)</span>
                                <span class="badge bg-primary-subtle text-primary border border-primary-subtle fw-semibold" style="font-size: 11.5px;">
                                    <i class="fas fa-calendar-alt me-1"></i><?= h($perf_period_label) ?>
                                </span>
                            </h6>
                            <small class="text-muted">Stacked bars representing individual process calculation: (Achieved / Target) * 100</small>
                        </div>
                        <div class="card-body" style="position: relative; height: 420px; width: 100%; padding: 15px;">
                            <?php if (empty($emp_chart_labels) || empty($emp_proc_final_datasets)): ?>
                                <div class="d-flex justify-content-center align-items-center h-100 text-muted">
                                    <div><i class="fas fa-chart-bar fa-3x mb-3 d-block text-center"></i>No data available.</div>
                                </div>
                            <?php else: ?>
                                <canvas id="employeeBarChart"></canvas>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Chart 2: Line Chart -->
                <div class="col-12 mb-4">
                    <div class="card border-primary shadow-sm">
                        <div class="card-header bg-white border-primary">
                            <h6 class="mb-0 text-primary fw-bold d-flex align-items-center flex-wrap gap-2">
                                <span><i class="fas fa-chart-line me-2"></i>Overall Employee Performance (Line Chart)</span>
                                <span class="badge bg-primary-subtle text-primary border border-primary-subtle fw-semibold" style="font-size: 11.5px;">
                                    <i class="fas fa-calendar-alt me-1"></i><?= h($perf_period_label) ?>
                                </span>
                            </h6>
                            <small class="text-muted">Summing the percentages: SUM(ARRAYFORMULA(Achieved / Target * 100))</small>
                        </div>
                        <div class="card-body" style="position: relative; height: 330px; width: 100%; padding: 15px;">
                            <?php if (empty($emp_chart_labels)): ?>
                                <div class="d-flex justify-content-center align-items-center h-100 text-muted">
                                    <div><i class="fas fa-chart-line fa-3x mb-3 d-block text-center"></i>No data available.</div>
                                </div>
                            <?php else: ?>
                                <canvas id="employeeLineChart"></canvas>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="tab-pane fade" id="tab-clsl" role="tabpanel">
            <?php require __DIR__ . '/../includes/cl_sl_tab.php'; ?>
        </div>

        <div class="tab-pane fade" id="tab-res" role="tabpanel">
            <div style="max-width: 960px; margin: 0 auto;">
            <div class="row g-2 mb-3">
                <div class="col-md-4">
                    <div class="prod-kpi-card kpi-blue" style="--kpi-accent:#4361ee;">
                        <div class="prod-kpi-icon" style="background:linear-gradient(135deg,#4361ee,#3f37c9);"><i class="fas fa-users"></i></div>
                        <div>
                            <div class="text-muted text-uppercase fw-semibold" style="font-size:0.68rem;">Active Members</div>
                            <div class="fs-5 fw-bold text-dark"><?= number_format($kpi_members) ?></div>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="prod-kpi-card kpi-amber" style="--kpi-accent:#f59e0b;">
                        <div class="prod-kpi-icon" style="background:linear-gradient(135deg,#f59e0b,#d97706);"><i class="fas fa-user-plus"></i></div>
                        <div>
                            <div class="text-muted text-uppercase fw-semibold" style="font-size:0.68rem;">Total Requirement</div>
                            <div class="fs-5 fw-bold text-dark" id="resTotalReq"><?= number_format($res_total_req) ?></div>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="prod-kpi-card kpi-rose" style="--kpi-accent:#ef4444;">
                        <div class="prod-kpi-icon" style="background:linear-gradient(135deg,#ef4444,#b91c1c);"><i class="fas fa-balance-scale"></i></div>
                        <div>
                            <div class="text-muted text-uppercase fw-semibold" style="font-size:0.68rem;">Total Balance (Recruited: <span id="resTotalRec"><?= number_format($res_total_rec) ?></span>)</div>
                            <div class="fs-5 fw-bold text-dark" id="resTotalBal"><?= number_format($res_total_bal) ?></div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="card shadow-sm">
                <div class="card-header bg-white fw-bold py-2">
                    <i class="fas fa-users me-1 text-warning"></i> Resources Required (<?= h($period_key) ?>)
                </div>
                <div class="card-body p-0">
                    <table id="resourcesTable" class="table table-bordered prod-table mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Dept</th>
                                <th class="text-center">Requirement</th>
                                <th class="text-center">Recruited</th>
                                <th class="text-center">Balance</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($resources as $dname => $vals):
                                $bal = $vals['requirement'] - $vals['recruited'];
                            ?>
                            <tr>
                                <td class="fw-semibold ps-3"><?= h($dname) ?></td>
                                <td>
                                    <input type="number" min="0" class="form-control form-control-sm text-center bg-warning-subtle"
                                           value="<?= $vals['requirement'] ?>"
                                           data-dept="<?= h($dname) ?>"
                                           onchange="saveResource(this)">
                                </td>
                                <td>
                                    <input type="number" min="0" class="form-control form-control-sm text-center"
                                           value="<?= $vals['recruited'] ?>"
                                           data-dept="<?= h($dname) ?>"
                                           onchange="saveResource(this)">
                                </td>
                                <td class="text-center fw-bold text-danger bal-cell"><?= $bal ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
const PERIOD_KEY = <?= json_encode($period_key) ?>;

let perfChartsInitialized = false;
function initProcessPerfCharts() {
    if (perfChartsInitialized) return;
    <?php if (!empty($emp_chart_labels)): ?>
    const barCanvas = document.getElementById('employeeBarChart');
    const lineCanvas = document.getElementById('employeeLineChart');
    const empOverallPercentages = <?= json_encode($emp_chart_percentages) ?>;
    const empChartLabels = <?= json_encode($emp_chart_labels) ?>;
    const empProcDatasets = <?= json_encode($emp_proc_final_datasets) ?>;

    if (barCanvas && empProcDatasets.length > 0) {
        const topLabelPlugin = {
            id: 'topLabelPlugin',
            afterDatasetsDraw(chart) {
                const ctx = chart.ctx;
                const metaList = chart.data.datasets.map((d, i) => chart.getDatasetMeta(i));
                chart.data.labels.forEach((label, i) => {
                    let procTopY = null, procX = null;
                    let accTopY = null, accX = null, accVal = 0;
                    metaList.forEach((meta, dsIdx) => {
                        const ds = chart.data.datasets[dsIdx];
                        if (!meta || !meta.data || !meta.data[i] || meta.hidden) return;
                        const bar = meta.data[i];
                        if (bar.y === undefined) return;
                        if (ds && ds.stack === 'accuracy') {
                            accTopY = bar.y;
                            accX = bar.x;
                            accVal = parseFloat(ds.data[i] || 0);
                        } else if (procTopY === null || bar.y < procTopY) {
                            procTopY = bar.y;
                            procX = bar.x;
                        }
                    });
                    const totalVal = empOverallPercentages[i];
                    const hasProcLbl = (procTopY !== null && procX !== null && totalVal !== undefined && totalVal > 0);
                    const hasAccLbl = (accTopY !== null && accX !== null && accVal > 0);
                    let accLabelY = accTopY !== null ? accTopY - 4 : 0;
                    if (hasProcLbl && hasAccLbl && Math.abs(procTopY - accTopY) < 12 && Math.abs(procX - accX) < 34) {
                        accLabelY = Math.min(procTopY, accTopY) - 14;
                    }
                    if (hasProcLbl) {
                        ctx.save();
                        ctx.font = 'bold 8.5px sans-serif';
                        ctx.fillStyle = '#1e293b';
                        ctx.textAlign = 'center';
                        ctx.fillText(totalVal + '%', procX, procTopY - 4);
                        ctx.restore();
                    }
                    if (hasAccLbl) {
                        ctx.save();
                        ctx.font = 'bold 8.5px sans-serif';
                        ctx.fillStyle = '#15803d';
                        ctx.textAlign = 'center';
                        ctx.fillText(accVal + '%', accX, accLabelY);
                        ctx.restore();
                    }
                });
            }
        };

        new Chart(barCanvas.getContext('2d'), {
            type: 'bar',
            plugins: [topLabelPlugin],
            data: { labels: empChartLabels, datasets: empProcDatasets },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                categoryPercentage: 0.88,
                barPercentage: 0.9,
                layout: { padding: { top: 24 } },
                plugins: {
                    legend: { position: 'top' },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                const label = context.dataset.label || '';
                                const percent = context.raw;
                                if (context.dataset.stack === 'accuracy') {
                                    return percent > 0 ? `${label}: ${percent}%` : null;
                                }
                                const achieved = context.dataset.raw_achieved[context.dataIndex];
                                const target = context.dataset.raw_target[context.dataIndex];
                                if (target === 0 && achieved === 0) return null;
                                return `${label}: ${percent}% (${achieved} / ${target} * 100)`;
                            }
                        },
                        filter: function(tooltipItem) {
                            if (tooltipItem.dataset.stack === 'accuracy') {
                                return (tooltipItem.raw || 0) > 0;
                            }
                            const achieved = tooltipItem.dataset.raw_achieved[tooltipItem.dataIndex];
                            const target = tooltipItem.dataset.raw_target[tooltipItem.dataIndex];
                            return (target > 0 || achieved > 0);
                        }
                    }
                },
                scales: {
                    x: { stacked: true },
                    y: {
                        stacked: true,
                        beginAtZero: true,
                        suggestedMax: 100,
                        ticks: { stepSize: 20 },
                        grace: '10%',
                        title: { display: true, text: 'Percentage (%)' }
                    }
                }
            }
        });
    }

    if (lineCanvas) {
        const lineDataLabelPlugin = {
            id: 'lineDataLabelPlugin',
            afterDatasetsDraw(chart) {
                const ctx = chart.ctx;
                const meta = chart.getDatasetMeta(0);
                if (meta && meta.data) {
                    meta.data.forEach((point, i) => {
                        const val = chart.data.datasets[0].data[i];
                        if (val !== undefined) {
                            ctx.save();
                            ctx.font = 'bold 11px sans-serif';
                            ctx.fillStyle = '#000000';
                            ctx.textAlign = 'center';
                            ctx.fillText(val + '%', point.x, point.y - 8);
                            ctx.restore();
                        }
                    });
                }
            }
        };

        const targetLine100Plugin = {
            id: 'targetLine100Plugin',
            afterDraw(chart) {
                const yScale = chart.scales.y;
                if (!yScale) return;
                const y100 = yScale.getPixelForValue(100);
                const left = chart.chartArea.left;
                const right = chart.chartArea.right;
                if (y100 !== undefined && y100 >= chart.chartArea.top && y100 <= chart.chartArea.bottom) {
                    const ctx = chart.ctx;
                    ctx.save();
                    ctx.beginPath();
                    ctx.moveTo(left, y100);
                    ctx.lineTo(right, y100);
                    ctx.strokeStyle = '#0f5132';
                    ctx.lineWidth = 2.5;
                    ctx.stroke();
                    ctx.font = 'bold 11px sans-serif';
                    ctx.fillStyle = '#0f5132';
                    ctx.textAlign = 'right';
                    ctx.fillText('100% Target', right - 6, y100 - 6);
                    ctx.restore();
                }
            }
        };

        new Chart(lineCanvas.getContext('2d'), {
            type: 'line',
            plugins: [lineDataLabelPlugin, targetLine100Plugin],
            data: {
                labels: empChartLabels,
                datasets: [{
                    label: 'Sum of Process Percentages (%)',
                    data: empOverallPercentages,
                    backgroundColor: 'rgba(13, 110, 253, 0.18)',
                    borderColor: 'rgb(13, 110, 253)',
                    borderWidth: 3,
                    pointBackgroundColor: 'rgb(13, 110, 253)',
                    pointBorderColor: '#ffffff',
                    pointBorderWidth: 1.5,
                    pointRadius: 5.5,
                    pointHoverRadius: 7.5,
                    fill: true,
                    tension: 0.3
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                categoryPercentage: 0.88,
                barPercentage: 0.9,
                layout: { padding: { top: 24 } },
                plugins: {
                    legend: { position: 'top' },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return `Total Overall: ${context.raw}%`;
                            }
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        suggestedMax: 100,
                        ticks: { stepSize: 20 },
                        grace: '10%',
                        title: { display: true, text: 'Overall Summed %' }
                    }
                }
            }
        });
    }
    <?php endif; ?>
    perfChartsInitialized = true;
}

document.addEventListener('DOMContentLoaded', function() {
    const perfTabBtn = document.getElementById('tab-perf-btn');
    if (perfTabBtn) {
        perfTabBtn.addEventListener('shown.bs.tab', function() {
            setTimeout(initProcessPerfCharts, 50);
        });
    }
});
function saveResource(inputEl) {
    const tr = inputEl.closest('tr');
    const dept = inputEl.getAttribute('data-dept');
    const inputs = tr.querySelectorAll('input[type="number"]');
    const req = Math.max(0, parseInt(inputs[0].value, 10) || 0);
    const rec = Math.max(0, parseInt(inputs[1].value, 10) || 0);
    inputs[0].value = req;
    inputs[1].value = rec;
    tr.querySelector('.bal-cell').textContent = req - rec;

    let totReq = 0, totRec = 0;
    document.querySelectorAll('#resourcesTable tbody tr').forEach(r => {
        const ins = r.querySelectorAll('input[type="number"]');
        if (ins.length >= 2) {
            totReq += parseInt(ins[0].value, 10) || 0;
            totRec += parseInt(ins[1].value, 10) || 0;
        }
    });
    const elReq = document.getElementById('resTotalReq');
    const elRec = document.getElementById('resTotalRec');
    const elBal = document.getElementById('resTotalBal');
    if (elReq) elReq.textContent = totReq.toLocaleString();
    if (elRec) elRec.textContent = totRec.toLocaleString();
    if (elBal) elBal.textContent = (totReq - totRec).toLocaleString();

    const fd = new FormData();
    fd.append('action', 'save_resource');
    fd.append('month_key', PERIOD_KEY);
    fd.append('dept', dept);
    fd.append('requirement', req);
    fd.append('recruited', rec);

    fetch(window.location.href, { method: 'POST', body: fd });
}
function applyStickyOffsets() {
    const tbl = document.getElementById('productionTable');
    if (!tbl) return;
    const headerRows = tbl.querySelectorAll('thead tr');
    if (!headerRows.length) return;
    const ths = Array.from(headerRows[0].querySelectorAll('th.sticky-col'));
    let left = 0;
    const offsets = [];
    ths.forEach((th, idx) => {
        const w = Math.ceil(th.getBoundingClientRect().width);
        th.style.minWidth = w + 'px';
        th.style.width = w + 'px';
        offsets[idx] = left;
        left += w;
    });
    tbl.querySelectorAll('.sticky-col').forEach(el => {
        const idx = parseInt(el.getAttribute('data-sticky-idx'), 10);
        if (!isNaN(idx) && offsets[idx] !== undefined) {
            el.style.setProperty('left', offsets[idx] + 'px', 'important');
        }
    });
    if (headerRows.length > 1) {
        const dayTh = headerRows[0].querySelector('th:not([rowspan])');
        const row1H = dayTh ? Math.round(dayTh.getBoundingClientRect().height) : 26;
        headerRows[1].querySelectorAll('th').forEach(th => {
            th.style.setProperty('top', row1H + 'px', 'important');
        });
    }
}
window.addEventListener('DOMContentLoaded', applyStickyOffsets);
window.addEventListener('load', applyStickyOffsets);
window.addEventListener('resize', applyStickyOffsets);

function exportProductionExcel() {
    const tbl = document.getElementById('productionTable');
    if (!tbl) return;
    const tdStyle = 'border:1px solid #94a3b8;padding:4px 8px;font-family:Calibri,Arial,sans-serif;font-size:10pt;';
    let html = '<html xmlns:x="urn:schemas-microsoft-com:office:excel"><head><meta charset="UTF-8"></head><body><table>';
    Array.from(tbl.rows).forEach((row, rIdx) => {
        html += '<tr>';
        Array.from(row.cells).forEach(cell => {
            const bg = rIdx < 2 ? 'background:#1e293b;color:#fff;font-weight:bold;' : '';
            const rs = cell.rowSpan > 1 ? ` rowspan="${cell.rowSpan}"` : '';
            const cs = cell.colSpan > 1 ? ` colspan="${cell.colSpan}"` : '';
            html += `<td${rs}${cs} style="${tdStyle}${bg}">${cell.textContent.trim()}</td>`;
        });
        html += '</tr>';
    });
    html += '</table></body></html>';
    const blob = new Blob([html], { type: 'application/vnd.ms-excel' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = 'Production_<?= h($range_start) ?>_to_<?= h($range_end) ?>.xls';
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
}
</script>
<div id="dailyLeaveMenu">
    <div class="dl-btn-grid">
        <button type="button" class="btn btn-sm fw-bold" style="background:#ef4444;color:#fff;" onclick="applyDailyLeave('L')">L</button>
        <button type="button" class="btn btn-sm fw-bold" style="background:#bbf7d0;color:#166534;" onclick="applyDailyLeave('CL')">CL</button>
        <button type="button" class="btn btn-sm fw-bold" style="background:#fde68a;color:#92400e;" onclick="applyDailyLeave('SL')">SL</button>
        <button type="button" class="btn btn-sm fw-bold" style="background:#bae6fd;color:#0369a1;" onclick="applyDailyLeave('EL')">EL</button>
        <button type="button" class="btn btn-sm fw-bold" style="background:#bbf7d0;color:#166534;" onclick="promptHalfLeave('1/2-CL')">1/2-CL</button>
        <button type="button" class="btn btn-sm fw-bold" style="background:#fde68a;color:#92400e;" onclick="promptHalfLeave('1/2-SL')">1/2-SL</button>
        <button type="button" class="btn btn-sm fw-bold" style="background:#bae6fd;color:#0369a1;" onclick="promptHalfLeave('1/2-EL')">1/2-EL</button>
        <button type="button" class="btn btn-sm fw-bold" style="background:#ef4444;color:#fff;" onclick="promptHalfLeave('1/2-L')">1/2-L</button>
        <button type="button" class="btn btn-sm fw-bold" style="background:#e2e8f0;color:#334155;" onclick="applyDailyLeave('H')">H</button>
        <button type="button" class="btn btn-sm fw-bold" style="background:#9333ea;color:#fff;" onclick="applyDailyLeave('MBL')">MBL</button>
        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="applyDailyLeave('')">Clear</button>
    </div>
    <div id="halfLeaveCommentBox" style="display:none; border-top:1px solid #e2e8f0; padding-top:6px;">
        <div class="mb-1">
            <input type="number" min="0" step="1" id="halfLeaveProdInput" class="form-control form-control-sm" placeholder="Enter production count..." />
        </div>
        <div class="d-flex justify-content-end gap-1">
            <button type="button" class="btn btn-xs btn-sm btn-outline-secondary" onclick="cancelHalfLeaveComment()">Cancel</button>
            <button type="button" class="btn btn-xs btn-sm btn-primary" onclick="submitHalfLeaveWithComment()">Save</button>
        </div>
    </div>
</div>
<script>
let activeLeaveCell = null;
let pendingHalfLeaveCode = '';
function openDailyLeavePicker(cell, ev) {
    ev.stopPropagation();
    activeLeaveCell = cell;
    const menu = document.getElementById('dailyLeaveMenu');
    const cBox = document.getElementById('halfLeaveCommentBox');
    const pInput = document.getElementById('halfLeaveProdInput');
    const existingLeave = (cell.getAttribute('data-leave') || '').trim();
    const existingHalfProd = (cell.getAttribute('data-half-prod') || '').trim();
    const existingPts = (cell.getAttribute('data-pts') || '0').trim();
    if (existingLeave.toUpperCase().startsWith('1/2-')) {
        pendingHalfLeaveCode = existingLeave;
        pInput.value = existingHalfProd !== '' ? existingHalfProd : existingPts;
        cBox.style.display = 'block';
    } else {
        pendingHalfLeaveCode = '';
        pInput.value = '';
        cBox.style.display = 'none';
    }
    const rect = cell.getBoundingClientRect();
    menu.style.display = 'flex';
    const left = Math.min(window.innerWidth - 285, Math.max(8, rect.left));
    const top = Math.min(window.innerHeight - 190, rect.bottom + 4);
    menu.style.left = left + 'px';
    menu.style.top = top + 'px';
}
function promptHalfLeave(code) {
    if (!activeLeaveCell) return;
    pendingHalfLeaveCode = code;
    const cBox = document.getElementById('halfLeaveCommentBox');
    const pInput = document.getElementById('halfLeaveProdInput');
    const hpAttr = (activeLeaveCell.getAttribute('data-half-prod') || '').trim();
    pInput.value = hpAttr !== '' ? hpAttr : (activeLeaveCell.getAttribute('data-pts') || '0').trim();
    cBox.style.display = 'block';
    pInput.focus();
}
function cancelHalfLeaveComment() {
    pendingHalfLeaveCode = '';
    document.getElementById('halfLeaveCommentBox').style.display = 'none';
}
function submitHalfLeaveWithComment() {
    if (!pendingHalfLeaveCode) return;
    const pInput = document.getElementById('halfLeaveProdInput');
    const rawProd = (pInput.value || '').trim();
    const halfProd = rawProd === '' ? 0 : Math.max(0, parseInt(rawProd, 10) || 0);
    applyDailyLeave(pendingHalfLeaveCode, '', halfProd);
}
function fmtHalfVal(v) {
    return (v % 1 === 0) ? String(v) : v.toFixed(1);
}
function applyDailyLeave(code, commentText = '', halfProdVal = null) {
    const menu = document.getElementById('dailyLeaveMenu');
    menu.style.display = 'none';
    if (!activeLeaveCell) return;
    const cell = activeLeaveCell;
    const uname = cell.getAttribute('data-user');
    const dt = cell.getAttribute('data-date');
    const oldPts = parseInt(cell.getAttribute('data-pts') || '0', 10);
    const basePts = parseInt(cell.getAttribute('data-base-pts') || String(oldPts), 10);

    const fd = new FormData();
    fd.append('action', 'save_daily_leave');
    fd.append('username', uname);
    fd.append('leave_date', dt);
    fd.append('leave_code', code);
    fd.append('leave_comment', commentText);
    if (halfProdVal !== null && code.toUpperCase().startsWith('1/2-')) {
        fd.append('half_prod', String(halfProdVal));
    }

    fetch(window.location.href, { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (!d.success) {
                if (d.message) alert(d.message);
                return;
            }
            const uc = code.toUpperCase();
            const isHalf = uc.startsWith('1/2-');
            const newPts = isHalf
                ? (halfProdVal !== null && !isNaN(halfProdVal) ? Math.max(0, parseInt(halfProdVal, 10)) : oldPts)
                : basePts;

            cell.setAttribute('data-leave', code);
            cell.setAttribute('data-comment', commentText);
            cell.setAttribute('data-pts', String(newPts));
            cell.setAttribute('data-half-prod', isHalf ? String(newPts) : '');
            if (commentText) {
                cell.classList.add('has-leave-comment');
            } else {
                cell.classList.remove('has-leave-comment');
            }
            cell.removeAttribute('title');
            cell.classList.remove('cell-leave', 'cell-leave-cl', 'cell-leave-sl', 'cell-leave-el', 'cell-leave-h', 'cell-leave-mbl', 'cell-val', 'cell-zero', 'cell-half-split');
            const cls = (uc === 'MBL') ? 'cell-leave-mbl'
                : ((uc === 'H') ? 'cell-leave-h'
                : (uc.includes('CL') ? 'cell-leave-cl'
                : (uc.includes('SL') ? 'cell-leave-sl'
                : (uc.includes('EL') ? 'cell-leave-el' : 'cell-leave'))));
            if (isHalf) {
                cell.classList.add('cell-half-split');
                cell.innerHTML = '';
                const wrap = document.createElement('div');
                wrap.className = 'half-split-wrap';
                const top = document.createElement('div');
                top.className = 'half-split-top ' + cls;
                top.textContent = code;
                const bot = document.createElement('div');
                bot.className = 'half-split-bot';
                bot.textContent = newPts.toLocaleString();
                wrap.appendChild(top);
                wrap.appendChild(bot);
                cell.appendChild(wrap);
            } else if (code !== '' && newPts === 0) {
                cell.classList.add(cls);
                cell.textContent = code;
            } else if (newPts > 0) {
                cell.classList.add('cell-val');
                cell.textContent = newPts.toLocaleString();
            } else {
                cell.classList.add('cell-zero');
                cell.textContent = '0';
            }
            const tr = cell.closest('tr');
            if (tr) {
                const delta = newPts - oldPts;
                if (delta !== 0) {
                    const totCell = tr.querySelector('.td-total-p');
                    if (totCell) {
                        const curTot = parseInt((totCell.textContent || '0').replace(/,/g, ''), 10) || 0;
                        totCell.textContent = Math.max(0, curTot + delta).toLocaleString();
                    }
                    const wkKey = cell.getAttribute('data-week') || '';
                    if (wkKey) {
                        const wkCell = tr.querySelector('.td-week[data-week="' + wkKey + '"]');
                        if (wkCell) {
                            const curWk = parseInt((wkCell.textContent || '0').replace(/,/g, ''), 10) || 0;
                            wkCell.textContent = Math.max(0, curWk + delta).toLocaleString();
                        }
                    }
                }
                let lvTot = 0, clTot = 0, slTot = 0, elTot = 0, lopTot = 0, hTot = 0;
                tr.querySelectorAll('.prod-day-cell').forEach(dc => {
                    const dl = (dc.getAttribute('data-leave') || '').trim().toUpperCase();
                    if (!dl) return;
                    const w = dl.includes('1/2') ? 0.5 : 1;
                    if (dl === 'H') { hTot += 1; }
                    else if (dl === 'CL' || dl === '1/2-CL') { clTot += w; lvTot += w; }
                    else if (dl === 'SL' || dl === '1/2-SL') { slTot += w; lvTot += w; }
                    else if (dl === 'EL' || dl === '1/2-EL') { elTot += w; lvTot += w; }
                    else if (dl === 'L' || dl === '1/2-L') { lopTot += w; lvTot += w; }
                    else if (dl !== 'MBL') { lvTot += w; }
                });
                const wtCell = tr.querySelector('.td-work-total');
                if (wtCell) {
                    const baseDays = parseInt(wtCell.getAttribute('data-base-days') || '0', 10);
                    wtCell.textContent = fmtHalfVal(Math.max(0, baseDays - hTot - lvTot));
                }
                const clCell = tr.querySelector('.td-cl-cnt'); if (clCell) clCell.textContent = fmtHalfVal(clTot);
                const slCell = tr.querySelector('.td-sl-cnt'); if (slCell) slCell.textContent = fmtHalfVal(slTot);
                const elCell = tr.querySelector('.td-el-cnt'); if (elCell) elCell.textContent = fmtHalfVal(elTot);
                const lopCell = tr.querySelector('.td-lop-cnt'); if (lopCell) lopCell.textContent = fmtHalfVal(lopTot);
                const lvCell = tr.querySelector('.td-leave-count'); if (lvCell) lvCell.textContent = fmtHalfVal(lvTot);
            }
        });
}
document.addEventListener('click', function(e) {
    const menu = document.getElementById('dailyLeaveMenu');
    if (menu && !menu.contains(e.target)) {
        menu.style.display = 'none';
    }
});
</script>
<div id="excelCommentPopup"></div>
<script>
(function() {
    const popup = document.getElementById('excelCommentPopup');
    document.addEventListener('mouseover', function(e) {
        const el = e.target.closest('.prod-day-cell.has-leave-comment');
        if (!el) return;
        const c = (el.getAttribute('data-comment') || '').trim();
        if (!c) return;
        popup.textContent = c;
        popup.style.display = 'block';
    });
    document.addEventListener('mousemove', function(e) {
        if (popup.style.display === 'block') {
            popup.style.left = Math.min(window.innerWidth - popup.offsetWidth - 10, e.clientX + 12) + 'px';
            popup.style.top = Math.max(8, e.clientY - popup.offsetHeight - 8) + 'px';
        }
    });
    document.addEventListener('mouseout', function(e) {
        if (e.target.closest('.prod-day-cell.has-leave-comment')) {
            popup.style.display = 'none';
        }
    });
})();
</script>
</body>
</html>
