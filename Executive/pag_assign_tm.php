<?php
// Start a session if one is not already active
if (session_status() === PHP_SESSION_NONE) {
    session_start();
    if(isset($_SESSION['uid'])) $exeid=$_SESSION['uid'];
}
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
date_default_timezone_set('Asia/Kolkata');

require 'db.php';
require_once __DIR__ . '/../stage_pause_helper.php';
require_once __DIR__ . '/../uq_due_date_helper.php';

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

// --- AUTO FIX DB SCHEMA (Run once per session on GET, single SHOW COLUMNS query) ---
if (empty($_SESSION['pag_schema_checked_v1']) && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $check_columns = [
        'img_path' => "VARCHAR(500) NULL DEFAULT NULL",
        'pag_start_time' => "TIME NULL DEFAULT NULL",
        'pag_end_time' => "TIME NULL DEFAULT NULL",
        'img_start_time' => "TIME NULL DEFAULT NULL",
        'img_end_time' => "TIME NULL DEFAULT NULL",
        'eq' => "VARCHAR(50) NULL DEFAULT '0'",
        'images' => "VARCHAR(50) NULL DEFAULT '0'",
        'tables_count' => "VARCHAR(50) NULL DEFAULT '0'",
        'pages' => "VARCHAR(50) NULL DEFAULT '0'",
        'word_status' => "VARCHAR(100) DEFAULT 'Need to Assign'",
        'pag_status_col' => "VARCHAR(100) DEFAULT 'Need to Assign'",
        'table_status' => "VARCHAR(100) DEFAULT 'Need to Assign'",
        'table_start_time' => "TIME NULL DEFAULT NULL",
        'table_end_time' => "TIME NULL DEFAULT NULL",
        'assigned_to_table' => "VARCHAR(100) NULL DEFAULT NULL",
        'table_fqa_count' => "VARCHAR(50) NULL DEFAULT '0'",
        'table_fqa_status' => "VARCHAR(100) DEFAULT 'Need to Assign'",
        'assigned_to_table_fqa' => "VARCHAR(100) NULL DEFAULT NULL",
        'table_fqa_start_time' => "TIME NULL DEFAULT NULL",
        'table_fqa_end_time' => "TIME NULL DEFAULT NULL",
        'wp_count' => "VARCHAR(50) NULL DEFAULT '1'",
        'template_status' => "VARCHAR(100) DEFAULT 'Need to Assign'",
        'assigned_to_template' => "VARCHAR(100) NULL DEFAULT NULL",
        'template_start_time' => "TIME NULL DEFAULT NULL",
        'template_end_time' => "TIME NULL DEFAULT NULL",
        'template_count' => "VARCHAR(50) NULL DEFAULT '0'",
        'ts_fqa_status' => "VARCHAR(100) DEFAULT 'Need to Assign'",
        'assigned_to_ts_fqa' => "VARCHAR(100) NULL DEFAULT NULL",
        'ts_fqa_start_time' => "TIME NULL DEFAULT NULL",
        'ts_fqa_end_time' => "TIME NULL DEFAULT NULL",
        'ts_fqa_count' => "VARCHAR(50) NULL DEFAULT '0'",
        'remarks' => "VARCHAR(255) NULL DEFAULT NULL",
        'note' => "VARCHAR(255) NULL DEFAULT NULL",
        'path' => "VARCHAR(255) NULL DEFAULT NULL",
        'priority' => "VARCHAR(50) NULL DEFAULT NULL"
    ];
    $existing_cols = [];
    $cols_res = $mysqli->query("SHOW COLUMNS FROM pag");
    if ($cols_res) {
        while ($c_row = $cols_res->fetch_assoc()) {
            $existing_cols[$c_row['Field']] = true;
        }
        $cols_res->free();
    }
    foreach ($check_columns as $col => $definition) {
        if (!isset($existing_cols[$col])) {
            $mysqli->query("ALTER TABLE pag ADD COLUMN $col $definition");
        }
    }
    $_SESSION['pag_schema_checked_v1'] = true;
}
// --------------------------------------------------------------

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

// Determine effective reporting manager (if user is TL/Admin without RM, use their own name)
$effective_manager = !empty($reporting_manager) ? $reporting_manager : $current_user_name;

// Get all employees under the same reporting manager with TM role
$tms = [];
if ($effective_manager) {
    $tm_query = "SELECT em.employee_id, em.employee_username, em.employee_name, em.user_role_id
                 FROM employee_master em 
                 LEFT JOIN user_role_master ur ON em.user_role_id = ur.role_id
                 WHERE (em.reporting_manager = ? OR em.reporting_manager = ? OR em.reporting_manager LIKE '%Bragadeeshwaran%' OR em.employee_name LIKE '%Bragadeeshwaran%' OR em.team_id = 2) 
                 AND em.status = 'Active' 
                 AND (ur.role_name IN ('TM', 'TL', 'Admin', 'SubTL', 'Sub TL') OR em.employee_username = 'TPS032')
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

if (isset($_POST['ajax']) && $_POST['ajax'] == 'toggle_pause') {
    header('Content-Type: application/json');
    $pag_id = (int)($_POST['pag_id'] ?? 0);
    $stage = trim((string)($_POST['stage'] ?? ''));
    echo json_encode(handleStagePauseAjax($mysqli, 'pag', $pag_id, $stage, ['table', 'table_fqa', 'word', 'template', 'pag', 'ts_fqa']));
    exit;
}

if (empty($_SESSION['pag_img_path_checked']) && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $chk_img_path = $mysqli->query("SHOW COLUMNS FROM pag LIKE 'img_path'");
    if ($chk_img_path && $chk_img_path->num_rows == 0) {
        $mysqli->query("ALTER TABLE pag ADD COLUMN `img_path` VARCHAR(500) NULL DEFAULT NULL");
    }
    $_SESSION['pag_img_path_checked'] = true;
}

// --- START: Status Update AJAX ---
if (isset($_POST['ajax']) && $_POST['ajax'] == 'update_status') {
    header('Content-Type: application/json');
    $pag_id = (int)$_POST['pag_id'];
    $target_type = $_POST['type'] ?? 'pag'; // 'pag', 'word', or 'ts_fqa'
    $new_status = trim($_POST['status']);

    // Fetch current times AND statuses
    $get_stat = $mysqli->prepare("SELECT pag_start_time, pag_end_time, img_start_time, img_end_time, ts_fqa_start_time, ts_fqa_end_time, word_status, pag_status_col, table_status, ts_fqa_status FROM pag WHERE id = ?");
    $get_stat->bind_param("i", $pag_id);
    $get_stat->execute();
    $curr_data = $get_stat->get_result()->fetch_assoc();
    $get_stat->close();

    // Auto-record Start/End times on status change (manual timing boxes removed)
    $is_done_chk = in_array($new_status, ['Completed', 'W-Complete', 'ID_Complete', 'FQA Completed', 'FQA completed']);
    if ($is_done_chk && isStagePaused($mysqli, 'pag', $pag_id, $target_type)) {
        echo json_encode(['success' => false, 'message' => 'Please resume the task before marking it as Completed.']);
        exit;
    }
    // TS (PAG) can only be marked as Completed after both Tables and Word Process are Completed
    if ($target_type === 'pag' && $new_status === 'Completed') {
        $word_is_done = in_array($curr_data['word_status'] ?? '', ['Completed', 'W-Complete', 'ID_Complete']);
        $table_is_done = (($curr_data['table_status'] ?? '') === 'Completed');
        if (!$table_is_done || !$word_is_done) {
            echo json_encode(['success' => false, 'message' => 'Please complete both Tables and Word Process before marking TS as Completed!']);
            exit;
        }
    }

    if ($target_type === 'word') {
        $col = 'word_status';
        $col_start = 'img_start_time';
        $col_end = 'img_end_time';
    } elseif ($target_type === 'template') {
        $col = 'template_status';
        $col_start = 'template_start_time';
        $col_end = 'template_end_time';
    } elseif ($target_type === 'ts_fqa') {
        $col = 'ts_fqa_status';
        $col_start = 'ts_fqa_start_time';
        $col_end = 'ts_fqa_end_time';
    } else {
        $col = 'pag_status_col';
        $col_start = 'pag_start_time';
        $col_end = 'pag_end_time';
    }

    $is_done_st = in_array($new_status, ['Completed', 'W-Complete', 'ID_Complete', 'FQA Completed', 'FQA completed']);
    $is_ip_st = in_array($new_status, ['In Progress', 'W-In process', 'FQA in progress', 'FQA In Progress', 'FQA In Process']);
    if ($is_done_st) {
        $time_sql = ", $col_start = COALESCE(NULLIF($col_start, '00:00:00'), CURTIME()), $col_end = CURTIME()";
    } elseif ($is_ip_st) {
        $time_sql = ", $col_start = COALESCE(NULLIF($col_start, '00:00:00'), CURTIME()), $col_end = NULL";
    } else {
        $time_sql = ", $col_start = NULL, $col_end = NULL";
    }

    // Keep main status as In Progress until the user clicks the Move button
    $main_status = 'In Progress';
    $stmt = $mysqli->prepare("UPDATE pag SET $col = ?, status = ? $time_sql, last_updated = NOW() WHERE id = ?");
    $stmt->bind_param("ssi", $new_status, $main_status, $pag_id);

    if ($stmt->execute()) {
        $lifecycle_st = $is_done_st ? 'Completed' : ($is_ip_st ? 'In Progress' : 'Need to Assign');
        syncStagePauseLifecycle($mysqli, 'pag', $pag_id, $target_type, $lifecycle_st);
        echo json_encode(['success' => true, 'status' => $new_status]);
    } else {
        echo json_encode(['success' => false, 'message' => $mysqli->error]);
    }
    exit;
}

// Handle AJAX Move button (moves job to TS Report / QC)
if (isset($_POST['ajax']) && $_POST['ajax'] == 'move_pag') {
    header('Content-Type: application/json');
    $pag_id = (int)($_POST['pag_id'] ?? 0);
    if ($pag_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid job ID.']);
        exit;
    }

    $chk = $mysqli->prepare("SELECT job_id, priority FROM pag WHERE id = ?");
    $chk->bind_param("i", $pag_id);
    $chk->execute();
    $curr = $chk->get_result()->fetch_assoc();
    $chk->close();

    if (!$curr) {
        echo json_encode(['success' => false, 'message' => 'Job not found.']);
        exit;
    }

    $upd = $mysqli->prepare("UPDATE pag SET status = 'Completed', pag_date = CURDATE(), last_updated = NOW() WHERE id = ?");
    $upd->bind_param("i", $pag_id);
    if ($upd->execute()) {
        $p_jid = (int)($curr['job_id'] ?? 0);
        $p_pri = trim((string)($curr['priority'] ?? ''));
        if ($p_jid > 0 && $p_pri !== '') {
            $u_qc = $mysqli->prepare("UPDATE qc SET priority = COALESCE(NULLIF(?, ''), priority) WHERE job_id = ?");
            if ($u_qc) {
                $u_qc->bind_param("si", $p_pri, $p_jid);
                $u_qc->execute();
                $u_qc->close();
            }
        }
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => $mysqli->error]);
    }
    exit;
}

