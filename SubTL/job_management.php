<?php
// Helper functions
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

// Calculate days excluding Sundays
function getWorkingDaysWithoutSunday($startDate, $endDate = null) {
    if (empty($startDate) || $startDate == '0000-00-00' || $startDate == '0000-00-00 00:00:00' || $startDate == '30-11--0001') {
        return 0;
    }
    $start = new DateTime(date('Y-m-d', strtotime($startDate)));
    $end = !empty($endDate) && $endDate != '0000-00-00' && $endDate != '0000-00-00 00:00:00' 
            ? new DateTime(date('Y-m-d', strtotime($endDate))) 
            : new DateTime(date('Y-m-d'));
            
    if ($start > $end) return 0;
    
    $days = 0;
    $curr = clone $start;
    while ($curr < $end) {
        $curr->modify('+1 day');
        if ($curr->format('w') != 0) { // 0 = Sunday skip
            $days++;
        }
    }
    return $days;
}

require 'db.php';
session_start();

function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES); }

function isStageDone($status) {
    $s = strtolower(trim((string)$status));
    return ($s !== '' && (strpos($s, 'completed') !== false || strpos($s, 'done') !== false));
}
function pickVal(...$vals) {
    foreach ($vals as $v) {
        $t = trim((string)$v);
        if ($t !== '' && $t !== '0') return $t;
    }
    return '';
}
function nameOf($u, $map) {
    $u = trim((string)$u);
    if ($u === '') return '';
    return $map[$u] ?? $u;
}

$current_user = $_SESSION['username'] ?? '';
$uid = $_SESSION['uid'] ?? '';
if (!$current_user) {
    echo "<div class='alert alert-danger'>Session expired. Please log in again.</div>";
    exit;
}

// Auto-create per-stage holiday columns in jobs table if missing
$holiday_cols = ['h_ce', 'h_le', 'h_ts', 'h_qc'];
$existing_holiday_cols = [];
$col_res = $mysqli->query("SELECT COLUMN_NAME FROM information_schema.columns WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'jobs' AND COLUMN_NAME IN ('h_ce','h_le','h_ts','h_qc')");
if ($col_res) {
    while ($col_row = $col_res->fetch_row()) {
        $existing_holiday_cols[$col_row[0]] = true;
    }
    $col_res->free();
}
foreach ($holiday_cols as $h_col) {
    if (!isset($existing_holiday_cols[$h_col])) {
        $mysqli->query("ALTER TABLE jobs ADD COLUMN `$h_col` INT NULL DEFAULT NULL");
    }
}

// Handle AJAX holiday updates for CE, LE, TS, QC
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_holiday') {
    header('Content-Type: application/json');
    $job_id = (int)($_POST['job_id'] ?? 0);
    $field  = (string)($_POST['field'] ?? '');
    $raw    = trim((string)($_POST['value'] ?? ''));

    if ($job_id <= 0 || !in_array($field, $holiday_cols, true)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid request']);
        exit;
    }

    if ($raw === '') {
        $stmt_upd = $mysqli->prepare("UPDATE jobs SET `$field` = NULL WHERE job_id = ?");
        $stmt_upd->bind_param("i", $job_id);
    } else {
        $val = max(0, (int)$raw);
        $stmt_upd = $mysqli->prepare("UPDATE jobs SET `$field` = ? WHERE job_id = ?");
        $stmt_upd->bind_param("ii", $val, $job_id);
    }

    $ok = $stmt_upd && $stmt_upd->execute();
    if ($stmt_upd) {
        $stmt_upd->close();
    }
    echo json_encode(['success' => (bool)$ok]);
    exit;
}

// First, get the logged-in user's employee_name and reporting manager
$user_employee_name = '';
$logged_in_name = '';
$user_reporting_manager = '';
$user_sql = "SELECT employee_name, reporting_manager FROM employee_master WHERE employee_username = ?";
$stmt_user = $mysqli->prepare($user_sql);
$stmt_user->bind_param("s", $current_user);
$stmt_user->execute();
$stmt_user->bind_result($logged_in_name, $user_reporting_manager);
$stmt_user->fetch();
$stmt_user->close();

$user_employee_name = !empty($user_reporting_manager) ? $user_reporting_manager : $logged_in_name;

if (!$user_employee_name) {
    echo "<div class='alert alert-warning'>User profile not found. Please contact administrator.</div>";
    exit;
}

// Get all Team Leaders (user_role_id = 3) - Keep this for the dropdown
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
$selected_tl = trim($_GET['selected_tl'] ?? '');
$sort = $_GET['sort'] ?? 'j.job_date';
$dir  = $_GET['dir'] ?? 'DESC';
$dir  = strtoupper($dir)==='ASC' ? 'ASC' : 'DESC';

$valid_sorts = ['job_id','j.job_date','client_name','journal_issue','process','qc.dispatch_date'];
if (!in_array($sort, $valid_sorts)) $sort = 'j.job_date';

// Process stage mapping (Includes both PAG and TS processes)
$processStageMap = [
    'CE' => ['CE', 'LE'],
    'COMBINED+CE' => ['CE', 'LE'],
    'PAG' => ['PAG', 'QC'],
    'TS' => ['PAG', 'QC'],
    'CE+PAG' => ['CE', 'LE', 'PAG', 'QC'],
    'CE+TS' => ['CE', 'LE', 'PAG', 'QC'],
    'DIRECTTS' => ['CE', 'PAG', 'QC'],
    'CE+PAG+XML' => ['CE', 'LE', 'PAG', 'QC', 'XML'],
    'CE+TS+XML' => ['CE', 'LE', 'PAG', 'QC', 'XML'],
    'CE+XML' => ['CE', 'LE', 'XML'],
    'PAG+XML' => ['PAG', 'QC', 'XML'],
    'TS+XML' => ['PAG', 'QC', 'XML'],
    'XML' => ['XML'],
    'QC' => ['QC'],
    'PAG+QC' => ['PAG', 'QC'],
    'TS+QC' => ['PAG', 'QC'],
    'CE+PAG+QC' => ['CE', 'LE', 'PAG', 'QC'],
    'CE+TS+QC' => ['CE', 'LE', 'PAG', 'QC'],
    'PAG+QC+XML' => ['PAG', 'QC', 'XML'],
    'TS+QC+XML' => ['PAG', 'QC', 'XML'],
    'CE+PAG+QC+XML' => ['CE', 'LE', 'PAG', 'QC', 'XML'],
    'CE+TS+QC+XML' => ['CE', 'LE', 'PAG', 'QC', 'XML'],
];

// Get all team members under this reporting manager to keep their jobs visible
$team_users = [];
$stmt_team = $mysqli->prepare("SELECT employee_username FROM employee_master WHERE (reporting_manager = ? OR reporting_manager = ?) AND status = 'Active'");
if ($stmt_team) {
    $stmt_team->bind_param("ss", $user_employee_name, $logged_in_name);
    $stmt_team->execute();
    $res_team = $stmt_team->get_result();
    while ($row_team = $res_team->fetch_assoc()) {
        $team_users[] = "'" . $mysqli->real_escape_string($row_team['employee_username']) . "'";
    }
    $stmt_team->close();
}

$team_condition = "j.assigned_to = ?";
if (!empty($team_users)) {
    $team_list = implode(',', $team_users);
    $team_condition = "(j.assigned_to = ? OR j.assigned_to IN ($team_list) OR le.assigned_to_le IN ($team_list) OR ce.assigned_to_content IN ($team_list))";
}

$where = [$team_condition];
$params = [$user_employee_name];
$types  = 's';

