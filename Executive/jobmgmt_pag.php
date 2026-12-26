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
session_start();

// Ensure report_hold_days table exists & handle H-column AJAX update
$mysqli->query("CREATE TABLE IF NOT EXISTS report_hold_days (
    report_type VARCHAR(20) NOT NULL,
    record_id INT NOT NULL,
    h_days INT NOT NULL DEFAULT 0,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (report_type, record_id)
)");
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_h_days') {
    header('Content-Type: application/json');
    if (session_status() === PHP_SESSION_NONE) session_start();
    $h_allowed_users = ['TPS032', 'TPS005', 'TPS033'];
    if (!in_array(strtoupper(trim((string)($_SESSION['username'] ?? ''))), $h_allowed_users, true)) {
        echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
        exit;
    }
    $rec_id = (int)($_POST['record_id'] ?? 0);
    $h_val = max(0, (int)($_POST['h_days'] ?? 0));
    if ($rec_id > 0) {
        $stmt_h = $mysqli->prepare("INSERT INTO report_hold_days (report_type, record_id, h_days) VALUES ('pag', ?, ?) ON DUPLICATE KEY UPDATE h_days = VALUES(h_days)");
        if ($stmt_h) {
            $stmt_h->bind_param("ii", $rec_id, $h_val);
            $ok = $stmt_h->execute();
            $stmt_h->close();
            echo json_encode(['status' => $ok ? 'success' : 'error']);
            exit;
        }
    }
    echo json_encode(['status' => 'error']);
    exit;
}
$h_days_map = [];
$res_h_map = $mysqli->query("SELECT record_id, h_days FROM report_hold_days WHERE report_type = 'pag'");
if ($res_h_map) {
    while ($h_r = $res_h_map->fetch_assoc()) {
        $h_days_map[(int)$h_r['record_id']] = (int)$h_r['h_days'];
    }
}

// Ensure table_status & assigned_to_table columns exist in pag table
$check_ts_col = $mysqli->query("SHOW COLUMNS FROM pag LIKE 'table_status'");
if ($check_ts_col && $check_ts_col->num_rows == 0) {
    $mysqli->query("ALTER TABLE pag ADD COLUMN table_status VARCHAR(100) DEFAULT 'Need to Assign'");
}
$check_tat_col = $mysqli->query("SHOW COLUMNS FROM pag LIKE 'assigned_to_table'");
if ($check_tat_col && $check_tat_col->num_rows == 0) {
    $mysqli->query("ALTER TABLE pag ADD COLUMN assigned_to_table VARCHAR(100) NULL DEFAULT NULL");
}
$check_rem_col = $mysqli->query("SHOW COLUMNS FROM pag LIKE 'remarks'");
if ($check_rem_col && $check_rem_col->num_rows == 0) {
    $mysqli->query("ALTER TABLE pag ADD COLUMN remarks VARCHAR(255) NULL DEFAULT NULL");
}
foreach ([
    'table_fqa_status' => "VARCHAR(100) DEFAULT 'Need to Assign'",
    'assigned_to_table_fqa' => "VARCHAR(100) NULL DEFAULT NULL",
    'ts_fqa_status' => "VARCHAR(100) DEFAULT 'Need to Assign'",
    'assigned_to_ts_fqa' => "VARCHAR(100) NULL DEFAULT NULL"
] as $pag_fqa_col => $pag_fqa_def) {
    $chk_pf = $mysqli->query("SHOW COLUMNS FROM pag LIKE '$pag_fqa_col'");
    if ($chk_pf && $chk_pf->num_rows == 0) {
        $mysqli->query("ALTER TABLE pag ADD COLUMN $pag_fqa_col $pag_fqa_def");
    }
}

function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES); }

// Returns the badge class: green for completed-type statuses, otherwise info
function simpleStatusBadge($status, $default = 'Pending') {
    $st = trim((string)$status);
    if ($st === '') $st = $default;
    $done = ['Completed', 'Done', 'LE Done', 'LE-QC Done', 'LE & LE-QC Done', 'W-Complete', 'ID_Complete'];
    $isDone = false;
    foreach ($done as $d) {
        if (strcasecmp($st, $d) === 0) { $isDone = true; break; }
    }
    if ($isDone) {
        return '<span class="badge" style="background-color: #28a745; color: white; padding: 4px 8px; border-radius: 4px; font-size: 11px;">' . h($st) . '</span>';
    }
    return '<span class="badge bg-info">' . h($st) . '</span>';
}