// --- START: Inline Edit AJAX (For Time & Counts) ---
if (isset($_POST['ajax']) && $_POST['ajax'] == 'inline_edit') {
    header('Content-Type: application/json');
    $pag_id = (int)$_POST['pag_id'];
    $field = $_POST['field'];
    $val = trim($_POST['value']);
    
    $allowed_fields = ['eq', 'images', 'img_path', 'tables_count', 'pages', 'pag_start_time', 'pag_end_time', 'img_start_time', 'img_end_time', 'table_status', 'table_start_time', 'table_end_time', 'assigned_to_table', 'remarks', 'note', 'path', 'priority', 'wp_count', 'template_count', 'ts_fqa_status', 'assigned_to_ts_fqa', 'ts_fqa_start_time', 'ts_fqa_end_time', 'ts_fqa_count', 'table_fqa_count', 'table_fqa_status', 'assigned_to_table_fqa', 'table_fqa_start_time', 'table_fqa_end_time'];
    if (in_array($field, $allowed_fields)) {
        if (($field === 'assigned_to_table' || $field === 'assigned_to_ts_fqa' || $field === 'assigned_to_table_fqa') && !$is_tl_or_subtl && $val !== '') {
            $chk_stmt = $mysqli->prepare("SELECT $field FROM pag WHERE id = ?");
            $chk_stmt->bind_param("i", $pag_id);
            $chk_stmt->execute();
            $chk_res = $chk_stmt->get_result()->fetch_assoc();
            $chk_stmt->close();
            
            $existing_val = $chk_res[$field] ?? '';
            if (!empty($existing_val)) {
                echo json_encode(['success' => false, 'message' => 'Only SubTL and Team Lead have access to reassign members.']);
                exit;
            }
            if ($val !== $current_username) {
                echo json_encode(['success' => false, 'message' => 'Only SubTL and Team Lead have access to assign to other members.']);
                exit;
            }
        }
        if ($val === '') {
            if ($field === 'assigned_to_table') {
                if (!$is_tl_or_subtl) {
                    echo json_encode(['success' => false, 'message' => 'Only SubTL and Team Lead have access to unassign members.']);
                    exit;
                }
                $stmt = $mysqli->prepare("UPDATE pag SET assigned_to_table = NULL, table_status = 'Need to Assign', table_start_time = NULL, table_end_time = NULL, last_updated = NOW() WHERE id = ?");
            } elseif ($field === 'assigned_to_table_fqa') {
                if (!$is_tl_or_subtl) {
                    echo json_encode(['success' => false, 'message' => 'Only SubTL and Team Lead have access to unassign members.']);
                    exit;
                }
                $stmt = $mysqli->prepare("UPDATE pag SET assigned_to_table_fqa = NULL, table_fqa_status = 'Need to Assign', table_fqa_start_time = NULL, table_fqa_end_time = NULL, last_updated = NOW() WHERE id = ?");
            } else {
                $stmt = $mysqli->prepare("UPDATE pag SET $field = NULL, last_updated = NOW() WHERE id = ?");
            }
            $stmt->bind_param("i", $pag_id);
        } elseif ($field === 'assigned_to_table') {
            $stmt = $mysqli->prepare("UPDATE pag SET assigned_to_table = ?, table_status = COALESCE(NULLIF(table_status, ''), 'Need to Assign'), last_updated = NOW() WHERE id = ?");
            $stmt->bind_param("si", $val, $pag_id);
        } elseif ($field === 'assigned_to_table_fqa') {
            $stmt = $mysqli->prepare("UPDATE pag SET assigned_to_table_fqa = ?, table_fqa_status = COALESCE(NULLIF(table_fqa_status, ''), 'Need to Assign'), last_updated = NOW() WHERE id = ?");
            $stmt->bind_param("si", $val, $pag_id);
        } elseif ($field === 'table_status') {
            if ($val === 'Completed' && isStagePaused($mysqli, 'pag', $pag_id, 'table')) {
                echo json_encode(['success' => false, 'message' => 'Please resume the task before marking it as Completed.']);
                exit;
            }
            if ($val === 'Completed') {
                $stmt = $mysqli->prepare("UPDATE pag SET table_status = ?, table_start_time = COALESCE(NULLIF(table_start_time, '00:00:00'), CURTIME()), table_end_time = CURTIME(), last_updated = NOW() WHERE id = ?");
            } elseif ($val === 'In Progress') {
                $stmt = $mysqli->prepare("UPDATE pag SET table_status = ?, table_start_time = COALESCE(NULLIF(table_start_time, '00:00:00'), CURTIME()), table_end_time = NULL, last_updated = NOW() WHERE id = ?");
            } else {
                $stmt = $mysqli->prepare("UPDATE pag SET table_status = ?, table_start_time = NULL, table_end_time = NULL, last_updated = NOW() WHERE id = ?");
            }
            $stmt->bind_param("si", $val, $pag_id);
        } elseif ($field === 'table_fqa_status') {
            if (in_array($val, ['Completed', 'FQA completed', 'FQA Completed']) && isStagePaused($mysqli, 'pag', $pag_id, 'table_fqa')) {
                echo json_encode(['success' => false, 'message' => 'Please resume the task before marking it as Completed.']);
                exit;
            }
            if (in_array($val, ['Completed', 'FQA completed', 'FQA Completed'])) {
                $stmt = $mysqli->prepare("UPDATE pag SET table_fqa_status = ?, table_fqa_start_time = COALESCE(NULLIF(table_fqa_start_time, '00:00:00'), CURTIME()), table_fqa_end_time = CURTIME(), last_updated = NOW() WHERE id = ?");
            } elseif (in_array($val, ['In Progress', 'FQA in progress', 'FQA In Progress'])) {
                $stmt = $mysqli->prepare("UPDATE pag SET table_fqa_status = ?, table_fqa_start_time = COALESCE(NULLIF(table_fqa_start_time, '00:00:00'), CURTIME()), table_fqa_end_time = NULL, last_updated = NOW() WHERE id = ?");
            } else {
                $stmt = $mysqli->prepare("UPDATE pag SET table_fqa_status = ?, table_fqa_start_time = NULL, table_fqa_end_time = NULL, last_updated = NOW() WHERE id = ?");
            }
            $stmt->bind_param("si", $val, $pag_id);
        } else {
            $stmt = $mysqli->prepare("UPDATE pag SET $field = ?, last_updated = NOW() WHERE id = ?");
            $stmt->bind_param("si", $val, $pag_id);
        }
        if ($stmt->execute()) {
            if ($field === 'table_status') {
                syncStagePauseLifecycle($mysqli, 'pag', $pag_id, 'table', ($val === 'Completed' ? 'Completed' : ($val === 'In Progress' ? 'In Progress' : 'Need to Assign')));
            } elseif ($field === 'table_fqa_status') {
                $tfs_lc = in_array($val, ['Completed', 'FQA completed', 'FQA Completed']) ? 'Completed' : (in_array($val, ['In Progress', 'FQA in progress', 'FQA In Progress']) ? 'In Progress' : 'Need to Assign');
                syncStagePauseLifecycle($mysqli, 'pag', $pag_id, 'table_fqa', $tfs_lc);
            }
            if ($field === 'remarks' && in_array(strtolower($val), ['query', 'query sent', 'query received'], true)) {
                require_once __DIR__ . '/../query_sync_helper.php';
                $q_job_stmt = $mysqli->prepare("SELECT j.job_date, COALESCE(NULLIF(c.team_client_name,''), c.client_name) AS client_name, j.journal_issue, j.article FROM pag JOIN jobs j ON pag.job_id = j.job_id LEFT JOIN client_master c ON j.client_id = c.client_id WHERE pag.id = ?");
                $q_job = null;
                if ($q_job_stmt) {
                    $q_job_stmt->bind_param("i", $pag_id);
                    $q_job_stmt->execute();
                    $q_job = $q_job_stmt->get_result()->fetch_assoc();
                    $q_job_stmt->close();
                }
                syncUqRemarkToQueries(
                    $mysqli,
                    'pag:' . $pag_id,
                    $val,
                    (string)($q_job['job_date'] ?? ''),
                    (string)($q_job['client_name'] ?? ''),
                    (string)($q_job['journal_issue'] ?? ''),
                    (string)($q_job['article'] ?? '')
                );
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
    $pag_id = (int)$_POST['pag_id'];
    $job_id = (int)$_POST['job_id'];
    $type = $_POST['type']; // 'pag', 'word' (images), or 'ts_fqa'
    $assigned_to = trim($_POST['assigned_to']);
    
    $response = ['success' => false, 'message' => ''];
    try {
        if ($assigned_to === '' && !$is_tl_or_subtl) {
            throw new Exception('Only SubTL and Team Lead have access to unassign members.');
        }
        
        // Permission check: Executives can only self-assign to unassigned jobs. Only SubTL/TL can assign others or reassign.
        if (!$is_tl_or_subtl) {
            $chk_stmt = $mysqli->prepare("SELECT assigned_to_pag, assigned_to_img, assigned_to_ts_fqa, assigned_to_template FROM pag WHERE id = ?");
            $chk_stmt->bind_param("i", $pag_id);
            $chk_stmt->execute();
            $chk_res = $chk_stmt->get_result()->fetch_assoc();
            $chk_stmt->close();
            
            $existing_assigned = '';
            if ($type === 'pag') $existing_assigned = $chk_res['assigned_to_pag'] ?? '';
            elseif ($type === 'ts_fqa') $existing_assigned = $chk_res['assigned_to_ts_fqa'] ?? '';
            elseif ($type === 'template') $existing_assigned = $chk_res['assigned_to_template'] ?? '';
            else $existing_assigned = $chk_res['assigned_to_img'] ?? '';
            
            if (!empty($existing_assigned)) {
                throw new Exception('Only SubTL and Team Lead have access to reassign members.');
            }
            if ($assigned_to !== $current_username) {
                throw new Exception('Only SubTL and Team Lead have access to assign to other members.');
            }
        }
        
        $mysqli->begin_transaction();
        
        if ($type == 'pag') {
            $field = 'assigned_to_pag';
            $status_col = 'pag_status_col';
            $col_start = 'pag_start_time';
            $col_end = 'pag_end_time';
        } elseif ($type == 'ts_fqa') {
            $field = 'assigned_to_ts_fqa';
            $status_col = 'ts_fqa_status';
            $col_start = 'ts_fqa_start_time';
            $col_end = 'ts_fqa_end_time';
        } elseif ($type == 'template') {
            $field = 'assigned_to_template';
            $status_col = 'template_status';
            $col_start = 'template_start_time';
            $col_end = 'template_end_time';
        } else {
            $field = 'assigned_to_img';
            $status_col = 'word_status';
            $col_start = 'img_start_time';
            $col_end = 'img_end_time';
        }

        if ($assigned_to === '') {
            $update_pag = "UPDATE pag SET $field = NULL, $status_col = 'Need to Assign', $col_start = NULL, $col_end = NULL, last_updated = NOW() WHERE id = ?";
            $stmt = $mysqli->prepare($update_pag);
            $stmt->bind_param("i", $pag_id);
        } else {
            // Updates assigned TM only; status stays Need to Assign until In Progress checkbox is ticked
            $update_pag = "UPDATE pag SET $field = ?, $status_col = COALESCE(NULLIF($status_col, ''), 'Need to Assign'), last_updated = NOW() WHERE id = ?";
            $stmt = $mysqli->prepare($update_pag);
            $stmt->bind_param("si", $assigned_to, $pag_id);
        }
        if (!$stmt->execute()) throw new Exception('Error updating Assignment: ' . $stmt->error);
        $stmt->close();
        
        $mysqli->commit();
        $response['success'] = true;
        foreach ($tms as $tm) {
            if ($tm['employee_username'] == $assigned_to) {
                $response['tm_name'] = $tm['employee_name']; break;
            }
        }
    } catch (Exception $e) {
        $mysqli->rollback();
        $response['message'] = $e->getMessage();
    }
    echo json_encode($response);
    exit;
}

// Fetch all active employees for Employee filter (loaded only for page render, not AJAX)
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

// Get filter parameters
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$status_filter = isset($_GET['status']) ? trim($_GET['status']) : '';
$employee_filter = isset($_GET['employee']) ? trim($_GET['employee']) : '';
$pag_tm_filter = isset($_GET['pag_tm']) ? trim($_GET['pag_tm']) : '';
$images_tm_filter = isset($_GET['images_tm']) ? trim($_GET['images_tm']) : '';
$from_date = isset($_GET['from_date']) ? trim($_GET['from_date']) : '';
$to_date = isset($_GET['to_date']) ? trim($_GET['to_date']) : '';
$sort = isset($_GET['sort']) ? trim($_GET['sort']) : 'pag.created_at';
$dir = isset($_GET['dir']) && strtoupper($_GET['dir']) == 'ASC' ? 'ASC' : 'DESC';

// Build the query for PAG records
// 1. Status is not Completed/Done
// 2. Process must involve PAG
// 3. IF process involves CE, job MUST be present in job_uploads table
$where_conditions = [
    "pag.status != 'Completed'", 
    "pag.status != 'Done'",
    "p.job_name IN ('PAG', 'PAG+XML', 'CE+PAG', 'CE+PAG+XML', 'TS', 'TS+XML', 'CE+TS', 'CE+TS+XML', 'Direct TS')",
    "((p.job_name NOT LIKE '%CE%' AND p.job_name != 'Direct TS') OR (p.job_name = 'Direct TS' AND (ce.id IS NULL OR ce.is_moved = 1 OR TRIM(COALESCE(ce.remarks, '')) = 'Moved' OR ce.status IN ('Completed', 'Done'))) OR le.status_button = 'Moved' OR EXISTS (SELECT 1 FROM job_uploads ju WHERE ju.job_id = pag.job_id))"
];
$params = [];
$types = '';

if (!empty($search)) {
    $where_conditions[] = "(c.client_name LIKE ? OR c.team_client_name LIKE ? OR pag.issue LIKE ? OR pag.articles LIKE ? OR pag.process LIKE ? OR j.journal_issue LIKE ? OR j.article LIKE ? OR p.job_name LIKE ?)";
    $search_term = "%$search%";
    for ($i = 0; $i < 8; $i++) {
        $params[] = $search_term;
    }
    $types .= 'ssssssss';
}

if (!empty($status_filter)) {
    if ($status_filter === 'Need to Assign') {
        $where_conditions[] = "(pag.status = 'Need to Assign' OR pag.pag_status_col = 'Need to Assign' OR pag.word_status = 'Need to Assign' OR pag.table_status = 'Need to Assign' OR pag.assigned_to_pag IS NULL OR pag.assigned_to_pag = '')";
    } elseif ($status_filter === 'In Progress') {
        $where_conditions[] = "(pag.status = 'In Progress' OR pag.pag_status_col = 'In Progress' OR pag.word_status IN ('W-In process', 'In Progress') OR pag.table_status = 'In Progress' OR (pag.assigned_to_pag IS NOT NULL AND pag.assigned_to_pag != ''))";
    } elseif ($status_filter === 'Completed') {
        $where_conditions[] = "(pag.status IN ('Completed', 'Done') OR pag.pag_status_col = 'Completed' OR pag.word_status IN ('Completed', 'W-Complete', 'ID_Complete'))";
    } else {
        $where_conditions[] = "pag.status = ?";
        $params[] = $status_filter;
        $types .= 's';
    }
}

if (!empty($pag_tm_filter)) {
    $where_conditions[] = "(pag.assigned_to_pag = ? OR j.assigned_pag = ?)";
    $params[] = $pag_tm_filter;
    $params[] = $pag_tm_filter;
    $types .= 'ss';
}

if (!empty($images_tm_filter)) {
    $where_conditions[] = "(pag.assigned_to_img = ? OR pag.assigned_to_table = ?)";
    $params[] = $images_tm_filter;
    $params[] = $images_tm_filter;
    $types .= 'ss';
}

if (!empty($employee_filter)) {
    // Strictly filter only employees visibly displayed on screen (CE/FQA Content, LE, TS, Images, Tables)
    $where_conditions[] = "(
        pag.assigned_to_pag = ? 
        OR pag.assigned_to_img = ? 
        OR pag.assigned_to_table = ? 
        OR ((p.job_name LIKE '%CE%' OR p.job_name = 'Direct TS') AND ce.assigned_to_content = ?) 
        OR le.assigned_to_le = ?
    )";
    for ($k = 0; $k < 5; $k++) {
        $params[] = $employee_filter;
    }
    $types .= 'sssss';
}

if (!empty($from_date) || !empty($to_date)) {
    $rec_conds = [];
    $le_conds = ["le.status IN ('Completed', 'Done', 'LE & LE-QC Done', 'LE-QC Done', 'LE Done')"];
    if (!empty($from_date)) {
        $rec_conds[] = "DATE(pag.created_at) >= ?";
        $le_conds[] = "DATE(le.last_updated) >= ?";
    }
    if (!empty($to_date)) {
        $rec_conds[] = "DATE(pag.created_at) <= ?";
        $le_conds[] = "DATE(le.last_updated) <= ?";
    }
    $where_conditions[] = "((" . implode(' AND ', $rec_conds) . ") OR (" . implode(' AND ', $le_conds) . "))";
    if (!empty($from_date)) { $params[] = $from_date; $types .= 's'; }
    if (!empty($to_date)) { $params[] = $to_date; $types .= 's'; }
    if (!empty($from_date)) { $params[] = $from_date; $types .= 's'; }
    if (!empty($to_date)) { $params[] = $to_date; $types .= 's'; }
}

$where_sql = implode(' AND ', $where_conditions);

// Main query (Updated to fetch CE, LE, QC statuses and dates)
$pag_query = "SELECT pag.*, 
                    j.job_date as job_date_received,
                    j.journal_issue, 
                    j.article,
                    j.process_id,
                    j.assigned_to,
                    j.due_date,
                    j.notes as job_notes,
                    c.client_name,
                    c.team_client_name,
                    c.client_id,
                    p.job_name as process_name,
                    ce.ce_date as ce_moved_date,
                    ce.status as ce_status,
                    ce.remarks as ce_remarks,
                    ce.is_moved as ce_is_moved,
                    ce.assigned_to_content as ce_assigned,
                    ce.assigned_to_ref_qc as ce_assigned_ref_qc,
                    ce.ref_qc_status as ce_ref_qc_status,
                    le.status as le_status,
                    le.remarks as le_remarks,
                    le.status_button as le_status_button,
                    le.last_updated as le_moved_date,
                    le.assigned_to_le as le_assigned,
                    le.assigned_to_le_qc as le_qc_assigned,
                    qc.status as qc_status,
                    qc.rtat,
                    qc.atat,
                    DATEDIFF(j.due_date, CURDATE()) as days_remaining
             FROM pag 
             LEFT JOIN jobs j ON pag.job_id = j.job_id
             LEFT JOIN client_master c ON j.client_id = c.client_id
             LEFT JOIN job_master p ON j.process_id = p.job_id
             LEFT JOIN ce ON j.job_id = ce.job_id
             LEFT JOIN le ON j.job_id = le.job_id
             LEFT JOIN qc ON j.job_id = qc.job_id
             WHERE $where_sql
             ORDER BY " . (($sort === 'pag.created_at')
                 ? "DATE(COALESCE(CASE WHEN le.status IN ('Completed', 'Done', 'LE & LE-QC Done', 'LE-QC Done', 'LE Done') THEN le.last_updated END, pag.created_at)) $dir, pag.created_at $dir"
                 : "$sort $dir");

$stmt = $mysqli->prepare($pag_query);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
if (!$stmt) {
    die("Query Error: " . $mysqli->error);
}
$stmt->execute();
$pag_result = $stmt->get_result();
$pag_rows = $pag_result ? $pag_result->fetch_all(MYSQLI_ASSOC) : [];
$stmt->close();

// Compute count statistics in PHP from fetched rows (avoids duplicate full-table query)
$stats = [
    'total' => count($pag_rows),
    'need_assign' => 0,
    'in_progress' => 0,
    'pag_assigned' => 0,
    'images_assigned' => 0,
    'today_pages' => 0,
];
$today_ymd = date('Y-m-d');
foreach ($pag_rows as $s_row) {
    $st_main = $s_row['status'] ?? '';
    $st_pag  = $s_row['pag_status_col'] ?? '';
    $st_tbl  = $s_row['table_status'] ?? '';
    $as_pag  = $s_row['assigned_to_pag'] ?? '';
    $as_img  = $s_row['assigned_to_img'] ?? '';
    $as_tbl  = $s_row['assigned_to_table'] ?? '';

    $s_pc = strtoupper(str_replace(' ', '', $s_row['process_name'] ?? ''));
    $s_ce_ts = (strpos($s_pc, 'CE+TS') !== false || strpos($s_pc, 'CE+PAG') !== false);
    $s_ts = (!$s_ce_ts && (strpos($s_pc, 'TS') !== false || strpos($s_pc, 'PAG') !== false));
    $s_le_done = in_array($s_row['le_status'] ?? '', ['Completed', 'Done', 'LE & LE-QC Done', 'LE-QC Done', 'LE Done']);
    $s_le_dt = ($s_le_done && !empty($s_row['le_moved_date'])) ? substr($s_row['le_moved_date'], 0, 10) : '';
    $s_rec_dt = !empty($s_row['created_at']) ? substr($s_row['created_at'], 0, 10) : ($s_row['job_date_received'] ?? $today_ymd);
    $s_target_dt = (!$s_ts && $s_le_dt !== '') ? $s_le_dt : $s_rec_dt;
    if ($s_target_dt === $today_ymd) {
        $stats['today_pages'] += (int)($s_row['pages'] ?? 0);
    }

    if ($st_main === 'Need to Assign' || $st_pag === 'Need to Assign' || $st_tbl === 'Need to Assign' || $as_pag === '' || $as_pag === null) {
        $stats['need_assign']++;
    }
    if ($st_main === 'In Progress' || $st_pag === 'In Progress' || ($as_pag !== '' && $as_pag !== null)) {
        $stats['in_progress']++;
    }
    if ($as_pag !== '' && $as_pag !== null) {
        $stats['pag_assigned']++;
    }
    if (($as_img !== '' && $as_img !== null) || ($as_tbl !== '' && $as_tbl !== null)) {
        $stats['images_assigned']++;
    }
}

require 'header.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>TS Assign</title>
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
        .stats-card.card-pag { background: #dcfce7; border-color: #bbf7d0; }
        .stats-card.card-images { background: #fae8ff; border-color: #f3e8ff; }
        .stats-icon { width: 48px; height: 48px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 1.5rem; background: rgba(255,255,255,0.6); }
        .stats-icon.total { color: #0369a1; }
        .stats-icon.need { color: #92400e; }
        .stats-icon.progress { color: #1e40af; }
        .stats-icon.pag { color: #166534; }
        .stats-icon.images { color: #a21caf; }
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

        .table tbody tr:hover td small,
        .table tbody tr:hover td small i,
        .table-sticky-assign tbody tr:hover td small,
        .table-sticky-assign tbody tr:hover td small i {
            color: #198754 !important;
        }
        
        /* Overdue Indicator: 2 PM Light Purple & 4 PM Dark Purple Highlight */
        .table-sticky-assign tbody tr.row-light-purple td,
        .table-sticky-assign tbody tr.row-light-purple th,
        .table-sticky-assign tbody tr.row-light-purple td.sticky-assign-col,
        .table-sticky-assign tbody tr.row-light-purple td.sticky-assign-cell,
        .table-sticky-assign tbody tr.row-light-purple:nth-child(odd) td,
        .table-sticky-assign tbody tr.row-light-purple:nth-child(even) td,
        .table-sticky-assign.table-striped tbody tr.row-light-purple:nth-of-type(odd)>*,
        .table-sticky-assign.table-striped tbody tr.row-light-purple:nth-of-type(even)>*,
        .table-container .table tbody tr.row-light-purple:nth-child(odd) td,
        .table-container .table tbody tr.row-light-purple:nth-child(even) td,
        .table-container .table.table-striped tbody tr.row-light-purple:nth-of-type(odd)>*,
        .table-container .table.table-striped tbody tr.row-light-purple:nth-of-type(even)>*,
        .table tbody tr.row-light-purple td,
        .table tbody tr.row-light-purple:nth-child(odd) td,
        .table tbody tr.row-light-purple:nth-child(even) td {
            background-color: #f3e8ff !important;
        }

        .table-sticky-assign tbody tr.row-light-purple:hover td,
        .table-sticky-assign tbody tr.row-light-purple:hover th,
        .table-sticky-assign.table-hover tbody tr.row-light-purple:hover>*,
        .table-container .table tbody tr.row-light-purple:hover td,
        .table tbody tr.row-light-purple:hover td {
            background-color: #ede9fe !important;
        }

        .table-sticky-assign tbody tr.row-light-purple td:first-child,
        .table tbody tr.row-light-purple td:first-child {
            border-left: 3px solid #c084fc !important;
        }

        /* 4 PM Dark Purple Highlight */
        .table-sticky-assign tbody tr.row-dark-purple td,
        .table-sticky-assign tbody tr.row-dark-purple th,
        .table-sticky-assign tbody tr.row-dark-purple td.sticky-assign-col,
        .table-sticky-assign tbody tr.row-dark-purple td.sticky-assign-cell,
        .table-sticky-assign tbody tr.row-dark-purple:nth-child(odd) td,
        .table-sticky-assign tbody tr.row-dark-purple:nth-child(even) td,
        .table-sticky-assign.table-striped tbody tr.row-dark-purple:nth-of-type(odd)>*,
        .table-sticky-assign.table-striped tbody tr.row-dark-purple:nth-of-type(even)>*,
        .table-container .table tbody tr.row-dark-purple:nth-child(odd) td,
        .table-container .table tbody tr.row-dark-purple:nth-child(even) td,
        .table-container .table.table-striped tbody tr.row-dark-purple:nth-of-type(odd)>*,
        .table-container .table.table-striped tbody tr.row-dark-purple:nth-of-type(even)>*,
        .table tbody tr.row-dark-purple td,
        .table tbody tr.row-dark-purple:nth-child(odd) td,
        .table tbody tr.row-dark-purple:nth-child(even) td,
        .table-sticky-assign tbody tr.row-purple td,
        .table-sticky-assign tbody tr.row-purple:nth-child(odd) td,
        .table-sticky-assign tbody tr.row-purple:nth-child(even) td,
        .table-sticky-assign.table-striped tbody tr.row-purple:nth-of-type(odd)>*,
        .table-sticky-assign.table-striped tbody tr.row-purple:nth-of-type(even)>*,
        .table-container .table tbody tr.row-purple:nth-child(odd) td,
        .table-container .table tbody tr.row-purple:nth-child(even) td,
        .table tbody tr.row-purple td,
        .table tbody tr.row-purple:nth-child(odd) td,
        .table tbody tr.row-purple:nth-child(even) td {
            background-color: #d8b4fe !important;
        }

        .table-sticky-assign tbody tr.row-dark-purple:hover td,
        .table-sticky-assign tbody tr.row-dark-purple:hover th,
        .table-sticky-assign.table-hover tbody tr.row-dark-purple:hover>*,
        .table-container .table tbody tr.row-dark-purple:hover td,
        .table tbody tr.row-dark-purple:hover td,
        .table-sticky-assign tbody tr.row-purple:hover td,
        .table tbody tr.row-purple:hover td {
            background-color: #c49bfb !important;
        }

        .table-sticky-assign tbody tr.row-dark-purple td:first-child,
        .table tbody tr.row-dark-purple td:first-child,
        .table-sticky-assign tbody tr.row-purple td:first-child,
        .table tbody tr.row-purple td:first-child {
            border-left: 3px solid #7e22ce !important;
        }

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

        .status-badge { display: inline-block; padding: 0.2rem 0.4rem; border-radius: 9999px; font-size: 0.65rem; font-weight: 500; }
        .status-pending { background: #fef3c7; color: #92400e; }
        .status-progress { background: #dbeafe; color: #1e40af; }
        .tm-badge { display: inline-flex; align-items: center; gap: 0.25rem; padding: 0.2rem 0.4rem; border-radius: 4px; font-size: 0.7rem; background: #f1f5f9; color: #475569; white-space: nowrap; }
        .tm-badge.pag { background: #dcfce7; color: #166534; }
        .tm-badge.images { background: #fae8ff; color: #a21caf; }
        /* Dynamic Workflow Badges (Same as LE Assign) */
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
        .assignment-cell { min-width: 130px; }
        .loading-overlay { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(255,255,255,0.8); display: none; justify-content: center; align-items: center; z-index: 9999; }
        .loading-overlay.active { display: flex; }
        .loading-spinner { background: white; padding: 2rem; border-radius: 12px; box-shadow: 0 4px 6px rgba(0,0,0,0.1); text-align: center; }
        .notification { position: fixed; top: 20px; right: 20px; z-index: 999999; min-width: 300px; animation: slideIn 0.3s ease; }
        @keyframes slideIn { from { transform: translateX(100%); opacity: 0; } to { transform: translateX(0); opacity: 1; } }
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
        html.tl-portal body .stats-card.card-pag,
        html body .stats-card.card-pag {
            background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%) !important;
            background-color: #ecfdf5 !important;
        }
        html.tl-portal body .stats-card.card-images,
        html body .stats-card.card-images {
            background: linear-gradient(135deg, #fdf2f8 0%, #fce7f3 100%) !important;
            background-color: #fdf2f8 !important;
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
                        TS Assign
                    </h4>
                    <!-- <p class="mb-0 text-muted small">
                        Assign TS and Images separately to team members under <?= h($reporting_manager) ?>. 
                        <em>(Dependent jobs appear only after CE is uploaded)</em>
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
        <div class="row row-cols-1 row-cols-sm-2 row-cols-md-3 row-cols-lg-6 g-3 mb-4">
            <div class="col">
                <div class="stats-card card-total h-100">
                    <div class="stats-icon total">
                        <i class="fas fa-clipboard-list"></i>
                    </div>
                    <div class="stats-info">
                        <h3><?= $stats['total'] ?? 0 ?></h3>
                        <p>Total Ready</p>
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
                <div class="stats-card card-pag h-100">
                    <div class="stats-icon pag">
                        <i class="fas fa-file-pdf"></i>
                    </div>
                    <div class="stats-info">
                        <h3><?= $stats['pag_assigned'] ?? 0 ?></h3>
                        <p>TS Assigned</p>
                    </div>
                </div>
            </div>
            <div class="col">
                <div class="stats-card card-images h-100">
                    <div class="stats-icon images">
                        <i class="fas fa-image"></i>
                    </div>
                    <div class="stats-info">
                        <h3><?= $stats['images_assigned'] ?? 0 ?></h3>
                        <p>Images Assigned</p>
                    </div>
                </div>
            </div>
            <div class="col">
                <div class="stats-card card-total h-100">
                    <div class="stats-icon total">
                        <i class="fas fa-file-alt"></i>
                    </div>
                    <div class="stats-info">
                        <h3 id="totalPagesCardValue"><?= number_format((int)($stats['today_pages'] ?? 0)) ?></h3>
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
                <div class="col-md-2">
                    <label class="form-label small mb-1">Status</label>
                    <select name="status" class="form-select form-select-sm">
                        <option value="">All Status</option>
                        <option value="Need to Assign" <?= $status_filter == 'Need to Assign' ? 'selected' : '' ?>>Need to Assign</option>
                        <option value="In Progress" <?= $status_filter == 'In Progress' ? 'selected' : '' ?>>In Progress</option>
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
                <div class="col-md-2">
                    <label class="form-label small mb-1">TS TM</label>
                    <select name="pag_tm" class="form-select form-select-sm">
                        <option value="">All</option>
                        <?php foreach ($ts_filter_tms as $tm): ?>
                            <option value="<?= h($tm['employee_username']) ?>" 
                                <?= $pag_tm_filter == $tm['employee_username'] ? 'selected' : '' ?>>
                                <?= h($tm['employee_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1">Images TM</label>
                    <select name="images_tm" class="form-select form-select-sm">
                        <option value="">All</option>
                        <?php foreach ($ts_filter_tms as $tm): ?>
                            <option value="<?= h($tm['employee_username']) ?>" 
                                <?= $images_tm_filter == $tm['employee_username'] ? 'selected' : '' ?>>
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
                            <option value="pag.created_at" <?= $sort == 'pag.created_at' ? 'selected' : '' ?>>Created Date</option>
                            <option value="c.client_name" <?= $sort == 'c.client_name' ? 'selected' : '' ?>>Client Name</option>
                            <option value="pag.status" <?= $sort == 'pag.status' ? 'selected' : '' ?>>Status</option>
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
            <?php $uq_daily_mode = 'ts'; include __DIR__ . '/../ts_qc_daily_summary_widget.php'; ?>
        </div>
        <?php endif; ?>
        </div>

        <!-- Main Grid/Table -->
        <div class="table-container">
            <div class="table-responsive">
                <table class="table table-hover table-striped table-bordered align-middle table-sticky-assign" style="min-width: 1800px; border-collapse: separate; border-spacing: 0;">
                    <thead>
                        <tr>
                            <th style="width: 45px; min-width: 45px;">S.No</th>
                            <th style="width: 62px; min-width: 62px; max-width: 62px; white-space: normal; line-height: 1.15;">LE Moved Dt</th>
                            <th style="width: 62px; min-width: 62px; max-width: 62px; white-space: normal; line-height: 1.15;">CE Moved Dt</th>
                            <th style="width: 58px; min-width: 58px; max-width: 58px; white-space: normal; line-height: 1.15;">Rec. Date</th>
                            <th>Client</th>
                            <th class="col-journal" style="width: 110px; min-width: 110px; max-width: 110px;">Journals</th>
                            <th class="col-article" style="width: 135px; min-width: 135px; max-width: 135px;">Articles</th>
                            <th>EQN</th>
                            <th>Pages</th>
                            <th>Images</th>
                            <th>Tables</th>
                            <th>Table_FQA</th>
                            <th>Process</th>
                            <th>Remarks</th>
                            <th>REF Status</th>
                            <th>FQA Status</th>
                            <th>LE Status</th>
                            <th style="width: 140px; min-width: 140px;">Word process</th>
                            <th style="width: 140px; min-width: 140px;">Template</th>
                            <th style="width: 140px; min-width: 140px;">TS</th>
                            <th style="width: 140px; min-width: 140px;">TS_FQA</th>
                            <th>NOTE</th>
                            <th>Path</th>
                            <th>Priority</th>
                            <th>Due Date</th>
                            <th>Moved</th>
                            <th>TAT</th>
                            <th style="width: 680px; min-width: 680px; max-width: 680px;">Notes</th>
                            
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($pag_rows)): ?>
                            <?php
                            $pag_day_group = function($r) {
                                $pc = strtoupper(str_replace(' ', '', $r['process_name'] ?? ''));
                                $ce_ts = (strpos($pc, 'CE+TS') !== false || strpos($pc, 'CE+PAG') !== false);
                                $ts_only = (!$ce_ts && (strpos($pc, 'TS') !== false || strpos($pc, 'PAG') !== false));
                                $le_done = in_array($r['le_status'] ?? '', ['Completed', 'Done', 'LE & LE-QC Done', 'LE-QC Done', 'LE Done']);
                                $le_d = ($le_done && !empty($r['le_moved_date'])) ? substr($r['le_moved_date'], 0, 10) : '';
                                $rec_d = !empty($r['created_at']) ? substr($r['created_at'], 0, 10) : ($r['job_date_received'] ?? date('Y-m-d'));
                                return (!$ts_only && $le_d !== '') ? $le_d : $rec_d;
                            };
                            foreach ($pag_rows as $pag_idx => $row):
                                $cur_day_grp = $pag_day_group($row);
                                $next_day_grp = isset($pag_rows[$pag_idx + 1]) ? $pag_day_group($pag_rows[$pag_idx + 1]) : $cur_day_grp;
                                $day_sep_cls = ($sort === 'pag.created_at' && $next_day_grp !== $cur_day_grp) ? ' day-sep-row' : ''; 
                                $has_pag = !empty($row['assigned_to_pag']);
                                $has_word = !empty($row['assigned_to_img']);
                                $row_class = ($has_pag || $has_word) ? 'assigned' : '';
                                
                                $word_stat = $row['word_status'] ?? 'Need to Assign';
                                $pag_stat = $row['pag_status_col'] ?? 'Need to Assign';

                                // Check if file reached 2 PM for TS or 4 PM for CE+TS
                                $proc_clean = strtoupper(str_replace(' ', '', $row['process_name'] ?? ''));
                                $is_ce_ts = (strpos($proc_clean, 'CE+TS') !== false || strpos($proc_clean, 'CE+PAG') !== false);
                                $is_ts = (!$is_ce_ts && (strpos($proc_clean, 'TS') !== false || strpos($proc_clean, 'PAG') !== false));

                                $job_entry_date = !empty($row['created_at']) ? substr($row['created_at'], 0, 10) : ($row['job_date_received'] ?? date('Y-m-d'));
                                $current_date = date('Y-m-d');
                                $current_time = date('H:i:s');

                                // Only TS: after 2 PM -> REC. DATE cell purple; CE+TS: after 4 PM -> LE MOVED DT cell purple
                                $le_move_entry_date = !empty($row['le_moved_date']) ? substr($row['le_moved_date'], 0, 10) : '';
                                $rec_date_cell_class = '';
                                $le_moved_cell_class = '';
                                if ($is_ts && ($job_entry_date < $current_date || ($job_entry_date == $current_date && $current_time >= '14:00:00'))) {
                                    $rec_date_cell_class = 'cell-light-purple';
                                } elseif ($is_ce_ts && $le_move_entry_date !== '' && ($le_move_entry_date < $current_date || ($le_move_entry_date == $current_date && $current_time >= '16:00:00'))) {
                                    $le_moved_cell_class = 'cell-dark-purple';
                                }

                                // Due date color coding (2-day rule, skipping Sundays)
                                $ts_rec_dt = (!empty($row['created_at']) && (empty($row['job_date_received']) || substr($row['created_at'], 0, 10) === substr($row['job_date_received'], 0, 10))) ? $row['created_at'] : ($row['job_date_received'] ?? '');
                                $computed_due = uqComputeDueDate($ts_rec_dt, $row['job_date_received'] ?? '');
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
                                <tr class="<?= trim($row_class) . $day_sep_cls ?>" id="row-<?= $row['id'] ?>" data-process="<?= h($proc_clean) ?>" data-date="<?= h($job_entry_date) ?>" data-le-date="<?= h($le_move_entry_date) ?>">
                                    <td><?= $pag_idx + 1 ?></td>
                                    <!-- LE Moved Date -->
                                    <td class="col-le-moved <?= $le_moved_cell_class ?>" style="width: 62px; min-width: 62px; max-width: 62px; white-space: nowrap;"><?= (in_array($row['le_status'], ['Completed', 'Done', 'LE & LE-QC Done', 'LE-QC Done', 'LE Done']) && !empty($row['le_moved_date'])) ? formatDate(substr($row['le_moved_date'], 0, 10), 'd M') : ($is_ts ? formatDate($job_entry_date, 'd M') : '&mdash;') ?></td>
                                    <!-- CE Moved Date -->
                                    <td style="width: 62px; min-width: 62px; max-width: 62px; white-space: nowrap;"><?= !empty($row['ce_moved_date']) ? formatDate(substr($row['ce_moved_date'], 0, 10), 'd M') : '&mdash;' ?></td>
                                    <!-- Received Date (Using PAG Creation Date) -->
                                    <td class="col-rec-date <?= $rec_date_cell_class ?>" style="width: 58px; min-width: 58px; max-width: 58px; white-space: nowrap;"><?= formatDate(substr($row['created_at'], 0, 10), 'd M') ?></td>
                                    <!-- Client -->
                                    <td><span class="fw-500"><?= h(!empty($row['team_client_name']) ? $row['team_client_name'] : ($row['client_name'] ?? 'N/A')) ?></span></td>
                                    <!-- Journals -->
                                    <td class="col-journal" style="width: 110px; min-width: 110px; max-width: 110px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="<?= h($row['journal_issue'] ?? '') ?>"><?= h($row['journal_issue'] ?? 'N/A') ?></td>
                                    <!-- Articles -->
                                    <td class="col-article" style="width: 135px; min-width: 135px; max-width: 135px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="<?= h($row['articles'] ?? '') ?>"><?= h($row['articles'] ?? 'N/A') ?></td>
                                    
                                    <!-- EQN, Pages, Images (Inline Editable) -->
                                    <td><input type="number" class="form-control form-control-sm p-1 text-center" style="width: 50px;" value="<?= h($row['eq'] ?? '0') ?>" onchange="updateInlineField(<?= $row['id'] ?>, 'eq', this.value)"></td>
                                    <?php
                                        $is_today_pages_row = ((!$is_ts && $le_move_entry_date !== '') ? $le_move_entry_date : $job_entry_date) === $current_date;
                                    ?>
                                    <td><input type="number" class="form-control form-control-sm p-1 text-center" style="width: 50px;" data-pages-input="1" data-today-pages="<?= $is_today_pages_row ? '1' : '0' ?>" value="<?= h($row['pages'] ?? '0') ?>" onchange="updateInlineField(<?= $row['id'] ?>, 'pages', this.value)"></td>
                                    <td class="text-center">
                                        <div class="d-flex flex-column align-items-center gap-1">
                                            <input type="number" class="form-control form-control-sm p-1 text-center" style="width: 50px;" value="<?= h($row['images'] ?? '0') ?>" onchange="updateInlineField(<?= $row['id'] ?>, 'images', this.value)">
                                            <input type="text" class="form-control form-control-sm p-1 text-center" style="min-width: 110px; font-size: 11px;" placeholder="Enter Path" value="<?= h($row['img_path'] ?? '') ?>" onchange="updateInlineField(<?= $row['id'] ?>, 'img_path', this.value)">
                                        </div>
                                    </td>
                                    <!-- Tables -->
                                    <?php
                                        $assigned_table = trim($row['assigned_to_table'] ?? '');
                                        $table_stat = $row['table_status'] ?? 'Need to Assign';
                                        $table_done = ($table_stat === 'Completed');
                                        $table_inprogress = (!$table_done && ($table_stat === 'In Progress'));
                                        $table_curr_status = $table_done ? 'Completed' : ($table_inprogress ? 'In Progress' : 'Need to Assign');
                                        $table_state_cls = getUqAssignCellStateClass($assigned_table, $table_curr_status);
                                    ?>
                                <td class="assignment-cell uq-assign-cell <?= $table_state_cls ?>" style="<?= getUqAssignCellInlineStyle($assigned_table, $table_curr_status) ?>" data-stage="table" data-id="<?= $row['id'] ?>" data-job-id="<?= $row['job_id'] ?>">
                                    <div class="mb-1">
                                        <input type="number" class="form-control form-control-sm p-1 text-center w-100" style="height: 22px; font-size: 11px;" placeholder="Count" value="<?= h($row['tables_count'] ?? '0') ?>" onchange="updateInlineField(<?= $row['id'] ?>, 'tables_count', this.value)">
                                    </div>
                                    <?php
                                        if (!isset($pag_pause_map)) {
                                            $pag_pause_map = loadStagePauseMap($mysqli, 'pag');
                                        }
                                    ?>
                                    <?= renderUqAssignCellInner([
                                        'assigned_user'    => $assigned_table,
                                        'status'           => $table_curr_status,
                                        'is_tl_or_subtl'   => $is_tl_or_subtl,
                                        'current_username' => $current_username,
                                        'tms'              => $ts_filter_tms,
                                        'select_class'     => 'assign-select table-select-' . $row['id'],
                                        'assign_onchange'  => "updateInlineField(" . $row['id'] . ", 'assigned_to_table', this.value, this)",
                                        'ip_onchange'      => "uqPagToggleInlineStatus(this, " . $row['id'] . ", 'table_status', 'In Progress')",
                                        'done_onchange'    => "uqPagToggleInlineStatus(this, " . $row['id'] . ", 'table_status', 'Completed')",
                                        'placeholder'      => 'Select Table TM',
                                        'completed_clean'  => true,
                                        'allow_self_assign' => true,
                                        'show_pause_btn'   => true,
                                        'is_paused'        => !empty($pag_pause_map[(int)$row['id']]['table']),
                                        'pause_onclick'    => 'uqPagTogglePause(this, ' . $row['id'] . ", 'table')",
                                    ]) ?>
                                </td>
                                    
                                    <!-- Table_FQA Column -->
                                    <?php 
                                        $assigned_table_fqa = trim($row['assigned_to_table_fqa'] ?? '');
                                        $table_fqa_stat = $row['table_fqa_status'] ?? 'Need to Assign';
                                        $table_fqa_done = in_array($table_fqa_stat, ['FQA completed', 'FQA Completed', 'Completed']);
                                        $table_fqa_inprogress = (!$table_fqa_done && in_array($table_fqa_stat, ['FQA in progress', 'FQA In Progress', 'In Progress']));
                                        $table_fqa_curr_status = $table_fqa_done ? 'Completed' : ($table_fqa_inprogress ? 'In Progress' : 'Need to Assign');
                                        $table_fqa_state_cls = getUqAssignCellStateClass($assigned_table_fqa, $table_fqa_curr_status);
                                    ?>
                                <td class="assignment-cell uq-assign-cell <?= $table_fqa_state_cls ?>" style="<?= getUqAssignCellInlineStyle($assigned_table_fqa, $table_fqa_curr_status) ?>" data-stage="table_fqa" data-id="<?= $row['id'] ?>" data-job-id="<?= $row['job_id'] ?>">
                                    <div class="mb-1">
                                        <input type="number" class="form-control form-control-sm p-1 text-center w-100" style="height: 22px; font-size: 11px;" placeholder="Count" value="<?= h($row['table_fqa_count'] ?? '0') ?>" onchange="updateInlineField(<?= $row['id'] ?>, 'table_fqa_count', this.value)">
                                    </div>
                                    <?= renderUqAssignCellInner([
                                        'assigned_user'    => $assigned_table_fqa,
                                        'status'           => $table_fqa_curr_status,
                                        'is_tl_or_subtl'   => $is_tl_or_subtl,
                                        'current_username' => $current_username,
                                        'tms'              => $ts_filter_tms,
                                        'select_class'     => 'assign-select table-fqa-select-' . $row['id'],
                                        'assign_onchange'  => "updateInlineField(" . $row['id'] . ", 'assigned_to_table_fqa', this.value, this)",
                                        'ip_onchange'      => "uqPagToggleInlineStatus(this, " . $row['id'] . ", 'table_fqa_status', 'FQA in progress')",
                                        'done_onchange'    => "uqPagToggleInlineStatus(this, " . $row['id'] . ", 'table_fqa_status', 'FQA completed')",
                                        'placeholder'      => 'Select Table FQA TM',
                                        'completed_clean'  => true,
                                        'allow_self_assign' => true,
                                        'show_pause_btn'   => true,
                                        'is_paused'        => !empty($pag_pause_map[(int)$row['id']]['table_fqa']),
                                        'pause_onclick'    => 'uqPagTogglePause(this, ' . $row['id'] . ", 'table_fqa')",
                                    ]) ?>
                                </td>
                                    
                                    <!-- Process -->
                                    <td><span class="badge bg-secondary"><?= h($row['process_name'] ?? 'N/A') ?></span></td>
                                    <!-- Remarks Dropdown (Synced with CE Remarks, after Process) -->
                                    <td>
                                        <?php
                                            $pag_rem_val = trim((string)($row['remarks'] ?? ''));
                                            if ($pag_rem_val === '' || $pag_rem_val === 'Moved') {
                                                $le_sb = trim((string)($row['le_status_button'] ?? ''));
                                                $le_rm = trim((string)($row['le_remarks'] ?? ''));
                                                $ce_rm = trim((string)($row['ce_remarks'] ?? ''));
                                                if ($le_sb !== '' && $le_sb !== 'Moved') {
                                                    $pag_rem_val = $le_sb;
                                                } elseif ($le_rm !== '' && $le_rm !== 'Moved') {
                                                    $pag_rem_val = $le_rm;
                                                } elseif ($ce_rm !== '' && $ce_rm !== 'Moved') {
                                                    $pag_rem_val = $ce_rm;
                                                } else {
                                                    $pag_rem_val = '';
                                                }
                                            }
                                            if ($pag_rem_val === 'Urgent') $pag_rem_val = 'High priority';
                                            $remarks_options = ['N/A', 'Yet to move', 'Hold', 'Chk Highlights', 'Doubt', 'Query', 'Not in server', 'Not in server ref', 'Not in server content', 'Not in server input file', 'Not in drive', 'Take drive', 'Chk', 'Query Sent', 'Query Received', 'Chk mail', 'Chk rename', 'High priority', 'Send Today', 'Client priority', 'AP team inform', 'PAG team inform', 'Update AOP', 'Invoice', 'Before 11 AM', 'Before 1 PM', 'Before 4 PM', 'Before 5 PM', 'Reference pending/Doubt', 'Reference reorder/Duplicate', 'Image take from source file', 'Chk Updated Instruction'];
                                            if ($pag_rem_val !== '' && !in_array($pag_rem_val, $remarks_options, true)) {
                                                $remarks_options[] = $pag_rem_val;
                                            }
                                        ?>
                                        <select class="form-select form-select-sm p-1" style="font-size: 11px; width: 115px;" onchange="updateInlineField(<?= $row['id'] ?>, 'remarks', this.value)">
                                            <option value="">Select</option>
                                            <?php foreach ($remarks_options as $opt): ?>
                                                <option value="<?= h($opt) ?>" <?= ($pag_rem_val === $opt) ? 'selected' : '' ?>><?= h($opt) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                    <!-- REF Status (REF/QC) -->
                                    <?php
                                        $ref_qc_user = trim((string)($row['ce_assigned_ref_qc'] ?? ''));
                                        $ref_qc_st = strtolower(trim((string)($row['ce_ref_qc_status'] ?? '')));
                                        $ref_qc_done = ($ref_qc_user !== '' && in_array($ref_qc_st, ['completed', 'done'], true));
                                        $ref_qc_name = $ref_qc_user;
                                        if ($ref_qc_done) {
                                            foreach ($tms as $tm) { if ($tm['employee_username'] == $ref_qc_user) { $ref_qc_name = $tm['employee_name']; break; } }
                                        }
                                    ?>
                                    <?= uqRenderStageStatusTd($ref_qc_done ? 'Completed' : 'N/A', $ref_qc_done, $ref_qc_done ? $ref_qc_user : '', $ref_qc_done ? $ref_qc_name : '', 'text-center') ?>

                                    <!-- FQA Status -->
                                    <?php
                                        $proc_name = strtoupper(trim(str_replace(' ', '', $row['process_name'] ?? '')));
                                        $is_direct_ts = ($proc_name === 'DIRECTTS');
                                        $is_only_ts = in_array($proc_name, ['TS', 'PAG', 'ONLYTS']) || (!$is_direct_ts && $proc_name !== '' && strpos($proc_name, 'TS') !== false && strpos($proc_name, 'CE') === false && strpos($proc_name, 'LE') === false && strpos($proc_name, 'XML') === false);
                                        $ce_moved_dt = trim((string)($row['ce_moved_date'] ?? ''));
                                        $ce_is_done = in_array($row['ce_status'] ?? '', ['Completed', 'Done']) || trim($row['ce_remarks'] ?? '') === 'Moved' || !empty($row['ce_is_moved']) || ($ce_moved_dt !== '' && $ce_moved_dt !== '0000-00-00' && $ce_moved_dt !== '0000-00-00 00:00:00');
                                        $has_ce = (strpos($proc_name, 'CE') !== false || ($is_direct_ts && $ce_is_done));
                                        $ce_user = !empty($row['ce_assigned']) ? $row['ce_assigned'] : $row['assigned_to'];
                                        $ce_name = $ce_user;
                                        foreach ($tms as $tm) { if ($tm['employee_username'] == $ce_user) { $ce_name = $tm['employee_name']; break; } }
                                        if ($is_only_ts || ($is_direct_ts && !$ce_is_done)) {
                                            $fqa_stat_label = 'N/A';
                                            $fqa_is_done = false;
                                            $ce_user = '';
                                            $ce_name = '';
                                        } elseif (!$has_ce || $ce_is_done) {
                                            $fqa_stat_label = 'Completed';
                                            $fqa_is_done = true;
                                        } elseif (!empty($row['assigned_to'])) {
                                            $fqa_stat_label = 'In Progress';
                                            $fqa_is_done = false;
                                        } else {
                                            $fqa_stat_label = 'Need to Assign';
                                            $fqa_is_done = false;
                                            $ce_user = '';
                                            $ce_name = '';
                                        }
                                    ?>
                                    <?= uqRenderStageStatusTd($fqa_stat_label, $fqa_is_done, $has_ce ? $ce_user : '', $has_ce ? $ce_name : '', 'text-center') ?>

                                    <!-- LE Status -->
                                    <?php
                                        if ($is_only_ts || $is_direct_ts) {
                                            $le_stat_label = 'N/A';
                                            $le_is_done = false;
                                            $le_user = '';
                                            $le_name = '';
                                        } else {
                                            $le_status = $row['le_status'] ?? 'Need to Assign';
                                            $le_is_done = in_array($le_status, ['Completed', 'Done', 'LE & LE-QC Done', 'LE-QC Done', 'LE Done']);
                                            $le_qc_user = trim((string)($row['le_qc_assigned'] ?? ''));
                                            $le_user = ($le_qc_user !== '') ? $le_qc_user : ($row['le_assigned'] ?? '');
                                            $le_name = $le_user;
                                            foreach ($tms as $tm) { if ($tm['employee_username'] == $le_user) { $le_name = $tm['employee_name']; break; } }
                                            $le_stat_label = $le_status;
                                        }
                                    ?>
                                    <?= uqRenderStageStatusTd($le_stat_label, $le_is_done, $le_user, $le_name, 'text-center') ?>
                                    
                                    <!-- Word Process Column -->
                                    <?php 
                                        $word_done = in_array($word_stat, ['Completed', 'W-Complete', 'ID_Complete']);
                                        $word_inprogress = (!$word_done && !empty($row['assigned_to_img']));
                                        $word_badge_cls = 'pending';
                                        if ($word_done) { $word_badge_cls = 'completed'; }
                                        elseif ($word_inprogress) { $word_badge_cls = 'in-progress'; }
                                    ?>
                                    <?php
                                        $assigned_word = trim($row['assigned_to_img'] ?? '');
                                        $word_done = in_array($word_stat, ['W-Complete', 'ID_Complete', 'Completed']);
                                        $word_inprogress = (!$word_done && in_array($word_stat, ['W-In process', 'In Progress']));
                                        $word_curr_status = $word_done ? 'Completed' : ($word_inprogress ? 'In Progress' : 'Need to Assign');
                                        $word_state_cls = getUqAssignCellStateClass($assigned_word, $word_curr_status);
                                    ?>
                                    <td class="assignment-cell uq-assign-cell <?= $word_state_cls ?>" style="<?= getUqAssignCellInlineStyle($assigned_word, $word_curr_status) ?>" data-stage="word" data-id="<?= $row['id'] ?>" data-job-id="<?= $row['job_id'] ?>">
                                        <div class="mb-1">
                                            <input type="number" class="form-control form-control-sm p-1 text-center w-100 bg-light" style="height: 22px; font-size: 11px; cursor: not-allowed;" value="1" readonly tabindex="-1">
                                        </div>
                                        <?= renderUqAssignCellInner([
                                            'assigned_user'    => $assigned_word,
                                            'status'           => $word_curr_status,
                                            'is_tl_or_subtl'   => $is_tl_or_subtl,
                                            'current_username' => $current_username,
                                            'tms'              => $ts_filter_tms,
                                            'select_class'     => 'assign-select word-select-' . $row['id'],
                                            'assign_onchange'  => 'quickAssign(' . $row['id'] . ', ' . $row['job_id'] . ", 'word', this)",
                                            'ip_onchange'      => 'uqPagToggleStatus(this, ' . $row['id'] . ", 'word', 'W-In process')",
                                            'done_onchange'    => 'uqPagToggleStatus(this, ' . $row['id'] . ", 'word', 'W-Complete')",
                                            'placeholder'      => 'Select Word TM',
                                            'completed_clean'  => true,
                                            'allow_self_assign' => true,
                                            'show_pause_btn'   => true,
                                            'is_paused'        => !empty($pag_pause_map[(int)$row['id']]['word']),
                                            'pause_onclick'    => 'uqPagTogglePause(this, ' . $row['id'] . ", 'word')",
                                        ]) ?>
                                    </td>

                                    <!-- Template Column -->
                                    <?php
                                        $assigned_template = trim($row['assigned_to_template'] ?? '');
                                        $tpl_stat = $row['template_status'] ?? 'Need to Assign';
                                        $tpl_done = ($tpl_stat === 'Completed');
                                        $tpl_inprogress = (!$tpl_done && ($tpl_stat === 'In Progress'));
                                        $tpl_curr_status = $tpl_done ? 'Completed' : ($tpl_inprogress ? 'In Progress' : 'Need to Assign');
                                        $tpl_state_cls = getUqAssignCellStateClass($assigned_template, $tpl_curr_status);
                                    ?>
                                    <td class="assignment-cell uq-assign-cell <?= $tpl_state_cls ?>" style="<?= getUqAssignCellInlineStyle($assigned_template, $tpl_curr_status) ?>" data-stage="template" data-id="<?= $row['id'] ?>" data-job-id="<?= $row['job_id'] ?>">
                                        <div class="mb-1">
                                            <input type="number" class="form-control form-control-sm p-1 text-center w-100" style="height: 22px; font-size: 11px;" placeholder="Count" value="<?= h($row['template_count'] ?? '0') ?>" onchange="updateInlineField(<?= $row['id'] ?>, 'template_count', this.value)">
                                        </div>
                                        <?= renderUqAssignCellInner([
                                            'assigned_user'    => $assigned_template,
                                            'status'           => $tpl_curr_status,
                                            'is_tl_or_subtl'   => $is_tl_or_subtl,
                                            'current_username' => $current_username,
                                            'tms'              => $ts_filter_tms,
                                            'select_class'     => 'assign-select template-select-' . $row['id'],
                                            'assign_onchange'  => 'quickAssign(' . $row['id'] . ', ' . $row['job_id'] . ", 'template', this)",
                                            'ip_onchange'      => 'uqPagToggleStatus(this, ' . $row['id'] . ", 'template', 'In Progress')",
                                            'done_onchange'    => 'uqPagToggleStatus(this, ' . $row['id'] . ", 'template', 'Completed')",
                                            'placeholder'      => 'Select Template TM',
                                            'completed_clean'  => true,
                                            'allow_self_assign' => true,
                                            'show_pause_btn'   => true,
                                            'is_paused'        => !empty($pag_pause_map[(int)$row['id']]['template']),
                                            'pause_onclick'    => 'uqPagTogglePause(this, ' . $row['id'] . ", 'template')",
                                        ]) ?>
                                    </td>

                                    <!-- PAG Assignment Column -->
                                    <?php 
                                        $assigned_pag = trim($row['assigned_to_pag'] ?? '');
                                        $pag_done = in_array($pag_stat, ['Completed']);
                                        $pag_inprogress = (!$pag_done && ($pag_stat === 'In Progress'));
                                        $pag_curr_status = $pag_done ? 'Completed' : ($pag_inprogress ? 'In Progress' : 'Need to Assign');
                                        $pag_state_cls = getUqAssignCellStateClass($assigned_pag, $pag_curr_status);
                                    ?>
                                    <td class="assignment-cell uq-assign-cell <?= $pag_state_cls ?>" style="<?= getUqAssignCellInlineStyle($assigned_pag, $pag_curr_status) ?>" data-stage="pag" data-id="<?= $row['id'] ?>" data-job-id="<?= $row['job_id'] ?>">
                                        <?= renderUqAssignCellInner([
                                            'assigned_user'    => $assigned_pag,
                                            'status'           => $pag_curr_status,
                                            'is_tl_or_subtl'   => $is_tl_or_subtl,
                                            'current_username' => $current_username,
                                            'tms'              => $ts_filter_tms,
                                            'select_class'     => 'assign-select pag-select-' . $row['id'],
                                            'assign_onchange'  => 'quickAssign(' . $row['id'] . ', ' . $row['job_id'] . ", 'pag', this)",
                                            'ip_onchange'      => 'uqPagToggleStatus(this, ' . $row['id'] . ", 'pag', 'In Progress')",
                                            'done_onchange'    => 'uqPagToggleStatus(this, ' . $row['id'] . ", 'pag', 'Completed')",
                                            'placeholder'      => 'Select TS TM',
                                            'completed_clean'  => true,
                                            'allow_self_assign' => true,
                                            'show_pause_btn'   => true,
                                            'is_paused'        => !empty($pag_pause_map[(int)$row['id']]['pag']),
                                            'pause_onclick'    => 'uqPagTogglePause(this, ' . $row['id'] . ", 'pag')",
                                        ]) ?>
                                    </td>

                                    <!-- TS_FQA Column -->
                                    <?php 
                                        $assigned_ts_fqa = trim($row['assigned_to_ts_fqa'] ?? '');
                                        $ts_fqa_stat = $row['ts_fqa_status'] ?? 'Need to Assign';
                                        $ts_fqa_done = in_array($ts_fqa_stat, ['FQA completed', 'FQA Completed', 'Completed']);
                                        $ts_fqa_inprogress = (!$ts_fqa_done && in_array($ts_fqa_stat, ['FQA in progress', 'FQA In Progress', 'In Progress', 'FQA In Process']));
                                        $ts_fqa_curr_status = $ts_fqa_done ? 'Completed' : ($ts_fqa_inprogress ? 'In Progress' : 'Need to Assign');
                                        $ts_fqa_state_cls = getUqAssignCellStateClass($assigned_ts_fqa, $ts_fqa_curr_status);
                                    ?>
                                    <td class="assignment-cell uq-assign-cell <?= $ts_fqa_state_cls ?>" style="<?= getUqAssignCellInlineStyle($assigned_ts_fqa, $ts_fqa_curr_status) ?>" data-stage="ts_fqa" data-id="<?= $row['id'] ?>" data-job-id="<?= $row['job_id'] ?>">
                                        <div class="mb-1">
                                            <input type="number" class="form-control form-control-sm p-1 text-center w-100" style="height: 22px; font-size: 11px;" placeholder="Count" value="<?= h($row['ts_fqa_count'] ?? '0') ?>" onchange="updateInlineField(<?= $row['id'] ?>, 'ts_fqa_count', this.value)">
                                        </div>
                                        <?= renderUqAssignCellInner([
                                            'assigned_user'    => $assigned_ts_fqa,
                                            'status'           => $ts_fqa_curr_status,
                                            'is_tl_or_subtl'   => $is_tl_or_subtl,
                                            'current_username' => $current_username,
                                            'tms'              => $ts_filter_tms,
                                            'select_class'     => 'assign-select ts-fqa-select-' . $row['id'],
                                            'assign_onchange'  => 'quickAssign(' . $row['id'] . ', ' . $row['job_id'] . ", 'ts_fqa', this)",
                                            'ip_onchange'      => 'uqPagToggleStatus(this, ' . $row['id'] . ", 'ts_fqa', 'FQA in progress')",
                                            'done_onchange'    => 'uqPagToggleStatus(this, ' . $row['id'] . ", 'ts_fqa', 'FQA completed')",
                                            'placeholder'      => 'Select TS FQA TM',
                                            'completed_clean'  => true,
                                            'allow_self_assign' => true,
                                            'show_pause_btn'   => true,
                                            'is_paused'        => !empty($pag_pause_map[(int)$row['id']]['ts_fqa']),
                                            'pause_onclick'    => 'uqPagTogglePause(this, ' . $row['id'] . ", 'ts_fqa')",
                                        ]) ?>
                                    </td>
                                    
                                    <!-- NOTE (Editable Text Field) -->
                                    <td>
                                        <input type="text" class="form-control form-control-sm p-1" style="min-width: 150px; font-size: 11px;" placeholder="Enter Note" value="<?= h($row['note'] ?? '') ?>" onchange="updateInlineField(<?= $row['id'] ?>, 'note', this.value)">
                                    </td>

                                    <!-- Path (Text Field) -->
                                    <td>
                                        <input type="text" class="form-control form-control-sm p-1" style="min-width: 150px; font-size: 11px;" placeholder="Enter Path" value="<?= h($row['path'] ?? '') ?>" onchange="updateInlineField(<?= $row['id'] ?>, 'path', this.value)">
                                    </td>
                                    
                                    <!-- Priority (Dropdown) -->
                                    <td>
                                        <select class="form-select form-select-sm p-1" style="min-width: 110px; font-size: 11px;" onchange="updateInlineField(<?= $row['id'] ?>, 'priority', this.value)">
                                            <option value="">Select Priority</option>
                                            <option value="Client Priority" <?= (($row['priority'] ?? '') == 'Client Priority') ? 'selected' : '' ?>>Client Priority</option>
                                            <option value="Urgent" <?= (($row['priority'] ?? '') == 'Urgent') ? 'selected' : '' ?>>Urgent</option>
                                        </select>
                                    </td>
                                    <!-- Due Date -->
                                    <td>
                                        <?php 
                                        $due = $computed_due ?: ($row['due_date'] ?? '');
                                        if ($due && $due != '0000-00-00' && $due != '0000-00-00 00:00:00'): 
                                        ?>
                                            <span class="due-date <?= $due_class ?>">
                                                <?= formatDate($due, 'd M') ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="text-muted">&mdash;</span>
                                        <?php endif; ?>
                                    </td>
                                    <!-- Moved Column with Move Button -->
                                    <td style="text-align: center; vertical-align: middle;">
                                        <button type="button" class="btn btn-sm btn-success move-btn-<?= $row['id'] ?>"
                                                style="font-size: 11px; padding: 3px 10px; font-weight: 600; border-radius: 4px;"
                                                onclick="movePagJob(<?= $row['id'] ?>)"
                                                title="Move to Next Process">
                                            <i class="fas fa-paper-plane me-1"></i> Move
                                        </button>
                                    </td>
                                    <!-- TAT Column -->
                                    <?php
                                        $pag_done = in_array($row['status'] ?? '', ['Completed', 'Done']);
                                        $end_d = $pag_done ? ($row['pag_date'] ?: $row['last_updated']) : null;
                                        $tat = getWorkingDaysWithoutSunday($row['created_at'] ?? $row['job_date_received'], $end_d);
                                        $bg = $pag_done ? 'bg-success' : ($tat > 5 ? 'bg-danger' : 'bg-warning text-dark');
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
                                <td colspan="21" class="empty-state">
                                    <i class="fas fa-check-circle"></i>
                                    <h6>No Pending TS Assignments</h6>
                                    <p class="text-muted small">All TS jobs have been assigned, completed, or are still waiting on CE to upload files.</p>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Pagination Info -->
        <?php if (!empty($pag_rows)): ?>
            <div class="row mt-3">
                <div class="col-12">
                    <div class="d-flex justify-content-between align-items-center">
                        <small class="text-muted">
                            <i class="fas fa-list me-1"></i> Showing <?= count($pag_rows) ?> ready job(s)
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
        
        // Show loading overlay
        function showLoading() { document.getElementById('loadingOverlay').classList.add('active'); }
        function hideLoading() { document.getElementById('loadingOverlay').classList.remove('active'); }

        // Scroll Position Preservation
        function saveScrollPositions() {
            const tableResp = document.querySelector('.table-responsive');
            if (tableResp) {
                sessionStorage.setItem('tl_pag_assign_table_x', tableResp.scrollLeft);
                sessionStorage.setItem('tl_pag_assign_table_y', tableResp.scrollTop);
            }
            sessionStorage.setItem('tl_pag_assign_win_x', window.scrollX || 0);
            sessionStorage.setItem('tl_pag_assign_win_y', window.scrollY || 0);
        }

        function restoreScrollPositions() {
            const tableX = sessionStorage.getItem('tl_pag_assign_table_x');
            const tableY = sessionStorage.getItem('tl_pag_assign_table_y');
            const winX = sessionStorage.getItem('tl_pag_assign_win_x');
            const winY = sessionStorage.getItem('tl_pag_assign_win_y');
            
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
                    sessionStorage.setItem('tl_pag_assign_table_x', tableResp.scrollLeft);
                }, { passive: true });
            }
        });
        window.addEventListener('beforeunload', saveScrollPositions);

        // Status Update Function
        function movePagJob(pagId) {
            showLoading();
            fetch('pag_assign_tm.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'ajax=move_pag&pag_id=' + pagId
            })
            .then(response => response.json())
            .then(data => {
                hideLoading();
                if (data.success) {
                    showNotification('success', 'Job moved to next process!');
                    setTimeout(() => { window.location.reload(); }, 500);
                } else {
                    showNotification('danger', data.message || 'Cannot move job.');
                }
            })
            .catch(error => {
                hideLoading();
                console.error('Error:', error);
                showNotification('danger', 'Network error while moving job.');
            });
        }

        function uqPagTogglePause(btn, pagId, stage) {
            if (!btn) return;
            btn.disabled = true;
            fetch('pag_assign_tm.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'ajax=toggle_pause&pag_id=' + pagId + '&stage=' + encodeURIComponent(stage)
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

        function uqPagToggleStatus(chk, pagId, type, targetStatus) {
            const cell = chk.closest('td.uq-assign-cell');
            const prevState = uqGetCellPrevState(cell);
            const pauseBtn = cell ? cell.querySelector('.uq-btn-pause') : null;
            if (chk.checked && targetStatus !== 'In Progress' && targetStatus !== 'W-In process' && targetStatus !== 'FQA in progress' && pauseBtn && pauseBtn.getAttribute('data-paused') === '1') {
                chk.checked = false;
                showNotification('warning', 'Task is paused. Please resume it first before marking as Completed.');
                return;
            }
            let newStatus = targetStatus;
            let uiState = 'Assigned';

            if (targetStatus === 'In Progress' || targetStatus === 'W-In process' || targetStatus === 'FQA in progress') {
                if (chk.checked) {
                    newStatus = targetStatus;
                    uiState = 'In Progress';
                } else {
                    newStatus = 'Need to Assign';
                    uiState = 'Assigned';
                }
            } else {
                if (chk.checked) {
                    newStatus = targetStatus;
                    uiState = 'Completed';
                } else {
                    newStatus = (type === 'word') ? 'W-In process' : ((type === 'ts_fqa') ? 'FQA in progress' : 'In Progress');
                    uiState = 'In Progress';
                }
            }

            if (uiState === 'Completed' && type === 'pag') {
                const row = document.getElementById('row-' + pagId);
                if (row) {
                    const tblCell = row.querySelector('td[data-stage="table"]');
                    const wordCell = row.querySelector('td[data-stage="word"]');
                    const tblDone = tblCell && tblCell.classList.contains('uq-state-completed');
                    const wordDone = wordCell && wordCell.classList.contains('uq-state-completed');
                    if (!tblDone || !wordDone) {
                        showNotification('danger', 'Please complete both Tables and Word Process before marking TS as Completed!');
                        uqSyncCheckboxesFromState(cell, prevState);
                        return;
                    }
                }
            }

            uqSyncCheckboxesFromState(cell, uiState);
            const ipChk = cell ? cell.querySelector('.uq-chk-ip') : null;
            const doneChk = cell ? cell.querySelector('.uq-chk-done') : null;
            if (ipChk) ipChk.disabled = true;
            if (doneChk) doneChk.disabled = true;

            fetch('pag_assign_tm.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'ajax=update_status&pag_id=' + pagId + '&type=' + encodeURIComponent(type) + '&status=' + encodeURIComponent(newStatus)
            })
            .then(response => response.json())
            .then(data => {
                if (ipChk) ipChk.disabled = false;
                if (doneChk) doneChk.disabled = false;
                if (data.success) {
                    showNotification('success', 'Status updated successfully!');
                    if (uiState === 'Completed' && cell) {
                        const nameEl = cell.querySelector('.uq-tm-name');
                        const displayName = nameEl ? nameEl.textContent.trim() : '';
                        const sel = cell.querySelector('.uq-assign-dropdown-wrap select');
                        const memberId = sel ? (sel.getAttribute('data-assigned') || sel.value || '').trim() : '';
                        const isTlOrSubtl = <?= $is_tl_or_subtl ? 'true' : 'false' ?>;
                        uqSetCompletedCleanView(cell, displayName, memberId, isTlOrSubtl);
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
                    showNotification('danger', 'Error updating status: ' + (data.message || ''));
                }
            }).catch(error => {
                if (ipChk) ipChk.disabled = false;
                if (doneChk) doneChk.disabled = false;
                uqSyncCheckboxesFromState(cell, prevState);
                console.error('Error:', error);
            });
        }

        function uqPagToggleInlineStatus(chk, pagId, field, targetStatus) {
            const cell = chk.closest('td.uq-assign-cell');
            const prevState = uqGetCellPrevState(cell);
            const pauseBtn = cell ? cell.querySelector('.uq-btn-pause') : null;
            if (chk.checked && targetStatus !== 'In Progress' && targetStatus !== 'FQA in progress' && pauseBtn && pauseBtn.getAttribute('data-paused') === '1') {
                chk.checked = false;
                showNotification('warning', 'Task is paused. Please resume it first before marking as Completed.');
                return;
            }
            let newStatus = targetStatus;
            let uiState = 'Assigned';

            if (targetStatus === 'In Progress' || targetStatus === 'FQA in progress') {
                if (chk.checked) {
                    newStatus = targetStatus;
                    uiState = 'In Progress';
                } else {
                    newStatus = 'Need to Assign';
                    uiState = 'Assigned';
                }
            } else {
                if (chk.checked) {
                    newStatus = targetStatus;
                    uiState = 'Completed';
                } else {
                    newStatus = (field === 'table_fqa_status') ? 'FQA in progress' : 'In Progress';
                    uiState = 'In Progress';
                }
            }

            uqSyncCheckboxesFromState(cell, uiState);
            const ipChk = cell ? cell.querySelector('.uq-chk-ip') : null;
            const doneChk = cell ? cell.querySelector('.uq-chk-done') : null;
            if (ipChk) ipChk.disabled = true;
            if (doneChk) doneChk.disabled = true;

            fetch('pag_assign_tm.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'ajax=inline_edit&pag_id=' + pagId + '&field=' + encodeURIComponent(field) + '&value=' + encodeURIComponent(newStatus)
            })
            .then(response => response.json())
            .then(data => {
                if (ipChk) ipChk.disabled = false;
                if (doneChk) doneChk.disabled = false;
                if (data.success) {
                    showNotification('success', 'Updated successfully!');
                    if (uiState === 'Completed' && cell) {
                        const nameEl = cell.querySelector('.uq-tm-name');
                        const displayName = nameEl ? nameEl.textContent.trim() : '';
                        const sel = cell.querySelector('.uq-assign-dropdown-wrap select');
                        const memberId = sel ? (sel.getAttribute('data-assigned') || sel.value || '').trim() : '';
                        const isTlOrSubtl = <?= $is_tl_or_subtl ? 'true' : 'false' ?>;
                        uqSetCompletedCleanView(cell, displayName, memberId, isTlOrSubtl);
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

        function updateStatus(pagId, type, newStatus, selectElement = null) {
            const select = selectElement || (typeof event !== 'undefined' ? event.target : null);
            const prevValue = select ? (select.getAttribute('data-prev') || select.value) : '';

            if (newStatus === 'Completed' || newStatus === 'W-Complete' || newStatus === 'ID_Complete' || newStatus === 'FQA Completed') {
                let row = document.getElementById('row-' + pagId);
                if (row) {
                    // Check if Tables and Word Process are Completed before allowing TS (pag) Completed
                    if (type === 'pag') {
                        let tableSelect = row.querySelector('select[onchange*="table_status"]');
                        let wordSelect = row.querySelector('select[onchange*="\'word\'"]');
                        
                        let tableDone = tableSelect ? (tableSelect.value === 'Completed') : false;
                        let wordDone = wordSelect ? ['Completed', 'W-Complete', 'ID_Complete'].includes(wordSelect.value) : false;

                        if (!tableDone || !wordDone) {
                            showNotification('danger', 'Please complete both Tables and Word Process before marking TS as Completed!');
                            if (select) { select.value = prevValue; }
                            return;
                        }
                    }

                    let startTitle = (type === 'pag') ? 'PAG Start' : ((type === 'ts_fqa') ? 'FQA Start' : 'Word Start');
                    let endTitle = (type === 'pag') ? 'PAG End' : ((type === 'ts_fqa') ? 'FQA End' : 'Word End');
                    let startInput = row.querySelector('input[title="' + startTitle + '"]');
                    let endInput = row.querySelector('input[title="' + endTitle + '"]');
                    if (startInput && endInput) {
                        if (!startInput.value || !endInput.value) {
                            showNotification('danger', 'Please enter both Start Time and End Time before marking as Completed!');
                            if (select) { select.value = prevValue; }
                            return; 
                        }
                    }
                }
            }
            showLoading();
            fetch('pag_assign_tm.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'ajax=update_status&pag_id=' + pagId + '&type=' + encodeURIComponent(type) + '&status=' + encodeURIComponent(newStatus)
            })
            .then(response => response.json())
            .then(data => {
                hideLoading();
                if (data.success) {
                    showNotification('success', 'Status updated successfully!');
                    if (select) { select.setAttribute('data-prev', newStatus); }
                    setTimeout(() => { window.location.reload(); }, 500);
                } else { 
                    showNotification('danger', 'Error updating status: ' + (data.message || '')); 
                    if (select) { select.value = prevValue; }
                }
            }).catch(error => { 
                hideLoading(); console.error('Error:', error); 
                if (select) { select.value = prevValue; }
            });
        }

        // Inline Field Editor (For Time and Counts)
        function updateInlineField(pagId, field, value, element = null) {
            if (field === 'assigned_to_table' || field === 'assigned_to_table_fqa') {
                const isTlOrSubtl = <?= $is_tl_or_subtl ? 'true' : 'false' ?>;
                const currentUsername = <?= json_encode($current_username) ?>;
                const assignedVal = element ? (element.getAttribute('data-assigned') || '').trim() : '';
                if (!isTlOrSubtl) {
                    if (assignedVal !== '') {
                        showNotification('warning', 'Only SubTL and Team Lead have access to reassign members.');
                        if (element) element.value = assignedVal;
                        return;
                    }
                    if (value && value !== currentUsername) {
                        showNotification('warning', 'Only SubTL and Team Lead have access to assign to other members.');
                        if (element) element.value = '';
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
            fetch('pag_assign_tm.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'ajax=inline_edit&pag_id=' + pagId + '&field=' + encodeURIComponent(field) + '&value=' + encodeURIComponent(value)
            })
            .then(response => response.json())
            .then(data => {
                hideLoading();
                if (data.success) { 
                    showNotification('success', 'Updated successfully!');
                    if (field === 'pages') {
                        const totalEl = document.getElementById('totalPagesCardValue');
                        if (totalEl) {
                            let sumPages = 0;
                            document.querySelectorAll('input[data-pages-input="1"][data-today-pages="1"]').forEach(inp => {
                                sumPages += Math.max(0, parseInt(inp.value, 10) || 0);
                            });
                            totalEl.textContent = sumPages.toLocaleString();
                        }
                    } 
                    if ((field === 'assigned_to_table' || field === 'assigned_to_table_fqa') && element) {
                        element.setAttribute('data-assigned', value);
                        element.setAttribute('data-previous', value);
                        const cell = element.closest('td.uq-assign-cell');
                        if (cell) {
                            if (!value) {
                                uqResetCellToUnassigned(cell);
                            } else {
                                const selectedOpt = element.options[element.selectedIndex];
                                const tmName = selectedOpt ? (selectedOpt.textContent || value).trim() : value;
                                const isTlOrSubtl = <?= $is_tl_or_subtl ? 'true' : 'false' ?>;
                                const currSt = uqGetCellPrevState(cell);
                                const nextSt = (currSt === 'Need to Assign') ? 'Assigned' : currSt;
                                const ipVal = (field === 'assigned_to_table_fqa') ? 'FQA in progress' : 'In Progress';
                                const doneVal = (field === 'assigned_to_table_fqa') ? 'FQA completed' : 'Completed';
                                const statusField = (field === 'assigned_to_table_fqa') ? 'table_fqa_status' : 'table_status';
                                const stKey = (field === 'assigned_to_table_fqa') ? 'table_fqa' : 'table';
                                uqOnMemberAssigned(
                                    cell,
                                    value,
                                    tmName,
                                    isTlOrSubtl,
                                    nextSt,
                                    `uqPagToggleInlineStatus(this, ${pagId}, '${statusField}', '${ipVal}')`,
                                    `uqPagToggleInlineStatus(this, ${pagId}, '${statusField}', '${doneVal}')`,
                                    true,
                                    `uqPagTogglePause(this, ${pagId}, '${stKey}')`
                                );
                            }
                        }
                    }
                } else { 
                    showNotification('danger', 'Update failed: ' + (data.message || 'Unknown error')); 
                    if ((field === 'assigned_to_table' || field === 'assigned_to_table_fqa') && element) {
                        element.value = element.getAttribute('data-assigned') || '';
                    }
                }
            }).catch(error => { 
                hideLoading(); 
                console.error('Error:', error); 
                if ((field === 'assigned_to_table' || field === 'assigned_to_table_fqa') && element) {
                    element.value = element.getAttribute('data-assigned') || '';
                }
            });
        }
        
        // Quick assign function
        function quickAssign(pagId, jobId, type, selectElement) {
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
            const tmName = selectedOption.getAttribute('data-name') || selectedValue;
            const typeLabel = type === 'pag' ? 'TS' : (type === 'ts_fqa' ? 'TS_FQA' : (type === 'template' ? 'Template' : 'Word Process'));
            
            showLoading();
            selectElement.disabled = true;
            
            // Send AJAX
            fetch('?', { // Self-posting
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'ajax=quick_assign&pag_id=' + encodeURIComponent(pagId) + '&job_id=' + encodeURIComponent(jobId) + '&type=' + encodeURIComponent(type) + '&assigned_to=' + encodeURIComponent(selectedValue)
            })
            .then(response => response.json())
            .then(data => {
                hideLoading();
                selectElement.disabled = false;
                
                if (data.success) {
                    showNotification('success', selectedValue ? `${typeLabel} assigned to ${tmName} successfully!` : `${typeLabel} unassigned successfully!`);
                    selectElement.setAttribute('data-assigned', selectedValue);
                    selectElement.setAttribute('data-previous', selectedValue);
                    if (selectedValue) {
                        document.getElementById('row-' + pagId).classList.add('assigned');
                    }
                    const cell = selectElement.closest('td.uq-assign-cell');
                    if (cell) {
                        if (!selectedValue) {
                            uqResetCellToUnassigned(cell);
                        } else {
                            const currSt = uqGetCellPrevState(cell);
                            const nextSt = (currSt === 'Need to Assign') ? 'Assigned' : currSt;
                            const ipVal = (type === 'word') ? 'W-In process' : ((type === 'ts_fqa') ? 'FQA in progress' : 'In Progress');
                            const doneVal = (type === 'word') ? 'W-Complete' : ((type === 'ts_fqa') ? 'FQA completed' : 'Completed');
                            uqOnMemberAssigned(
                                cell,
                                selectedValue,
                                tmName,
                                isTlOrSubtl,
                                nextSt,
                                `uqPagToggleStatus(this, ${pagId}, '${type}', '${ipVal}')`,
                                `uqPagToggleStatus(this, ${pagId}, '${type}', '${doneVal}')`,
                                true,
                                `uqPagTogglePause(this, ${pagId}, '${type}')`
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
                hideLoading();
                selectElement.disabled = false;
                showNotification('danger', 'Network error. Please try again.');
                console.error('Error:', error);
                selectElement.value = assignedVal || '';
                selectElement.setAttribute('data-previous', assignedVal || '');
            });
        }
    </script>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    // Check and highlight purple rows based on local system time (2 PM: Light Purple, 4 PM: Dark Purple)
    function updatePurpleRows() {
        const now = new Date();
        const curHours = now.getHours();
        const curMinutes = now.getMinutes();
        const curTime = (curHours < 10 ? '0' : '') + curHours + ':' + (curMinutes < 10 ? '0' : '') + curMinutes;
        const curDate = now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0') + '-' + String(now.getDate()).padStart(2, '0');
        
        document.querySelectorAll('tbody tr[data-date]').forEach(function(row) {
            const jobDate = row.getAttribute('data-date') || curDate;
            const leDate = row.getAttribute('data-le-date') || '';
            const procClean = (row.getAttribute('data-process') || '').toUpperCase().replace(/\s+/g, '');
            const isCeTs = procClean.includes('CE+TS') || procClean.includes('CE+PAG');
            const isTs = !isCeTs && (procClean.includes('TS') || procClean.includes('PAG'));

            row.classList.remove('row-light-purple', 'row-dark-purple', 'row-purple');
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
                leCell.style.removeProperty('background-color');
                if (isCeTs && leDate !== '' && (leDate < curDate || (leDate === curDate && curTime >= '16:00'))) {
                    leCell.classList.add('cell-dark-purple');
                    leCell.style.setProperty('background-color', '#d8b4fe', 'important');
                }
            }
        });
    }
    updatePurpleRows();
    setInterval(updatePurpleRows, 30000);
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
</body>
</html>