<?php
// Start a session if one is not already active
if (session_status() === PHP_SESSION_NONE) {
    session_start();
    if(isset($_SESSION['uid'])) $exeid=$_SESSION['uid'];
}
$current_user_id = $_SESSION['uid'] ?? 0;
$current_username = $_SESSION['username'] ?? '';
$role_name = $_SESSION['role_name'] ?? '';
require_once __DIR__ . '/../uq_due_date_helper.php';

// Role & permission configuration:
$current_folder = basename(__DIR__);
$is_tl_or_subtl = false;
if ($current_folder === 'Team_Lead' || $current_folder === 'SubTL') {
    $is_tl_or_subtl = true;
    if (isset($_SESSION['role_name']) && $_SESSION['role_name'] === 'TM') {
        $is_tl_or_subtl = false;
    }
}
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require 'db.php';
require_once __DIR__ . '/../stage_pause_helper.php';
date_default_timezone_set('Asia/Kolkata');

// Ensure journal & issue columns exist in jobs table
$check_j_col = $mysqli->query("SHOW COLUMNS FROM jobs LIKE 'journal'");
if ($check_j_col && $check_j_col->num_rows == 0) {
    $mysqli->query("ALTER TABLE jobs ADD COLUMN journal VARCHAR(255) NULL DEFAULT NULL AFTER client_id");
}
$check_i_col = $mysqli->query("SHOW COLUMNS FROM jobs LIKE 'issue'");
if ($check_i_col && $check_i_col->num_rows == 0) {
    $mysqli->query("ALTER TABLE jobs ADD COLUMN issue VARCHAR(255) NULL DEFAULT NULL AFTER journal");
}

// --- AUTO FIX DB SCHEMA (Add missing columns automatically) ---
$check_columns = [
    'le_start_time' => "TIME NULL DEFAULT NULL",
    'le_end_time' => "TIME NULL DEFAULT NULL",
    'le_qc_start_time' => "TIME NULL DEFAULT NULL",
    'le_qc_end_time' => "TIME NULL DEFAULT NULL",
    'assigned_to_le_qc' => "VARCHAR(100) NULL DEFAULT NULL",
    'wc_exref' => "VARCHAR(50) NULL DEFAULT NULL",
    'status_button' => "VARCHAR(100) NULL DEFAULT NULL",
    'priority' => "VARCHAR(50) NULL DEFAULT NULL",
    'remarks' => "VARCHAR(255) NULL DEFAULT NULL",
    'le_comp_date' => "DATE NULL DEFAULT NULL",
    'leqc_comp_date' => "DATE NULL DEFAULT NULL",
    'moved_by' => "VARCHAR(100) NULL DEFAULT NULL"
];
foreach ($check_columns as $col => $definition) {
    $check = $mysqli->query("SHOW COLUMNS FROM le LIKE '$col'");
    if ($check && $check->num_rows == 0) {
        $mysqli->query("ALTER TABLE le ADD COLUMN $col $definition");
    }
}

// Change status column to VARCHAR if it is ENUM
$check_status = $mysqli->query("SHOW COLUMNS FROM le LIKE 'status'");
if ($check_status) {
    $col_data = $check_status->fetch_assoc();
    if (strpos(strtolower($col_data['Type']), 'enum') !== false) {
        $mysqli->query("ALTER TABLE le MODIFY COLUMN status VARCHAR(100) DEFAULT 'Need to Assign'");
    }
}
// --------------------------------------------------------------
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

function formatDate($date, $format = 'd-m-Y') {
    if (!$date || $date === '0000-00-00' || $date === '0000-00-00 00:00:00') return '';
    $dateOnly = substr(trim((string)$date), 0, 10);
    $dateObj = DateTime::createFromFormat('Y-m-d', $dateOnly);
    return $dateObj ? $dateObj->format($format) : $date;
}

// Get current user info
$current_user_id = $_SESSION['uid'] ?? 0;
$current_username = $_SESSION['username'] ?? '';
$role_name = $_SESSION['role_name'] ?? '';
require_once __DIR__ . '/../uq_due_date_helper.php';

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

// Get ONLY UQ Team Members (TL: T.G. Bragadeeshwaran, SubTLs, and TMs)
$les = [];
$le_query = "SELECT em.employee_id, em.employee_username, em.employee_name, em.user_role_id
             FROM employee_master em 
             LEFT JOIN user_role_master ur ON em.user_role_id = ur.role_id
             WHERE em.status = 'Active' 
             AND (
                 em.reporting_manager LIKE '%Bragadeeshwaran%' 
                 OR em.employee_name LIKE '%Bragadeeshwaran%'
                 OR em.employee_username = 'TPS002'
                 OR em.employee_name LIKE '%Jayachandran%'
                 OR em.reporting_manager LIKE '%Jayachandran%'
                 OR em.employee_username IN ('TPS005', 'TPS032')
                 OR em.employee_name LIKE '%Dhanalakshmi%'
                 OR em.employee_name LIKE '%Manjuparkavi%'
             )
             ORDER BY em.employee_name ASC";
$res_les = $mysqli->query($le_query);
if ($res_les) {
    while ($le = $res_les->fetch_assoc()) {
        $les[] = $le;
    }
}

