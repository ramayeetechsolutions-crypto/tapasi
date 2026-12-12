<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
ini_set('display_errors', 1);
error_reporting(E_ALL);

require 'db.php';

// Auto-create table if not already created
$mysqli->query("CREATE TABLE IF NOT EXISTS `ap_assign` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `job_id` INT(11) DEFAULT NULL,
  `date` DATE DEFAULT NULL,
  `client` VARCHAR(150) DEFAULT NULL,
  `mail_subject` VARCHAR(255) DEFAULT NULL,
  `process` VARCHAR(100) DEFAULT NULL,
  `articles` VARCHAR(50) DEFAULT NULL,
  `process_member` VARCHAR(100) DEFAULT NULL,
  `process_status` VARCHAR(50) DEFAULT 'Need to Assign',
  `process_start_time` TIME DEFAULT NULL,
  `process_end_time` TIME DEFAULT NULL,
  `supplements` VARCHAR(100) DEFAULT NULL,
  `supplements_member` VARCHAR(100) DEFAULT NULL,
  `supplements_status` VARCHAR(50) DEFAULT 'Need to Assign',
  `supplements_start_time` TIME DEFAULT NULL,
  `supplements_end_time` TIME DEFAULT NULL,
  `note` TEXT DEFAULT NULL,
  `path` VARCHAR(500) DEFAULT NULL,
  `status` VARCHAR(50) DEFAULT 'In Process',
  `remarks` VARCHAR(100) DEFAULT NULL,
  `start_time` TIME DEFAULT NULL,
  `end_time` TIME DEFAULT NULL,
  `total_hrs` VARCHAR(50) DEFAULT NULL,
  `dispatch_date` DATE DEFAULT NULL,
  `tat` VARCHAR(50) DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `last_updated` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

$check_ap_job = $mysqli->query("SHOW COLUMNS FROM ap_assign LIKE 'job_id'");
if ($check_ap_job && $check_ap_job->num_rows == 0) {
    $mysqli->query("ALTER TABLE ap_assign ADD COLUMN job_id INT(11) NULL DEFAULT NULL AFTER id");
}

$suppl2_cols = [
    'supplements_member_2'     => "VARCHAR(100) DEFAULT NULL AFTER supplements_end_time",
    'supplements_status_2'     => "VARCHAR(50) DEFAULT 'Need to Assign' AFTER supplements_member_2",
    'supplements_start_time_2' => "TIME DEFAULT NULL AFTER supplements_status_2",
    'supplements_end_time_2'   => "TIME DEFAULT NULL AFTER supplements_start_time_2",
];
foreach ($suppl2_cols as $col_name => $col_def) {
    $chk_col = $mysqli->query("SHOW COLUMNS FROM ap_assign LIKE '$col_name'");
    if ($chk_col && $chk_col->num_rows == 0) {
        $mysqli->query("ALTER TABLE ap_assign ADD COLUMN `$col_name` $col_def");
    }
}

function h($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES);
}

// Calculate TAT helper (date-only for exact calendar days)
function calculateTAT($received_date, $dispatch_date) {
    if (empty($received_date) || $received_date === '0000-00-00') return '';
    try {
        $start = new DateTime(date('Y-m-d', strtotime($received_date)));
        if (!empty($dispatch_date) && $dispatch_date !== '0000-00-00') {
            $end = new DateTime(date('Y-m-d', strtotime($dispatch_date)));
        } else {
            $end = new DateTime(date('Y-m-d'));
        }
        $diff = $start->diff($end);
        $days = (int)$diff->format('%r%a');
        return (string)$days;
    } catch (Exception $e) {
        return '';
    }
}

// Calculate Total Hours helper
function calculateTotalHrs($start_time, $end_time) {
    if (empty($start_time) || empty($end_time)) return '';
    $t1 = strtotime("1970-01-01 $start_time");
    $t2 = strtotime("1970-01-01 $end_time");
    if ($t1 === false || $t2 === false) return '';
    if ($t2 < $t1) {
        $t2 += 86400; // Next day
    }
    $diff = $t2 - $t1;
    $hrs = floor($diff / 3600);
    $mins = floor(($diff % 3600) / 60);
    return sprintf("%02d:%02d", $hrs, $mins);
}

// Hardcoded Lists from Excel
$PROCESS_OPTIONS = [
    'Heavy Corrections',
    'Minor Corrections',
    'AOP Corrections',
    'AOP Date Update',
    'InDesign Package',
    'Bleed Mark Application',
    'TOC Preparation',
    'Combined PDF Creation',
    'Combined Corrections',
    'DOI Processing'
];

$SUPPLEMENTS_OPTIONS = [
    'FM',
    'IMG',
    'Cover',
    'Logo',
    'TBL',
    'REF'
];

$STATUS_OPTIONS = [
    'Need to Assign',
    'In Process',
    'Completed',
    'Hold'
];

$REMARKS_OPTIONS = [
    'Hold',
    'Query',
    'Query Sent',
    'Query Received',
    'Urgent',
    'Send Today',
    'Client priority',
    'Before 11 AM',
    'Before 1 PM',
    'Before 5 PM'
];

// Fetch active team client names from client_master
$clients_list = [];
$c_res = $mysqli->query("SELECT DISTINCT team_client_name, client_name FROM client_master WHERE status = 'Active' ORDER BY team_client_name");
if ($c_res) {
    while ($c = $c_res->fetch_assoc()) {
        $c_name = !empty(trim($c['team_client_name'] ?? '')) ? trim($c['team_client_name']) : trim($c['client_name'] ?? '');
        if (!empty($c_name) && !in_array($c_name, $clients_list)) {
            $clients_list[] = $c_name;
        }
    }
}

// Fetch mail subjects from mail_subject_master & CE jobs
$mail_subjects_list = [];
$m_res = $mysqli->query("SELECT mail_subject FROM mail_subject_master WHERE status = 'Active' ORDER BY mail_subject");
if ($m_res) {
    while ($m = $m_res->fetch_assoc()) {
        $ms = trim($m['mail_subject']);
        if (!empty($ms) && !in_array($ms, $mail_subjects_list)) {
            $mail_subjects_list[] = $ms;
        }
    }
}
$j_res = $mysqli->query("SELECT DISTINCT mail_subject FROM jobs WHERE mail_subject IS NOT NULL AND mail_subject != '' ORDER BY mail_subject");
if ($j_res) {
    while ($j = $j_res->fetch_assoc()) {
        $ms = trim($j['mail_subject']);
        if (!empty($ms) && !in_array($ms, $mail_subjects_list)) {
            $mail_subjects_list[] = $ms;
        }
    }
}
sort($mail_subjects_list);

// Fetch distinct clients & mail subjects currently present in AP Assign (for filter dropdowns)
$filter_clients = [];
$fc_res = $mysqli->query("SELECT DISTINCT client FROM ap_assign WHERE (status != 'Completed' OR status IS NULL) AND client IS NOT NULL AND client != '' ORDER BY client ASC");
if ($fc_res) {
    while ($fc = $fc_res->fetch_assoc()) {
        $db_c = trim($fc['client']);
        if ($db_c === '') continue;
        $disp_c = $db_c;
        $q_cm = $mysqli->query("SELECT team_client_name, client_name FROM client_master WHERE client_name = '" . $mysqli->real_escape_string($db_c) . "' LIMIT 1");
        if ($q_cm && $q_cm->num_rows > 0) {
            $cm_row = $q_cm->fetch_assoc();
            $disp_c = !empty(trim($cm_row['team_client_name'] ?? '')) ? trim($cm_row['team_client_name']) : trim($cm_row['client_name']);
        }
        if ($disp_c !== '' && !in_array($disp_c, $filter_clients)) {
            $filter_clients[] = $disp_c;
        }
    }
    sort($filter_clients);
}

