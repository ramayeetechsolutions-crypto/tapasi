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
    $rec_id = (int)($_POST['record_id'] ?? 0);
    $h_val = max(0, (int)($_POST['h_days'] ?? 0));
    if ($rec_id > 0) {
        $stmt_h = $mysqli->prepare("INSERT INTO report_hold_days (report_type, record_id, h_days) VALUES ('ce', ?, ?) ON DUPLICATE KEY UPDATE h_days = VALUES(h_days)");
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
$res_h_map = $mysqli->query("SELECT record_id, h_days FROM report_hold_days WHERE report_type = 'ce'");
if ($res_h_map) {
    while ($h_r = $res_h_map->fetch_assoc()) {
        $h_days_map[(int)$h_r['record_id']] = (int)$h_r['h_days'];
    }
}

// Ensure journal & issue columns exist in jobs table
$check_j_col = $mysqli->query("SHOW COLUMNS FROM jobs LIKE 'journal'");
if ($check_j_col && $check_j_col->num_rows == 0) {
    $mysqli->query("ALTER TABLE jobs ADD COLUMN journal VARCHAR(255) NULL DEFAULT NULL AFTER client_id");
}
$check_i_col = $mysqli->query("SHOW COLUMNS FROM jobs LIKE 'issue'");
if ($check_i_col && $check_i_col->num_rows == 0) {
    $mysqli->query("ALTER TABLE jobs ADD COLUMN issue VARCHAR(255) NULL DEFAULT NULL AFTER journal");
}

// Auto-add priority & is_moved columns if not exists to avoid Unknown column error
$check_priority = $mysqli->query("SHOW COLUMNS FROM ce LIKE 'priority'");
if ($check_priority && $check_priority->num_rows == 0) {
    $mysqli->query("ALTER TABLE ce ADD COLUMN priority VARCHAR(50) NULL DEFAULT NULL");
}
$check_moved_col = $mysqli->query("SHOW COLUMNS FROM ce LIKE 'is_moved'");
if ($check_moved_col && $check_moved_col->num_rows == 0) {
    $mysqli->query("ALTER TABLE ce ADD COLUMN is_moved TINYINT(1) DEFAULT 0");
    $mysqli->query("UPDATE ce SET is_moved = 1, remarks = NULL WHERE TRIM(COALESCE(remarks, '')) = 'Moved'");
}

function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES); }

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
    'journal_issue' => "COALESCE(NULLIF(j.issue, ''), j.journal_issue)",
    'process'       => 'process'
];
$order_col = $sort_map[$sort] ?? 'j.job_date';

// Process stage mapping - keeping only CE related
$processStageMap = [
    'CE' => ['CE'],
    'CE+PAG' => ['CE'],
    'CE+PAG+XML' => ['CE'],
    'CE+XML' => ['CE'],
];

// Get all team members under this reporting manager to keep their jobs visible
$team_users = [];
$unique_team_members = [];
$stmt_team = $mysqli->prepare("SELECT employee_username, employee_name FROM employee_master WHERE (reporting_manager = ? OR reporting_manager = ?) AND status = 'Active' ORDER BY employee_name ASC");
$stmt_team->bind_param("ss", $user_employee_name, $logged_in_name);
$stmt_team->execute();
$res_team = $stmt_team->get_result();
while ($row_team = $res_team->fetch_assoc()) {
    $team_users[] = "'" . $mysqli->real_escape_string($row_team['employee_username']) . "'";
    $unique_team_members[$row_team['employee_username']] = $row_team['employee_name'];
}
$stmt_team->close();

