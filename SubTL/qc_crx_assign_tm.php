<?php
// Start a session if one is not already active
if (session_status() === PHP_SESSION_NONE) {
    session_start();
    if(isset($_SESSION['uid'])) $exeid=$_SESSION['uid'];
}
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require 'db.php';
require_once __DIR__ . '/../stage_pause_helper.php';
require_once __DIR__ . '/../uq_due_date_helper.php';

// Get current user info
$current_user_id = $_SESSION['uid'] ?? 0;
$current_username = $_SESSION['username'] ?? '';
$role_name = $_SESSION['role_name'] ?? '';

// Check if current user is Team Lead or SubTL (Managers can reassign & assign others)
$current_folder = basename(__DIR__);
$is_tl_or_subtl = false;
if ($current_folder === 'Team_Lead' || $current_folder === 'SubTL') {
    $is_tl_or_subtl = true;
    if (isset($_SESSION['role_name']) && $_SESSION['role_name'] === 'TM') {
        $is_tl_or_subtl = false;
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

// --- AUTO FIX DB SCHEMA (For missing time columns) ---
$check_columns = [
    'qc_start_time' => "TIME NULL DEFAULT NULL",
    'qc_end_time' => "TIME NULL DEFAULT NULL",
    'priority' => "VARCHAR(50) NULL DEFAULT NULL",
    'qc_crx_stage' => "VARCHAR(100) NULL DEFAULT NULL",
    'pag_crx_stage' => "VARCHAR(100) NULL DEFAULT NULL",
    'pag_crx_assigned_to' => "VARCHAR(100) NULL DEFAULT NULL",
    'pag_crx_start_time' => "TIME NULL DEFAULT NULL",
    'pag_crx_end_time' => "TIME NULL DEFAULT NULL",
    'pag_crx_count' => "VARCHAR(50) NULL DEFAULT '0'",
    'img_tab_stage' => "VARCHAR(100) NULL DEFAULT NULL",
    'img_crx_stage' => "VARCHAR(100) NULL DEFAULT NULL",
    'tab_crx_stage' => "VARCHAR(100) NULL DEFAULT NULL",
    'is_moved' => "TINYINT(1) NOT NULL DEFAULT 0"
];
foreach ($check_columns as $col => $definition) {
    $check = $mysqli->query("SHOW COLUMNS FROM qc_crx LIKE '$col'");
    if ($check && $check->num_rows == 0) {
        $mysqli->query("ALTER TABLE qc_crx ADD COLUMN $col $definition");
    }
}

// --- AUTO SYNC JOBS FROM JOBS TABLE INTO QC_CRX ---
$mysqli->query("INSERT IGNORE INTO qc_crx (job_id, date, client, journal_issue, article, process, status, created_at, last_updated)
SELECT j.job_id, j.job_date, c.client_name, j.journal_issue, j.article, jm.job_name, 'Need to Assign', NOW(), NOW()
FROM jobs j
JOIN client_master c ON j.client_id = c.client_id
JOIN job_master jm ON j.process_id = jm.job_id
WHERE j.job_id NOT IN (SELECT job_id FROM qc_crx WHERE job_id IS NOT NULL)");

if (isset($_POST['ajax']) && $_POST['ajax'] == 'toggle_pause') {
    header('Content-Type: application/json');
    $qc_id = (int)($_POST['qc_id'] ?? 0);
    $stage = trim((string)($_POST['stage'] ?? ''));
    echo json_encode(handleStagePauseAjax($mysqli, 'qc_crx', $qc_id, $stage, ['pag_crx']));
    exit;
}

// --- START: Status Update AJAX ---
if (isset($_POST['ajax']) && $_POST['ajax'] == 'update_status') {
    header('Content-Type: application/json');
    $qc_id = (int)$_POST['qc_id'];
    $new_status = trim($_POST['status']);

    // Fetch current times
    $get_stat = $mysqli->prepare("SELECT qc_start_time, qc_end_time FROM qc_crx WHERE id = ?");
    $get_stat->bind_param("i", $qc_id);
    $get_stat->execute();
    $curr_data = $get_stat->get_result()->fetch_assoc();
    $get_stat->close();

    // Mandatory Time Validation
    if ($new_status === 'Completed') {
        if (empty($curr_data['qc_start_time']) || empty($curr_data['qc_end_time'])) {
            echo json_encode(['success' => false, 'message' => 'Please fill both QC Start and End Time before marking as Completed.']);
            exit;
        }
    }

    $update_query = ($new_status === 'Completed') 
    ? "UPDATE qc_crx SET status = ?, qc_date = NOW(), last_updated = NOW() WHERE id = ?"
    : "UPDATE qc_crx SET status = ?, last_updated = NOW() WHERE id = ?";
        $stmt = $mysqli->prepare($update_query);
        $stmt->bind_param("si", $new_status, $qc_id);
    
    if ($stmt->execute()) {
        echo json_encode(['success' => true, 'status' => $new_status]);
    } else {
        echo json_encode(['success' => false, 'message' => $mysqli->error]);
    }
    exit;
}
// --- START: Inline Edit AJAX (For Time) ---
if (isset($_POST['ajax']) && $_POST['ajax'] == 'inline_edit') {
    header('Content-Type: application/json');
    $qc_id = (int)$_POST['qc_id'];
    $field = $_POST['field'];
    $val = trim($_POST['value']);
    
    $allowed_fields = ['qc_start_time', 'qc_end_time', 'dispatch_date', 'upload_by', 'path', 'priority', 'qc_crx_stage', 'pag_crx_stage', 'pag_crx_assigned_to', 'pag_crx_start_time', 'pag_crx_end_time', 'img_tab_stage', 'img_crx_stage', 'tab_crx_stage', 'pag_crx_count'];
    if (in_array($field, $allowed_fields)) {
        if ($field === 'pag_crx_assigned_to' && !$is_tl_or_subtl && $val !== '') {
            $chk_stmt = $mysqli->prepare("SELECT pag_crx_assigned_to FROM qc_crx WHERE id = ?");
            $chk_stmt->bind_param("i", $qc_id);
            $chk_stmt->execute();
            $chk_res = $chk_stmt->get_result()->fetch_assoc();
            $chk_stmt->close();
            
            $existing_pag = $chk_res['pag_crx_assigned_to'] ?? '';
            if (!empty($existing_pag)) {
                echo json_encode(['success' => false, 'message' => 'Only SubTL and Team Lead have access to reassign members.']);
                exit;
            }
        }
        if ($val === '') {
            $stmt = $mysqli->prepare("UPDATE qc_crx SET $field = NULL, last_updated = NOW() WHERE id = ?");
            $stmt->bind_param("i", $qc_id);
        } else {
            if ($field === 'qc_crx_stage' && $val === 'Moved') {
                $mysqli->query("UPDATE qc_crx SET is_moved = 1 WHERE id = $qc_id");
            }
            if ($field === 'pag_crx_stage') {
                if (in_array($val, ['PAG_CRX_Compelete', 'Completed', 'Done']) && isStagePaused($mysqli, 'qc_crx', $qc_id, 'pag_crx')) {
                    echo json_encode(['success' => false, 'message' => 'Please resume the task before marking it as Completed.']);
                    exit;
                }
                if (in_array($val, ['PAG_CRX_Compelete', 'Completed', 'Done'])) {
                    $stmt = $mysqli->prepare("UPDATE qc_crx SET pag_crx_stage = ?, pag_crx_start_time = COALESCE(NULLIF(pag_crx_start_time, '00:00:00'), CURTIME()), pag_crx_end_time = CURTIME(), last_updated = NOW() WHERE id = ?");
                } elseif ($val === 'PAG_CRX' || $val === 'In Progress') {
                    $stmt = $mysqli->prepare("UPDATE qc_crx SET pag_crx_stage = ?, pag_crx_start_time = COALESCE(NULLIF(pag_crx_start_time, '00:00:00'), CURTIME()), pag_crx_end_time = NULL, last_updated = NOW() WHERE id = ?");
                } else {
                    $stmt = $mysqli->prepare("UPDATE qc_crx SET pag_crx_stage = ?, pag_crx_start_time = NULL, pag_crx_end_time = NULL, last_updated = NOW() WHERE id = ?");
                }
            } else {
                $stmt = $mysqli->prepare("UPDATE qc_crx SET $field = ?, last_updated = NOW() WHERE id = ?");
            }
            $stmt->bind_param("si", $val, $qc_id);
        }
        if ($stmt->execute()) {
            // Auto-sync PAG status and assigned TM to pag and jobs tables when updated in QC_CRX
            if ($field === 'pag_crx_stage') {
                $pcrx_lc = in_array($val, ['PAG_CRX_Compelete', 'Completed', 'Done']) ? 'Completed' : (($val === 'PAG_CRX' || $val === 'In Progress') ? 'In Progress' : 'Need to Assign');
                syncStagePauseLifecycle($mysqli, 'qc_crx', $qc_id, 'pag_crx', $pcrx_lc);
                if (in_array($val, ['PAG_CRX_Compelete', 'Completed', 'Done'])) {
                    $j_res = $mysqli->query("SELECT job_id, pag_crx_assigned_to, pag_crx_start_time, pag_crx_end_time FROM qc_crx WHERE id = $qc_id");
                    if ($j_row = $j_res->fetch_assoc()) {
                        $jid = (int)$j_row['job_id'];
                        $pag_tm = $j_row['pag_crx_assigned_to'] ?? '';
                        $st = $j_row['pag_crx_start_time'] ?? null;
                        $et = $j_row['pag_crx_end_time'] ?? null;
                        $st_sql = $st ? "'$st'" : "NULL";
                        $et_sql = $et ? "'$et'" : "NULL";
                        if ($jid > 0) {
                            $mysqli->query("UPDATE pag SET 
                                status = 'Completed', 
                                pag_status_col = 'Completed', 
                                word_status = 'Completed',
                                assigned_to_pag = IF(COALESCE(assigned_to_pag,'')='', '$pag_tm', assigned_to_pag),
                                assigned_to_img = IF(COALESCE(assigned_to_img,'')='', '$pag_tm', assigned_to_img),
                                pag_start_time = IF(pag_start_time IS NULL, $st_sql, pag_start_time),
                                pag_end_time = IF(pag_end_time IS NULL, $et_sql, pag_end_time),
                                img_start_time = IF(img_start_time IS NULL, $st_sql, img_start_time),
                                img_end_time = IF(img_end_time IS NULL, $et_sql, img_end_time),
                                last_updated = NOW() 
                            WHERE job_id = $jid");
                            if (!empty($pag_tm)) {
                                $mysqli->query("UPDATE jobs SET assigned_pag = '$pag_tm' WHERE job_id = $jid");
                            }
                        }
                    }
                }
            }
            if ($field === 'pag_crx_assigned_to' && !empty($val)) {
                $j_res = $mysqli->query("SELECT job_id, pag_crx_stage FROM qc_crx WHERE id = $qc_id");
                if ($j_row = $j_res->fetch_assoc()) {
                    $jid = (int)$j_row['job_id'];
                    $pag_stg = $j_row['pag_crx_stage'];
                    if ($jid > 0) {
                        $status_sql = in_array($pag_stg, ['PAG_CRX_Compelete', 'Completed', 'Done']) ? ", status = 'Completed', pag_status_col = 'Completed', word_status = 'Completed'" : "";
                        $mysqli->query("UPDATE pag SET assigned_to_pag = '$val', assigned_to_img = IF(COALESCE(assigned_to_img,'')='', '$val', assigned_to_img) $status_sql, last_updated = NOW() WHERE job_id = $jid");
                        $mysqli->query("UPDATE jobs SET assigned_pag = '$val' WHERE job_id = $jid");
                    }
                }
            }
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'message' => $mysqli->error]);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Invalid field update']);
    }
    exit;
}

// --- START: Move to QC Report AJAX ---
if (isset($_POST['ajax']) && $_POST['ajax'] == 'move_to_report') {
    header('Content-Type: application/json');
    $qc_id = (int)$_POST['qc_id'];
    $job_id = isset($_POST['job_id']) ? (int)$_POST['job_id'] : 0;
    // Mark is_moved = 1 without overwriting qc_crx_stage so stage details are preserved in the report
    $stmt = $mysqli->prepare("UPDATE qc_crx SET is_moved = 1, dispatch_date = CASE WHEN YEAR(dispatch_date) > 0 THEN dispatch_date ELSE CURDATE() END, last_updated = NOW() WHERE id = ?");
    $stmt->bind_param("i", $qc_id);
    if ($stmt->execute()) {
        $stmt->close();
        $c_res = $mysqli->query("SELECT * FROM qc_crx WHERE id = $qc_id");
        $c_row = $c_res ? $c_res->fetch_assoc() : null;
        $jid = $job_id > 0 ? $job_id : (int)($c_row['job_id'] ?? 0);

        if ($jid > 0) {
            $mysqli->query("UPDATE qc_crx SET is_moved = 1, dispatch_date = CASE WHEN YEAR(dispatch_date) > 0 THEN dispatch_date ELSE CURDATE() END, last_updated = NOW() WHERE job_id = $jid");
            if ($c_row) {
                // Sync qc_crx details to qc table for Input & Output sheet
                $q_tm = $c_row['assigned_to_qc'] ?? '';
                $q_st = !empty($c_row['qc_start_time']) ? $c_row['qc_start_time'] : null;
                $q_et = !empty($c_row['qc_end_time']) ? $c_row['qc_end_time'] : null;
                $q_dt = (!empty($c_row['qc_date']) && $c_row['qc_date'] !== '0000-00-00 00:00:00') ? $c_row['qc_date'] : null;
                $q_disp = (!empty($c_row['dispatch_date']) && $c_row['dispatch_date'] !== '0000-00-00') ? $c_row['dispatch_date'] : date('Y-m-d');
                $q_up = $c_row['upload_by'] ?? '';
                $q_path = $c_row['path'] ?? '';
                $q_pri = $c_row['priority'] ?? '';

                $chk_qc = $mysqli->query("SELECT id FROM qc WHERE job_id = $jid LIMIT 1");
                if ($chk_qc && $chk_qc->num_rows > 0) {
                    $u_qc = $mysqli->prepare("UPDATE qc SET status = 'Completed', is_moved = 1, assigned_to_qc = COALESCE(NULLIF(?, ''), assigned_to_qc), qc_start_time = COALESCE(?, qc_start_time), qc_end_time = COALESCE(?, qc_end_time), qc_date = COALESCE(qc_date, ?, NOW()), dispatch_date = COALESCE(?, dispatch_date), upload_by = COALESCE(NULLIF(?, ''), upload_by), path = COALESCE(NULLIF(?, ''), path), priority = COALESCE(NULLIF(?, ''), priority), last_updated = NOW() WHERE job_id = ?");
                    if ($u_qc) {
                        $u_qc->bind_param("ssssssssi", $q_tm, $q_st, $q_et, $q_dt, $q_disp, $q_up, $q_path, $q_pri, $jid);
                        $u_qc->execute();
                        $u_qc->close();
                    }
                } else {
                    $i_qc = $mysqli->prepare("INSERT INTO qc (job_id, status, is_moved, assigned_to_qc, qc_start_time, qc_end_time, qc_date, dispatch_date, upload_by, path, priority, created_at, last_updated) VALUES (?, 'Completed', 1, ?, ?, ?, COALESCE(?, NOW()), ?, ?, ?, ?, NOW(), NOW())");
                    if ($i_qc) {
                        $i_qc->bind_param("issssssss", $jid, $q_tm, $q_st, $q_et, $q_dt, $q_disp, $q_up, $q_path, $q_pri);
                        $i_qc->execute();
                        $i_qc->close();
                    }
                }

                if ($q_disp !== null) {
                    $u_jd = $mysqli->prepare("UPDATE jobs SET dispatch_date = ? WHERE job_id = ?");
                    if ($u_jd) {
                        $u_jd->bind_param("si", $q_disp, $jid);
                        $u_jd->execute();
                        $u_jd->close();
                    }
                }
                if ($q_path !== '') {
                    $u_jp = $mysqli->prepare("UPDATE jobs SET file_path = ? WHERE job_id = ?");
                    if ($u_jp) {
                        $u_jp->bind_param("si", $q_path, $jid);
                        $u_jp->execute();
                        $u_jp->close();
                    }
                }

                // Also ensure if pag_crx_stage is complete, pag table is marked completed
                if (in_array($c_row['pag_crx_stage'], ['PAG_CRX_Compelete', 'Completed', 'Done'])) {
                    $ptm = $c_row['pag_crx_assigned_to'] ?? '';
                    $st = $c_row['pag_crx_start_time'] ?? null;
                    $et = $c_row['pag_crx_end_time'] ?? null;
                    $st_sql = $st ? "'$st'" : "NULL";
                    $et_sql = $et ? "'$et'" : "NULL";
                    $mysqli->query("UPDATE pag SET 
                        status = 'Completed', 
                        pag_status_col = 'Completed', 
                        word_status = 'Completed',
                        assigned_to_pag = IF(COALESCE(assigned_to_pag,'')='', '$ptm', assigned_to_pag),
                        assigned_to_img = IF(COALESCE(assigned_to_img,'')='', '$ptm', assigned_to_img),
                        pag_start_time = IF(pag_start_time IS NULL, $st_sql, pag_start_time),
                        pag_end_time = IF(pag_end_time IS NULL, $et_sql, pag_end_time),
                        img_start_time = IF(img_start_time IS NULL, $st_sql, img_start_time),
                        img_end_time = IF(img_end_time IS NULL, $et_sql, img_end_time),
                        last_updated = NOW() 
                    WHERE job_id = $jid");
                    if (!empty($ptm)) {
                        $mysqli->query("UPDATE jobs SET assigned_pag = '$ptm' WHERE job_id = $jid");
                    }
                }
            }
        }
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => $mysqli->error]);
    }
    exit;
}
// Helper to style CRX (Orange) vs Complete (Green) dropdowns
if (!function_exists('getStageSelectStyle')) {
    function getStageSelectStyle($val) {
        $val = trim((string)$val);
        if ($val === '') return '';
        $u = strtoupper($val);
        if (strpos($u, 'COMPLETE') !== false || strpos($u, 'COMPELETE') !== false) {
            return 'background-color: #198754 !important; color: #ffffff !important; font-weight: 600;';
        }
        if (strpos($u, 'CRX') !== false) {
            return 'background-color: #fd7e14 !important; color: #ffffff !important; font-weight: 600;';
        }
        return '';
    }
}

if (!function_exists('getWorkingDaysWithoutSunday')) {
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

function h($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES);
}

}
if (!function_exists('formatDate')) {
function formatDate($date, $format = 'd-m-Y') {
    if (!$date || $date === '0000-00-00' || $date === '0000-00-00 00:00:00') return '';
    $dateOnly = substr(trim((string)$date), 0, 10);
    $dateObj = DateTime::createFromFormat('Y-m-d', $dateOnly);
    return $dateObj ? $dateObj->format($format) : $date;
}
}

// Get current user info
$current_user_id = $_SESSION['uid'] ?? 0;
$current_username = $_SESSION['username'] ?? '';
$role_name = $_SESSION['role_name'] ?? '';

// Get reporting manager for current user
$reporting_manager = '';
$current_user_name = '';
if ($current_user_id) {
    $stmt = $mysqli->prepare("SELECT employee_name, reporting_manager FROM employee_master WHERE employee_id = ?");
    if ($stmt) {
        $stmt->bind_param("i", $current_user_id);
        $stmt->execute();
        $stmt->bind_result($current_user_name, $reporting_manager);
        $stmt->fetch();
        $stmt->close();
    }
}

// Employee map for name display
// Fetch all active employees for Employee filter
$all_employees = [];
$emp_filter_res = $mysqli->query("SELECT employee_username, employee_name FROM employee_master WHERE status = 'Active' ORDER BY employee_name ASC");
if ($emp_filter_res) {
    while ($e_row = $emp_filter_res->fetch_assoc()) {
        $all_employees[] = $e_row;
    }
}

// Only TS/QC team members for filter section dropdowns
$ts_filter_tms = [];
$res_ts_filter = $mysqli->query("SELECT em.employee_id, em.employee_username, em.employee_name 
                                FROM employee_master em 
                                WHERE (em.reporting_manager LIKE '%Bragadeeshwaran%' OR em.reporting_manager = 'T.G. Bragadeeshwaran') 
                                  AND em.status = 'Active' 
                                  AND (
                                      EXISTS (
                                          SELECT 1 FROM process_master pm
                                          WHERE pm.process_name IN ('TS', 'QC', 'PRE-PAG', 'TAB/IMG', 'PAG', 'TEMPLATE', 'Table-CE', 'Paginator-TS', 'Word Process-TS', 'Table-TS', 'Image-TS', 'AP_CRX')
                                            AND FIND_IN_SET(pm.process_id, REPLACE(em.process, ' ', '')) > 0
                                      )
                                      OR em.process = 'TS'
                                      OR em.team_id = 5
                                  ) 
ORDER BY em.employee_name ASC");
if ($res_ts_filter) {
    while ($ts_row = $res_ts_filter->fetch_assoc()) {
        $ts_filter_tms[] = $ts_row;
    }
}

$emp_map = [];
$emp_res = $mysqli->query("SELECT employee_username, employee_name FROM employee_master");
if ($emp_res) {
    while ($e = $emp_res->fetch_assoc()) {
        $emp_map[$e['employee_username']] = $e['employee_name'];
    }
}

// Determine effective reporting manager (if user is TL/Admin without RM, use their own name)
$effective_manager = !empty($reporting_manager) ? $reporting_manager : $current_user_name;

// Get all employees under the same reporting manager with TM role
$tms = [];
if ($effective_manager) {
    $tm_query = "SELECT em.employee_id, em.employee_username, em.employee_name, em.user_role_id
                 FROM employee_master em 
                 LEFT JOIN user_role_master ur ON em.user_role_id = ur.role_id
                 WHERE ((em.reporting_manager = ? OR em.reporting_manager = ?) AND em.status = 'Active' AND ur.role_name IN ('TM', 'TL', 'Admin'))
                 OR (em.employee_name LIKE '%Manjuparkavi%' AND em.status = 'Active')
                 ORDER BY em.employee_name";
    
    $stmt = $mysqli->prepare($tm_query);
    if ($stmt) {
        $stmt->bind_param("ss", $effective_manager, $current_user_name);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($tm = $result->fetch_assoc()) {
            $tms[] = $tm;
        }
        $stmt->close();
    }
}

// Handle AJAX quick assignment
if (isset($_POST['ajax']) && $_POST['ajax'] == 'quick_assign') {
    header('Content-Type: application/json');
    
    $qc_id = (int)$_POST['qc_id'];
    $job_id = (int)$_POST['job_id'];
    $assigned_to = trim($_POST['assigned_to']);
    
    $response = ['success' => false, 'message' => ''];
    
    try {
        if (empty($assigned_to)) {
            throw new Exception('Please select a TM');
        }
        
        // Permission check: Executives can only self-assign to unassigned jobs. Only SubTL/TL can assign others or reassign.
        if (!$is_tl_or_subtl) {
            $chk_stmt = $mysqli->prepare("SELECT assigned_to_qc FROM qc_crx WHERE id = ?");
            $chk_stmt->bind_param("i", $qc_id);
            $chk_stmt->execute();
            $chk_res = $chk_stmt->get_result()->fetch_assoc();
            $chk_stmt->close();
            
            $existing_assigned = $chk_res['assigned_to_qc'] ?? '';
            
            if (!empty($existing_assigned)) {
                throw new Exception('Only SubTL and Team Lead have access to reassign members.');
            }
            if ($assigned_to !== $current_username) {
                throw new Exception('Only SubTL and Team Lead have access to assign to other members.');
            }
        }
        
        // Start transaction
        $mysqli->begin_transaction();
        
        // First, check if the QC record exists
        $check_sql = "SELECT id, status FROM qc_crx WHERE id = ?";
        $check_stmt = $mysqli->prepare($check_sql);
        $check_stmt->bind_param("i", $qc_id);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        
        if ($check_result->num_rows == 0) {
            throw new Exception('QC record not found');
        }
        
        $qc_data = $check_result->fetch_assoc();
        $check_stmt->close();
        
        // Update qc table
        $update_qc = "UPDATE qc_crx SET 
                      assigned_to_qc = ?,
                      status = 'In Progress',
                      last_updated = NOW()
                      WHERE id = ?";
        
        $stmt = $mysqli->prepare($update_qc);
        if (!$stmt) {
            throw new Exception('Error preparing QC update: ' . $mysqli->error);
        }
        
        $stmt->bind_param("si", $assigned_to, $qc_id);
        
        if (!$stmt->execute()) {
            throw new Exception('Error updating QC: ' . $stmt->error);
        }
        
        if ($stmt->affected_rows === 0) {
            throw new Exception('No changes made to QC record');
        }
        
        $stmt->close();
        $mysqli->commit();
        
        $response['success'] = true;
        $response['message'] = 'Assigned successfully';
        
        // Get TM name for response
        foreach ($tms as $tm) {
            if ($tm['employee_username'] == $assigned_to) {
                $response['tm_name'] = $tm['employee_name'];
                $response['tm_username'] = $tm['employee_username'];
                break;
            }
        }
        
    } catch (Exception $e) {
        $mysqli->rollback();
        $response['message'] = $e->getMessage();
    }
    
    echo json_encode($response);
    exit;
}

// Get filter parameters
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$status_filter = isset($_GET['status']) ? trim($_GET['status']) : '';
$employee_filter = isset($_GET['employee']) ? trim($_GET['employee']) : '';
$qc_tm_filter = isset($_GET['qc_tm']) ? trim($_GET['qc_tm']) : '';
$from_date = isset($_GET['from_date']) ? trim($_GET['from_date']) : '';
$to_date = isset($_GET['to_date']) ? trim($_GET['to_date']) : '';
$sort = isset($_GET['sort']) ? trim($_GET['sort']) : 'qc.created_at';
$dir = isset($_GET['dir']) && strtoupper($_GET['dir']) == 'ASC' ? 'ASC' : 'DESC';

// Build the query for QC records
// 1. QC Status is not Completed/Done
// 2. Process must involve PAG or LE or TS
// 3. THE CRITICAL CONDITION: PAG phase OR LE phase must be 'Completed'
$where_conditions = [
    "EXISTS (SELECT 1 FROM qc q_chk WHERE q_chk.job_id = qc.job_id AND COALESCE(q_chk.is_moved, 0) = 1)",
    "(COALESCE(qc.is_moved, 0) = 0 AND (qc.qc_crx_stage IS NULL OR qc.qc_crx_stage != 'Moved'))",
    "p.job_name IN ('PAG', 'PAG+XML', 'CE+PAG', 'CE+PAG+XML', 'CE+TS', 'CE+TS+XML', 'TS', 'TS+XML', 'LE', 'CE+LE', 'CE+LE+XML', 'CE+PAG+LE', 'Direct TS')",
    "(
        EXISTS (SELECT 1 FROM pag WHERE pag.job_id = qc.job_id AND (pag.status = 'Completed' OR pag.status = 'Done'))
        OR 
        EXISTS (SELECT 1 FROM le WHERE le.job_id = qc.job_id AND le.status IN ('Completed', 'Done', 'LE-QC Done', 'LE & LE-QC Done'))
    )"
];
$params = [];
$types = '';

if (!empty($search)) {
    $where_conditions[] = "(c.client_name LIKE ? OR c.team_client_name LIKE ? OR qc.journal_issue LIKE ? OR qc.article LIKE ? OR qc.process LIKE ? OR j.journal_issue LIKE ? OR j.article LIKE ? OR p.job_name LIKE ?)";
    $search_term = "%$search%";
    for ($i = 0; $i < 8; $i++) {
        $params[] = $search_term;
    }
    $types .= 'ssssssss';
}

if (!empty($status_filter)) {
    if ($status_filter === 'Completed') {
        $where_conditions[] = "(qc.status = 'Completed' OR qc.qc_crx_stage IN ('QC_Complete', 'QC_RECRX_COMPLETE') OR qc.pag_crx_stage = 'PAG_CRX_Compelete')";
    } elseif ($status_filter === 'In Progress') {
        $where_conditions[] = "(qc.status = 'In Progress' OR qc.qc_crx_stage IN ('QC_CRX', 'QC_RECRX') OR qc.pag_crx_stage = 'Assign PAG-CRX' OR (qc.assigned_to_qc IS NOT NULL AND qc.assigned_to_qc != ''))";
    } elseif ($status_filter === 'Need to Assign') {
        $where_conditions[] = "(qc.status = 'Need to Assign' OR qc.qc_crx_stage IS NULL OR qc.qc_crx_stage = '' OR qc.assigned_to_qc IS NULL OR qc.assigned_to_qc = '')";
    } else {
        $where_conditions[] = "(qc.status = ? OR qc.qc_crx_stage = ? OR qc.pag_crx_stage = ?)";
        $params[] = $status_filter;
        $params[] = $status_filter;
        $params[] = $status_filter;
        $types .= 'sss';
    }
}

if (!empty($qc_tm_filter)) {
    $where_conditions[] = "(qc.assigned_to_qc = ? OR j.assigned_qc = ? OR qc.pag_crx_assigned_to = ?)";
    $params[] = $qc_tm_filter;
    $params[] = $qc_tm_filter;
    $params[] = $qc_tm_filter;
    $types .= 'sss';
}

if (!empty($employee_filter)) {
    // Strictly filter only employees visibly displayed on screen (QC TM, PAG-CRX, PAG TM, LE TM, CE Content, Upload By)
    $where_conditions[] = "(
        (COALESCE(NULLIF(qc.assigned_to_qc, ''), NULLIF(q_orig.assigned_to_qc, '')) COLLATE utf8mb4_general_ci) = ?
        OR qc.pag_crx_assigned_to = ?
        OR (COALESCE(NULLIF(pag.assigned_to_pag, ''), NULLIF(j.assigned_pag, ''), NULLIF(pag.done_by, '')) COLLATE utf8mb4_general_ci) = ?
        OR (COALESCE(NULLIF(le.assigned_to_le_qc, ''), NULLIF(le.assigned_to_le, ''), NULLIF(j.assigned_le, ''), NULLIF(le.done_by, '')) COLLATE utf8mb4_general_ci) = ?
        OR (COALESCE(NULLIF(ce.assigned_to_content, ''), NULLIF(j.assigned_ce, ''), NULLIF(ce.done_by, '')) COLLATE utf8mb4_general_ci) = ?
        OR qc.upload_by = ?
    )";
    for ($k = 0; $k < 6; $k++) {
        $params[] = $employee_filter;
    }
    $types .= 'ssssss';
}