$filter_mail_subjects = [];
$fm_res = $mysqli->query("SELECT DISTINCT mail_subject FROM ap_assign WHERE (status != 'Completed' OR status IS NULL) AND mail_subject IS NOT NULL AND mail_subject != '' ORDER BY mail_subject ASC");
if ($fm_res) {
    while ($fm = $fm_res->fetch_assoc()) {
        $val = trim($fm['mail_subject']);
        if ($val !== '' && !in_array($val, $filter_mail_subjects)) {
            $filter_mail_subjects[] = $val;
        }
    }
}

// User Info & Team Members
$current_user_id = $_SESSION['uid'] ?? 0;
$reporting_manager = '';
$current_user_name = '';
$is_uq_team = false;
if ($current_user_id) {
    $stmt = $mysqli->prepare("SELECT em.employee_name, em.reporting_manager, tm.team_name FROM employee_master em LEFT JOIN team_master tm ON em.team_id = tm.team_id WHERE em.employee_id = ?");
    if ($stmt) {
        $stmt->bind_param("i", $current_user_id);
        $stmt->execute();
        $stmt->bind_result($current_user_name, $reporting_manager, $current_team_name);
        if ($stmt->fetch()) {
            $is_uq_team = (strtoupper(trim((string)$current_team_name)) === 'UQ');
        }
        $stmt->close();
    }
}

$effective_manager = !empty($reporting_manager) ? $reporting_manager : $current_user_name;

$tms = [];
if ($is_uq_team) {
    $res = $mysqli->query("SELECT em.employee_id, em.employee_username, em.employee_name 
                           FROM employee_master em 
                           WHERE em.status = 'Active' 
                             AND em.employee_username IN ('TPS026', 'TPS047', 'TPS063', 'TPSC50') 
                           ORDER BY em.employee_name");
    if ($res) {
        while ($tm = $res->fetch_assoc()) {
            $tms[] = $tm;
        }
    }
} else {
    if ($effective_manager) {
        $tm_query = "SELECT em.employee_id, em.employee_username, em.employee_name 
                     FROM employee_master em 
                     JOIN user_role_master ur ON em.user_role_id = ur.role_id
                     WHERE (em.reporting_manager = ? OR em.reporting_manager = ?) 
                     AND em.status = 'Active' 
                     ORDER BY em.employee_name";
        $stmt = $mysqli->prepare($tm_query);
        if ($stmt) {
            $stmt->bind_param("ss", $effective_manager, $current_user_name);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($tm = $res->fetch_assoc()) {
                $tms[] = $tm;
            }
            $stmt->close();
        }
    }

    if (empty($tms)) {
        $res = $mysqli->query("SELECT employee_id, employee_username, employee_name FROM employee_master WHERE status = 'Active' ORDER BY employee_name");
        if ($res) {
            while ($tm = $res->fetch_assoc()) {
                $tms[] = $tm;
            }
        }
    }
}

// AJAX: Update Status (Process or Supplements Member)
if (isset($_POST['ajax']) && $_POST['ajax'] === 'update_status') {
    header('Content-Type: application/json');
    $id = (int)($_POST['id'] ?? 0);
    $stage = $_POST['stage'] ?? ''; // 'process', 'supplements', or 'supplements_2'
    $status = trim($_POST['status'] ?? '');

    if ($stage === 'process') {
        $col_status = 'process_status';
        $col_start  = 'process_start_time';
        $col_end    = 'process_end_time';
    } elseif ($stage === 'supplements_2') {
        $col_status = 'supplements_status_2';
        $col_start  = 'supplements_start_time_2';
        $col_end    = 'supplements_end_time_2';
    } else {
        $col_status = 'supplements_status';
        $col_start  = 'supplements_start_time';
        $col_end    = 'supplements_end_time';
    }

    // Mandatory check for Completed
    if ($status === 'Completed') {
        $chk = $mysqli->query("SELECT $col_start, $col_end FROM ap_assign WHERE id = $id")->fetch_assoc();
        if (empty($chk[$col_start]) || empty($chk[$col_end])) {
            echo json_encode(['success' => false, 'message' => "Please fill both Start Time and End Time before marking as Completed."]);
            exit;
        }
    }

    $stmt = $mysqli->prepare("UPDATE ap_assign SET $col_status = ?, last_updated = NOW() WHERE id = ?");
    $stmt->bind_param("si", $status, $id);
    if ($stmt->execute()) {
        if ($field === 'remarks' && in_array(strtolower($value), ['query', 'query sent', 'query received'], true)) {
            require_once __DIR__ . '/../query_sync_helper.php';
            $q_ap = $mysqli->query("SELECT date, client, mail_subject, articles FROM ap_assign WHERE id = $id")->fetch_assoc();
            syncUqRemarkToQueries(
                $mysqli,
                'ap:' . $id,
                $value,
                (string)($q_ap['date'] ?? ''),
                (string)($q_ap['client'] ?? ''),
                (string)($q_ap['mail_subject'] ?? ''),
                (string)($q_ap['articles'] ?? '')
            );
        }
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => $stmt->error]);
    }
    exit;
}

// AJAX: Inline Edit
if (isset($_POST['ajax']) && $_POST['ajax'] === 'inline_edit') {
    header('Content-Type: application/json');
    $id = (int)($_POST['id'] ?? 0);
    $field = $_POST['field'] ?? '';
    $value = trim($_POST['value'] ?? '');

    $allowed = [
        'date', 'client', 'mail_subject', 'process', 'articles',
        'process_start_time', 'process_end_time',
        'supplements', 'supplements_start_time', 'supplements_end_time',
        'supplements_start_time_2', 'supplements_end_time_2',
        'note', 'path', 'status', 'remarks',
        'start_time', 'end_time', 'total_hrs', 'dispatch_date', 'tat'
    ];

    if (!in_array($field, $allowed)) {
        echo json_encode(['success' => false, 'message' => 'Field not allowed']);
        exit;
    }

    // Auto recalculate TAT if date or dispatch_date changed
    if ($field === 'date' || $field === 'dispatch_date') {
        $cur = $mysqli->query("SELECT date, dispatch_date FROM ap_assign WHERE id = $id")->fetch_assoc();
        $r_date = ($field === 'date') ? $value : ($cur['date'] ?? '');
        $d_date = ($field === 'dispatch_date') ? $value : ($cur['dispatch_date'] ?? '');
        $new_tat = calculateTAT($r_date, $d_date);

        $stmt = $mysqli->prepare("UPDATE ap_assign SET `$field` = ?, tat = ?, last_updated = NOW() WHERE id = ?");
        $stmt->bind_param("ssi", $value, $new_tat, $id);
        $success = $stmt->execute();
        echo json_encode(['success' => $success, 'tat' => $new_tat]);
        exit;
    }

    // Auto recalculate Total Hrs if start_time or end_time changed
    if ($field === 'start_time' || $field === 'end_time') {
        $cur = $mysqli->query("SELECT start_time, end_time FROM ap_assign WHERE id = $id")->fetch_assoc();
        $st = ($field === 'start_time') ? $value : ($cur['start_time'] ?? '');
        $et = ($field === 'end_time') ? $value : ($cur['end_time'] ?? '');
        $new_hrs = calculateTotalHrs($st, $et);

        $stmt = $mysqli->prepare("UPDATE ap_assign SET `$field` = ?, total_hrs = ?, last_updated = NOW() WHERE id = ?");
        $stmt->bind_param("ssi", $value, $new_hrs, $id);
        $success = $stmt->execute();
        echo json_encode(['success' => $success, 'total_hrs' => $new_hrs]);
        exit;
    }

    $stmt = $mysqli->prepare("UPDATE ap_assign SET `$field` = ?, last_updated = NOW() WHERE id = ?");
    $stmt->bind_param("si", $value, $id);
    if ($stmt->execute()) {
        if ($field === 'remarks' && in_array(strtolower($value), ['query', 'query sent', 'query received'], true)) {
            require_once __DIR__ . '/../query_sync_helper.php';
            $q_ap = $mysqli->query("SELECT date, client, mail_subject, articles FROM ap_assign WHERE id = $id")->fetch_assoc();
            syncUqRemarkToQueries(
                $mysqli,
                'ap:' . $id,
                $value,
                (string)($q_ap['date'] ?? ''),
                (string)($q_ap['client'] ?? ''),
                (string)($q_ap['mail_subject'] ?? ''),
                (string)($q_ap['articles'] ?? '')
            );
        }
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => $stmt->error]);
    }
    exit;
}

