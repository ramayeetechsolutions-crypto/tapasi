<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
ini_set('display_errors', 1);
error_reporting(E_ALL);

require 'db.php';
require_once __DIR__ . '/../stage_pause_helper.php';
require_once __DIR__ . '/../includes/ap_member_status_helper.php';

$current_username = trim((string)($_SESSION['username'] ?? ''));
$current_folder = basename(__DIR__);
$is_tl_or_subtl = ($current_folder === 'Team_Lead' || $current_folder === 'SubTL');
if (isset($_SESSION['role']) && stripos((string)$_SESSION['role'], 'executive') !== false && stripos((string)$_SESSION['role'], 'subtl') === false) {
    $is_tl_or_subtl = false;
}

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

$img_cols = [
    'img_member'            => "VARCHAR(100) DEFAULT NULL AFTER supplements_end_time_2",
    'img_member_status'     => "VARCHAR(50) DEFAULT 'Need to Assign' AFTER img_member",
    'img_member_start_time' => "TIME DEFAULT NULL AFTER img_member_status",
    'img_member_end_time'   => "TIME DEFAULT NULL AFTER img_member_start_time",
    'img_member_2'            => "VARCHAR(100) DEFAULT NULL AFTER img_member_end_time",
    'img_member_status_2'     => "VARCHAR(50) DEFAULT 'Need to Assign' AFTER img_member_2",
    'img_member_start_time_2' => "TIME DEFAULT NULL AFTER img_member_status_2",
    'img_member_end_time_2'   => "TIME DEFAULT NULL AFTER img_member_start_time_2",
];
foreach ($img_cols as $col_name => $col_def) {
    $chk_col = $mysqli->query("SHOW COLUMNS FROM ap_assign LIKE '$col_name'");
    if ($chk_col && $chk_col->num_rows == 0) {
        $mysqli->query("ALTER TABLE ap_assign ADD COLUMN `$col_name` $col_def");
    }
}

$fm_tbl_ref_cols = [
    'fm_member'      => "VARCHAR(255) DEFAULT NULL AFTER img_member_end_time_2",
    'fm_status'      => "VARCHAR(50) DEFAULT 'Need to Assign' AFTER fm_member",
    'fm_start_time'  => "TIME DEFAULT NULL AFTER fm_status",
    'fm_end_time'    => "TIME DEFAULT NULL AFTER fm_start_time",
    'tbl_member'     => "VARCHAR(255) DEFAULT NULL AFTER fm_end_time",
    'tbl_status'     => "VARCHAR(50) DEFAULT 'Need to Assign' AFTER tbl_member",
    'tbl_start_time' => "TIME DEFAULT NULL AFTER tbl_status",
    'tbl_end_time'   => "TIME DEFAULT NULL AFTER tbl_start_time",
    'ref_member'     => "VARCHAR(255) DEFAULT NULL AFTER tbl_end_time",
    'ref_status'     => "VARCHAR(50) DEFAULT 'Need to Assign' AFTER ref_member",
    'ref_start_time' => "TIME DEFAULT NULL AFTER ref_status",
    'ref_end_time'   => "TIME DEFAULT NULL AFTER ref_start_time",
];
foreach ($fm_tbl_ref_cols as $col_name => $col_def) {
    $chk_col = $mysqli->query("SHOW COLUMNS FROM ap_assign LIKE '$col_name'");
    if ($chk_col && $chk_col->num_rows == 0) {
        $mysqli->query("ALTER TABLE ap_assign ADD COLUMN `$col_name` $col_def");
    }
}

function h($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES);
}

require_once __DIR__ . '/../includes/ap_tat_helper.php';

