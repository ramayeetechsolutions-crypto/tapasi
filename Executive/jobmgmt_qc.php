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
        $stmt_h = $mysqli->prepare("INSERT INTO report_hold_days (report_type, record_id, h_days) VALUES ('qc', ?, ?) ON DUPLICATE KEY UPDATE h_days = VALUES(h_days)");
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
$res_h_map = $mysqli->query("SELECT record_id, h_days FROM report_hold_days WHERE report_type = 'qc'");
if ($res_h_map) {
    while ($h_r = $res_h_map->fetch_assoc()) {
        $h_days_map[(int)$h_r['record_id']] = (int)$h_r['h_days'];
    }
}

// --- AUTO-CREATE QC_CRX TABLE IF NOT EXISTS ---
$mysqli->query("CREATE TABLE IF NOT EXISTS `qc_crx` (
  `id` int NOT NULL AUTO_INCREMENT,
  `job_id` int DEFAULT NULL,
  `date` date DEFAULT NULL,
  `client` varchar(255) DEFAULT NULL,
  `journal_issue` varchar(255) DEFAULT NULL,
  `article` varchar(255) DEFAULT NULL,
  `process` varchar(100) DEFAULT NULL,
  `status` varchar(50) DEFAULT 'Need to Assign',
  `assigned_to_qc` varchar(50) DEFAULT NULL,
  `qc_start_time` time DEFAULT NULL,
  `qc_end_time` time DEFAULT NULL,
  `qc_date` datetime DEFAULT NULL,
  `rtat` int DEFAULT 0,
  `atat` int DEFAULT 0,
  `path` varchar(500) DEFAULT NULL,
  `priority` varchar(50) DEFAULT NULL,
  `dispatch_date` date DEFAULT NULL,
  `upload_by` varchar(50) DEFAULT NULL,
  `done_by` varchar(50) DEFAULT NULL,
  `qc_crx_stage` varchar(50) DEFAULT NULL,
  `pag_crx_stage` varchar(50) DEFAULT NULL,
  `pag_crx_assigned_to` varchar(50) DEFAULT NULL,
  `pag_crx_start_time` time DEFAULT NULL,
  `pag_crx_end_time` time DEFAULT NULL,
  `img_tab_stage` varchar(50) DEFAULT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `last_updated` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_job_id` (`job_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Auto-add is_moved, img_crx_stage, tab_crx_stage columns if not exists
$check_is_moved = $mysqli->query("SHOW COLUMNS FROM qc_crx LIKE 'is_moved'");
if ($check_is_moved && $check_is_moved->num_rows == 0) {
    $mysqli->query("ALTER TABLE qc_crx ADD COLUMN is_moved TINYINT(1) NOT NULL DEFAULT 0");
}
foreach (['img_crx_stage', 'tab_crx_stage'] as $crx_col) {
    $chk_c = $mysqli->query("SHOW COLUMNS FROM qc_crx LIKE '$crx_col'");
    if ($chk_c && $chk_c->num_rows == 0) {
        $mysqli->query("ALTER TABLE qc_crx ADD COLUMN $crx_col VARCHAR(100) NULL DEFAULT NULL");
    }
}

if (session_status() === PHP_SESSION_NONE) session_start();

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
$dir  = $_GET['dir'] ?? 'DESC';
$dir  = strtoupper($dir)==='ASC' ? 'ASC' : 'DESC';

$valid_sorts = ['job_id','j.job_date','client_name','journal_issue','process'];
if (!in_array($sort, $valid_sorts)) $sort = 'j.job_date';

// Process stage mapping - keeping only QC related
$processStageMap = [
    'QC' => ['QC'],
    'PAG+QC' => ['QC'],
    'CE+PAG+QC' => ['QC'],
    'PAG+QC+XML' => ['QC'],
    'CE+PAG+QC+XML' => ['QC'],
];

// Get all team members under this reporting manager to keep their jobs visible
$team_users = [];
$unique_team_members = [];
$stmt_team = $mysqli->prepare("SELECT employee_username, employee_name FROM employee_master WHERE (reporting_manager = ? OR reporting_manager = ?) AND status = 'Active' ORDER BY employee_name ASC");
if ($stmt_team) {
    $stmt_team->bind_param("ss", $user_employee_name, $logged_in_name);
    $stmt_team->execute();
    $res_team = $stmt_team->get_result();
    while ($row_team = $res_team->fetch_assoc()) {
        if (!empty($row_team['employee_username'])) {
            $team_users[] = "'" . $mysqli->real_escape_string($row_team['employee_username']) . "'";
            $unique_team_members[$row_team['employee_username']] = $row_team['employee_name'];
        }
        if (!empty($row_team['employee_name'])) {
            $team_users[] = "'" . $mysqli->real_escape_string($row_team['employee_name']) . "'";
        }
    }
    $stmt_team->close();
}

if (!empty($current_user)) {
    $team_users[] = "'" . $mysqli->real_escape_string($current_user) . "'";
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
    $team_list = implode(',', array_unique($team_users));
    $team_condition = "(j.assigned_to = ? 
        OR j.assigned_to IN ($team_list) 
        OR qc.assigned_to_qc IN ($team_list) 
        OR qc_crx.assigned_to_qc IN ($team_list) 
        OR qc.upload_by IN ($team_list) 
        OR qc_crx.upload_by IN ($team_list))";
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

    // Only include processes that have QC (plus Direct TS)
    if (strpos($pname, 'QC') !== false) {
        $allowed_process_ids = array_merge($allowed_process_ids, [2,4,5,6]); // Adjust these IDs based on your QC process IDs
        $dt_res = $mysqli->query("SELECT job_id FROM job_master WHERE job_name = 'Direct TS' LIMIT 1");
        if ($dt_res && ($dt_row = $dt_res->fetch_assoc())) {
            $allowed_process_ids[] = (int)$dt_row['job_id'];
        }
    }
}