// Only CE team members for Employee filter dropdown
$ce_filter_members = [];
$res_ce_emps = $mysqli->query("SELECT em.employee_username, em.employee_name 
                               FROM employee_master em 
                               WHERE (em.reporting_manager LIKE '%Bragadeeshwaran%' OR em.reporting_manager = 'T.G. Bragadeeshwaran') 
                                 AND em.status = 'Active' 
                                 AND (FIND_IN_SET('1', em.process) OR em.process = 'CE' OR em.team_id = 6) 
                               ORDER BY em.employee_name ASC");
if ($res_ce_emps) {
    while ($row_ce = $res_ce_emps->fetch_assoc()) {
        $ce_filter_members[$row_ce['employee_username']] = $row_ce['employee_name'];
    }
}

$team_condition = "j.assigned_to = ?";
if (!empty($team_users)) {
    $team_list = implode(',', $team_users);
    // Show jobs if assigned to TL, OR assigned to any TM for Content, Images, or FQA
    $team_condition = "(j.assigned_to = ? OR ce.assigned_to_content IN ($team_list) OR ce.assigned_to_img IN ($team_list) OR j.assigned_to IN ($team_list))";
}

// WHERE conditions - Show jobs for the whole team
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
while ($row = $res->fetch_assoc()) {
    $pname = strtoupper($row['process_name']??'');

    // Only include processes that have CE (plus Direct TS & Client-CRX)
    if (strpos($pname, 'CE') !== false) {
        $allowed_process_ids = array_merge($allowed_process_ids, [1,4,5,37]);
        $dt_res = $mysqli->query("SELECT job_id FROM job_master WHERE job_name IN ('Direct TS', 'Client-CRX')");
        if ($dt_res) {
            while ($dt_row = $dt_res->fetch_assoc()) {
                $allowed_process_ids[] = (int)$dt_row['job_id'];
            }
        }
    }
}

// Remove duplicates and apply process filter
$allowed_process_ids = array_unique($allowed_process_ids);
if (!empty($allowed_process_ids)) {
    $clean_ids = array_map('intval', $allowed_process_ids);
    $where[] = "j.process_id IN (" . implode(',', $clean_ids) . ")";
}

// FIX: Only show jobs that have 'CE' in their process name, Direct TS, or moved Client-CRX
$where[] = "(jm.job_name LIKE '%CE%' OR jm.job_name = 'Direct TS' OR (jm.job_name = 'Client-CRX' AND (ce.is_moved = 1 OR TRIM(COALESCE(ce.remarks, '')) = 'Moved')))";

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

// Employee filter (Checks Content, Img/Ref, or assigned_to)
if ($filter_emp) {
    $where[] = "(ce.assigned_to_content = ? OR ce.assigned_to_img = ? OR j.assigned_to = ?)";
    $params[] = $filter_emp;
    $params[] = $filter_emp;
    $params[] = $filter_emp;
    $types .= "sss";
}

// Build WHERE SQL
$where_sql = !empty($where) ? "WHERE " . implode(" AND ", $where) : "";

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

// SAFE QUERY: Using only existing columns in database
$sql = "SELECT 
    -- Jobs table fields
    j.job_id, j.job_date, c.client_name, c.team_client_name, j.journal, j.issue, j.journal_issue, j.article,
    jm.job_name AS process, j.dispatch_date, j.file_path as jfile_path, j.assigned_to, j.notes AS job_notes, j.due_date,
    COALESCE(NULLIF(ce.word_count, 0), j.word_count, 0) AS word_count,
    
    -- CE table fields
    ce.id AS ce_id,
    COALESCE(ce.eq, j.equations, 0) as ce_eq, 
    COALESCE(ce.ref, j.ref, 0) as ce_ref, 
    COALESCE(ce.fqa_count, 0) as fqa_count,
    ce.rework_assigned_to, ce.rework_status, COALESCE(ce.rework_count, 0) as rework_count, ce.rework_start_time, ce.rework_end_time, ce.rework_comp_date,
    ce.assigned_to_ref_qc, ce.ref_qc_status, ce.ref_qc_comp_date,
    COALESCE(ce.images, j.images, 0) as ce_images, 
    COALESCE(ce.tables_count, j.tables, 0) as ce_tables,
    COALESCE(ce.ce_comp_date, ce.ce_date) as ce_date, ce.ce_start_time, ce.ce_end_time, ce.ref_start_time, ce.ref_end_time, ce.fqa_start_time, ce.fqa_end_time, ce.done_by AS ce_done_by, ce.status AS ce_status,
    ce.assigned_to_content, ce.assigned_to_img, ce.priority, ce.remarks as ce_remarks, ce.is_moved, 
    
    -- From job_uploads table
    ju.upload_date, ju.upload_by, ju.file_path 

FROM jobs j
JOIN client_master c ON j.client_id=c.client_id
JOIN job_master jm ON j.process_id=jm.job_id
LEFT JOIN ce ON ce.job_id=j.job_id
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

$ce_pauses_report = [];
$chk_pause_tbl = @$mysqli->query("SHOW TABLES LIKE 'ce_stage_pauses'");
if ($chk_pause_tbl && $chk_pause_tbl->num_rows > 0) {
    $pr_res = $mysqli->query("SELECT ce_id, stage, is_paused, paused_at, total_paused_seconds, started_at, ended_at FROM ce_stage_pauses");
    if ($pr_res) {
        while ($pr_row = $pr_res->fetch_assoc()) {
            $ce_pauses_report[(int)$pr_row['ce_id']][$pr_row['stage']] = $pr_row;
        }
    }
}

// Calculate final status counts for dashboard - now only based on CE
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
        $required_stages = $processStageMap[$normalized_process] ?? ['CE']; // Default to CE
        
        // Determine final status based on CE only
        $ce_status = $row['ce_status'] ?? 'Need to Assign';
        $final_status = $ce_status;
        
        // FIX FOR WARNING: Group intermediate statuses into predefined dashboard keys
        $count_key = 'In Progress'; // Default fallback for CE Done, REF Done, etc.
        if ($final_status === 'Need to Assign') {
            $count_key = 'Need to Assign';
        } elseif ($final_status === 'Completed' || $final_status === 'Done') {
            $count_key = 'Completed';
        }
        
        $status_counts[$count_key]++;
        $status_counts['Total']++;
        
        // Store for table display
        $row['final_status'] = $final_status;
        $all_jobs[] = $row;
    }
}

// Handle Non Production AJAX before header output
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['np_action'] ?? '', ['update_process', 'update_time'], true)) {
    define('NP_AJAX_ONLY', true);
    require __DIR__ . '/../ce_non_production_tab.php';
    exit;
}

require 'header.php';
?>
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

/* Select2 Custom Style - Exactly matching CE Assign page (26px height & 11px font) */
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
/* Active / Open Focus Blue Ring */
.select2-container--default.select2-container--open .select2-selection--single,
.select2-container--default.select2-container--focus .select2-selection--single {
    border-color: #86b7fe !important;
    box-shadow: 0 0 0 0.25rem rgba(13, 110, 253, 0.25) !important;
    outline: 0 !important;
}
/* Top Box Text (Matched to 11px font like CE Assign) */
.select2-container--default .select2-selection--single .select2-selection__rendered {
    line-height: 24px !important;
    font-size: 11px !important;
    font-family: Arial, Helvetica, sans-serif !important;
    color: #212529 !important;
    padding-left: 0.5rem !important;
    padding-right: 1.75rem !important;
}
/* Arrow matching other dropdowns */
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
/* Dropdown options box */
.select2-dropdown {
    border: 1px solid #ced4da !important;
    border-radius: 0.25rem !important;
    background-color: #fff !important;
    box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.15) !important;
    margin-top: 1px !important;
    overflow: hidden !important;
}
/* Search box */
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
/* Options list */
.select2-container--default .select2-results__option {
    font-size: 11px !important;
    font-family: Arial, Helvetica, sans-serif !important;
    padding: 4px 10px !important;
    color: #212529 !important;
    white-space: nowrap !important;
    overflow: hidden !important;
    text-overflow: ellipsis !important;
}
/* Selected & Hover item */
.select2-container--default .select2-results__option--highlighted,
.select2-container--default .select2-results__option--highlighted[aria-selected],
.select2-container--default .select2-results__option[aria-selected="true"],
.select2-container--default .select2-results__option--selected {
    background-color: #0d6efd !important;
    color: #ffffff !important;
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

.badge {
    font-size: 0.72rem !important;
}

/* Badge Styles matching CE Assign page - Compact vibrant solid colors */
.badge.bg-secondary,
.table .badge.bg-secondary,
.table-sticky-assign .badge.bg-secondary,
#jobTable .badge.bg-secondary {
    background-color: #6c757d !important;
    color: #ffffff !important;
    padding: 2px 6px !important;
    border-radius: 4px !important;
    font-size: 0.72rem !important;
    font-weight: 600 !important;
    display: inline-block !important;
}