if (!empty($from_date) || !empty($to_date)) {
    $rec_conds = [];
    $le_conds = ["le.status IN ('Completed', 'Done', 'LE & LE-QC Done', 'LE-QC Done', 'LE Done')"];
    if (!empty($from_date)) {
        $rec_conds[] = "DATE(COALESCE(pag.created_at, qc.created_at)) >= ?";
        $le_conds[] = "DATE(le.last_updated) >= ?";
    }
    if (!empty($to_date)) {
        $rec_conds[] = "DATE(COALESCE(pag.created_at, qc.created_at)) <= ?";
        $le_conds[] = "DATE(le.last_updated) <= ?";
    }
    $where_conditions[] = "((" . implode(' AND ', $rec_conds) . ") OR (" . implode(' AND ', $le_conds) . "))";
    if (!empty($from_date)) { $params[] = $from_date; $types .= 's'; }
    if (!empty($to_date)) { $params[] = $to_date; $types .= 's'; }
    if (!empty($from_date)) { $params[] = $from_date; $types .= 's'; }
    if (!empty($to_date)) { $params[] = $to_date; $types .= 's'; }
}

$where_sql = implode(' AND ', $where_conditions);

// Main query (Updated to fetch CE, LE, PAG columns for new table structure)
$qc_query = "SELECT qc.*, 
                    j.job_date as date_received,
                    j.journal_issue as jobs_issue, 
                    j.article as jobs_article,
                    j.process_id,
                    j.notes as job_notes,
                    j.due_date as job_due_date,
                    j.dispatch_date as job_dispatch_date,
                    j.file_path as job_file_path,
                    c.client_name,
                    c.team_client_name,
                    c.client_id,
                    p.job_name as process_name,
                    j.assigned_ce,
                    j.assigned_le,
                    j.assigned_pag,
                    ce.ce_date as ce_moved_date,
                    ce.status as ce_status,
                    ce.done_by as ce_table_done_by,
                    ce.assigned_to_content as ce_assigned_to,
                    le.status as le_status,
                    le.last_updated as le_moved_date,
                    le.done_by as le_table_done_by,
                    le.assigned_to_le as le_assigned_to,
                    le.assigned_to_le_qc as le_qc_assigned_to,
                    pag.created_at as pag_received_date,
                    pag.done_by as pag_table_done_by,
                    pag.assigned_to_pag as pag_assigned_to,
                    pag.eq, pag.pages, pag.images, pag.tables_count, pag.table_status, pag.assigned_to_table, pag.assigned_to_table_fqa, pag.status as pag_status,
                    q_orig.assigned_to_qc as orig_qc_tm, q_orig.status as orig_qc_status,
                    qc.rtat, qc.atat,
                    (SELECT upload_by FROM job_uploads WHERE job_id = j.job_id ORDER BY id DESC LIMIT 1) as job_upload_by,
                    (SELECT upload_date FROM job_uploads WHERE job_id = j.job_id ORDER BY id DESC LIMIT 1) as upload_date,
                    DATEDIFF(j.due_date, CURDATE()) as days_remaining
             FROM qc_crx qc 
             LEFT JOIN jobs j ON qc.job_id = j.job_id
             LEFT JOIN client_master c ON j.client_id = c.client_id
             LEFT JOIN job_master p ON j.process_id = p.job_id
             LEFT JOIN ce ON j.job_id = ce.job_id
             LEFT JOIN le ON j.job_id = le.job_id
             LEFT JOIN pag ON j.job_id = pag.job_id
              LEFT JOIN qc q_orig ON qc.job_id = q_orig.job_id
              WHERE $where_sql
             ORDER BY " . (($sort === 'qc.created_at')
                 ? "DATE(COALESCE(CASE WHEN le.status IN ('Completed', 'Done', 'LE & LE-QC Done', 'LE-QC Done', 'LE Done') THEN le.last_updated END, pag.created_at, qc.created_at)) $dir, qc.created_at $dir"
                 : "$sort $dir");