// Remove duplicates and apply process filter
$allowed_process_ids = array_unique($allowed_process_ids);
if (!empty($allowed_process_ids)) {
    $clean_ids = array_map('intval', $allowed_process_ids);
    $where[] = "j.process_id IN (" . implode(',', $clean_ids) . ")";
}
// FIX: Show everything EXCEPT standalone 'CE'
$where[] = "jm.job_name != 'CE'";
// Only show in QC Report once TS/PAG is completed (for TS/PAG processes) or LE is completed (for LE processes), or already in QC
$where[] = "(
    (qc.status IS NOT NULL AND qc.status NOT IN ('Need to Assign', 'Pending', '')) 
    OR (qc.assigned_to_qc IS NOT NULL AND qc.assigned_to_qc != '')
    OR ((jm.job_name LIKE '%PAG%' OR jm.job_name LIKE '%TS%') AND (pag.status IN ('Completed', 'Done') OR pag.pag_status_col = 'Completed' OR pag.word_status = 'Completed'))
    OR (jm.job_name NOT LIKE '%PAG%' AND jm.job_name NOT LIKE '%TS%' AND (le.status IN ('Completed', 'Done', 'LE Done', 'LE-QC Done', 'LE & LE-QC Done')))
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

// Employee filter (QC Assign / CRX Assign / Uploaded By)
if ($filter_emp) {
    $where[] = "(qc.assigned_to_qc = ? OR qc.assigned_to_qc_fqa = ? OR qc_crx.assigned_to_qc = ? OR qc_crx.pag_crx_assigned_to = ? OR qc.upload_by = ? OR qc_crx.upload_by = ? OR j.assigned_to = ?)";
    $params[] = $filter_emp;
    $params[] = $filter_emp;
    $params[] = $filter_emp;
    $params[] = $filter_emp;
    $params[] = $filter_emp;
    $params[] = $filter_emp;
    $params[] = $filter_emp;
    $types .= "sssssss";
}

// Get unique clients for search dropdown
$clients_query = "SELECT DISTINCT client_name, team_client_name FROM client_master ORDER BY client_name ASC";
$clients_result = $mysqli->query($clients_query);