// Fetch employee processes (based on logged in user)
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
$panme="";
while ($row = $res->fetch_assoc()) {
    $pname = strtoupper($row['process_name']??'');

    if (strpos($pname, 'CE') !== false) {
        $allowed_process_ids = array_merge($allowed_process_ids, [1,4,5,37]);
        $comb_res = $mysqli->query("SELECT job_id FROM job_master WHERE UPPER(REPLACE(job_name, ' ', '')) = 'COMBINED+CE' LIMIT 1");
        if ($comb_res && ($comb_row = $comb_res->fetch_assoc())) {
            $allowed_process_ids[] = (int)$comb_row['job_id'];
        }
    }
    if (strpos($pname, 'PAG') !== false) {
        $allowed_process_ids = array_merge($allowed_process_ids, [2,4,5]);
    }
    if (strpos($pname, 'CE') !== false || strpos($pname, 'PAG') !== false) {
        $dt_res = $mysqli->query("SELECT job_id FROM job_master WHERE job_name = 'Direct TS' LIMIT 1");
        if ($dt_res && ($dt_row = $dt_res->fetch_assoc())) {
            $allowed_process_ids[] = (int)$dt_row['job_id'];
        }
    }
    if (strpos($pname, 'XML') !== false) {
        $allowed_process_ids = array_merge($allowed_process_ids, [3,5,37]);
    }
}

// Remove duplicates and apply process filter
$allowed_process_ids = array_unique($allowed_process_ids);
if (!empty($allowed_process_ids)) {
    // Sanitize to ensure only integers are passed in the IN clause
    $clean_ids = array_map('intval', $allowed_process_ids);
    $where[] = "j.process_id IN (" . implode(',', $clean_ids) . ")";
}

// Gate Input/Output Sheet visibility until the process's final stage is completed & moved
$has_qc_crx_res = $mysqli->query("SHOW TABLES LIKE 'qc_crx'");
$has_qc_crx = ($has_qc_crx_res && $has_qc_crx_res->num_rows > 0);
if ($has_qc_crx_res) {
    $has_qc_crx_res->free();
}

$qc_crx_moved_cond = $has_qc_crx
    ? "EXISTS (SELECT 1 FROM qc_crx qcr WHERE qcr.job_id = j.job_id AND (qcr.is_moved = 1 OR qcr.qc_crx_stage = 'Moved'))"
    : "0 = 1";
$qc_crx_path_expr = $has_qc_crx
    ? "NULLIF(TRIM((SELECT qcr_p.path FROM qc_crx qcr_p WHERE qcr_p.job_id = j.job_id AND TRIM(COALESCE(qcr_p.path, '')) <> '' ORDER BY qcr_p.id DESC LIMIT 1)), '')"
    : "NULL";

$where[] = "(
    (UPPER(REPLACE(jm.job_name, ' ', '')) IN ('CE', 'CE+XML', 'COMBINED+CE') AND le.status_button = 'Moved')
    OR (UPPER(REPLACE(jm.job_name, ' ', '')) IN ('TS', 'PAG', 'CE+TS', 'CE+PAG', 'TS+XML', 'PAG+XML', 'CE+TS+XML', 'CE+PAG+XML', 'DIRECTTS') AND $qc_crx_moved_cond)
    OR (UPPER(REPLACE(jm.job_name, ' ', '')) NOT IN ('CE', 'CE+XML', 'COMBINED+CE', 'TS', 'PAG', 'CE+TS', 'CE+PAG', 'TS+XML', 'PAG+XML', 'CE+TS+XML', 'CE+PAG+XML', 'DIRECTTS'))
)";

// Fetch distinct client names visible on this page for the Client filter dropdown
$available_clients = [];
$client_dropdown_sql = "SELECT DISTINCT COALESCE(NULLIF(TRIM(c.team_client_name), ''), c.client_name) AS client_label
    FROM jobs j
    LEFT JOIN client_master c ON j.client_id = c.client_id
    LEFT JOIN job_master jm ON j.process_id = jm.job_id
    LEFT JOIN ce ON ce.job_id = j.job_id
    LEFT JOIN le ON le.job_id = j.job_id
    WHERE " . implode(" AND ", $where) . "
    ORDER BY client_label ASC";
$stmt_clients = $mysqli->prepare($client_dropdown_sql);
if ($stmt_clients) {
    if ($params) {
        $stmt_clients->bind_param($types, ...$params);
    }
    $stmt_clients->execute();
    $res_clients = $stmt_clients->get_result();
    while ($c_row = $res_clients->fetch_assoc()) {
        $lbl = trim((string)($c_row['client_label'] ?? ''));
        if ($lbl !== '') {
            $available_clients[] = $lbl;
        }
    }
    $stmt_clients->close();
}

// Search query filter
if ($q) {
    $where[] = "(c.client_name LIKE ? OR c.team_client_name LIKE ? OR j.journal_issue LIKE ? OR j.article LIKE ?)";
    $params = array_merge($params, ["%$q%", "%$q%", "%$q%", "%$q%"]);
    $types .= "ssss";
}

// Client filter
if ($filter_client) {
    $where[] = "COALESCE(NULLIF(TRIM(c.team_client_name), ''), c.client_name) = ?";
    $params[] = $filter_client;
    $types .= "s";
}

// Process filter
if ($filter_process) {
    $where[] = "jm.job_name = ?";
    $params[] = $filter_process;
    $types .= "s";
}

// Date range filters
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

$qc_crx_join_sql = $has_qc_crx
    ? "LEFT JOIN (
        SELECT q1.*
        FROM qc_crx q1
        INNER JOIN (SELECT job_id, MAX(id) AS max_id FROM qc_crx GROUP BY job_id) q2 ON q1.id = q2.max_id
    ) qcr ON qcr.job_id = j.job_id"
    : "";
$qc_crx_dispatch_expr = $has_qc_crx
    ? "COALESCE(
        CASE WHEN YEAR(qcr.dispatch_date) > 0 THEN qcr.dispatch_date END,
        CASE WHEN YEAR(qc.dispatch_date) > 0 THEN qc.dispatch_date END,
        CASE WHEN YEAR(j.dispatch_date) > 0 THEN j.dispatch_date END,
        CASE WHEN UPPER(REPLACE(jm.job_name, ' ', '')) IN ('CE', 'LE', 'CE+LE') AND le.status_button = 'Moved' AND YEAR(le.last_updated) > 0 THEN le.last_updated END,
        CASE WHEN qcr.id IS NOT NULL THEN (CASE WHEN (qcr.is_moved = 1 OR qcr.qc_crx_stage = 'Moved') AND YEAR(qcr.last_updated) > 0 THEN qcr.last_updated END) WHEN qc.is_moved = 1 AND YEAR(qc.last_updated) > 0 THEN qc.last_updated END
    )"
    : "COALESCE(
        CASE WHEN YEAR(qc.dispatch_date) > 0 THEN qc.dispatch_date END,
        CASE WHEN YEAR(j.dispatch_date) > 0 THEN j.dispatch_date END,
        CASE WHEN UPPER(REPLACE(jm.job_name, ' ', '')) IN ('CE', 'LE', 'CE+LE') AND le.status_button = 'Moved' AND YEAR(le.last_updated) > 0 THEN le.last_updated END,
        CASE WHEN qc.is_moved = 1 AND YEAR(qc.last_updated) > 0 THEN qc.last_updated END
    )";
$qc_crx_date_expr = $has_qc_crx
    ? "COALESCE(CASE WHEN YEAR(qcr.qc_date) > 0 THEN qcr.qc_date END, qc.qc_date)"
    : "qc.qc_date";
$qc_crx_status_expr = $has_qc_crx
    ? "COALESCE(NULLIF(TRIM(qc.status), ''), NULLIF(TRIM(qcr.status), ''), CASE WHEN qcr.is_moved = 1 OR qcr.qc_crx_stage = 'Moved' THEN 'Completed' END)"
    : "qc.status";
$qc_crx_assigned_expr = $has_qc_crx
    ? "COALESCE(NULLIF(TRIM(qcr.assigned_to_qc), ''), NULLIF(TRIM(qc.assigned_to_qc), ''))"
    : "qc.assigned_to_qc";
$qc_crx_upload_expr = $has_qc_crx
    ? "COALESCE(NULLIF(TRIM(qcr.upload_by), ''), NULLIF(TRIM(qc.upload_by), ''))"
    : "qc.upload_by";
$qc_crx_last_upd_expr = $has_qc_crx
    ? "COALESCE(CASE WHEN YEAR(qcr.last_updated) > 0 THEN qcr.last_updated END, qc.last_updated)"
    : "qc.last_updated";