.badge.bg-success,
.table .badge.bg-success,
.table-sticky-assign .badge.bg-success,
#jobTable .badge.bg-success {
    background-color: #28a745 !important;
    color: #ffffff !important;
    padding: 2px 6px !important;
    border-radius: 4px !important;
    font-size: 0.72rem !important;
    font-weight: 600 !important;
    display: inline-block !important;
}

.badge.bg-danger,
.table .badge.bg-danger,
.table-sticky-assign .badge.bg-danger,
#jobTable .badge.bg-danger {
    background-color: #dc3545 !important;
    color: #ffffff !important;
    padding: 2px 6px !important;
    border-radius: 4px !important;
    font-size: 0.72rem !important;
    font-weight: 600 !important;
    display: inline-block !important;
}

.badge.bg-warning,
.table .badge.bg-warning,
.table-sticky-assign .badge.bg-warning,
#jobTable .badge.bg-warning {
    background-color: #ffc107 !important;
    color: #212529 !important;
    padding: 2px 6px !important;
    border-radius: 4px !important;
    font-size: 0.72rem !important;
    font-weight: 600 !important;
    display: inline-block !important;
}

.badge.bg-info,
.table .badge.bg-info,
.table-sticky-assign .badge.bg-info,
#jobTable .badge.bg-info {
    background-color: #0dcaf0 !important;
    color: #000000 !important;
    padding: 2px 6px !important;
    border-radius: 4px !important;
    font-size: 0.72rem !important;
    font-weight: 600 !important;
    display: inline-block !important;
}