$stmt = $mysqli->prepare($qc_query);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
if (!$stmt) {
    die("Query Error: " . $mysqli->error);
}
$stmt->execute();
$qc_result = $stmt->get_result();
$qc_rows = $qc_result ? $qc_result->fetch_all(MYSQLI_ASSOC) : [];
$stmt->close();

$today_total_pages = 0;
$today_ymd = date('Y-m-d');
foreach ($qc_rows as $s_row) {
    $s_pc = strtoupper(str_replace(' ', '', $s_row['process_name'] ?? ''));
    $s_ce_ts = (strpos($s_pc, 'CE+TS') !== false || strpos($s_pc, 'CE+PAG') !== false);
    $s_ts = (!$s_ce_ts && (strpos($s_pc, 'TS') !== false || strpos($s_pc, 'PAG') !== false));
    $s_le_done = in_array($s_row['le_status'] ?? '', ['Completed', 'Done', 'LE & LE-QC Done', 'LE-QC Done', 'LE Done']);
    $s_le_dt = ($s_le_done && !empty($s_row['le_moved_date'])) ? substr($s_row['le_moved_date'], 0, 10) : '';
    $s_rec_dt = !empty($s_row['pag_received_date']) ? substr($s_row['pag_received_date'], 0, 10) : (!empty($s_row['created_at']) ? substr($s_row['created_at'], 0, 10) : $today_ymd);
    $s_target_dt = (!$s_ts && $s_le_dt !== '') ? $s_le_dt : $s_rec_dt;
    if ($s_target_dt === $today_ymd) {
        $today_total_pages += (int)($s_row['pages'] ?? 0);
    }
}