// Build WHERE SQL
$where_sql = !empty($where) ? "WHERE " . implode(" AND ", $where) : "";

// MODIFIED QUERY: Fetching all required fields to match QC Assign view
$sql = "SELECT 
    j.job_id, j.job_date, c.client_name, c.team_client_name, j.journal_issue, j.article,
    jm.job_name AS process, j.file_path as jfile_path, j.assigned_to, j.notes AS job_notes, j.due_date,
    j.assigned_ce, j.assigned_le, j.assigned_pag,
    
    qc.id AS qc_id, qc.status AS qc_status, qc.assigned_to_qc, qc.qc_start_time, qc.qc_end_time, qc.qc_date,
    qc.qc_fqa_status, qc.assigned_to_qc_fqa, qc.qc_fqa_start_time, qc.qc_fqa_end_time,
    qc.rtat, qc.atat, COALESCE(NULLIF(TRIM(qc_crx.path), ''), NULLIF(TRIM(qc.path), ''), NULLIF(TRIM(ju.file_path), '')) AS path, qc.priority, qc.dispatch_date as qc_dispatch_date, qc.upload_by as qc_upload_by,
    
    ce.status as ce_status, ce.ce_date as ce_moved_date, ce.done_by as ce_done_by, ce.assigned_to_content as ce_assigned_to,
    le.status as le_status, le.last_updated as le_moved_date, le.done_by as le_done_by, le.assigned_to_le as le_assigned_to, le.assigned_to_le_qc as le_qc_assigned_to,
    pag.status as pag_status, pag.created_at as pag_received_date, pag.done_by as pag_done_by, pag.assigned_to_pag as pag_assigned_to,
    pag.eq, pag.pages, pag.images, pag.tables_count, pag.table_status, pag.assigned_to_table, pag.assigned_to_table_fqa,
    
    qc_crx.id AS qc_crx_id, qc_crx.pag_crx_start_time, qc_crx.pag_crx_end_time, qc_crx.qc_crx_stage, qc_crx.pag_crx_stage, qc_crx.pag_crx_assigned_to, qc_crx.img_tab_stage, qc_crx.img_crx_stage, qc_crx.tab_crx_stage, qc_crx.upload_by as crx_upload_by, qc_crx.is_moved, qc_crx.assigned_to_qc as crx_assigned_to_qc, qc_crx.dispatch_date as crx_dispatch_date,
    j.dispatch_date as j_dispatch_date,
    
    ju.upload_date, ju.file_path 
FROM jobs j
JOIN client_master c ON j.client_id=c.client_id
JOIN job_master jm ON j.process_id=jm.job_id
LEFT JOIN qc ON qc.job_id=j.job_id
LEFT JOIN qc_crx ON qc_crx.job_id=j.job_id
LEFT JOIN ce ON ce.job_id=j.job_id
LEFT JOIN le ON le.job_id=j.job_id
LEFT JOIN pag ON pag.job_id=j.job_id
LEFT JOIN (
    SELECT job_id, upload_date, file_path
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

require_once __DIR__ . '/../stage_pause_helper.php';
$qc_pauses_report = loadStagePausesReport($mysqli, 'qc');
$qc_crx_pauses_report = loadStagePausesReport($mysqli, 'qc_crx');

// Fetch employee names for mapping
$emp_map = [];
$emp_res = $mysqli->query("SELECT employee_username, employee_name FROM employee_master");
if ($emp_res) {
    while ($e = $emp_res->fetch_assoc()) {
        $emp_map[$e['employee_username']] = $e['employee_name'];
    }
}


// Calculate final status counts for dashboard - now only based on QC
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
        $required_stages = $processStageMap[$normalized_process] ?? ['QC']; // Default to QC
        
        // Determine final status based on QC only
        $qc_status = $row['qc_status'] ?? 'Need to Assign';
        $final_status = $qc_status;
        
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
        
        /* Full Row Hover Effect */
        .table tbody tr:hover td,
        .table-sticky-assign tbody tr:hover td {
            background-color: #e9ecef !important;
            transition: background-color 0.1s ease;
        }
        
        .table tbody tr:hover td.sticky-assign-col,
        .table tbody tr:hover td.sticky-assign-cell,
        .table-sticky-assign tbody tr:hover td.sticky-assign-col,
        .table-sticky-assign tbody tr:hover td.sticky-assign-cell {
            background-color: #e9ecef !important;
        }

        .table tbody tr:hover td.bg-success small,
        .table-sticky-assign tbody tr:hover td.bg-success small,
        #jobTable tbody tr:hover td.bg-success small {
            color: #ffffff !important;
        }

        .table .badge,
        .table-sticky-assign .badge,
        #jobTable .badge {
            padding: 2px 6px !important;
            font-size: 0.72rem !important;
            border-radius: 4px !important;
            font-weight: 600 !important;
        }