// Only LE team members for filter section dropdown
$le_filter_tms = [];
$res_le_filter = $mysqli->query("SELECT em.employee_id, em.employee_username, em.employee_name 
                                FROM employee_master em 
                                WHERE (em.reporting_manager LIKE '%Bragadeeshwaran%' OR em.reporting_manager = 'T.G. Bragadeeshwaran') 
                                  AND em.status = 'Active' 
                                  AND (FIND_IN_SET('2', REPLACE(em.process, ' ', '')) OR em.process = 'LE' OR em.team_id = 10) 
                                ORDER BY em.employee_name ASC");
if ($res_le_filter) {
    while ($le = $res_le_filter->fetch_assoc()) {
        $le_filter_tms[] = $le;
    }
}

// --- START: Status Update AJAX ---
if (isset($_POST['ajax']) && $_POST['ajax'] == 'toggle_pause') {
    header('Content-Type: application/json');
    $le_id = (int)($_POST['le_id'] ?? 0);
    $stage = trim((string)($_POST['stage'] ?? ''));
    echo json_encode(handleStagePauseAjax($mysqli, 'le', $le_id, $stage, ['le', 'le_qc']));
    exit;
}

if (isset($_POST['ajax']) && $_POST['ajax'] == 'update_status') {
    header('Content-Type: application/json');
    $le_id = (int)$_POST['le_id'];
    $target_type = $_POST['type'] ?? 'le';
    $new_status = trim($_POST['status']);

    // Fetch current status and times to validate
    $get_stat = $mysqli->prepare("SELECT status, assigned_to_le, le_start_time, le_end_time, le_qc_start_time, le_qc_end_time FROM le WHERE id = ?");
    $get_stat->bind_param("i", $le_id);
    $get_stat->execute();
    $curr_data = $get_stat->get_result()->fetch_assoc();
    $curr_status = $curr_data['status'] ?? '';
    $get_stat->close();

    // Auto-record Start/End times on status change (manual timing boxes removed)
    $db_status = $curr_status; // default to current

    $le_side_done = in_array($curr_status, ['LE Done', 'Completed', 'LE & LE-QC Done']);
    $qc_side_done = in_array($curr_status, ['LE-QC Done', 'Completed', 'LE & LE-QC Done']);

    if ($target_type === 'le') {
        if ($new_status === 'Completed') {
            if (isStagePaused($mysqli, 'le', $le_id, 'le')) {
                echo json_encode(['success' => false, 'message' => 'Please resume the task before marking it as Completed.']);
                exit;
            }
            $db_status = $qc_side_done ? 'Completed' : 'LE Done';
            $update_query = "UPDATE le SET status = ?, le_comp_date = CURDATE(), le_date = COALESCE(le_date, CURDATE()), le_start_time = COALESCE(NULLIF(le_start_time, '00:00:00'), CURTIME()), le_end_time = CURTIME(), last_updated = NOW() WHERE id = ?";
        } elseif ($new_status === 'In Progress') {
            $db_status = $qc_side_done ? 'LE-QC Done' : 'In Progress';
            $update_query = "UPDATE le SET status = ?, le_comp_date = NULL, le_start_time = COALESCE(NULLIF(le_start_time, '00:00:00'), CURTIME()), le_end_time = NULL, last_updated = NOW() WHERE id = ?";
        } else {
            $db_status = $qc_side_done ? 'LE-QC Done' : 'Need to Assign';
            $update_query = "UPDATE le SET status = ?, le_comp_date = NULL, le_start_time = NULL, le_end_time = NULL, last_updated = NOW() WHERE id = ?";
        }
    } elseif ($target_type === 'le_qc') {
        if ($new_status === 'Completed') {
            if (isStagePaused($mysqli, 'le', $le_id, 'le_qc')) {
                echo json_encode(['success' => false, 'message' => 'Please resume the task before marking it as Completed.']);
                exit;
            }
            $le_assigned_db = trim((string)($curr_data['assigned_to_le'] ?? '')) !== '';
            $le_has_start_db = !empty($curr_data['le_start_time']) && $curr_data['le_start_time'] !== '00:00:00';
            if (!$le_side_done && ($le_assigned_db || $le_has_start_db)) {
                echo json_encode(['success' => false, 'message' => 'Please complete the LE Assignment first before completing LE-QC Assignment.']);
                exit;
            }
            $db_status = $le_side_done ? 'Completed' : 'LE-QC Done';
            $update_query = "UPDATE le SET status = ?, leqc_comp_date = CURDATE(), le_date = COALESCE(le_date, CURDATE()), le_qc_start_time = COALESCE(NULLIF(le_qc_start_time, '00:00:00'), CURTIME()), le_qc_end_time = CURTIME(), last_updated = NOW() WHERE id = ?";
        } elseif ($new_status === 'In Progress') {
            $db_status = $le_side_done ? 'LE Done' : 'In Progress';
            $update_query = "UPDATE le SET status = ?, leqc_comp_date = NULL, le_qc_start_time = COALESCE(NULLIF(le_qc_start_time, '00:00:00'), CURTIME()), le_qc_end_time = NULL, last_updated = NOW() WHERE id = ?";
        } else {
            $db_status = $le_side_done ? 'LE Done' : 'Need to Assign';
            $update_query = "UPDATE le SET status = ?, leqc_comp_date = NULL, le_qc_start_time = NULL, le_qc_end_time = NULL, last_updated = NOW() WHERE id = ?";
        }
    }

    $stmt = $mysqli->prepare($update_query);
    $stmt->bind_param("si", $db_status, $le_id);
    if ($stmt->execute()) {
        syncStagePauseLifecycle($mysqli, 'le', $le_id, $target_type, $new_status);
        echo json_encode(['success' => true, 'status' => $db_status]);
    } else {
        echo json_encode(['success' => false, 'message' => $mysqli->error]);
    }
    exit;
}

// --- START: Inline Edit AJAX (For Time) ---
if (isset($_POST['ajax']) && $_POST['ajax'] == 'inline_edit') {
    header('Content-Type: application/json');
    $le_id = (int)$_POST['le_id'];
    $field = $_POST['field'];
    $val = trim($_POST['value']);
    
    // ADDED: eq, images, and tables_count to allowed fields for inline editing
    $allowed_fields = ['eq', 'images', 'tables_count', 'le_start_time', 'le_end_time', 'le_qc_start_time', 'le_qc_end_time', 'word_count', 'wc_exref', 'status_button', 'remarks', 'priority'];
    if (in_array($field, $allowed_fields)) {
        $prev_sb_rem = '';
        if ($field === 'status_button' && $val === 'Moved') {
            $chk_stmt = $mysqli->prepare("SELECT le.status, le.status_button, le.remarks, ce.remarks AS ce_remarks FROM le LEFT JOIN ce ON ce.job_id = le.job_id WHERE le.id = ?");
            $chk_stmt->bind_param("i", $le_id);
            $chk_stmt->execute();
            $chk_res = $chk_stmt->get_result()->fetch_assoc();
            $chk_stmt->close();
            
            $chk_status = $chk_res['status'] ?? '';
            $is_fully_done = in_array($chk_status, ['Completed', 'Done', 'LE & LE-QC Done', 'LE-QC Done']);
            if (!$is_fully_done) {
                echo json_encode(['success' => false, 'message' => 'Cannot move! Please complete LE-QC Assignment first.']);
                exit;
            }
            $prev_sb_rem = trim((string)($chk_res['status_button'] ?? ''));
            if (in_array($prev_sb_rem, ['', 'Moved', 'Yet to move'], true)) {
                $prev_sb_rem = trim((string)($chk_res['remarks'] ?? ''));
            }
            if (in_array($prev_sb_rem, ['', 'Moved', 'Yet to move'], true)) {
                $prev_sb_rem = trim((string)($chk_res['ce_remarks'] ?? ''));
            }
            if (in_array($prev_sb_rem, ['Moved', 'Yet to move'], true)) $prev_sb_rem = '';
        }
        // Safe binding for time columns to avoid MySQL errors
        if ($val === '') {
            $stmt = $mysqli->prepare("UPDATE le SET $field = NULL, last_updated = NOW() WHERE id = ?");
            $stmt->bind_param("i", $le_id);
        } else {
            $stmt = $mysqli->prepare("UPDATE le SET $field = ?, last_updated = NOW() WHERE id = ?");
            $stmt->bind_param("si", $val, $le_id);
        }
        
        if ($stmt->execute()) {
            if (($field === 'status_button' || $field === 'remarks') && in_array(strtolower($val), ['query', 'query sent', 'query received'], true)) {
                require_once __DIR__ . '/../query_sync_helper.php';
                $q_job_stmt = $mysqli->prepare("SELECT j.job_date, COALESCE(NULLIF(c.team_client_name,''), c.client_name) AS client_name, j.journal_issue, j.article FROM le JOIN jobs j ON le.job_id = j.job_id LEFT JOIN client_master c ON j.client_id = c.client_id WHERE le.id = ?");
                $q_job = null;
                if ($q_job_stmt) {
                    $q_job_stmt->bind_param("i", $le_id);
                    $q_job_stmt->execute();
                    $q_job = $q_job_stmt->get_result()->fetch_assoc();
                    $q_job_stmt->close();
                }
                syncUqRemarkToQueries(
                    $mysqli,
                    'le:' . $le_id,
                    $val,
                    (string)($q_job['job_date'] ?? ''),
                    (string)($q_job['client_name'] ?? ''),
                    (string)($q_job['journal_issue'] ?? ''),
                    (string)($q_job['article'] ?? '')
                );
            }
            if ($field === 'status_button' && $val === 'Moved') {
                if ($current_username !== '') {
                    $u_mb = $mysqli->prepare("UPDATE le SET moved_by = ? WHERE id = ?");
                    if ($u_mb) {
                        $u_mb->bind_param("si", $current_username, $le_id);
                        $u_mb->execute();
                        $u_mb->close();
                    }
                }
                $u_disp = $mysqli->prepare("UPDATE jobs j JOIN job_master jm ON j.process_id = jm.job_id JOIN le ON le.job_id = j.job_id SET j.dispatch_date = CASE WHEN YEAR(j.dispatch_date) > 0 THEN j.dispatch_date ELSE CURDATE() END WHERE le.id = ? AND UPPER(REPLACE(jm.job_name, ' ', '')) IN ('CE', 'LE', 'CE+LE')");
                if ($u_disp) {
                    $u_disp->bind_param("i", $le_id);
                    $u_disp->execute();
                    $u_disp->close();
                }
                $le_carry = $mysqli->prepare("SELECT le.job_id, le.priority, le.remarks AS le_remarks, ce.remarks AS ce_remarks, ce.priority AS ce_priority FROM le LEFT JOIN ce ON ce.job_id = le.job_id WHERE le.id = ?");
                if ($le_carry) {
                    $le_carry->bind_param("i", $le_id);
                    $le_carry->execute();
                    $lc = $le_carry->get_result()->fetch_assoc();
                    $le_carry->close();
                    $jid = (int)($lc['job_id'] ?? 0);
                    $c_pri = trim((string)($lc['priority'] ?: ($lc['ce_priority'] ?? '')));
                    $c_rem = ($prev_sb_rem !== '') ? $prev_sb_rem : trim((string)($lc['le_remarks'] ?: ($lc['ce_remarks'] ?? '')));
                    if ($c_rem === 'Moved') $c_rem = '';
                    if ($jid > 0 && ($c_pri !== '' || $c_rem !== '')) {
                        $u_pag = $mysqli->prepare("UPDATE pag SET remarks = COALESCE(NULLIF(?, ''), remarks), priority = COALESCE(NULLIF(?, ''), priority) WHERE job_id = ?");
                        if ($u_pag) { $u_pag->bind_param("ssi", $c_rem, $c_pri, $jid); $u_pag->execute(); $u_pag->close(); }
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

// Handle AJAX quick assignment
if (isset($_POST['ajax']) && $_POST['ajax'] == 'quick_assign') {
    header('Content-Type: application/json');
    
    $le_id = (int)$_POST['le_id'];
    $job_id = (int)$_POST['job_id'];
    $type = $_POST['type'] ?? 'le'; 
    $assigned_to = trim($_POST['assigned_to'] ?? '');
    
    $response = ['success' => false, 'message' => ''];
    
    try {
        if (!in_array($type, ['le', 'le_qc'])) { throw new Exception('Invalid assignment type'); }
        if ($assigned_to === '' && !$is_tl_or_subtl) {
            echo json_encode(['success' => false, 'message' => 'Only SubTL and Team Lead have access to unassign members.']);
            exit;
        }
        
        // Fetch current LE record
        $get_le = $mysqli->prepare("SELECT id, job_id, status, assigned_to_le, assigned_to_le_qc FROM le WHERE id = ?");
        $get_le->bind_param("i", $le_id);
        $get_le->execute();
        $res = $get_le->get_result();
        if ($res->num_rows == 0) throw new Exception('LE record not found');
        $le_row = $res->fetch_assoc();
        $real_job_id = (int)$le_row['job_id'];
        $get_le->close();

        $already_assigned = '';
        if ($type === 'le') {
            $already_assigned = trim($le_row['assigned_to_le'] ?? '');
        } elseif ($type === 'le_qc') {
            $already_assigned = trim($le_row['assigned_to_le_qc'] ?? '');
        }

        // Permission check for Executive
        if (!$is_tl_or_subtl) {
            // Once assigned, Executive cannot change/reassign
            if (!empty($already_assigned)) {
                echo json_encode(['success' => false, 'message' => 'Only SubTL and Team Lead have access to reassign members.']);
                exit;
            }
            // Unassigned task: Executive can ONLY assign themself
            if ($assigned_to !== $current_username) {
                echo json_encode(['success' => false, 'message' => 'Only SubTL and Team Lead have access to assign to other members.']);
                exit;
            }
        }

        $mysqli->begin_transaction();
        
        // 1. Update LE table (support unassign when $assigned_to === '')
        if ($assigned_to === '') {
            if ($type == 'le') {
                $update_le = "UPDATE le SET assigned_to_le = NULL, le_start_time = NULL, le_end_time = NULL, le_comp_date = NULL, status = CASE WHEN status IN ('LE-QC Done', 'Completed', 'LE & LE-QC Done') THEN 'LE-QC Done' ELSE 'Need to Assign' END, last_updated = NOW() WHERE id = ?";
            } else {
                $update_le = "UPDATE le SET assigned_to_le_qc = NULL, le_qc_start_time = NULL, le_qc_end_time = NULL, leqc_comp_date = NULL, status = CASE WHEN status IN ('LE Done', 'Completed', 'LE & LE-QC Done') THEN 'LE Done' ELSE 'Need to Assign' END, last_updated = NOW() WHERE id = ?";
            }
            $stmt = $mysqli->prepare($update_le);
            $stmt->bind_param("i", $le_id);
        } else {
            if ($type == 'le') {
                $update_le = "UPDATE le SET assigned_to_le = ?, last_updated = NOW() WHERE id = ?";
            } elseif ($type == 'le_qc') {
                $update_le = "UPDATE le SET assigned_to_le_qc = ?, last_updated = NOW() WHERE id = ?";
            }
            $stmt = $mysqli->prepare($update_le);
            $stmt->bind_param("si", $assigned_to, $le_id);
        }
        if (!$stmt->execute()) { throw new Exception('Error updating LE: ' . $stmt->error); }
        $stmt->close();
        
        // 2. Update JOBS table (Syncing with jobs table, this is exactly how CE page works)
        if ($job_id > 0 && $type == 'le') {
            $stmt2 = $mysqli->prepare("UPDATE jobs SET assigned_le = NULLIF(?, ''), due_date_le = DATE_ADD(NOW(), INTERVAL 1 DAY) WHERE job_id = ?");
            if($stmt2) {
                $stmt2->bind_param("si", $assigned_to, $job_id);
                $stmt2->execute();
                $stmt2->close();
            }
        }
        
        $mysqli->commit();
        $response['success'] = true;
        $response['message'] = 'Assigned successfully';
        
    } catch (Exception $e) {
        $mysqli->rollback();
        $response['message'] = $e->getMessage();
    }
    echo json_encode($response);
    exit;
}

// Handle regular form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'assign_le') {
    $le_id = (int)$_POST['le_id'];
    $job_id = (int)$_POST['job_id'];
    $assigned_to_le = trim($_POST['assigned_to_le'] ?? '');
    $le_date = $_POST['le_date'] ?: date('Y-m-d');
    $notes = trim($_POST['notes'] ?? '');
    
    // Start transaction
    $mysqli->begin_transaction();
    
    try {
        // Update le table with assignment
        $update_le = "UPDATE le SET 
                      assigned_to_le = ?,
                      status = 'In Progress',
                      le_date = ?,
                      done_by = ?,
                      last_updated = NOW()
                      WHERE id = ?";
        
        $stmt = $mysqli->prepare($update_le);
        if (!$stmt) {
            throw new Exception('Error preparing statement: ' . $mysqli->error);
        }
        
        $stmt->bind_param("sssi", $assigned_to_le, $le_date, $current_username, $le_id);
        
        if (!$stmt->execute()) {
            throw new Exception('Error executing update: ' . $stmt->error);
        }
        
        $stmt->close();
        
        // Update jobs table with assigned_le
       /* if (!empty($assigned_to_le)) {
            $update_jobs = "UPDATE jobs SET 
                            assigned_le = ?,
                            due_date_le = DATE_ADD(NOW(), INTERVAL 1 DAY)
                            WHERE job_id = ?";
            
            $stmt2 = $mysqli->prepare($update_jobs);
            if ($stmt2) {
                $stmt2->bind_param("si", $assigned_to_le, $job_id);
                $stmt2->execute();
                $stmt2->close();
            }
        }
        */
        // Commit transaction
        $mysqli->commit();
        
        $msg = "LE assigned successfully";
        $type = "success";
        
    } catch (Exception $e) {
        // Rollback transaction on error
        $mysqli->rollback();
        $msg = "Error assigning LE: " . $e->getMessage();
        $type = "danger";
    }
    
    header("Location: le_assign_tm.php?msg=" . urlencode($msg) . "&type=" . $type);
    exit;
}

// Get filter parameters
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$status_filter = isset($_GET['status']) ? trim($_GET['status']) : '';
$le_tm_filter = isset($_GET['le_tm']) ? trim($_GET['le_tm']) : '';
$from_date = isset($_GET['from_date']) ? trim($_GET['from_date']) : '';
$to_date = isset($_GET['to_date']) ? trim($_GET['to_date']) : '';
$sort = isset($_GET['sort']) ? trim($_GET['sort']) : 'le.created_at';
$dir = isset($_GET['dir']) && strtoupper($_GET['dir']) == 'ASC' ? 'ASC' : 'DESC';

// Build the query for LE records where CE is completed and Moved
// Keep row on LE Assign page even if completed, until Status is selected as 'Moved'
$where_conditions = [
    "(le.status_button IS NULL OR le.status_button != 'Moved')",
    "(ce.status LIKE '%Completed%' OR ce.status LIKE '%Done%')", 
    "(ce.is_moved = 1 OR TRIM(COALESCE(ce.remarks, '')) = 'Moved')", 
    "(REPLACE(jm.job_name, ' ', '') IN ('CE+PAG', 'CE+TS', 'CE+TS+XML', 'CE+TS+QC', 'CE+TS+QC+XML', 'LE'))"
];

$params = [];
$types = '';

if (!empty($search)) {
    $where_conditions[] = "(c.client_name LIKE ? OR c.team_client_name LIKE ? OR le.issue LIKE ? OR le.articles LIKE ? OR le.process LIKE ? OR j.journal_issue LIKE ?)";
    $search_term = "%$search%";
    for ($i = 0; $i < 6; $i++) {
        $params[] = $search_term;
    }
    $types .= 'ssssss';
}

if (!empty($status_filter)) {
    $where_conditions[] = "le.status = ?";
    $params[] = $status_filter;
    $types .= 's';
}

if (!empty($le_tm_filter)) {
    $where_conditions[] = "(le.assigned_to_le = ? OR le.assigned_to_le_qc = ? OR j.assigned_le = ? OR ce.assigned_to_content = ? OR ce.assigned_to_img = ? OR j.assigned_ce = ? OR j.assigned_to = ?)";
    for ($k = 0; $k < 7; $k++) {
        $params[] = $le_tm_filter;
    }
    $types .= 'sssssss';
}

if (!empty($from_date)) {
    $where_conditions[] = "DATE(COALESCE(j.job_date, le.created_at)) >= ?";
    $params[] = $from_date;
    $types .= 's';
}

if (!empty($to_date)) {
    $where_conditions[] = "DATE(COALESCE(j.job_date, le.created_at)) <= ?";
    $params[] = $to_date;
    $types .= 's';
}

$where_sql = implode(' AND ', $where_conditions);

// Main query - Join with jobs and client_master to get CE completion status
// Main query - Join with jobs, client_master, and ce table to get exact columns
$le_query = "SELECT le.*, 
                    j.journal AS job_journal,
                    j.issue AS job_issue,
                    j.journal_issue, 
                    j.article,
                    j.process_id,
                    j.assigned_to,
                    j.assigned_ce,
                    j.assigned_le as job_assigned_le,
                    j.due_date as job_due_date,
                    j.due_date_le,
                    j.job_date,
                    j.notes as job_notes,
                    j.queries as job_queries,
                    j.word_count as job_word_count,
                    j.mail_subject,
                    c.client_name,
                    c.team_client_name,
                    c.client_id,
                    ce.status as ce_status_full,
                    ce.ce_status as ce_stage_status,
                    ce.ref_status as ce_ref_status,
                    ce.ref_qc_status as ce_ref_qc_status,
                    ce.fqa_status as ce_fqa_status,
                    ce.assigned_to_content as ce_assigned_to_content,
                    ce.remarks as ce_remarks,
                    ce.assigned_to_img,
                    ce.assigned_to_ref_qc,
                    ce.ref as ref_count,
                    ce.fqa_count as ce_fqa_count,
                    ce.eq as ce_eq,
                    ce.images as ce_images,
                    ce.tables_count as ce_tables,
                    ce.ce_date,
                    ce.created_at as ce_created_at,
                    DATEDIFF(COALESCE(j.due_date_le, j.due_date, CURDATE()), CURDATE()) as days_remaining
             FROM le 
             JOIN jobs j ON le.job_id = j.job_id
             LEFT JOIN client_master c ON j.client_id = c.client_id
             LEFT JOIN ce ON ce.job_id = j.job_id
             LEFT JOIN job_master jm ON j.process_id = jm.job_id
             WHERE $where_sql
             ORDER BY 
                CASE 
                    WHEN le.status IS NULL OR le.status = '' OR le.status = 'Pending' OR le.status = 'Need to Assign' THEN 1
                    WHEN le.status = 'In Progress' OR le.status = 'LE Done' OR le.status = 'LE-QC Done' THEN 2
                    ELSE 3
                END,
                $sort $dir";

$stmt = $mysqli->prepare($le_query);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$le_result = $stmt->get_result();
$stmt->close();

// Get unique statuses for filter dropdown
$status_query = "SELECT DISTINCT status FROM le WHERE status != 'Completed' AND status != 'Done' ORDER BY status";
$status_result = $mysqli->query($status_query);

// Get count statistics - Only for CE completed and Moved jobs
$stats_query = "SELECT 
                    COUNT(*) as total,
                    SUM(CASE WHEN le.status IS NULL OR le.status = '' OR le.status = 'Pending' OR le.status = 'Need to Assign' THEN 1 ELSE 0 END) as need_assign,
                    SUM(CASE WHEN le.status = 'In Progress' OR le.status = 'LE Done' OR le.status = 'LE-QC Done' OR le.status = 'Completed' THEN 1 ELSE 0 END) as in_progress,
                    SUM(CASE WHEN le.assigned_to_le IS NOT NULL AND le.assigned_to_le != '' THEN 1 ELSE 0 END) as assigned
                FROM le 
                JOIN jobs j ON le.job_id = j.job_id
                LEFT JOIN job_master jm ON j.process_id = jm.job_id
                LEFT JOIN ce ON ce.job_id = j.job_id
                WHERE (le.status_button IS NULL OR le.status_button != 'Moved')
                AND (ce.status LIKE '%Completed%' OR ce.status LIKE '%Done%')
                AND (ce.is_moved = 1 OR TRIM(COALESCE(ce.remarks, '')) = 'Moved')
                AND (REPLACE(jm.job_name, ' ', '') IN ('CE+PAG', 'CE+TS', 'CE+TS+XML', 'CE+TS+QC', 'CE+TS+QC+XML', 'LE'))";
$stats_result = $mysqli->query($stats_query);
$stats = $stats_result->fetch_assoc();

// Debug: Check what users are available (visible in HTML source)
/*
echo "<!-- DEBUG: Available team members (" . count($les) . " found) -->\n";
foreach ($les as $index => $le) {
    echo "<!-- DEBUG: " . ($index+1) . ". " . $le['employee_name'] . " (" . $le['employee_username'] . ") -->\n";
}
*/

// Fetch employee names for mapping
$emp_map = [];
$emp_res = $mysqli->query("SELECT employee_username, employee_name FROM employee_master");
if ($emp_res) {
    while ($e = $emp_res->fetch_assoc()) {
        $emp_map[$e['employee_username']] = $e['employee_name'];
    }
}

require 'header.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>LE Assign</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet" />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
                /* Remove increase/decrease spinner buttons from number inputs */
        input[type=number]::-webkit-inner-spin-button, 
        input[type=number]::-webkit-outer-spin-button { 
            -webkit-appearance: none; 
            margin: 0; 
        }
        input[type=number] { 
            -moz-appearance: textfield; 
        }
        * {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
        }
        
        body {
            background-color: #f8fafc;
        }
        
        .page-header {
            background: white;
            border-bottom: 1px solid #e2e8f0;
            padding: 1rem 0;
            margin-bottom: 1.5rem;
            box-shadow: 0 1px 3px rgba(0,0,0,0.05);
        }
        
        .stats-card {
            border-radius: 12px;
            padding: 1rem;
            display: flex;
            align-items: center;
            gap: 1rem;
            border: 1px solid rgba(0,0,0,0.05);
            box-shadow: 0 2px 4px rgba(0,0,0,0.02);
            transition: transform 0.2s;
        }
        .stats-card:hover { transform: translateY(-2px); }
        
        /* New Full Box Colors */
        .stats-card.card-total { background: #e0f2fe; border-color: #bae6fd; }
        .stats-card.card-need { background: #fef3c7; border-color: #fde68a; }
        .stats-card.card-progress { background: #dbeafe; border-color: #bfdbfe; }
        .stats-card.card-assigned { background: #dcfce7; border-color: #bbf7d0; }
        
        .stats-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            background: rgba(255,255,255,0.6); /* White transparency for icon bg */
        }
        
        .stats-icon.total { color: #0369a1; }
        .stats-icon.need { color: #92400e; }
        .stats-icon.progress { color: #1e40af; }
        .stats-icon.assigned { color: #166534; }
        
        .stats-icon.total {
            background: #e0f2fe;
            color: #0369a1;
        }
        
        .stats-icon.need {
            background: #fef3c7;
            color: #92400e;
        }
        
        .stats-icon.progress {
            background: #dbeafe;
            color: #1e40af;
        }
        
        .stats-icon.assigned {
            background: #dcfce7;
            color: #166534;
        }
        
        .stats-info h3 {
            font-size: 1.5rem;
            font-weight: 700;
            margin: 0;
            line-height: 1.2;
        }
        
        .stats-info p {
            margin: 0;
            color: #64748b;
            font-size: 0.8rem;
            font-weight: 500;
        }
        
        .ce-completed-badge {
            background: #10b981;
            color: white;
            padding: 0.2rem 0.5rem;
            border-radius: 9999px;
            font-size: 0.65rem;
            font-weight: 500;
            display: inline-block;
        }
        
        .filter-section {
            background: white;
            border-radius: 12px;
            padding: 1rem;
            margin-bottom: 1.5rem;
            border: 1px solid #e2e8f0;
        }
        
        .table-container {
            background: white;
            border-radius: 12px;
            border: 1px solid #e2e8f0;
            overflow: hidden;
            box-shadow: 0 2px 4px rgba(0,0,0,0.02);
        }
        
        .table {
            margin-bottom: 0;
        }
        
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
            font-size: 12.5px;
            text-transform: uppercase;
            letter-spacing: 0.025em;
            padding: 8px 10px;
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
            vertical-align: middle;
            padding: 6px 10px;
            font-size: 12.5px;
            color: #334155;
            border-top: none !important;
            border-bottom: 1px solid #dee2e6 !important;
            border-right: 1px solid #dee2e6 !important;
            border-left: none !important;
            text-align: center;
            white-space: nowrap;
        }
        .table td:first-child,
        .table tbody td:first-child,
        .table-sticky-assign tbody td:first-child {
            border-left: 1px solid #dee2e6 !important;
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
        .table tbody tr:hover td {
            background-color: #c4cbd3 !important;
            cursor: pointer;
            transition: background-color 0.1s ease;
        }
        
        .table tbody tr:hover td.sticky-assign-col,
        .table tbody tr:hover td.sticky-assign-cell {
            background-color: #e9ecef !important;
        }
        
        .status-badge {
            display: inline-block;
            padding: 0.2rem 0.4rem;
            border-radius: 9999px;
            font-size: 0.65rem;
            font-weight: 500;
        }
        
        .status-pending {
            background: #fef3c7;
            color: #92400e;
        }
        
        .status-progress {
            background: #dbeafe;
            color: #1e40af;
        }
        
        .le-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
            padding: 0.2rem 0.4rem;
            border-radius: 4px;
            font-size: 0.7rem;
            background: #f1f5f9;
            color: #475569;
            white-space: nowrap;
        }
        
        /* Dynamic Workflow Badges */
        .le-badge.in-progress {
            background-color: #f3e8ff !important;
            color: #7e22ce !important;
            border: 1px solid #d8b4fe !important;
            font-weight: 600;
        }
        .le-badge.completed {
            background-color: #dcfce7 !important;
            color: #15803d !important;
            border: 1px solid #86efac !important;
            font-weight: 600;
        }
        .le-badge.pending {
            background-color: #f1f5f9;
            color: #64748b;
        }
        .table tbody td.cell-light-purple {
            background-color: #f3e8ff !important;
        }
        .table tbody tr:hover td.cell-light-purple {
            background-color: #ede9fe !important;
        }
        
        .le-badge i {
            font-size: 0.6rem;
        }
        
        .ce-info {
            background: #f1f5f9;
            padding: 0.2rem 0.4rem;
            border-radius: 4px;
            font-size: 0.65rem;
            color: #475569;
            margin-top: 0.2rem;
        }
        
        .assignment-dropdown {
            min-width: 140px;
        }
        
        .assign-select {
            font-size: 0.7rem;
            padding: 0.2rem 0.4rem;
            height: auto;
            width: 160px;
            max-width: 100%;
            border-radius: 4px;
            border: 1.5px solid #e2e8f0;
            background-color: white;
        }
        
        .assign-select:focus {
            border-color: #667eea;
            outline: none;
            box-shadow: 0 0 0 2px rgba(102,126,234,0.1);
        }
        
        .btn-group-sm .btn {
            padding: 0.2rem 0.4rem;
            font-size: 0.7rem;
        }
        
        .text-truncate {
            max-width: 120px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        
        .sort-link {
            color: #1e293b;
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 0.25rem;
        }
        
        .sort-link:hover {
            color: #667eea;
        }
        
        .sort-link i {
            font-size: 0.6rem;
        }
        
        .empty-state {
            text-align: center;
            padding: 3rem;
        }
        
        .empty-state i {
            font-size: 3rem;
            color: #cbd5e1;
            margin-bottom: 1rem;
        }
        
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
        
        .alert {
            border-radius: 12px;
            border: none;
            padding: 0.75rem 1rem;
            margin-bottom: 1rem;
        }
        
        .tooltip-inner {
            font-size: 0.7rem;
            padding: 0.25rem 0.5rem;
        }
        
        .assignment-cell {
            min-width: 200px; /* Increased width to make the column bigger */
            padding: 0.6rem !important; /* Added a little padding for a neat look */
        }
        
        .loading-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(255,255,255,0.8);
            display: none;
            justify-content: center;
            align-items: center;
            z-index: 9999;
        }
        
        .loading-overlay.active {
            display: flex;
        }
        
        .loading-spinner {
            background: white;
            padding: 2rem;
            border-radius: 12px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
            text-align: center;
        }
        
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 10000;
            min-width: 300px;
            animation: slideIn 0.3s ease;
        }
        
        @keyframes slideIn {
            from {
                transform: translateX(100%);
                opacity: 0;
            }
            to {
                transform: translateX(0);
                opacity: 1;
            }
        }
        
        .dropdown-scroll {
            max-height: 300px;
            overflow-y: auto;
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
        html.tl-portal body .stats-card.card-assigned,
        html body .stats-card.card-assigned {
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
                        LE Assign
                    </h4>
                    <!-- <p class="mb-0 text-muted small">
                        Assign LE jobs to team members
                        <span class="ce-completed-badge ms-2">
                            <i class="fas fa-check-circle"></i> CE Completed Only
                        </span>
                    </p> -->
                </div>
                <div>
                    <a href="jobs.php" class="btn btn-outline-light text-white btn-sm me-2">
                        <i class="fas fa-arrow-left me-1"></i> Back to Jobs
                    </a>
                    <span class="badge bg-primary">
                        <i class="fas fa-users me-1"></i> <?= count($les) ?> Team Members Available
                    </span>
                </div>
            </div>
        </div>
    </div>

    <div class="container-fluid px-4">
        <?php if (!empty($_GET['msg'])): ?>
            <div class="alert alert-<?= h($_GET['type'] ?? 'info') ?> alert-dismissible fade show">
                <i class="fas <?= ($_GET['type'] ?? 'info') === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle' ?> me-2"></i>
                <?= h($_GET['msg']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- Statistics Cards -->
        <div class="row g-3 mb-4">
            <div class="col-md-3">
                <div class="stats-card card-total">
                    <div class="stats-icon total">
                        <i class="fas fa-clipboard-list"></i>
                    </div>
                    <div class="stats-info">
                        <h3><?= $stats['total'] ?? 0 ?></h3>
                        <p>Total Pending (CE Done)</p>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stats-card card-need">
                    <div class="stats-icon need">
                        <i class="fas fa-hourglass-start"></i>
                    </div>
                    <div class="stats-info">
                        <h3><?= $stats['need_assign'] ?? 0 ?></h3>
                        <p>Need to Assign</p>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stats-card card-progress">
                    <div class="stats-icon progress">
                        <i class="fas fa-spinner"></i>
                    </div>
                    <div class="stats-info">
                        <h3><?= $stats['in_progress'] ?? 0 ?></h3>
                        <p>In Progress</p>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stats-card card-assigned">
                    <div class="stats-icon assigned">
                        <i class="fas fa-user-check"></i>
                    </div>
                    <div class="stats-info">
                        <h3><?= $stats['assigned'] ?? 0 ?></h3>
                        <p>LE Assigned</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Filter Section -->
        <div class="filter-section">
            <form method="get" class="d-flex flex-wrap flex-xl-nowrap gap-2 align-items-end">
                <div style="flex: 1.4 1 150px; min-width: 120px;">
                    <label class="form-label small mb-1">Search</label>
                    <input type="text" name="search" class="form-control form-control-sm" 
                           placeholder="Client, Journal, Article..." 
                           value="<?= h($search) ?>">
                </div>
                <div style="flex: 1 1 115px; min-width: 100px;">
                    <label class="form-label small mb-1">Status</label>
                    <select name="status" class="form-select form-select-sm">
                        <option value="">All Status</option>
                        <?php if ($status_result): ?>
                            <?php while ($status = $status_result->fetch_assoc()): ?>
                                <option value="<?= h($status['status']) ?>" 
                                    <?= $status_filter == $status['status'] ? 'selected' : '' ?>>
                                    <?= h($status['status']) ?>
                                </option>
                            <?php endwhile; ?>
                        <?php endif; ?>
                    </select>
                </div>
                <div style="flex: 1.1 1 130px; min-width: 110px;">
                    <label class="form-label small mb-1">LE Member</label>
                    <select name="le_tm" class="form-select form-select-sm">
                        <option value="">All Members</option>
                        <?php foreach ($le_filter_tms as $le): ?>
                            <option value="<?= h($le['employee_username']) ?>" 
                                <?= $le_tm_filter == $le['employee_username'] ? 'selected' : '' ?>>
                                <?= h($le['employee_name']) ?> (<?= h($le['employee_username']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div style="flex: 0.9 1 120px; min-width: 110px;">
                    <label class="form-label small mb-1">From Date</label>
                    <input type="date" name="from_date" value="<?= h($from_date) ?>" class="form-control form-control-sm">
                </div>
                <div style="flex: 0.9 1 120px; min-width: 110px;">
                    <label class="form-label small mb-1">To Date</label>
                    <input type="date" name="to_date" value="<?= h($to_date) ?>" class="form-control form-control-sm">
                </div>
                <div style="flex: 1.2 1 145px; min-width: 135px;">
                    <label class="form-label small mb-1">Sort By</label>
                    <div class="d-flex gap-1">
                        <select name="sort" class="form-select form-select-sm">
                            <option value="le.created_at" <?= $sort == 'le.created_at' ? 'selected' : '' ?>>Created Date</option>
                            <option value="c.client_name" <?= $sort == 'c.client_name' ? 'selected' : '' ?>>Client Name</option>
                            <option value="le.status" <?= $sort == 'le.status' ? 'selected' : '' ?>>Status</option>
                            <option value="j.due_date_le" <?= $sort == 'j.due_date_le' ? 'selected' : '' ?>>LE Due Date</option>
                        </select>
                        <select name="dir" class="form-select form-select-sm" style="width: 68px; flex-shrink: 0;">
                            <option value="DESC" <?= $dir == 'DESC' ? 'selected' : '' ?>>DESC</option>
                            <option value="ASC" <?= $dir == 'ASC' ? 'selected' : '' ?>>ASC</option>
                        </select>
                    </div>
                </div>
                <div class="d-flex gap-1 flex-shrink-0">
                    <button type="submit" class="btn btn-primary btn-sm text-nowrap">
                        <i class="fas fa-filter me-1"></i> Apply Filters
                    </button>
                    <a href="le_assign_tm.php" class="btn btn-outline-secondary btn-sm text-nowrap">
                        <i class="fas fa-undo me-1"></i> Reset
                    </a>
                </div>
            </form>
        </div>

        <!-- Main Grid/Table -->
        <div class="table-container">
            <div class="table-responsive">
                <table class="table table-hover table-bordered table-sticky-assign" style="min-width: 1400px; border-collapse: separate; border-spacing: 0;">
                    <thead>
                        <tr>
                            <th>S.No</th>
                            <th style="width: 62px; min-width: 62px; max-width: 62px; white-space: normal; line-height: 1.15;">CE Comp. Date</th>
                            <th style="width: 58px; min-width: 58px; max-width: 58px; white-space: normal; line-height: 1.15;">Rec. Date</th>
                            <th>Client</th>
                            <th>Journal</th>
                            <th class="col-article" style="width: 135px; min-width: 135px; max-width: 135px;">Articles</th>
                            <th>EQ</th>
                            <th>Images</th>
                            <th>Tables</th>
                            <th>Process</th>
                            <th>CE Status</th>
                            <th>Word Count</th>
                            <th>WC-ExRef</th>
                            <th>REF Status</th>
                            <th>REF Count</th>
                            <th>FQA Status</th>
                            <th>LE</th>
                            <th>LE-QC</th>
                            <th>Due Date</th>
                            <th>Remarks</th>
                            <th>Moved</th>
                            <th>Priority</th>
                            <th>TAT</th>
                            <th style="width: 680px; min-width: 680px; max-width: 680px;">Notes</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($le_result && $le_result->num_rows > 0): $i=0;?>
                            <?php while ($row = $le_result->fetch_assoc()): $i=$i+1;
                                $has_le = !empty($row['assigned_to_le']);
                                $row_class = $has_le ? 'assigned' : '';
                                
                                $ce_rec_dt = (!empty($row['ce_created_at']) && (empty($row['job_date']) || substr($row['ce_created_at'], 0, 10) === substr($row['job_date'], 0, 10))) ? $row['ce_created_at'] : ($row['job_date'] ?? '');
                                $computed_due = uqComputeDueDate($ce_rec_dt, $row['job_date'] ?? '');
                                $days_remaining = $computed_due ? uqDaysRemaining($computed_due) : (int)($row['days_remaining'] ?? 0);

                                $ce_comp_date = !empty($row['ce_date']) ? substr($row['ce_date'], 0, 10) : (!empty($row['created_at']) ? substr($row['created_at'], 0, 10) : '');
                                $ce_comp_cell_class = ($ce_comp_date !== '' && ($ce_comp_date < date('Y-m-d') || ($ce_comp_date === date('Y-m-d') && date('H:i:s') >= '16:00:00'))) ? 'cell-light-purple' : '';

                                // Due date color coding
                                $due_class = '';
                                if ($days_remaining <= 0) {
                                    $due_class = 'urgent';
                                } elseif ($days_remaining == 1) {
                                    $due_class = 'warning';
                                } else {
                                    $due_class = 'normal';
                                }
                                
                                $le_status = $row['status'] ?? 'Need to Assign';
                                $le_status_class = (empty($le_status) || $le_status == 'Need to Assign' || $le_status == 'Pending') ? 'status-pending' : 'status-progress';
                            ?>
                                <tr class="<?= $row_class ?>" id="row-<?= $row['id'] ?>" data-ce-comp="<?= h($ce_comp_date) ?>">
                                    <td><?php echo $i; ?></td>
                                    <td class="col-ce-comp <?= $ce_comp_cell_class ?>" style="width: 62px; min-width: 62px; max-width: 62px; white-space: nowrap;">
                                        <span class="fw-500" style="color: #10b981;"><?= !empty($row['ce_date']) ? date('d M', strtotime($row['ce_date'])) : 'â€”' ?></span>
                                    </td>
                                    <td style="width: 58px; min-width: 58px; max-width: 58px; white-space: nowrap;">
                                        <span class="fw-500 text-muted"><?= formatDate($row['job_date'] ?? '', 'd M') ?></span>
                                    </td>
                                    <td>
                                        <span class="fw-500"><?= h(!empty($row['team_client_name']) ? $row['team_client_name'] : ($row['client_name'] ?? $row['client'] ?? 'N/A')) ?></span>
                                    </td>
                                    <td>
                                        <?php 
                                        $j_val = trim($row['job_journal'] ?? '');
                                        $i_val = trim(!empty($row['job_issue']) ? $row['job_issue'] : ($row['issue'] ?? ''));
                                        if ($j_val !== '' && $i_val !== '') {
                                            $display_journal = (stripos($j_val, $i_val) !== false) ? $j_val : ($j_val . ' ' . $i_val);
                                        } elseif ($j_val !== '') {
                                            $display_journal = $j_val;
                                        } elseif ($i_val !== '') {
                                            $display_journal = $i_val;
                                        } elseif (!empty($row['journal_issue'])) {
                                            $display_journal = $row['journal_issue'];
                                        } else {
                                            $display_journal = 'N/A';
                                        }
                                        ?>
                                        <span class="text-truncate d-block" title="<?= h($display_journal) ?>">
                                            <?= h($display_journal) ?>
                                        </span>
                                    </td>
                                    <td class="col-article" style="width: 135px; min-width: 135px; max-width: 135px;">
                                        <span class="text-truncate d-block" title="<?= h($row['articles'] ?? '') ?>">
                                            <?= h($row['articles'] ?? 'N/A') ?>
                                        </span>
                                    </td>
                                                                                                           <!-- EQ (Read-only Box without Click) -->
                                    <td>
                                        <input type="number" class="form-control form-control-sm p-1 text-center bg-light text-muted" style="width: 55px; font-size:11px; pointer-events: none;" value="<?= h(!empty($row['eq']) ? $row['eq'] : ($row['ce_eq'] ?? '0')) ?>" readonly tabindex="-1">
                                    </td>

                                    <!-- Images (Read-only Box without Click) -->
                                    <td>
                                        <input type="number" class="form-control form-control-sm p-1 text-center bg-light text-muted" style="width: 55px; font-size:11px; pointer-events: none;" value="<?= h(!empty($row['images']) ? $row['images'] : ($row['ce_images'] ?? '0')) ?>" readonly tabindex="-1">
                                    </td>

                                    <!-- Tables (Read-only Box without Click) -->
                                    <td>
                                        <input type="number" class="form-control form-control-sm p-1 text-center bg-light text-muted" style="width: 55px; font-size:11px; pointer-events: none;" value="<?= h(!empty($row['tables_count']) ? $row['tables_count'] : ($row['ce_tables'] ?? '0')) ?>" readonly tabindex="-1">
                                    </td>
                                    <td>
                                        <span class="badge bg-secondary"><?= h($row['process'] ?? 'N/A') ?></span>
                                    </td>
                                    <!-- CE Status -->
                                    <?php
                                        $ce_emp_id = trim((string)(!empty($row['assigned_ce']) ? $row['assigned_ce'] : ($row['ce_assigned_to_content'] ?? '')));
                                        $ce_stage_val = strtolower(trim((string)($row['ce_stage_status'] ?? '')));
                                        $ce_is_done = ($ce_emp_id !== '' && in_array($ce_stage_val, ['completed', 'done', 'ce done', 'ce & ref done'], true));
                                        $ce_name = $ce_emp_id !== '' ? ($emp_map[$ce_emp_id] ?? '') : '';
                                    ?>
                                    <?= uqRenderStageStatusTd($ce_is_done ? 'Completed' : 'N/A', $ce_is_done, $ce_is_done ? $ce_emp_id : '', $ce_is_done ? $ce_name : '') ?>

                                    <!-- Word Count -->
                                    <td>
                                         <?php 
                                         $word_count = (!empty($row['word_count']) && (int)$row['word_count'] > 0) ? (int)$row['word_count'] : ((isset($row['ce_fqa_count']) && $row['ce_fqa_count'] !== '' && $row['ce_fqa_count'] !== null) ? (int)$row['ce_fqa_count'] : ((!empty($row['job_word_count']) && (int)$row['job_word_count'] > 0) ? (int)$row['job_word_count'] : 0));
                                         ?>
                                         <input type="number" class="form-control form-control-sm p-1 text-center fw-bold text-primary" style="width: 70px; font-size:13px; border: 1px solid #667eea;" value="<?= h($word_count) ?>" onchange="updateInlineField(<?= $row['id'] ?>, 'word_count', this.value)">
                                    </td>

                                    <!-- WC-ExRef -->
                                    <td>
                                        <input type="text" class="form-control form-control-sm p-1 text-center" style="width: 70px; font-size:12px;" value="<?= h($row['wc_exref'] ?? '') ?>" placeholder="ExRef" onchange="updateInlineField(<?= $row['id'] ?>, 'wc_exref', this.value)">
                                    </td>

                                    <!-- REF Status (REF/QC) -->
                                    <?php
                                        $ref_emp_id = trim((string)($row['assigned_to_ref_qc'] ?? ''));
                                        $ref_stage_val = strtolower(trim((string)($row['ce_ref_qc_status'] ?? '')));
                                        $ref_is_done = ($ref_emp_id !== '' && in_array($ref_stage_val, ['completed', 'done'], true));
                                        $ref_name = $ref_emp_id !== '' ? ($emp_map[$ref_emp_id] ?? '') : '';
                                    ?>
                                    <?= uqRenderStageStatusTd($ref_is_done ? 'Completed' : 'N/A', $ref_is_done, $ref_is_done ? $ref_emp_id : '', $ref_is_done ? $ref_name : '') ?>

                                    <!-- REF Count -->
                                    <td><?= h($row['ref_count'] ?? '0') ?></td>

                                    <!-- FQA Status -->
                                    <?php
                                        $fqa_emp_id = trim((string)($row['assigned_to'] ?? ''));
                                        $fqa_stage_val = strtolower(trim((string)($row['ce_fqa_status'] ?? '')));
                                        $fqa_is_done = ($fqa_emp_id !== '' && in_array($fqa_stage_val, ['completed', 'done', 'fqa completed'], true));
                                        $fqa_name = $fqa_emp_id !== '' ? ($emp_map[$fqa_emp_id] ?? '') : '';
                                    ?>
                                    <?= uqRenderStageStatusTd($fqa_is_done ? 'Completed' : 'N/A', $fqa_is_done, $fqa_is_done ? $fqa_emp_id : '', $fqa_is_done ? $fqa_name : '') ?>
                                    
                                    <!-- LE Assignment Column -->
                                    <?php
                                        if (!isset($le_pause_map)) {
                                            $le_pause_map = loadStagePauseMap($mysqli, 'le');
                                        }
                                        $assigned_le = trim($row['assigned_to_le'] ?? '');
                                        $le_done = in_array($row['status'], ['LE Done', 'Completed', 'LE & LE-QC Done']);
                                        $le_has_start = !empty($row['le_start_time']) && $row['le_start_time'] !== '00:00:00';
                                        $le_inprogress = (!$le_done && ($le_has_start || ($row['status'] ?? '') === 'In Progress'));
                                        $le_curr_status = $le_done ? 'Completed' : ($le_inprogress ? 'In Progress' : 'Need to Assign');
                                        $le_state_cls = getUqAssignCellStateClass($assigned_le, $le_curr_status);
                                    ?>
                                    <td class="assignment-cell uq-assign-cell <?= $le_state_cls ?>" style="<?= getUqAssignCellInlineStyle($assigned_le, $le_curr_status) ?>" data-stage="le" data-id="<?= $row['id'] ?>" data-job-id="<?= $row['job_id'] ?>">
                                        <?= renderUqAssignCellInner([
                                            'assigned_user'    => $assigned_le,
                                            'status'           => $le_curr_status,
                                            'is_tl_or_subtl'   => $is_tl_or_subtl,
                                            'current_username' => $current_username,
                                            'tms'              => $le_filter_tms,
                                            'select_class'     => 'assign-select le-select-' . $row['id'],
                                            'assign_onchange'  => 'quickAssign(' . $row['id'] . ', ' . $row['job_id'] . ", 'le', this)",
                                            'ip_onchange'      => 'uqLeToggleStatus(this, ' . $row['id'] . ", 'le', 'In Progress')",
                                            'done_onchange'    => 'uqLeToggleStatus(this, ' . $row['id'] . ", 'le', 'Completed')",
                                            'placeholder'      => 'Select LE TM',
                                            'completed_clean'  => true,
                                            'allow_self_assign' => true,
                                            'show_pause_btn'   => true,
                                            'is_paused'        => !empty($le_pause_map[(int)$row['id']]['le']),
                                            'pause_onclick'    => 'uqLeTogglePause(this, ' . $row['id'] . ", 'le')",
                                        ]) ?>
                                    </td>

                                    <!-- LE-QC Assignment Column -->
                                    <?php
                                        $assigned_leqc = trim($row['assigned_to_le_qc'] ?? '');
                                        $leqc_done = in_array($row['status'], ['LE-QC Done', 'Completed', 'LE & LE-QC Done']);
                                        $leqc_has_start = !empty($row['le_qc_start_time']) && $row['le_qc_start_time'] !== '00:00:00';
                                        $leqc_inprogress = (!$leqc_done && ($leqc_has_start || ($row['status'] ?? '') === 'In Progress'));
                                        $leqc_curr_status = $leqc_done ? 'Completed' : ($leqc_inprogress ? 'In Progress' : 'Need to Assign');
                                        $leqc_state_cls = getUqAssignCellStateClass($assigned_leqc, $leqc_curr_status);
                                    ?>
                                    <td class="assignment-cell uq-assign-cell <?= $leqc_state_cls ?>" style="<?= getUqAssignCellInlineStyle($assigned_leqc, $leqc_curr_status) ?>" data-stage="le_qc" data-id="<?= $row['id'] ?>" data-job-id="<?= $row['job_id'] ?>">
                                        <?= renderUqAssignCellInner([
                                            'assigned_user'    => $assigned_leqc,
                                            'status'           => $leqc_curr_status,
                                            'is_tl_or_subtl'   => $is_tl_or_subtl,
                                            'current_username' => $current_username,
                                            'tms'              => $le_filter_tms,
                                            'select_class'     => 'assign-select le-qc-select-' . $row['id'],
                                            'assign_onchange'  => 'quickAssign(' . $row['id'] . ', ' . $row['job_id'] . ", 'le_qc', this)",
                                            'ip_onchange'      => 'uqLeToggleStatus(this, ' . $row['id'] . ", 'le_qc', 'In Progress')",
                                            'done_onchange'    => 'uqLeToggleStatus(this, ' . $row['id'] . ", 'le_qc', 'Completed')",
                                            'placeholder'      => 'Select LE-QC TM',
                                            'completed_clean'  => true,
                                            'allow_self_assign' => true,
                                            'show_pause_btn'   => true,
                                            'is_paused'        => !empty($le_pause_map[(int)$row['id']]['le_qc']),
                                            'pause_onclick'    => 'uqLeTogglePause(this, ' . $row['id'] . ", 'le_qc')",
                                        ]) ?>
                                    </td>
                                    <!-- Due Date -->
                                    <td>
                                        <?php 
                                        $due = $computed_due ?: ($row['due_date_le'] ?? $row['job_due_date'] ?? $row['due_date'] ?? '');
                                        if ($due && $due != '0000-00-00' && $due != '0000-00-00 00:00:00'): 
                                        ?>
                                            <span class="due-date <?= $due_class ?>">
                                                <?= formatDate($due, 'd M') ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <!-- Remarks (status_button) Column -->
                                    <td>
                                        <?php
                                            $sb_val = trim((string)($row['status_button'] ?? ''));
                                            if ($sb_val === '' || $sb_val === 'Moved') {
                                                $sb_val = trim((string)($row['remarks'] ?: ($row['ce_remarks'] ?? '')));
                                                if ($sb_val === 'Moved') $sb_val = '';
                                            }
                                        ?>
                                        <select class="form-select form-select-sm p-1" style="font-size: 11px; width: 140px;" data-previous="<?= h($sb_val) ?>" onfocus="this.setAttribute('data-previous', this.value)" onchange="updateInlineField(<?= $row['id'] ?>, 'status_button', this.value, this)">
                                            <option value="">Select</option>
                                            <?php 
                                            if ($sb_val === 'Urgent') $sb_val = 'High priority';
                                            $sb_options = ['N/A', 'Yet to move', 'Hold', 'Chk Highlights', 'Doubt', 'Query', 'Query Sent', 'Query Received', 'High priority', 'Not in server', 'Not in server ref', 'Not in server content', 'Not in server input file', 'Not in drive', 'Take drive', 'Chk', 'Chk mail', 'Chk rename', 'Send Today', 'Client priority', 'AP team inform', 'PAG team inform', 'Update AOP', 'Invoice', 'Before 11 AM', 'Before 1 PM', 'Before 4 PM', 'Before 5 PM', 'Reference pending/Doubt', 'Reference reorder/Duplicate', 'Image take from source file', 'Chk Updated Instruction'];
                                            if ($sb_val !== '' && !in_array($sb_val, $sb_options, true)) {
                                                $sb_options[] = $sb_val;
                                            }
                                            foreach($sb_options as $opt) {
                                                $selected = ($sb_val === $opt) ? 'selected' : '';
                                                echo "<option value=\"".h($opt)."\" $selected>".h($opt)."</option>";
                                            }
                                            ?>
                                        </select>
                                    </td>

                                    <!-- Moved Column -->
                                    <td style="text-align: center; vertical-align: middle;">
                                        <button type="button" class="btn btn-sm btn-success" style="font-size: 11px; padding: 3px 10px; font-weight: 600; border-radius: 4px;" onclick="updateInlineField(<?= $row['id'] ?>, 'status_button', 'Moved', this)" title="Move">
                                            <i class="fas fa-paper-plane me-1"></i> Move
                                        </button>
                                    </td>

                                    <!-- Priority Column -->
                                    <td>
                                        <select class="form-select form-select-sm p-1" style="font-size: 11px; width: 110px;" onchange="updateInlineField(<?= $row['id'] ?>, 'priority', this.value)">
                                            <option value="">Select Priority</option>
                                            <option value="Client Priority" <?= ($row['priority'] ?? '') == 'Client Priority' ? 'selected' : '' ?>>Client Priority</option>
                                            <option value="Urgent" <?= ($row['priority'] ?? '') == 'Urgent' ? 'selected' : '' ?>>Urgent</option>
                                        </select>
                                    </td>
                                    <!-- TAT Column -->
                                    <?php
                                        $le_done = in_array($row['status'] ?? '', ['Completed', 'Done', 'LE & LE-QC Done']);
                                        $end_d = $le_done ? ($row['le_date'] ?: $row['last_updated']) : null;
                                        $tat = getWorkingDaysWithoutSunday($row['job_date'] ?? $row['date'], $end_d);
                                        $bg = $le_done ? 'bg-success' : ($tat > 5 ? 'bg-danger' : 'bg-warning text-dark');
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
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="11" class="empty-state">
                                    <i class="fas fa-check-circle"></i>
                                    <h6>No Pending LE Assignments</h6>
                                    <p class="text-muted small">All CE completed jobs have been assigned for LE or no CE completed jobs are available.</p>
                                    <?php if (empty($les)): ?>
                                        <p class="text-warning small mt-2">
                                            <i class="fas fa-exclamation-triangle"></i> 
                                            No team members found in database. Please check employee_master table.
                                        </p>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Pagination Info -->
        <?php if ($le_result && $le_result->num_rows > 0): ?>
            <div class="row mt-3">
                <div class="col-12">
                    <div class="d-flex justify-content-between align-items-center">
                        <small class="text-muted">
                            <i class="fas fa-list me-1"></i> Showing <?= $le_result->num_rows ?> job(s) with CE completed
                        </small>
                        <small class="text-muted">
                            Total Team Members: <strong><?= count($les) ?></strong>
                        </small>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        // Initialize tooltips
        var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'))
        var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl)
        });
        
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
            
            // Auto remove after 5 seconds
            setTimeout(() => {
                notification.remove();
            }, 5000);
        }
        
        // Show loading overlay
        function showLoading() {
            document.getElementById('loadingOverlay').classList.add('active');
        }
        
        // Hide loading overlay
        function hideLoading() {
            document.getElementById('loadingOverlay').classList.remove('active');
        }
        
        // Helper to safely escape HTML
        function escapeHtml(text) {
            if (!text) return '';
            const map = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' };
            return text.toString().replace(/[&<>"']/g, function(m) { return map[m]; });
        }

        // Scroll Position Preservation
        function saveScrollPositions() {
            const tableResp = document.querySelector('.table-responsive');
            if (tableResp) {
                sessionStorage.setItem('exec_le_assign_table_x', tableResp.scrollLeft);
                sessionStorage.setItem('exec_le_assign_table_y', tableResp.scrollTop);
            }
            sessionStorage.setItem('exec_le_assign_win_x', window.scrollX || 0);
            sessionStorage.setItem('exec_le_assign_win_y', window.scrollY || 0);
        }

        function restoreScrollPositions() {
            const tableX = sessionStorage.getItem('exec_le_assign_table_x');
            const tableY = sessionStorage.getItem('exec_le_assign_table_y');
            const winX = sessionStorage.getItem('exec_le_assign_win_x');
            const winY = sessionStorage.getItem('exec_le_assign_win_y');
            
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
                    sessionStorage.setItem('exec_le_assign_table_x', tableResp.scrollLeft);
                }, { passive: true });
            }
        });
        window.addEventListener('beforeunload', saveScrollPositions);

        function uqLeTogglePause(btn, leId, stage) {
            if (!btn) return;
            btn.disabled = true;
            fetch('le_assign_tm.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'ajax=toggle_pause&le_id=' + leId + '&stage=' + encodeURIComponent(stage)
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

        function uqLeToggleStatus(chk, leId, type, targetStatus) {
            const cell = chk.closest('td.uq-assign-cell');
            const prevState = uqGetCellPrevState(cell);
            const pauseBtn = cell ? cell.querySelector('.uq-btn-pause') : null;
            if (targetStatus === 'Completed' && chk.checked && pauseBtn && pauseBtn.getAttribute('data-paused') === '1') {
                chk.checked = false;
                showNotification('warning', 'Task is paused. Please resume it first before marking as Completed.');
                return;
            }
            let newStatus = targetStatus;
            if (targetStatus === 'In Progress') {
                newStatus = chk.checked ? 'In Progress' : 'Need to Assign';
            } else if (targetStatus === 'Completed') {
                newStatus = chk.checked ? 'Completed' : 'In Progress';
            }

            if (type === 'le_qc' && newStatus === 'Completed') {
                const rowEl = cell ? cell.closest('tr') : null;
                const leCell = rowEl ? rowEl.querySelector('td[data-stage="le"]') : null;
                const leDone = leCell ? leCell.classList.contains('uq-state-completed') : false;
                const leIpChk = leCell ? leCell.querySelector('.uq-chk-ip') : null;
                const leNameEl = leCell ? leCell.querySelector('.uq-tm-name') : null;
                const leSel = leCell ? leCell.querySelector('.uq-assign-dropdown-wrap select') : null;
                const leAssigned = (leNameEl && leNameEl.textContent.trim() !== '') ||
                    (leSel && ((leSel.getAttribute('data-assigned') || '').trim() !== '' || (leSel.value || '').trim() !== ''));
                const leInProcess = !leDone && (
                    leAssigned ||
                    (leCell && leCell.classList.contains('uq-state-inprogress')) ||
                    (leIpChk && leIpChk.checked)
                );
                if (leInProcess) {
                    uqSyncCheckboxesFromState(cell, prevState);
                    showNotification('warning', 'Please complete the LE Assignment first before completing LE-QC Assignment.');
                    return;
                }
            }

            uqSyncCheckboxesFromState(cell, newStatus);
            const ipChk = cell ? cell.querySelector('.uq-chk-ip') : null;
            const doneChk = cell ? cell.querySelector('.uq-chk-done') : null;
            if (ipChk) ipChk.disabled = true;
            if (doneChk) doneChk.disabled = true;

            fetch('le_assign_tm.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'ajax=update_status&le_id=' + leId + '&type=' + encodeURIComponent(type) + '&status=' + encodeURIComponent(newStatus)
            })
            .then(response => response.json())
            .then(data => {
                if (ipChk) ipChk.disabled = false;
                if (doneChk) doneChk.disabled = false;
                if (data.success) {
                    showNotification('success', 'Status updated successfully!');
                    if (newStatus === 'Completed' && cell) {
                        const nameEl = cell.querySelector('.uq-tm-name');
                        const displayName = nameEl ? nameEl.textContent.trim() : '';
                        const sel = cell.querySelector('.uq-assign-dropdown-wrap select');
                        const memberId = sel ? (sel.getAttribute('data-assigned') || sel.value || '').trim() : '';
                        const isTlOrSubtl = <?= $is_tl_or_subtl ? 'true' : 'false' ?>;
                        uqSetCompletedCleanView(cell, displayName, memberId, isTlOrSubtl);
                    } else if (pauseBtn) {
                        const isIp = (newStatus === 'In Progress');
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
                    showNotification('danger', 'Error updating status: ' + (data.message || ''));
                }
            }).catch(error => {
                if (ipChk) ipChk.disabled = false;
                if (doneChk) doneChk.disabled = false;
                uqSyncCheckboxesFromState(cell, prevState);
                console.error('Error:', error);
            });
        }

        // Status Update Function (In-Place, No Reload)
        function updateStatus(leId, type, newStatus, selectElement = null) {
            let row = document.getElementById('row-' + leId);
            const prevValue = selectElement ? (selectElement.getAttribute('data-previous') || 'Need to Assign') : 'Need to Assign';

            // Frontend validation to enforce time completion
            if (newStatus === 'Completed') {
                if (row) {
                    let startTitle = (type === 'le') ? 'LE Start' : 'LE QC Start';
                    let endTitle = (type === 'le') ? 'LE End' : 'LE QC End';
                    
                    let startInput = row.querySelector('input[title="' + startTitle + '"]');
                    let endInput = row.querySelector('input[title="' + endTitle + '"]');
                    
                    if (startInput && endInput) {
                        if (!startInput.value || !endInput.value) {
                            showNotification('danger', 'Please enter both Start Time and End Time before marking as Completed!');
                            if (selectElement) selectElement.value = prevValue;
                            return; 
                        }
                    }
                }
            }

            fetch('le_assign_tm.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'ajax=update_status&le_id=' + leId + '&type=' + encodeURIComponent(type) + '&status=' + encodeURIComponent(newStatus)
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showNotification('success', 'Status updated successfully!');
                    if (selectElement) selectElement.setAttribute('data-previous', newStatus);

                    if (row) {
                        const cell = selectElement ? selectElement.closest('td') : null;
                        if (cell) {
                            const badge = cell.querySelector('.le-badge');
                            if (badge) {
                                badge.classList.remove('completed', 'in-progress', 'pending');
                                if (newStatus === 'Completed') badge.classList.add('completed');
                                else if (newStatus === 'In Progress') badge.classList.add('in-progress');
                                else badge.classList.add('pending');
                            }
                        }
                    }
                } else { 
                    showNotification('danger', 'Error updating status: ' + (data.message || '')); 
                    if (selectElement) selectElement.value = prevValue;
                }
            }).catch(error => { 
                console.error('Error:', error); 
                if (selectElement) selectElement.value = prevValue;
            });
        }

        // Inline Field Editor (For Time)
        function updateInlineField(leId, field, value, element = null) {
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

            if (field === 'status_button' && value === 'Moved') {
                const rowEl = document.getElementById('row-' + leId);
                let leDone = false;
                let leQcDone = false;
                if (rowEl) {
                    const leCell = rowEl.querySelector('td[data-stage="le"]');
                    const leqcCell = rowEl.querySelector('td[data-stage="le_qc"]');
                    leDone = leCell ? leCell.classList.contains('uq-state-completed') : false;
                    leQcDone = leqcCell ? leqcCell.classList.contains('uq-state-completed') : false;
                }

                if (!leQcDone) {
                    showNotification('danger', 'Cannot move! Please complete LE-QC Assignment first.');
                    if (element && element.tagName === 'SELECT') {
                        const prevVal = element.getAttribute('data-previous') || '';
                        element.value = prevVal;
                        element.className = 'form-select form-select-sm p-1 ' + (prevVal === 'Moved' ? 'bg-success text-white' : '');
                    }
                    return;
                }
            }

            fetch('le_assign_tm.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'ajax=inline_edit&le_id=' + leId + '&field=' + encodeURIComponent(field) + '&value=' + encodeURIComponent(value)
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) { 
                    if (element) {
                        element.setAttribute('data-previous', value);
                    }
                    if (field === 'status_button' && value === 'Moved') {
                        showNotification('success', 'Job moved to LE Report & TS Assign successfully!');
                        const rowEl = document.getElementById('row-' + leId);
                        if (rowEl) {
                            rowEl.style.transition = 'all 0.4s ease';
                            rowEl.style.opacity = '0';
                            setTimeout(() => { 
                                rowEl.remove(); 
                                saveScrollPositions();
                                window.location.reload(); 
                            }, 400);
                        }
                    } else {
                        showNotification('success', 'Updated successfully!'); 
                    }
                } 
                else { 
                    showNotification('danger', 'Update failed: ' + (data.message || 'Unknown error')); 
                    if (element) {
                        const prevVal = element.getAttribute('data-previous') || '';
                        element.value = prevVal;
                        element.className = 'form-select form-select-sm p-1 ' + (prevVal === 'Moved' ? 'bg-success text-white' : '');
                    }
                }
            }).catch(error => { 
                console.error('Error:', error); 
                if (element) {
                    const prevVal = element.getAttribute('data-previous') || '';
                    element.value = prevVal;
                    element.className = 'form-select form-select-sm p-1 ' + (prevVal === 'Moved' ? 'bg-success text-white' : '');
                }
            });
        }
        
        // Quick assign function (In-Place, No Reload)
        function quickAssign(leId, jobId, type, selectElement) {
            const selectedValue = (selectElement.value || '').trim();
            const isTlOrSubtl = <?= $is_tl_or_subtl ? 'true' : 'false' ?>;
            const currentUsername = <?= json_encode($current_username) ?>;
            const assignedVal = (selectElement.getAttribute('data-assigned') || '').trim();
            const prevVal = (selectElement.getAttribute('data-previous') || assignedVal).trim();
            
            // If empty selection: if already assigned and TL/SubTL, unassign back to Blue Assign; otherwise revert
            if (!selectedValue) {
                if (assignedVal === '' || !isTlOrSubtl) {
                    selectElement.value = assignedVal;
                    return;
                }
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
            const leName = selectedOption.getAttribute('data-name') || selectedValue;
            
            let typeLabel = (type === 'le_qc') ? 'LE-QC' : 'LE';
            
            selectElement.disabled = true;
            
            fetch('le_assign_tm.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'ajax=quick_assign&le_id=' + encodeURIComponent(leId) + '&job_id=' + encodeURIComponent(jobId) + '&type=' + encodeURIComponent(type) + '&assigned_to=' + encodeURIComponent(selectedValue)
            })
            .then(response => response.json())
            .then(data => {
                selectElement.disabled = false;
                if (data.success) {
                    showNotification('success', selectedValue ? `${typeLabel} assigned to ${leName} successfully!` : `${typeLabel} unassigned successfully!`);
                    selectElement.setAttribute('data-assigned', selectedValue);
                    selectElement.setAttribute('data-previous', selectedValue);
                    selectElement.value = selectedValue;
                    
                    const row = document.getElementById('row-' + leId);
                    if (row && selectedValue) {
                        row.classList.add('assigned');
                    }
                    const cell = selectElement.closest('td.uq-assign-cell');
                    if (cell) {
                        if (!selectedValue) {
                            uqResetCellToUnassigned(cell);
                        } else {
                            const currSt = uqGetCellPrevState(cell);
                            const nextSt = (currSt === 'Need to Assign') ? 'Assigned' : currSt;
                            uqOnMemberAssigned(
                                cell,
                                selectedValue,
                                leName,
                                isTlOrSubtl,
                                nextSt,
                                `uqLeToggleStatus(this, ${leId}, '${type}', 'In Progress')`,
                                `uqLeToggleStatus(this, ${leId}, '${type}', 'Completed')`,
                                true,
                                `uqLeTogglePause(this, ${leId}, '${type}')`
                            );
                        }
                    }
                } else {
                    showNotification('danger', data.message || 'Assignment failed');
                    selectElement.value = assignedVal || '';
                    selectElement.setAttribute('data-previous', assignedVal || '');
                }
            })
            .catch(error => {
                selectElement.disabled = false;
                showNotification('danger', 'Network error. Please try again.');
                selectElement.value = assignedVal || '';
                selectElement.setAttribute('data-previous', assignedVal || '');
            });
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
<script>
(function() {
    function updateLeCeCompPurple() {
        var now = new Date();
        var curDate = now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0') + '-' + String(now.getDate()).padStart(2, '0');
        var curTime = String(now.getHours()).padStart(2, '0') + ':' + String(now.getMinutes()).padStart(2, '0');
        document.querySelectorAll('tr[data-ce-comp]').forEach(function(row) {
            var d = row.getAttribute('data-ce-comp') || '';
            var cell = row.querySelector('.col-ce-comp');
            if (!cell || !d) return;
            if (d < curDate || (d === curDate && curTime >= '16:00')) {
                cell.classList.add('cell-light-purple');
            }
        });
    }
    document.addEventListener('DOMContentLoaded', updateLeCeCompPurple);
    setInterval(updateLeCeCompPurple, 60000);
})();
</script>
</body>
</html>