$has_le_moved_by_res = $mysqli->query("SHOW COLUMNS FROM le LIKE 'moved_by'");
$has_le_moved_by = ($has_le_moved_by_res && $has_le_moved_by_res->num_rows > 0);
if ($has_le_moved_by_res) $has_le_moved_by_res->free();
$le_moved_by_expr = $has_le_moved_by ? "NULLIF(TRIM(le.moved_by), '')" : "NULL";

$has_ce_fqa_st_res = $mysqli->query("SHOW COLUMNS FROM ce LIKE 'fqa_status'");
$has_ce_fqa_st = ($has_ce_fqa_st_res && $has_ce_fqa_st_res->num_rows > 0);
if ($has_ce_fqa_st_res) $has_ce_fqa_st_res->free();
$ce_fqa_status_expr = $has_ce_fqa_st ? "ce.fqa_status AS ce_fqa_status" : "'' AS ce_fqa_status";

// Main query - updated to include dispatch_date from jobs and data from job_uploads
$sql = "SELECT 
    j.job_id, j.job_date, c.client_name, c.team_client_name, j.journal_issue, j.article,
    jm.job_name AS process, $qc_crx_dispatch_expr AS dispatch_date, j.file_path as jfile_path, j.assigned_to, j.assigned_ce, j.assigned_pag,
    j.h_ce, j.h_le, j.h_ts, j.h_qc,
    ce.eq as ce_eq, ce.ref as ce_ref, ce.images as ce_images, ce.tables_count as ce_tables,
    ce.ce_date, ce.done_by AS ce_done_by, ce.status AS ce_status, $ce_fqa_status_expr, ce.assigned_to_content, ce.last_updated AS ce_last_updated,
    le.le_date, le.done_by AS le_done_by, le.status AS le_status,
    le.last_updated AS le_moved_date, le.assigned_to_le, le.assigned_to_le_qc, le.status_button AS le_status_button,
    le.eq AS le_eq, le.images AS le_images, le.tables_count AS le_tables, le.word_count AS le_word_count,
    ce.fqa_count AS ce_fqa_count, ce.word_count AS ce_word_count, j.word_count AS job_word_count,
    pag.pag_date, pag.done_by AS pag_done_by, pag.status AS pag_status, pag.assigned_to_pag, pag.last_updated AS pag_last_updated,
    $qc_crx_date_expr AS qc_date, qc.done_by AS qc_done_by, $qc_crx_status_expr AS qc_status, $qc_crx_assigned_expr AS assigned_to_qc, $qc_crx_upload_expr AS qc_upload_by, $qc_crx_last_upd_expr AS qc_last_updated,
    pag.eq AS pag_eq, pag.pages, pag.images, pag.tables_count, j.due_date, qc.rtat, qc.atat,
    ju.upload_date, COALESCE($qc_crx_upload_expr, $le_moved_by_expr, ju.upload_by) AS upload_by, ju.file_path,
    COALESCE($qc_crx_path_expr, NULLIF(TRIM(qc.path), ''), NULLIF(TRIM(ju.file_path), '')) AS display_path

FROM jobs j
LEFT JOIN client_master c ON j.client_id=c.client_id
LEFT JOIN job_master jm ON j.process_id=jm.job_id

LEFT JOIN ce  ON ce.job_id=j.job_id
LEFT JOIN le  ON le.job_id=j.job_id
LEFT JOIN pag ON pag.job_id=j.job_id
LEFT JOIN qc  ON qc.job_id=j.job_id
$qc_crx_join_sql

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

$emp_map = [];
$emp_res = $mysqli->query("SELECT employee_username, employee_name FROM employee_master");
if ($emp_res) {
    while ($e = $emp_res->fetch_assoc()) {
        $emp_map[$e['employee_username']] = $e['employee_name'];
    }
}

// Calculate final status counts for dashboard
$status_counts = [
    'Need to Assign' => 0,
    'In Progress' => 0,
    'Completed' => 0,
    'Total' => 0
];

// CE Team, LE Team & PAG (TS) Team Specific Counts
$ce_counts = [
    'received' => 0,
    'assigned' => 0,
    'completed' => 0,
    'pending' => 0
];

$le_counts = [
    'received' => 0,
    'assigned' => 0,
    'completed' => 0,
    'pending' => 0
];

$pag_counts = [
    'received' => 0,
    'completed' => 0,
    'pages' => 0,
    'pending' => 0
];

$ap_counts = [
    'received' => 0,
    'assigned' => 0,
    'completed' => 0,
    'pending' => 0
];
$ap_where = [];
$ap_params = [];
$ap_types = '';
if (!empty($from_date)) {
    $ap_where[] = "DATE(COALESCE(CASE WHEN YEAR(date) > 0 THEN date END, created_at)) >= ?";
    $ap_params[] = $from_date;
    $ap_types .= 's';
}
if (!empty($to_date)) {
    $ap_where[] = "DATE(COALESCE(CASE WHEN YEAR(date) > 0 THEN date END, created_at)) <= ?";
    $ap_params[] = $to_date;
    $ap_types .= 's';
}
$ap_sql = "SELECT COUNT(*) AS rcd,
    COALESCE(SUM(CASE WHEN COALESCE(process_member,'') <> '' OR (COALESCE(status,'') <> '' AND LOWER(TRIM(status)) <> 'need to assign') THEN 1 ELSE 0 END), 0) AS asgn,
    COALESCE(SUM(CASE WHEN LOWER(TRIM(COALESCE(status,''))) LIKE '%completed%' OR LOWER(TRIM(COALESCE(status,''))) LIKE '%done%' THEN 1 ELSE 0 END), 0) AS comp
    FROM ap_assign" . (!empty($ap_where) ? " WHERE " . implode(" AND ", $ap_where) : "");
$stmt_ap = $mysqli->prepare($ap_sql);
if ($stmt_ap) {
    if ($ap_params) {
        $stmt_ap->bind_param($ap_types, ...$ap_params);
    }
    $stmt_ap->execute();
    if ($ap_r = $stmt_ap->get_result()->fetch_assoc()) {
        $ap_counts['received']  = (int)$ap_r['rcd'];
        $ap_counts['assigned']  = (int)$ap_r['asgn'];
        $ap_counts['completed'] = (int)$ap_r['comp'];
        $ap_counts['pending']   = max(0, $ap_counts['received'] - $ap_counts['completed']);
    }
    $stmt_ap->close();
}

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
            
            // For CE / Combined + CE process, LE stage is ONLY considered completed if status_button is 'Moved'
            $stage_is_done = isStageDone($stage_status);
            if ($stage === 'LE' && in_array($normalized_process, ['CE', 'COMBINED+CE'], true) && ($row['le_status_button'] ?? '') !== 'Moved') {
                $stage_is_done = false;
            }
            
            if (!$stage_is_done) {
                $all_completed = false;
                
                if ($stage_status === 'In Progress' || isStageDone($stage_status)) {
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

        // --- 1. CE Team Counts Calculation ---
        $is_ce_job = in_array('CE', $required_stages) || (strpos($normalized_process, 'CE') !== false);
        if ($is_ce_job) {
            $ce_counts['received']++;
            $ce_is_done = isStageDone($row['ce_status'] ?? '');
            
            $ce_emp = !empty($row['assigned_to_content']) ? $row['assigned_to_content'] : (!empty($row['assigned_ce']) ? $row['assigned_ce'] : ($row['ce_done_by'] ?? ''));
            if (!empty($ce_emp) || ($row['ce_status'] ?? '') !== 'Need to Assign') {
                $ce_counts['assigned']++;
            }
            
            if ($ce_is_done) {
                $ce_counts['completed']++;
            } else {
                $ce_counts['pending']++;
            }
        }

        // --- 1B. LE Team Counts Calculation ---
        $is_le_job = in_array('LE', $required_stages) || (strpos($normalized_process, 'LE') !== false) || (strpos($normalized_process, 'CE') !== false);
        if ($is_le_job) {
            $le_counts['received']++;
            $le_is_done = isStageDone($row['le_status'] ?? '');

            $le_emp = !empty($row['assigned_to_le']) ? $row['assigned_to_le'] : (!empty($row['assigned_to_le_qc']) ? $row['assigned_to_le_qc'] : ($row['le_done_by'] ?? ''));
            if (!empty($le_emp) || (($row['le_status'] ?? '') !== '' && ($row['le_status'] ?? '') !== 'Need to Assign')) {
                $le_counts['assigned']++;
            }

            if ($le_is_done) {
                $le_counts['completed']++;
            } else {
                $le_counts['pending']++;
            }
        }

        // --- 2. PAG (TS) Team Counts Calculation ---
        $is_pag_job = in_array('PAG', $required_stages) || (strpos($normalized_process, 'PAG') !== false) || (strpos($normalized_process, 'TS') !== false);
        if ($is_pag_job) {
            $pag_counts['received']++;
            $pag_is_done = isStageDone($row['pag_status'] ?? '');
            
            if ($pag_is_done) {
                $pag_counts['completed']++;
            } else {
                $pag_counts['pending']++;
            }
            
            // Sum of Pages
            $pages_num = intval(preg_replace('/[^0-9]/', '', (string)($row['pages'] ?? 0)));
            $pag_counts['pages'] += $pages_num;
        }
        
        // Store for table display
        $row['final_status'] = $final_status;
        $all_jobs[] = $row;
    }
}

