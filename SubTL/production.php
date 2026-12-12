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
    $filter_month = date('n');
    $filter_year  = date('Y');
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

        $members[$uname] = [
            'username' => $uname,
            'name' => trim((string)$e['employee_name']),
            'team' => $dept,
            'shift' => shortShift($e['shift'] ?? ''),
            'exp' => calcExp($e['joining_date'] ?? ''),
            'process' => $proc_str,
            'leave_count' => 0,
            'total_p' => 0,
            'daily' => [],
            'leaves' => [],
        ];
    }
    $er->free();
}

// Helper to accumulate [username][date] += points
$prod_points = [];
function addProd(&$prod_points, $mysqli, $sql, $start, $end) {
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
    $range_start, $range_end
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
    $range_start, $range_end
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
    $range_start, $range_end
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
    $range_start, $range_end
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
    $range_start, $range_end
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
    $range_start, $range_end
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
    $range_start, $range_end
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
    $range_start, $range_end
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
    $range_start, $range_end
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
    $range_start, $range_end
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
    $range_start, $range_end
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
    $range_start, $range_end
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
    $range_start, $range_end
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
    $range_start, $range_end
);

// 5. AP Production (from ap_meeting.php)
addProd($prod_points, $mysqli,
    "SELECT a.process_member AS uname,
            DATE(a.date) AS dt,
            COALESCE(SUM(j.word_count), 0) AS pts
     FROM ap_assign a
     JOIN jobs j ON a.job_id = j.job_id
     WHERE COALESCE(a.process_member, '') != ''
       AND a.process_status = 'Completed'
       AND DATE(a.date) BETWEEN ? AND ?
     GROUP BY uname, dt",
    $range_start, $range_end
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
        if (strpos($rtype, 'CASUAL') !== false || $rtype === 'CL') $code = 'CL';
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

// Attach daily & weekly totals to members
foreach ($members as $u => &$m) {
    $m['weekly'] = [];
    foreach ($dates_list as $dstr) {
        $pts = (int)round($prod_points[$u][$dstr] ?? 0);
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
        .td-week { background-color: #f0fdf4 !important; font-weight: 700; color: #166534; text-align: right; }
        .td-total-p { background-color: #eef2ff !important; font-weight: 700; color: #1e3a8a; text-align: right; }
        .td-leave-cnt { background-color: #fef2f2 !important; font-weight: 700; color: #991b1b; text-align: center; }
        .cell-leave { background-color: #fed7aa !important; color: #9a3412 !important; font-weight: 700; text-align: center; }
        .cell-leave-cl { background-color: #bbf7d0 !important; color: #166534 !important; font-weight: 700; text-align: center; }
        .cell-val { text-align: right; font-weight: 600; color: #0f172a; }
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
            background: #ffffff; border-radius: 12px; padding: 14px 18px;
            border: 1px solid #e2e8f0; border-left: 4px solid var(--kpi-accent, #4361ee);
            box-shadow: 0 2px 8px rgba(15, 23, 42, 0.05);
            display: flex; align-items: center; gap: 14px; height: 100%;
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
            width: 42px; height: 42px; border-radius: 10px;
            display: flex; align-items: center; justify-content: center;
            color: #fff; font-size: 16px; flex-shrink: 0;
            transition: transform 0.24s cubic-bezier(0.22, 1, 0.36, 1);
        }
        .prod-kpi-card:hover .prod-kpi-icon {
            transform: scale(1.1) rotate(3deg);
        }
        #productionTable tbody tr td {
            transition: background-color 0.15s ease;
        }
        #productionTable tbody tr:hover td:not(.sticky-col):not(.td-week):not(.cell-leave):not(.cell-leave-cl) {
            background-color: #f1f5f9 !important;
        }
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
    $kpi_total_leaves = 0;
    $kpi_top_name = '—';
    $kpi_top_points = 0;
    foreach ($members as $km) {
        $kpi_total_points += (int)($km['total_p'] ?? 0);
        $kpi_total_leaves += (int)($km['leave_count'] ?? 0);
        if ((int)($km['total_p'] ?? 0) > $kpi_top_points) {
            $kpi_top_points = (int)$km['total_p'];
            $kpi_top_name = $km['name'] ?: $km['username'];
        }
    }
    ?>
    <div class="row g-3 mb-3">
        <div class="col-sm-6 col-lg-3">
            <div class="prod-kpi-card kpi-blue" style="--kpi-accent:#4361ee;">
                <div class="prod-kpi-icon" style="background:linear-gradient(135deg,#4361ee,#3f37c9);"><i class="fas fa-users"></i></div>
                <div>
                    <div class="text-muted text-uppercase fw-semibold" style="font-size:0.7rem;">Active Members</div>
                    <div class="fs-5 fw-bold text-dark"><?= number_format($kpi_members) ?></div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-3">
            <div class="prod-kpi-card kpi-emerald" style="--kpi-accent:#10b981;">
                <div class="prod-kpi-icon" style="background:linear-gradient(135deg,#10b981,#059669);"><i class="fas fa-chart-line"></i></div>
                <div>
                    <div class="text-muted text-uppercase fw-semibold" style="font-size:0.7rem;">Total Points</div>
                    <div class="fs-5 fw-bold text-dark"><?= number_format($kpi_total_points) ?></div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-3">
            <div class="prod-kpi-card kpi-amber" style="--kpi-accent:#f59e0b;">
                <div class="prod-kpi-icon" style="background:linear-gradient(135deg,#f59e0b,#d97706);"><i class="fas fa-trophy"></i></div>
                <div class="min-w-0">
                    <div class="text-muted text-uppercase fw-semibold" style="font-size:0.7rem;">Top Performer</div>
                    <div class="fw-bold text-dark text-truncate" style="font-size:0.95rem;" title="<?= h($kpi_top_name) ?>"><?= h($kpi_top_name) ?></div>
                    <small class="text-muted"><?= number_format($kpi_top_points) ?> pts</small>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-3">
            <div class="prod-kpi-card kpi-rose" style="--kpi-accent:#ef4444;">
                <div class="prod-kpi-icon" style="background:linear-gradient(135deg,#ef4444,#b91c1c);"><i class="fas fa-calendar-minus"></i></div>
                <div>
                    <div class="text-muted text-uppercase fw-semibold" style="font-size:0.7rem;">Leave Days</div>
                    <div class="fs-5 fw-bold text-dark"><?= number_format($kpi_total_leaves) ?></div>
                </div>
            </div>
        </div>
    </div>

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

    <!-- Production Grid -->
    <div class="card shadow-sm">
        <div class="card-header bg-white fw-bold py-2 d-flex justify-content-between align-items-center">
            <span><i class="fas fa-table me-1 text-primary"></i> Team Production Metrics</span>
            <span class="badge bg-secondary">Members: <?= count($members) ?></span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive" style="max-height: 660px;">
                <table id="productionTable" class="table table-bordered table-hover prod-table mb-0">
                    <thead>
                        <tr>
                            <th rowspan="2" class="sticky-col" data-sticky-idx="0" style="min-width:56px;">Team</th>
                            <th rowspan="2" class="sticky-col" data-sticky-idx="1" style="min-width:155px;">Name</th>
                            <th rowspan="2" class="sticky-col" data-sticky-idx="2">Shift</th>
                            <th rowspan="2" class="sticky-col" data-sticky-idx="3">EXP</th>
                            <th rowspan="2" class="sticky-col" data-sticky-idx="4">ID</th>
                            <th rowspan="2" class="sticky-col" data-sticky-idx="5">Process</th>
                            <th rowspan="2" class="sticky-col th-leave" data-sticky-idx="6">Leave</th>
                            <th rowspan="2" class="sticky-col th-total-p" data-sticky-idx="7">Total P</th>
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
                            <td colspan="<?= 8 + count($columns) ?>" class="text-center py-4 text-muted">No active team members found.</td>
                        </tr>
                        <?php else: ?>
                            <?php foreach ($members as $m):
                                $team_badge = 'bg-secondary';
                                if ($m['team'] === 'CE') $team_badge = 'bg-success';
                                elseif ($m['team'] === 'LE') $team_badge = 'bg-warning text-dark';
                                elseif ($m['team'] === 'TS') $team_badge = 'bg-info text-dark';
                                elseif ($m['team'] === 'QC') $team_badge = 'bg-primary';
                                elseif ($m['team'] === 'AP') $team_badge = 'bg-dark';
                            ?>
                            <tr>
                                <td class="text-center sticky-col" data-sticky-idx="0"><span class="badge <?= $team_badge ?>"><?= h($m['team']) ?></span></td>
                                <td class="fw-semibold sticky-col" data-sticky-idx="1"><?= h($m['name']) ?></td>
                                <td class="text-center sticky-col" data-sticky-idx="2"><?= h($m['shift']) ?></td>
                                <td class="text-center sticky-col" data-sticky-idx="3"><?= h($m['exp']) ?></td>
                                <td class="text-center fw-semibold sticky-col" data-sticky-idx="4"><?= h($m['username']) ?></td>
                                <td class="sticky-col" data-sticky-idx="5"><span title="<?= h($m['process']) ?>"><?= h(strlen($m['process']) > 26 ? substr($m['process'], 0, 24) . '...' : $m['process']) ?></span></td>
                                <td class="td-leave-cnt sticky-col" data-sticky-idx="6"><?= $m['leave_count'] ?></td>
                                <td class="td-total-p sticky-col" data-sticky-idx="7"><?= number_format($m['total_p']) ?></td>
                                <?php foreach ($columns as $col): ?>
                                    <?php if ($col['type'] === 'day'):
                                        $dstr = $col['date'];
                                        $lv = $m['leaves'][$dstr] ?? null;
                                        $pts = $m['daily'][$dstr] ?? 0;
                                        if ($lv !== null && $pts == 0):
                                            $lvClass = ($lv === 'CL') ? 'cell-leave-cl' : 'cell-leave';
                                    ?>
                                        <td class="<?= $lvClass ?>"><?= h($lv) ?></td>
                                    <?php elseif ($pts > 0): ?>
                                        <td class="cell-val"><?= number_format($pts) ?></td>
                                    <?php else: ?>
                                        <td class="cell-zero">0</td>
                                    <?php endif; ?>
                                    <?php else:
                                        $wpts = $m['weekly'][$col['week_key']] ?? 0;
                                    ?>
                                        <td class="td-week"><?= number_format($wpts) ?></td>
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

<script>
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
</body>
</html>