$current_user = $_SESSION['username'] ?? '';
$uid = $_SESSION['uid'] ?? '';
if (!$current_user) {
    echo "<div class='alert alert-danger'>Session expired. Please log in again.</div>";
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

// Filters
$q = trim($_GET['q'] ?? '');
$filter_client = trim($_GET['client'] ?? '');
$filter_process = trim($_GET['process'] ?? '');
$filter_emp = trim($_GET['filter_emp'] ?? '');
$from_date = $_GET['from_date'] ?? '';
$to_date = $_GET['to_date'] ?? '';
$sort = $_GET['sort'] ?? 'j.job_date';
$valid_sorts = ['job_id','j.job_date','client_name','journal_issue','process'];
if (!in_array($sort, $valid_sorts)) $sort = 'j.job_date';

$default_dir = ($sort === 'j.job_date') ? 'DESC' : 'ASC';
$dir  = $_GET['dir'] ?? $default_dir;
$dir  = strtoupper($dir)==='ASC' ? 'ASC' : 'DESC';

$sort_map = [
    'job_id'        => 'j.job_id',
    'j.job_date'    => 'j.job_date',
    'client_name'   => "COALESCE(NULLIF(c.team_client_name, ''), c.client_name)",
    'journal_issue' => 'j.journal_issue',
    'process'       => 'process'
];
$order_col = $sort_map[$sort] ?? 'j.job_date';

// Process stage mapping - keeping only PAG related
$processStageMap = [
    'PAG' => ['PAG'],
    'CE+PAG' => ['PAG'],
    'PAG+XML' => ['PAG'],
    'CE+PAG+XML' => ['PAG'],
    'TS' => ['PAG'],
    'CE+TS' => ['PAG'],
    'TS+XML' => ['PAG'],
    'CE+TS+XML' => ['PAG'],
];

// Get unique team members under this reporting manager to keep their jobs visible
$team_users = [];
$unique_team_members = [];
$stmt_team = $mysqli->prepare("SELECT employee_username, employee_name FROM employee_master WHERE (reporting_manager = ? OR reporting_manager = ? OR reporting_manager LIKE '%Bragadeeshwaran%' OR employee_name LIKE '%Bragadeeshwaran%' OR team_id = 2) AND status = 'Active' ORDER BY employee_name ASC");
if ($stmt_team) {
    $stmt_team->bind_param("ss", $user_employee_name, $logged_in_name);
    $stmt_team->execute();
    $res_team = $stmt_team->get_result();
    while ($row_team = $res_team->fetch_assoc()) {
        $team_users[] = "'" . $mysqli->real_escape_string($row_team['employee_username']) . "'";
        $unique_team_members[$row_team['employee_username']] = $row_team['employee_name'];
    }
    $stmt_team->close();
}

if (!empty($current_user) && !in_array("'" . $mysqli->real_escape_string($current_user) . "'", $team_users)) {
    $team_users[] = "'" . $mysqli->real_escape_string($current_user) . "'";
}
if (!empty($current_user) && !isset($unique_team_members[$current_user])) {
    $unique_team_members[$current_user] = $logged_in_name;
}

// Only TS/QC team members for Employee filter dropdown
$ts_filter_members = [];
$res_ts_emps = $mysqli->query("SELECT em.employee_username, em.employee_name 
                               FROM employee_master em 
                               WHERE (em.reporting_manager LIKE '%Bragadeeshwaran%' OR em.reporting_manager = 'T.G. Bragadeeshwaran') 
                                 AND em.status = 'Active' 
                                 AND (
                                     FIND_IN_SET('3', em.process) 
                                     OR FIND_IN_SET('20', em.process) 
                                     OR FIND_IN_SET('68', em.process) 
                                     OR FIND_IN_SET('67', em.process) 
                                     OR FIND_IN_SET('9', em.process) 
                                     OR em.process = 'TS' 
                                     OR em.team_id = 5
                                 ) 
                                 AND em.employee_username != 'TPS026' 
                               ORDER BY em.employee_name ASC");
if ($res_ts_emps) {
    while ($row_ts = $res_ts_emps->fetch_assoc()) {
        $ts_filter_members[$row_ts['employee_username']] = $row_ts['employee_name'];
    }
}

$team_condition = "j.assigned_to = ?";
if (!empty($team_users)) {
    $team_list = implode(',', $team_users);
    $team_condition = "(j.assigned_to = ? OR j.assigned_to = ? OR j.assigned_to LIKE '%Bragadeeshwaran%' OR pag.assigned_to_pag IN ($team_list) OR pag.assigned_to_img IN ($team_list) OR j.assigned_to IN ($team_list) OR j.assigned_pag IN ($team_list))";
}
// FIX: Show jobs that have 'PAG' or 'TS' in their process name
$where[] = "(jm.job_name LIKE '%PAG%' OR jm.job_name LIKE '%TS%')";

// WHERE conditions - Show jobs for the team
$where = [$team_condition];
$params = [$user_employee_name, $logged_in_name];
$types  = 'ss';

// Always restrict TS Report to only TS / PAG processes
$where[] = "jm.job_name IN ('PAG', 'PAG+XML', 'CE+PAG', 'CE+PAG+XML', 'TS', 'TS+XML', 'CE+TS', 'CE+TS+XML', 'Direct TS')";
// If job has CE or LE stages, only show in TS Report once LE is completed and moved to TS, or TS has already been assigned/started
$where[] = "(
    (jm.job_name NOT LIKE '%CE%' AND jm.job_name NOT LIKE '%LE%') 
    OR le.status_button = 'Moved' 
    OR (pag.status IS NOT NULL AND pag.status NOT IN ('Need to Assign', 'Pending', '')) 
    OR (pag.assigned_to_pag IS NOT NULL AND pag.assigned_to_pag != '')
    OR (pag.assigned_to_img IS NOT NULL AND pag.assigned_to_img != '')
)";

// Search query filter
if ($q) {
    $where[] = "(c.client_name LIKE ? OR c.team_client_name LIKE ? OR j.journal_issue LIKE ? OR j.article LIKE ?)";
    $params = array_merge($params, ["%$q%", "%$q%", "%$q%", "%$q%"]);
    $types .= "ssss";
}

// Client filter
if ($filter_client) {
    $where[] = "(c.client_name LIKE ? OR c.team_client_name LIKE ?)";
    $params[] = "%$filter_client%";
    $params[] = "%$filter_client%";
    $types .= "ss";
}

// Process filter
if ($filter_process) {
    if ($filter_process === 'TS' || $filter_process === 'PAG') {
        $where[] = "jm.job_name IN ('TS', 'PAG')";
    } elseif ($filter_process === 'CE+TS' || $filter_process === 'CE+PAG') {
        $where[] = "jm.job_name IN ('CE+TS', 'CE+PAG')";
    } elseif ($filter_process === 'TS+XML' || $filter_process === 'PAG+XML') {
        $where[] = "jm.job_name IN ('TS+XML', 'PAG+XML')";
    } elseif ($filter_process === 'CE+TS+XML' || $filter_process === 'CE+PAG+XML') {
        $where[] = "jm.job_name IN ('CE+TS+XML', 'CE+PAG+XML')";
    } else {
        $where[] = "jm.job_name = ?";
        $params[] = $filter_process;
        $types .= "s";
    }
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

// Employee filter (PAG / Word Img)
if ($filter_emp) {
    $where[] = "(pag.assigned_to_pag = ? OR pag.assigned_to_img = ? OR j.assigned_pag = ?)";
    $params[] = $filter_emp;
    $params[] = $filter_emp;
    $params[] = $filter_emp;
    $types .= "sss";
}

// Build WHERE SQL
$where_sql = !empty($where) ? "WHERE " . implode(" AND ", $where) : "";

// MODIFIED QUERY: Fetching all required fields to match TS Assign view
$sql = "SELECT 
    j.job_id, j.job_date, c.client_name, c.team_client_name, j.journal_issue, j.article,
    jm.job_name AS process, j.dispatch_date, j.file_path as jfile_path, j.assigned_to, j.notes AS job_notes, j.due_date,
    
    pag.id AS pag_id, pag.status AS pag_status, pag.pag_status_col, pag.word_status,
    pag.created_at, pag.pag_date, pag.done_by AS pag_done_by,
    pag.eq, pag.pages, pag.images, pag.remarks, pag.tables_count,
    pag.table_status, pag.assigned_to_table,
    pag.table_fqa_status, pag.assigned_to_table_fqa,
    pag.ts_fqa_status, pag.assigned_to_ts_fqa,
    pag.assigned_to_img, pag.assigned_to_pag,
    pag.img_start_time, pag.img_end_time, pag.pag_start_time, pag.pag_end_time,
    pag.table_start_time, pag.table_end_time, pag.table_fqa_start_time, pag.table_fqa_end_time,
    pag.template_start_time, pag.template_end_time, pag.ts_fqa_start_time, pag.ts_fqa_end_time,
    pag.path, pag.priority,
    j.assigned_pag,
    
    ju.upload_date, ju.upload_by, ju.file_path,
    
    le.last_updated as le_moved_date, ce.ce_date as ce_moved_date,
    ce.status as ce_status, ce.remarks as ce_remarks,
    le.status as le_status, le.assigned_to_le as le_assigned_to, qc.status as qc_status,
    qc.rtat, qc.atat,
    qc_crx.pag_crx_stage, qc_crx.pag_crx_assigned_to,
    qc_crx.pag_crx_start_time, qc_crx.pag_crx_end_time,
    qc_crx.img_tab_stage

FROM jobs j
JOIN client_master c ON j.client_id=c.client_id
JOIN job_master jm ON j.process_id=jm.job_id
LEFT JOIN pag ON pag.job_id=j.job_id
LEFT JOIN ce ON ce.job_id=j.job_id
LEFT JOIN le ON le.job_id=j.job_id
LEFT JOIN qc ON qc.job_id=j.job_id
LEFT JOIN qc_crx ON qc_crx.job_id=j.job_id
LEFT JOIN (
    SELECT job_id, upload_date, upload_by, file_path
    FROM job_uploads 
    WHERE id IN (
        SELECT MAX(id) FROM job_uploads GROUP BY job_id
    )
) ju ON ju.job_id = j.job_id

$where_sql
ORDER BY $order_col $dir, j.job_id DESC";

$stmt = $mysqli->prepare($sql);
if (!$stmt) die("Prepare failed: ".$mysqli->error);
if ($params) $stmt->bind_param($types, ...$params);
$stmt->execute();
$results = $stmt->get_result();

require_once __DIR__ . '/../stage_pause_helper.php';
$pag_pauses_report = loadStagePausesReport($mysqli, 'pag');

// Get unique clients for search dropdown
$clients_query = "SELECT DISTINCT client_name, team_client_name FROM client_master ORDER BY client_name ASC";
$clients_result = $mysqli->query($clients_query);

// Fetch employee names for mapping
$emp_map = [];
$emp_res = $mysqli->query("SELECT employee_username, employee_name FROM employee_master");
if ($emp_res) {
    while ($e = $emp_res->fetch_assoc()) {
        $emp_map[$e['employee_username']] = $e['employee_name'];
    }
}

// Calculate final status counts for dashboard - now only based on PAG
$status_counts = [
    'Need to Assign' => 0,
    'In Progress' => 0,
    'Completed' => 0,
    'Total' => 0
];

$all_jobs = [];
if ($results->num_rows > 0) {
    $results->data_seek(0);
    while($row = $results->fetch_assoc()) {
        $process_name = $row['process'];
        $normalized_process = strtoupper(str_replace(' ', '', $process_name));
        $required_stages = $processStageMap[$normalized_process] ?? ['PAG']; // Default to PAG
        
        // Determine final status based on PAG only (with qc_crx fallback)
        $pag_status = trim($row['pag_status'] ?? '');
        $is_done = in_array($pag_status, ['Completed', 'Done']) || in_array(trim($row['pag_crx_stage'] ?? ''), ['PAG_CRX_Compelete', 'Completed', 'Done']);
        if ($is_done) {
            $final_status = 'Completed';
        } elseif (empty($pag_status) || $pag_status === 'Need to Assign') {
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

require 'header.php';
?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css"/>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css"/>
<!-- Select2 CSS -->
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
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

/* Select2 Custom Style - Exactly matching CE & LE Report (26px height & 11px font) */
.select2-container .select2-selection--single {
    height: 26px !important;
    min-height: 26px !important;
    border: 1px solid #dee2e6 !important;
    border-radius: 0.25rem !important;
    background-color: #fff !important;
    display: flex !important;
    align-items: center !important;
    transition: border-color .15s ease-in-out, box-shadow .15s ease-in-out !important;
}
.select2-container--default.select2-container--open .select2-selection--single,
.select2-container--default.select2-container--focus .select2-selection--single {
    border-color: #86b7fe !important;
    box-shadow: 0 0 0 0.25rem rgba(13, 110, 253, 0.25) !important;
    outline: 0 !important;
}
.select2-container--default .select2-selection--single .select2-selection__rendered {
    line-height: 24px !important;
    font-size: 11px !important;
    font-family: Arial, Helvetica, sans-serif !important;
    color: #212529 !important;
    padding-left: 0.5rem !important;
    padding-right: 1.75rem !important;
}
.select2-container--default .select2-selection--single .select2-selection__arrow {
    height: 24px !important;
    right: 6px !important;
    width: 14px !important;
    top: 1px !important;
    display: flex !important;
    align-items: center !important;
    justify-content: center !important;
}
.select2-container--default .select2-selection--single .select2-selection__arrow b {
    display: none !important;
}
.select2-container--default .select2-selection--single .select2-selection__arrow::after {
    content: "" !important;
    display: inline-block !important;
    width: 10px !important;
    height: 10px !important;
    background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3e%3cpath fill='none' stroke='%23343a40' stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='m2 5 6 6 6-6'/%3e%3c/svg%3e") !important;
    background-repeat: no-repeat !important;
    background-size: 10px 10px !important;
    background-position: center !important;
}
.select2-dropdown {
    border: 1px solid #ced4da !important;
    border-radius: 0.25rem !important;
    background-color: #fff !important;
    box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.15) !important;
    margin-top: 1px !important;
    overflow: hidden !important;
}
.select2-container--default .select2-search--dropdown {
    padding: 4px 6px !important;
}
.select2-container--default .select2-search--dropdown .select2-search__field {
    font-size: 11px !important;
    font-family: Arial, Helvetica, sans-serif !important;
    border: 1px solid #ced4da !important;
    border-radius: 0.25rem !important;
    padding: 3px 6px !important;
    height: 24px !important;
    outline: none !important;
}
.select2-results__options {
    overflow-x: hidden !important;
}
.select2-container--default .select2-results__option {
    font-size: 11px !important;
    font-family: Arial, Helvetica, sans-serif !important;
    padding: 4px 10px !important;
    color: #212529 !important;
    white-space: nowrap !important;
    overflow: hidden !important;
    text-overflow: ellipsis !important;
}
.select2-container--default .select2-results__option--highlighted,
.select2-container--default .select2-results__option--highlighted[aria-selected],
.select2-container--default .select2-results__option[aria-selected="true"],
.select2-container--default .select2-results__option--selected {
    background-color: #0d6efd !important;
    color: #ffffff !important;
}
        /* Grid Table Styles - Matching xml/xml_unique_start.php (Single 1px #dee2e6 lines) */
        .table {
            border-collapse: separate !important;
            border-spacing: 0 !important;
        }
        .table th,
        .table thead th,
        .table-sticky-assign thead th,
        #jobTable th,
        #jobTable thead th {
            background-color: #5e6b77 !important; 
            color: #ffffff !important;
            border-top: 1px solid #dee2e6 !important;
            border-bottom: 1px solid #dee2e6 !important;
            border-right: 1px solid #dee2e6 !important;
            border-left: none !important;
            font-weight: 600;
            font-size: 0.74rem !important;
            text-transform: uppercase;
            letter-spacing: 0.025em;
            padding: 6px 8px !important;
            white-space: nowrap;
            text-align: center;
            vertical-align: middle;
            box-shadow: none !important;
        }
        .table th:first-child,
        .table thead th:first-child,
        .table-sticky-assign thead th:first-child,
        #jobTable thead th:first-child {
            border-left: 1px solid #dee2e6 !important;
        }
        
        .table td,
        .table tbody td,
        .table-sticky-assign tbody td,
        #jobTable td,
        #jobTable tbody td {
            vertical-align: middle !important;
            padding: 4px 6px !important;
            font-size: 0.78rem !important;
            color: #334155 !important;
            border-top: none !important;
            border-bottom: 1px solid #dee2e6 !important;
            border-right: 1px solid #dee2e6 !important;
            border-left: none !important;
            text-align: center;
            white-space: nowrap;
            line-height: 1.25 !important;
        }
        .table td:first-child,
        .table tbody td:first-child,
        .table-sticky-assign tbody td:first-child,
        #jobTable tbody td:first-child {
            border-left: 1px solid #dee2e6 !important;
        }

        #jobTable tbody td * {
            font-size: 0.78rem !important;
        }

        #jobTable tbody td small {
            font-size: 0.72rem !important;
            line-height: 1.1 !important;
        }

        .table th.sticky-assign-col-last,
        .table thead th.sticky-assign-col-last,
        .table td.sticky-assign-col-last,
        .table tbody td.sticky-assign-col-last,
        .sticky-assign-col-last {
            border-right: 1px solid #dee2e6 !important;
        }
        
        .table> :not(caption)>*>*,
        .table-sticky-assign> :not(caption)>*>*,
        .table-striped>tbody>tr:nth-of-type(odd)>*,
        .table-striped>tbody>tr:nth-of-type(even)>* {
            --bs-table-accent-bg: transparent !important;
            box-shadow: none !important;
        }

        /* Visible Zebra Striping matching xml/xml_unique_start.php (White and Light Ash) */
        .table tbody tr:nth-child(even) td,
        .table-sticky-assign tbody tr:nth-child(even) td {
            background-color: #f2f4f6 !important;
        }
        
        .table tbody tr:nth-child(odd) td,
        .table-sticky-assign tbody tr:nth-child(odd) td {
            background-color: #ffffff !important;
        }
        
        /* Full Row Hover Effect matching xml/xml_unique_start.php */
        .table tbody tr:hover td,
        .table-sticky-assign tbody tr:hover td {
            background-color: #c4cbd3 !important;
            cursor: pointer;
            transition: background-color 0.1s ease;
        }
        
        .table tbody tr:hover td.sticky-assign-col,
        .table tbody tr:hover td.sticky-assign-cell,
        .table-sticky-assign tbody tr:hover td.sticky-assign-col,
        .table-sticky-assign tbody tr:hover td.sticky-assign-cell {
            background-color: #e9ecef !important;
        }

        .table .badge,
        .table-sticky-assign .badge,
        #jobTable .badge {
            padding: 2px 6px !important;
            font-size: 0.72rem !important;
            border-radius: 4px !important;
            font-weight: 600 !important;
        }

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