// Get unique statuses for filter dropdown
$status_query = "SELECT DISTINCT status FROM qc_crx WHERE status != 'Completed' AND status != 'Done' ORDER BY status";
$status_result = $mysqli->query($status_query);

// Get count statistics (Using same conditions for accuracy)
$stats_query = "SELECT 
                    COUNT(*) as total,
                    SUM(CASE WHEN qc.status = 'Need to Assign' OR qc.qc_crx_stage IS NULL OR qc.qc_crx_stage = '' OR qc.assigned_to_qc IS NULL OR qc.assigned_to_qc = '' THEN 1 ELSE 0 END) as need_assign,
                    SUM(CASE WHEN qc.status = 'In Progress' OR qc.qc_crx_stage IN ('QC_CRX', 'QC_RECRX') OR qc.pag_crx_stage = 'Assign PAG-CRX' THEN 1 ELSE 0 END) as in_progress,
                    SUM(CASE WHEN qc.assigned_to_qc IS NOT NULL AND qc.assigned_to_qc != '' THEN 1 ELSE 0 END) as qc_assigned
                FROM qc_crx qc 
                LEFT JOIN jobs j ON qc.job_id = j.job_id
                LEFT JOIN client_master c ON j.client_id = c.client_id
                LEFT JOIN job_master p ON j.process_id = p.job_id
                LEFT JOIN ce ON j.job_id = ce.job_id
                LEFT JOIN le ON j.job_id = le.job_id
                LEFT JOIN pag ON j.job_id = pag.job_id
                LEFT JOIN qc q_orig ON qc.job_id = q_orig.job_id
                WHERE $where_sql";

$stats_stmt = $mysqli->prepare($stats_query);
if (!empty($params)) {
    $stats_stmt->bind_param($types, ...$params);
}
$stats_stmt->execute();
$stats_result = $stats_stmt->get_result();
$stats = $stats_result->fetch_assoc();
$stats_stmt->close();