?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css"/>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css"/>
<!-- Global Tapasi Stylesheet -->
<link rel="stylesheet" href="../custom_style.css?v=<?= file_exists(__DIR__ . '/../custom_style.css') ? filemtime(__DIR__ . '/../custom_style.css') : 1 ?>">
<style>
@keyframes ioFadeUp {
    from { opacity: 0; transform: translateY(10px); }
    to { opacity: 1; transform: translateY(0); }
}
@keyframes ioCardBounce {
    0%   { transform: translateY(0); }
    40%  { transform: translateY(-6px); }
    70%  { transform: translateY(-2px); }
    100% { transform: translateY(-4px); }
}
.team-summary-box {
    background: #ffffff; border: 1px solid #e2e8f0; border-radius: 10px;
    padding: 8px 10px; box-shadow: 0 1px 4px rgba(0,0,0,0.04);
    animation: ioFadeUp 0.35s ease both;
    transition: transform 0.22s ease, box-shadow 0.22s ease;
}
.team-summary-box:hover {
    box-shadow: 0 8px 20px rgba(15, 23, 42, 0.08);
}
.team-summary-title { font-size: 0.78rem; font-weight: 700; margin-bottom: 6px; display: flex; align-items: center; gap: 6px; }
.mini-kpi {
    border-radius: 7px; color: #fff; padding: 5px 6px; text-align: center;
    transition: transform 0.22s cubic-bezier(0.22, 1, 0.36, 1), box-shadow 0.22s ease;
    cursor: pointer;
}
.mini-kpi:hover {
    animation: ioCardBounce 0.45s ease-in-out forwards;
    box-shadow: 0 8px 18px rgba(15, 23, 42, 0.14);
}
.mini-kpi .kpi-icon {
    transition: transform 0.22s cubic-bezier(0.22, 1, 0.36, 1);
}
.mini-kpi:hover .kpi-icon {
    transform: scale(1.12) rotate(3deg);
}
.mini-kpi .count { font-size: 1.05rem; font-weight: 700; line-height: 1.1; }
.mini-kpi .label { font-size: 0.66rem; opacity: 0.92; white-space: nowrap; }
table td { vertical-align: middle; padding: 2px 3px; white-space: nowrap; font-size: 0.66rem; }
#jobTable {
    table-layout: auto;
    margin-bottom: 0;
}
#jobTable thead th {
    background-color: #5e6b77 !important;
    font-weight: bold;
    font-size: 0.60rem !important;
    text-transform: uppercase;
    letter-spacing: 0.01em;
    color: white !important;
    padding: 3px 3px !important;
    border: 1px solid #495057 !important;
    position: sticky !important;
    top: 0 !important;
    z-index: 20 !important;
    white-space: normal !important;
    line-height: 1.1 !important;
    text-align: center !important;
    vertical-align: middle !important;
}
#jobTable tbody td {
    font-size: 0.66rem !important;
    padding: 2px 3px !important;
    line-height: 1.15 !important;
    white-space: nowrap;
}
#jobTable .badge {
    font-size: 0.60rem !important;
    padding: 1px 4px !important;
}

/* Compact column widths */
#jobTable th:nth-child(1), #jobTable td:nth-child(1),
#jobTable th:nth-child(2), #jobTable td:nth-child(2),
#jobTable th:nth-child(3), #jobTable td:nth-child(3) {
    max-width: 56px;
    min-width: 48px;
    text-align: center;
}
#jobTable th:nth-child(16) {
    min-width: 115px;
    white-space: nowrap !important;
    text-align: center;
}
#jobTable td:nth-child(16) {
    min-width: 115px;
    white-space: nowrap !important;
    text-align: left !important;
}
#jobTable th:nth-child(17), #jobTable td:nth-child(17) {
    min-width: 72px;
    white-space: nowrap !important;
    text-align: center;
}
#jobTable th:nth-child(20), #jobTable td:nth-child(20) {
    white-space: nowrap !important;
    text-align: center;
}
#jobTable th:nth-child(4), #jobTable td:nth-child(4) {
    min-width: 185px;
    max-width: 210px;
    overflow: hidden;
    text-overflow: ellipsis;
}
#jobTable th:nth-child(5), #jobTable td:nth-child(5),
#jobTable th:nth-child(6), #jobTable td:nth-child(6) {
    min-width: 175px;
    max-width: 240px;
    white-space: normal !important;
    overflow-wrap: anywhere;
    word-break: break-word;
}
#jobTable th:nth-child(7), #jobTable td:nth-child(7),
#jobTable th:nth-child(8), #jobTable td:nth-child(8),
#jobTable th:nth-child(9), #jobTable td:nth-child(9),
#jobTable th:nth-child(10), #jobTable td:nth-child(10),
#jobTable th:nth-child(18), #jobTable td:nth-child(18),
#jobTable th:nth-child(19), #jobTable td:nth-child(19) {
    max-width: 38px;
    min-width: 28px;
    text-align: center;
}
#jobTable th:nth-child(11), #jobTable td:nth-child(11) {
    max-width: 52px;
    text-align: center;
}

/* Sticky columns 1..6 (LE Comp. Date through Articles) */
#jobTable thead th:nth-child(-n+6) {
    position: sticky !important;
    top: 0 !important;
    z-index: 30 !important;
    background-color: #5e6b77 !important;
}
#jobTable tbody td:nth-child(-n+6) {
    position: sticky !important;
    z-index: 10 !important;
}
#jobTable tbody tr:nth-child(odd) td:nth-child(-n+6) {
    background-color: #ffffff !important;
}
#jobTable tbody tr:nth-child(even) td:nth-child(-n+6) {
    background-color: #f2f4f6 !important;
}
#jobTable tbody tr:hover td:nth-child(-n+6) {
    background-color: #e2e8f0 !important;
}
#jobTable thead th:nth-child(6),
#jobTable tbody td:nth-child(6) {
    border-right: 2px solid #94a3b8 !important;
    box-shadow: 2px 0 4px rgba(0, 0, 0, 0.1) !important;
}

/* Client name in blue text */
#jobTable tbody td.client-name-cell {
    color: #0d6efd !important;
    font-weight: 400;
}

/* EQN column: compact width + pink fill */
#jobTable th.eqn-col,
#jobTable td.eqn-cell {
    min-width: 34px !important;
    width: 34px !important;
    text-align: center !important;
}
#jobTable tbody tr td.eqn-cell,
#jobTable tbody tr:hover td.eqn-cell {
    background-color: #fbcfe8 !important;
    --bs-table-bg: #fbcfe8 !important;
    --bs-table-accent-bg: #fbcfe8 !important;
    box-shadow: inset 0 0 0 9999px #fbcfe8 !important;
    color: #831843 !important;
    font-weight: 700 !important;
}

/* Path column: green fill */
#jobTable tbody tr td.path-cell,
#jobTable tbody tr:hover td.path-cell {
    background-color: #198754 !important;
    --bs-table-bg: #198754 !important;
    --bs-table-accent-bg: #198754 !important;
    box-shadow: inset 0 0 0 9999px #198754 !important;
    color: #ffffff !important;
    font-weight: 400 !important;
    text-align: left !important;
    padding-left: 6px !important;
}