// AJAX: Quick Assign TM
if (isset($_POST['ajax']) && $_POST['ajax'] === 'quick_assign') {
    header('Content-Type: application/json');
    $id = (int)($_POST['id'] ?? 0);
    $type = $_POST['type'] ?? ''; // 'process', 'supplements', or 'supplements_2'
    $assigned_to = trim($_POST['assigned_to'] ?? '');

    if ($type === 'process') {
        $col_member = 'process_member';
        $col_status = 'process_status';
    } elseif ($type === 'supplements_2') {
        $col_member = 'supplements_member_2';
        $col_status = 'supplements_status_2';
    } else {
        $col_member = 'supplements_member';
        $col_status = 'supplements_status';
    }

    // Auto promote to 'In Progress' if status was 'Need to Assign'
    $query = "UPDATE ap_assign SET 
              `$col_member` = ?, 
              `$col_status` = CASE WHEN `$col_status` = 'Need to Assign' THEN 'In Progress' ELSE `$col_status` END,
              last_updated = NOW() 
              WHERE id = ?";
    $stmt = $mysqli->prepare($query);
    $stmt->bind_param("si", $assigned_to, $id);
    if ($stmt->execute()) {
        if ($field === 'remarks' && in_array(strtolower($value), ['query', 'query sent', 'query received'], true)) {
            require_once __DIR__ . '/../query_sync_helper.php';
            $q_ap = $mysqli->query("SELECT date, client, mail_subject, articles FROM ap_assign WHERE id = $id")->fetch_assoc();
            syncUqRemarkToQueries(
                $mysqli,
                'ap:' . $id,
                $value,
                (string)($q_ap['date'] ?? ''),
                (string)($q_ap['client'] ?? ''),
                (string)($q_ap['mail_subject'] ?? ''),
                (string)($q_ap['articles'] ?? '')
            );
        }
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => $stmt->error]);
    }
    exit;
}

// Handle Form POST: Add Job
if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_job') {
    $date          = !empty($_POST['date']) ? $_POST['date'] : date('Y-m-d');
    $client        = trim($_POST['client'] ?? '');
    $mail_subject  = trim($_POST['mail_subject'] ?? '');
    $process       = trim($_POST['process'] ?? '');
    $articles      = trim($_POST['articles'] ?? '');
    $supplements   = trim($_POST['supplements'] ?? '');
    $dispatch_date = !empty($_POST['dispatch_date']) ? $_POST['dispatch_date'] : null;
    $note          = trim($_POST['note'] ?? '');
    $path          = trim($_POST['path'] ?? '');
    $remarks       = trim($_POST['remarks'] ?? '');

    $tat = calculateTAT($date, $dispatch_date);

    $stmt = $mysqli->prepare("INSERT INTO ap_assign 
        (`date`, `client`, `mail_subject`, `process`, `articles`, `supplements`, `note`, `path`, `remarks`, `dispatch_date`, `tat`, `status`, `process_status`, `supplements_status`) 
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'In Process', 'Need to Assign', 'Need to Assign')");
    $stmt->bind_param("sssssssssss", $date, $client, $mail_subject, $process, $articles, $supplements, $note, $path, $remarks, $dispatch_date, $tat);
    $stmt->execute();
    $stmt->close();

    header("Location: ap_assign.php");
    exit;
}

// Filtering & Searching
$search              = trim($_GET['search'] ?? '');
$client_filter       = trim($_GET['client_filter'] ?? '');
$mail_subject_filter = trim($_GET['mail_subject_filter'] ?? '');
$status_filter       = trim($_GET['status'] ?? '');
$process_filter      = trim($_GET['process'] ?? '');
$process_tm          = trim($_GET['process_tm'] ?? '');
$supplements_tm      = trim($_GET['supplements_tm'] ?? '');
$sort                = trim($_GET['sort'] ?? 'id');

// Hide completed rows from assign page
$where = ["(status != 'Completed' OR status IS NULL)"];
$params = [];
$types = '';

if ($search !== '') {
    $where[] = "(client LIKE ? OR mail_subject LIKE ? OR process LIKE ? OR note LIKE ? OR path LIKE ? OR remarks LIKE ?)";
    $st = "%$search%";
    $params[] = $st; $params[] = $st; $params[] = $st; $params[] = $st; $params[] = $st; $params[] = $st;
    $types .= 'ssssss';
}

if ($client_filter !== '') {
    $where[] = "(client = ? OR client IN (SELECT client_name FROM client_master WHERE team_client_name = ?))";
    $params[] = $client_filter;
    $params[] = $client_filter;
    $types .= 'ss';
}

if ($mail_subject_filter !== '') {
    $where[] = "mail_subject = ?";
    $params[] = $mail_subject_filter;
    $types .= 's';
}

if (!empty($status_filter)) {
    $where[] = "(status = ? OR process_status = ? OR supplements_status = ?)";
    $params[] = $status_filter; $params[] = $status_filter; $params[] = $status_filter;
    $types .= 'sss';
}

if (!empty($process_filter)) {
    $where[] = "process = ?";
    $params[] = $process_filter;
    $types .= 's';
}

if (!empty($process_tm)) {
    $where[] = "process_member = ?";
    $params[] = $process_tm;
    $types .= 's';
}

if (!empty($supplements_tm)) {
    $where[] = "supplements_member = ?";
    $params[] = $supplements_tm;
    $types .= 's';
}

$where_sql = implode(' AND ', $where);

$allowed_sorts = [
    'id'            => 'id DESC',
    'date'          => 'date DESC',
    'dispatch_date' => 'dispatch_date DESC',
    'client'        => 'client ASC'
];
$order_sql = "ORDER BY " . ($allowed_sorts[$sort] ?? 'id DESC');

$stmt_list = $mysqli->prepare("SELECT *, (SELECT word_count FROM jobs WHERE jobs.job_id = ap_assign.job_id) as article_count FROM ap_assign WHERE $where_sql $order_sql");
if (!empty($params)) {
    $stmt_list->bind_param($types, ...$params);
}
$stmt_list->execute();

// Use dedicated $ap_result so header.php will NOT overwrite it!
$ap_result = $stmt_list->get_result();