/* Select2 Custom Style - Exactly matching CE / LE Report (26px height & 11px font) */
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
    if (empty($st)) $st = 'Pending';
    
    $is_done = (strcasecmp($st, 'Completed') === 0 || strcasecmp($st, 'Done') === 0 || strcasecmp($st, 'LE Done') === 0 || strcasecmp($st, 'LE-QC Done') === 0 || strcasecmp($st, 'LE & LE-QC Done') === 0 || strcasecmp($st, 'PAG_CRX_Compelete') === 0 || strcasecmp($st, 'FQA completed') === 0);
    if ($is_done) {
        $badge = '<span class="badge cell-st-completed" style="background-color: #198754 !important; color: white !important; padding: 2px 6px !important; border-radius: 4px !important; font-size: 0.72rem !important; font-weight: 600 !important;">Completed</span>';
    } elseif (strcasecmp($st, 'Need to Assign') === 0) {
        return '<span class="text-muted">—</span>';
    } elseif (strcasecmp($st, 'Pending') === 0) {
        $badge = '<span class="badge cell-st-pending" style="background-color: #ffc107 !important; color: #212529 !important; padding: 2px 6px !important; border-radius: 4px !important; font-size: 0.72rem !important; font-weight: 600 !important;">Pending</span>';
    } else {
        $label = (strcasecmp($st, 'In Progress') === 0 || strcasecmp($st, 'WIP') === 0) ? 'In Progress' : h($st);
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
        return $badge . '<br><small style="font-size: 0.72rem !important; font-weight: 600; display: block; margin-top: 2px !important; white-space: nowrap;">' . $display . '</small>';
    }
    return $badge;
}
?>
<?php require 'header.php';?>