#jobTable .badge {
    padding: 2px 6px !important;
    font-size: 0.72rem !important;
    border-radius: 4px !important;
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
.table tbody tr td:has(.cell-st-completed) .badge, .table tbody tr td:has(.cell-st-completed) small,
.table tbody tr td:has(.cell-st-need) .badge, .table tbody tr td:has(.cell-st-need) small,
.table tbody tr td:has(.cell-st-progress) .badge, .table tbody tr td:has(.cell-st-progress) small { color: #ffffff !important; }
.table tbody tr td:has(.cell-st-pending) .badge, .table tbody tr td:has(.cell-st-pending) small { color: #212529 !important; }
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
    if (empty($st)) $st = 'Need to Assign';
    
    if (strcasecmp($st, 'Completed') === 0 || strcasecmp($st, 'Done') === 0) {
        $badge = '<span class="badge cell-st-completed" style="background-color: #198754 !important; color: white !important; padding: 2px 6px !important; border-radius: 4px !important; font-size: 0.72rem !important; font-weight: 600 !important;">Completed</span>';
    } elseif (strcasecmp($st, 'Need to Assign') === 0) {
        return '<span class="text-muted">—</span>';
    } elseif (strcasecmp($st, 'Pending') === 0) {
        $badge = '<span class="badge cell-st-pending" style="background-color: #ffc107 !important; color: #212529 !important; padding: 2px 6px !important; border-radius: 4px !important; font-size: 0.72rem !important; font-weight: 600 !important;">Pending</span>';
    } else {
        // In Progress / WIP -> Orange
        $label = (strcasecmp($st, 'WIP') === 0 || strcasecmp($st, 'Inprogress') === 0) ? 'In Progress' : h($st);
        $badge = '<span class="badge cell-st-progress" style="background-color: #fd7e14 !important; color: white !important; padding: 2px 6px !important; border-radius: 4px !important; font-size: 0.72rem !important; font-weight: 600 !important;">' . $label . '</span>';
    }
    
    // Add user name (and completed date d/m when completed) below the badge if assigned
    if (!empty($username)) {
        $name = $emp_map[$username] ?? '';
        $display = $name ? h($name) : h($username);
        if (strcasecmp($st, 'Completed') === 0 || strcasecmp($st, 'Done') === 0) {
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
            <i class="fas fa-file-alt me-2" style="color: #ffffff !important;"></i>CE Report
        </h2>
        <button type="button" class="btn btn-success btn-sm fw-semibold" onclick="exportTableToExcel('jobTable', 'CE_Report')">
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
                    <div class="sys-kpi-sub">All CE jobs</div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="sys-kpi-card kpi-emerald">
                <div class="sys-kpi-icon"><i class="fas fa-check-circle"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">CE Completed</div>
                    <div class="sys-kpi-value"><?= $status_counts['Completed'] ?></div>
                    <div class="sys-kpi-sub">Finished jobs</div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="sys-kpi-card kpi-cyan">
                <div class="sys-kpi-icon"><i class="fas fa-spinner"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">CE In Progress</div>
                    <div class="sys-kpi-value"><?= $status_counts['In Progress'] ?></div>
                    <div class="sys-kpi-sub">Currently active</div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="sys-kpi-card kpi-amber">
                <div class="sys-kpi-icon"><i class="fas fa-hourglass-half"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">CE Need to Assign</div>
                    <div class="sys-kpi-value"><?= $status_counts['Need to Assign'] ?></div>
                    <div class="sys-kpi-sub">Awaiting assignment</div>
                </div>
            </div>
        </div>
    </div>

    <?php
        $is_tps004_user = (strtoupper(trim((string)($current_user ?? ''))) === 'TPS004');
        $show_np_tab = true;
        $np_tab_label = $is_tps004_user ? 'Non Production' : 'Other';
        $active_ce_tab = (($_GET['active_tab'] ?? '') === 'nonProdPane') ? 'nonProdPane' : 'ceReportPane';
        $np_render_mode = 'init';
        require __DIR__ . '/../ce_non_production_tab.php';
    ?>
    <!-- Filter Form (CE Report) -->
    <div id="ceFilterCard" class="card mb-3" style="<?= $active_ce_tab === 'ceReportPane' ? '' : 'display:none;' ?>">
        <div class="card-body">
            <form method="get" id="ceFilterForm" class="d-flex flex-wrap flex-xl-nowrap gap-2 align-items-end">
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
                        <option value="CE" <?=$filter_process==='CE'?'selected':''?>>CE</option>
                        <option value="CE+PAG" <?=$filter_process==='CE+PAG'?'selected':''?>>CE+TS</option>
                        <option value="CE+XML" <?=$filter_process==='CE+XML'?'selected':''?>>CE+XML</option>
                    </select>
                </div>

                <div style="flex: 1.2 1 130px; min-width: 120px;">
                    <label class="form-label small mb-1">Employee</label>
                    <select name="filter_emp" class="form-select form-select-sm">
                        <option value="">All Team Members</option>
                        <?php foreach ($ce_filter_members as $uname => $ename): ?>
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
                
                <div class="d-flex gap-1 flex-shrink-0">
                    <button class="btn btn-primary btn-sm text-nowrap" type="submit">
                        <i class="fas fa-filter me-1"></i> Apply Filters
                    </button>
                    <a href="jobmgmt_ce.php" class="btn btn-outline-secondary btn-sm text-nowrap">
                        <i class="fas fa-undo me-1"></i> Reset
                    </a>
                </div>
            </form>
        </div>
    </div>

    <?php if ($show_np_tab): ?>
    <div id="npFilterCard" style="<?= $active_ce_tab === 'nonProdPane' ? '' : 'display:none;' ?>">
        <?php
            $np_render_mode = 'filter';
            require __DIR__ . '/../ce_non_production_tab.php';
        ?>
    </div>
    <?php endif; ?>

    <?php if ($show_np_tab): ?>
    <style>
        #ceReportTabs.nav-pills {
            background: #f1f5f9;
            padding: 3px;
            border-radius: 8px;
            gap: 4px;
            display: inline-flex;
        }
        #ceReportTabs .nav-link {
            border-radius: 6px;
            font-size: 0.78rem;
            font-weight: 600;
            color: #475569;
            padding: 5px 14px !important;
            border: none;
            background: transparent;
            cursor: pointer;
        }
        #ceReportTabs .nav-link.active {
            background: #2563eb;
            color: #ffffff;
            box-shadow: 0 1px 3px rgba(37, 99, 235, 0.3);
        }
    </style>
    <div class="mb-3 d-flex align-items-center justify-content-between flex-wrap gap-2">
        <ul class="nav nav-pills nav-pills-sm" id="ceReportTabs" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link <?= $active_ce_tab === 'ceReportPane' ? 'active' : '' ?>" type="button" data-ce-tab="#ceReportPane">
                    CE Report
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link <?= $active_ce_tab === 'nonProdPane' ? 'active' : '' ?>" type="button" data-ce-tab="#nonProdPane">
                    <?= h($np_tab_label) ?>
                </button>
            </li>
        </ul>
    </div>
    <?php endif; ?>

    <div class="tab-content">
    <div class="tab-pane fade <?= $active_ce_tab === 'ceReportPane' ? 'show active' : '' ?>" id="ceReportPane" role="tabpanel">
    <!-- Table -->
    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive" style="max-height:650px; overflow:auto;">
                <table class="table table-hover table-striped table-bordered align-middle table-sticky-assign" id="jobTable" style="width: max-content; min-width: 100%; border-collapse: separate; border-spacing: 0;">
                    <thead>
                        <tr>
                            <th class="num-col">S.No</th>
                            <th class="date-col">Rec. Date</th>
                            <th class="date-col">CE Comp. Date</th>
                            <th>Client</th>
                            <th>Journal</th>
                            <th class="col-article" style="width: 135px; min-width: 135px; max-width: 135px;">Articles</th>
                            <th class="compact-num-col">EQ</th>
                            <th class="compact-num-col">Images</th>
                            <th class="compact-num-col">Tables</th>
                            <th>Process</th>
                            <th class="date-col">Due Date</th>
                            <th>Remarks</th>
                            <th>CE Status</th>
                            <th class="num-col">Word Count</th>
                            <th>REF/QC Status</th>
                            <th>REF Status</th>
                            <th class="num-col">REF Count</th>
                            <th>FQA Status</th>
                            <th class="num-col">FQA Count</th>
                            <th>Rework Status</th>
                            <th class="num-col">Rework Count</th>
                            <th class="time-col">CE Start</th>
                            <th class="time-col">CE End</th>
                            <th class="time-col">REF Start</th>
                            <th class="time-col">REF End</th>
                            <th class="time-col">FQA Start</th>
                            <th class="time-col">FQA End</th>
                            <th class="time-col" style="min-width: 72px !important;">Rework Start</th>
                            <th class="time-col" style="min-width: 72px !important;">Rework End</th>
                            <th class="time-col" style="min-width: 78px !important;">Total Hrs</th>
                            <th>Priority</th>
                            <th>Status</th>
                            <th class="num-col">H</th>
                            <th class="num-col">TAT</th>
                            <th style="width: 680px; min-width: 680px; max-width: 680px;">Notes</th>
                        </tr>
                    </thead>
                    <tbody>
                       <?php if (count($all_jobs) > 0): 
                            $i=1; 
                            foreach($all_jobs as $row): 
                                $raw_ce_status = trim((string)($row['ce_status'] ?? ''));
                                $fqa_user = $row['assigned_to'] ?? '';
                                if ($fqa_user === $user_employee_name || $fqa_user === $logged_in_name || !isset($emp_map[$fqa_user])) {
                                    $fqa_user = '';
                                }

                                $ce_user = trim((string)($row['assigned_to_content'] ?? ''));
                                $ref_user = trim((string)($row['assigned_to_img'] ?? ''));

                                // CE Status: Completed / In Progress / Need to Assign
                                if ($ce_user === '') {
                                    $ce_stat = 'Need to Assign';
                                } elseif (in_array($raw_ce_status, ['CE Done', 'CE & REF Done', 'Completed', 'Done'])) {
                                    $ce_stat = 'Completed';
                                } else {
                                    $ce_stat = 'In Progress';
                                }

                                // REF Status: Completed / In Progress / Need to Assign
                                if ($ref_user === '') {
                                    $ref_stat = 'Need to Assign';
                                } elseif (in_array($raw_ce_status, ['REF Done', 'CE & REF Done', 'Completed', 'Done'])) {
                                    $ref_stat = 'Completed';
                                } else {
                                    $ref_stat = 'In Progress';
                                }

                                // FQA Status: Completed / In Progress / Need to Assign
                                if (empty($fqa_user)) {
                                    $fqa_stat = 'Need to Assign';
                                } elseif (in_array($raw_ce_status, ['Completed', 'Done'])) {
                                    $fqa_stat = 'Completed';
                                } else {
                                    $fqa_stat = 'In Progress';
                                }
                                
                                // TAT Calculation (Current Date - Received Date, minus H days)
                                $ce_rec_id = (int)($row['job_id'] ?? 0);
                                $h_days = (int)($h_days_map[$ce_rec_id] ?? 0);
                                $raw_diff_days = null;
                                $tat_display = '—';
                                if (!empty($row['job_date']) && $row['job_date'] != '0000-00-00' && $row['job_date'] != '0000-00-00 00:00:00') {
                                    $job_date_obj = new DateTime(date('Y-m-d', strtotime($row['job_date'])));
                                    $today_obj = new DateTime(date('Y-m-d'));
                                    $raw_diff_days = (int)$today_obj->diff($job_date_obj)->days;
                                    $diff_days = max(0, $raw_diff_days - $h_days);
                                    
                                    if ($diff_days <= 2) {
                                        $tat_display = '<span id="tat_badge_' . $ce_rec_id . '" class="badge bg-success" style="background-color: #28a745 !important; color: #ffffff !important; padding: 2px 6px !important; border-radius: 4px !important; font-size: 0.72rem !important; font-weight: 600 !important;">' . $diff_days . ' Days</span>';
                                    } else {
                                        $tat_display = '<span id="tat_badge_' . $ce_rec_id . '" class="badge bg-danger" style="background-color: #dc3545 !important; color: #ffffff !important; padding: 2px 6px !important; border-radius: 4px !important; font-size: 0.72rem !important; font-weight: 600 !important;">' . $diff_days . ' Days</span>';
                                    }
                                }
                        ?>
                        <tr>
                            <!-- # -->
                            <td><?=$i++?></td>

                            <!-- Received Date -->
                            <td><?= formatDateOnly($row['job_date'], 'd M') ?></td>

                            <!-- CE Completed Date -->
                            <td><?= formatDateOnly($row['ce_date'], 'd M') ?></td>

                            <!-- 1. Client -->
                            <td class="client-name-cell"><?=h($row['team_client_name'] ?: $row['client_name'])?></td>

                            <!-- Journal -->
                            <td><?php
                                $j_val = trim($row['journal'] ?? '');
                                $i_val = trim($row['issue'] ?? '');
                                if ($j_val !== '' && $i_val !== '') {
                                    $display_journal = (stripos($j_val, $i_val) !== false) ? $j_val : ($j_val . ' ' . $i_val);
                                } elseif ($j_val !== '') {
                                    $display_journal = $j_val;
                                } elseif ($i_val !== '') {
                                    $display_journal = $i_val;
                                } elseif (!empty($row['journal_issue'])) {
                                    $display_journal = $row['journal_issue'];
                                } else {
                                    $display_journal = '—';
                                }
                                echo h($display_journal);
                            ?></td>

                            <!-- 3. Articles -->
                            <td class="col-article" style="width: 135px; min-width: 135px; max-width: 135px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="<?= h($row['article'] ?? '') ?>"><?=h($row['article'])?></td>

                            <!-- 4. EQ -->
                            <td><?=h($row['ce_eq'] ?? '0')?></td>

                            <!-- 5. Images -->
                            <td><?=h($row['ce_images'] ?? '0')?></td>

                            <!-- 6. Tables -->
                            <td><?=h($row['ce_tables'] ?? '0')?></td>

                            <!-- 7. Process -->
                            <td><span class="badge bg-secondary" style="background-color: #6c757d !important; color: #ffffff !important; padding: 2px 6px !important; border-radius: 4px !important; font-size: 0.72rem !important; font-weight: 600 !important;"><?=h($row['process'])?></span></td>

                            <!-- 8. Due Date -->
                            <td><?= formatDateOnly($row['due_date'], 'd M') ?></td>

                            <!-- Remarks -->
                            <td>
                                <?php if (!empty($row['ce_remarks']) && trim((string)$row['ce_remarks']) !== 'Moved'): ?>
                                    <span class="badge bg-light text-dark border" style="font-size: 0.72rem !important; padding: 2px 6px !important;"><?= h($row['ce_remarks']) ?></span>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>

                            <!-- 9. CE Status -->
                            <?php
                                $ce_comp_dt = (!empty($row['ce_end_time']) && strpos((string)$row['ce_end_time'], '-') !== false) ? $row['ce_end_time'] : ($row['ce_date'] ?? '');
                                $ref_comp_dt = (!empty($row['ref_end_time']) && strpos((string)$row['ref_end_time'], '-') !== false) ? $row['ref_end_time'] : ($row['ce_date'] ?? '');
                                $fqa_comp_dt = (!empty($row['fqa_end_time']) && strpos((string)$row['fqa_end_time'], '-') !== false) ? $row['fqa_end_time'] : ($row['ce_date'] ?? '');
                            ?>
                            <td><?= getStatusBadge($ce_stat, $row['assigned_to_content'] ?? '', $emp_map, $ce_comp_dt) ?></td>

                            <!-- 10. Word Count -->
                            <td><?= !empty($row['word_count']) ? number_format((int)$row['word_count']) : '—' ?></td>

                            <!-- REF/QC Status -->
                            <?php
                                $rqc_user = trim((string)($row['assigned_to_ref_qc'] ?? ''));
                                $rqc_raw = trim((string)($row['ref_qc_status'] ?? ''));
                                $rqc_stat = ($rqc_user === '') ? 'Need to Assign' : (($rqc_raw === 'Completed') ? 'Completed' : (($rqc_raw === 'In Progress') ? 'In Progress' : 'Need to Assign'));
                                $rqc_comp_dt = !empty($row['ref_qc_comp_date']) ? date('d/m', strtotime($row['ref_qc_comp_date'])) : '';
                            ?>
                            <td><?= getStatusBadge($rqc_stat, $rqc_user, $emp_map, $rqc_comp_dt) ?></td>

                            <!-- 11. REF Status (Orange: WIP / Green: Completed) -->
                            <td><?= getStatusBadge($ref_stat, $row['assigned_to_img'] ?? '', $emp_map, $ref_comp_dt) ?></td>

                            <!-- 12. REF Count -->
                            <td><?=h($row['ce_ref'] ?? '0')?></td>

                            <!-- 13. FQA Status -->
                            <td><?= getStatusBadge($fqa_stat, $fqa_user, $emp_map, $fqa_comp_dt) ?></td>

                            <!-- FQA Count -->
                            <td><?= h($row['fqa_count'] ?? '0') ?></td>

                            <!-- Rework Status & Count -->
                            <?php
                                $rw_user = trim((string)($row['rework_assigned_to'] ?? ''));
                                $rw_raw = trim((string)($row['rework_status'] ?? ''));
                                $rw_stat = ($rw_user === '') ? 'Need to Assign' : (($rw_raw === 'Completed') ? 'Completed' : 'In Progress');
                                $rw_comp_dt = !empty($row['rework_comp_date']) ? $row['rework_comp_date'] : ($row['ce_date'] ?? '');
                            ?>
                            <td><?= getStatusBadge($rw_stat, $rw_user, $emp_map, $rw_comp_dt) ?></td>
                            <td><?= h($row['rework_count'] ?? '0') ?></td>

                            <!-- CE Times -->
                            <td><?= !empty($row['ce_start_time']) ? date('H:i', strtotime($row['ce_start_time'])) : '—' ?></td>
                            <td><?= !empty($row['ce_end_time']) ? date('H:i', strtotime($row['ce_end_time'])) : '—' ?></td>

                            <!-- REF Times -->
                            <td><?= !empty($row['ref_start_time']) ? date('H:i', strtotime($row['ref_start_time'])) : '—' ?></td>
                            <td><?= !empty($row['ref_end_time']) ? date('H:i', strtotime($row['ref_end_time'])) : '—' ?></td>

                            <!-- FQA Times -->
                            <td><?= !empty($row['fqa_start_time']) ? date('H:i', strtotime($row['fqa_start_time'])) : '—' ?></td>
                            <td><?= !empty($row['fqa_end_time']) ? date('H:i', strtotime($row['fqa_end_time'])) : '—' ?></td>

                            <!-- Rework Times -->
                            <td><?= !empty($row['rework_start_time']) ? date('H:i', strtotime($row['rework_start_time'])) : '—' ?></td>
                            <td><?= !empty($row['rework_end_time']) ? date('H:i', strtotime($row['rework_end_time'])) : '—' ?></td>

                            <!-- Total Working Hrs (Excluding Pause Time) -->
                            <?php
                                $ce_row_id = (int)($row['ce_id'] ?? 0);
                                $stage_defs = [
                                    'ce'     => ['CE',     $row['ce_start_time'] ?? '',     $row['ce_end_time'] ?? ''],
                                    'ref'    => ['REF',    $row['ref_start_time'] ?? '',    $row['ref_end_time'] ?? ''],
                                    'fqa'    => ['FQA',    $row['fqa_start_time'] ?? '',    $row['fqa_end_time'] ?? ''],
                                    'rework' => ['Rework', $row['rework_start_time'] ?? '', $row['rework_end_time'] ?? ''],
                                ];
                                $total_work_secs = 0;
                                $total_paused_secs_all = 0;
                                $has_any_duration = false;
                                $tip_parts = [];
                                foreach ($stage_defs as $st_key => [$st_lbl, $st_start_t, $st_end_t]) {
                                    $p_info = $ce_pauses_report[$ce_row_id][$st_key] ?? null;
                                    $elapsed = 0;
                                    if ($p_info && !empty($p_info['started_at']) && !empty($p_info['ended_at'])) {
                                        $s_ts = strtotime($p_info['started_at']);
                                        $e_ts = strtotime($p_info['ended_at']);
                                        if ($s_ts && $e_ts && $e_ts >= $s_ts) {
                                            $elapsed = $e_ts - $s_ts;
                                            $has_any_duration = true;
                                        }
                                    } elseif (!empty($st_start_t) && !empty($st_end_t) && $st_start_t !== '00:00:00' && $st_end_t !== '00:00:00') {
                                        $s_ts = strtotime('2000-01-01 ' . $st_start_t);
                                        $e_ts = strtotime('2000-01-01 ' . $st_end_t);
                                        if ($s_ts && $e_ts) {
                                            if ($e_ts < $s_ts) $e_ts += 86400;
                                            $elapsed = $e_ts - $s_ts;
                                            $has_any_duration = true;
                                        }
                                    }
                                    if ($elapsed > 0 || ($p_info && (int)($p_info['total_paused_seconds'] ?? 0) > 0)) {
                                        $p_secs = $p_info ? (int)($p_info['total_paused_seconds'] ?? 0) : 0;
                                        $total_paused_secs_all += $p_secs;
                                        $work_secs = max(0, $elapsed - $p_secs);
                                        $total_work_secs += $work_secs;
                                        $tip_parts[] = $st_lbl . ': ' . sprintf('%d:%02d', intdiv($work_secs, 3600), intdiv($work_secs % 3600, 60)) . ($p_secs > 0 ? ' (Paused ' . sprintf('%d:%02d', intdiv($p_secs, 3600), intdiv($p_secs % 3600, 60)) . ')' : '');
                                    }
                                }
                                $total_hrs_display = $has_any_duration
                                    ? sprintf('%dh:%02d min', intdiv($total_work_secs, 3600), intdiv($total_work_secs % 3600, 60))
                                    : '—';
                            ?>
                            <td title="<?= h(implode(' | ', $tip_parts)) ?>">
                                <?php if ($has_any_duration): ?>
                                    <span class="badge bg-light text-dark border" style="font-size: 0.72rem; font-weight: 700;"><?= h($total_hrs_display) ?></span>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>

                            <!-- Priority -->
                            <td>
                                <?php if (!empty($row['priority'])): ?>
                                    <span class="badge <?= $row['priority'] === 'Urgent' ? 'bg-danger' : 'bg-warning text-dark' ?>" style="<?= $row['priority'] === 'Urgent' ? 'background-color: #dc3545 !important; color: #ffffff !important;' : 'background-color: #ffc107 !important; color: #212529 !important;' ?> padding: 2px 6px !important; border-radius: 4px !important; font-size: 0.72rem !important; font-weight: 600 !important;"><?= h($row['priority']) ?></span>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>

                            <!-- Status (Moved) -->
                            <td>
                                <?php if (!empty($row['is_moved']) && (int)$row['is_moved'] === 1 || trim((string)($row['ce_remarks'] ?? '')) === 'Moved'): ?>
                                    <span class="badge bg-light text-dark border" style="font-size: 0.72rem !important; padding: 2px 6px !important;">Moved</span>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>

                            <!-- H -->
                            <td>
                                <input type="number" min="0" step="1"
                                       class="form-control form-control-sm text-center"
                                       style="width: 52px; margin: 0 auto; padding: 2px 4px; font-size: 0.75rem;"
                                       value="<?= $h_days ?>"
                                       data-record-id="<?= $ce_rec_id ?>"
                                       data-raw-tat="<?= $raw_diff_days !== null ? $raw_diff_days : '' ?>"
                                       onchange="updateHDays(this)">
                            </td>

                            <!-- TAT -->
                            <td><?= $tat_display ?></td>
                                                    <td style="width: 680px; min-width: 680px; max-width: 680px; white-space: normal !important; word-break: break-word; overflow-wrap: anywhere; font-size: 0.78rem; text-align: left; vertical-align: middle;">
                                <?php if (!empty($row['job_notes'])): ?>
                                    <div style="width: 660px; max-width: 660px; white-space: normal !important; word-break: break-word; overflow-wrap: anywhere; line-height: 1.25;"><?= nl2br(h($row['job_notes'])) ?></div>
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; else: ?>
                        <tr><td colspan="25" class="text-center">No jobs found assigned to you.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    </div><!-- /#ceReportPane -->

    <?php if ($show_np_tab): ?>
    <div class="tab-pane fade <?= $active_ce_tab === 'nonProdPane' ? 'show active' : '' ?>" id="nonProdPane" role="tabpanel">
        <?php
            // Render Non Production / Other body (add form + table)
            $np_render_mode = 'body';
            require __DIR__ . '/../ce_non_production_tab.php';
        ?>
    </div>
    <?php endif; ?>
    </div><!-- /.tab-content -->
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>
$(document).ready(function() {
    $('#clientSearchDropdown').select2({ width: '100%' });
    const filterForm = document.getElementById('ceFilterForm');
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

    document.querySelectorAll('#ceReportTabs [data-ce-tab]').forEach(btn => {
        btn.addEventListener('click', function() {
            const targetSel = this.getAttribute('data-ce-tab');
            document.querySelectorAll('#ceReportTabs .nav-link').forEach(b => b.classList.remove('active'));
            this.classList.add('active');
            document.querySelectorAll('#ceReportPane, #nonProdPane').forEach(p => p.classList.remove('show', 'active'));
            const pane = document.querySelector(targetSel);
            if (pane) pane.classList.add('show', 'active');
            const ceFilterCard = document.getElementById('ceFilterCard');
            const npFilterCard = document.getElementById('npFilterCard');
            if (ceFilterCard && npFilterCard) {
                if (targetSel === '#nonProdPane') {
                    ceFilterCard.style.display = 'none';
                    npFilterCard.style.display = '';
                } else {
                    ceFilterCard.style.display = '';
                    npFilterCard.style.display = 'none';
                }
            }
            const url = new URL(window.location.href);
            url.searchParams.set('active_tab', targetSel.replace('#', ''));
            window.history.replaceState({}, '', url.toString());
            if (targetSel === '#ceReportPane' && typeof window.fixCeStickyColumns === 'function') {
                setTimeout(window.fixCeStickyColumns, 50);
            }
        });
    });

    initCeReportPaginationAndSticky();
});

function fixCeStickyColumns() {
    var table = document.getElementById('jobTable');
    if (!table || !table.offsetParent) return;
    var thead = table.querySelector('thead');
    var headerRow = thead ? thead.querySelector('tr:last-child') : null;
    if (!headerRow) return;
    var ths = Array.from(headerRow.children);
    var freezeIndex = -1;
    for (var i = 0; i < ths.length; i++) {
        var t = ths[i].textContent.trim().toUpperCase();
        if (t === 'ARTICLES' || t === 'ARTICLE' || (t.indexOf('ARTICLE') !== -1 && t.indexOf('COUNT') === -1)) {
            freezeIndex = i;
            break;
        }
    }
    if (freezeIndex === -1) return;

    table.style.setProperty('border-collapse', 'separate', 'important');
    table.style.setProperty('border-spacing', '0', 'important');

    for (var i = 0; i <= freezeIndex; i++) {
        ths[i].style.removeProperty('left');
    }
    var leftOffsets = [];
    var acc = 0;
    for (var i = 0; i <= freezeIndex; i++) {
        leftOffsets[i] = acc;
        acc += ths[i].getBoundingClientRect().width;
    }

    for (var i = 0; i <= freezeIndex; i++) {
        var th = ths[i];
        th.classList.add('sticky-assign-col');
        th.style.setProperty('position', 'sticky', 'important');
        th.style.setProperty('top', '0', 'important');
        th.style.setProperty('left', leftOffsets[i] + 'px', 'important');
        th.style.setProperty('z-index', (i === freezeIndex ? '165' : '160'), 'important');
        th.style.setProperty('background-color', '#5e6b77', 'important');
        th.style.setProperty('color', '#ffffff', 'important');
        if (i === freezeIndex) th.classList.add('sticky-assign-col-last');
        else th.classList.remove('sticky-assign-col-last');
    }

    var rows = table.querySelectorAll('tbody tr');
    var visIdx = 0;
    rows.forEach(function(row) {
        var isHidden = (row.style.display === 'none');
        var isEven = ((isHidden ? 0 : visIdx) % 2 === 1);
        if (!isHidden) visIdx++;
        var rowBg = isEven ? '#f2f4f6' : '#ffffff';
        var cells = row.children;
        for (var i = 0; i <= freezeIndex && i < cells.length; i++) {
            var cell = cells[i];
            var cellBg = rowBg;
            if (cell.classList.contains('cell-dark-purple')) cellBg = '#d8b4fe';
            else if (cell.classList.contains('cell-light-purple')) cellBg = '#f3e8ff';
            cell.classList.add('sticky-assign-col', 'sticky-assign-cell');
            cell.style.setProperty('position', 'sticky', 'important');
            cell.style.setProperty('left', leftOffsets[i] + 'px', 'important');
            cell.style.setProperty('z-index', (i === freezeIndex ? '15' : '10'), 'important');
            cell.style.setProperty('background-color', cellBg, 'important');
            if (i === freezeIndex) cell.classList.add('sticky-assign-col-last');
            else cell.classList.remove('sticky-assign-col-last');
        }
    });
}
window.fixCeStickyColumns = fixCeStickyColumns;
if (typeof window.applyStickyAssignColumns === 'function') {
    var __origApplySticky = window.applyStickyAssignColumns;
    window.applyStickyAssignColumns = function() {
        __origApplySticky();
        fixCeStickyColumns();
    };
}

function initCeReportPaginationAndSticky() {
    var table = document.getElementById('jobTable');
    if (!table) return;
    var globalBar = document.getElementById('globalTablePaginationBar');
    if (globalBar) globalBar.remove();
    if (document.getElementById('ceReportPaginationBar')) return;

    var tbody = table.querySelector('tbody');
    if (!tbody) return;
    var allRows = Array.from(tbody.children).filter(function(tr) {
        return !(tr.children.length === 1 && tr.children[0].hasAttribute('colspan'));
    });
    if (allRows.length === 0) {
        fixCeStickyColumns();
        return;
    }

    var storageKey = 'ce_tbl_pag_' + window.location.pathname + window.location.search;
    var sizeKey = 'ce_tbl_pag_size_' + window.location.pathname;
    var pageSize = parseInt(sessionStorage.getItem(sizeKey) || '15', 10);
    if (![10, 15, 25, 50].includes(pageSize)) pageSize = 15;
    var currentPage = Math.max(1, parseInt(sessionStorage.getItem(storageKey) || '1', 10) || 1);

    var bar = document.createElement('div');
    bar.id = 'ceReportPaginationBar';
    bar.className = 'd-flex flex-wrap justify-content-between align-items-center gap-2 px-3 py-2 bg-white border-top';
    bar.style.fontSize = '0.82rem';
    var card = table.closest('.card');
    if (card) card.appendChild(bar);
    else table.parentNode.appendChild(bar);

    function renderCePage(scrollTop) {
        var total = allRows.length;
        var totalPages = Math.max(1, Math.ceil(total / pageSize));
        if (currentPage > totalPages) currentPage = totalPages;
        if (currentPage < 1) currentPage = 1;
        sessionStorage.setItem(storageKey, String(currentPage));

        var startIdx = (currentPage - 1) * pageSize;
        var endIdx = Math.min(startIdx + pageSize, total);
        allRows.forEach(function(tr, idx) {
            tr.style.display = (idx >= startIdx && idx < endIdx) ? '' : 'none';
        });

        var pageBtns = '';
        var pStart = Math.max(1, currentPage - 2);
        var pEnd = Math.min(totalPages, pStart + 4);
        if (pEnd - pStart + 1 < 5) pStart = Math.max(1, pEnd - 4);
        for (var p = pStart; p <= pEnd; p++) {
            pageBtns += '<li class="page-item ' + (p === currentPage ? 'active' : '') + '"><a class="page-link" href="javascript:void(0)" data-ce-page="' + p + '">' + p + '</a></li>';
        }

        bar.innerHTML =
            '<div class="d-flex align-items-center gap-2 text-muted">' +
                '<span>Showing <strong>' + (startIdx + 1) + '–' + endIdx + '</strong> of <strong>' + total + '</strong></span>' +
                '<select id="cePageSizeSel" class="form-select form-select-sm" style="width:auto; font-size:0.78rem;">' +
                    '<option value="10" ' + (pageSize === 10 ? 'selected' : '') + '>10 / page</option>' +
                    '<option value="15" ' + (pageSize === 15 ? 'selected' : '') + '>15 / page</option>' +
                    '<option value="25" ' + (pageSize === 25 ? 'selected' : '') + '>25 / page</option>' +
                    '<option value="50" ' + (pageSize === 50 ? 'selected' : '') + '>50 / page</option>' +
                '</select>' +
            '</div>' +
            '<nav aria-label="CE Report pagination">' +
                '<ul class="pagination pagination-sm mb-0">' +
                    '<li class="page-item ' + (currentPage <= 1 ? 'disabled' : '') + '"><a class="page-link" href="javascript:void(0)" data-ce-page="' + (currentPage - 1) + '">Previous</a></li>' +
                    pageBtns +
                    '<li class="page-item ' + (currentPage >= totalPages ? 'disabled' : '') + '"><a class="page-link" href="javascript:void(0)" data-ce-page="' + (currentPage + 1) + '">Next</a></li>' +
                '</ul>' +
            '</nav>';

        bar.querySelectorAll('a.page-link[data-ce-page]').forEach(function(a) {
            a.addEventListener('click', function() {
                var p = parseInt(this.getAttribute('data-ce-page'), 10);
                if (!isNaN(p) && p >= 1 && p <= totalPages && p !== currentPage) {
                    currentPage = p;
                    renderCePage(true);
                }
            });
        });
        var sel = document.getElementById('cePageSizeSel');
        if (sel) {
            sel.addEventListener('change', function() {
                pageSize = parseInt(this.value, 10) || 15;
                sessionStorage.setItem(sizeKey, String(pageSize));
                currentPage = 1;
                renderCePage(true);
            });
        }
        if (scrollTop) {
            var resp = table.closest('.table-responsive');
            if (resp) resp.scrollTop = 0;
        }
        fixCeStickyColumns();
    }

    renderCePage(false);
    setTimeout(fixCeStickyColumns, 250);
    setTimeout(fixCeStickyColumns, 650);
}

function updateHDays(el) {
  const recId = el.getAttribute('data-record-id');
  const rawTatAttr = el.getAttribute('data-raw-tat');
  const hVal = Math.max(0, parseInt(el.value || '0', 10) || 0);
  el.value = hVal;
  if (rawTatAttr !== '' && rawTatAttr !== null) {
    const newTat = Math.max(0, parseInt(rawTatAttr, 10) - hVal);
    const badge = document.getElementById('tat_badge_' + recId);
    if (badge) {
      badge.textContent = newTat + ' Days';
      if (newTat <= 2) {
        badge.className = 'badge bg-success';
        badge.style.backgroundColor = '#28a745';
      } else {
        badge.className = 'badge bg-danger';
        badge.style.backgroundColor = '#dc3545';
      }
    }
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