/* Stage columns (CE, LE, TS, QC): full cell fill for Completed (green) and In Progress (orange) */
#jobTable tbody tr td.stage-cell-completed,
#jobTable tbody tr:hover td.stage-cell-completed {
    background-color: #198754 !important;
    --bs-table-bg: #198754 !important;
    --bs-table-accent-bg: #198754 !important;
    box-shadow: inset 0 0 0 9999px #198754 !important;
    color: #ffffff !important;
}
#jobTable tbody tr td.stage-cell-progress,
#jobTable tbody tr:hover td.stage-cell-progress {
    background-color: #fd7e14 !important;
    --bs-table-bg: #fd7e14 !important;
    --bs-table-accent-bg: #fd7e14 !important;
    box-shadow: inset 0 0 0 9999px #fd7e14 !important;
    color: #ffffff !important;
}
#jobTable tbody tr td.stage-cell-completed *,
#jobTable tbody tr td.stage-cell-progress * {
    color: #ffffff !important;
}
#jobTable thead th:nth-child(13),
#jobTable thead th:nth-child(14),
#jobTable thead th:nth-child(15),
#jobTable thead th:nth-child(16),
#jobTable tbody td:nth-child(13),
#jobTable tbody td:nth-child(14),
#jobTable tbody td:nth-child(15),
#jobTable tbody td:nth-child(16) {
    text-align: center !important;
}

/* --- Vibrant Color Scheme --- */
.status-in-progress {
    background-color: #FF6347; 
    color: white; 
    font-weight: 600;
    border-radius: 10px;
    padding: 2px 6px;
    font-size: 0.66rem;
    display: inline-block;
}

.status-completed {
    background-color: #009688; 
    color: white; 
    font-weight: 600;
    border-radius: 10px;
    padding: 2px 6px;
    font-size: 0.66rem;
    display: inline-block;
}