/* Date and time styling */
table td {
    font-size: 0.85rem;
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
.card-pending { background: linear-gradient(45deg, #0d6efd, #0b5ed7); }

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
html body .sys-kpi-card.kpi-blue {
    background: linear-gradient(135deg, #eef2ff 0%, #e0e7ff 100%) !important;
    background-color: #eef2ff !important;
}
html body .sys-kpi-card.kpi-emerald {
    background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%) !important;
    background-color: #ecfdf5 !important;
}
html body .sys-kpi-card.kpi-cyan {
    background: linear-gradient(135deg, #ecfeff 0%, #cffafe 100%) !important;
    background-color: #ecfeff !important;
}
html body .sys-kpi-card.kpi-amber {
    background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%) !important;
    background-color: #fffbeb !important;
}
/* Full-cell status fill matching XML Process Status */
.table tbody tr td:has(.cell-st-completed),
.table tbody tr:hover td:has(.cell-st-completed) { background-color: #198754 !important; --bs-table-bg: #198754 !important; --bs-table-accent-bg: #198754 !important; box-shadow: inset 0 0 0 9999px #198754 !important; color: #ffffff !important; }
.table tbody tr td:has(.cell-st-need),
.table tbody tr:hover td:has(.cell-st-need)      { background-color: #0d6efd !important; --bs-table-bg: #0d6efd !important; --bs-table-accent-bg: #0d6efd !important; box-shadow: inset 0 0 0 9999px #0d6efd !important; color: #ffffff !important; }
.table tbody tr td:has(.cell-st-pending),
.table tbody tr:hover td:has(.cell-st-pending)   { background-color: #ffc107 !important; --bs-table-bg: #ffc107 !important; --bs-table-accent-bg: #ffc107 !important; box-shadow: inset 0 0 0 9999px #ffc107 !important; color: #212529 !important; }
.table tbody tr td:has(.cell-st-progress),
.table tbody tr:hover td:has(.cell-st-progress)  { background-color: #fd7e14 !important; --bs-table-bg: #fd7e14 !important; --bs-table-accent-bg: #fd7e14 !important; box-shadow: inset 0 0 0 9999px #fd7e14 !important; color: #ffffff !important; }
.table tbody tr td:has(.cell-st-completed) .badge,
.table tbody tr td:has(.cell-st-need) .badge,
.table tbody tr td:has(.cell-st-pending) .badge,
.table tbody tr td:has(.cell-st-progress) .badge { background-color: transparent !important; padding: 0 !important; font-size: 0.78rem !important; font-weight: 700 !important; }
.table tbody tr td:has(.cell-st-completed) *,
.table tbody tr td:has(.cell-st-need) *,
.table tbody tr td:has(.cell-st-progress) * { color: #ffffff !important; }
.table tbody tr td:has(.cell-st-pending) * { color: #212529 !important; }
.table tbody tr td.client-name-cell,
#jobTable tbody tr td.client-name-cell {
    color: #0d6efd !important;
    font-weight: 600 !important;
}
.table-sticky-assign,
#jobTable.table-sticky-assign {
    width: auto !important;
    min-width: 100% !important;
}
.table thead th.date-col,
.table-sticky-assign thead th.date-col,
#jobTable thead th.date-col {
    width: 66px !important;
    min-width: 62px !important;
    max-width: 70px !important;
    white-space: normal !important;
    line-height: 1.15 !important;
    text-align: center !important;
    padding: 4px 3px !important;
}
.table thead th.time-col,
.table-sticky-assign thead th.time-col,
#jobTable thead th.time-col {
    width: 50px !important;
    min-width: 46px !important;
    max-width: 54px !important;
    white-space: normal !important;
    line-height: 1.15 !important;
    text-align: center !important;
    padding: 4px 2px !important;
}
.table thead th.compact-num-col,
.table-sticky-assign thead th.compact-num-col,
#jobTable thead th.compact-num-col {
    width: 46px !important;
    min-width: 42px !important;
    max-width: 52px !important;
    white-space: normal !important;
    line-height: 1.15 !important;
    text-align: center !important;
    padding: 4px 2px !important;
}
.table tbody td,
.table tbody td *,
.table tbody td .badge,
.table tbody td .fw-bold,
.table tbody td .fw-semibold {
    font-weight: 400 !important;
}
</style>
<?php
function getStatusBadge($status, $username = '', $emp_map = [], $comp_date = '') {
    $st = trim((string)$status);
    if (empty($st) || $st === 'Need to Assign') $st = 'Need to Assign';
    
    $is_done = (strcasecmp($st, 'Completed') === 0 || strcasecmp($st, 'W-Complete') === 0 || strcasecmp($st, 'ID_Complete') === 0 || strcasecmp($st, 'Done') === 0);
    if ($is_done) {
        $badge = '<span class="badge cell-st-completed" style="background-color: #198754 !important; color: white !important; padding: 2px 6px !important; border-radius: 4px !important; font-size: 0.72rem !important; font-weight: 600 !important;">Completed</span>';
    } elseif (strcasecmp($st, 'Need to Assign') === 0) {
        return '<span class="text-muted">—</span>';
    } elseif (strcasecmp($st, 'Pending') === 0) {
        $badge = '<span class="badge cell-st-pending" style="background-color: #ffc107 !important; color: #212529 !important; padding: 2px 6px !important; border-radius: 4px !important; font-size: 0.72rem !important; font-weight: 600 !important;">Pending</span>';
    } else {
        $label = (strcasecmp($st, 'In Progress') === 0 || strcasecmp($st, 'W-In process') === 0 || strcasecmp($st, 'WIP') === 0) ? 'In Progress' : h($st);
        $badge = '<span class="badge cell-st-progress" style="background-color: #fd7e14 !important; color: white !important; padding: 2px 6px !important; border-radius: 4px !important; font-size: 0.72rem !important; font-weight: 600 !important;">' . $label . '</span>';
    }
    
    if (!empty($username)) {
        $name = $emp_map[$username] ?? '';
        $display = $name ? h($name) : h($username);
        if ($is_done) {
            $d = formatDateOnly($comp_date, 'd/m');
            if ($d !== '—' && $d !== '') {
                $display .= ' ' . h($d);
            }
            return '<span class="cell-st-completed" style="color: #ffffff !important; font-size: 0.75rem !important; font-weight: 600 !important; white-space: normal;">' . $display . '</span>';
        }
        if (strpos($badge, 'cell-st-progress') !== false) {
            return '<span class="cell-st-progress" style="color: #ffffff !important; font-size: 0.75rem !important; font-weight: 600 !important; white-space: normal;">' . $display . '</span>';
        }
        return $badge . '<br><small style="color: #6c757d; font-size: 0.72rem !important; font-weight: 600; display: block; margin-top: 2px !important; white-space: nowrap;">' . $display . '</small>';
    }
    return $badge;
}
?>
<div class="container-fluid" style="padding-top: 0 !important; margin-top: 0 !important;">
    <div class="page-title-container" style="background-color: #6c757d !important; background: #6c757d !important; color: #ffffff !important; padding: 12px 20px !important; border-radius: 12px !important; margin-top: 0 !important; margin-bottom: 20px !important; display: flex !important; justify-content: space-between !important; align-items: center !important;">
        <h2 class="mb-0 text-white" style="color: #ffffff !important; font-size: 1.25rem !important; margin: 0 !important;">
            <i class="fas fa-file-alt me-2" style="color: #ffffff !important;"></i>TS Report
        </h2>
        <button type="button" class="btn btn-success btn-sm fw-semibold" onclick="exportTableToExcel('jobTable', 'TS_Report')">
            <i class="fas fa-file-excel me-1"></i> Export Excel
        </button>
    </div>

    <!-- Dashboard Cards -->
    <div class="row mb-4 g-3">
        <div class="col-md-3 col-sm-6">
            <div class="sys-kpi-card kpi-blue">
                <div class="sys-kpi-icon"><i class="fas fa-clipboard-list"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">Total Jobs</div>
                    <div class="sys-kpi-value"><?= $status_counts['Total'] ?></div>
                    <div class="sys-kpi-sub">All TS jobs</div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="sys-kpi-card kpi-emerald">
                <div class="sys-kpi-icon"><i class="fas fa-check-circle"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">TS Completed</div>
                    <div class="sys-kpi-value"><?= $status_counts['Completed'] ?></div>
                    <div class="sys-kpi-sub">Finished jobs</div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="sys-kpi-card kpi-cyan">
                <div class="sys-kpi-icon"><i class="fas fa-spinner"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">TS In Progress</div>
                    <div class="sys-kpi-value"><?= $status_counts['In Progress'] ?></div>
                    <div class="sys-kpi-sub">Currently active</div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="sys-kpi-card kpi-amber">
                <div class="sys-kpi-icon"><i class="fas fa-hourglass-half"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">TS Need to Assign</div>
                    <div class="sys-kpi-value"><?= $status_counts['Need to Assign'] ?></div>
                    <div class="sys-kpi-sub">Awaiting assignment</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Filter Form -->
    <div class="card mb-4">
        <div class="card-body">
            <form method="get" class="d-flex flex-wrap flex-xl-nowrap gap-2 align-items-end">
                <div style="flex: 1.3 1 140px; min-width: 120px;">
                    <label class="form-label small mb-1">Search</label>
                    <input type="text" name="q" placeholder="Client/Issue/Article" value="<?=h($q)?>" class="form-control form-control-sm">
                </div>
                
                <div style="flex: 1.2 1 130px; min-width: 120px;">
                    <label class="form-label small mb-1">Client</label>
                    <select name="client" id="clientSearchDropdown" class="form-select form-select-sm">
                        <option value="">All Clients...</option>
                        <?php if (isset($clients_result) && $clients_result): ?>
                            <?php 
                            $displayed_clients = [];
                            while ($cli = $clients_result->fetch_assoc()): 
                                $display_name = !empty($cli['team_client_name']) ? $cli['team_client_name'] : $cli['client_name'];
                                if (!in_array($display_name, $displayed_clients)):
                                    $displayed_clients[] = $display_name;
                            ?>
                                <option value="<?= h($display_name) ?>" <?= $filter_client === $display_name ? 'selected' : '' ?>>
                                    <?= h($display_name) ?>
                                </option>
                            <?php 
                                endif;
                            endwhile; 
                            ?>
                        <?php endif; ?>
                    </select>
                </div>
                
                <div style="flex: 1 1 115px; min-width: 105px;">
                    <label class="form-label small mb-1">Process</label>
                    <select name="process" class="form-select form-select-sm">
                        <option value="">All Processes</option>
                        <option value="TS" <?=$filter_process==='TS'||$filter_process==='PAG'?'selected':''?>>TS</option>
                        <option value="CE+TS" <?=$filter_process==='CE+TS'||$filter_process==='CE+PAG'?'selected':''?>>CE+TS</option>
                        <option value="TS+XML" <?=$filter_process==='TS+XML'||$filter_process==='PAG+XML'?'selected':''?>>TS+XML</option>
                        <option value="CE+TS+XML" <?=$filter_process==='CE+TS+XML'||$filter_process==='CE+PAG+XML'?'selected':''?>>CE+TS+XML</option>
                    </select>
                </div>
                
                <div style="flex: 1.2 1 130px; min-width: 120px;">
                    <label class="form-label small mb-1">Employee</label>
                    <select name="filter_emp" class="form-select form-select-sm">
                        <option value="">All Team Members</option>
                        <?php foreach ($ts_filter_members as $uname => $ename): ?>
                            <option value="<?= h($uname) ?>" <?= $filter_emp === $uname ? 'selected' : '' ?>>
                                <?= h($ename) ?> (<?= h($uname) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div style="flex: 0.9 1 125px; min-width: 115px;">
                    <label class="form-label small mb-1">From Date</label>
                    <input type="date" name="from_date" value="<?= h($from_date) ?>" class="form-control form-control-sm">
                </div>
                
                <div style="flex: 0.9 1 125px; min-width: 115px;">
                    <label class="form-label small mb-1">To Date</label>
                    <input type="date" name="to_date" value="<?= h($to_date) ?>" class="form-control form-control-sm">
                </div>
                
                <div style="flex: 0.9 1 105px; min-width: 95px;">
                    <label class="form-label small mb-1">Sort By</label>
                    <select name="sort" class="form-select form-select-sm">
                        <option value="j.job_date" <?=$sort==='j.job_date'?'selected':''?>>Date</option>
                        <option value="client_name" <?=$sort==='client_name'?'selected':''?>>Client</option>
                        <option value="journal_issue" <?=$sort==='journal_issue'?'selected':''?>>Issue</option>
                        <option value="process" <?=$sort==='process'?'selected':''?>>Process</option>
                    </select>
                </div>
                
                <!-- <div class="col-md-1">
                    <label class="form-label small mb-1">Order</label>
                    <select name="dir" class="form-select form-select-sm">
                        <option value="DESC" <?=$dir==='DESC'?'selected':''?>>Desc</option>
                        <option value="ASC" <?=$dir==='ASC'?'selected':''?>>Asc</option>
                    </select>
                </div> -->
                
                <div class="d-flex gap-1 flex-shrink-0">
                    <button class="btn btn-primary btn-sm text-nowrap" type="submit">
                        <i class="fas fa-filter me-1"></i> Apply Filters
                    </button>
                    <a href="jobmgmt_pag.php" class="btn btn-outline-secondary btn-sm text-nowrap">
                        <i class="fas fa-undo me-1"></i> Reset
                    </a>
                </div>
            </form>
        </div>
    </div>

    <!-- Table -->
    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive" style="max-height:650px; overflow:auto;">
                <table class="table table-hover table-striped table-bordered align-middle table-sticky-assign" id="jobTable" style="width: max-content; min-width: 100%; border-collapse: separate; border-spacing: 0;">
                    <thead>
                        <tr>
                            <th class="date-col">LE Moved Dt</th>
                            <th class="date-col">CE Moved Dt</th>
                            <th class="date-col">Rec. Date</th>
                            <th>Client</th>
                            <th>Journals</th>
                            <th class="col-article" style="width: 135px; min-width: 135px; max-width: 135px;">Articles</th>
                            <th class="compact-num-col">EQN</th>
                            <th class="num-col">Pages</th>
                            <th class="compact-num-col">Images</th>
                            <th>Remarks</th>
                            <th>Tables</th>
                            <th>Process</th>
                            <th class="date-col">Due Date</th>
                            <th>LE Status</th>
                            <th>Word Process</th>
                            <th class="time-col">Word Start</th>
                            <th class="time-col">Word End</th>
                            <th>TS</th>
                            <th class="time-col">TS Start</th>
                            <th class="time-col">TS End</th>
                            <th class="time-col" style="min-width: 78px !important;">Total Hrs</th>
                            <th>Path</th>
                            <th>Priority</th>
                            <th class="num-col">H</th>
                            <th class="num-col">TAT</th>
                            <th style="width: 680px; min-width: 680px; max-width: 680px;">Notes</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($all_jobs) > 0): 
                            foreach($all_jobs as $row): 
                        ?>
                        <tr>
                            <td><?= (in_array($row['le_status'], ['Completed', 'Done', 'LE & LE-QC Done', 'LE-QC Done', 'LE Done']) && !empty($row['le_moved_date'])) ? formatDateOnly(substr($row['le_moved_date'], 0, 10), 'd M') : '—' ?></td>
                            <td><?= !empty($row['ce_moved_date']) ? formatDateOnly(substr($row['ce_moved_date'], 0, 10), 'd M') : '—' ?></td>
                            <td><?= !empty($row['created_at']) ? formatDateOnly(substr($row['created_at'], 0, 10), 'd M') : '—' ?></td>
                            <td class="client-name-cell"><?= h(!empty($row['team_client_name']) ? $row['team_client_name'] : $row['client_name']) ?></td>
                            <td><?= h($row['journal_issue']) ?></td>
                            <td class="col-article" style="width: 135px; min-width: 135px; max-width: 135px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="<?= h($row['article'] ?? '') ?>"><?= h($row['article']) ?></td>
                            <td><?= h($row['eq'] ?? '0') ?></td>
                            <td><?= h($row['pages'] ?? '0') ?></td>
                            <td><?= h($row['images'] ?? '0') ?></td>
                            <td>
                                <?php if (!empty($row['remarks'])): ?>
                                    <span class="badge bg-light text-dark border" style="padding: 2px 6px !important; font-size: 0.72rem !important; border-radius: 4px !important;"><?= h($row['remarks']) ?></span>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>
                            <td>
                                <div><strong><?= h($row['tables_count'] ?? '0') ?></strong></div>
                                <?php
                                    $table_emp = trim((string)($row['assigned_to_table'] ?? ''));
                                    $table_stat = trim((string)($row['table_status'] ?? ''));
                                    $is_pag_done_row = in_array(($row['pag_status'] ?? ''), ['Completed', 'Done']) || in_array(($row['pag_crx_stage'] ?? ''), ['PAG_CRX_Compelete', 'Completed', 'Done']);
                                    if (strcasecmp($table_stat, 'Completed') === 0) {
                                        $table_badge_stat = 'Completed';
                                    } elseif (strcasecmp($table_stat, 'In Progress') === 0 || !empty($table_emp)) {
                                        $table_badge_stat = 'In Progress';
                                    } else {
                                        $table_badge_stat = 'Need to Assign';
                                    }
                                    if ($table_badge_stat !== '') {
                                        $tbl_comp_dt = !empty($row['pag_date']) ? $row['pag_date'] : ($row['created_at'] ?? '');
                                        echo '<div class="mt-1">' . getStatusBadge($table_badge_stat, $table_emp, $emp_map, $tbl_comp_dt) . '</div>';
                                    }
                                    $table_fqa_emp = trim((string)($row['assigned_to_table_fqa'] ?? ''));
                                    $table_fqa_stat = trim((string)($row['table_fqa_status'] ?? ''));
                                    if ($table_fqa_emp !== '') {
                                        $tf_is_done = in_array($table_fqa_stat, ['FQA completed', 'FQA Completed', 'Completed', 'Done']);
                                        $tf_badge_stat = $tf_is_done ? 'Completed' : (in_array($table_fqa_stat, ['FQA in progress', 'FQA In Progress', 'In Progress']) ? 'In Progress' : 'In Progress');
                                        $tbl_fqa_dt = !empty($row['pag_date']) ? $row['pag_date'] : ($row['created_at'] ?? '');
                                        echo '<div class="mt-1"><small class="fw-bold d-block" style="font-size:0.65rem;color:#475569;">Table FQA</small>' . getStatusBadge($tf_badge_stat, $table_fqa_emp, $emp_map, $tbl_fqa_dt) . '</div>';
                                    }
                                ?>
                            </td>
                            <td><span class="badge bg-secondary" style="background-color: #6c757d !important; color: #ffffff !important; padding: 2px 6px !important; border-radius: 4px !important; font-size: 0.72rem !important; font-weight: 600 !important;"><?= h($row['process']) ?></span></td>
                            <td><?= formatDateOnly($row['due_date'], 'd M') ?></td>
                            <?php
                                $proc_clean_le = strtoupper(str_replace(' ', '', $row['process'] ?? ''));
                                $skip_le = in_array($proc_clean_le, ['DIRECTTS', 'TS', 'PAG', 'TS+XML', 'PAG+XML'], true);
                            ?>
                            <td><?= $skip_le ? '<span class="text-muted">—</span>' : getStatusBadge($row['le_status'] ?? 'Pending', $row['le_assigned_to'] ?? '', $emp_map, $row['le_moved_date'] ?? '') ?></td>
                            
                            <!-- Word Process & Times -->
                            <?php
                                $is_pag_completed = in_array(($row['pag_status'] ?? ''), ['Completed', 'Done']) || in_array(($row['pag_crx_stage'] ?? ''), ['PAG_CRX_Compelete', 'Completed', 'Done']);
                                
                                // Word Process
                                $word_stat = trim((string)($row['word_status'] ?? ''));
                                if (empty($word_stat) || $word_stat === 'Need to Assign') {
                                    if ($is_pag_completed || in_array(($row['img_tab_stage'] ?? ''), ['IMG_COMPLETE', 'TAB_COMPLETE', 'IMG_TAB_COMPLETE'])) {
                                        $word_stat = 'Completed';
                                    } else {
                                        $word_stat = 'Need to Assign';
                                    }
                                }
                                $word_emp = !empty($row['assigned_to_img']) ? $row['assigned_to_img'] : (!empty($row['assigned_to_pag']) ? $row['assigned_to_pag'] : (!empty($row['pag_crx_assigned_to']) ? $row['pag_crx_assigned_to'] : ($row['assigned_pag'] ?? '')));
                                
                                $word_start = '—';
                                if (!empty($row['img_start_time'])) {
                                    $word_start = date('H:i', strtotime($row['img_start_time']));
                                } elseif (!empty($row['pag_start_time'])) {
                                    $word_start = date('H:i', strtotime($row['pag_start_time']));
                                } elseif (!empty($row['pag_crx_start_time'])) {
                                    $word_start = date('H:i', strtotime($row['pag_crx_start_time']));
                                }

                                $word_end = '—';
                                if (!empty($row['img_end_time'])) {
                                    $word_end = date('H:i', strtotime($row['img_end_time']));
                                } elseif (!empty($row['pag_end_time'])) {
                                    $word_end = date('H:i', strtotime($row['pag_end_time']));
                                } elseif (!empty($row['pag_crx_end_time'])) {
                                    $word_end = date('H:i', strtotime($row['pag_crx_end_time']));
                                }

                                // TS Process
                                $ts_stat = trim((string)($row['pag_status_col'] ?? ''));
                                if (empty($ts_stat) || $ts_stat === 'Need to Assign') {
                                    if ($is_pag_completed) {
                                        $ts_stat = 'Completed';
                                    } else {
                                        $ts_stat = 'Need to Assign';
                                    }
                                }
                                $ts_emp = !empty($row['assigned_to_pag']) ? $row['assigned_to_pag'] : (!empty($row['pag_crx_assigned_to']) ? $row['pag_crx_assigned_to'] : ($row['assigned_pag'] ?? ''));
                                
                                $ts_start = '—';
                                if (!empty($row['pag_start_time'])) {
                                    $ts_start = date('H:i', strtotime($row['pag_start_time']));
                                } elseif (!empty($row['pag_crx_start_time'])) {
                                    $ts_start = date('H:i', strtotime($row['pag_crx_start_time']));
                                }

                                $ts_end = '—';
                                if (!empty($row['pag_end_time'])) {
                                    $ts_end = date('H:i', strtotime($row['pag_end_time']));
                                } elseif (!empty($row['pag_crx_end_time'])) {
                                    $ts_end = date('H:i', strtotime($row['pag_crx_end_time']));
                                }
                            ?>
                            <?php $pag_comp_dt = !empty($row['pag_date']) ? $row['pag_date'] : (!empty($row['dispatch_date']) ? $row['dispatch_date'] : ($row['created_at'] ?? '')); ?>
                            <td><?= getStatusBadge($word_stat, $word_emp, $emp_map, $pag_comp_dt) ?></td>
                            <td><?= $word_start ?></td>
                            <td><?= $word_end ?></td>
                            
                            <!-- TS Process & Times -->
                            <td>
                                <div><?= getStatusBadge($ts_stat, $ts_emp, $emp_map, $pag_comp_dt) ?></div>
                                <?php
                                    $ts_fqa_emp = trim((string)($row['assigned_to_ts_fqa'] ?? ''));
                                    $ts_fqa_stat = trim((string)($row['ts_fqa_status'] ?? ''));
                                    if ($ts_fqa_emp !== '') {
                                        $tsf_is_done = in_array($ts_fqa_stat, ['FQA completed', 'FQA Completed', 'Completed', 'Done']);
                                        $tsf_badge_stat = $tsf_is_done ? 'Completed' : (in_array($ts_fqa_stat, ['FQA in progress', 'FQA In Progress', 'In Progress']) ? 'In Progress' : 'In Progress');
                                        echo '<div class="mt-1"><small class="fw-bold d-block" style="font-size:0.65rem;color:#475569;">TS_FQA</small>' . getStatusBadge($tsf_badge_stat, $ts_fqa_emp, $emp_map, $pag_comp_dt) . '</div>';
                                    }
                                ?>
                            </td>
                            <td><?= $ts_start ?></td>
                            <td><?= $ts_end ?></td>
                            <?= renderTotalHrsCell($pag_pauses_report, (int)($row['pag_id'] ?? 0), [
                                'table'     => ['Table',     $row['table_start_time'] ?? '',     $row['table_end_time'] ?? ''],
                                'table_fqa' => ['Table FQA', $row['table_fqa_start_time'] ?? '', $row['table_fqa_end_time'] ?? ''],
                                'word'      => ['Word',      $row['img_start_time'] ?? '',       $row['img_end_time'] ?? ''],
                                'template'  => ['Template',  $row['template_start_time'] ?? '',  $row['template_end_time'] ?? ''],
                                'pag'       => ['TS',        $row['pag_start_time'] ?? '',       $row['pag_end_time'] ?? ''],
                                'ts_fqa'    => ['TS FQA',    $row['ts_fqa_start_time'] ?? '',    $row['ts_fqa_end_time'] ?? ''],
                            ]) ?>
                            
                            <!-- Path & Priority -->
                            <td>
                                <?php if(!empty($row['path'])): ?>
                                    <span class="badge <?= (strtoupper($row['path']) === 'CRX') ? 'bg-warning text-dark' : 'bg-success text-white' ?>" style="padding: 2px 6px !important; font-size: 0.72rem !important; border-radius: 4px !important;">
                                        <?= h($row['path']) ?>
                                    </span>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if(!empty($row['priority'])): ?>
                                    <span class="badge <?= ($row['priority'] === 'Urgent') ? 'bg-danger' : 'bg-warning text-dark' ?>" style="<?= ($row['priority'] === 'Urgent') ? 'background-color: #dc3545 !important; color: #ffffff !important;' : 'background-color: #ffc107 !important; color: #212529 !important;' ?> padding: 2px 6px !important; border-radius: 4px !important; font-size: 0.72rem !important; font-weight: 600 !important;">
                                        <?= h($row['priority']) ?>
                                    </span>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>
                            <!-- H & TAT Columns -->
                            <?php
                                $pag_rec_id = (int)($row['job_id'] ?? 0);
                                $h_days = (int)($h_days_map[$pag_rec_id] ?? 0);
                                $pag_done = in_array($row['pag_status'] ?? '', ['Completed', 'Done']) || in_array($row['pag_crx_stage'] ?? '', ['PAG_CRX_Compelete', 'Completed', 'Done']);
                                $end_d = $pag_done ? (($row['pag_date'] ?? null) ?: ($row['last_updated'] ?? null) ?: date('Y-m-d')) : null;
                                $raw_tat = (int)getWorkingDaysWithoutSunday($row['job_date'] ?? '', $end_d);
                                $tat = max(0, $raw_tat - $h_days);
                                $bg = $pag_done ? 'bg-success' : ($tat > 5 ? 'bg-danger' : 'bg-warning text-dark');
                            ?>
                            <td>
                                <?php if (in_array(strtoupper(trim((string)($current_user ?? ''))), ['TPS032', 'TPS005', 'TPS033'], true)): ?>
                                    <input type="number" min="0" step="1"
                                           class="form-control form-control-sm text-center"
                                           style="width: 52px; margin: 0 auto; padding: 2px 4px; font-size: 0.75rem;"
                                           value="<?= $h_days ?>"
                                           data-record-id="<?= $pag_rec_id ?>"
                                           data-raw-tat="<?= $raw_tat ?>"
                                           data-done="<?= $pag_done ? '1' : '0' ?>"
                                           onchange="updateHDays(this)">
                                <?php else: ?>
                                    <span class="fw-semibold text-muted" style="font-size: 0.75rem;"><?= (int)$h_days ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span id="tat_badge_<?= $pag_rec_id ?>" class="badge <?= $bg ?>" style="padding: 2px 6px !important; font-size: 0.72rem !important; border-radius: 4px !important;"><?= $tat ?> <?= ($tat == 1) ? 'Day' : 'Days' ?></span>
                            </td>
                                                    <td style="width: 680px; min-width: 680px; max-width: 680px; white-space: normal !important; word-break: break-word; overflow-wrap: anywhere; font-size: 0.78rem; text-align: left; vertical-align: middle;">
                                <?php if (!empty($row['job_notes'])): ?>
                                    <div style="width: 660px; max-width: 660px; white-space: normal !important; word-break: break-word; overflow-wrap: anywhere; line-height: 1.25;"><?= nl2br(h($row['job_notes'])) ?></div>
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; else: ?>
                        <tr><td colspan="24" class="text-center">No jobs found assigned to you.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>
$(document).ready(function() {
    $('#clientSearchDropdown').select2({ width: '100%' });
    const filterForm = document.querySelector('form[method="get"]');
    if (filterForm) {
        $(filterForm).find('select, input[type="date"]').on('change', function() {
            filterForm.submit();
        });
        let searchTimer = null;
        $(filterForm).find('input[name="q"]').on('input', function() {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(() => filterForm.submit(), 450);
        });
    }
});

function updateHDays(el) {
  const recId = el.getAttribute('data-record-id');
  const rawTat = parseInt(el.getAttribute('data-raw-tat') || '0', 10);
  const isDone = el.getAttribute('data-done') === '1';
  const hVal = Math.max(0, parseInt(el.value || '0', 10) || 0);
  el.value = hVal;
  const newTat = Math.max(0, rawTat - hVal);
  const badge = document.getElementById('tat_badge_' + recId);
  if (badge) {
    badge.textContent = newTat + (newTat === 1 ? ' Day' : ' Days');
    badge.className = 'badge ' + (isDone ? 'bg-success' : (newTat > 5 ? 'bg-danger' : 'bg-warning text-dark'));
  }
  const fd = new FormData();
  fd.append('action', 'update_h_days');
  fd.append('record_id', recId);
  fd.append('h_days', hVal);
  fetch(window.location.pathname, { method: 'POST', body: fd });
}

function exportTableToExcel(tableID, filename=''){
  var table = document.getElementById(tableID);
  if (!table) return;
  var esc = function(s){ return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); };
  var tdStyle = 'border:1px solid #cbd5e1;padding:4px 8px;font-family:Calibri,Arial,sans-serif;font-size:11pt;vertical-align:middle;';
  var html = '<html xmlns:x="urn:schemas-microsoft-com:office:excel"><head><meta charset="UTF-8"></head><body><table style="border-collapse:collapse;">';
  Array.from(table.rows).forEach(function(row, rIdx) {
    if (row.style.display === 'none') return;
    html += '<tr>';
    Array.from(row.cells).forEach(function(cell) {
      var isHeader = (cell.tagName === 'TH' || rIdx === 0);
      var inp = cell.querySelector('input, select');
      var txt = inp ? (inp.value || '') : (cell.innerText || cell.textContent || '').replace(/\s+/g, ' ').trim();
      var bg = isHeader ? 'background:#0f4c81;color:#ffffff;font-weight:bold;text-align:center;' : 'background:#ffffff;color:#000000;';
      html += '<td style="' + tdStyle + bg + '">' + esc(txt) + '</td>';
    });
    html += '</tr>';
  });
  html += '</table></body></html>';
  var blob = new Blob(['\ufeff' + html], { type: 'application/vnd.ms-excel;charset=utf-8;' });
  var downloadLink = document.createElement("a");
  filename = filename ? filename + '_' + new Date().toISOString().slice(0,10) + '.xls' : 'export.xls';
  downloadLink.href = URL.createObjectURL(blob);
  downloadLink.download = filename;
  document.body.appendChild(downloadLink);
  downloadLink.click();
  document.body.removeChild(downloadLink);
}
</script>