// Calculate TAT helper (working days excluding Sundays & Government Holidays)
function calculateTAT($received_date, $dispatch_date) {
    if (empty($received_date) || $received_date === '0000-00-00') return '';
    try {
        $start = new DateTime(date('Y-m-d', strtotime($received_date)));
        if (!empty($dispatch_date) && $dispatch_date !== '0000-00-00') {
            $end = new DateTime(date('Y-m-d', strtotime($dispatch_date)));
        } else {
            $end = new DateTime(date('Y-m-d'));
        }
        $days = calculateApWorkingDays($start, $end);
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
    'Not in server ref',
    'Not in server content',
    'Not in server input file',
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
// Match by username: logins from the `users` table put users.id (not employee_id) in the session
$login_username = (string)($_SESSION['username'] ?? '');
$reporting_manager = '';
$current_user_name = '';
$current_team_id = 0;
$is_uq_team = false;
if ($login_username !== '') {
    $stmt = $mysqli->prepare("SELECT em.employee_name, em.reporting_manager, em.team_id, tm.team_name FROM employee_master em LEFT JOIN team_master tm ON em.team_id = tm.team_id WHERE em.employee_username = ?");
    if ($stmt) {
        $stmt->bind_param("s", $login_username);
        $stmt->execute();
        $stmt->bind_result($current_user_name, $reporting_manager, $current_team_id, $current_team_name);
        if ($stmt->fetch()) {
            $current_team_id = (int)$current_team_id;
            $is_uq_team = (stripos(trim((string)$current_team_name), 'UQ') !== false);
        }
        $stmt->close();
    }
}

$effective_manager = !empty($reporting_manager) ? $reporting_manager : $current_user_name;

$ap_filter_sql = "(
    EXISTS (
        SELECT 1 FROM process_master pm
        WHERE pm.process_name = 'AP'
          AND FIND_IN_SET(pm.process_id, REPLACE(em.process, ' ', '')) > 0
    )
    OR em.department = 'AP'
)";
$team_scope_sql = ($current_team_id > 0) ? " AND em.team_id = $current_team_id " : "";

$tms = [];
if ($is_uq_team) {
    $res = $mysqli->query("SELECT em.employee_id, em.employee_username, em.employee_name 
                           FROM employee_master em 
                           WHERE em.status = 'Active' 
                             AND (em.reporting_manager LIKE '%Bragadeeshwaran%' OR em.reporting_manager = 'T.G. Bragadeeshwaran')
                             $team_scope_sql
                             AND $ap_filter_sql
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
                     $team_scope_sql
                     AND $ap_filter_sql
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
}

if (empty($tms)) {
    $res = $mysqli->query("SELECT em.employee_id, em.employee_username, em.employee_name
                           FROM employee_master em
                           WHERE em.status = 'Active'
                             $team_scope_sql
                             AND $ap_filter_sql
                           ORDER BY em.employee_name");
    if ($res) {
        while ($tm = $res->fetch_assoc()) {
            $tms[] = $tm;
        }
    }
}

// Fetch Image Team members dynamically (reporting to Image TL, excluding TLs)
$img_tms = [];
$img_tm_sql = "SELECT em.employee_id, em.employee_username, em.employee_name
               FROM employee_master em
               WHERE em.status = 'Active'
                 AND em.user_role_id != 3
                 AND EXISTS (
                     SELECT 1 FROM employee_master rm
                     LEFT JOIN team_master rtm ON rm.team_id = rtm.team_id
                     WHERE rm.status = 'Active'
                       AND rm.user_role_id = 3
                       AND LOWER(COALESCE(rtm.team_name, '')) LIKE '%image%'
                       AND (
                           TRIM(em.reporting_manager) = TRIM(rm.employee_name)
                           OR TRIM(em.reporting_manager) COLLATE utf8mb4_general_ci = TRIM(rm.employee_username) COLLATE utf8mb4_general_ci
                       )
                 )
               ORDER BY em.employee_name ASC";
$img_tm_res = $mysqli->query($img_tm_sql);
if ($img_tm_res) {
    while ($itm = $img_tm_res->fetch_assoc()) {
        $img_tms[] = $itm;
    }
}

// AJAX: Pause / Resume Stage Timer
if (isset($_POST['ajax']) && $_POST['ajax'] === 'toggle_pause') {
    header('Content-Type: application/json');
    $id = (int)($_POST['id'] ?? 0);
    $stage = trim($_POST['stage'] ?? '');
    $member = trim($_POST['member'] ?? '');
    $allowedBase = ['img_member', 'img_member_2', 'supplements', 'supplements_2', 'fm', 'tbl', 'ref', 'process'];
    if (!in_array($stage, $allowedBase, true)) {
        echo json_encode(['success' => false, 'message' => 'Invalid stage.']);
        exit;
    }
    ensureApMemberStatusesTable($mysqli);
    $pauseStage = ($member !== '') ? ($stage . ':' . strtolower($member)) : $stage;
    echo json_encode(handleStagePauseAjax($mysqli, 'ap', $id, $pauseStage, [$pauseStage]));
    exit;
}

// AJAX: Update Status (Process or Supplements Member)
if (isset($_POST['ajax']) && $_POST['ajax'] === 'update_status') {
    header('Content-Type: application/json');
    $id = (int)($_POST['id'] ?? 0);
    $stage = $_POST['stage'] ?? ''; // 'process', 'supplements', 'supplements_2', 'img_member_2', 'img_member'
    $status = trim($_POST['status'] ?? '');
    $member = trim($_POST['member'] ?? '');

    $multiStages = ['img_member', 'img_member_2', 'supplements', 'supplements_2', 'fm', 'tbl', 'ref', 'process'];
    if ($member !== '' && in_array($stage, $multiStages, true)) {
        ensureApMemberStatusesTable($mysqli);
        $pauseStage = $stage . ':' . strtolower($member);
        if ($status === 'Completed' && (isStagePaused($mysqli, 'ap', $id, $pauseStage) || isStagePaused($mysqli, 'ap', $id, $stage))) {
            echo json_encode(['success' => false, 'message' => 'Task is paused. Please resume it first before marking as Completed.']);
            exit;
        }
        $res = apSetMemberStatus($mysqli, $id, $stage, $member, $status);
        if ($res['success']) {
            syncStagePauseLifecycle($mysqli, 'ap', $id, $pauseStage, $status);
            $tRes = $mysqli->query("SELECT start_time, end_time, total_hrs FROM ap_assign WHERE id = $id");
            $tRow = $tRes ? $tRes->fetch_assoc() : [];
            echo json_encode([
                'success' => true,
                'aggregate_status' => $res['aggregate_status'],
                'start_time' => (!empty($tRow['start_time']) && $tRow['start_time'] !== '00:00:00') ? date('H:i', strtotime($tRow['start_time'])) : '',
                'end_time' => (!empty($tRow['end_time']) && $tRow['end_time'] !== '00:00:00') ? date('H:i', strtotime($tRow['end_time'])) : '',
                'total_hrs' => $tRow['total_hrs'] ?? '',
            ]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to update member status.']);
        }
        exit;
    }

    if ($stage === 'process') {
        $col_status = 'process_status';
        $col_start  = 'process_start_time';
        $col_end    = 'process_end_time';
    } elseif ($stage === 'supplements_2') {
        $col_status = 'supplements_status_2';
        $col_start  = 'supplements_start_time_2';
        $col_end    = 'supplements_end_time_2';
    } elseif ($stage === 'fm') {
        $col_status = 'fm_status';
        $col_start  = 'fm_start_time';
        $col_end    = 'fm_end_time';
    } elseif ($stage === 'tbl') {
        $col_status = 'tbl_status';
        $col_start  = 'tbl_start_time';
        $col_end    = 'tbl_end_time';
    } elseif ($stage === 'ref') {
        $col_status = 'ref_status';
        $col_start  = 'ref_start_time';
        $col_end    = 'ref_end_time';
    } elseif ($stage === 'img_member_2') {
        $col_status = 'img_member_status_2';
        $col_start  = 'img_member_start_time_2';
        $col_end    = 'img_member_end_time_2';
    } elseif ($stage === 'img_member') {
        $chk_img_stmt = $mysqli->prepare("SELECT img_member FROM ap_assign WHERE id = ?");
        $chk_img_stmt->bind_param("i", $id);
        $chk_img_stmt->execute();
        $chk_img_row = $chk_img_stmt->get_result()->fetch_assoc();
        $chk_img_stmt->close();
        $assigned_img_user = trim((string)($chk_img_row['img_member'] ?? ''));
        if ($assigned_img_user === '' || strcasecmp($assigned_img_user, $current_username) !== 0) {
            echo json_encode(['success' => false, 'message' => 'Only the assigned IMG member can update or complete this task.']);
            exit;
        }
        $col_status = 'img_member_status';
        $col_start  = 'img_member_start_time';
        $col_end    = 'img_member_end_time';
    } else {
        $col_status = 'supplements_status';
        $col_start  = 'supplements_start_time';
        $col_end    = 'supplements_end_time';
    }

    if ($status === 'Completed' && isStagePaused($mysqli, 'ap', $id, $stage)) {
        echo json_encode(['success' => false, 'message' => 'Task is paused. Please resume it first before marking as Completed.']);
        exit;
    }

    // Auto-record Start/End times on status change (and populate start_time/end_time if empty)
    if ($status === 'Completed') {
        $stmt = $mysqli->prepare("UPDATE ap_assign SET $col_status = ?, $col_start = COALESCE(NULLIF($col_start, '00:00:00'), CURTIME()), $col_end = CURTIME(), start_time = COALESCE(NULLIF(start_time, '00:00:00'), CURTIME()), end_time = COALESCE(NULLIF(end_time, '00:00:00'), CURTIME()), last_updated = NOW() WHERE id = ?");
    } elseif ($status === 'In Progress') {
        $stmt = $mysqli->prepare("UPDATE ap_assign SET $col_status = ?, $col_start = COALESCE(NULLIF($col_start, '00:00:00'), CURTIME()), $col_end = NULL, start_time = COALESCE(NULLIF(start_time, '00:00:00'), CURTIME()), last_updated = NOW() WHERE id = ?");
    } else {
        $stmt = $mysqli->prepare("UPDATE ap_assign SET $col_status = ?, $col_start = NULL, $col_end = NULL, last_updated = NOW() WHERE id = ?");
    }
    $stmt->bind_param("si", $status, $id);
    if ($stmt->execute()) {
        if (in_array($stage, ['img_member', 'img_member_2', 'supplements', 'supplements_2', 'fm', 'tbl', 'ref', 'process'], true)) {
            syncStagePauseLifecycle($mysqli, 'ap', $id, $stage, $status);
            // Also keep single-member row in ap_member_statuses in sync if a single member is assigned
            $colM = ($stage === 'process') ? 'process_member' : (($stage === 'supplements_2') ? 'supplements_member_2' : (($stage === 'fm') ? 'fm_member' : (($stage === 'tbl') ? 'tbl_member' : (($stage === 'ref') ? 'ref_member' : (($stage === 'img_member') ? 'img_member' : (($stage === 'img_member_2') ? 'img_member_2' : 'supplements_member'))))));
            $mRes = $mysqli->query("SELECT `$colM` AS m FROM ap_assign WHERE id = $id");
            $mRow = $mRes ? $mRes->fetch_assoc() : null;
            $mList = apParseMemberList($mRow['m'] ?? '');
            if (count($mList) === 1) {
                apSetMemberStatus($mysqli, $id, $stage, $mList[0], $status);
            }
        }
        if ($status === 'Completed') {
            apSyncAggregateTotalHrs($mysqli, $id);
        }
        $tRes = $mysqli->query("SELECT start_time, end_time, total_hrs FROM ap_assign WHERE id = $id");
        $tRow = $tRes ? $tRes->fetch_assoc() : [];
        echo json_encode([
            'success' => true,
            'start_time' => (!empty($tRow['start_time']) && $tRow['start_time'] !== '00:00:00') ? date('H:i', strtotime($tRow['start_time'])) : '',
            'end_time' => (!empty($tRow['end_time']) && $tRow['end_time'] !== '00:00:00') ? date('H:i', strtotime($tRow['end_time'])) : '',
            'total_hrs' => $tRow['total_hrs'] ?? '',
        ]);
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
        'img_member_start_time', 'img_member_end_time',
        'img_member_start_time_2', 'img_member_end_time_2',
        'note', 'path', 'status', 'remarks',
        'start_time', 'end_time', 'total_hrs', 'dispatch_date', 'tat', 'article_count'
    ];

    if (!in_array($field, $allowed)) {
        echo json_encode(['success' => false, 'message' => 'Field not allowed']);
        exit;
    }

    if ($field === 'article_count') {
        $wc = max(0, (int)$value);
        $q_job = $mysqli->query("SELECT job_id FROM ap_assign WHERE id = " . (int)$id . " LIMIT 1");
        $j_row = $q_job ? $q_job->fetch_assoc() : null;
        $linked_job_id = (int)($j_row['job_id'] ?? 0);
        if ($linked_job_id <= 0) {
            echo json_encode(['success' => false, 'message' => 'No linked job found for this row']);
            exit;
        }
        $stmt = $mysqli->prepare("UPDATE jobs SET word_count = ? WHERE job_id = ?");
        $stmt->bind_param("ii", $wc, $linked_job_id);
        $success = $stmt->execute();
        $stmt->close();
        if ($success) {
            $mysqli->query("UPDATE ap_assign SET last_updated = NOW() WHERE id = " . (int)$id);
        }
        echo json_encode(['success' => $success]);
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
    } elseif ($type === 'fm') {
        $col_member = 'fm_member';
        $col_status = 'fm_status';
    } elseif ($type === 'tbl') {
        $col_member = 'tbl_member';
        $col_status = 'tbl_status';
    } elseif ($type === 'ref') {
        $col_member = 'ref_member';
        $col_status = 'ref_status';
    } elseif ($type === 'img_member_2') {
        $col_member = 'img_member_2';
        $col_status = 'img_member_status_2';
    } elseif ($type === 'img_member') {
        $col_member = 'img_member';
        $col_status = 'img_member_status';
    } else {
        $col_member = 'supplements_member';
        $col_status = 'supplements_status';
    }

    // Permission check: only TL and SubTL can assign/reassign IMG Members (AP columns support multi-select for TL/SubTL/TM)
    if (!$is_tl_or_subtl && $type === 'img_member') {
        $chk_res = $mysqli->query("SELECT `$col_member` FROM ap_assign WHERE id = $id")->fetch_assoc();
        $existing_assigned = trim((string)($chk_res[$col_member] ?? ''));
        if ($existing_assigned !== '') {
            echo json_encode(['success' => false, 'message' => 'Only SubTL and Team Lead have access to reassign members.']);
            exit;
        }
        if ($assigned_to !== $current_username) {
            echo json_encode(['success' => false, 'message' => 'Only SubTL and Team Lead have access to assign to other members.']);
            exit;
        }
    }

    if ($assigned_to === '' || $assigned_to === '__UNASSIGN__') {
        $col_start = ($type === 'process') ? 'process_start_time' : (($type === 'supplements_2') ? 'supplements_start_time_2' : (($type === 'fm') ? 'fm_start_time' : (($type === 'tbl') ? 'tbl_start_time' : (($type === 'ref') ? 'ref_start_time' : (($type === 'img_member') ? 'img_member_start_time' : (($type === 'img_member_2') ? 'img_member_start_time_2' : 'supplements_start_time'))))));
        $col_end   = ($type === 'process') ? 'process_end_time'   : (($type === 'supplements_2') ? 'supplements_end_time_2'   : (($type === 'fm') ? 'fm_end_time'   : (($type === 'tbl') ? 'tbl_end_time'   : (($type === 'ref') ? 'ref_end_time'   : (($type === 'img_member') ? 'img_member_end_time'   : (($type === 'img_member_2') ? 'img_member_end_time_2'   : 'supplements_end_time'))))));
        $stmt = $mysqli->prepare("UPDATE ap_assign SET `$col_member` = NULL, `$col_status` = 'Need to Assign', `$col_start` = NULL, `$col_end` = NULL, last_updated = NOW() WHERE id = ?");
        $stmt->bind_param("i", $id);
    } else {
        // Keep status as Need to Assign until In Progress checkbox is ticked
        $query = "UPDATE ap_assign SET 
                  `$col_member` = ?, 
                  `$col_status` = COALESCE(NULLIF(`$col_status`, ''), 'Need to Assign'),
                  last_updated = NOW() 
                  WHERE id = ?";
        $stmt = $mysqli->prepare($query);
        $stmt->bind_param("si", $assigned_to, $id);
    }
    $prev_stage_st = 'Need to Assign';
    if (in_array($type, ['img_member', 'img_member_2', 'supplements', 'supplements_2', 'process'], true)) {
        $prev_res = $mysqli->query("SELECT `$col_status` AS st FROM ap_assign WHERE id = $id");
        if ($prev_res && ($pr = $prev_res->fetch_assoc())) {
            $prev_stage_st = $pr['st'] ?: 'Need to Assign';
        }
    }
    if ($stmt->execute()) {
        if (in_array($type, ['img_member', 'img_member_2', 'supplements', 'supplements_2', 'process'], true)) {
            apSyncMembersOnAssign($mysqli, $id, $type, ($assigned_to === '__UNASSIGN__' ? '' : $assigned_to), $prev_stage_st);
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
$dir                 = (isset($_GET['dir']) && strtoupper($_GET['dir']) === 'ASC') ? 'ASC' : 'DESC';
$from_date           = trim($_GET['from_date'] ?? '');
$to_date             = trim($_GET['to_date'] ?? '');
$tat_filter          = trim($_GET['tat_filter'] ?? '');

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
    $where[] = "(status = ? OR process_status = ? OR supplements_status = ? OR img_member_status = ? OR img_member_status_2 = ?)";
    $params[] = $status_filter; $params[] = $status_filter; $params[] = $status_filter; $params[] = $status_filter; $params[] = $status_filter;
    $types .= 'sssss';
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

if ($from_date !== '') {
    $where[] = "DATE(COALESCE(date, created_at)) >= ?";
    $params[] = $from_date;
    $types .= 's';
}

if ($to_date !== '') {
    $where[] = "DATE(COALESCE(date, created_at)) <= ?";
    $params[] = $to_date;
    $types .= 's';
}

$where_sql = implode(' AND ', $where);

$allowed_sorts = [
    'id'            => "id $dir",
    'date'          => "date $dir",
    'dispatch_date' => "dispatch_date $dir",
    'client'        => "client $dir"
];
$order_sql = "ORDER BY " . ($allowed_sorts[$sort] ?? "id $dir");

$stmt_list = $mysqli->prepare("SELECT *, (SELECT word_count FROM jobs WHERE jobs.job_id = ap_assign.job_id) as article_count FROM ap_assign WHERE $where_sql $order_sql");
if (!empty($params)) {
    $stmt_list->bind_param($types, ...$params);
}
$stmt_list->execute();

// Use dedicated $ap_result so header.php will NOT overwrite it!
$ap_result = $stmt_list->get_result();
$ap_rows = [];
if ($ap_result) {
    while ($r = $ap_result->fetch_assoc()) {
        if ($tat_filter !== '') {
            $t_val = calculateTAT($r['date'] ?? '', $r['dispatch_date'] ?? '');
            if ($t_val === '') continue;
            $t_days = (int)$t_val;
            if ($tat_filter === '0-2' && $t_days > 2) continue;
            if ($tat_filter === '3-5' && ($t_days < 3 || $t_days > 5)) continue;
            if ($tat_filter === '5+' && $t_days <= 5) continue;
        }
        $ap_rows[] = $r;
    }
}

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
        html body select.form-select.remark-select-plain,
        html body table select.remark-select-plain {
            background-color: #ffffff !important;
            color: #212529 !important;
            border-color: #ced4da !important;
        }
        html body input.form-control.article-priority-red,
        html body table input.article-priority-red,
        .article-priority-red {
            background-color: #dc3545 !important;
            color: #ffffff !important;
            border-color: #b02a37 !important;
            font-weight: 700 !important;
        }
        .article-priority-red::placeholder {
            color: rgba(255, 255, 255, 0.75) !important;
        }
    </style>
<?php
require_once __DIR__ . '/../uq_assign_cell_helper.php';
renderUqAssignAssets();
?>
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
                    <label class="form-label small fw-semibold text-muted mb-1">Search Client / Journal / Article</label>
                    <input type="text" name="search" class="form-control form-control-sm" placeholder="Search by Client / Journal / Article..." value="<?= h($search) ?>">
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
                    <label class="form-label small fw-semibold text-muted mb-1">Journal / Article</label>
                    <select name="mail_subject_filter" class="form-select form-select-sm">
                        <option value="">All Journal / Article</option>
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
                    <label class="form-label small fw-semibold text-muted mb-1">From Date</label>
                    <input type="date" name="from_date" value="<?= h($from_date) ?>" class="form-control form-control-sm">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold text-muted mb-1">To Date</label>
                    <input type="date" name="to_date" value="<?= h($to_date) ?>" class="form-control form-control-sm">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold text-muted mb-1">Sort By</label>
                    <div class="d-flex gap-1">
                        <select name="sort" class="form-select form-select-sm">
                            <option value="id" <?= ($sort === 'id') ? 'selected' : '' ?>>Created Date</option>
                            <option value="date" <?= ($sort === 'date') ? 'selected' : '' ?>>Date</option>
                            <option value="dispatch_date" <?= ($sort === 'dispatch_date') ? 'selected' : '' ?>>Dispatch Date</option>
                            <option value="client" <?= ($sort === 'client') ? 'selected' : '' ?>>Client</option>
                        </select>
                        <select name="dir" class="form-select form-select-sm" style="width: 72px; flex-shrink: 0;">
                            <option value="DESC" <?= ($dir === 'DESC') ? 'selected' : '' ?>>DESC</option>
                            <option value="ASC" <?= ($dir === 'ASC') ? 'selected' : '' ?>>ASC</option>
                        </select>
                    </div>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold text-muted mb-1">TAT</label>
                    <select name="tat_filter" class="form-select form-select-sm">
                        <option value="">All TAT</option>
                        <option value="0-2" <?= ($tat_filter === '0-2') ? 'selected' : '' ?>>0 - 2 Days (On Time)</option>
                        <option value="3-5" <?= ($tat_filter === '3-5') ? 'selected' : '' ?>>3 - 5 Days (Warning)</option>
                        <option value="5+" <?= ($tat_filter === '5+') ? 'selected' : '' ?>>&gt; 5 Days (Delayed)</option>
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
                            <th>Journal / Article</th>
                            <th>Article Count</th>
                            <th>Process</th>
                            <th>Note</th>
                            <th style="min-width: 170px;">Process Members</th>
                            <th>Supplements</th>
                            <th style="min-width: 170px;">IMG Members</th>
                            <th style="min-width: 170px;">IMG Members 2 (AP)</th>
                            <th style="min-width: 170px;">FM Members</th>
                            <th style="min-width: 170px;">TBL Members</th>
                            <th style="min-width: 170px;">REF Members</th>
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
                        <?php if (!empty($ap_rows)): ?>
                            <?php
                                $ap_pause_map = loadStagePauseMap($mysqli, 'ap');
                                $ap_member_status_map = apLoadMemberStatusesMap($mysqli);
                                $buildApMemberItems = function($rowId, $stage, $rawMembers, $fallbackStatus) use ($tms, $img_tms, $ap_member_status_map, $ap_pause_map) {
                                    $list = apParseMemberList($rawMembers);
                                    $memberList = ($stage === 'img_member') ? $img_tms : $tms;
                                    $items = [];
                                    foreach ($list as $mu) {
                                        $mn = uqResolveDisplayName($mu, $memberList);
                                        $mst = apGetMemberStageStatus($ap_member_status_map, $rowId, $stage, $mu, $fallbackStatus);
                                        $pKey = $stage . ':' . strtolower($mu);
                                        $isPaused = !empty($ap_pause_map[(int)$rowId][$pKey]) || (!empty($ap_pause_map[(int)$rowId][$stage]) && count($list) === 1);
                                        $muEsc = htmlspecialchars($mu, ENT_QUOTES, 'UTF-8');
                                        $items[] = [
                                            'username'      => $mu,
                                            'name'          => $mn,
                                            'status'        => $mst,
                                            'is_paused'     => $isPaused,
                                            'ip_onchange'   => "uqApToggleStatus(this, " . (int)$rowId . ", '$stage', 'In Progress', '$muEsc')",
                                            'done_onchange' => "uqApToggleStatus(this, " . (int)$rowId . ", '$stage', 'Completed', '$muEsc')",
                                            'pause_onclick' => "uqApTogglePause(this, " . (int)$rowId . ", '$stage', '$muEsc')",
                                        ];
                                    }
                                    return $items;
                                };
                            ?>
                            <?php foreach ($ap_rows as $row): ?>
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

                                    <!-- 3. Journal / Article (Editable) -->
                                    <td>
                                        <input type="text" class="form-control form-control-sm editable-input" style="min-width: 150px; text-align: left !important;"
                                               value="<?= h($row['mail_subject'] ?? '') ?>" 
                                               placeholder="Journal / Article"
                                               onchange="updateField(<?= $row['id'] ?>, 'mail_subject', this.value)">
                                    </td>

                                    <!-- 4. Article Count (Editable, updates jobs.word_count) -->
                                    <td class="align-middle text-center">
                                        <input type="number" min="0" class="form-control form-control-sm editable-input text-center" style="width: 80px; margin: 0 auto;"
                                               value="<?= !empty($row['article_count']) ? (int)$row['article_count'] : 0 ?>"
                                               onchange="updateField(<?= $row['id'] ?>, 'article_count', this.value)">
                                    </td>

                                    <!-- 5. Process (Dropdown) -->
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

                                    <!-- 9. Note (Editable) -->
                                    <td>
                                        <input type="text" class="form-control form-control-sm editable-input" style="width: 120px; text-align: left !important;"
                                               value="<?= h($row['note'] ?? '') ?>" 
                                               placeholder="Note..."
                                               onchange="updateField(<?= $row['id'] ?>, 'note', this.value)">
                                    </td>

                                    <!-- 8c. Process Members (Multi-Select Assign Cell, after Note) -->
                                    <?php 
                                        $p_member = trim($row['process_member'] ?? '');
                                        $p_st = $row['process_status'] ?? 'Need to Assign';
                                        $p_items = $buildApMemberItems($row['id'], 'process', $p_member, $p_st);
                                        $p_single_st = (count($p_items) === 1) ? $p_items[0]['status'] : $p_st;
                                        $p_single_paused = (count($p_items) === 1) ? $p_items[0]['is_paused'] : false;
                                        $p_single_u = (count($p_items) === 1) ? htmlspecialchars($p_items[0]['username'], ENT_QUOTES, 'UTF-8') : '';
                                        $p_state_cls = getUqAssignCellStateClass($p_member, $p_single_st);
                                    ?>
                                    <td class="assignment-cell uq-assign-cell <?= $p_state_cls ?>" data-stage="process" data-id="<?= $row['id'] ?>">
                                        <?= renderUqAssignCellInner([
                                            'assigned_user'    => $p_member,
                                            'status'           => $p_single_st,
                                            'is_tl_or_subtl'   => $is_tl_or_subtl,
                                            'current_username' => $current_username,
                                            'tms'              => $tms,
                                            'select_class'     => 'assign-select process-select-' . $row['id'],
                                            'assign_onchange'  => "assignTM(" . $row['id'] . ", 'process', this.value, this)",
                                            'ip_onchange'      => "uqApToggleStatus(this, " . $row['id'] . ", 'process', 'In Progress', '" . $p_single_u . "')",
                                            'done_onchange'    => "uqApToggleStatus(this, " . $row['id'] . ", 'process', 'Completed', '" . $p_single_u . "')",
                                            'placeholder'      => 'Select Process TM',
                                            'completed_clean'  => true,
                                            'allow_self_assign' => true,
                                            'show_all_members' => true,
                                            'multi_select'     => true,
                                            'row_id'           => (int)$row['id'],
                                            'stage'            => 'process',
                                            'multi_assign_fn'  => 'assignMultiTM',
                                            'show_pause_btn'   => true,
                                            'is_paused'        => $p_single_paused,
                                            'pause_onclick'    => "uqApTogglePause(this, " . $row['id'] . ", 'process', '" . $p_single_u . "')",
                                            'member_items'     => $p_items,
                                        ]) ?>
                                    </td>

                                    <!-- 7. Supplements (Multi-Select Dropdown) -->
                                    <?php
                                        $supp_selected = array_values(array_filter(array_map('trim', explode(',', (string)($row['supplements'] ?? '')))));
                                        $supp_label = !empty($supp_selected) ? implode(', ', $supp_selected) : 'Select';
                                    ?>
                                    <td>
                                        <div class="supp-multi-wrap">
                                            <button type="button" class="form-select form-select-sm editable-input text-start text-truncate"
                                                    style="width: 115px;" onclick="toggleSuppMenu(event, <?= $row['id'] ?>)"
                                                    id="suppBtn_<?= $row['id'] ?>" title="<?= h($supp_label) ?>">
                                                <?= h($supp_label) ?>
                                            </button>
                                            <div id="suppMenu_<?= $row['id'] ?>" class="supp-multi-menu bg-white border rounded shadow-sm p-2"
                                                 style="display: none; position: fixed; z-index: 99999; min-width: 135px; font-size: 0.78rem;"
                                                 onclick="event.stopPropagation()">
                                                <?php foreach ($SUPPLEMENTS_OPTIONS as $s):
                                                    $is_chk = in_array($s, $supp_selected, true);
                                                ?>
                                                    <label class="d-flex align-items-center gap-2 px-2 py-1 rounded mb-1" style="cursor: pointer;">
                                                        <input type="checkbox" class="form-check-input m-0 supp-chk-<?= $row['id'] ?>"
                                                               value="<?= h($s) ?>" <?= $is_chk ? 'checked' : '' ?>
                                                               onchange="updateMultiSupplements(<?= $row['id'] ?>)">
                                                        <span><?= h($s) ?></span>
                                                    </label>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    </td>

                                    <!-- 7b. IMG Members (Multi-Select Assign Cell) -->
                                    <?php 
                                        $img_m = trim($row['img_member'] ?? '');
                                        $img_st = $row['img_member_status'] ?? 'Need to Assign';
                                        $img_items = $buildApMemberItems($row['id'], 'img_member', $img_m, $img_st);
                                        $img_single_st = (count($img_items) === 1) ? $img_items[0]['status'] : $img_st;
                                        $img_single_paused = (count($img_items) === 1) ? $img_items[0]['is_paused'] : false;
                                        $img_single_u = (count($img_items) === 1) ? htmlspecialchars($img_items[0]['username'], ENT_QUOTES, 'UTF-8') : '';
                                        $img_state_cls = getUqAssignCellStateClass($img_m, $img_single_st);
                                    ?>
                                    <td class="assignment-cell uq-assign-cell <?= $img_state_cls ?>" data-stage="img_member" data-id="<?= $row['id'] ?>">
                                        <?= renderUqAssignCellInner([
                                            'assigned_user'    => $img_m,
                                            'status'           => $img_single_st,
                                            'is_tl_or_subtl'   => $is_tl_or_subtl,
                                            'current_username' => $current_username,
                                            'tms'              => $img_tms,
                                            'select_class'     => 'assign-select img-member-select-' . $row['id'],
                                            'assign_onchange'  => "assignTM(" . $row['id'] . ", 'img_member', this.value, this)",
                                            'ip_onchange'      => "uqApToggleStatus(this, " . $row['id'] . ", 'img_member', 'In Progress', '" . $img_single_u . "')",
                                            'done_onchange'    => "uqApToggleStatus(this, " . $row['id'] . ", 'img_member', 'Completed', '" . $img_single_u . "')",
                                            'placeholder'                => 'Select IMG TM',
                                            'completed_clean'            => true,
                                            'allow_self_assign'          => true,
                                            'only_assigned_can_complete' => true,
                                            'multi_select'               => true,
                                            'row_id'                     => (int)$row['id'],
                                            'stage'                      => 'img_member',
                                            'multi_assign_fn'            => 'assignMultiTM',
                                            'show_pause_btn'             => true,
                                            'is_paused'                  => $img_single_paused,
                                            'pause_onclick'              => "uqApTogglePause(this, " . $row['id'] . ", 'img_member', '" . $img_single_u . "')",
                                            'member_items'               => $img_items,
                                        ]) ?>
                                    </td>

                                    <!-- 7c. IMG Member 2 - AP Team (Multi-Select Assign Cell) -->
                                    <?php 
                                        $img2_m = trim($row['img_member_2'] ?? '');
                                        $img2_st = $row['img_member_status_2'] ?? 'Need to Assign';
                                        $img2_items = $buildApMemberItems($row['id'], 'img_member_2', $img2_m, $img2_st);
                                        $img2_single_st = (count($img2_items) === 1) ? $img2_items[0]['status'] : $img2_st;
                                        $img2_single_paused = (count($img2_items) === 1) ? $img2_items[0]['is_paused'] : false;
                                        $img2_single_u = (count($img2_items) === 1) ? htmlspecialchars($img2_items[0]['username'], ENT_QUOTES, 'UTF-8') : '';
                                        $img2_state_cls = getUqAssignCellStateClass($img2_m, $img2_single_st);
                                    ?>
                                    <td class="assignment-cell uq-assign-cell <?= $img2_state_cls ?>" data-stage="img_member_2" data-id="<?= $row['id'] ?>">
                                        <?= renderUqAssignCellInner([
                                            'assigned_user'    => $img2_m,
                                            'status'           => $img2_single_st,
                                            'is_tl_or_subtl'   => $is_tl_or_subtl,
                                            'current_username' => $current_username,
                                            'tms'              => $tms,
                                            'select_class'     => 'assign-select img-member-2-select-' . $row['id'],
                                            'assign_onchange'  => "assignTM(" . $row['id'] . ", 'img_member_2', this.value, this)",
                                            'ip_onchange'      => "uqApToggleStatus(this, " . $row['id'] . ", 'img_member_2', 'In Progress', '" . $img2_single_u . "')",
                                            'done_onchange'    => "uqApToggleStatus(this, " . $row['id'] . ", 'img_member_2', 'Completed', '" . $img2_single_u . "')",
                                            'placeholder'                => 'Select AP TM',
                                            'completed_clean'            => true,
                                            'allow_self_assign'          => true,
                                            'show_all_members'           => true,
                                            'multi_select'               => true,
                                            'row_id'                     => (int)$row['id'],
                                            'stage'                      => 'img_member_2',
                                            'multi_assign_fn'            => 'assignMultiTM',
                                            'show_pause_btn'             => true,
                                            'is_paused'                  => $img2_single_paused,
                                            'pause_onclick'              => "uqApTogglePause(this, " . $row['id'] . ", 'img_member_2', '" . $img2_single_u . "')",
                                            'member_items'               => $img2_items,
                                        ]) ?>
                                    </td>

                                    <!-- 8. FM Members (Multi-Select Assign Cell) -->
                                    <?php 
                                        $fm_member = trim($row['fm_member'] ?? '');
                                        $fm_st = $row['fm_status'] ?? 'Need to Assign';
                                        $fm_items = $buildApMemberItems($row['id'], 'fm', $fm_member, $fm_st);
                                        $fm_single_st = (count($fm_items) === 1) ? $fm_items[0]['status'] : $fm_st;
                                        $fm_single_paused = (count($fm_items) === 1) ? $fm_items[0]['is_paused'] : false;
                                        $fm_single_u = (count($fm_items) === 1) ? htmlspecialchars($fm_items[0]['username'], ENT_QUOTES, 'UTF-8') : '';
                                        $fm_state_cls = getUqAssignCellStateClass($fm_member, $fm_single_st);
                                    ?>
                                    <td class="assignment-cell uq-assign-cell <?= $fm_state_cls ?>" data-stage="fm" data-id="<?= $row['id'] ?>">
                                        <?= renderUqAssignCellInner([
                                            'assigned_user'    => $fm_member,
                                            'status'           => $fm_single_st,
                                            'is_tl_or_subtl'   => $is_tl_or_subtl,
                                            'current_username' => $current_username,
                                            'tms'              => $tms,
                                            'select_class'     => 'assign-select fm-select-' . $row['id'],
                                            'assign_onchange'  => "assignTM(" . $row['id'] . ", 'fm', this.value, this)",
                                            'ip_onchange'      => "uqApToggleStatus(this, " . $row['id'] . ", 'fm', 'In Progress', '" . $fm_single_u . "')",
                                            'done_onchange'    => "uqApToggleStatus(this, " . $row['id'] . ", 'fm', 'Completed', '" . $fm_single_u . "')",
                                            'placeholder'      => 'Select FM TM',
                                            'completed_clean'  => true,
                                            'allow_self_assign' => true,
                                            'show_all_members' => true,
                                            'multi_select'     => true,
                                            'row_id'           => (int)$row['id'],
                                            'stage'            => 'fm',
                                            'multi_assign_fn'  => 'assignMultiTM',
                                            'show_pause_btn'   => true,
                                            'is_paused'        => $fm_single_paused,
                                            'pause_onclick'    => "uqApTogglePause(this, " . $row['id'] . ", 'fm', '" . $fm_single_u . "')",
                                            'member_items'     => $fm_items,
                                        ]) ?>
                                    </td>

                                    <!-- 8b. TBL (Multi-Select Assign Cell) -->
                                    <?php 
                                        $tbl_member = trim($row['tbl_member'] ?? '');
                                        $tbl_st = $row['tbl_status'] ?? 'Need to Assign';
                                        $tbl_items = $buildApMemberItems($row['id'], 'tbl', $tbl_member, $tbl_st);
                                        $tbl_single_st = (count($tbl_items) === 1) ? $tbl_items[0]['status'] : $tbl_st;
                                        $tbl_single_paused = (count($tbl_items) === 1) ? $tbl_items[0]['is_paused'] : false;
                                        $tbl_single_u = (count($tbl_items) === 1) ? htmlspecialchars($tbl_items[0]['username'], ENT_QUOTES, 'UTF-8') : '';
                                        $tbl_state_cls = getUqAssignCellStateClass($tbl_member, $tbl_single_st);
                                    ?>
                                    <td class="assignment-cell uq-assign-cell <?= $tbl_state_cls ?>" data-stage="tbl" data-id="<?= $row['id'] ?>">
                                        <?= renderUqAssignCellInner([
                                            'assigned_user'    => $tbl_member,
                                            'status'           => $tbl_single_st,
                                            'is_tl_or_subtl'   => $is_tl_or_subtl,
                                            'current_username' => $current_username,
                                            'tms'              => $tms,
                                            'select_class'     => 'assign-select tbl-select-' . $row['id'],
                                            'assign_onchange'  => "assignTM(" . $row['id'] . ", 'tbl', this.value, this)",
                                            'ip_onchange'      => "uqApToggleStatus(this, " . $row['id'] . ", 'tbl', 'In Progress', '" . $tbl_single_u . "')",
                                            'done_onchange'    => "uqApToggleStatus(this, " . $row['id'] . ", 'tbl', 'Completed', '" . $tbl_single_u . "')",
                                            'placeholder'      => 'Select TBL TM',
                                            'completed_clean'  => true,
                                            'allow_self_assign' => true,
                                            'show_all_members' => true,
                                            'multi_select'     => true,
                                            'row_id'           => (int)$row['id'],
                                            'stage'            => 'tbl',
                                            'multi_assign_fn'  => 'assignMultiTM',
                                            'show_pause_btn'   => true,
                                            'is_paused'        => $tbl_single_paused,
                                            'pause_onclick'    => "uqApTogglePause(this, " . $row['id'] . ", 'tbl', '" . $tbl_single_u . "')",
                                            'member_items'     => $tbl_items,
                                        ]) ?>
                                    </td>

                                    <!-- 8c. REF (Multi-Select Assign Cell) -->
                                    <?php 
                                        $ref_member = trim($row['ref_member'] ?? '');
                                        $ref_st = $row['ref_status'] ?? 'Need to Assign';
                                        $ref_items = $buildApMemberItems($row['id'], 'ref', $ref_member, $ref_st);
                                        $ref_single_st = (count($ref_items) === 1) ? $ref_items[0]['status'] : $ref_st;
                                        $ref_single_paused = (count($ref_items) === 1) ? $ref_items[0]['is_paused'] : false;
                                        $ref_single_u = (count($ref_items) === 1) ? htmlspecialchars($ref_items[0]['username'], ENT_QUOTES, 'UTF-8') : '';
                                        $ref_state_cls = getUqAssignCellStateClass($ref_member, $ref_single_st);
                                    ?>
                                    <td class="assignment-cell uq-assign-cell <?= $ref_state_cls ?>" data-stage="ref" data-id="<?= $row['id'] ?>">
                                        <?= renderUqAssignCellInner([
                                            'assigned_user'    => $ref_member,
                                            'status'           => $ref_single_st,
                                            'is_tl_or_subtl'   => $is_tl_or_subtl,
                                            'current_username' => $current_username,
                                            'tms'              => $tms,
                                            'select_class'     => 'assign-select ref-select-' . $row['id'],
                                            'assign_onchange'  => "assignTM(" . $row['id'] . ", 'ref', this.value, this)",
                                            'ip_onchange'      => "uqApToggleStatus(this, " . $row['id'] . ", 'ref', 'In Progress', '" . $ref_single_u . "')",
                                            'done_onchange'    => "uqApToggleStatus(this, " . $row['id'] . ", 'ref', 'Completed', '" . $ref_single_u . "')",
                                            'placeholder'      => 'Select REF TM',
                                            'completed_clean'  => true,
                                            'allow_self_assign' => true,
                                            'show_all_members' => true,
                                            'multi_select'     => true,
                                            'row_id'           => (int)$row['id'],
                                            'stage'            => 'ref',
                                            'multi_assign_fn'  => 'assignMultiTM',
                                            'show_pause_btn'   => true,
                                            'is_paused'        => $ref_single_paused,
                                            'pause_onclick'    => "uqApTogglePause(this, " . $row['id'] . ", 'ref', '" . $ref_single_u . "')",
                                            'member_items'     => $ref_items,
                                        ]) ?>
                                    </td>

                                    <!-- 10. Path (Editable) -->
                                    <td>
                                        <input type="text" class="form-control form-control-sm editable-input" style="width: 140px; text-align: left !important;"
                                               value="<?= h($row['path'] ?? '') ?>" 
                                               placeholder="Folder/File Path"
                                               onchange="updateField(<?= $row['id'] ?>, 'path', this.value)">
                                    </td>

                                    <!-- 11. Status (Hardcoded Dropdown) -->
                                    <td>
                                        <?php
                                            $curr_row_status = $row['status'] ?? 'Need to Assign';
                                            if (($curr_row_status === 'In Process' || $curr_row_status === '') && empty($row['process_member']) && empty($row['fm_member']) && empty($row['tbl_member']) && empty($row['ref_member']) && empty($row['supplements_member'])) {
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
                                        <select class="form-select form-select-sm editable-input remark-select-plain" style="width: 110px; background-color: #ffffff !important; color: #212529 !important;"
                                                onchange="updateField(<?= $row['id'] ?>, 'remarks', this.value); toggleArticlePriorityColor(<?= $row['id'] ?>, this.value);">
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
                                    <?php
                                        $disp_total_hrs = trim((string)($row['total_hrs'] ?? ''));
                                        if ($disp_total_hrs === '' && !empty($row['start_time']) && $row['start_time'] !== '00:00:00' && !empty($row['end_time']) && $row['end_time'] !== '00:00:00') {
                                            $disp_total_hrs = calculateTotalHrs($row['start_time'], $row['end_time']);
                                        }
                                    ?>
                                    <td>
                                        <input type="text" id="total-hrs-<?= $row['id'] ?>" 
                                               class="form-control form-control-sm editable-input text-center bg-light" style="width: 65px;"
                                               value="<?= h($disp_total_hrs) ?>" 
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
                            <?php endforeach; ?>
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
        function toggleSuppMenu(e, id) {
            e.stopPropagation();
            const menu = document.getElementById('suppMenu_' + id);
            const btn = document.getElementById('suppBtn_' + id);
            if (!menu || !btn) return;
            const isOpen = menu.style.display === 'block';
            document.querySelectorAll('.supp-multi-menu').forEach(m => { m.style.display = 'none'; });
            if (!isOpen) {
                const rect = btn.getBoundingClientRect();
                menu.style.left = rect.left + 'px';
                menu.style.top = (rect.bottom + 4) + 'px';
                menu.style.display = 'block';
            }
        }

        document.addEventListener('click', function() {
            document.querySelectorAll('.supp-multi-menu').forEach(m => { m.style.display = 'none'; });
        });

        function updateMultiSupplements(id) {
            const chks = document.querySelectorAll('.supp-chk-' + id + ':checked');
            const vals = Array.from(chks).map(c => c.value.trim()).filter(Boolean);
            const joined = vals.join(', ');
            const btn = document.getElementById('suppBtn_' + id);
            if (btn) {
                btn.textContent = joined || 'Select';
                btn.title = joined || 'Select';
            }
            updateField(id, 'supplements', joined);
        }

        function toggleArticlePriorityColor(rowId, remarkVal) {
            const artEl = document.getElementById('article-input-' + rowId);
            if (!artEl) return;
            const prioritySet = ['urgent', 'send today', 'client priority', 'before 11 am', 'before 1 pm', 'before 5 pm'];
            if (prioritySet.includes(String(remarkVal || '').trim().toLowerCase())) {
                artEl.classList.add('article-priority-red');
                artEl.style.setProperty('background-color', '#dc3545', 'important');
                artEl.style.setProperty('color', '#ffffff', 'important');
                artEl.style.setProperty('border-color', '#b02a37', 'important');
                artEl.style.setProperty('font-weight', '700', 'important');
            } else {
                artEl.classList.remove('article-priority-red');
                artEl.style.removeProperty('background-color');
                artEl.style.removeProperty('color');
                artEl.style.removeProperty('border-color');
                artEl.style.removeProperty('font-weight');
            }
        }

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

        // Multi-Select TM Assignment via AJAX
        window.assignMultiTM = function(id, type, assignedTo, displayNames, cell) {
            const isUnassign = (assignedTo === '__UNASSIGN__');
            if (!isUnassign && !assignedTo) return;
            const isTlOrSubtl = <?= $is_tl_or_subtl ? 'true' : 'false' ?>;
            if (isUnassign && !isTlOrSubtl) {
                if (typeof showNotification === 'function') showNotification('warning', 'Only SubTL and Team Lead have access to unassign members.');
                return;
            }
            const sendVal = isUnassign ? '' : assignedTo;
            showLoading();
            fetch('ap_assign.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `ajax=quick_assign&id=${id}&type=${encodeURIComponent(type)}&assigned_to=${encodeURIComponent(sendVal)}`
            })
            .then(res => res.json())
            .then(data => {
                hideLoading();
                if (data.success) {
                    if (isUnassign) {
                        if (typeof showNotification === 'function') showNotification('success', 'Member unassigned successfully!');
                        if (cell) uqResetCellToUnassigned(cell);
                        return;
                    }
                    if (typeof showNotification === 'function') showNotification('success', 'Assigned successfully!');
                    if (type === 'img_member' || (assignedTo && assignedTo.includes(','))) {
                        location.reload();
                        return;
                    }
                    if (cell) {
                        const currSt = uqGetCellPrevState(cell);
                        const nextSt = (currSt === 'Need to Assign') ? 'Assigned' : currSt;
                        uqOnMemberAssigned(
                            cell,
                            assignedTo,
                            displayNames || assignedTo,
                            true,
                            nextSt,
                            `uqApToggleStatus(this, ${id}, '${type}', 'In Progress')`,
                            `uqApToggleStatus(this, ${id}, '${type}', 'Completed')`,
                            true,
                            `uqApTogglePause(this, ${id}, '${type}')`
                        );
                    } else {
                        location.reload();
                    }
                } else {
                    if (typeof showNotification === 'function') showNotification('danger', data.message || 'Assignment failed');
                    else alert('Error: ' + data.message);
                }
            })
            .catch(() => { hideLoading(); });
        };

        // Pause / Resume Timer for AP Assign
        function uqApTogglePause(btn, id, stage, member = '') {
            if (!btn) return;
            btn.disabled = true;
            fetch('ap_assign.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `ajax=toggle_pause&id=${id}&stage=${encodeURIComponent(stage)}&member=${encodeURIComponent(member)}`
            })
            .then(res => res.json())
            .then(data => {
                btn.disabled = false;
                if (data.success) {
                    const isPaused = (parseInt(data.is_paused, 10) === 1);
                    btn.setAttribute('data-paused', isPaused ? '1' : '0');
                    btn.classList.toggle('is-paused', isPaused);
                    btn.title = isPaused ? 'Paused - Click to Resume' : 'Pause Timer';
                    btn.innerHTML = `<i class="fas ${isPaused ? 'fa-play' : 'fa-pause'}"></i>`;
                    const scope = btn.closest('.uq-multi-member-row') || btn.closest('td.uq-assign-cell');
                    const doneChk = scope ? scope.querySelector('.uq-chk-done') : null;
                    if (doneChk) {
                        doneChk.disabled = isPaused;
                        doneChk.style.cursor = isPaused ? 'not-allowed' : 'pointer';
                        doneChk.style.opacity = isPaused ? '0.55' : '1';
                        const lbl = doneChk.closest('label');
                        if (lbl) lbl.title = isPaused ? 'Paused - Resume first before marking Completed' : 'Completed (records End Time)';
                    }
                    if (typeof showNotification === 'function') showNotification('info', isPaused ? 'Timer paused.' : 'Timer resumed.');
                } else {
                    if (typeof showNotification === 'function') showNotification('danger', data.message || 'Failed to toggle pause.');
                }
            })
            .catch(() => {
                btn.disabled = false;
                if (typeof showNotification === 'function') showNotification('danger', 'Network error toggling pause.');
            });
        }

        // Checkbox Status Toggle for AP Assign
        function uqApToggleStatus(chk, id, stage, targetStatus, member = '') {
            const cell = chk.closest('td.uq-assign-cell');
            const mRow = chk.closest('.uq-multi-member-row');
            const scope = mRow || cell;
            const prevState = mRow
                ? (mRow.classList.contains('uq-row-completed') ? 'Completed' : (mRow.classList.contains('uq-row-inprogress') ? 'In Progress' : 'Assigned'))
                : uqGetCellPrevState(cell);
            const pauseBtn = scope ? scope.querySelector('.uq-btn-pause') : null;
            if (targetStatus === 'Completed' && chk.checked && pauseBtn && pauseBtn.getAttribute('data-paused') === '1') {
                chk.checked = false;
                if (typeof showNotification === 'function') showNotification('warning', 'Task is paused. Please resume it first before marking as Completed.');
                return;
            }
            let newStatus = targetStatus;
            if (targetStatus === 'In Progress') {
                newStatus = chk.checked ? 'In Progress' : 'Need to Assign';
            } else if (targetStatus === 'Completed') {
                newStatus = chk.checked ? 'Completed' : 'In Progress';
            }

            const applyScopeState = (st) => {
                if (mRow) {
                    const ipC = mRow.querySelector('.uq-chk-ip');
                    const dnC = mRow.querySelector('.uq-chk-done');
                    if (ipC) ipC.checked = (st === 'In Progress' || st === 'Completed');
                    if (dnC) dnC.checked = (st === 'Completed');
                    mRow.classList.remove('uq-row-assigned', 'uq-row-inprogress', 'uq-row-completed');
                    mRow.classList.add(st === 'Completed' ? 'uq-row-completed' : (st === 'In Progress' ? 'uq-row-inprogress' : 'uq-row-assigned'));
                } else {
                    uqSyncCheckboxesFromState(cell, st);
                }
            };

            applyScopeState(newStatus);
            const ipChk = scope ? scope.querySelector('.uq-chk-ip') : null;
            const doneChk = scope ? scope.querySelector('.uq-chk-done') : null;
            if (ipChk) ipChk.disabled = true;
            if (doneChk) doneChk.disabled = true;

            fetch('ap_assign.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `ajax=update_status&id=${id}&stage=${encodeURIComponent(stage)}&status=${encodeURIComponent(newStatus)}&member=${encodeURIComponent(member)}`
            })
            .then(res => res.json())
            .then(data => {
                if (ipChk) ipChk.disabled = false;
                if (doneChk) doneChk.disabled = false;
                if (data.success) {
                    if (typeof showNotification === 'function') showNotification('success', 'Status updated successfully!');
                    if (data.start_time !== undefined) {
                        const stEl = document.getElementById(`start-time-${id}`);
                        if (stEl && data.start_time) stEl.value = data.start_time;
                    }
                    if (data.end_time !== undefined) {
                        const etEl = document.getElementById(`end-time-${id}`);
                        if (etEl && data.end_time) etEl.value = data.end_time;
                    }
                    if (data.total_hrs !== undefined) {
                        const hrsEl = document.getElementById(`total-hrs-${id}`);
                        if (hrsEl && data.total_hrs) hrsEl.value = data.total_hrs;
                    }
                    if (pauseBtn) {
                        pauseBtn.disabled = (newStatus !== 'In Progress');
                        if (newStatus !== 'In Progress') {
                            pauseBtn.setAttribute('data-paused', '0');
                            pauseBtn.classList.remove('is-paused');
                            pauseBtn.innerHTML = '<i class="fas fa-pause"></i>';
                            pauseBtn.title = 'Start In Progress first to Pause';
                        } else {
                            pauseBtn.title = 'Pause Timer';
                        }
                    }
                    if (!mRow && newStatus === 'Completed' && cell) {
                        const sel = cell.querySelector('select.assign-select');
                        const assignedId = sel ? (sel.getAttribute('data-assigned') || '') : '';
                        const nameEl = cell.querySelector('.uq-tm-name');
                        const dispName = nameEl ? nameEl.textContent.trim() : assignedId;
                        uqSetCompletedCleanView(cell, dispName, assignedId, <?= $is_tl_or_subtl ? 'true' : 'false' ?>);
                    }
                } else {
                    applyScopeState(prevState);
                    if (typeof showNotification === 'function') showNotification('danger', data.message || 'Error updating status');
                }
            }).catch(() => {
                if (ipChk) ipChk.disabled = false;
                if (doneChk) doneChk.disabled = false;
                applyScopeState(prevState);
            });
        }

        // TM Assignment via AJAX
        function assignTM(id, type, assignedTo, selectElement = null) {
            const isUnassign = (assignedTo === '__UNASSIGN__');
            if (!isUnassign && !assignedTo) return;
            const isTlOrSubtl = <?= $is_tl_or_subtl ? 'true' : 'false' ?>;
            if (isUnassign && !isTlOrSubtl) {
                if (typeof showNotification === 'function') showNotification('warning', 'Only SubTL and Team Lead have access to unassign members.');
                if (selectElement) {
                    selectElement.value = selectElement.getAttribute('data-assigned') || '';
                    uqCloseAssignDropdown(selectElement);
                }
                return;
            }
            const sendVal = isUnassign ? '' : assignedTo;
            showLoading();
            fetch('ap_assign.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `ajax=quick_assign&id=${id}&type=${type}&assigned_to=${encodeURIComponent(sendVal)}`
            })
            .then(res => res.json())
            .then(data => {
                hideLoading();
                if (data.success) {
                    if (isUnassign) {
                        if (typeof showNotification === 'function') showNotification('success', 'Member unassigned successfully!');
                        if (selectElement) {
                            const cell = selectElement.closest('td.uq-assign-cell');
                            if (cell) uqResetCellToUnassigned(cell);
                        }
                        return;
                    }
                    if (selectElement) {
                        const cell = selectElement.closest('td.uq-assign-cell');
                        const selectedOpt = selectElement.options[selectElement.selectedIndex];
                        const tmName = selectedOpt ? (selectedOpt.getAttribute('data-name') || selectedOpt.textContent || assignedTo).trim() : assignedTo;
                        if (cell) {
                            const currSt = uqGetCellPrevState(cell);
                            const nextSt = (currSt === 'Need to Assign') ? 'Assigned' : currSt;
                            const currentUsername = <?= json_encode($current_username) ?>;
                            const canUpdateStatus = (type === 'img_member') ? (assignedTo.toLowerCase() === currentUsername.toLowerCase()) : true;
                            uqOnMemberAssigned(
                                cell,
                                assignedTo,
                                tmName,
                                isTlOrSubtl,
                                nextSt,
                                `uqApToggleStatus(this, ${id}, '${type}', 'In Progress')`,
                                `uqApToggleStatus(this, ${id}, '${type}', 'Completed')`,
                                canUpdateStatus
                            );
                        }
                    } else {
                        location.reload();
                    }
                } else {
                    if (typeof showNotification === 'function') showNotification('danger', data.message || 'Assignment failed');
                    else alert('Error: ' + data.message);
                }
            })
            .catch(() => { hideLoading(); });
        }

        // Multi-Select TM Assignment via AJAX
        window.assignMultiTM = function(id, type, assignedTo, displayNames, cell) {
            const isUnassign = (assignedTo === '__UNASSIGN__');
            if (!isUnassign && !assignedTo) return;
            const isTlOrSubtl = <?= $is_tl_or_subtl ? 'true' : 'false' ?>;
            if (isUnassign && !isTlOrSubtl) {
                if (typeof showNotification === 'function') showNotification('warning', 'Only SubTL and Team Lead have access to unassign members.');
                return;
            }
            const sendVal = isUnassign ? '' : assignedTo;
            showLoading();
            fetch('ap_assign.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `ajax=quick_assign&id=${id}&type=${encodeURIComponent(type)}&assigned_to=${encodeURIComponent(sendVal)}`
            })
            .then(res => res.json())
            .then(data => {
                hideLoading();
                if (data.success) {
                    if (isUnassign) {
                        if (typeof showNotification === 'function') showNotification('success', 'Member unassigned successfully!');
                        if (cell) uqResetCellToUnassigned(cell);
                        return;
                    }
                    if (typeof showNotification === 'function') showNotification('success', 'Assigned successfully!');
                    if (type === 'img_member' || (assignedTo && assignedTo.includes(','))) {
                        location.reload();
                        return;
                    }
                    if (cell) {
                        const currSt = uqGetCellPrevState(cell);
                        const nextSt = (currSt === 'Need to Assign') ? 'Assigned' : currSt;
                        uqOnMemberAssigned(
                            cell,
                            assignedTo,
                            displayNames || assignedTo,
                            true,
                            nextSt,
                            `uqApToggleStatus(this, ${id}, '${type}', 'In Progress')`,
                            `uqApToggleStatus(this, ${id}, '${type}', 'Completed')`,
                            true,
                            `uqApTogglePause(this, ${id}, '${type}')`
                        );
                    } else {
                        location.reload();
                    }
                } else {
                    if (typeof showNotification === 'function') showNotification('danger', data.message || 'Assignment failed');
                    else alert('Error: ' + data.message);
                }
            })
            .catch(() => { hideLoading(); });
        };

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

        // Multi-Select TM Assignment via AJAX
        window.assignMultiTM = function(id, type, assignedTo, displayNames, cell) {
            const isUnassign = (assignedTo === '__UNASSIGN__');
            if (!isUnassign && !assignedTo) return;
            const isTlOrSubtl = <?= $is_tl_or_subtl ? 'true' : 'false' ?>;
            if (isUnassign && !isTlOrSubtl) {
                if (typeof showNotification === 'function') showNotification('warning', 'Only SubTL and Team Lead have access to unassign members.');
                return;
            }
            const sendVal = isUnassign ? '' : assignedTo;
            showLoading();
            fetch('ap_assign.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `ajax=quick_assign&id=${id}&type=${encodeURIComponent(type)}&assigned_to=${encodeURIComponent(sendVal)}`
            })
            .then(res => res.json())
            .then(data => {
                hideLoading();
                if (data.success) {
                    if (isUnassign) {
                        if (typeof showNotification === 'function') showNotification('success', 'Member unassigned successfully!');
                        if (cell) uqResetCellToUnassigned(cell);
                        return;
                    }
                    if (typeof showNotification === 'function') showNotification('success', 'Assigned successfully!');
                    if (type === 'img_member' || (assignedTo && assignedTo.includes(','))) {
                        location.reload();
                        return;
                    }
                    if (cell) {
                        const currSt = uqGetCellPrevState(cell);
                        const nextSt = (currSt === 'Need to Assign') ? 'Assigned' : currSt;
                        uqOnMemberAssigned(
                            cell,
                            assignedTo,
                            displayNames || assignedTo,
                            true,
                            nextSt,
                            `uqApToggleStatus(this, ${id}, '${type}', 'In Progress')`,
                            `uqApToggleStatus(this, ${id}, '${type}', 'Completed')`,
                            true,
                            `uqApTogglePause(this, ${id}, '${type}')`
                        );
                    } else {
                        location.reload();
                    }
                } else {
                    if (typeof showNotification === 'function') showNotification('danger', data.message || 'Assignment failed');
                    else alert('Error: ' + data.message);
                }
            })
            .catch(() => { hideLoading(); });
        };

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