require 'header.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>TM Assignment Grid - QC Jobs</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet" />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * { font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif; }
        body { background-color: #f8fafc; }
        .page-header { background: white; border-bottom: 1px solid #e2e8f0; padding: 1rem 0; margin-bottom: 1.5rem; box-shadow: 0 1px 3px rgba(0,0,0,0.05); }
        .stats-card { border-radius: 12px; padding: 1rem; display: flex; align-items: center; gap: 1rem; border: 1px solid rgba(0,0,0,0.05); box-shadow: 0 2px 4px rgba(0,0,0,0.02); transition: transform 0.2s; }
        .stats-card:hover { transform: translateY(-2px); }
        .stats-card.card-total { background: #e0f2fe; border-color: #bae6fd; }
        .stats-card.card-need { background: #fef3c7; border-color: #fde68a; }
        .stats-card.card-progress { background: #dbeafe; border-color: #bfdbfe; }
        .stats-card.card-qc { background: #dcfce7; border-color: #bbf7d0; }
        .stats-icon { width: 48px; height: 48px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 1.5rem; background: rgba(255,255,255,0.6); }
        .stats-icon.total { color: #0369a1; }
        .stats-icon.need { color: #92400e; }
        .stats-icon.progress { color: #1e40af; }
        .stats-icon.qc { color: #166534; }
        .stats-info h3 { font-size: 1.5rem; font-weight: 700; margin: 0; line-height: 1.2; }
        .stats-info p { margin: 0; color: #64748b; font-size: 0.8rem; font-weight: 500; }
        .filter-section { background: white; border-radius: 12px; padding: 1rem; margin-bottom: 1.5rem; border: 1px solid #e2e8f0; }
        .table-container { background: white; border-radius: 12px; border: 1px solid #e2e8f0; overflow: hidden; box-shadow: 0 2px 4px rgba(0,0,0,0.02); }
        .table { margin-bottom: 0; }
        /* Grid Table Styles - Matching xml/xml_unique_start.php (Single 1px #dee2e6 lines) */
        .table {
            border-collapse: separate !important;
            border-spacing: 0 !important;
        }
        .table th,
        .table thead th,
        .table-sticky-assign thead th {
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
        .table-sticky-assign thead th:first-child {
            border-left: 1px solid #dee2e6 !important;
        }
        
        .table td,
        .table tbody td,
        .table-sticky-assign tbody td {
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
        .table-sticky-assign tbody td:first-child {
            border-left: 1px solid #dee2e6 !important;
        }

        .table tbody td *,
        .table-sticky-assign tbody td * {
            font-size: 0.78rem !important;
        }

        .table tbody td small,
        .table-sticky-assign tbody td small {
            font-size: 0.72rem !important;
            line-height: 1.1 !important;
        }

        .table .badge,
        .table-sticky-assign .badge {
            font-size: 0.72rem !important;
            padding: 2px 6px !important;
            font-weight: 600 !important;
            border-radius: 4px !important;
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
        .status-badge { display: inline-block; padding: 0.2rem 0.4rem; border-radius: 9999px; font-size: 0.65rem; font-weight: 500; }
        .status-pending { background: #fef3c7; color: #92400e; }
        .status-progress { background: #dbeafe; color: #1e40af; }
        .tm-badge { display: inline-flex; align-items: center; gap: 0.25rem; padding: 0.2rem 0.4rem; border-radius: 4px; font-size: 0.7rem; background: #f1f5f9; color: #475569; white-space: nowrap; }
        .tm-badge.qc { background: #fce7f3; color: #be185d; }
        .tm-badge.in-progress { background-color: #f3e8ff !important; color: #7e22ce !important; border: 1px solid #d8b4fe !important; font-weight: 600; }
        .tm-badge.completed { background-color: #dcfce7 !important; color: #15803d !important; border: 1px solid #86efac !important; font-weight: 600; }
        .tm-badge.pending { background-color: #f1f5f9; color: #64748b; }
        .assign-select { font-size: 0.7rem; padding: 0.2rem 0.4rem; height: auto; width: 100%; border-radius: 4px; border: 1.5px solid #e2e8f0; }
        .assign-select:focus { border-color: #667eea; outline: none; }
        .text-truncate { max-width: 120px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .empty-state { text-align: center; padding: 3rem; }
        .empty-state i { font-size: 3rem; color: #cbd5e1; margin-bottom: 1rem; }
        .due-date {
            font-size: 11px !important;
            font-weight: 600 !important;
            padding: 2px 7px !important;
            border-radius: 4px !important;
            letter-spacing: 0.01em !important;
            box-shadow: none !important;
            border: 1px solid transparent !important;
            display: inline-flex !important;
            align-items: center !important;
            gap: 4px !important;
            line-height: 1.3 !important;
            white-space: nowrap !important;
        }
        
        .due-date.urgent,
        .due-date.warning {
            background-color: #fee2e2 !important;
            color: #dc2626 !important;
        }
        
        .due-date.normal {
            background-color: #dcfce7 !important;
            color: #15803d !important;
        }
        .assignment-cell { min-width: 160px; }
        .loading-overlay { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(255,255,255,0.8); display: none; justify-content: center; align-items: center; z-index: 9999; }
        .loading-overlay.active { display: flex; }
        .loading-spinner { background: white; padding: 2rem; border-radius: 12px; box-shadow: 0 4px 6px rgba(0,0,0,0.1); text-align: center; }
        .notification { position: fixed; top: 20px; right: 20px; z-index: 999999; min-width: 300px; animation: slideIn 0.3s ease; }
        @keyframes slideIn { from { transform: translateX(100%); opacity: 0; } to { transform: translateX(0); opacity: 1; } }

        /* Single-cell Overdue Indicator: Only TS after 2 PM (REC. DATE) & CE+TS after 4 PM (LE MOVED DT) */
        .table-sticky-assign tbody td.cell-light-purple,
        .table tbody td.cell-light-purple {
            background-color: #f3e8ff !important;
        }
        .table-sticky-assign tbody tr:hover td.cell-light-purple,
        .table tbody tr:hover td.cell-light-purple {
            background-color: #ede9fe !important;
        }
        .table-sticky-assign tbody td.cell-dark-purple,
        .table tbody td.cell-dark-purple {
            background-color: #d8b4fe !important;
        }
        .table-sticky-assign tbody tr:hover td.cell-dark-purple,
        .table tbody tr:hover td.cell-dark-purple {
            background-color: #c49bfb !important;
        }
        .table-sticky-assign tbody tr.day-sep-row td,
        .table tbody tr.day-sep-row td {
            border-bottom: 10px solid #3b82f6 !important;
        }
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
        html.tl-portal body .stats-card.card-qc,
        html body .stats-card.card-qc {
            background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%) !important;
            background-color: #ecfdf5 !important;
        }
    </style>
<?php
require_once __DIR__ . '/../uq_assign_cell_helper.php';
renderUqAssignAssets();
?>
</head>
<body>
<!-- Loading Overlay -->
    <div class="loading-overlay" id="loadingOverlay">
        <div class="loading-spinner">
            <div class="spinner-border text-primary mb-2" role="status">
                <span class="visually-hidden">Loading...</span>
            </div>
            <p class="mb-0 small">Processing assignment...</p>
        </div>
    </div>

    <!-- Notification Container -->
    <div id="notificationContainer" style="position: fixed; top: 20px; right: 20px; z-index: 999999;"></div>

    <div class="page-header" style="background-color: #6c757d !important; background: #6c757d !important; color: #ffffff !important; border-radius: 12px !important; padding: 12px 20px !important; margin-top: 0 !important; margin-bottom: 20px !important;">
        <div class="container-fluid px-4">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h4 class="mb-0 text-white" style="font-weight: 700; color: #ffffff !important; font-size: 1.25rem !important;">
                        <i class="fas fa-table me-2" style="color: #ffffff !important;"></i>
                        QC_CRX Assign
                    </h4>
                    <!-- <p class="mb-0 text-muted small">
                        Assign QC tasks to team members under <?= h($effective_manager) ?>. 
                        <em>(Jobs appear here ONLY after the PAG phase is 100% completed)</em>
                    </p> -->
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

        <!-- Statistics Cards -->
        <div class="row row-cols-1 row-cols-sm-2 row-cols-md-3 row-cols-lg-5 g-3 mb-4">
            <div class="col">
                <div class="stats-card card-total h-100">
                    <div class="stats-icon total">
                        <i class="fas fa-clipboard-list"></i>
                    </div>
                    <div class="stats-info">
                        <h3><?= $stats['total'] ?? 0 ?></h3>
                        <p>Total Ready for QC</p>
                    </div>
                </div>
            </div>
            <div class="col">
                <div class="stats-card card-need h-100">
                    <div class="stats-icon need">
                        <i class="fas fa-hourglass-start"></i>
                    </div>
                    <div class="stats-info">
                        <h3><?= $stats['need_assign'] ?? 0 ?></h3>
                        <p>Need to Assign</p>
                    </div>
                </div>
            </div>
            <div class="col">
                <div class="stats-card card-progress h-100">
                    <div class="stats-icon progress">
                        <i class="fas fa-spinner"></i>
                    </div>
                    <div class="stats-info">
                        <h3><?= $stats['in_progress'] ?? 0 ?></h3>
                        <p>In Progress</p>
                    </div>
                </div>
            </div>
            <div class="col">
                <div class="stats-card card-qc h-100">
                    <div class="stats-icon qc">
                        <i class="fas fa-user-check"></i>
                    </div>
                    <div class="stats-info">
                        <h3><?= $stats['qc_assigned'] ?? 0 ?></h3>
                        <p>Currently Assigned</p>
                    </div>
                </div>
            </div>
            <div class="col">
                <div class="stats-card card-total h-100">
                    <div class="stats-icon total">
                        <i class="fas fa-file-alt"></i>
                    </div>
                    <div class="stats-info">
                        <h3><?= number_format((int)$today_total_pages) ?></h3>
                        <p>Total Pages</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Filter + Daily Summary Row -->
        <?php $uq_show_daily_summary = in_array(strtoupper(trim((string)($_SESSION['username'] ?? ''))), ['TPS032', 'TPS033'], true); ?>
        <?php if (!$uq_show_daily_summary): ?>
        <style>
            @media (min-width: 1200px) {
                .uq-single-row-filters { flex-wrap: nowrap; }
                .uq-single-row-filters > div { flex: 1 1 0; min-width: 0; width: auto; }
                .uq-single-row-filters > div.uq-filter-actions { flex: 0 0 auto; width: auto; }
            }
        </style>
        <?php endif; ?>
        <div class="d-flex flex-column flex-xl-row gap-3 mb-3 align-items-stretch">
        <!-- Filter Section -->
        <div class="filter-section mb-0 flex-grow-1" style="min-width: 0;">
            <form method="get" class="row g-2 align-items-end<?= !$uq_show_daily_summary ? ' uq-single-row-filters' : '' ?>">
                <div class="col-md-3">
                    <label class="form-label small mb-1">Search</label>
                    <input type="text" name="search" class="form-control form-control-sm" 
                           placeholder="Client, Journal, Article..." 
                           value="<?= h($search) ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label small mb-1">Status</label>
                    <select name="status" class="form-select form-select-sm">
                        <option value="">All Status</option>
                        <option value="Completed" <?= $status_filter == 'Completed' ? 'selected' : '' ?>>Completed</option>
                        <option value="In Progress" <?= $status_filter == 'In Progress' ? 'selected' : '' ?>>In Progress</option>
                        <option value="Need to Assign" <?= $status_filter == 'Need to Assign' ? 'selected' : '' ?>>Need to Assign</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small mb-1">Employee</label>
                    <select name="employee" class="form-select form-select-sm">
                        <option value="">All Employees</option>
                        <?php foreach ($ts_filter_tms as $emp): ?>
                            <option value="<?= h($emp['employee_username']) ?>" <?= $employee_filter == $emp['employee_username'] ? 'selected' : '' ?>>
                                <?= h($emp['employee_name']) ?> (<?= h($emp['employee_username']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small mb-1">QC TM</label>
                    <select name="qc_tm" class="form-select form-select-sm">
                        <option value="">All Team Members</option>
                        <?php foreach ($ts_filter_tms as $tm): ?>
                            <option value="<?= h($tm['employee_username']) ?>" 
                                <?= $qc_tm_filter == $tm['employee_username'] ? 'selected' : '' ?>>
                                <?= h($tm['employee_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1">From Date</label>
                    <input type="date" name="from_date" value="<?= h($from_date) ?>" class="form-control form-control-sm">
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1">To Date</label>
                    <input type="date" name="to_date" value="<?= h($to_date) ?>" class="form-control form-control-sm">
                </div>
                <div class="col-md-3">
                    <label class="form-label small mb-1">Sort By</label>
                    <div class="d-flex gap-1">
                        <select name="sort" class="form-select form-select-sm">
                            <option value="qc.created_at" <?= $sort == 'qc.created_at' ? 'selected' : '' ?>>Created Date</option>
                            <option value="c.client_name" <?= $sort == 'c.client_name' ? 'selected' : '' ?>>Client Name</option>
                            <option value="qc.status" <?= $sort == 'qc.status' ? 'selected' : '' ?>>Status</option>
                            <option value="j.due_date" <?= $sort == 'j.due_date' ? 'selected' : '' ?>>Due Date</option>
                        </select>
                        <select name="dir" class="form-select form-select-sm" style="width: 68px; flex-shrink: 0;">
                            <option value="DESC" <?= $dir == 'DESC' ? 'selected' : '' ?>>DESC</option>
                            <option value="ASC" <?= $dir == 'ASC' ? 'selected' : '' ?>>ASC</option>
                        </select>
                    </div>
                </div>
                <div class="col-md-auto d-flex gap-1 uq-filter-actions">
                    <button type="submit" class="btn btn-primary btn-sm text-nowrap">
                        <i class="fas fa-filter me-1"></i> Apply Filters
                    </button>
                    <a href="?" class="btn btn-outline-secondary btn-sm text-nowrap">
                        <i class="fas fa-undo me-1"></i> Reset
                    </a>
                </div>
            </form>
        </div>
        <?php if ($uq_show_daily_summary): ?>
        <div style="flex: 0 0 340px; max-width: 100%;">
            <?php $uq_daily_mode = 'qc_crx'; include __DIR__ . '/../ts_qc_daily_summary_widget.php'; ?>
        </div>
        <?php endif; ?>
        </div>

        <!-- Main Grid/Table -->
        <div class="table-container">
            <div class="table-responsive">
                <table class="table table-hover table-striped table-bordered align-middle table-sticky-assign" style="min-width: 1200px; border-collapse: separate; border-spacing: 0;">
                    <thead>
                        <tr>
                            <th style="width: 45px; min-width: 45px;">S.No</th>
                            <th style="width: 62px; min-width: 62px; max-width: 62px; white-space: normal; line-height: 1.15;">LE Moved Dt</th>
                            <th style="width: 62px; min-width: 62px; max-width: 62px; white-space: normal; line-height: 1.15;">CE Moved Dt</th>
                            <th style="width: 58px; min-width: 58px; max-width: 58px; white-space: normal; line-height: 1.15;">Rec. Date</th>
                            <th>Client</th>
                            <th>Journal</th>
                            <th class="col-article" style="width: 135px; min-width: 135px; max-width: 135px;">Articles</th>
                            <th>EQN</th>
                            <th>Pages</th>
                            <th>Images</th>
                            <th>Tables</th>
                            <th>CE Status</th>
                            <th>LE Status</th>
                            <th>PAG</th>
                            <th>Priority</th>
                            <th>QC</th>
                            <th>QC_CRX_Stage</th>
                            <th>PAG_CRX_Stage</th>
                            <th>IMG_CRX</th>
                            <th>TAB_CRX</th>
                            <th>Upload By</th>
                            <th>Due Date</th>
                            <th>Path</th>
                            <th style="min-width: 80px; text-align: center;">Status</th>
                            <th>TAT</th>
                            <th style="width: 680px; min-width: 680px; max-width: 680px;">Notes</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($qc_rows)): ?>
                            <?php
                            $qc_day_group = function($r) {
                                $pc = strtoupper(str_replace(' ', '', $r['process_name'] ?? ''));
                                $ce_ts = (strpos($pc, 'CE+TS') !== false || strpos($pc, 'CE+PAG') !== false);
                                $ts_only = (!$ce_ts && (strpos($pc, 'TS') !== false || strpos($pc, 'PAG') !== false));
                                $le_done = in_array($r['le_status'] ?? '', ['Completed', 'Done', 'LE & LE-QC Done', 'LE-QC Done', 'LE Done']);
                                $le_d = ($le_done && !empty($r['le_moved_date'])) ? substr($r['le_moved_date'], 0, 10) : '';
                                $rec_d = !empty($r['pag_received_date']) ? substr($r['pag_received_date'], 0, 10) : (!empty($r['created_at']) ? substr($r['created_at'], 0, 10) : date('Y-m-d'));
                                return (!$ts_only && $le_d !== '') ? $le_d : $rec_d;
                            };
                            foreach ($qc_rows as $qc_idx => $row):
                                $cur_day_grp = $qc_day_group($row);
                                $next_day_grp = isset($qc_rows[$qc_idx + 1]) ? $qc_day_group($qc_rows[$qc_idx + 1]) : $cur_day_grp;
                                $day_sep_cls = ($sort === 'qc.created_at' && $next_day_grp !== $cur_day_grp) ? ' day-sep-row' : ''; 
                                $has_qc = !empty($row['assigned_to_qc']);
                                $row_class = $has_qc ? 'assigned' : '';
                                $qc_stat = $row['status'] ?? 'Need to Assign';

                                // Only TS: after 2 PM -> REC. DATE cell purple; CE+TS: after 4 PM -> LE MOVED DT cell purple
                                $proc_clean = strtoupper(str_replace(' ', '', $row['process_name'] ?? ''));
                                $is_ce_ts = (strpos($proc_clean, 'CE+TS') !== false || strpos($proc_clean, 'CE+PAG') !== false);
                                $is_ts = (!$is_ce_ts && (strpos($proc_clean, 'TS') !== false || strpos($proc_clean, 'PAG') !== false));
                                $job_entry_date = !empty($row['pag_received_date']) ? substr($row['pag_received_date'], 0, 10) : date('Y-m-d');
                                $current_date = date('Y-m-d');
                                $current_time = date('H:i:s');
                                $rec_date_cell_class = '';
                                $le_moved_cell_class = '';
                                if ($is_ts && ($job_entry_date < $current_date || ($job_entry_date == $current_date && $current_time >= '14:00:00'))) {
                                    $rec_date_cell_class = 'cell-light-purple';
                                } elseif ($is_ce_ts && ($job_entry_date < $current_date || ($job_entry_date == $current_date && $current_time >= '16:00:00'))) {
                                    $le_moved_cell_class = 'cell-dark-purple';
                                }

                                // Due date color coding (2-day rule, skipping Sundays)
                                $qc_rec_dt = !empty($row['pag_received_date']) ? $row['pag_received_date'] : (!empty($row['created_at']) ? $row['created_at'] : ($row['date_received'] ?? ''));
                                $computed_due = uqComputeDueDate($qc_rec_dt, $row['date_received'] ?? '');
                                $days_remaining = $computed_due ? uqDaysRemaining($computed_due) : (int)($row['days_remaining'] ?? 0);
                                $due_class = '';
                                if ($days_remaining <= 0) {
                                    $due_class = 'urgent';
                                } elseif ($days_remaining == 1) {
                                    $due_class = 'warning';
                                } else {
                                    $due_class = 'normal';
                                }
                            ?>
                                <tr class="<?= $row_class . $day_sep_cls ?>" id="row-<?= $row['id'] ?>" data-process="<?= h($proc_clean) ?>" data-date="<?= h($job_entry_date) ?>">
                                    <td><?= $qc_idx + 1 ?></td>
                                    <!-- Date Fields -->
                                    <td class="col-le-moved <?= $le_moved_cell_class ?>" style="width: 62px; min-width: 62px; max-width: 62px; white-space: nowrap;"><?= (in_array($row['le_status'], ['Completed', 'Done', 'LE & LE-QC Done', 'LE-QC Done', 'LE Done']) && !empty($row['le_moved_date'])) ? formatDate(substr($row['le_moved_date'], 0, 10), 'd M') : ($is_ts ? formatDate($job_entry_date, 'd M') : '&mdash;') ?></td>
                                    <td style="width: 62px; min-width: 62px; max-width: 62px; white-space: nowrap;"><?= !empty($row['ce_moved_date']) ? formatDate(substr($row['ce_moved_date'], 0, 10), 'd M') : '&mdash;' ?></td>
                                    <td class="col-rec-date <?= $rec_date_cell_class ?>" style="width: 58px; min-width: 58px; max-width: 58px; white-space: nowrap;"><?= formatDate(substr($row['pag_received_date'] ?? '', 0, 10), 'd M') ?></td>
                                    
                                    <!-- Job Info -->
                                    <td><span class="fw-500"><?= h(!empty($row['team_client_name']) ? $row['team_client_name'] : ($row['client_name'] ?? 'N/A')) ?></span></td>
                                    <td><?= h($row['journal_issue'] ?? $row['jobs_issue'] ?? 'N/A') ?></td>
                                    <td class="col-article" style="width: 135px; min-width: 135px; max-width: 135px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="<?= h($row['article'] ?? $row['jobs_article'] ?? '') ?>"><?= h($row['article'] ?? $row['jobs_article'] ?? 'N/A') ?></td>
                                    
                                    <!-- Counts -->
                                    <td><?= h($row['eq'] ?? '0') ?></td>
                                    <td><?= h($row['pages'] ?? '0') ?></td>
                                    <td><?= h($row['images'] ?? '0') ?></td>
                                    <!-- Tables Column with Status and Member -->
                                    <?php 
                                        $tbl_cnt = !empty($row['tables_count']) ? $row['tables_count'] : '0';
                                        $tbl_emp = trim((string)($row['assigned_to_table'] ?? ''));
                                        $tbl_stat = ($tbl_emp === '') ? 'N/A' : (!empty($row['table_status']) ? $row['table_status'] : ($tbl_cnt > 0 ? 'Completed' : 'Pending'));
                                        $tbl_done = ($tbl_emp !== '') && in_array($tbl_stat, ['Completed', 'Done']);
                                        $tbl_cls = $tbl_done ? 'bg-success' : 'bg-secondary';
                                    ?>
                                    <?php $tbl_name = $tbl_emp ? ($emp_map[$tbl_emp] ?? '') : ''; ?>
                                    <?= uqRenderStageStatusTd($tbl_stat, $tbl_done, $tbl_emp, $tbl_name) ?>

                                    <!-- Other Statuses -->
                                    <?php
                                        $ce_emp = trim((string)(!empty($row['ce_assigned_to']) ? $row['ce_assigned_to'] : (!empty($row['assigned_ce']) ? $row['assigned_ce'] : ($row['ce_done_by'] ?? ''))));
                                        $ce_done = ($ce_emp !== '') && in_array($row['ce_status'] ?? '', ['Completed', 'Done']);
                                        $ce_name = $ce_emp ? ($emp_map[$ce_emp] ?? '') : '';
                                        $ce_stat_label = ($ce_emp === '') ? 'N/A' : ($row['ce_status'] ?? 'Pending');
                                    ?>
                                    <?= uqRenderStageStatusTd($ce_stat_label, $ce_done, $ce_emp, $ce_name) ?>

                                    <?php
                                        $proc_clean_le = strtoupper(str_replace(' ', '', $row['process_name'] ?? ''));
                                        $skip_le = in_array($proc_clean_le, ['DIRECTTS', 'TS', 'PAG', 'TS+XML', 'PAG+XML'], true);
                                        $le_done = !$skip_le && in_array($row['le_status'] ?? '', ['Completed', 'Done', 'LE Done', 'LE-QC Done', 'LE & LE-QC Done']);
                                        $le_emp = $skip_le ? '' : (!empty($row['le_qc_assigned_to']) ? $row['le_qc_assigned_to'] : (!empty($row['le_assigned_to']) ? $row['le_assigned_to'] : (!empty($row['assigned_le']) ? $row['assigned_le'] : ($row['le_done_by'] ?? ''))));
                                        $le_name = $le_emp ? ($emp_map[$le_emp] ?? '') : '';
                                    ?>
                                    <?= uqRenderStageStatusTd($skip_le ? 'N/A' : ($row['le_status'] ?? 'Pending'), $le_done, $le_emp, $le_name) ?>

                                    <?php
                                        $pag_emp = trim((string)(!empty($row['pag_assigned_to']) ? $row['pag_assigned_to'] : (!empty($row['assigned_pag']) ? $row['assigned_pag'] : ($row['pag_done_by'] ?? ''))));
                                        $pag_done = ($pag_emp !== '') && in_array($row['pag_status'] ?? '', ['Completed', 'Done']);
                                        $pag_name = $pag_emp ? ($emp_map[$pag_emp] ?? '') : '';
                                        $pag_stat_label = ($pag_emp === '') ? 'N/A' : ($row['pag_status'] ?? 'Pending');
                                    ?>
                                    <?= uqRenderStageStatusTd($pag_stat_label, $pag_done, $pag_emp, $pag_name) ?>
                                    
                                    <!-- Priority Dropdown -->
                                    <td>
                                        <select class="form-select form-select-sm p-1" style="min-width: 110px; font-size: 11px;" onchange="updateInlineField(<?= $row['id'] ?>, 'priority', this.value)">
                                            <option value="">Select</option>
                                            <option value="Client Priority" <?= (($row['priority'] ?? '') == 'Client Priority') ? 'selected' : '' ?>>Client Priority</option>
                                            <option value="Urgent" <?= (($row['priority'] ?? '') == 'Urgent') ? 'selected' : '' ?>>Urgent</option>
                                        </select>
                                    </td>

                                    <!-- QC Column (Static Badge & TM from QC Assign) -->
                                    <?php
                                        $qc_emp = !empty($row['assigned_to_qc']) ? $row['assigned_to_qc'] : ($row['orig_qc_tm'] ?? '');
                                        $qc_display_status = in_array($row['status'] ?? '', ['Completed', 'Done']) ? $row['status'] : (!empty($row['orig_qc_status']) ? $row['orig_qc_status'] : 'Completed');
                                        $qc_is_done = in_array($qc_display_status, ['Completed', 'Done']);
                                        $qc_name = $qc_emp ? ($emp_map[$qc_emp] ?? '') : '';
                                    ?>
                                    <?= uqRenderStageStatusTd($qc_display_status, $qc_is_done, $qc_emp, $qc_name) ?>
                                    
                                    <!-- Tail Columns -->
                                    <!-- QC_CRX_Stage Column -->
                                    <td>
                                        <select class="form-select form-select-sm p-1" style="min-width: 130px; font-size: 11px; <?= getStageSelectStyle($row['qc_crx_stage'] ?? '') ?>" 
                                                onchange="applyStageColor(this); updateInlineField(<?= $row['id'] ?>, 'qc_crx_stage', this.value); if(this.value === 'Moved') { setTimeout(() => window.location.reload(), 500); }">
                                            <option value="">Select</option>
                                            <option value="QC_CRX" <?= (($row['qc_crx_stage'] ?? '') == 'QC_CRX') ? 'selected' : '' ?>>QC_CRX</option>
                                            <option value="QC_Complete" <?= (($row['qc_crx_stage'] ?? '') == 'QC_Complete') ? 'selected' : '' ?>>QC_Complete</option>
                                            <option value="QC_RECRX" <?= (($row['qc_crx_stage'] ?? '') == 'QC_RECRX') ? 'selected' : '' ?>>QC_RECRX</option>
                                            <option value="QC_RECRX_COMPLETE" <?= (($row['qc_crx_stage'] ?? '') == 'QC_RECRX_COMPLETE') ? 'selected' : '' ?>>QC_RECRX_COMPLETE</option>
                                            <option value="Moved" <?= (($row['qc_crx_stage'] ?? '') == 'Moved') ? 'selected' : '' ?>>Moved</option>
                                        </select>
                                    </td>

                                    <!-- PAG_CRX_Stage Column -->
                                    <?php
                                        $assigned_pag_crx = trim($row['pag_crx_assigned_to'] ?? '');
                                        $pag_crx_stg = trim($row['pag_crx_stage'] ?? '');
                                        $pag_crx_done = in_array($pag_crx_stg, ['PAG_CRX_Compelete', 'Completed', 'Done']);
                                        $pag_crx_ip = (!$pag_crx_done && ($pag_crx_stg === 'PAG_CRX' || $pag_crx_stg === 'In Progress'));
                                        $pag_crx_curr_status = $pag_crx_done ? 'Completed' : ($pag_crx_ip ? 'In Progress' : 'Need to Assign');
                                        $pag_crx_state_cls = getUqAssignCellStateClass($assigned_pag_crx, $pag_crx_curr_status);
                                    ?>
                                    <td class="assignment-cell uq-assign-cell <?= $pag_crx_state_cls ?>" data-stage="pag_crx" data-id="<?= $row['id'] ?>" data-job-id="<?= $row['job_id'] ?>" style="<?= getUqAssignCellInlineStyle($assigned_pag_crx, $pag_crx_curr_status) ?> min-width: 180px;">
                                        <div class="mb-1">
                                            <input type="number" class="form-control form-control-sm p-1 text-center w-100" style="height: 22px; font-size: 11px;" placeholder="Count" value="<?= h($row['pag_crx_count'] ?? '0') ?>" onchange="updateInlineField(<?= $row['id'] ?>, 'pag_crx_count', this.value)">
                                        </div>
                                        <?php
                                            if (!isset($qc_crx_pause_map)) {
                                                $qc_crx_pause_map = loadStagePauseMap($mysqli, 'qc_crx');
                                            }
                                        ?>
                                        <?= renderUqAssignCellInner([
                                            'assigned_user'    => $assigned_pag_crx,
                                            'status'           => $pag_crx_curr_status,
                                            'is_tl_or_subtl'   => $is_tl_or_subtl,
                                            'current_username' => $current_username,
                                            'tms'              => $ts_filter_tms,
                                            'select_class'     => 'assign-select pag-crx-select-' . $row['id'],
                                            'assign_onchange'  => "updateInlineField(" . $row['id'] . ", 'pag_crx_assigned_to', this.value, this)",
                                            'ip_onchange'      => "uqQcCrxTogglePagStage(this, " . $row['id'] . ", 'PAG_CRX')",
                                            'done_onchange'    => "uqQcCrxTogglePagStage(this, " . $row['id'] . ", 'PAG_CRX_Compelete')",
                                            'placeholder'      => 'Select PAG-CRX TM',
                                            'completed_clean'  => true,
                                            'allow_self_assign' => true,
                                            'show_all_members'  => true,
                                            'show_pause_btn'    => true,
                                            'is_paused'         => !empty($qc_crx_pause_map[(int)$row['id']]['pag_crx']),
                                            'pause_onclick'     => 'uqQcCrxTogglePause(this, ' . $row['id'] . ", 'pag_crx')",
                                        ]) ?>
                                    </td>

                                    <!-- IMG_CRX Column -->
                                    <?php
                                        $img_crx_val = trim($row['img_crx_stage'] ?? '');
                                        if ($img_crx_val === '' && in_array($row['img_tab_stage'] ?? '', ['IMG_CRX', 'IMG_COMPLETE'], true)) {
                                            $img_crx_val = $row['img_tab_stage'];
                                        }
                                    ?>
                                    <td>
                                        <select class="form-select form-select-sm p-1" style="min-width: 120px; font-size: 11px; <?= getStageSelectStyle($img_crx_val) ?>" 
                                                onchange="applyStageColor(this); updateInlineField(<?= $row['id'] ?>, 'img_crx_stage', this.value)">
                                            <option value="">Select</option>
                                            <option value="IMG_CRX" <?= ($img_crx_val == 'IMG_CRX') ? 'selected' : '' ?>>IMG_CRX</option>
                                            <option value="IMG_COMPLETE" <?= ($img_crx_val == 'IMG_COMPLETE') ? 'selected' : '' ?>>IMG_COMPLETE</option>
                                        </select>
                                    </td>

                                    <!-- TAB_CRX Column -->
                                    <?php
                                        $tab_crx_val = trim($row['tab_crx_stage'] ?? '');
                                        if ($tab_crx_val === '' && in_array($row['img_tab_stage'] ?? '', ['TAB_CRX', 'TAB_COMPLETE'], true)) {
                                            $tab_crx_val = $row['img_tab_stage'];
                                        }
                                    ?>
                                    <td>
                                        <select class="form-select form-select-sm p-1" style="min-width: 120px; font-size: 11px; <?= getStageSelectStyle($tab_crx_val) ?>" 
                                                onchange="applyStageColor(this); updateInlineField(<?= $row['id'] ?>, 'tab_crx_stage', this.value)">
                                            <option value="">Select</option>
                                            <option value="TAB_CRX" <?= ($tab_crx_val == 'TAB_CRX') ? 'selected' : '' ?>>TAB_CRX</option>
                                            <option value="TAB_COMPLETE" <?= ($tab_crx_val == 'TAB_COMPLETE') ? 'selected' : '' ?>>TAB_COMPLETE</option>
                                        </select>
                                    </td>
                                    
                                    <!-- Upload By Dropdown -->
                                    <td>
                                        <select class="form-select form-select-sm p-1" style="min-width: 100px; font-size: 11px;" onchange="updateInlineField(<?= $row['id'] ?>, 'upload_by', this.value)">
                                            <option value="">Select TM</option>
                                            <?php foreach ($ts_filter_tms as $tm): ?>
                                                <option value="<?= h($tm['employee_username']) ?>" <?= (($row['upload_by'] ?? '') == $tm['employee_username']) ? 'selected' : '' ?>>
                                                    <?= h($tm['employee_name']) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                    <!-- Due Date -->
                                    <td>
                                        <?php 
                                        $due = $computed_due ?: ($row['job_due_date'] ?? $row['due_date'] ?? '');
                                        if ($due && $due != '0000-00-00' && $due != '0000-00-00 00:00:00'): 
                                        ?>
                                            <span class="due-date <?= $due_class ?>">
                                                <?= formatDate(substr($due, 0, 10), 'd M') ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="text-muted">&mdash;</span>
                                        <?php endif; ?>
                                    </td>
                                    <!-- Path (Dynamic Colors Logic) -->
                                    <?php 
                                        $path_val = $row['path'] ?? '';
                                        $path_class = '';
                                        if (strtoupper($path_val) === 'CRX') {
                                            $path_class = 'bg-warning text-dark'; // ORANGE
                                        } elseif (in_array($row['status'] ?? '', ['Completed', 'Done']) && !empty($path_val)) {
                                            $path_class = 'bg-success text-white'; // GREEN
                                        }
                                    ?>
                                    <td>
                                        <input type="text" class="form-control form-control-sm p-1 <?= $path_class ?>" style="min-width: 130px; font-size: 11px;" placeholder="Enter Path" value="<?= h($path_val) ?>" onchange="updateInlineField(<?= $row['id'] ?>, 'path', this.value); setTimeout(() => window.location.reload(), 500);">
                                    </td>
                                    <!-- Status Column with Move Button -->
                                    <td style="text-align: center; vertical-align: middle;">
                                        <button type="button" class="btn btn-sm btn-success move-btn-<?= $row['id'] ?>"
                                                style="font-size: 11px; padding: 3px 10px; font-weight: 600; border-radius: 4px;"
                                                onclick="moveToReport(<?= $row['id'] ?>, <?= $row['job_id'] ?>)"
                                                title="Move to QC Report">
                                            <i class="fas fa-paper-plane me-1"></i> Move
                                        </button>
                                    </td>

                                    <!-- TAT Column -->
                                    <?php
                                        $qc_done = in_array($row['status'] ?? '', ['Completed', 'Done']);
                                        $end_d = $qc_done ? ($row['qc_date'] ?: $row['last_updated']) : null;
                                        $tat = getWorkingDaysWithoutSunday($row['date_received'] ?? $row['created_at'], $end_d);
                                        $bg = $qc_done ? 'bg-success' : ($tat > 5 ? 'bg-danger' : 'bg-warning text-dark');
                                    ?>
                                                                        <td>
                                        <span class="badge <?= $bg ?>"><?= $tat ?> <?= ($tat == 1) ? 'Day' : 'Days' ?></span>
                                    </td>
                                    <td style="width: 680px; min-width: 680px; max-width: 680px; white-space: normal !important; word-break: break-word; overflow-wrap: anywhere; font-size: 0.78rem; text-align: left; vertical-align: middle;">
                                        <?php if (!empty($row['job_notes'])): ?>
                                            <div style="width: 660px; max-width: 660px; white-space: normal !important; word-break: break-word; overflow-wrap: anywhere; line-height: 1.25;"><?= nl2br(h($row['job_notes'])) ?></div>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="26" class="empty-state">
                                    <i class="fas fa-check-circle"></i>
                                    <h6>No Pending QC Assignments</h6>
                                    <p class="text-muted small">All jobs have been assigned, or there are no jobs that have completed the PAG phase yet.</p>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Pagination Info -->
        <?php if ($qc_result && $qc_result->num_rows > 0): ?>
            <div class="row mt-3">
                <div class="col-12">
                    <div class="d-flex justify-content-between align-items-center">
                        <small class="text-muted">
                            <i class="fas fa-list me-1"></i> Showing <?= $qc_result->num_rows ?> ready job(s)
                        </small>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <script>
        // Show notification
        function showNotification(type, message) {
            const container = document.getElementById('notificationContainer');
            const notification = document.createElement('div');
            notification.className = `alert alert-${type} alert-dismissible fade show notification`;
            notification.setAttribute('role', 'alert');
            notification.innerHTML = `
                <div class="d-flex align-items-center">
                    <i class="fas ${type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'} me-2"></i>
                    <div>${message}</div>
                    <button type="button" class="btn-close ms-3" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            `;
            container.appendChild(notification);
            
            setTimeout(() => { notification.remove(); }, 5000);
        }
        
        // Stage Dynamic Color Application
        function applyStageColor(element) {
            if (!element) return;
            const val = (element.value || '').toUpperCase();
            if (val.includes('COMPLETE') || val.includes('COMPELETE')) {
                element.style.setProperty('background-color', '#198754', 'important');
                element.style.setProperty('color', '#ffffff', 'important');
                element.style.setProperty('font-weight', '600', 'important');
            } else if (val.includes('CRX')) {
                element.style.setProperty('background-color', '#fd7e14', 'important');
                element.style.setProperty('color', '#ffffff', 'important');
                element.style.setProperty('font-weight', '600', 'important');
            } else {
                element.style.removeProperty('background-color');
                element.style.removeProperty('color');
                element.style.removeProperty('font-weight');
            }
        }

        // Move to QC Report
        function moveToReport(qcId, jobId) {
            if (!confirm('Are you sure you want to move this job to QC Report?')) {
                return;
            }
            showLoading();
            fetch('?', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'ajax=move_to_report&qc_id=' + qcId + '&job_id=' + jobId
            })
            .then(response => response.json())
            .then(data => {
                hideLoading();
                if (data.success) {
                    showNotification('success', 'Moved to QC Report successfully!');
                    const rowElem = document.getElementById('row-' + qcId);
                    if (rowElem) {
                        rowElem.style.transition = 'all 0.5s';
                        rowElem.style.opacity = '0';
                        setTimeout(() => { rowElem.remove(); }, 500);
                    } else {
                        setTimeout(() => window.location.reload(), 500);
                    }
                } else {
                    showNotification('danger', 'Error moving to report: ' + (data.message || ''));
                }
            })
            .catch(error => {
                hideLoading();
                console.error('Error:', error);
                showNotification('danger', 'Error processing request');
            });
        }

        // Show loading overlay
        function showLoading() { document.getElementById('loadingOverlay').classList.add('active'); }
        function hideLoading() { document.getElementById('loadingOverlay').classList.remove('active'); }

        // Scroll Position Preservation
        function saveScrollPositions() {
            const tableResp = document.querySelector('.table-responsive');
            if (tableResp) {
                sessionStorage.setItem('tl_qc_crx_assign_table_x', tableResp.scrollLeft);
                sessionStorage.setItem('tl_qc_crx_assign_table_y', tableResp.scrollTop);
            }
            sessionStorage.setItem('tl_qc_crx_assign_win_x', window.scrollX || 0);
            sessionStorage.setItem('tl_qc_crx_assign_win_y', window.scrollY || 0);
        }

        function restoreScrollPositions() {
            const tableX = sessionStorage.getItem('tl_qc_crx_assign_table_x');
            const tableY = sessionStorage.getItem('tl_qc_crx_assign_table_y');
            const winX = sessionStorage.getItem('tl_qc_crx_assign_win_x');
            const winY = sessionStorage.getItem('tl_qc_crx_assign_win_y');
            
            const tableResp = document.querySelector('.table-responsive');
            if (tableResp && tableX !== null) {
                tableResp.scrollLeft = parseFloat(tableX);
                if (tableY !== null) tableResp.scrollTop = parseFloat(tableY);
            }
            if (winX !== null || winY !== null) {
                window.scrollTo(parseFloat(winX || 0), parseFloat(winY || 0));
            }
        }

        document.addEventListener('DOMContentLoaded', () => {
            restoreScrollPositions();
            const tableResp = document.querySelector('.table-responsive');
            if (tableResp) {
                tableResp.addEventListener('scroll', () => {
                    sessionStorage.setItem('tl_qc_crx_assign_table_x', tableResp.scrollLeft);
                }, { passive: true });
            }
        });
        window.addEventListener('beforeunload', saveScrollPositions);

        // Status Update Function
        function updateStatus(qcId, newStatus) {
            if (newStatus === 'Completed') {
                let row = document.getElementById('row-' + qcId);
                if (row) {
                    let startInput = row.querySelector('input[title="QC Start"]');
                    let endInput = row.querySelector('input[title="QC End"]');
                    if (startInput && endInput) {
                        if (!startInput.value || !endInput.value) {
                            showNotification('danger', 'Please enter both Start Time and End Time before marking as Completed!');
                            setTimeout(() => { window.location.reload(); }, 1500);
                            return; 
                        }
                    }
                }
            }
            showLoading();
            fetch('qc_crx_assign_tm.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'ajax=update_status&qc_id=' + qcId + '&status=' + encodeURIComponent(newStatus)
            })
            .then(response => response.json())
            .then(data => {
                hideLoading();
                if (data.success) {
                    showNotification('success', 'Status updated successfully!');
                    setTimeout(() => { window.location.reload(); }, 500);
                } else { 
                    showNotification('danger', 'Error updating status: ' + (data.message || '')); 
                    setTimeout(() => { window.location.reload(); }, 1500);
                }
            }).catch(error => { 
                hideLoading(); console.error('Error:', error); 
                setTimeout(() => { window.location.reload(); }, 1500);
            });
        }

        function uqQcCrxTogglePause(btn, qcId, stage) {
            if (!btn) return;
            btn.disabled = true;
            fetch('qc_crx_assign_tm.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'ajax=toggle_pause&qc_id=' + qcId + '&stage=' + encodeURIComponent(stage)
            })
            .then(r => r.json())
            .then(data => {
                btn.disabled = false;
                if (data.success) {
                    const isPaused = (parseInt(data.is_paused, 10) === 1);
                    btn.setAttribute('data-paused', isPaused ? '1' : '0');
                    btn.classList.toggle('is-paused', isPaused);
                    btn.title = isPaused ? 'Paused - Click to Resume' : 'Pause Timer';
                    btn.innerHTML = `<i class="fas ${isPaused ? 'fa-play' : 'fa-pause'}"></i>`;
                    const cell = btn.closest('td.uq-assign-cell');
                    const doneChk = cell ? cell.querySelector('.uq-chk-done') : null;
                    if (doneChk) {
                        doneChk.disabled = isPaused;
                        doneChk.style.cursor = isPaused ? 'not-allowed' : 'pointer';
                        doneChk.style.opacity = isPaused ? '0.55' : '1';
                        doneChk.closest('label').title = isPaused
                            ? 'Paused - Resume first before marking Completed'
                            : 'Completed';
                    }
                    showNotification('info', isPaused ? 'Timer paused.' : 'Timer resumed.');
                } else {
                    showNotification('danger', data.message || 'Failed to toggle pause.');
                }
            })
            .catch(() => {
                btn.disabled = false;
                showNotification('danger', 'Network error toggling pause.');
            });
        }

        function uqQcCrxTogglePagStage(chk, qcId, targetStage) {
            const cell = chk.closest('td.uq-assign-cell');
            const prevState = uqGetCellPrevState(cell);
            const pauseBtn = cell ? cell.querySelector('.uq-btn-pause') : null;
            if (chk.checked && targetStage !== 'PAG_CRX' && pauseBtn && pauseBtn.getAttribute('data-paused') === '1') {
                chk.checked = false;
                showNotification('warning', 'Task is paused. Please resume it first before marking as Completed.');
                return;
            }
            let newStage = targetStage;
            let uiState = 'Assigned';

            if (targetStage === 'PAG_CRX') {
                if (chk.checked) {
                    newStage = 'PAG_CRX';
                    uiState = 'In Progress';
                } else {
                    newStage = '';
                    uiState = 'Assigned';
                }
            } else {
                if (chk.checked) {
                    newStage = 'PAG_CRX_Compelete';
                    uiState = 'Completed';
                } else {
                    newStage = 'PAG_CRX';
                    uiState = 'In Progress';
                }
            }

            uqSyncCheckboxesFromState(cell, uiState);
            const ipChk = cell ? cell.querySelector('.uq-chk-ip') : null;
            const doneChk = cell ? cell.querySelector('.uq-chk-done') : null;
            if (ipChk) ipChk.disabled = true;
            if (doneChk) doneChk.disabled = true;

            fetch('qc_crx_assign_tm.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'ajax=inline_edit&qc_id=' + qcId + '&field=pag_crx_stage&value=' + encodeURIComponent(newStage)
            })
            .then(response => response.json())
            .then(data => {
                if (ipChk) ipChk.disabled = false;
                if (doneChk) doneChk.disabled = false;
                if (data.success) {
                    showNotification('success', 'Updated successfully!');
                    if (uiState === 'Completed' && cell) {
                        const sel = cell.querySelector('select.assign-select');
                        const assignedId = sel ? (sel.getAttribute('data-assigned') || '') : '';
                        const nameEl = cell.querySelector('.uq-tm-name');
                        const dispName = nameEl ? nameEl.textContent.trim() : assignedId;
                        uqSetCompletedCleanView(cell, dispName, assignedId, <?= $is_tl_or_subtl ? 'true' : 'false' ?>);
                    } else if (pauseBtn) {
                        const isIp = (uiState === 'In Progress');
                        pauseBtn.disabled = !isIp;
                        if (!isIp) {
                            pauseBtn.setAttribute('data-paused', '0');
                            pauseBtn.classList.remove('is-paused');
                            pauseBtn.innerHTML = '<i class="fas fa-pause"></i>';
                            pauseBtn.title = 'Start In Progress first to Pause';
                        } else {
                            pauseBtn.title = 'Pause Timer';
                        }
                    }
                } else {
                    uqSyncCheckboxesFromState(cell, prevState);
                    showNotification('danger', 'Update failed: ' + (data.message || 'Unknown error'));
                }
            }).catch(error => {
                if (ipChk) ipChk.disabled = false;
                if (doneChk) doneChk.disabled = false;
                uqSyncCheckboxesFromState(cell, prevState);
                console.error('Error:', error);
            });
        }

        // Inline Field Editor (For Time)
        function updateInlineField(qcId, field, value, element = null) {
            if (field === 'pag_crx_assigned_to') {
                const isTlOrSubtl = <?= $is_tl_or_subtl ? 'true' : 'false' ?>;
                const currentUsername = <?= json_encode($current_username) ?>;
                const assignedVal = element ? (element.getAttribute('data-assigned') || '').trim() : '';
                if (!isTlOrSubtl) {
                    if (assignedVal !== '') {
                        showNotification('warning', 'Only SubTL and Team Lead have access to reassign members.');
                        if (element) element.value = assignedVal;
                        return;
                    }
                }
            }
            if ((field.includes('start_time') || field.includes('end_time')) && value !== '') {
                const now = new Date();
                const currentHour = String(now.getHours()).padStart(2, '0');
                const currentMinute = String(now.getMinutes()).padStart(2, '0');
                const currentTime = currentHour + ':' + currentMinute;
                if (value !== currentTime) {
                    if (element) { element.value = currentTime; value = currentTime; } 
                    else { return; }
                }
            }
            showLoading();
            fetch('qc_crx_assign_tm.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'ajax=inline_edit&qc_id=' + qcId + '&field=' + encodeURIComponent(field) + '&value=' + encodeURIComponent(value)
            })
            .then(response => response.json())
            .then(data => {
                hideLoading();
                if (data.success) { 
                    showNotification('success', 'Updated successfully!'); 
                    if (field === 'pag_crx_assigned_to' && element) {
                        element.setAttribute('data-assigned', value);
                        element.setAttribute('data-previous', value);
                        const cell = element.closest('td.uq-assign-cell');
                        const selectedOpt = element.options[element.selectedIndex];
                        const tmName = selectedOpt ? (selectedOpt.textContent || value).trim() : value;
                        const isTlOrSubtl = <?= $is_tl_or_subtl ? 'true' : 'false' ?>;
                        if (cell && value) {
                            const currSt = uqGetCellPrevState(cell);
                            const nextSt = (currSt === 'Need to Assign') ? 'Assigned' : currSt;
                            uqOnMemberAssigned(
                                cell,
                                value,
                                tmName,
                                isTlOrSubtl,
                                nextSt,
                                `uqQcCrxTogglePagStage(this, ${qcId}, 'PAG_CRX')`,
                                `uqQcCrxTogglePagStage(this, ${qcId}, 'PAG_CRX_Compelete')`,
                                true,
                                `uqQcCrxTogglePause(this, ${qcId}, 'pag_crx')`
                            );
                        }
                    }
                } else { 
                    showNotification('danger', 'Update failed: ' + (data.message || 'Unknown error')); 
                    if (field === 'pag_crx_assigned_to' && element) {
                        element.value = element.getAttribute('data-assigned') || '';
                    }
                }
            }).catch(error => { 
                hideLoading(); 
                console.error('Error:', error); 
                if (field === 'pag_crx_assigned_to' && element) {
                    element.value = element.getAttribute('data-assigned') || '';
                }
            });
        }
        
        // Quick assign function
        function quickAssign(qcId, jobId, selectElement) {
            const selectedValue = (selectElement.value || '').trim();
            const isTlOrSubtl = <?= $is_tl_or_subtl ? 'true' : 'false' ?>;
            const currentUsername = <?= json_encode($current_username) ?>;
            const assignedVal = (selectElement.getAttribute('data-assigned') || '').trim();
            const prevVal = (selectElement.getAttribute('data-previous') || assignedVal).trim();
            
            // If empty selection, revert back to assignedVal
            if (!selectedValue) {
                selectElement.value = assignedVal;
                return;
            }
            
            // Permission check for Executive
            if (!isTlOrSubtl) {
                if (assignedVal !== '') {
                    showNotification('warning', 'Only SubTL and Team Lead have access to reassign members.');
                    selectElement.value = assignedVal;
                    selectElement.setAttribute('data-previous', assignedVal);
                    return;
                }
                if (selectedValue !== currentUsername) {
                    showNotification('warning', 'Only SubTL and Team Lead have access to assign to other members.');
                    selectElement.value = '';
                    selectElement.setAttribute('data-previous', '');
                    return;
                }
            }
            
            const selectedOption = selectElement.options[selectElement.selectedIndex];
            const tmName = selectedOption.getAttribute('data-name') || selectedValue;
            
            showLoading();
            selectElement.disabled = true;
            
            // Send AJAX
            fetch('?', { // Self-posting
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'ajax=quick_assign&qc_id=' + encodeURIComponent(qcId) + '&job_id=' + encodeURIComponent(jobId) + '&assigned_to=' + encodeURIComponent(selectedValue)
            })
            .then(response => response.json())
            .then(data => {
                hideLoading();
                selectElement.disabled = false;
                
                if (data.success) {
                    showNotification('success', `QC assigned to ${tmName} successfully!`);
                    selectElement.setAttribute('data-assigned', selectedValue);
                    selectElement.setAttribute('data-previous', selectedValue);
                    document.getElementById('row-' + qcId).classList.add('assigned');
                    setTimeout(() => { window.location.reload(); }, 500); // Reloads to apply Purple Color & In Progress status
                } else {
                    showNotification('danger', data.message || 'Assignment failed');
                    selectElement.value = assignedVal || '';
                    selectElement.setAttribute('data-previous', assignedVal || '');
                }
            })
            .catch(error => {
                hideLoading();
                selectElement.disabled = false;
                showNotification('danger', 'Network error. Please try again.');
                console.error('Error:', error);
                selectElement.value = assignedVal || '';
                selectElement.setAttribute('data-previous', assignedVal || '');
            });
        }
    </script>

    <script>
    function updatePurpleCells() {
        const now = new Date();
        const curHours = now.getHours();
        const curMinutes = now.getMinutes();
        const curTime = (curHours < 10 ? '0' : '') + curHours + ':' + (curMinutes < 10 ? '0' : '') + curMinutes;
        const curDate = now.toISOString().slice(0, 10);

        document.querySelectorAll('tbody tr[data-date]').forEach(function(row) {
            const jobDate = row.getAttribute('data-date') || curDate;
            const procClean = (row.getAttribute('data-process') || '').toUpperCase().replace(/\s+/g, '');
            const isCeTs = procClean.includes('CE+TS') || procClean.includes('CE+PAG');
            const isTs = !isCeTs && (procClean.includes('TS') || procClean.includes('PAG'));

            const recCell = row.querySelector('td.col-rec-date');
            const leCell = row.querySelector('td.col-le-moved');

            if (recCell) {
                recCell.classList.remove('cell-light-purple', 'cell-dark-purple');
                if (isTs && (jobDate < curDate || (jobDate === curDate && curTime >= '14:00'))) {
                    recCell.classList.add('cell-light-purple');
                    recCell.style.setProperty('background-color', '#f3e8ff', 'important');
                }
            }
            if (leCell) {
                leCell.classList.remove('cell-light-purple', 'cell-dark-purple');
                if (isCeTs && (jobDate < curDate || (jobDate === curDate && curTime >= '16:00'))) {
                    leCell.classList.add('cell-dark-purple');
                    leCell.style.setProperty('background-color', '#d8b4fe', 'important');
                }
            }
        });
    }
    updatePurpleCells();
    setInterval(updatePurpleCells, 30000);
    </script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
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
</body>
</html>