// Stats calculation (exact same 5-card pattern as WK TS Assign)
$stats = $mysqli->query("SELECT 
    COUNT(*) as total,
    SUM(CASE WHEN process_status = 'Need to Assign' OR supplements_status = 'Need to Assign' THEN 1 ELSE 0 END) as need_assign,
    SUM(CASE WHEN process_status = 'In Progress' OR supplements_status = 'In Progress' OR status = 'In Process' THEN 1 ELSE 0 END) as in_progress,
    SUM(CASE WHEN process_member IS NOT NULL AND process_member != '' THEN 1 ELSE 0 END) as process_assigned,
    SUM(CASE WHEN supplements_member IS NOT NULL AND supplements_member != '' THEN 1 ELSE 0 END) as supplements_assigned
    FROM ap_assign")->fetch_assoc();

require 'header.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>AP Assign</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet" />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * { font-family: 'Inter', sans-serif; }
        body { background-color: #f8fafc; }
        .page-header { background: white; border-bottom: 1px solid #e2e8f0; padding: 1rem 0; margin-bottom: 1.5rem; }
        .stats-card { border-radius: 12px; padding: 1rem; display: flex; align-items: center; gap: 1rem; border: 1px solid rgba(0,0,0,0.05); }
        .stats-card.card-total { background: #e0f2fe; }
        .stats-card.card-need { background: #fef3c7; }
        .stats-card.card-progress { background: #dbeafe; }
        .stats-card.card-content { background: #dcfce7; }
        .stats-card.card-images { background: #fae8ff; }
        .stats-icon { width: 44px; height: 44px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 1.3rem; background: rgba(255,255,255,0.7); }
        
                /* Grid Table Styles - Matching xml/xml_unique_start.php */
        .table th,
        .table thead th {
            background-color: #5e6b77 !important; 
            color: #ffffff !important;
            border: 1px solid #dee2e6 !important;
            font-weight: 600;
            font-size: 12.5px;
            text-transform: uppercase;
            letter-spacing: 0.025em;
            padding: 8px 10px;
            white-space: nowrap;
            text-align: center;
            vertical-align: middle;
        }
        
        .table td,
        .table tbody td {
            vertical-align: middle;
            padding: 6px 10px;
            font-size: 12.5px;
            color: #334155;
            border: 1px solid #dee2e6 !important;
            text-align: center;
            white-space: nowrap;
        }
        
        /* Visible Zebra Striping matching xml/xml_unique_start.php */
        .table tbody tr:nth-child(even) td {
            background-color: #f2f4f6 !important;
        }
        
        .table tbody tr:nth-child(odd) td {
            background-color: #ffffff !important;
        }
        
        /* Full Row Hover Effect matching xml/xml_unique_start.php */
        .table tbody tr:hover td {
            background-color: #c4cbd3 !important;
            cursor: pointer;
            transition: background-color 0.1s ease;
        }
        
        .table tbody tr:hover td.sticky-assign-col,
        .table tbody tr:hover td.sticky-assign-cell {
            background-color: #e9ecef !important;
        }
        .tm-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
            padding: 0.2rem 0.4rem;
            border-radius: 4px;
            font-size: 0.7rem;
            white-space: nowrap;
        }
        .tm-badge.in-progress { background-color: #f3e8ff; color: #7e22ce; border: 1px solid #d8b4fe; font-weight: 600; }
        .tm-badge.completed { background-color: #dcfce7; color: #15803d; border: 1px solid #86efac; font-weight: 600; }
        .editable-input { font-size: 11px; padding: 2px 4px; }
        
        /* Fast One-Click Time Stamp Inputs (No native clock dropdown popup) */
        .time-click-input {
            cursor: pointer;
            background-color: #ffffff;
            font-size: 10px;
            padding: 2px 4px;
            text-align: center;
            user-select: none;
            transition: background-color 0.15s, border-color 0.15s;
        }
        .time-click-input:hover {
            background-color: #eff6ff;
            border-color: #3b82f6;
        }

        .loading-overlay { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(255,255,255,0.7); display: none; justify-content: center; align-items: center; z-index: 9999; }
        .loading-overlay.active { display: flex; }
        html.tl-portal body .stats-card.card-total,
        html body .stats-card.card-total {
            background: linear-gradient(135deg, #eef2ff 0%, #e0e7ff 100%) !important;
            background-color: #eef2ff !important;
        }
        html.tl-portal body .stats-card.card-need,
        html body .stats-card.card-need {
            background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%) !important;
            background-color: #fffbeb !important;
        }
        html.tl-portal body .stats-card.card-progress,
        html body .stats-card.card-progress {
            background: linear-gradient(135deg, #ecfeff 0%, #cffafe 100%) !important;
            background-color: #ecfeff !important;
        }
        html.tl-portal body .stats-card.card-content,
        html body .stats-card.card-content {
            background: linear-gradient(135deg, #f5f3ff 0%, #ede9fe 100%) !important;
            background-color: #f5f3ff !important;
        }
        html.tl-portal body .stats-card.card-images,
        html body .stats-card.card-images {
            background: linear-gradient(135deg, #fdf2f8 0%, #fce7f3 100%) !important;
            background-color: #fdf2f8 !important;
        }
    </style>
</head>
<body>
<div class="loading-overlay" id="loadingOverlay">
        <div class="spinner-border text-primary" role="status"></div>
    </div>

    <!-- Page Header (1:1 to WK TS Assign) -->
    <div class="page-header" style="background-color: #6c757d !important; background: #6c757d !important; color: #ffffff !important; border-radius: 12px !important; padding: 12px 20px !important; margin-top: 0 !important; margin-bottom: 20px !important;">
        <div class="container-fluid px-4">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h4 class="mb-0 text-white" style="font-weight: 700; color: #ffffff !important; font-size: 1.25rem !important;">
                        <i class="fas fa-layer-group me-2" style="color: #ffffff !important;"></i>AP Assign
                    </h4>
                </div>
                <div>
                    <a href="jobs.php" class="btn btn-outline-light text-white btn-sm me-2">
                        <i class="fas fa-arrow-left me-1"></i> Back to Jobs
                    </a>
                    <span class="badge bg-primary">
                        <i class="fas fa-users me-1"></i> <?= count($tms) ?> Team Members
                    </span>
                </div>
            </div>
        </div>
    </div>

    <div class="container-fluid px-4">
        <!-- Stats Row (Exact 5-Card Palette from WK TS Assign) -->
        <div class="row row-cols-1 row-cols-sm-2 row-cols-md-3 row-cols-lg-5 g-3 mb-3">
            <div class="col">
                <div class="stats-card card-total h-100">
                    <div class="stats-icon text-primary"><i class="fas fa-list"></i></div>
                    <div><h4 class="mb-0 fw-bold"><?= $stats['total'] ?? 0 ?></h4><small class="text-muted">Total Pending</small></div>
                </div>
            </div>
            <div class="col">
                <div class="stats-card card-need h-100">
                    <div class="stats-icon text-warning"><i class="fas fa-hourglass-start"></i></div>
                    <div><h4 class="mb-0 fw-bold"><?= $stats['need_assign'] ?? 0 ?></h4><small class="text-muted">Need to Assign</small></div>
                </div>
            </div>
            <div class="col">
                <div class="stats-card card-progress h-100">
                    <div class="stats-icon text-info"><i class="fas fa-spinner"></i></div>
                    <div><h4 class="mb-0 fw-bold"><?= $stats['in_progress'] ?? 0 ?></h4><small class="text-muted">In Progress</small></div>
                </div>
            </div>
            <div class="col">
                <div class="stats-card card-content h-100">
                    <div class="stats-icon text-success"><i class="fas fa-user-check"></i></div>
                    <div><h4 class="mb-0 fw-bold"><?= $stats['process_assigned'] ?? 0 ?></h4><small class="text-muted">Process Assigned</small></div>
                </div>
            </div>
            <div class="col">
                <div class="stats-card card-images h-100">
                    <div class="stats-icon text-purple" style="color: #a21caf;"><i class="fas fa-check-double"></i></div>
                    <div><h4 class="mb-0 fw-bold"><?= $stats['supplements_assigned'] ?? 0 ?></h4><small class="text-muted">Supplements Assigned</small></div>
                </div>
            </div>
        </div>

        <!-- Filter Section -->
        <div class="bg-white p-3 rounded-3 border mb-3 shadow-sm">
            <form method="get" class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label class="form-label small fw-semibold text-muted mb-1">Search Client / Mail Subject</label>
                    <input type="text" name="search" class="form-control form-control-sm" placeholder="Search by Client / Subject..." value="<?= h($search) ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold text-muted mb-1">Client</label>
                    <select name="client_filter" class="form-select form-select-sm">
                        <option value="">All Clients</option>
                        <?php foreach ($filter_clients as $fc): ?>
                            <option value="<?= h($fc) ?>" <?= ($client_filter === $fc) ? 'selected' : '' ?>>
                                <?= h($fc) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold text-muted mb-1">Mail Subject</label>
                    <select name="mail_subject_filter" class="form-select form-select-sm">
                        <option value="">All Mail Subjects</option>
                        <?php foreach ($filter_mail_subjects as $fms): ?>
                            <option value="<?= h($fms) ?>" <?= ($mail_subject_filter === $fms) ? 'selected' : '' ?>>
                                <?= h($fms) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold text-muted mb-1">Status</label>
                    <select name="status" class="form-select form-select-sm">
                        <option value="">All Status</option>
                        <option value="Need to Assign" <?= ($status_filter === 'Need to Assign') ? 'selected' : '' ?>>Need to Assign</option>
                        <option value="In Progress" <?= ($status_filter === 'In Process' || $status_filter === 'In Progress') ? 'selected' : '' ?>>In Progress</option>
                        <option value="Completed" <?= ($status_filter === 'Completed') ? 'selected' : '' ?>>Completed</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold text-muted mb-1">Process TM</label>
                    <select name="process_tm" class="form-select form-select-sm">
                        <option value="">All</option>
                        <?php foreach ($tms as $tm): ?>
                            <option value="<?= h($tm['employee_username']) ?>" <?= ($process_tm === $tm['employee_username']) ? 'selected' : '' ?>>
                                <?= h($tm['employee_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold text-muted mb-1">Supplements TM</label>
                    <select name="supplements_tm" class="form-select form-select-sm">
                        <option value="">All</option>
                        <?php foreach ($tms as $tm): ?>
                            <option value="<?= h($tm['employee_username']) ?>" <?= ($supplements_tm === $tm['employee_username']) ? 'selected' : '' ?>>
                                <?= h($tm['employee_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold text-muted mb-1">Sort By</label>
                    <select name="sort" class="form-select form-select-sm">
                        <option value="id" <?= ($sort === 'id') ? 'selected' : '' ?>>Created Date</option>
                        <option value="date" <?= ($sort === 'date') ? 'selected' : '' ?>>Date</option>
                        <option value="dispatch_date" <?= ($sort === 'dispatch_date') ? 'selected' : '' ?>>Dispatch Date</option>
                        <option value="client" <?= ($sort === 'client') ? 'selected' : '' ?>>Client</option>
                    </select>
                </div>
                <div class="col-md-auto d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm">
                        <i class="fas fa-filter me-1"></i> Apply Filters
                    </button>
                    <a href="ap_assign.php" class="btn btn-outline-secondary btn-sm">
                        <i class="fas fa-undo me-1"></i> Reset
                    </a>
                </div>
            </form>
        </div>

        <!-- Main Format Table (17 Columns matching Excel) -->
        <div class="bg-white rounded-3 border overflow-hidden shadow-sm mb-4">
            <div class="table-responsive">
                <table class="table table-hover table-bordered mb-0 table-sticky-assign" style="min-width: 2250px; border-collapse: separate; border-spacing: 0;">
                    <thead>
                        <tr>
                            <th style="width: 76px; min-width: 76px; max-width: 76px; white-space: nowrap;">Rec. Date</th>
                            <th>Client</th>
                            <th>Mail Subject</th>
                            <th>Process</th>
                            <th>Sub Process</th>
                            <th class="col-article" style="width: 135px; min-width: 135px; max-width: 135px;">Articles</th>
                            <th>Article Count</th>
                            <th style="min-width: 170px;">Process Member</th>
                            <th>Supplements</th>
                            <th style="min-width: 170px;">Suppl. Member 1</th>
                            <th style="min-width: 170px;">Suppl. Member 2</th>
                            <th>Note</th>
                            <th>Path</th>
                            <th>Status</th>
                            <th>Remarks</th>
                            <th>Start Time</th>
                            <th>End Time</th>
                            <th>Total Hrs</th>
                            <th>Dispatch Date</th>
                            <th>TAT</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($ap_result && $ap_result->num_rows > 0): ?>
                            <?php while ($row = $ap_result->fetch_assoc()): ?>
                                <tr id="row-<?= $row['id'] ?>">
                                    <!-- 1. Received Date (Read-Only, Single Line) -->
                                    <td class="align-middle text-center" style="white-space: nowrap;">
                                        <?= !empty($row['date']) ? date('d M', strtotime($row['date'])) : '—' ?>
                                    </td>

                                    <!-- 2. Client (Read-Only, Team Client Name) -->
                                    <td class="align-middle">
                                        <?php
                                            $db_client = $row['client'] ?? '';
                                            $display_client = $db_client;
                                            if(!empty($db_client)) {
                                                $q_client = $mysqli->query("SELECT team_client_name, client_name FROM client_master WHERE client_name = '".$mysqli->real_escape_string($db_client)."' LIMIT 1");
                                                if($q_client && $q_client->num_rows > 0) {
                                                    $c_data = $q_client->fetch_assoc();
                                                    $display_client = !empty(trim($c_data['team_client_name'])) ? trim($c_data['team_client_name']) : trim($c_data['client_name']);
                                                }
                                            }
                                        ?>
                                        <span class="fw-semibold text-dark"><?= h($display_client) ?></span>
                                    </td>

                                    <!-- 3. Mail Subject (Editable) -->
                                    <td>
                                        <input type="text" class="form-control form-control-sm editable-input" style="min-width: 150px;"
                                               value="<?= h($row['mail_subject'] ?? '') ?>" 
                                               placeholder="Mail Subject"
                                               onchange="updateField(<?= $row['id'] ?>, 'mail_subject', this.value)">
                                    </td>

                                    <!-- 4. Process -->
                                    <td class="align-middle text-center">
                                        <span class="badge bg-secondary">AP</span>
                                    </td>

                                    <!-- 4b. Sub Process (Hardcoded Dropdown) -->
                                    <td>
                                        <select class="form-select form-select-sm editable-input" style="width: 170px;"
                                                onchange="updateField(<?= $row['id'] ?>, 'process', this.value)">
                                            <option value="">Select Process</option>
                                            <?php foreach ($PROCESS_OPTIONS as $p): ?>
                                                <option value="<?= h($p) ?>" <?= (($row['process'] ?? '') === $p) ? 'selected' : '' ?>>
                                                    <?= h($p) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>

                                    <!-- 5. Articles (Editable) -->
                                    <td>
                                        <input type="text" class="form-control form-control-sm editable-input text-center" style="width: 70px;"
                                               value="<?= h($row['articles'] ?? '') ?>" 
                                               placeholder="Articles"
                                               onchange="updateField(<?= $row['id'] ?>, 'articles', this.value)">
                                    </td>

                                    <!-- 5.5 Article Count (Read-Only from Jobs table) -->
                                    <td class="align-middle text-center">
                                        <?= !empty($row['article_count']) ? h($row['article_count']) : '0' ?>
                                    </td>

                                    <!-- 6. Process Member (Assign Cell) -->
                                    <td>
                                        <?php 
                                            $p_st = $row['process_status'] ?? 'Need to Assign';
                                            $p_badge_cls = ($p_st === 'Completed') ? 'completed' : (($p_st === 'In Progress') ? 'in-progress' : '');
                                        ?>
                                        <select class="form-select form-select-sm p-0 px-1 mb-1" style="font-size: 11px; height: 22px;"
                                                onchange="updateStageStatus(<?= $row['id'] ?>, 'process', this.value)">
                                            <option value="Need to Assign" <?= ($p_st === 'Need to Assign') ? 'selected' : '' ?>>Need to Assign</option>
                                            <option value="In Progress" <?= ($p_st === 'In Progress') ? 'selected' : '' ?>>In Progress</option>
                                            <option value="Completed" <?= ($p_st === 'Completed') ? 'selected' : '' ?>>Completed</option>
                                        </select>

                                        <?php if (!empty($row['process_member'])): ?>
                                            <div class="tm-badge <?= $p_badge_cls ?> mb-1">
                                                <i class="fas fa-user"></i> <?= h($row['process_member']) ?>
                                            </div>
                                        <?php endif; ?>

                                        <select class="form-select form-select-sm p-0 px-1" style="font-size: 11px;" 
                                                onchange="assignTM(<?= $row['id'] ?>, 'process', this.value)">
                                            <option value=""><?= !empty($row['process_member']) ? 'Change Process TM' : 'Assign Process TM' ?></option>
                                            <?php foreach ($tms as $tm): ?>
                                                <option value="<?= h($tm['employee_username']) ?>" <?= ($row['process_member'] == $tm['employee_username']) ? 'selected' : '' ?>>
                                                    <?= h($tm['employee_name']) ?> (<?= h($tm['employee_username']) ?>)
                                                </option>
                                            <?php endforeach; ?>
                                        </select>

                                        <!-- One-Click Time Stamp (No dropdown popup) -->
                                        <div class="d-flex gap-1 mt-1">
                                            <input type="text" class="form-control form-control-sm p-1 time-click-input" title="Click to fill current time" 
                                                   value="<?= !empty($row['process_start_time']) ? date('H:i', strtotime($row['process_start_time'])) : '' ?>" 
                                                   placeholder="--:--" readonly 
                                                   onclick="stampCurrentTime(<?= $row['id'] ?>, 'process_start_time', this)">
                                            <input type="text" class="form-control form-control-sm p-1 time-click-input" title="Click to fill current time" 
                                                   value="<?= !empty($row['process_end_time']) ? date('H:i', strtotime($row['process_end_time'])) : '' ?>" 
                                                   placeholder="--:--" readonly 
                                                   onclick="stampCurrentTime(<?= $row['id'] ?>, 'process_end_time', this)">
                                        </div>
                                    </td>

                                    <!-- 7. Supplements (Hardcoded Dropdown) -->
                                    <td>
                                        <select class="form-select form-select-sm editable-input" style="width: 95px;"
                                                onchange="updateField(<?= $row['id'] ?>, 'supplements', this.value)">
                                            <option value="">Select</option>
                                            <?php foreach ($SUPPLEMENTS_OPTIONS as $s): ?>
                                                <option value="<?= h($s) ?>" <?= (($row['supplements'] ?? '') === $s) ? 'selected' : '' ?>>
                                                    <?= h($s) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>

                                    <!-- 8. Suppl. Member (Assign Cell) -->
                                    <td>
                                        <?php 
                                            $s_st = $row['supplements_status'] ?? 'Need to Assign';
                                            $s_badge_cls = ($s_st === 'Completed') ? 'completed' : (($s_st === 'In Progress') ? 'in-progress' : '');
                                        ?>
                                        <select class="form-select form-select-sm p-0 px-1 mb-1" style="font-size: 11px; height: 22px;"
                                                onchange="updateStageStatus(<?= $row['id'] ?>, 'supplements', this.value)">
                                            <option value="Need to Assign" <?= ($s_st === 'Need to Assign') ? 'selected' : '' ?>>Need to Assign</option>
                                            <option value="In Progress" <?= ($s_st === 'In Progress') ? 'selected' : '' ?>>In Progress</option>
                                            <option value="Completed" <?= ($s_st === 'Completed') ? 'selected' : '' ?>>Completed</option>
                                        </select>

                                        <?php if (!empty($row['supplements_member'])): ?>
                                            <div class="tm-badge <?= $s_badge_cls ?> mb-1">
                                                <i class="fas fa-check-circle"></i> <?= h($row['supplements_member']) ?>
                                            </div>
                                        <?php endif; ?>

                                        <select class="form-select form-select-sm p-0 px-1" style="font-size: 11px;" 
                                                onchange="assignTM(<?= $row['id'] ?>, 'supplements', this.value)">
                                            <option value=""><?= !empty($row['supplements_member']) ? 'Change Suppl. TM' : 'Assign Suppl. TM' ?></option>
                                            <?php foreach ($tms as $tm): ?>
                                                <option value="<?= h($tm['employee_username']) ?>" <?= ($row['supplements_member'] == $tm['employee_username']) ? 'selected' : '' ?>>
                                                    <?= h($tm['employee_name']) ?> (<?= h($tm['employee_username']) ?>)
                                                </option>
                                            <?php endforeach; ?>
                                        </select>

                                        <!-- One-Click Time Stamp (No dropdown popup) -->
                                        <div class="d-flex gap-1 mt-1">
                                            <input type="text" class="form-control form-control-sm p-1 time-click-input" title="Click to fill current time" 
                                                   value="<?= !empty($row['supplements_start_time']) ? date('H:i', strtotime($row['supplements_start_time'])) : '' ?>" 
                                                   placeholder="--:--" readonly 
                                                   onclick="stampCurrentTime(<?= $row['id'] ?>, 'supplements_start_time', this)">
                                            <input type="text" class="form-control form-control-sm p-1 time-click-input" title="Click to fill current time" 
                                                   value="<?= !empty($row['supplements_end_time']) ? date('H:i', strtotime($row['supplements_end_time'])) : '' ?>" 
                                                   placeholder="--:--" readonly 
                                                   onclick="stampCurrentTime(<?= $row['id'] ?>, 'supplements_end_time', this)">
                                        </div>
                                    </td>

                                    <!-- 8b. Suppl. Member 2 (Assign Cell) -->
                                    <td>
                                        <?php 
                                            $s2_st = $row['supplements_status_2'] ?? 'Need to Assign';
                                            $s2_badge_cls = ($s2_st === 'Completed') ? 'completed' : (($s2_st === 'In Progress') ? 'in-progress' : '');
                                        ?>
                                        <select class="form-select form-select-sm p-0 px-1 mb-1" style="font-size: 11px; height: 22px;"
                                                onchange="updateStageStatus(<?= $row['id'] ?>, 'supplements_2', this.value)">
                                            <option value="Need to Assign" <?= ($s2_st === 'Need to Assign') ? 'selected' : '' ?>>Need to Assign</option>
                                            <option value="In Progress" <?= ($s2_st === 'In Progress') ? 'selected' : '' ?>>In Progress</option>
                                            <option value="Completed" <?= ($s2_st === 'Completed') ? 'selected' : '' ?>>Completed</option>
                                        </select>

                                        <?php if (!empty($row['supplements_member_2'])): ?>
                                            <div class="tm-badge <?= $s2_badge_cls ?> mb-1">
                                                <i class="fas fa-check-circle"></i> <?= h($row['supplements_member_2']) ?>
                                            </div>
                                        <?php endif; ?>

                                        <select class="form-select form-select-sm p-0 px-1" style="font-size: 11px;" 
                                                onchange="assignTM(<?= $row['id'] ?>, 'supplements_2', this.value)">
                                            <option value=""><?= !empty($row['supplements_member_2']) ? 'Change Suppl. TM' : 'Assign Suppl. TM' ?></option>
                                            <?php foreach ($tms as $tm): ?>
                                                <option value="<?= h($tm['employee_username']) ?>" <?= (($row['supplements_member_2'] ?? '') == $tm['employee_username']) ? 'selected' : '' ?>>
                                                    <?= h($tm['employee_name']) ?> (<?= h($tm['employee_username']) ?>)
                                                </option>
                                            <?php endforeach; ?>
                                        </select>

                                        <!-- One-Click Time Stamp (No dropdown popup) -->
                                        <div class="d-flex gap-1 mt-1">
                                            <input type="text" class="form-control form-control-sm p-1 time-click-input" title="Click to fill current time" 
                                                   value="<?= !empty($row['supplements_start_time_2']) ? date('H:i', strtotime($row['supplements_start_time_2'])) : '' ?>" 
                                                   placeholder="--:--" readonly 
                                                   onclick="stampCurrentTime(<?= $row['id'] ?>, 'supplements_start_time_2', this)">
                                            <input type="text" class="form-control form-control-sm p-1 time-click-input" title="Click to fill current time" 
                                                   value="<?= !empty($row['supplements_end_time_2']) ? date('H:i', strtotime($row['supplements_end_time_2'])) : '' ?>" 
                                                   placeholder="--:--" readonly 
                                                   onclick="stampCurrentTime(<?= $row['id'] ?>, 'supplements_end_time_2', this)">
                                        </div>
                                    </td>

                                    <!-- 9. Note (Editable) -->
                                    <td>
                                        <input type="text" class="form-control form-control-sm editable-input" style="width: 120px;"
                                               value="<?= h($row['note'] ?? '') ?>" 
                                               placeholder="Note..."
                                               onchange="updateField(<?= $row['id'] ?>, 'note', this.value)">
                                    </td>

                                    <!-- 10. Path (Editable) -->
                                    <td>
                                        <input type="text" class="form-control form-control-sm editable-input" style="width: 140px;"
                                               value="<?= h($row['path'] ?? '') ?>" 
                                               placeholder="Folder/File Path"
                                               onchange="updateField(<?= $row['id'] ?>, 'path', this.value)">
                                    </td>

                                    <!-- 11. Status (Hardcoded Dropdown) -->
                                    <td>
                                        <?php
                                            $curr_row_status = $row['status'] ?? 'Need to Assign';
                                            if (($curr_row_status === 'In Process' || $curr_row_status === '') && empty($row['process_member']) && empty($row['supplements_member'])) {
                                                $curr_row_status = 'Need to Assign';
                                            }
                                        ?>
                                        <select class="form-select form-select-sm editable-input" style="width: 125px;"
                                                onchange="updateField(<?= $row['id'] ?>, 'status', this.value)">
                                            <?php foreach ($STATUS_OPTIONS as $st): ?>
                                                <option value="<?= h($st) ?>" <?= ($curr_row_status === $st) ? 'selected' : '' ?>>
                                                    <?= h($st) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>

                                    <!-- 12. Remarks (Editable Dropdown) -->
                                    <td>
                                        <select class="form-select form-select-sm editable-input" style="width: 110px;"
                                                onchange="updateField(<?= $row['id'] ?>, 'remarks', this.value)">
                                            <option value="">Select</option>
                                            <?php foreach ($REMARKS_OPTIONS as $o): ?>
                                                <option value="<?= h($o) ?>" <?= (($row['remarks'] ?? '') === $o) ? 'selected' : '' ?>>
                                                    <?= h($o) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>

                                    <!-- 13. Start Time (One-Click Timestamp - No clock dropdown) -->
                                    <td>
                                        <input type="text" id="start-time-<?= $row['id'] ?>" 
                                               class="form-control form-control-sm time-click-input" style="width: 75px;" 
                                               title="Click to fill current time"
                                               value="<?= !empty($row['start_time']) ? date('H:i', strtotime($row['start_time'])) : '' ?>" 
                                               placeholder="--:--" readonly 
                                               onclick="stampCurrentTime(<?= $row['id'] ?>, 'start_time', this)">
                                    </td>

                                    <!-- 14. End Time (One-Click Timestamp - No clock dropdown) -->
                                    <td>
                                        <input type="text" id="end-time-<?= $row['id'] ?>" 
                                               class="form-control form-control-sm time-click-input" style="width: 75px;" 
                                               title="Click to fill current time"
                                               value="<?= !empty($row['end_time']) ? date('H:i', strtotime($row['end_time'])) : '' ?>" 
                                               placeholder="--:--" readonly 
                                               onclick="stampCurrentTime(<?= $row['id'] ?>, 'end_time', this)">
                                    </td>

                                    <!-- 15. Total Hrs (Auto-calculated) -->
                                    <td>
                                        <input type="text" id="total-hrs-<?= $row['id'] ?>" 
                                               class="form-control form-control-sm editable-input text-center bg-light" style="width: 65px;"
                                               value="<?= h($row['total_hrs'] ?? '') ?>" 
                                               placeholder="--" readonly>
                                    </td>

                                    <!-- 16. Dispatch Date (Editable) -->
                                    <td>
                                        <input type="date" class="form-control form-control-sm editable-input" 
                                               value="<?= h($row['dispatch_date'] ?? '') ?>" 
                                               onchange="updateField(<?= $row['id'] ?>, 'dispatch_date', this.value)">
                                    </td>

                                    <!-- 17. TAT (Auto-calculated with color badge) -->
                                    <?php
                                        $live_tat = calculateTAT($row['date'] ?? '', $row['dispatch_date'] ?? '');
                                        $tat_badge_class = 'bg-light text-muted border';
                                        $tat_text = '--';
                                        if ($live_tat !== '') {
                                            $tat_days = (int)$live_tat;
                                            $tat_text = $tat_days . ($tat_days === 1 ? ' Day' : ' Days');
                                            if ($tat_days <= 2) $tat_badge_class = 'bg-success text-white';
                                            elseif ($tat_days <= 5) $tat_badge_class = 'bg-warning text-dark';
                                            else $tat_badge_class = 'bg-danger text-white';
                                        }
                                    ?>
                                    <td class="text-center">
                                        <span id="tat-<?= $row['id'] ?>" class="badge <?= $tat_badge_class ?> px-2 py-1" style="font-size: 0.78rem; min-width: 58px;"><?= h($tat_text) ?></span>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="20" class="text-center py-4 text-muted">
                                    <i class="fas fa-layer-group fa-2x mb-2 d-block"></i>
                                    No AP entries found. Click "Add AP Job" to create your first entry.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <script>
        function showLoading() { document.getElementById('loadingOverlay').classList.add('active'); }
        function hideLoading() { document.getElementById('loadingOverlay').classList.remove('active'); }

        // Field update via AJAX
        function updateField(id, field, value, callback) {
            showLoading();
            fetch('ap_assign.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `ajax=inline_edit&id=${id}&field=${encodeURIComponent(field)}&value=${encodeURIComponent(value)}`
            })
            .then(res => res.json())
            .then(data => {
                hideLoading();
                if (!data.success) {
                    alert('Error updating: ' + (data.message || ''));
                } else {
                    if (data.tat !== undefined) {
                        const tatElem = document.getElementById(`tat-${id}`);
                        if (tatElem) {
                            tatElem.className = 'badge px-2 py-1';
                            if (data.tat === '' || data.tat === null) {
                                tatElem.classList.add('bg-light', 'text-muted', 'border');
                                tatElem.textContent = '--';
                            } else {
                                const days = parseInt(data.tat, 10);
                                tatElem.textContent = days + (days === 1 ? ' Day' : ' Days');
                                if (days <= 2) tatElem.classList.add('bg-success', 'text-white');
                                else if (days <= 5) tatElem.classList.add('bg-warning', 'text-dark');
                                else tatElem.classList.add('bg-danger', 'text-white');
                            }
                        }
                    }
                    if (data.total_hrs !== undefined) {
                        const hrsElem = document.getElementById(`total-hrs-${id}`);
                        if (hrsElem) hrsElem.value = data.total_hrs;
                    }
                    
                    // Reload page to hide the row and update top count cards
                    if (field === 'status' && value === 'Completed') {
                        location.reload();
                    }
                    
                    if (typeof callback === 'function') callback(data);
                }
            })
            .catch(() => { hideLoading(); });
        }

        // TM Assignment via AJAX
        function assignTM(id, type, assignedTo) {
            if (!assignedTo) return;
            showLoading();
            fetch('ap_assign.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `ajax=quick_assign&id=${id}&type=${type}&assigned_to=${encodeURIComponent(assignedTo)}`
            })
            .then(res => res.json())
            .then(data => {
                hideLoading();
                if (data.success) {
                    location.reload();
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(() => { hideLoading(); });
        }

        // Stage Status Update (Process / Supplements)
        function updateStageStatus(id, stage, status) {
            showLoading();
            fetch('ap_assign.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `ajax=update_status&id=${id}&stage=${stage}&status=${encodeURIComponent(status)}`
            })
            .then(res => res.json())
            .then(data => {
                hideLoading();
                if (data.success) {
                    location.reload();
                } else {
                    showNotification('danger', data.message || 'Error updating status'); if (typeof revertLastChangedStatusSelect === 'function') revertLastChangedStatusSelect();
                }
            })
            .catch(() => { hideLoading(); });
        }

        // One-Click Time Stamp (NEVER shows dropdown/clock picker)
        function stampCurrentTime(id, field, elem) {
            const now = new Date();
            const hh = String(now.getHours()).padStart(2, '0');
            const mm = String(now.getMinutes()).padStart(2, '0');
            const timeStr = `${hh}:${mm}`;

            elem.value = timeStr;
            updateField(id, field, timeStr);
        }
    </script>
<!-- Assign TM UI Enhancement: Hide ID/Name badge & color In Progress (Orange) / Completed (Green) -->
<style>
    html body .table-sticky-assign .tm-badge,
    html body .table-sticky-assign .tm-badge ~ small,
    html body .table-sticky-assign td.assignment-cell > small,
    html body .table-sticky-assign td.assignment-cell small.text-muted,
    html body .table-sticky-assign .le-badge,
    html body .table-sticky-assign .le-badge ~ small,
    html body .table-sticky-assign .member-info-container,
    html body table .tm-badge,
    html body table .tm-badge ~ small,
    html body table td.assignment-cell > small,
    html body table td.assignment-cell small.text-muted,
    html body table .le-badge,
    html body table .le-badge ~ small,
    html body table .member-info-container {
        display: none !important;
    }
    html body table tbody td select.status-select-inprogress {
        background-color: #fd7e14 !important;
        color: #ffffff !important;
        border-color: #e8590c !important;
        font-weight: 600 !important;
    }
    html body table tbody td select.status-select-completed {
        background-color: #198754 !important;
        color: #ffffff !important;
        border-color: #146c43 !important;
        font-weight: 600 !important;
    }
    html body table tbody td select.status-select-inprogress option,
    html body table tbody td select.status-select-completed option {
        background-color: #ffffff !important;
        color: #212529 !important;
        font-weight: 500 !important;
    }
</style>
<script>
(function() {
    function styleClientColumnBlue() {
        document.querySelectorAll('table').forEach(function(tbl) {
            var ths = tbl.querySelectorAll('thead tr th');
            var clientIdx = -1;
            ths.forEach(function(th, idx) {
                var txt = (th.textContent || '').trim().toUpperCase();
                if (txt === 'CLIENT' || txt === 'CLIENT NAME') {
                    clientIdx = idx;
                }
            });
            if (clientIdx < 0) return;
            tbl.querySelectorAll('tbody tr').forEach(function(tr) {
                var td = tr.children[clientIdx];
                if (!td) return;
                td.style.setProperty('color', '#0d6efd', 'important');
                td.style.setProperty('font-weight', '600', 'important');
                td.querySelectorAll('span, div, strong, a, small').forEach(function(el) {
                    el.style.setProperty('color', '#0d6efd', 'important');
                    el.style.setProperty('font-weight', '600', 'important');
                });
            });
        });
    }
    function isStatusSelect(sel) {
        return Array.prototype.some.call(sel.options, function(opt) {
            return opt.value === 'In Progress' || opt.value === 'Completed';
        });
    }
    function syncAssignStatusColors() {
        styleClientColumnBlue();
        document.querySelectorAll('table tbody select').forEach(function(sel) {
            if (!isStatusSelect(sel)) return;
            var td = sel.closest('td');
            if (td) {
                td.querySelectorAll('.tm-badge, .le-badge, .member-info-container, small').forEach(function(el) {
                    el.style.setProperty('display', 'none', 'important');
                });
            }
            sel.classList.remove('status-select-inprogress', 'status-select-completed');
            if (sel.value === 'In Progress') {
                sel.classList.add('status-select-inprogress');
                sel.style.setProperty('background-color', '#fd7e14', 'important');
                sel.style.setProperty('color', '#ffffff', 'important');
                sel.style.setProperty('border-color', '#e8590c', 'important');
            } else if (sel.value === 'Completed') {
                sel.classList.add('status-select-completed');
                sel.style.setProperty('background-color', '#198754', 'important');
                sel.style.setProperty('color', '#ffffff', 'important');
                sel.style.setProperty('border-color', '#146c43', 'important');
            } else {
                sel.style.setProperty('background-color', '#f9f9f9', 'important');
                sel.style.setProperty('color', '#212529', 'important');
                sel.style.setProperty('border-color', '#ccc', 'important');
            }
        });
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', syncAssignStatusColors);
    } else {
        syncAssignStatusColors();
    }
    document.addEventListener('DOMContentLoaded', function() {
        syncAssignStatusColors();
        var observer = new MutationObserver(function() {
            syncAssignStatusColors();
        });
        observer.observe(document.body, {
            childList: true,
            subtree: true,
            attributes: true,
            attributeFilter: ['data-prev', 'data-previous', 'disabled']
        });
    });
    document.addEventListener('change', function(e) {
        var target = e.target;
        if (target && target.tagName === 'SELECT' && !isStatusSelect(target) && target.value) {
            var td = target.closest('td');
            if (td) {
                td.querySelectorAll('select').forEach(function(s) {
                    if (isStatusSelect(s) && s.value === 'Need to Assign') {
                        s.value = 'In Progress';
                    }
                });
            }
        }
        syncAssignStatusColors();
        setTimeout(syncAssignStatusColors, 250);
        setTimeout(syncAssignStatusColors, 750);
    });
})();
</script>
<!-- Toast Notification Helper -->
<div id="notificationContainer" style="position: fixed; top: 20px; right: 20px; z-index: 9999; max-width: 95vw;"></div>
<script>
if (typeof window.showNotification !== 'function') {
    window.showNotification = function(type, message) {
        var container = document.getElementById('notificationContainer');
        if (!container) return;
        var n = document.createElement('div');
        n.className = 'alert alert-' + type + ' alert-dismissible fade show shadow-sm mb-2 py-2 px-3 pe-5'; n.style.whiteSpace = 'nowrap';
        n.setAttribute('role', 'alert');
        n.innerHTML = '<div class="d-flex align-items-center"><i class="fas ' + (type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle') + ' me-2"></i><div>' + message + '</div><button type="button" class="btn-close ms-3" data-bs-dismiss="alert" aria-label="Close"></button></div>';
        container.appendChild(n);
        setTimeout(function() { if (n.parentNode) n.remove(); }, 5000);
    };
}
(function() {
    window.__lastStatusSelect = null;
    document.addEventListener('focusin', function(e) {
        var el = e.target;
        if (el && el.tagName === 'SELECT') {
            el.dataset.prevVal = el.value;
        }
    });
    document.addEventListener('mousedown', function(e) {
        var el = e.target;
        if (el && el.tagName === 'SELECT') {
            el.dataset.prevVal = el.value;
        }
    });
    document.addEventListener('change', function(e) {
        var el = e.target;
        if (el && el.tagName === 'SELECT') {
            var isStat = Array.prototype.some.call(el.options, function(o) { return o.value === 'Completed'; });
            if (isStat) {
                window.__lastStatusSelect = el;
            }
        }
    }, true);
    window.revertLastChangedStatusSelect = function() {
        var el = window.__lastStatusSelect;
        if (el && el.dataset.prevVal !== undefined) {
            el.value = el.dataset.prevVal;
            if (typeof window.syncAssignStatusColorsGlobal === 'function') {
                window.syncAssignStatusColorsGlobal();
            }
        }
    };
})();
</script>
</body>
</html>