.status-need-to-assign {
    background-color: #FFA500; 
    color: white; 
    font-weight: 600;
    border-radius: 10px;
    padding: 2px 6px;
    font-size: 0.66rem;
    display: inline-block;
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
/* 8 Unique Gradient Colors for Summary Cards */
.card-ce-received  { background: linear-gradient(135deg, #4f46e5, #7c3aed); }
.card-ce-assigned  { background: linear-gradient(135deg, #ea580c, #f97316); }
.card-ce-completed { background: linear-gradient(135deg, #059669, #10b981); }
.card-ce-pending   { background: linear-gradient(135deg, #e11d48, #f43f5e); }

.card-ts-received  { background: linear-gradient(135deg, #0284c7, #06b6d4); }
.card-ts-completed { background: linear-gradient(135deg, #0d9488, #14b8a6); }
.card-ts-pages     { background: linear-gradient(135deg, #9333ea, #c026d3); }
.card-ts-pending   { background: linear-gradient(135deg, #d97706, #f59e0b); }

.dashboard-card .count {
    font-size: 2rem;
    font-weight: bold;
    margin-bottom: 5px;
}
.dashboard-card .label {
    font-size: 0.9rem;
    opacity: 0.9;
}

/* Team Leader Badge */
.team-leader-badge {
    background: linear-gradient(45deg, #8e2de2, #4a00e0);
    color: white;
    border-radius: 20px;
    padding: 8px 16px;
    font-size: 1rem;
    font-weight: 600;
    display: inline-block;
}

/* Assigned TL Column */
.tl-column {
    min-width: 150px;
}
html.tl-portal body .mini-kpi.card-ce-received,
html.tl-portal body .mini-kpi.card-ts-received,
html body .mini-kpi.card-ce-received,
html body .mini-kpi.card-ts-received {
    background: linear-gradient(135deg, #eef2ff 0%, #e0e7ff 100%) !important;
    background-color: #eef2ff !important;
}
html.tl-portal body .mini-kpi.card-ce-assigned,
html body .mini-kpi.card-ce-assigned {
    background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%) !important;
    background-color: #fffbeb !important;
}
html.tl-portal body .mini-kpi.card-ce-completed,
html.tl-portal body .mini-kpi.card-ts-completed,
html body .mini-kpi.card-ce-completed,
html body .mini-kpi.card-ts-completed {
    background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%) !important;
    background-color: #ecfdf5 !important;
}
html.tl-portal body .mini-kpi.card-ce-pending,
html.tl-portal body .mini-kpi.card-ts-pending,
html body .mini-kpi.card-ce-pending,
html body .mini-kpi.card-ts-pending {
    background: linear-gradient(135deg, #fef2f2 0%, #fee2e2 100%) !important;
    background-color: #fef2f2 !important;
}
html.tl-portal body .mini-kpi.card-ts-pages,
html body .mini-kpi.card-ts-pages {
    background: linear-gradient(135deg, #f5f3ff 0%, #ede9fe 100%) !important;
    background-color: #f5f3ff !important;
}
</style>
<?php require 'header.php';?>

<div class="container-fluid">
    <div class="page-title-container" style="background-color: #6c757d !important; background: #6c757d !important; color: #ffffff !important; padding: 8px 16px !important; border-radius: 10px !important; margin-bottom: 10px !important; display: flex !important; justify-content: space-between !important; align-items: center !important;">
        <h2 class="mb-0 text-white" style="color: #ffffff !important; font-size: 1.25rem !important; margin: 0 !important;">
            <i class="fas fa-chart-pie me-2" style="color: #ffffff !important;"></i>Input & Output
        </h2>
        <button type="button" class="btn btn-success btn-sm" onclick="exportTableToExcel('jobTable', 'Input_Output_Sheet')">
            <i class="fas fa-file-excel me-1"></i> Export Excel
        </button>
    </div>

    <!-- Compact 1-Row Team Summary Cards (CE, LE, PAG/TS, AP) -->
    <div class="row g-2 mb-2">
        <div class="col-lg-3 col-md-6">
            <div class="team-summary-box">
                <div class="team-summary-title text-primary"><i class="fas fa-file-signature"></i> CE Team</div>
                <div class="row g-1">
                    <div class="col-3"><div class="mini-kpi card-ce-received"><div class="count"><?= $ce_counts['received'] ?></div><div class="label">Received</div><div class="kpi-icon"><i class="fas fa-inbox"></i></div></div></div>
                    <div class="col-3"><div class="mini-kpi card-ce-assigned"><div class="count"><?= $ce_counts['assigned'] ?></div><div class="label">Assigned</div><div class="kpi-icon"><i class="fas fa-user-check"></i></div></div></div>
                    <div class="col-3"><div class="mini-kpi card-ce-completed"><div class="count"><?= $ce_counts['completed'] ?></div><div class="label">Completed</div><div class="kpi-icon"><i class="fas fa-check-circle"></i></div></div></div>
                    <div class="col-3"><div class="mini-kpi card-ce-pending"><div class="count"><?= $ce_counts['pending'] ?></div><div class="label">Pending</div><div class="kpi-icon"><i class="fas fa-hourglass-half"></i></div></div></div>
                </div>
            </div>
        </div>
        <div class="col-lg-3 col-md-6">
            <div class="team-summary-box">
                <div class="team-summary-title text-info"><i class="fas fa-chart-line"></i> LE Team</div>
                <div class="row g-1">
                    <div class="col-3"><div class="mini-kpi card-ce-received"><div class="count"><?= $le_counts['received'] ?></div><div class="label">Received</div><div class="kpi-icon"><i class="fas fa-inbox"></i></div></div></div>
                    <div class="col-3"><div class="mini-kpi card-ce-assigned"><div class="count"><?= $le_counts['assigned'] ?></div><div class="label">Assigned</div><div class="kpi-icon"><i class="fas fa-user-check"></i></div></div></div>
                    <div class="col-3"><div class="mini-kpi card-ce-completed"><div class="count"><?= $le_counts['completed'] ?></div><div class="label">Completed</div><div class="kpi-icon"><i class="fas fa-check-circle"></i></div></div></div>
                    <div class="col-3"><div class="mini-kpi card-ce-pending"><div class="count"><?= $le_counts['pending'] ?></div><div class="label">Pending</div><div class="kpi-icon"><i class="fas fa-hourglass-half"></i></div></div></div>
                </div>
            </div>
        </div>
        <div class="col-lg-3 col-md-6">
            <div class="team-summary-box">
                <div class="team-summary-title text-success"><i class="fas fa-file-invoice"></i> PAG (TS) Team</div>
                <div class="row g-1">
                    <div class="col-3"><div class="mini-kpi card-ts-received"><div class="count"><?= $pag_counts['received'] ?></div><div class="label">Received</div><div class="kpi-icon"><i class="fas fa-inbox"></i></div></div></div>
                    <div class="col-3"><div class="mini-kpi card-ts-completed"><div class="count"><?= $pag_counts['completed'] ?></div><div class="label">Completed</div><div class="kpi-icon"><i class="fas fa-check-circle"></i></div></div></div>
                    <div class="col-3"><div class="mini-kpi card-ts-pages"><div class="count"><?= number_format($pag_counts['pages']) ?></div><div class="label">TS Pages</div><div class="kpi-icon"><i class="fas fa-file-lines"></i></div></div></div>
                    <div class="col-3"><div class="mini-kpi card-ts-pending"><div class="count"><?= $pag_counts['pending'] ?></div><div class="label">Pending</div><div class="kpi-icon"><i class="fas fa-hourglass-half"></i></div></div></div>
                </div>
            </div>
        </div>
        <div class="col-lg-3 col-md-6">
            <div class="team-summary-box">
                <div class="team-summary-title text-warning"><i class="fas fa-layer-group"></i> AP Team</div>
                <div class="row g-1">
                    <div class="col-3"><div class="mini-kpi card-ce-received"><div class="count"><?= $ap_counts['received'] ?></div><div class="label">Received</div><div class="kpi-icon"><i class="fas fa-inbox"></i></div></div></div>
                    <div class="col-3"><div class="mini-kpi card-ce-assigned"><div class="count"><?= $ap_counts['assigned'] ?></div><div class="label">Assigned</div><div class="kpi-icon"><i class="fas fa-user-check"></i></div></div></div>
                    <div class="col-3"><div class="mini-kpi card-ce-completed"><div class="count"><?= $ap_counts['completed'] ?></div><div class="label">Completed</div><div class="kpi-icon"><i class="fas fa-check-circle"></i></div></div></div>
                    <div class="col-3"><div class="mini-kpi card-ce-pending"><div class="count"><?= $ap_counts['pending'] ?></div><div class="label">Pending</div><div class="kpi-icon"><i class="fas fa-hourglass-half"></i></div></div></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Compact Single-Row Filter Form -->
    <div class="card mb-2">
        <div class="card-body py-2 px-3">
            <form method="get" class="row g-2 align-items-end">
                <div class="col-md-2">
                    <label class="form-label small mb-0">Search</label>
                    <input type="text" name="q" placeholder="Client/Issue/Article" value="<?=h($q)?>" class="form-control form-control-sm">
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-0">Client</label>
                    <select name="client" class="form-select form-select-sm">
                        <option value="">All Clients</option>
                        <?php foreach ($available_clients as $client_opt): ?>
                            <option value="<?= h($client_opt) ?>" <?= $filter_client === $client_opt ? 'selected' : '' ?>><?= h($client_opt) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-1">
                    <label class="form-label small mb-0">Process</label>
                    <select name="process" class="form-select form-select-sm">
                        <option value="">All</option>
                        <option value="PAG" <?=$filter_process==='PAG'?'selected':''?>>TS</option>
                        <option value="CE+PAG" <?=$filter_process==='CE+PAG'?'selected':''?>>CE+TS</option>
                        <option value="CE" <?=$filter_process==='CE'?'selected':''?>>CE</option>
                        <option value="LE" <?=$filter_process==='LE'?'selected':''?>>LE</option>
                        <option value="QC" <?=$filter_process==='QC'?'selected':''?>>QC</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-0">From Date</label>
                    <input type="date" name="from_date" value="<?= h($from_date) ?>" class="form-control form-control-sm">
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-0">To Date</label>
                    <input type="date" name="to_date" value="<?= h($to_date) ?>" class="form-control form-control-sm">
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-0">Sort</label>
                    <div class="d-flex gap-1">
                        <select name="sort" class="form-select form-select-sm">
                            <option value="j.job_date" <?=$sort==='j.job_date'?'selected':''?>>Date</option>
                            <option value="client_name" <?=$sort==='client_name'?'selected':''?>>Client</option>
                            <option value="journal_issue" <?=$sort==='journal_issue'?'selected':''?>>Issue</option>
                            <option value="process" <?=$sort==='process'?'selected':''?>>Process</option>
                            <option value="qc.dispatch_date" <?=$sort==='qc.dispatch_date'?'selected':''?>>Dispatch</option>
                        </select>
                        <select name="dir" class="form-select form-select-sm" style="width: 72px; flex-shrink: 0;">
                            <option value="DESC" <?=$dir==='DESC'?'selected':''?>>DESC</option>
                            <option value="ASC" <?=$dir==='ASC'?'selected':''?>>ASC</option>
                        </select>
                    </div>
                </div>
                <div class="col-md-1 d-flex gap-1">
                    <button class="btn btn-primary btn-sm flex-grow-1 text-nowrap px-2" type="submit">
                        <i class="fas fa-filter"></i> Apply
                    </button>
                    <a href="job_management.php" class="btn btn-outline-secondary btn-sm text-nowrap px-2">
                        <i class="fas fa-undo"></i>
                    </a>
                </div>
            </form>
        </div>
    </div>

    <!-- Table -->
    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive" style="max-height:650px; overflow:auto;">
                <table class="table table-striped table-bordered" id="jobTable">
                    <thead class="table-light">
                        <tr>
                        <th>LE Comp. Date</th>
                        <th>CE Comp. Date</th>
                        <th>Rec. Date</th>
                        <th>Client</th>
                        <th>Journal</th>
                        <th>Articles</th>
                        <th>PAE</th>
                        <th class="eqn-col">EQ</th>
                        <th>IMG</th>
                        <th>TAB</th>
                        <th>Word Count</th>
                        <th>Process</th>
                        <th>CE</th>
                        <th>LE</th>
                        <th>TS</th>
                        <th>QC</th>
                        <th>Due Date</th>
                        <th>R-TAT</th>
                        <th>A-TAT</th>
                        <th>Dispatch Date</th>
                        <th>Upload By</th>
                        <th>Path</th>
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
                                $status_class = '';
                                if ($final_status === 'Completed') {
                                    $status_class = 'status-completed';
                                } elseif ($final_status === 'In Progress') {
                                    $status_class = 'status-in-progress';
                                } else {
                                    $status_class = 'status-need-to-assign';
                                }
                        ?>
                        <tr>
                            <?php 
$le_is_done_flag = (isStageDone($row['le_status']) && ($row['process'] !== 'CE' || ($row['le_status_button'] ?? '') === 'Moved'));
?>
<td><?= ($le_is_done_flag && !empty($row['le_moved_date'])) ? formatDateOnly(substr($row['le_moved_date'],0,10),'d M') : '—' ?></td>
                            <td><?= !empty($row['ce_date']) ? formatDateOnly(substr($row['ce_date'],0,10),'d M') : '—' ?></td>
                            <td><?= formatDateTime($row['job_date'], 'd M') ?></td>
                            <td class="client-name-cell" title="<?=h($row['team_client_name'] ?: $row['client_name'])?>"><?=h($row['team_client_name'] ?: $row['client_name'])?></td>
                            <td title="<?=h($row['journal_issue'])?>"><?=h($row['journal_issue'])?></td>
                            <td title="<?=h($row['article'])?>"><?=h($row['article'])?></td>
                            <td><?= h(pickVal($row['pages'])) ?></td>
                            <td class="eqn-cell"><?= h(pickVal($row['pag_eq'], $row['le_eq'], $row['ce_eq'])) ?></td>
                            <td><?= h(pickVal($row['images'], $row['le_images'], $row['ce_images'])) ?></td>
                            <td><?= h(pickVal($row['tables_count'], $row['le_tables'], $row['ce_tables'])) ?></td>
                            <td><?= h(pickVal($row['le_word_count'], $row['ce_fqa_count'], $row['ce_word_count'], $row['job_word_count']) ?: '0') ?></td>

                            <!-- Process Column -->
                            <td><?= h($row['process'] ?? '—') ?></td>

                            <!-- CE -->
                            <?php
                                $ce_required = in_array('CE', $required_stages);
                                $ce_emp = $ce_required ? trim((string)(!empty($row['assigned_to_content']) ? $row['assigned_to_content'] : (!empty($row['assigned_ce']) ? $row['assigned_ce'] : ($row['ce_done_by'] ?? '')))) : '';
                                $ce_st = $ce_required ? ($row['ce_status'] ?? 'Need to Assign') : '';
                                $ce_fqa_raw = $ce_required ? trim((string)($row['assigned_to'] ?? '')) : '';
                                $ce_fqa_st = strtolower(trim((string)($row['ce_fqa_status'] ?? '')));
                                $ce_fqa_done = ($ce_fqa_raw !== '' && isset($emp_map[$ce_fqa_raw]) && (in_array($ce_fqa_st, ['completed', 'done', 'fqa completed'], true) || isStageDone($ce_st)));
                                $ce_fqa_emp = $ce_fqa_done ? $ce_fqa_raw : '';
                                $ce_done_with_emp = (($ce_emp !== '' || $ce_fqa_emp !== '') && isStageDone($ce_st));
                                $ce_cell_cls = $ce_required ? ($ce_done_with_emp ? 'stage-cell-completed' : ($ce_st === 'In Progress' && ($ce_emp !== '' || $ce_fqa_emp !== '') ? 'stage-cell-progress' : '')) : '';
                            ?>
                            <td class="<?= $ce_cell_cls ?>">
                            <?php if ($ce_required && ($ce_emp !== '' || $ce_fqa_emp !== '')): ?>
                                <div class="fw-normal">
                                    <?php if ($ce_emp !== ''): ?>
                                        <span class="emp-id-hover" data-emp-name="<?= h(nameOf($ce_emp, $emp_map)) ?>"><?= h($ce_emp) ?></span>
                                    <?php else: ?>—<?php endif; ?>
                                    <?php if ($ce_fqa_emp !== ''): ?>
                                        / <span class="emp-id-hover" data-emp-name="<?= h(nameOf($ce_fqa_emp, $emp_map)) ?>"><?= h($ce_fqa_emp) ?></span>
                                    <?php endif; ?>
                                </div>
                                <?php if (!$ce_done_with_emp && $ce_st !== 'In Progress' && !isStageDone($ce_st)): ?>
                                    <span class="badge mt-1 bg-secondary"><?= h($ce_st) ?></span>
                                <?php endif; ?>
                            <?php else: ?>—<?php endif; ?>
                            </td>

                            <!-- LE -->
                            <?php
                                $le_required = in_array('LE', $required_stages);
                                $le_st = $le_required ? ($row['le_status'] ?? 'Need to Assign') : '';
                                $le_completed_now = $le_required && (isStageDone($le_st) && ($row['process'] !== 'CE' || ($row['le_status_button'] ?? '') === 'Moved'));
                                $le_in_progress_now = $le_required && !$le_completed_now && ($le_st === 'In Progress' || isStageDone($le_st));
                                $le_cell_cls = $le_completed_now ? 'stage-cell-completed' : ($le_in_progress_now ? 'stage-cell-progress' : '');
                            ?>
                            <td class="<?= $le_cell_cls ?>">
                            <?php if ($le_required): ?>
                                <?php
                                    $le_emp_id = trim((string)($row['assigned_to_le'] ?: $row['le_done_by']));
                                    $le_qc_id = trim((string)($row['assigned_to_le_qc'] ?? ''));
                                ?>
                                <div class="fw-normal">
                                    <?php if ($le_emp_id !== ''): ?>
                                        <span class="emp-id-hover" data-emp-name="<?= h(nameOf($le_emp_id, $emp_map)) ?>"><?= h($le_emp_id) ?></span>
                                    <?php else: ?>—<?php endif; ?>
                                    <?php if ($le_qc_id !== ''): ?>
                                        / <span class="emp-id-hover" data-emp-name="<?= h(nameOf($le_qc_id, $emp_map)) ?>"><?= h($le_qc_id) ?></span>
                                    <?php endif; ?>
                                </div>
                                <?php if (!$le_completed_now && !$le_in_progress_now): ?>
                                    <span class="badge mt-1 bg-secondary">Need to Assign</span>
                                <?php endif; ?>
                            <?php else: ?>—<?php endif; ?>
                            </td>

                            <!-- PAG -->
                            <?php
                                $pag_required = in_array('PAG', $required_stages);
                                $pag_st = $pag_required ? ($row['pag_status'] ?? 'Need to Assign') : '';
                                $pag_cell_cls = $pag_required ? (isStageDone($pag_st) ? 'stage-cell-completed' : ($pag_st === 'In Progress' ? 'stage-cell-progress' : '')) : '';
                            ?>
                            <td class="<?= $pag_cell_cls ?>">
                            <?php if ($pag_required):
                                $pag_emp = !empty($row['assigned_to_pag']) ? $row['assigned_to_pag'] : (!empty($row['assigned_pag']) ? $row['assigned_pag'] : ($row['pag_done_by'] ?? ''));
                            ?>
                                <div class="fw-normal emp-id-hover" data-emp-name="<?= h(nameOf($pag_emp, $emp_map)) ?>"><?= h($pag_emp ?: '—') ?></div>
                                <?php if (!isStageDone($pag_st) && $pag_st !== 'In Progress'): ?>
                                    <span class="badge mt-1 bg-secondary"><?= h($pag_st) ?></span>
                                <?php endif; ?>
                            <?php else: ?>—<?php endif; ?>
                            </td>

                            <!-- QC -->
                            <?php
                                $qc_required = in_array('QC', $required_stages);
                                $qc_st = $qc_required ? ($row['qc_status'] ?? 'Need to Assign') : '';
                                $qc_cell_cls = $qc_required ? (isStageDone($qc_st) ? 'stage-cell-completed' : ($qc_st === 'In Progress' ? 'stage-cell-progress' : '')) : '';
                            ?>
                            <td class="<?= $qc_cell_cls ?>">
                            <?php if ($qc_required): ?>
                                <?php $qc_emp_id = ($row['assigned_to_qc'] ?: $row['qc_done_by']); ?>
                                <div class="fw-normal emp-id-hover" data-emp-name="<?= h(nameOf($qc_emp_id, $emp_map)) ?>"><?= h($qc_emp_id ?: '—') ?></div>
                                <?php if (!isStageDone($qc_st) && $qc_st !== 'In Progress'): ?>
                                    <span class="badge mt-1 bg-secondary"><?= h($qc_st) ?></span>
                                <?php endif; ?>
                            <?php else: ?>—<?php endif; ?>
                            </td>

                            <td><?= formatDateOnly($row['due_date'], 'd M') ?></td>

                            <?php 
                                // 1. R-TAT
                                $rtat_days = 0;
                                if (!empty($row['job_date']) && !empty($row['due_date']) && $row['due_date'] != '0000-00-00' && $row['job_date'] != '0000-00-00') {
                                    $rec_ts = strtotime(substr($row['job_date'], 0, 10));
                                    $due_ts = strtotime(substr($row['due_date'], 0, 10));
                                    if ($rec_ts && $due_ts) {
                                        $rtat_days = round(abs($due_ts - $rec_ts) / 86400);
                                    }
                                }

                                // 2. A-TAT
                                $atat_days = 0;
                                if (!empty($row['job_date']) && $row['job_date'] != '0000-00-00') {
                                    $rec_ts   = strtotime(substr($row['job_date'], 0, 10));
                                    $today_ts = strtotime(date('Y-m-d'));
                                    if ($rec_ts && $today_ts) {
                                        $diff = round(($today_ts - $rec_ts) / 86400);
                                        $atat_days = max(0, $diff);
                                    }
                                }
                            ?>
                            <td><?= $rtat_days ?></td>
                            <td><?= $atat_days ?></td>

                            <!-- Dispatch Date -->
                            <td>
                                <?php if (!empty($row['dispatch_date']) && $row['dispatch_date'] != '0000-00-00 00:00:00' && $row['dispatch_date'] != '30-11--0001 00:00'): ?>
                                    <?= formatDateOnly(substr($row['dispatch_date'],0,10), 'd M') ?>
                                <?php else: ?>
                                    Not Dispatched
                                <?php endif; ?>
                            </td>

                            <td>
                                <?php 
                                    $up_user = trim((string)($row['upload_by'] ?? ''));
                                    if (!empty($up_user) && $up_user !== '—') {
                                        echo '<span class="emp-id-hover" data-emp-name="' . h(nameOf($up_user, $emp_map)) . '">' . h($up_user) . '</span>';
                                    } else {
                                        echo '—';
                                    }
                                ?>
                            </td>
                            
                            <!-- Path -->
                            <td class="path-cell">
                                <?= !empty($row['display_path']) ? h($row['display_path']) : '—' ?>
                            </td>
                        </tr>
                        <?php endforeach; else: ?>
                        <tr><td colspan="20" class="text-center">No jobs found assigned to you.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
function updateStageHoliday(inputEl, jobId, field, badgeId, shouldSave) {
  var rawVal = inputEl.value.trim();
  var hVal = rawVal === '' ? 0 : Math.max(0, parseInt(rawVal, 10) || 0);
  if (rawVal !== '' && parseInt(rawVal, 10) < 0) {
    inputEl.value = 0;
  }
  var baseTat = parseInt(inputEl.getAttribute('data-base-tat'), 10) || 0;
  var adjTat = Math.max(0, baseTat - hVal);
  var badge = document.getElementById(badgeId);
  if (badge) {
    badge.textContent = adjTat + ' ' + (adjTat === 1 ? 'Day' : 'Days');
  }
  if (!shouldSave) return;

  var formData = new FormData();
  formData.append('action', 'update_holiday');
  formData.append('job_id', jobId);
  formData.append('field', field);
  formData.append('value', rawVal === '' ? '' : hVal);

  fetch(window.location.href, {
    method: 'POST',
    body: formData
  }).catch(function(err) {
    console.error('Failed to save holiday:', err);
  });
}

function exportTableToExcel(tableID, filename=''){
  var table = document.getElementById(tableID);
  if (!table) return;
  var baseStyle = 'border:1px solid #94a3b8;padding:4px 6px;font-family:Calibri,Arial,sans-serif;font-size:10.5pt;text-align:center;';
  var html = '<html xmlns:x="urn:schemas-microsoft-com:office:excel"><head><meta charset="UTF-8"></head><body><table>';

  Array.from(table.rows).forEach(function(row, rIdx) {
    var isHeader = row.parentElement && row.parentElement.tagName === 'THEAD';
    html += '<tr>';
    Array.from(row.cells).forEach(function(cell) {
      var style = baseStyle;
      var text = '';
      var inp = cell.querySelector('input');
      var sel = cell.querySelector('select');
      if (inp) {
        text = inp.value || '';
      } else if (sel) {
        text = sel.value || '';
      } else {
        text = (cell.innerText || cell.textContent || '').replace(/\s+/g, ' ').trim();
      }

      if (isHeader) {
        style += 'background:#495057;color:#ffffff;font-weight:bold;';
      } else if (cell.classList.contains('stage-cell-completed') || cell.classList.contains('path-cell')) {
        style += 'background:#198754;color:#ffffff;font-weight:bold;';
      } else if (cell.classList.contains('stage-cell-progress')) {
        style += 'background:#fd7e14;color:#ffffff;font-weight:bold;';
      } else if (cell.classList.contains('eqn-cell')) {
        style += 'background:#fbcfe8;color:#831843;font-weight:bold;';
      } else {
        var badge = cell.querySelector('.badge, .status-completed, .status-in-progress, .status-need-to-assign');
        if (badge) {
          var cls = badge.className || '';
          if (cls.indexOf('bg-success') !== -1 || cls.indexOf('status-completed') !== -1) {
            style += 'background:#d1e7dd;color:#0f5132;font-weight:bold;';
          } else if (cls.indexOf('bg-danger') !== -1) {
            style += 'background:#f8d7da;color:#842029;font-weight:bold;';
          } else if (cls.indexOf('bg-warning') !== -1 || cls.indexOf('status-in-progress') !== -1 || cls.indexOf('status-need-to-assign') !== -1) {
            style += 'background:#fff3cd;color:#664d03;font-weight:bold;';
          } else if (cls.indexOf('bg-primary') !== -1 || cls.indexOf('bg-info') !== -1) {
            style += 'background:#cfe2ff;color:#084298;font-weight:bold;';
          }
        }
      }
      var safeText = text.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
      html += '<td style="' + style + '">' + safeText + '</td>';
    });
    html += '</tr>';
  });

  html += '</table></body></html>';
  var blob = new Blob([html], { type: 'application/vnd.ms-excel' });
  var downloadLink = document.createElement("a");
  filename = filename ? filename + '.xls' : 'export.xls';
  downloadLink.href = URL.createObjectURL(blob);
  downloadLink.download = filename;
  document.body.appendChild(downloadLink);
  downloadLink.click();
  document.body.removeChild(downloadLink);
}

function updateStickyColumns() {
  var table = document.getElementById('jobTable');
  if (!table) return;
  var headerRow = table.querySelector('thead tr');
  if (!headerRow) return;
  var ths = headerRow.children;
  var stickyCount = Math.min(6, ths.length);
  var leftOffsets = [];
  var cumLeft = 0;
  for (var i = 0; i < stickyCount; i++) {
    leftOffsets.push(cumLeft);
    cumLeft += ths[i].getBoundingClientRect().width;
  }
  for (var i = 0; i < stickyCount; i++) {
    ths[i].style.left = leftOffsets[i] + 'px';
  }
  var bodyRows = table.querySelectorAll('tbody tr');
  for (var r = 0; r < bodyRows.length; r++) {
    var tds = bodyRows[r].children;
    if (tds.length < stickyCount) continue;
    for (var i = 0; i < stickyCount; i++) {
      tds[i].style.left = leftOffsets[i] + 'px';
    }
  }
}
document.addEventListener('DOMContentLoaded', updateStickyColumns);
window.addEventListener('resize', updateStickyColumns);
</script>
<style>
.emp-id-hover { cursor: pointer; }
#excelCommentPopup {
  position: fixed;
  z-index: 99999;
  display: none;
  background: #fffbeb;
  color: #1e293b;
  border: 1px solid #d97706;
  border-radius: 4px;
  padding: 5px 10px;
  font-size: 0.78rem;
  font-weight: 500;
  box-shadow: 2px 4px 10px rgba(0,0,0,0.18);
  pointer-events: none;
  white-space: nowrap;
}
#excelCommentPopup::after {
  content: '';
  position: absolute;
  top: 0;
  right: 0;
  border-style: solid;
  border-width: 0 7px 7px 0;
  border-color: transparent #dc2626 transparent transparent;
}
</style>
<div id="excelCommentPopup"></div>
<script>
(function() {
  const popup = document.getElementById('excelCommentPopup');
  document.addEventListener('mouseover', function(e) {
    const el = e.target.closest('.emp-id-hover');
    if (!el) return;
    const name = (el.getAttribute('data-emp-name') || '').trim();
    if (!name || name === '—') return;
    popup.textContent = name;
    popup.style.display = 'block';
  });
  document.addEventListener('mousemove', function(e) {
    if (popup.style.display === 'block') {
      popup.style.left = Math.min(window.innerWidth - popup.offsetWidth - 10, e.clientX + 12) + 'px';
      popup.style.top = Math.max(8, e.clientY - popup.offsetHeight - 8) + 'px';
    }
  });
  document.addEventListener('mouseout', function(e) {
    if (e.target.closest('.emp-id-hover')) {
      popup.style.display = 'none';
    }
  });
})();
</script>