<div class="container-fluid" style="padding-top: 0 !important; margin-top: 0 !important;">
    <div class="page-title-container" style="background-color: #6c757d !important; background: #6c757d !important; color: #ffffff !important; padding: 12px 20px !important; border-radius: 12px !important; margin-top: 0 !important; margin-bottom: 20px !important; display: flex !important; justify-content: space-between !important; align-items: center !important;">
        <h2 class="mb-0 text-white" style="color: #ffffff !important; font-size: 1.25rem !important; margin: 0 !important;">
            <i class="fas fa-check-double me-2" style="color: #ffffff !important;"></i>QC Report
        </h2>
        <button type="button" class="btn btn-success btn-sm fw-semibold" onclick="exportTableToExcel('jobTable', 'QC_Report')">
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
                    <div class="sys-kpi-sub">All QC jobs</div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="sys-kpi-card kpi-emerald">
                <div class="sys-kpi-icon"><i class="fas fa-check-circle"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">QC Completed</div>
                    <div class="sys-kpi-value"><?= $status_counts['Completed'] ?></div>
                    <div class="sys-kpi-sub">Finished jobs</div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="sys-kpi-card kpi-cyan">
                <div class="sys-kpi-icon"><i class="fas fa-spinner"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">QC In Progress</div>
                    <div class="sys-kpi-value"><?= $status_counts['In Progress'] ?></div>
                    <div class="sys-kpi-sub">Currently active</div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="sys-kpi-card kpi-amber">
                <div class="sys-kpi-icon"><i class="fas fa-hourglass-half"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">QC Need to Assign</div>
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
                        <option value="QC" <?=$filter_process==='QC'?'selected':''?>>QC</option>
                        <option value="PAG+QC" <?=$filter_process==='PAG+QC'?'selected':''?>>TS+QC</option>
                        <option value="CE+PAG+QC" <?=$filter_process==='CE+PAG+QC'?'selected':''?>>CE+TS+QC</option>
                        <option value="PAG+QC+XML" <?=$filter_process==='PAG+QC+XML'?'selected':''?>>TS+QC+XML</option>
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
                    <a href="jobmgmt_qc.php" class="btn btn-outline-secondary btn-sm text-nowrap">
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
                            <th>Journal</th>
                            <th class="col-article" style="width: 135px; min-width: 135px; max-width: 135px;">Articles</th>
                            <th class="compact-num-col">EQN</th>
                            <th class="num-col">Pages</th>
                            <th class="compact-num-col">Images</th>
                            <th>Tables</th>
                            <th>Process</th>
                            <th>CE Status</th>
                            <th>LE Status</th>
                            <th>TS Status</th>
                            <th>Priority</th>
                            <th>QC Assign</th>
                            <th class="time-col">QC Start</th>
                            <th class="time-col">QC End</th>
                            <th class="time-col" style="min-width: 78px !important;">Total Hrs</th>
                            <th class="date-col">Due Date</th>
                            <th>Path</th>
                            <th>Upload By</th>
                            <th>QC_CRX_Stage</th>
                            <th>PAG_CRX_Stage</th>
                            <th>IMG_CRX</th>
                            <th>TAB_CRX</th>
                            <th>Status</th>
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
                            <td><?= !empty($row['pag_received_date']) ? formatDateOnly(substr($row['pag_received_date'], 0, 10), 'd M') : '—' ?></td>
                            <td class="client-name-cell"><?= h(!empty($row['team_client_name']) ? $row['team_client_name'] : $row['client_name']) ?></td>
                            <td><?= h($row['journal_issue']) ?></td>
                            <td class="col-article" style="width: 135px; min-width: 135px; max-width: 135px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="<?= h($row['article'] ?? '') ?>"><?= h($row['article']) ?></td>
                            <td><?= h($row['eq'] ?? '0') ?></td>
                            <td><?= h($row['pages'] ?? '0') ?></td>
                            <td><?= h($row['images'] ?? '0') ?></td>
                            <?php 
                                $tbl_cnt = !empty($row['tables_count']) ? $row['tables_count'] : '0';
                                $tbl_emp = trim((string)($row['assigned_to_table'] ?? ''));
                                $tbl_stat = ($tbl_emp === '') ? 'Need to Assign' : (!empty($row['table_status']) ? $row['table_status'] : ($tbl_cnt > 0 ? 'Completed' : 'Pending'));
                                $tbl_done = ($tbl_emp !== '') && in_array($tbl_stat, ['Completed', 'Done']);
                                $tbl_disp = ($tbl_emp === '') ? 'Need to Assign' : ($tbl_done ? 'Completed' : $tbl_stat);
                            ?>
                            <td><?= getStatusBadge($tbl_disp, $tbl_emp, $emp_map, $row['pag_received_date'] ?? ($row['upload_date'] ?? '')) ?></td>
                            <td><span class="badge bg-secondary" style="background-color: #6c757d !important; color: #ffffff !important; padding: 2px 6px !important; border-radius: 4px !important; font-size: 0.72rem !important; font-weight: 600 !important;"><?= h($row['process']) ?></span></td>
                            <!-- CE Status (Green when Completed + Completed By Who) -->
                            <?php 
                                $ce_emp = trim((string)(!empty($row['ce_assigned_to']) ? $row['ce_assigned_to'] : (!empty($row['assigned_ce']) ? $row['assigned_ce'] : ($row['ce_done_by'] ?? ''))));
                                $ce_done = ($ce_emp !== '') && in_array($row['ce_status'] ?? '', ['Completed', 'Done']);
                                $ce_disp = ($ce_emp === '') ? 'Need to Assign' : ($ce_done ? 'Completed' : ($row['ce_status'] ?? 'Pending'));
                            ?>
                            <td><?= getStatusBadge($ce_disp, $ce_emp, $emp_map, $row['ce_moved_date'] ?? '') ?></td>

                            <!-- LE Status (Green when Completed + Completed By Who) -->
                            <?php 
                                $proc_clean_le = strtoupper(str_replace(' ', '', $row['process'] ?? ''));
                                $skip_le = in_array($proc_clean_le, ['DIRECTTS', 'TS', 'PAG', 'TS+XML', 'PAG+XML'], true);
                                $le_done = !$skip_le && in_array($row['le_status'] ?? '', ['Completed', 'Done', 'LE Done', 'LE-QC Done', 'LE & LE-QC Done']);
                                $le_disp = $le_done ? 'Completed' : ($row['le_status'] ?? 'Pending');
                                $le_emp = $skip_le ? '' : (!empty($row['le_qc_assigned_to']) ? $row['le_qc_assigned_to'] : (!empty($row['le_assigned_to']) ? $row['le_assigned_to'] : (!empty($row['assigned_le']) ? $row['assigned_le'] : ($row['le_done_by'] ?? ''))));
                            ?>
                            <td><?= $skip_le ? '<span class="text-muted">—</span>' : getStatusBadge($le_disp, $le_emp, $emp_map, $row['le_moved_date'] ?? '') ?></td>

                            <!-- PAG Status (Green when Completed + Completed By Who) -->
                            <?php 
                                $pag_emp = trim((string)(!empty($row['pag_assigned_to']) ? $row['pag_assigned_to'] : (!empty($row['pag_crx_assigned_to']) ? $row['pag_crx_assigned_to'] : (!empty($row['assigned_pag']) ? $row['assigned_pag'] : ($row['pag_done_by'] ?? '')))));
                                $pag_is_crx_done = in_array($row['pag_crx_stage'] ?? '', ['PAG_CRX_Compelete', 'Completed', 'Done']);
                                $pag_done = ($pag_emp !== '') && (in_array($row['pag_status'] ?? '', ['Completed', 'Done']) || $pag_is_crx_done);
                                
                                $pag_display_status = ($pag_emp === '') ? 'Need to Assign' : ($pag_done ? 'Completed' : ($row['pag_status'] ?? 'Need to Assign'));
                                if ($pag_display_status === 'Pending' || empty($pag_display_status)) {
                                    $pag_display_status = 'Need to Assign';
                                }
                            ?>
                            <td><?= getStatusBadge($pag_display_status, $pag_emp, $emp_map, $row['pag_received_date'] ?? ($row['upload_date'] ?? '')) ?></td>
                            <!-- Priority -->
                            <td>
                                <?php if(!empty($row['priority'])): ?>
                                    <span class="badge <?= ($row['priority'] === 'Urgent') ? 'bg-danger' : 'bg-warning text-dark' ?>" style="<?= ($row['priority'] === 'Urgent') ? 'background-color: #dc3545 !important; color: #ffffff !important;' : 'background-color: #ffc107 !important; color: #212529 !important;' ?> padding: 2px 6px !important; border-radius: 4px !important; font-size: 0.72rem !important; font-weight: 600 !important;">
                                        <?= h($row['priority']) ?>
                                    </span>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>
                            <!-- QC Process & Times -->
                            <?php $qc_comp_dt = !empty($row['qc_date']) ? $row['qc_date'] : (!empty($row['qc_dispatch_date']) ? $row['qc_dispatch_date'] : ($row['crx_dispatch_date'] ?? ($row['upload_date'] ?? ''))); ?>
                            <td>
                                <?= getStatusBadge($row['qc_status'] ?? 'Need to Assign', $row['assigned_to_qc'] ?? '', $emp_map, $qc_comp_dt) ?>
                                <?php
                                    $qc_fqa_emp = trim((string)($row['assigned_to_qc_fqa'] ?? ''));
                                    $qc_fqa_stat = trim((string)($row['qc_fqa_status'] ?? ''));
                                    if ($qc_fqa_emp !== '') {
                                        $qcf_is_done = in_array($qc_fqa_stat, ['FQA completed', 'FQA Completed', 'Completed', 'Done']);
                                        $qcf_badge_stat = $qcf_is_done ? 'Completed' : 'In Progress';
                                        echo '<div class="mt-1"><small class="fw-bold d-block" style="font-size:0.65rem;color:#ffffff;">QC_FQA</small>' . getStatusBadge($qcf_badge_stat, $qc_fqa_emp, $emp_map, $qc_comp_dt) . '</div>';
                                    }
                                ?>
                            </td>
                            <td><?= !empty($row['qc_start_time']) ? date('H:i', strtotime($row['qc_start_time'])) : '—' ?></td>
                            <td><?= !empty($row['qc_end_time']) ? date('H:i', strtotime($row['qc_end_time'])) : '—' ?></td>
                            <?php
                                $row_qc_id = (int)($row['qc_id'] ?? 0);
                                $row_crx_id = (int)($row['qc_crx_id'] ?? 0);
                                $row_qc_pauses = [
                                    $row_qc_id => [
                                        'qc'      => $qc_pauses_report[$row_qc_id]['qc'] ?? null,
                                        'qc_fqa'  => $qc_pauses_report[$row_qc_id]['qc_fqa'] ?? null,
                                        'pag_crx' => $qc_crx_pauses_report[$row_crx_id]['pag_crx'] ?? null,
                                    ],
                                ];
                                echo renderTotalHrsCell($row_qc_pauses, $row_qc_id, [
                                    'qc'      => ['QC',      $row['qc_start_time'] ?? '',      $row['qc_end_time'] ?? ''],
                                    'qc_fqa'  => ['QC FQA',  $row['qc_fqa_start_time'] ?? '',  $row['qc_fqa_end_time'] ?? ''],
                                    'pag_crx' => ['PAG CRX', $row['pag_crx_start_time'] ?? '', $row['pag_crx_end_time'] ?? ''],
                                ]);
                            ?>
                            
                            <td><?= formatDateOnly($row['due_date'], 'd M') ?></td>
                            
                            <!-- Path -->
                            <td>
                                <?php if(!empty($row['path'])): ?>
                                    <span class="badge <?= (strtoupper($row['path']) === 'CRX') ? 'bg-warning text-dark' : 'bg-success text-white' ?>" style="padding: 2px 6px !important; font-size: 0.72rem !important; border-radius: 4px !important;">
                                        <?= h($row['path']) ?>
                                    </span>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>

                            <!-- Upload By -->
                            <?php 
                                // QC Completed = QC row. CRX columns must show dash.
                                // Only show CRX data when QC is NOT Completed AND QC_CRX stage IS Moved.
                                $qc_completed = in_array(($row['qc_status'] ?? ''), ['Completed', 'Done']);
                                $is_crx_moved = (!empty($row['is_moved']) && $row['is_moved'] == 1) || (($row['qc_crx_stage'] ?? '') === 'Moved');
                                $up_by = !empty($row['crx_upload_by']) ? $row['crx_upload_by'] : ($row['qc_upload_by'] ?? '');
                            ?>
                            <td>
                                <?php echo !empty($up_by) ? h($emp_map[$up_by] ?? $up_by) : '—'; ?>
                            </td>
                            
                            <!-- QC_CRX_Stage Column (Display stage text only, like IMG_TAB_Stage) -->
                            <td>
                                <?php 
                                    $qc_stage_val = ($row['qc_crx_stage'] === 'Moved') ? '' : ($row['qc_crx_stage'] ?? '');
                                    if (!empty($qc_stage_val)) {
                                        echo h($qc_stage_val);
                                    } else {
                                        echo '—';
                                    }
                                ?>
                            </td>
<!-- PAG_CRX_Stage Column (Stage + Member only, NO TIME - ONLY FOR QC_CRX JOBS) -->
                            <td>
                                <?php if (!empty($row['pag_crx_stage'])): ?>
                                    <div class="fw-semibold"><?= h($row['pag_crx_stage']) ?></div>
                                    <?php if (!empty($row['pag_crx_assigned_to'])): 
                                        $tm_name = $emp_map[$row['pag_crx_assigned_to']] ?? '';
                                        $tm_display = $tm_name ? h($tm_name) . " (" . h($row['pag_crx_assigned_to']) . ")" : h($row['pag_crx_assigned_to']);
                                    ?>
                                        <div class="mt-1" style="font-size: 0.72rem !important; color: #198754 !important; font-weight: 600; white-space: nowrap;">
                                            <?= $tm_display ?>
                                        </div>
                                    <?php endif; ?>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>

                            <!-- IMG_CRX & TAB_CRX Columns -->
                            <?php
                                $img_crx_rep = trim($row['img_crx_stage'] ?? '');
                                if ($img_crx_rep === '' && in_array($row['img_tab_stage'] ?? '', ['IMG_CRX', 'IMG_COMPLETE'], true)) {
                                    $img_crx_rep = $row['img_tab_stage'];
                                }
                                $tab_crx_rep = trim($row['tab_crx_stage'] ?? '');
                                if ($tab_crx_rep === '' && in_array($row['img_tab_stage'] ?? '', ['TAB_CRX', 'TAB_COMPLETE'], true)) {
                                    $tab_crx_rep = $row['img_tab_stage'];
                                }
                            ?>
                            <td><?= !empty($img_crx_rep) ? h($img_crx_rep) : '—' ?></td>
                            <td><?= !empty($tab_crx_rep) ? h($tab_crx_rep) : '—' ?></td>

                            <!-- Status Column (Moved badge) -->
                            <td class="text-center">
                                <?php if ($is_crx_moved): ?>
                                    <span class="badge bg-success text-white px-2 py-1" style="padding: 2px 6px !important; font-size: 0.72rem !important; border-radius: 4px !important;"><i class="fas fa-paper-plane me-1"></i> Moved</span>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>

                            <!-- H & TAT Columns -->
                            <?php
                                $qc_rec_id = (int)($row['job_id'] ?? 0);
                                $h_days = (int)($h_days_map[$qc_rec_id] ?? 0);
                                $qc_done = in_array($row['qc_status'] ?? '', ['Completed', 'Done']);
                                $end_d = $qc_done ? (($row['dispatch_date'] ?? null) ?: ($row['qc_date'] ?? null) ?: ($row['last_updated'] ?? null) ?: date('Y-m-d')) : null;
                                $raw_tat = (int)getWorkingDaysWithoutSunday($row['job_date'] ?? '', $end_d);
                                $tat = max(0, $raw_tat - $h_days);
                                $bg = $qc_done ? 'bg-success' : ($tat > 5 ? 'bg-danger' : 'bg-warning text-dark');
                            ?>
                            <td>
                                <?php if (in_array(strtoupper(trim((string)($current_user ?? ''))), ['TPS032', 'TPS005', 'TPS033'], true)): ?>
                                    <input type="number" min="0" step="1"
                                           class="form-control form-control-sm text-center"
                                           style="width: 52px; margin: 0 auto; padding: 2px 4px; font-size: 0.75rem;"
                                           value="<?= $h_days ?>"
                                           data-record-id="<?= $qc_rec_id ?>"
                                           data-raw-tat="<?= $raw_tat ?>"
                                           data-done="<?= $qc_done ? '1' : '0' ?>"
                                           onchange="updateHDays(this)">
                                <?php else: ?>
                                    <span class="fw-semibold text-muted" style="font-size: 0.75rem;"><?= (int)$h_days ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span id="tat_badge_<?= $qc_rec_id ?>" class="badge <?= $bg ?>" style="padding: 2px 6px !important; font-size: 0.72rem !important; border-radius: 4px !important;"><?= $tat ?> <?= ($tat == 1) ? 'Day' : 'Days' ?></span>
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
                        <tr><td colspan="25" class="text-center">No jobs found assigned to you.</td></tr>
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