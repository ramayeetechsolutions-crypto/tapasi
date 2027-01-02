<?php
// Start a session if one is not already active
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$current_user_id = $_SESSION['uid'] ?? 0;
$current_username = $_SESSION['username'] ?? '';
$role_name = $_SESSION['role_name'] ?? '';
if (isset($_SESSION['uid'])) $exeid = $_SESSION['uid'];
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

// Release session lock early to allow parallel AJAX requests without blocking
session_write_close();

ini_set('display_errors', (isset($_POST['ajax']) || isset($_GET['ajax'])) ? 0 : 1);
ini_set('display_startup_errors', (isset($_POST['ajax']) || isset($_GET['ajax'])) ? 0 : 1);
error_reporting(E_ALL);

require 'db.php';
require_once __DIR__ . '/../stage_pause_helper.php';

// Ensure ce_stage_pauses table exists for SubTL CE Assign pause/resume tracking
$mysqli->query("CREATE TABLE IF NOT EXISTS ce_stage_pauses (
    ce_id INT NOT NULL,
    stage VARCHAR(20) NOT NULL,
    is_paused TINYINT(1) NOT NULL DEFAULT 0,
    paused_at DATETIME NULL DEFAULT NULL,
    total_paused_seconds INT NOT NULL DEFAULT 0,
    started_at DATETIME NULL DEFAULT NULL,
    ended_at DATETIME NULL DEFAULT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (ce_id, stage)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Ensure journal & issue columns exist in jobs table
$check_j_col = $mysqli->query("SHOW COLUMNS FROM jobs LIKE 'journal'");
if ($check_j_col && $check_j_col->num_rows == 0) {
    $mysqli->query("ALTER TABLE jobs ADD COLUMN journal VARCHAR(255) NULL DEFAULT NULL AFTER client_id");
}
$check_i_col = $mysqli->query("SHOW COLUMNS FROM jobs LIKE 'issue'");
if ($check_i_col && $check_i_col->num_rows == 0) {
    $mysqli->query("ALTER TABLE jobs ADD COLUMN issue VARCHAR(255) NULL DEFAULT NULL AFTER journal");
}

// Auto-add is_moved column to ce table & migrate old 'Moved' remarks safely
$check_moved_col = $mysqli->query("SHOW COLUMNS FROM ce LIKE 'is_moved'");
if ($check_moved_col && $check_moved_col->num_rows == 0) {
    $mysqli->query("ALTER TABLE ce ADD COLUMN is_moved TINYINT(1) DEFAULT 0");
    $mysqli->query("UPDATE ce SET is_moved = 1, remarks = 'Moved' WHERE TRIM(COALESCE(remarks, '')) = 'Moved'");
}

// Auto-add fqa_count column to ce table
$check_fqa_count_col = $mysqli->query("SHOW COLUMNS FROM ce LIKE 'fqa_count'");
if ($check_fqa_count_col && $check_fqa_count_col->num_rows == 0) {
    $mysqli->query("ALTER TABLE ce ADD COLUMN fqa_count VARCHAR(50) NULL DEFAULT '0' AFTER ref");
}

// Auto-add completion date columns for independent stage points
foreach (['ce_comp_date', 'ref_comp_date', 'fqa_comp_date', 'rework_comp_date', 'ref_qc_comp_date'] as $col) {
    $chk = $mysqli->query("SHOW COLUMNS FROM ce LIKE '$col'");
    if ($chk && $chk->num_rows == 0) {
        $mysqli->query("ALTER TABLE ce ADD COLUMN $col DATE NULL DEFAULT NULL");
    }
}

// Auto-add independent stage status & rework columns to ce table if not exists
$check_stage_cols = [
    'ce_status' => "VARCHAR(50) DEFAULT 'Need to Assign'",
    'ref_status' => "VARCHAR(50) DEFAULT 'Need to Assign'",
    'fqa_status' => "VARCHAR(50) DEFAULT 'Need to Assign'",
    'rework_assigned_to' => "VARCHAR(100) NULL DEFAULT NULL",
    'rework_status' => "VARCHAR(50) DEFAULT 'Need to Assign'",
    'rework_count' => "VARCHAR(50) NULL DEFAULT '0'",
    'rework_start_time' => "TIME NULL DEFAULT NULL",
    'rework_end_time' => "TIME NULL DEFAULT NULL",
    'assigned_to_ref_qc' => "VARCHAR(100) NULL DEFAULT NULL",
    'ref_qc_status' => "VARCHAR(50) DEFAULT 'Need to Assign'",
    'ref_qc_start_time' => "TIME NULL DEFAULT NULL",
    'ref_qc_end_time' => "TIME NULL DEFAULT NULL"
];
foreach ($check_stage_cols as $sc => $sdef) {
    $chk_sc = $mysqli->query("SHOW COLUMNS FROM ce LIKE '$sc'");
    if ($chk_sc && $chk_sc->num_rows == 0) {
        $mysqli->query("ALTER TABLE ce ADD COLUMN $sc $sdef");
    }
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

function getCeStats($mysqli) {
    $sql = "SELECT 
                COUNT(*) as total,
                SUM(CASE 
                    WHEN (ce.status IS NULL OR ce.status NOT IN ('Completed', 'Done'))
                     AND (
                         ce.status IN ('Need to Assign', 'Pending', '') OR ce.status IS NULL
                         OR ce.assigned_to_content IS NULL OR TRIM(ce.assigned_to_content) = ''
                         OR ce.assigned_to_img IS NULL OR TRIM(ce.assigned_to_img) = ''
                         OR j.assigned_to IS NULL OR TRIM(j.assigned_to) = ''
                         OR NOT EXISTS (SELECT 1 FROM employee_master em WHERE em.employee_username = j.assigned_to)
                     )
                    THEN 1 ELSE 0 
                END) as need_assign,
                SUM(CASE WHEN ce.status IN ('In Progress', 'CE Done', 'REF Done', 'CE & REF Done') THEN 1 ELSE 0 END) as in_progress,
                SUM(CASE WHEN ce.assigned_to_content IS NOT NULL AND TRIM(ce.assigned_to_content) != '' THEN 1 ELSE 0 END) as content_assigned,
                SUM(CASE WHEN ce.assigned_to_img IS NOT NULL AND TRIM(ce.assigned_to_img) != '' THEN 1 ELSE 0 END) as images_assigned
            FROM ce 
            LEFT JOIN jobs j ON ce.job_id = j.job_id
            WHERE (ce.is_moved = 0 OR ce.is_moved IS NULL)
            AND TRIM(COALESCE(ce.remarks, '')) != 'Moved'
            AND (ce.status IS NULL OR ce.status NOT IN ('Completed', 'Done') OR DATE(COALESCE(j.job_date, ce.created_at)) >= '2026-10-01')";
    $res = $mysqli->query($sql);
    return $res ? $res->fetch_assoc() : ['total' => 0, 'need_assign' => 0, 'in_progress' => 0, 'content_assigned' => 0, 'images_assigned' => 0];
}

// ==========================================
// FAST AJAX HANDLERS (Execute without loading full page queries)
// ==========================================

// --- 0. Pause / Resume Stage AJAX (SubTL only) ---
if (isset($_POST['ajax']) && $_POST['ajax'] == 'toggle_pause') {
    header('Content-Type: application/json');
    $ce_id = (int)($_POST['ce_id'] ?? 0);
    $stage = trim((string)($_POST['stage'] ?? ''));
    if ($ce_id <= 0 || !in_array($stage, ['ce', 'ref', 'fqa', 'rework'], true)) {
        echo json_encode(['success' => false, 'message' => 'Invalid stage or CE ID.']);
        exit;
    }

    $chk_p = $mysqli->prepare("SELECT is_paused, paused_at, total_paused_seconds FROM ce_stage_pauses WHERE ce_id = ? AND stage = ?");
    $chk_p->bind_param("is", $ce_id, $stage);
    $chk_p->execute();
    $p_row = $chk_p->get_result()->fetch_assoc();
    $chk_p->close();

    if ($p_row && (int)$p_row['is_paused'] === 1) {
        // Resume: accumulate paused duration
        $upd_p = $mysqli->prepare("UPDATE ce_stage_pauses
                                   SET total_paused_seconds = total_paused_seconds + GREATEST(0, COALESCE(TIMESTAMPDIFF(SECOND, paused_at, NOW()), 0)),
                                       is_paused = 0,
                                       paused_at = NULL
                                   WHERE ce_id = ? AND stage = ?");
        $upd_p->bind_param("is", $ce_id, $stage);
        $ok = $upd_p->execute();
        $upd_p->close();
        echo json_encode(['success' => $ok, 'is_paused' => 0]);
    } else {
        // Pause: record paused_at = NOW()
        $ins_p = $mysqli->prepare("INSERT INTO ce_stage_pauses (ce_id, stage, is_paused, paused_at, total_paused_seconds, started_at)
                                   VALUES (?, ?, 1, NOW(), 0, NOW())
                                   ON DUPLICATE KEY UPDATE is_paused = 1, paused_at = NOW(), started_at = COALESCE(started_at, NOW())");
        $ins_p->bind_param("is", $ce_id, $stage);
        $ok = $ins_p->execute();
        $ins_p->close();
        echo json_encode(['success' => $ok, 'is_paused' => 1]);
    }
    exit;
}

// --- 1. Status Update AJAX ---
if (isset($_POST['ajax']) && $_POST['ajax'] == 'update_status') {
    header('Content-Type: application/json');
    $ce_id = (int)$_POST['ce_id'];
    $target_type = $_POST['type'] ?? 'ce';
    $new_status = trim($_POST['status']);

    // Handle Rework status independently without altering composite ce.status
    if ($target_type === 'rework') {
        $rw_chk = $mysqli->prepare("SELECT rework_assigned_to FROM ce WHERE id = ?");
        $rw_chk->bind_param("i", $ce_id);
        $rw_chk->execute();
        $rw_row = $rw_chk->get_result()->fetch_assoc();
        $rw_chk->close();
        if ($new_status === 'Completed' && empty(trim($rw_row['rework_assigned_to'] ?? ''))) {
            echo json_encode(['success' => false, 'message' => 'Please assign a Rework TM before marking Rework Assignment as Completed.']);
            exit;
        }
        if ($new_status === 'Completed') {
            $p_chk = $mysqli->prepare("SELECT is_paused FROM ce_stage_pauses WHERE ce_id = ? AND stage = 'rework'");
            $p_chk->bind_param("i", $ce_id);
            $p_chk->execute();
            $p_r = $p_chk->get_result()->fetch_assoc();
            $p_chk->close();
            if ($p_r && (int)$p_r['is_paused'] === 1) {
                echo json_encode(['success' => false, 'message' => 'Please resume the task before marking it as Completed.']);
                exit;
            }
        }
        $rw_date_sql = ($new_status === 'Completed') ? "rework_comp_date = CURDATE(), " : "rework_comp_date = NULL, ";
        if ($new_status === 'In Progress') {
            $rw_time_sql = "rework_start_time = COALESCE(NULLIF(rework_start_time, '00:00:00'), CURTIME()), rework_end_time = NULL, ";
        } elseif ($new_status === 'Completed') {
            $rw_time_sql = "rework_start_time = COALESCE(NULLIF(rework_start_time, '00:00:00'), CURTIME()), rework_end_time = CURTIME(), ";
        } else {
            $rw_time_sql = "rework_start_time = NULL, rework_end_time = NULL, ";
        }
        $rw_upd = $mysqli->prepare("UPDATE ce SET rework_status = ?, {$rw_date_sql} {$rw_time_sql} last_updated = NOW() WHERE id = ?");
        $rw_upd->bind_param("si", $new_status, $ce_id);
        if ($rw_upd->execute()) {
            if ($new_status === 'In Progress') {
                $mysqli->query("INSERT INTO ce_stage_pauses (ce_id, stage, started_at, ended_at) VALUES ($ce_id, 'rework', NOW(), NULL) ON DUPLICATE KEY UPDATE started_at = COALESCE(started_at, NOW()), ended_at = NULL");
            } elseif ($new_status === 'Completed') {
                $mysqli->query("INSERT INTO ce_stage_pauses (ce_id, stage, started_at, ended_at) VALUES ($ce_id, 'rework', NOW(), NOW()) ON DUPLICATE KEY UPDATE started_at = COALESCE(started_at, NOW()), ended_at = NOW()");
            } else {
                $mysqli->query("DELETE FROM ce_stage_pauses WHERE ce_id = $ce_id AND stage = 'rework'");
            }
            echo json_encode(['success' => true, 'new_status' => $new_status, 'type' => 'rework', 'stats' => getCeStats($mysqli)]);
        } else {
            echo json_encode(['success' => false, 'message' => $mysqli->error]);
        }
        $rw_upd->close();
        exit;
    }

    if ($target_type === 'ref_qc') {
        $rqc_chk = $mysqli->prepare("SELECT assigned_to_ref_qc FROM ce WHERE id = ?");
        $rqc_chk->bind_param("i", $ce_id);
        $rqc_chk->execute();
        $rqc_row = $rqc_chk->get_result()->fetch_assoc();
        $rqc_chk->close();
        if ($new_status === 'Completed' && empty(trim($rqc_row['assigned_to_ref_qc'] ?? ''))) {
            echo json_encode(['success' => false, 'message' => 'Please assign a REF/QC TM before marking REF/QC as Completed.']);
            exit;
        }
        if ($new_status === 'Completed' && isStagePaused($mysqli, 'ce', $ce_id, 'ref_qc')) {
            echo json_encode(['success' => false, 'message' => 'Please resume the task before marking it as Completed.']);
            exit;
        }
        $rqc_date_sql = ($new_status === 'Completed') ? "ref_qc_comp_date = CURDATE(), " : "ref_qc_comp_date = NULL, ";
        if ($new_status === 'In Progress') {
            $rqc_time_sql = "ref_qc_start_time = COALESCE(NULLIF(ref_qc_start_time, '00:00:00'), CURTIME()), ref_qc_end_time = NULL, ";
        } elseif ($new_status === 'Completed') {
            $rqc_time_sql = "ref_qc_start_time = COALESCE(NULLIF(ref_qc_start_time, '00:00:00'), CURTIME()), ref_qc_end_time = CURTIME(), ";
        } else {
            $rqc_time_sql = "ref_qc_start_time = NULL, ref_qc_end_time = NULL, ";
        }
        $rqc_upd = $mysqli->prepare("UPDATE ce SET ref_qc_status = ?, {$rqc_date_sql} {$rqc_time_sql} last_updated = NOW() WHERE id = ?");
        $rqc_upd->bind_param("si", $new_status, $ce_id);
        if ($rqc_upd->execute()) {
            syncStagePauseLifecycle($mysqli, 'ce', $ce_id, 'ref_qc', $new_status);
            echo json_encode(['success' => true, 'new_status' => $new_status, 'type' => 'ref_qc', 'stats' => getCeStats($mysqli)]);
        } else {
            echo json_encode(['success' => false, 'message' => $mysqli->error]);
        }
        $rqc_upd->close();
        exit;
    }

    // Fetch current status, stage statuses, assigned TMs, and times
    $get_stat = $mysqli->prepare("SELECT ce.status, ce.ce_status, ce.ref_status, ce.fqa_status, ce.assigned_to_content, ce.assigned_to_img, j.assigned_to AS fqa_tm, ce.ce_start_time, ce.ce_end_time, ce.ref_start_time, ce.ref_end_time, ce.fqa_start_time, ce.fqa_end_time FROM ce LEFT JOIN jobs j ON ce.job_id = j.job_id WHERE ce.id = ?");
    $get_stat->bind_param("i", $ce_id);
    $get_stat->execute();
    $curr_data = $get_stat->get_result()->fetch_assoc();
    $curr_status = $curr_data['status'] ?? '';
    $curr_ce_status = $curr_data['ce_status'] ?? '';
    $curr_ref_status = $curr_data['ref_status'] ?? '';
    $curr_fqa_status = $curr_data['fqa_status'] ?? '';
    $get_stat->close();

    // Fallbacks if columns were newly added
    if (empty($curr_ce_status)) {
        if (in_array($curr_status, ['CE Done', 'CE & REF Done']) || ($curr_status === 'Completed' && !empty($curr_data['assigned_to_content']))) {
            $curr_ce_status = 'Completed';
        } elseif (!empty($curr_data['assigned_to_content'])) {
            $curr_ce_status = 'In Progress';
        } else {
            $curr_ce_status = 'Need to Assign';
        }
    }
    if (empty($curr_ref_status)) {
        if (in_array($curr_status, ['REF Done', 'CE & REF Done']) || ($curr_status === 'Completed' && !empty($curr_data['assigned_to_img']) && !empty($curr_data['ref_start_time']))) {
            $curr_ref_status = 'Completed';
        } elseif (!empty($curr_data['assigned_to_img'])) {
            $curr_ref_status = 'In Progress';
        } else {
            $curr_ref_status = 'Need to Assign';
        }
    }
    if (empty($curr_fqa_status)) {
        $curr_fqa_status = ($curr_status === 'Completed') ? 'Completed' : (!empty($curr_data['fqa_tm']) ? 'In Progress' : 'Need to Assign');
    }

    // Mandatory TM Validation for 'Completed' Status (Start/End times are auto-recorded)
    if ($new_status === 'Completed') {
        $p_chk = $mysqli->prepare("SELECT is_paused FROM ce_stage_pauses WHERE ce_id = ? AND stage = ?");
        $p_chk->bind_param("is", $ce_id, $target_type);
        $p_chk->execute();
        $p_r = $p_chk->get_result()->fetch_assoc();
        $p_chk->close();
        if ($p_r && (int)$p_r['is_paused'] === 1) {
            echo json_encode(['success' => false, 'message' => 'Please resume the task before marking it as Completed.']);
            exit;
        }
        if ($target_type === 'ce') {
            if (empty(trim($curr_data['assigned_to_content'] ?? ''))) {
                echo json_encode(['success' => false, 'message' => 'Please assign a Content TM before marking CE Assignment as Completed.']);
                exit;
            }
        } elseif ($target_type === 'ref') {
            if (empty(trim($curr_data['assigned_to_img'] ?? ''))) {
                echo json_encode(['success' => false, 'message' => 'Please assign a REF TM before marking REF Assignment as Completed.']);
                exit;
            }
        } elseif ($target_type === 'fqa') {
            $fqa_tm = trim($curr_data['fqa_tm'] ?? '');
            $fqa_assigned = false;
            if (!empty($fqa_tm) && !in_array($fqa_tm, ['T.G. Bragadeeshwaran', 'TL- TPS004', 'TL- TPS032', 'TL- TPS002', 'TL- TPS005', 'TL'])) {
                $emp_chk = $mysqli->prepare("SELECT 1 FROM employee_master WHERE employee_username = ? OR employee_name = ? LIMIT 1");
                if ($emp_chk) {
                    $emp_chk->bind_param("ss", $fqa_tm, $fqa_tm);
                    $emp_chk->execute();
                    $fqa_assigned = ($emp_chk->get_result()->num_rows > 0);
                    $emp_chk->close();
                }
            }
            if (!$fqa_assigned) {
                echo json_encode(['success' => false, 'message' => 'Please assign an FQA TM before marking FQA Assignment as Completed.']);
                exit;
            }
        }
    }

    // Update target stage status independently
    if ($target_type === 'ce') {
        $curr_ce_status = $new_status;
    } elseif ($target_type === 'ref') {
        $curr_ref_status = $new_status;
    } elseif ($target_type === 'fqa') {
        $curr_fqa_status = $new_status;
    }

    // Set individual completion dates and automatic start/end times
    $date_updates = "";
    $time_updates = "";
    if ($target_type === 'ce') {
        $date_updates = ($new_status === 'Completed') 
            ? "ce_comp_date = CURDATE(), ce_date = COALESCE(ce_date, CURDATE()), " 
            : "ce_comp_date = NULL, ";
        if ($new_status === 'In Progress') {
            $time_updates = "ce_start_time = COALESCE(NULLIF(ce_start_time, '00:00:00'), CURTIME()), ce_end_time = NULL, ";
        } elseif ($new_status === 'Completed') {
            $time_updates = "ce_start_time = COALESCE(NULLIF(ce_start_time, '00:00:00'), CURTIME()), ce_end_time = CURTIME(), ";
        } else {
            $time_updates = "ce_start_time = NULL, ce_end_time = NULL, ";
        }
    } elseif ($target_type === 'ref') {
        $date_updates = ($new_status === 'Completed') 
            ? "ref_comp_date = CURDATE(), " 
            : "ref_comp_date = NULL, ";
        if ($new_status === 'In Progress') {
            $time_updates = "ref_start_time = COALESCE(NULLIF(ref_start_time, '00:00:00'), CURTIME()), ref_end_time = NULL, ";
        } elseif ($new_status === 'Completed') {
            $time_updates = "ref_start_time = COALESCE(NULLIF(ref_start_time, '00:00:00'), CURTIME()), ref_end_time = CURTIME(), ";
        } else {
            $time_updates = "ref_start_time = NULL, ref_end_time = NULL, ";
        }
    } elseif ($target_type === 'fqa') {
        $date_updates = ($new_status === 'Completed') 
            ? "fqa_comp_date = CURDATE(), ce_date = COALESCE(ce_date, CURDATE()), " 
            : "fqa_comp_date = NULL, ";
        if ($new_status === 'In Progress') {
            $time_updates = "fqa_start_time = COALESCE(NULLIF(fqa_start_time, '00:00:00'), CURTIME()), fqa_end_time = NULL, ";
        } elseif ($new_status === 'Completed') {
            $time_updates = "fqa_start_time = COALESCE(NULLIF(fqa_start_time, '00:00:00'), CURTIME()), fqa_end_time = CURTIME(), ";
        } else {
            $time_updates = "fqa_start_time = NULL, fqa_end_time = NULL, ";
        }
    }

    // Compute composite ce.status for backwards compatibility with downstream modules
    if ($curr_fqa_status === 'Completed') {
        $db_status = 'Completed';
    } elseif ($curr_ce_status === 'Completed' && $curr_ref_status === 'Completed') {
        $db_status = 'CE & REF Done';
    } elseif ($curr_ce_status === 'Completed') {
        $db_status = 'CE Done';
    } elseif ($curr_ref_status === 'Completed') {
        $db_status = 'REF Done';
    } elseif ($curr_ce_status === 'In Progress' || $curr_ref_status === 'In Progress' || $curr_fqa_status === 'In Progress') {
        $db_status = 'In Progress';
    } else {
        $db_status = 'Need to Assign';
    }

    $update_query = "UPDATE ce SET status = ?, ce_status = ?, ref_status = ?, fqa_status = ?, {$date_updates} {$time_updates} last_updated = NOW() WHERE id = ?";
    $stmt = $mysqli->prepare($update_query);
    $stmt->bind_param("ssssi", $db_status, $curr_ce_status, $curr_ref_status, $curr_fqa_status, $ce_id);
    if ($stmt->execute()) {
        $safe_stage = $mysqli->real_escape_string($target_type);
        if ($new_status === 'In Progress') {
            $mysqli->query("INSERT INTO ce_stage_pauses (ce_id, stage, started_at, ended_at) VALUES ($ce_id, '$safe_stage', NOW(), NULL) ON DUPLICATE KEY UPDATE started_at = COALESCE(started_at, NOW()), ended_at = NULL");
        } elseif ($new_status === 'Completed') {
            $mysqli->query("INSERT INTO ce_stage_pauses (ce_id, stage, started_at, ended_at) VALUES ($ce_id, '$safe_stage', NOW(), NOW()) ON DUPLICATE KEY UPDATE started_at = COALESCE(started_at, NOW()), ended_at = NOW()");
        } else {
            $mysqli->query("DELETE FROM ce_stage_pauses WHERE ce_id = $ce_id AND stage = '$safe_stage'");
        }
        echo json_encode([
            'success' => true, 
            'status' => $db_status, 
            'new_status' => $new_status, 
            'ce_status' => $curr_ce_status,
            'ref_status' => $curr_ref_status,
            'fqa_status' => $curr_fqa_status,
            'type' => $target_type, 
            'stats' => getCeStats($mysqli)
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => $mysqli->error]);
    }
    $stmt->close();
    exit;
}

// --- 2. Inline Edit AJAX (For Counts & Time) ---
if (isset($_POST['ajax']) && $_POST['ajax'] == 'inline_edit') {
    header('Content-Type: application/json');
    $ce_id = (int)$_POST['ce_id'];
    $field = $_POST['field'];
    $val = trim($_POST['value']);
    
    // Allowed fields for security
    $allowed_fields = ['eq', 'images', 'tables_count', 'ref', 'fqa_count', 'rework_count', 'ce_start_time', 'ce_end_time', 'ref_start_time', 'ref_end_time', 'fqa_start_time', 'fqa_end_time', 'word_count', 'remarks', 'priority'];
    if (in_array($field, $allowed_fields)) {
        // Validation for 'Moved': FQA must be Completed, and either CE or REF must be Completed before moving!
        if ($field === 'remarks' && $val === 'Moved') {
            $check_stmt = $mysqli->prepare("SELECT ce.status, ce.ce_status, ce.ref_status, ce.fqa_status, ce.assigned_to_content, ce.assigned_to_img, j.assigned_to as fqa_tm, ce.ce_start_time, ce.ce_end_time, ce.ref_start_time, ce.ref_end_time, ce.fqa_start_time, ce.fqa_end_time FROM ce LEFT JOIN jobs j ON ce.job_id = j.job_id WHERE ce.id = ?");
            $check_stmt->bind_param("i", $ce_id);
            $check_stmt->execute();
            $check_row = $check_stmt->get_result()->fetch_assoc();
            $check_stmt->close();

            $fqa_user = trim($check_row['fqa_tm'] ?? '');
            $fqa_assigned = false;
            if (!empty($fqa_user) && !in_array($fqa_user, ['T.G. Bragadeeshwaran', 'TL- TPS004', 'TL- TPS032', 'TL- TPS002', 'TL- TPS005', 'TL'])) {
                $emp_chk = $mysqli->prepare("SELECT 1 FROM employee_master WHERE employee_username = ? OR employee_name = ? LIMIT 1");
                if ($emp_chk) {
                    $emp_chk->bind_param("ss", $fqa_user, $fqa_user);
                    $emp_chk->execute();
                    $fqa_assigned = ($emp_chk->get_result()->num_rows > 0);
                    $emp_chk->close();
                }
            }

            $fqa_completed = (($check_row['fqa_status'] ?? '') === 'Completed' || $check_row['status'] === 'Completed');
            $fqa_has_times = (!empty($check_row['fqa_start_time']) && !empty($check_row['fqa_end_time']));
            $fqa_ok = ($fqa_assigned && $fqa_completed && $fqa_has_times);

            $ce_assigned = !empty(trim($check_row['assigned_to_content'] ?? ''));
            $ce_completed = (($check_row['ce_status'] ?? '') === 'Completed' || in_array($check_row['status'], ['CE Done', 'CE & REF Done', 'Completed']));
            $ce_has_times = (!empty($check_row['ce_start_time']) && !empty($check_row['ce_end_time']));
            $ce_ok = ($ce_assigned && $ce_completed && $ce_has_times);

            $ref_assigned = !empty(trim($check_row['assigned_to_img'] ?? ''));
            $ref_completed = (($check_row['ref_status'] ?? '') === 'Completed' || in_array($check_row['status'], ['REF Done', 'CE & REF Done']));
            $ref_has_times = (!empty($check_row['ref_start_time']) && !empty($check_row['ref_end_time']));
            $ref_ok = ($ref_assigned && $ref_completed && $ref_has_times);

            $ce_in_process = (!$ce_completed && ($ce_assigned || ($check_row['ce_status'] ?? '') === 'In Progress'));
            $ref_in_process = (!$ref_completed && ($ref_assigned || ($check_row['ref_status'] ?? '') === 'In Progress'));

            $is_client_crx = (strtoupper(str_replace(' ', '', $check_row['job_process_name'] ?? $check_row['process'] ?? '')) === 'CLIENT-CRX');
    $crx_any_completed = ($ce_completed || $ref_completed || $fqa_completed || ($check_row['ref_qc_status'] ?? '') === 'Completed' || ($check_row['rework_status'] ?? '') === 'Completed');

    if ($is_client_crx) {
        if (!$crx_any_completed) {
            echo json_encode(['success' => false, 'message' => 'Please complete at least one stage before moving Client-CRX.']);
            exit;
        }
    } elseif (!$fqa_ok || $ce_in_process || $ref_in_process) {
                echo json_encode([
                    'success' => false, 
                    'message' => 'Cannot move! FQA must be Completed, and any in-process CE or REF Assignment must be Completed before moving.'
                ]);
                exit;
            }
        }

        if ($val === '') {
            $stmt = $mysqli->prepare("UPDATE ce SET $field = NULL, last_updated = NOW() WHERE id = ?");
            $stmt->bind_param("i", $ce_id);
        } else {
            $stmt = $mysqli->prepare("UPDATE ce SET $field = ?, last_updated = NOW() WHERE id = ?");
            $stmt->bind_param("si", $val, $ce_id);
        }
        if ($stmt->execute()) {
            // Sync Query / Query Sent / Query Received remarks to queries table (UQ team only)
            if ($field === 'remarks' && in_array(strtolower($val), ['query', 'query sent', 'query received'], true)) {
                require_once __DIR__ . '/../query_sync_helper.php';
                $q_job_stmt = $mysqli->prepare("SELECT j.job_date, COALESCE(NULLIF(c.team_client_name,''), c.client_name) AS client_name, j.journal_issue, j.article FROM ce JOIN jobs j ON ce.job_id = j.job_id LEFT JOIN client_master c ON j.client_id = c.client_id WHERE ce.id = ?");
                $q_job = null;
                if ($q_job_stmt) {
                    $q_job_stmt->bind_param("i", $ce_id);
                    $q_job_stmt->execute();
                    $q_job = $q_job_stmt->get_result()->fetch_assoc();
                    $q_job_stmt->close();
                }
                syncUqRemarkToQueries(
                    $mysqli,
                    'ce:' . $ce_id,
                    $val,
                    (string)($q_job['job_date'] ?? ''),
                    (string)($q_job['client_name'] ?? ''),
                    (string)($q_job['journal_issue'] ?? ''),
                    (string)($q_job['article'] ?? ''),
                    $ce_id
                );
            }
            // Also sync counts to jobs table so report page & downstream modules see the update
            $job_field_map = [
                'word_count'   => 'word_count',
                'ref'          => 'ref',
                'eq'           => 'equations',
                'images'       => 'images',
                'tables_count' => 'tables'
            ];
            if (isset($job_field_map[$field])) {
                $j_col = $job_field_map[$field];
                $upd_job = $mysqli->prepare("UPDATE jobs SET $j_col = ? WHERE job_id = (SELECT job_id FROM ce WHERE id = ?)");
                if ($upd_job) {
                    $j_val = ($val === '') ? NULL : $val;
                    $upd_job->bind_param("si", $j_val, $ce_id);
                    $upd_job->execute();
                    $upd_job->close();
                }
            }
            if ($field === 'fqa_count') {
                $upd_le_wc = $mysqli->prepare("UPDATE le SET word_count = ? WHERE job_id = (SELECT job_id FROM ce WHERE id = ?)");
                if ($upd_le_wc) {
                    $fqa_wc_val = (int)$val;
                    $upd_le_wc->bind_param("ii", $fqa_wc_val, $ce_id);
                    $upd_le_wc->execute();
                    $upd_le_wc->close();
                }
            }
            echo json_encode(['success' => true, 'stats' => getCeStats($mysqli)]);
        } else {
            echo json_encode(['success' => false, 'message' => $mysqli->error]);
        }
        $stmt->close();
    } else {
        echo json_encode(['success' => false, 'message' => 'Invalid field update']);
    }
    exit;
}

// --- 2B. Move CE Job AJAX (Triggered by Move Button) ---
if (isset($_POST['ajax']) && $_POST['ajax'] == 'move_ce') {
    header('Content-Type: application/json');
    $ce_id = (int)$_POST['ce_id'];

    // Validation: FQA must be Completed, and either CE or REF must be Completed before moving (Client-CRX is independent)
    $check_stmt = $mysqli->prepare("SELECT ce.process, jm.job_name AS job_process_name, ce.status, ce.ce_status, ce.ref_status, ce.fqa_status, ce.ref_qc_status, ce.rework_status, ce.assigned_to_content, ce.assigned_to_img, j.assigned_to as fqa_tm, ce.ce_start_time, ce.ce_end_time, ce.ref_start_time, ce.ref_end_time, ce.fqa_start_time, ce.fqa_end_time FROM ce LEFT JOIN jobs j ON ce.job_id = j.job_id LEFT JOIN job_master jm ON j.process_id = jm.job_id WHERE ce.id = ?");
    $check_stmt->bind_param("i", $ce_id);
    $check_stmt->execute();
    $check_row = $check_stmt->get_result()->fetch_assoc();
    $check_stmt->close();

    if (!$check_row) {
        echo json_encode(['success' => false, 'message' => 'CE record not found.']);
        exit;
    }

    $fqa_user = trim($check_row['fqa_tm'] ?? '');
    $fqa_assigned = false;
    if (!empty($fqa_user) && !in_array($fqa_user, ['T.G. Bragadeeshwaran', 'TL- TPS004', 'TL- TPS032', 'TL- TPS002', 'TL- TPS005', 'TL'])) {
        $emp_chk = $mysqli->prepare("SELECT 1 FROM employee_master WHERE employee_username = ? OR employee_name = ? LIMIT 1");
        if ($emp_chk) {
            $emp_chk->bind_param("ss", $fqa_user, $fqa_user);
            $emp_chk->execute();
            $fqa_assigned = ($emp_chk->get_result()->num_rows > 0);
            $emp_chk->close();
        }
    }

    $fqa_completed = (($check_row['fqa_status'] ?? '') === 'Completed' || $check_row['status'] === 'Completed');
    $fqa_has_times = (!empty($check_row['fqa_start_time']) && !empty($check_row['fqa_end_time']));
    $fqa_ok = ($fqa_assigned && $fqa_completed && $fqa_has_times);

    $ce_assigned = !empty(trim($check_row['assigned_to_content'] ?? ''));
    $ce_completed = (($check_row['ce_status'] ?? '') === 'Completed' || in_array($check_row['status'], ['CE Done', 'CE & REF Done', 'Completed']));
    $ce_has_times = (!empty($check_row['ce_start_time']) && !empty($check_row['ce_end_time']));
    $ce_ok = ($ce_assigned && $ce_completed && $ce_has_times);

    $ref_assigned = !empty(trim($check_row['assigned_to_img'] ?? ''));
    $ref_completed = (($check_row['ref_status'] ?? '') === 'Completed' || in_array($check_row['status'], ['REF Done', 'CE & REF Done']));
    $ref_has_times = (!empty($check_row['ref_start_time']) && !empty($check_row['ref_end_time']));
    $ref_ok = ($ref_assigned && $ref_completed && $ref_has_times);

    $ce_in_process = (!$ce_completed && ($ce_assigned || ($check_row['ce_status'] ?? '') === 'In Progress'));
    $ref_in_process = (!$ref_completed && ($ref_assigned || ($check_row['ref_status'] ?? '') === 'In Progress'));

    $is_client_crx = (strtoupper(str_replace(' ', '', $check_row['job_process_name'] ?? $check_row['process'] ?? '')) === 'CLIENT-CRX');
    $crx_any_completed = ($ce_completed || $ref_completed || $fqa_completed || ($check_row['ref_qc_status'] ?? '') === 'Completed' || ($check_row['rework_status'] ?? '') === 'Completed');

    if ($is_client_crx) {
        if (!$crx_any_completed) {
            echo json_encode(['success' => false, 'message' => 'Please complete at least one stage before moving Client-CRX.']);
            exit;
        }
    } elseif (!$fqa_ok || $ce_in_process || $ref_in_process) {
        echo json_encode([
            'success' => false, 
            'message' => 'Cannot move! FQA must be Completed, and any in-process CE or REF Assignment must be Completed before moving.'
        ]);
        exit;
    }

    $stmt = $mysqli->prepare("UPDATE ce SET is_moved = 1, last_updated = NOW() WHERE id = ?");
    $stmt->bind_param("i", $ce_id);
    if ($stmt->execute()) {
        // Carry forward CE remarks, priority & FQA count (to LE word_count) on move
        $ce_info_stmt = $mysqli->prepare("SELECT job_id, remarks, priority, fqa_count FROM ce WHERE id = ?");
        if ($ce_info_stmt) {
            $ce_info_stmt->bind_param("i", $ce_id);
            $ce_info_stmt->execute();
            $ce_info = $ce_info_stmt->get_result()->fetch_assoc();
            $ce_info_stmt->close();
            $jid = (int)($ce_info['job_id'] ?? 0);
            $ce_rem = trim((string)($ce_info['remarks'] ?? ''));
            if ($ce_rem === 'Moved') $ce_rem = '';
            $ce_pri = trim((string)($ce_info['priority'] ?? ''));
            $ce_fqa_cnt = (int)($ce_info['fqa_count'] ?? 0);
            if ($jid > 0) {
                $le_chk = $mysqli->query("SELECT id FROM le WHERE job_id = $jid LIMIT 1");
                if ($le_chk && $le_chk->num_rows > 0) {
                    $u_le = $mysqli->prepare("UPDATE le SET status_button = COALESCE(NULLIF(?, ''), status_button), remarks = COALESCE(NULLIF(?, ''), remarks), priority = COALESCE(NULLIF(?, ''), priority), word_count = ? WHERE job_id = ?");
                    if ($u_le) { $u_le->bind_param("sssii", $ce_rem, $ce_rem, $ce_pri, $ce_fqa_cnt, $jid); $u_le->execute(); $u_le->close(); }
                } elseif ($ce_rem !== '' || $ce_pri !== '') {
                    $pag_chk = $mysqli->query("SELECT id FROM pag WHERE job_id = $jid LIMIT 1");
                    if ($pag_chk && $pag_chk->num_rows > 0) {
                        $u_pag = $mysqli->prepare("UPDATE pag SET remarks = COALESCE(NULLIF(?, ''), remarks), priority = COALESCE(NULLIF(?, ''), priority) WHERE job_id = ?");
                        if ($u_pag) { $u_pag->bind_param("ssi", $ce_rem, $ce_pri, $jid); $u_pag->execute(); $u_pag->close(); }
                    } elseif ($ce_pri !== '') {
                        $u_qc = $mysqli->prepare("UPDATE qc SET priority = COALESCE(NULLIF(?, ''), priority) WHERE job_id = ?");
                        if ($u_qc) { $u_qc->bind_param("si", $ce_pri, $jid); $u_qc->execute(); $u_qc->close(); }
                    }
                }
            }
        }
        echo json_encode(['success' => true, 'stats' => getCeStats($mysqli)]);
    } else {
        echo json_encode(['success' => false, 'message' => $mysqli->error]);
    }
    $stmt->close();
    exit;
}

// --- 3. Quick Assign AJAX ---
if (isset($_POST['ajax']) && $_POST['ajax'] == 'quick_assign') {
    header('Content-Type: application/json');
    
    $ce_id = (int)$_POST['ce_id'];
    $job_id = (int)$_POST['job_id'];
    $type = $_POST['type'] ?? ''; // 'content', 'images', or 'fqa'
    $assigned_to = trim($_POST['assigned_to'] ?? '');
    
    $response = ['success' => false, 'message' => ''];
    
    try {
        if (!in_array($type, ['content', 'images', 'fqa', 'rework', 'ref_qc'])) { throw new Exception('Invalid assignment type'); }
        if ($assigned_to === '' && !$is_tl_or_subtl) {
            echo json_encode(['success' => false, 'message' => 'Only SubTL and Team Lead have access to unassign members.']);
            exit;
        }
        
        // Fetch CE record, real job_id, and current assignments
        $get_ce = $mysqli->prepare("SELECT ce.id, ce.job_id, ce.status, ce.assigned_to_content, ce.assigned_to_img, ce.rework_assigned_to, ce.assigned_to_ref_qc, j.assigned_to AS fqa_tm FROM ce LEFT JOIN jobs j ON ce.job_id = j.job_id WHERE ce.id = ?");
        $get_ce->bind_param("i", $ce_id);
        $get_ce->execute();
        $res = $get_ce->get_result();
        if ($res->num_rows == 0) throw new Exception('CE record not found');
        $ce_row = $res->fetch_assoc();
        $real_job_id = (int)$ce_row['job_id'];
        $current_status = $ce_row['status'];
        $get_ce->close();

        // Determine currently assigned TM for this type
        $already_assigned = '';
        if ($type === 'content') {
            $already_assigned = trim($ce_row['assigned_to_content'] ?? '');
        } elseif ($type === 'images') {
            $already_assigned = trim($ce_row['assigned_to_img'] ?? '');
        } elseif ($type === 'rework') {
            $already_assigned = trim($ce_row['rework_assigned_to'] ?? '');
        } elseif ($type === 'ref_qc') {
            $already_assigned = trim($ce_row['assigned_to_ref_qc'] ?? '');
        } elseif ($type === 'fqa') {
            $raw_fqa = trim($ce_row['fqa_tm'] ?? '');
            if (!in_array($raw_fqa, ['T.G. Bragadeeshwaran', 'TL- TPS004', 'TL- TPS032', 'TL- TPS002', 'TL- TPS005', 'TL'])) {
                $already_assigned = $raw_fqa;
            }
        }

        // Permission check for Executive
        if (!$is_tl_or_subtl) {
            if (!empty($already_assigned)) {
                echo json_encode(['success' => false, 'message' => 'Only SubTL and Team Lead have access to reassign members.']);
                exit;
            }
            if ($assigned_to !== $current_username) {
                echo json_encode(['success' => false, 'message' => 'Only SubTL and Team Lead have access to assign to other members.']);
                exit;
            }
        }

        $mysqli->begin_transaction();

        // Target field in CE table (keep stage status as Assigned/Need to Assign until In Progress checkbox is ticked)
        if ($assigned_to === '') {
            if ($type == 'content') {
                $update_ce = "UPDATE ce SET assigned_to_content = NULL, ce_status = 'Need to Assign', ce_start_time = NULL, ce_end_time = NULL, ce_comp_date = NULL, last_updated = NOW() WHERE id = ?";
            } elseif ($type == 'images') {
                $update_ce = "UPDATE ce SET assigned_to_img = NULL, ref_status = 'Need to Assign', ref_start_time = NULL, ref_end_time = NULL, ref_comp_date = NULL, last_updated = NOW() WHERE id = ?";
            } elseif ($type == 'rework') {
                $update_ce = "UPDATE ce SET rework_assigned_to = NULL, rework_status = 'Need to Assign', rework_start_time = NULL, rework_end_time = NULL, rework_comp_date = NULL, last_updated = NOW() WHERE id = ?";
            } elseif ($type == 'ref_qc') {
                $update_ce = "UPDATE ce SET assigned_to_ref_qc = NULL, ref_qc_status = 'Need to Assign', ref_qc_start_time = NULL, ref_qc_end_time = NULL, ref_qc_comp_date = NULL, last_updated = NOW() WHERE id = ?";
            } else {
                $update_ce = "UPDATE ce SET fqa_status = 'Need to Assign', fqa_start_time = NULL, fqa_end_time = NULL, fqa_comp_date = NULL, last_updated = NOW() WHERE id = ?";
            }
            $stmt = $mysqli->prepare($update_ce);
            $stmt->bind_param("i", $ce_id);
        } elseif ($type == 'content') {
            $update_ce = "UPDATE ce SET assigned_to_content = ?, ce_status = COALESCE(NULLIF(ce_status, ''), 'Need to Assign'), last_updated = NOW() WHERE id = ?";
            $stmt = $mysqli->prepare($update_ce);
            $stmt->bind_param("si", $assigned_to, $ce_id);
        } elseif ($type == 'images') {
            $update_ce = "UPDATE ce SET assigned_to_img = ?, ref_status = COALESCE(NULLIF(ref_status, ''), 'Need to Assign'), last_updated = NOW() WHERE id = ?";
            $stmt = $mysqli->prepare($update_ce);
            $stmt->bind_param("si", $assigned_to, $ce_id);
        } elseif ($type == 'rework') {
            $update_ce = "UPDATE ce SET rework_assigned_to = ?, rework_status = COALESCE(NULLIF(rework_status, ''), 'Need to Assign'), last_updated = NOW() WHERE id = ?";
            $stmt = $mysqli->prepare($update_ce);
            $stmt->bind_param("si", $assigned_to, $ce_id);
        } elseif ($type == 'ref_qc') {
            $update_ce = "UPDATE ce SET assigned_to_ref_qc = ?, ref_qc_status = COALESCE(NULLIF(ref_qc_status, ''), 'Need to Assign'), last_updated = NOW() WHERE id = ?";
            $stmt = $mysqli->prepare($update_ce);
            $stmt->bind_param("si", $assigned_to, $ce_id);
        } elseif ($type == 'fqa') {
            $update_ce = "UPDATE ce SET fqa_status = COALESCE(NULLIF(fqa_status, ''), 'Need to Assign'), last_updated = NOW() WHERE id = ?";
            $stmt = $mysqli->prepare($update_ce);
            $stmt->bind_param("i", $ce_id);
        }

        if (!$stmt->execute()) {
            throw new Exception('Error updating CE: ' . $stmt->error);
        }
        $stmt->close();
        
        // Update jobs table
        if ($real_job_id > 0) {
            if ($type == 'content') {
                $stmt2 = $mysqli->prepare("UPDATE jobs SET assigned_ce = NULLIF(?, ''), due_date_ce = DATE_ADD(NOW(), INTERVAL 1 DAY) WHERE job_id = ?");
            } elseif ($type == 'images') {
                $stmt2 = $mysqli->prepare("UPDATE jobs SET assigned_le = NULLIF(?, ''), due_date_le = DATE_ADD(NOW(), INTERVAL 2 DAY) WHERE job_id = ?");
            } elseif ($type == 'fqa') {
                $stmt2 = $mysqli->prepare("UPDATE jobs SET assigned_to = NULLIF(?, ''), due_date_qc = DATE_ADD(NOW(), INTERVAL 2 DAY) WHERE job_id = ?");
            }
            if (isset($stmt2) && $stmt2) {
                $stmt2->bind_param("si", $assigned_to, $real_job_id);
                $stmt2->execute();
                $stmt2->close();
            }
        }
        
        $mysqli->commit();
        $response['success'] = true;
        $response['stats'] = getCeStats($mysqli);
        
        $stmt_name = $mysqli->prepare("SELECT employee_name FROM employee_master WHERE employee_username = ? LIMIT 1");
        if ($stmt_name) {
            $stmt_name->bind_param("s", $assigned_to);
            $stmt_name->execute();
            $res_name = $stmt_name->get_result();
            if ($row_name = $res_name->fetch_assoc()) {
                $response['tm_name'] = $row_name['employee_name'];
            }
            $stmt_name->close();
        }
    } catch (Exception $e) {
        $mysqli->rollback();
        $response['message'] = $e->getMessage();
    }
    
    echo json_encode($response);
    exit;
}

// ==========================================
// FULL PAGE DATA INITIALIZATION
// ==========================================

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
$tms = [];
$tm_query = "SELECT em.employee_id, em.employee_username, em.employee_name, em.user_role_id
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
$res_tms = $mysqli->query($tm_query);
if ($res_tms) {
    while ($tm = $res_tms->fetch_assoc()) {
        $tms[] = $tm;
    }
}

// Only CE team members for filter section dropdowns
$ce_filter_tms = [];
$res_ce_filter = $mysqli->query("SELECT em.employee_id, em.employee_username, em.employee_name 
                                FROM employee_master em 
                                WHERE (em.reporting_manager LIKE '%Bragadeeshwaran%' OR em.reporting_manager = 'T.G. Bragadeeshwaran') 
                                  AND em.status = 'Active' 
AND (
                                      EXISTS (
                                          SELECT 1 FROM process_master pm
                                          WHERE pm.process_name IN ('CE', 'Front Matter-CE', 'Content-CE', 'Equation-CE', 'Table-CE', 'Image-CE', 'Reference-CE', 'FQA-CE', 'CE-REF')
                                            AND FIND_IN_SET(pm.process_id, REPLACE(em.process, ' ', '')) > 0
                                      )
                                  )
                                ORDER BY em.employee_name ASC");
if ($res_ce_filter) {
    while ($tm = $res_ce_filter->fetch_assoc()) {
        $ce_filter_tms[] = $tm;
    }
}

$fetchCeProcessTms = function($process_names) use ($mysqli) {
    $list = [];
    $in = "'" . implode("','", array_map([$mysqli, 'real_escape_string'], $process_names)) . "'";
    $q = "SELECT em.employee_id, em.employee_username, em.employee_name
          FROM employee_master em
          WHERE (em.reporting_manager LIKE '%Bragadeeshwaran%' OR em.reporting_manager = 'T.G. Bragadeeshwaran')
            AND em.status = 'Active'
            AND EXISTS (
                SELECT 1 FROM process_master pm
                WHERE pm.process_name IN ($in)
                  AND FIND_IN_SET(pm.process_id, REPLACE(em.process, ' ', '')) > 0
            )
          ORDER BY em.employee_name ASC";
    $r = $mysqli->query($q);
    if ($r) {
        while ($row_tm = $r->fetch_assoc()) {
            $list[] = $row_tm;
        }
    }
    return $list;
};
$ce_only_tms = $fetchCeProcessTms(['CE', 'Front Matter-CE', 'Content-CE', 'Equation-CE', 'Table-CE', 'Image-CE']);
$ce_ref_tms  = $fetchCeProcessTms(['Reference-CE', 'CE-REF']);
$ce_fqa_tms  = $fetchCeProcessTms(['FQA-CE']);
$ce_ref_qc_tms = $fetchCeProcessTms(['REF/QC']);

// Handle regular form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'assign_tm') {
    $ce_id = (int)$_POST['ce_id'];
    $job_id = (int)$_POST['job_id'];
    $assigned_to_content = trim($_POST['assigned_to_content'] ?? '');
    $assigned_to_img = trim($_POST['assigned_to_img'] ?? '');
    $ce_date = $_POST['ce_date'] ?: date('Y-m-d');
    $notes = trim($_POST['notes'] ?? '');
    
    // Start transaction
    $mysqli->begin_transaction();
    
    try {
        // Update ce table with assignment
        $update_ce = "UPDATE ce SET 
                      assigned_to_content = ?,
                      assigned_to_img = ?,
                      status = CASE 
                          WHEN ? != '' OR ? != '' THEN 'In Progress'
                          ELSE status
                      END,
                      ce_date = ?,
                      last_updated = NOW()
                      WHERE id = ?";
        
        $stmt = $mysqli->prepare($update_ce);
        if (!$stmt) {
            throw new Exception('Error preparing statement: ' . $mysqli->error);
        }
        
        $stmt->bind_param("sssssi", $assigned_to_content, $assigned_to_img, $assigned_to_content, $assigned_to_img, $ce_date, $ce_id);
        
        if (!$stmt->execute()) {
            throw new Exception('Error executing update: ' . $stmt->error);
        }
        
        $stmt->close();
        
        // Update jobs table with assigned_ce (using content assignee as primary)
      /*  if (!empty($assigned_to_content)) {
            $update_jobs = "UPDATE jobs SET 
                            assigned_ce = ?,
                            due_date_ce = DATE_ADD(NOW(), INTERVAL 1 DAY)
                            WHERE job_id = ?";
            
            $stmt2 = $mysqli->prepare($update_jobs);
            if ($stmt2) {
                $stmt2->bind_param("si", $assigned_to_content, $job_id);
                $stmt2->execute();
                $stmt2->close();
            }
        }*/
        
            // Update jobs table assigned fields
        if (!empty($assigned_to_content)) {
            $update_jobs = "UPDATE jobs SET 
                            assigned_ce = ?,
                            due_date_ce = DATE_ADD(NOW(), INTERVAL 1 DAY)
                            WHERE job_id = ?";
            $stmt2 = $mysqli->prepare($update_jobs);
            if ($stmt2) {
                $stmt2->bind_param("si", $assigned_to_content, $job_id);
                $stmt2->execute();
                $stmt2->close();
            }
        }
        if (!empty($assigned_to_img)) {
            $update_jobs3 = "UPDATE jobs SET 
                             assigned_le = ?,
                             due_date_le = DATE_ADD(NOW(), INTERVAL 2 DAY)
                             WHERE job_id = ?";
            $stmt3 = $mysqli->prepare($update_jobs3);
            if ($stmt3) {
                $stmt3->bind_param("si", $assigned_to_img, $job_id);
                $stmt3->execute();
                $stmt3->close();
            }
        }


        // Commit transaction
        $mysqli->commit();
        
        $msg = "Job assigned successfully";
        $type = "success";
        
    } catch (Exception $e) {
        // Rollback transaction on error
        $mysqli->rollback();
        $msg = "Error assigning job: " . $e->getMessage();
        $type = "danger";
    }
    
    header("Location: ce_assign_tm.php?msg=" . urlencode($msg) . "&type=" . $type);
    exit;
}

// Get filter parameters
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$status_filter = isset($_GET['status']) ? trim($_GET['status']) : '';
$content_tm_filter = isset($_GET['content_tm']) ? trim($_GET['content_tm']) : '';
$images_tm_filter = isset($_GET['images_tm']) ? trim($_GET['images_tm']) : '';
$from_date = isset($_GET['from_date']) ? trim($_GET['from_date']) : '';
$to_date = isset($_GET['to_date']) ? trim($_GET['to_date']) : '';
$sort = isset($_GET['sort']) ? trim($_GET['sort']) : 'ce.created_at';
$dir = isset($_GET['dir']) && strtoupper($_GET['dir']) == 'ASC' ? 'ASC' : 'DESC';

// Build the query: Show Pending jobs OR recent jobs that are not yet 'Moved'
$where_conditions = [
    "(ce.is_moved = 0 OR ce.is_moved IS NULL)",
    "TRIM(COALESCE(ce.remarks, '')) != 'Moved'",
    "(ce.status NOT IN ('Completed', 'Done') OR DATE(COALESCE(j.job_date, ce.created_at)) >= '2026-10-01')"
];
$params = [];
$types = '';

if (!empty($search)) {
    $where_conditions[] = "(c.client_name LIKE ? OR ce.issue LIKE ? OR ce.articles LIKE ? OR ce.process LIKE ?)";
    $search_term = "%$search%";
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
    $types .= 'ssss';
}

if (!empty($status_filter)) {
    $where_conditions[] = "ce.status = ?";
    $params[] = $status_filter;
    $types .= 's';
}

if (!empty($content_tm_filter)) {
    $where_conditions[] = "ce.assigned_to_content = ?";
    $params[] = $content_tm_filter;
    $types .= 's';
}

if (!empty($images_tm_filter)) {
    $where_conditions[] = "ce.assigned_to_img = ?";
    $params[] = $images_tm_filter;
    $types .= 's';
}

if (!empty($from_date)) {
    $where_conditions[] = "DATE(COALESCE(j.job_date, ce.created_at)) >= ?";
    $params[] = $from_date;
    $types .= 's';
}

if (!empty($to_date)) {
    $where_conditions[] = "DATE(COALESCE(j.job_date, ce.created_at)) <= ?";
    $params[] = $to_date;
    $types .= 's';
}

$where_sql = implode(' AND ', $where_conditions);

// --- START STATS & PAGINATION ---
$limit = 15; // Number of rows per page
$page = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $limit;

// Save filter params for stats & count
$filter_params = $params;
$filter_types = $types;

// Get count statistics (matches the exact dataset and filters of this page)
$stats_query = "SELECT 
                    COUNT(*) as total,
                    SUM(CASE WHEN ce.status = 'Need to Assign' OR (ce.status NOT IN ('Completed', 'Done') AND (COALESCE(ce.assigned_to_content, '') = '' AND COALESCE(ce.assigned_to_img, '') = '')) THEN 1 ELSE 0 END) as need_assign,
                    SUM(CASE WHEN ce.status IN ('In Progress', 'CE Done', 'REF Done', 'CE & REF Done') THEN 1 ELSE 0 END) as in_progress,
                    SUM(CASE WHEN ce.status IN ('Completed', 'Done') THEN 1 ELSE 0 END) as completed,
                    SUM(CASE WHEN ce.assigned_to_content IS NOT NULL AND ce.assigned_to_content != '' THEN 1 ELSE 0 END) as content_assigned,
                    SUM(CASE WHEN ce.assigned_to_img IS NOT NULL AND ce.assigned_to_img != '' THEN 1 ELSE 0 END) as images_assigned
                FROM ce 
                LEFT JOIN jobs j ON ce.job_id = j.job_id 
                LEFT JOIN client_master c ON j.client_id = c.client_id 
                WHERE $where_sql";

$stmt_stats = $mysqli->prepare($stats_query);
if (!empty($filter_params)) {
    $stmt_stats->bind_param($filter_types, ...$filter_params);
}
$stmt_stats->execute();
$stats = $stmt_stats->get_result()->fetch_assoc();
$stmt_stats->close();

$total_rows = (int)($stats['total'] ?? 0);
$total_pages = ceil($total_rows / $limit);
// --- END STATS & PAGINATION ---

// Main query
$ce_query = "SELECT ce.*, 
                    j.journal AS job_journal,
                    j.issue AS job_issue,
                    j.journal_issue, 
                    j.article,
                    j.process_id,
                    jm.job_name AS process_name,
                    j.assigned_to,
                    j.due_date,
                    j.job_date,
                    j.notes as job_notes,
                    j.queries as job_queries,
                    j.word_count as job_word_count,
                    c.client_name,
                    c.team_client_name,
                    c.client_id,
                    DATEDIFF(j.due_date, CURDATE()) as days_remaining,
                    DATEDIFF(CURDATE(), DATE(j.job_date)) as tat_days
             FROM ce 
             LEFT JOIN jobs j ON ce.job_id = j.job_id
             LEFT JOIN job_master jm ON j.process_id = jm.job_id
             LEFT JOIN client_master c ON j.client_id = c.client_id
             WHERE $where_sql
             ORDER BY $sort $dir";

$stmt = $mysqli->prepare($ce_query);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$ce_result = $stmt->get_result();
$stmt->close();

// Get unique statuses for filter dropdown
$status_query = "SELECT DISTINCT status FROM ce WHERE (is_moved = 0 OR is_moved IS NULL) AND TRIM(COALESCE(remarks, '')) != 'Moved' ORDER BY status";
$status_result = $mysqli->query($status_query);

// Get unique clients for search dropdown
$clients_query = "SELECT DISTINCT c.client_name, c.team_client_name FROM ce JOIN jobs j ON ce.job_id = j.job_id JOIN client_master c ON j.client_id = c.client_id WHERE (ce.is_moved = 0 OR ce.is_moved IS NULL) AND TRIM(COALESCE(ce.remarks, '')) != 'Moved' ORDER BY c.team_client_name ASC";
$clients_result = $mysqli->query($clients_query);

require 'header.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CE Assign</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet" />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Select2 CSS for Search+Dropdown -->
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <link rel="stylesheet" href="../custom_style.css?v=<?= file_exists(__DIR__ . '/../custom_style.css') ? filemtime(__DIR__ . '/../custom_style.css') : 1 ?>">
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
        /* Select2 Custom Style - Exactly matching other filter boxes in size (26px height & 11px font) */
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
        /* Top Box Text (Matched to 11px font like other filters) */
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
        /* Options list */
        .select2-container--default .select2-results__option {
            font-size: 11px !important;
            font-family: Arial, Helvetica, sans-serif !important;
            padding: 4px 10px !important;
            color: #212529 !important;
        }
        /* Selected & Hover item */
        .select2-container--default .select2-results__option--highlighted,
        .select2-container--default .select2-results__option--highlighted[aria-selected],
        .select2-container--default .select2-results__option[aria-selected="true"],
        .select2-container--default .select2-results__option--selected {
            background-color: #0d6efd !important;
            color: #ffffff !important;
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
            height: 100%;
            display: flex;
            align-items: center;
            gap: 0.85rem;
            border: 1px solid rgba(0,0,0,0.05);
            box-shadow: 0 2px 4px rgba(0,0,0,0.02);
            transition: transform 0.2s;
        }
        .stats-card:hover { transform: translateY(-2px); }
        
        /* Vibrant Solid Card Gradient Colors */
        .stats-card.card-total { background: linear-gradient(135deg, #0d6efd 0%, #0a58ca 100%) !important; color: #ffffff !important; border: none !important; }
        .stats-card.card-need { background: linear-gradient(135deg, #fd7e14 0%, #e8590c 100%) !important; color: #ffffff !important; border: none !important; }
        .stats-card.card-progress { background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%) !important; color: #ffffff !important; border: none !important; }
        .stats-card.card-completed { background: linear-gradient(135deg, #198754 0%, #157347 100%) !important; color: #ffffff !important; border: none !important; }
        .stats-card.card-content { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%) !important; color: #ffffff !important; border: none !important; }
        .stats-card.card-images { background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%) !important; color: #ffffff !important; border: none !important; }
        
        .stats-icon {
            width: 48px;
            height: 48px;
            flex-shrink: 0;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            background: rgba(255, 255, 255, 0.25) !important;
            border: 1px solid rgba(255, 255, 255, 0.35) !important;
            color: #ffffff !important;
        }
        
        .stats-icon i,
        .stats-icon.total,
        .stats-icon.need,
        .stats-icon.progress,
        .stats-icon.completed,
        .stats-icon.content,
        .stats-icon.images {
            background: rgba(255, 255, 255, 0.25) !important;
            color: #ffffff !important;
        }

        .stats-card *,
        .stats-card .stats-info h3,
        .stats-card .stats-info p {
            color: #ffffff !important;
        }
        
        .stats-info h3 {
            font-size: 1.5rem;
            font-weight: 700;
            margin: 0;
            line-height: 1.2;
            color: #ffffff !important;
        }
        
        .stats-info p {
            margin: 0;
            color: #ffffff !important;
            font-size: 0.8rem;
            font-weight: 500;
            opacity: 0.92;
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
            font-size: 0.74rem !important;
            text-transform: uppercase;
            letter-spacing: 0.025em;
            padding: 6px 8px !important;
            white-space: nowrap;
            text-align: center;
            vertical-align: middle;
            box-shadow: inset -1px 0 0 #dee2e6 !important;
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
            box-shadow: inset -1px 0 0 #dee2e6 !important;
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
        
        .tm-badge {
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
        
        .tm-badge.content {
            background: #dcfce7;
            color: #166534;
        }
        
        .tm-badge.images {
            background: #fae8ff;
            color: #a21caf;
        }
        
        .tm-badge i {
            font-size: 0.6rem;
        }
        
        .assignment-dropdown {
            min-width: 140px;
        }
        
        .assign-select {
            font-size: 0.7rem;
            padding: 0.2rem 0.4rem;
            height: auto;
            width: 100%;
            border-radius: 4px;
            border: 1.5px solid #e2e8f0;
        }
        
        .assign-select:focus {
            border-color: #667eea;
            outline: none;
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
            font-weight: 500;
        }
        
        .due-date.urgent {
            color: #dc2626;
        }
        
        .due-date.warning {
            color: #d97706;
        }
        
        .due-date.normal {
            color: #059669;
        }
        .table tbody td.cell-light-purple {
            background-color: #f3e8ff !important;
        }
        .table tbody tr:hover td.cell-light-purple {
            background-color: #ede9fe !important;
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
            min-width: 130px;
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
        /* Dynamic Workflow Badges (Purple for In Progress, Green for Completed) */
        .tm-badge.in-progress {
            background-color: #f3e8ff !important;
            color: #7e22ce !important;
            border: 1px solid #d8b4fe !important;
            font-weight: 600;
        }
        .tm-badge.completed {
            background-color: #dcfce7 !important;
            color: #15803d !important;
            border: 1px solid #86efac !important;
            font-weight: 600;
        }
        .tm-badge.pending {
            background-color: #f1f5f9;
            color: #64748b;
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
        html.tl-portal body .stats-card.card-completed,
        html body .stats-card.card-completed {
            background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%) !important;
            background-color: #ecfdf5 !important;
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
    <div id="notificationContainer" style="position: fixed; top: 20px; right: 20px; z-index: 10000;"></div>

    <div class="page-header" style="background-color: #6c757d !important; background: #6c757d !important; color: #ffffff !important; border-radius: 12px !important; padding: 12px 20px !important; margin-top: 0 !important; margin-bottom: 20px !important;">
        <div class="container-fluid px-4">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h4 class="mb-0 text-white" style="font-weight: 700; color: #ffffff !important; font-size: 1.25rem !important;">
                        <i class="fas fa-table me-2" style="color: #ffffff !important;"></i>
                        CE Assign
                    </h4>
                    <!-- <p class="mb-0 text-muted small">
                        Assign Content and Images separately to team members under <?= h($reporting_manager) ?>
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
        <?php if (!empty($_GET['msg'])): ?>
            <div class="alert alert-<?= h($_GET['type'] ?? 'info') ?> alert-dismissible fade show">
                <i class="fas <?= ($_GET['type'] ?? 'info') === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle' ?> me-2"></i>
                <?= h($_GET['msg']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- Statistics Cards -->
        <div class="row g-3 mb-4">
            <div class="col-md-2">
                <div class="stats-card card-total">
                    <div class="stats-icon total">
                        <i class="fas fa-clipboard-list"></i>
                    </div>
                    <div class="stats-info">
                        <h3><?= $stats['total'] ?? 0 ?></h3>
                        <p>Total Jobs</p>
                    </div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="stats-card card-need">
                    <div class="stats-icon need">
                        <i class="fas fa-hourglass-start"></i>
                    </div>
                    <div class="stats-info">
                        <h3 id="stat-need"><?= $stats['need_assign'] ?? 0 ?></h3>
                        <p>Need to Assign</p>
                    </div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="stats-card card-progress">
                    <div class="stats-icon progress">
                        <i class="fas fa-spinner"></i>
                    </div>
                    <div class="stats-info">
                        <h3 id="stat-progress"><?= $stats['in_progress'] ?? 0 ?></h3>
                        <p>In Progress</p>
                    </div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="stats-card card-completed">
                    <div class="stats-icon completed">
                        <i class="fas fa-check-circle"></i>
                    </div>
                    <div class="stats-info">
                        <h3 id="stat-completed"><?= $stats['completed'] ?? 0 ?></h3>
                        <p>Completed</p>
                    </div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="stats-card card-content">
                    <div class="stats-icon content">
                        <i class="fas fa-file-alt"></i>
                    </div>
                    <div class="stats-info">
                        <h3 id="stat-content"><?= $stats['content_assigned'] ?? 0 ?></h3>
                        <p>Content Assigned</p>
                    </div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="stats-card card-images">
                    <div class="stats-icon images">
                        <i class="fas fa-image"></i>
                    </div>
                    <div class="stats-info">
                        <h3 id="stat-images"><?= $stats['images_assigned'] ?? 0 ?></h3>
                        <p>Images Assigned</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Filter Section -->
        <div class="filter-section">
            <form method="get" class="d-flex flex-wrap flex-xl-nowrap gap-2 align-items-end">
                <div style="flex: 1.2 1 120px; min-width: 110px;">
                    <label class="form-label small mb-1">Search Client</label>
                    <select name="search" id="clientSearchDropdown" class="form-select form-select-sm">
                        <option value="">All Clients...</option>
                        <?php if ($clients_result): ?>
                            <?php while ($cli = $clients_result->fetch_assoc()): 
                                // Show team_client_name if available, else fallback to client_name
                                $display_name = !empty($cli['team_client_name']) ? $cli['team_client_name'] : $cli['client_name'];
                            ?>
                                <option value="<?= h($cli['client_name']) ?>" <?= $search == $cli['client_name'] ? 'selected' : '' ?>>
                                    <?= h($display_name) ?>
                                </option>
                            <?php endwhile; ?>
                        <?php endif; ?>
                    </select>
                </div>
                <div style="flex: 1 1 105px; min-width: 95px;">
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
                <div style="flex: 1 1 110px; min-width: 100px;">
                    <label class="form-label small mb-1">Content TM</label>
                    <select name="content_tm" class="form-select form-select-sm">
                        <option value="">All</option>
                        <?php foreach ($ce_filter_tms as $tm): ?>
                            <option value="<?= h($tm['employee_username']) ?>" 
                                <?= $content_tm_filter == $tm['employee_username'] ? 'selected' : '' ?>>
                                <?= h($tm['employee_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div style="flex: 1 1 110px; min-width: 100px;">
                    <label class="form-label small mb-1">Images TM</label>
                    <select name="images_tm" class="form-select form-select-sm">
                        <option value="">All</option>
                        <?php foreach ($ce_filter_tms as $tm): ?>
                            <option value="<?= h($tm['employee_username']) ?>" 
                                <?= $images_tm_filter == $tm['employee_username'] ? 'selected' : '' ?>>
                                <?= h($tm['employee_name']) ?>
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
                            <option value="ce.created_at" <?= $sort == 'ce.created_at' ? 'selected' : '' ?>>Created Date</option>
                            <option value="c.client_name" <?= $sort == 'c.client_name' ? 'selected' : '' ?>>Client Name</option>
                            <option value="j.due_date" <?= $sort == 'j.due_date' ? 'selected' : '' ?>>Due Date</option>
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
                    <a href="ce_assign_tm.php" class="btn btn-outline-secondary btn-sm text-nowrap">
                        <i class="fas fa-undo me-1"></i> Reset
                    </a>
                </div>
            </form>
        </div>

        <!-- Main Grid/Table -->
        <div class="table-container">
            <div class="table-responsive">
                <table class="table table-hover table-striped table-bordered align-middle table-sticky-assign" style="min-width: 1900px; border-collapse: separate; border-spacing: 0;">
                    <thead>
                        <tr>
                            <th>S.No</th>
                            <th style="width: 58px; min-width: 58px; max-width: 58px; white-space: normal; line-height: 1.15;">Rec. Date</th>
                            <th style="min-width: 110px; white-space: nowrap;">Client</th>
                            <th style="min-width: 185px; white-space: nowrap;">Journal</th>
                            <th style="min-width: 270px !important; white-space: nowrap;">Articles</th>
                            <th>EQ</th>
                            <th>Images</th>
                            <th>Tables</th>
                            <th>Process</th>
                            <th>Remarks</th>
                            <th>CE</th>
                            <th>Word Count</th>
                            <th>REF/QC</th>
                            <th>REF</th>
                            <th>REF Count</th>
                            <th>FQA</th>
                            <th>FQA Count</th>
                            <th>Rework</th>
                            <th>Rework Count</th>
                            <th>Priority</th>
                            <th>Due Date</th>
                            <th style="min-width: 80px; text-align: center;">Status</th>
                            <th>TAT</th>
                            <th style="width: 680px; min-width: 680px; max-width: 680px;">Notes</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                            $ce_pause_map = [];
                            $p_res = $mysqli->query("SELECT ce_id, stage, is_paused FROM ce_stage_pauses WHERE is_paused = 1");
                            if ($p_res) {
                                while ($pr = $p_res->fetch_assoc()) {
                                    $ce_pause_map[(int)$pr['ce_id']][$pr['stage']] = 1;
                                }
                            }
                        ?>
                        <?php if ($ce_result && $ce_result->num_rows > 0): $i=0;?>
                            <?php while ($row = $ce_result->fetch_assoc()): $i=$i+1;
                                $has_content = !empty($row['assigned_to_content']);
                                $has_images = !empty($row['assigned_to_img']);
                                $row_class = ($has_content || $has_images) ? 'assigned' : '';
                                
                                $ce_rec_dt = (!empty($row['created_at']) && (empty($row['job_date']) || substr($row['created_at'], 0, 10) === substr($row['job_date'], 0, 10))) ? $row['created_at'] : ($row['job_date'] ?? '');
                                $computed_due = uqComputeDueDate($ce_rec_dt, $row['job_date'] ?? '');
                                $days_remaining = $computed_due ? uqDaysRemaining($computed_due) : (int)($row['days_remaining'] ?? 0);

                                $rec_entry_date = !empty($row['job_date']) ? substr($row['job_date'], 0, 10) : (!empty($row['created_at']) ? substr($row['created_at'], 0, 10) : '');
                                $rec_date_cell_class = ($rec_entry_date !== '' && ($rec_entry_date < date('Y-m-d') || ($rec_entry_date === date('Y-m-d') && date('H:i:s') >= '14:00:00'))) ? 'cell-light-purple' : '';

                                // Due date color coding
                                $due_class = '';
                                if ($days_remaining <= 0) {
                                    $due_class = 'urgent';
                                } elseif ($days_remaining == 1) {
                                    $due_class = 'warning';
                                } else {
                                    $due_class = 'normal';
                                }
                            ?>
                                <tr class="<?= $row_class ?>" id="row-<?= $row['id'] ?>" data-date="<?= h($rec_entry_date) ?>">
                                    <!-- S.No -->
                                    <td><?= $i ?></td>

                                    <!-- Received Date -->
                                    <td class="col-rec-date <?= $rec_date_cell_class ?>" style="width: 58px; min-width: 58px; max-width: 58px; white-space: nowrap;">
                                        <span class="fw-500 text-muted"><?= formatDate($row['job_date'] ?? '', 'd M') ?></span>
                                    </td>

                                    <!-- 1. Client -->
                                    <td style="min-width: 110px; white-space: normal !important; word-break: break-word !important; overflow-wrap: anywhere !important;">
                                        <span class="fw-500">
                                            <?= h(!empty($row['team_client_name']) ? $row['team_client_name'] : ($row['client_name'] ?? 'N/A')) ?>
                                        </span>
                                    </td>

                                    <!-- Journal -->
                                    <td style="min-width: 185px; white-space: normal !important; word-break: break-word !important; overflow-wrap: anywhere !important;">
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
                                        <span title="<?= h($display_journal) ?>">
                                            <?= h($display_journal) ?>
                                        </span>
                                    </td>

                                    <!-- 3. Articles -->
                                    <td style="min-width: 270px !important; white-space: normal !important; word-break: break-word !important; overflow-wrap: anywhere !important;">
                                        <?php $display_article = !empty($row['article']) ? $row['article'] : ($row['articles'] ?? 'N/A'); ?>
                                        <span title="<?= h($display_article === 'N/A' ? '' : $display_article) ?>">
                                            <?= h($display_article) ?>
                                        </span>
                                    </td>

                                                                        <!-- EQ (Editable) -->
                                    <td>
                                        <input type="number" class="form-control form-control-sm p-1 text-center" style="width: 55px; font-size:11px;" value="<?= h($row['eq'] ?? '0') ?>" onchange="updateInlineField(<?= $row['id'] ?>, 'eq', this.value)">
                                    </td>

                                    <!-- Images (Editable) -->
                                    <td>
                                        <input type="number" class="form-control form-control-sm p-1 text-center" style="width: 55px; font-size:11px;" value="<?= h($row['images'] ?? '0') ?>" onchange="updateInlineField(<?= $row['id'] ?>, 'images', this.value)">
                                    </td>

                                    <!-- Tables (Editable) -->
                                    <td>
                                        <input type="number" class="form-control form-control-sm p-1 text-center" style="width: 55px; font-size:11px;" value="<?= h($row['tables_count'] ?? '0') ?>" onchange="updateInlineField(<?= $row['id'] ?>, 'tables_count', this.value)">
                                    </td>

                                    <!-- 7. Process -->
                                    <td>
                                        <span class="badge bg-secondary" style="background-color: #6c757d !important; color: #ffffff !important; padding: 4px 8px; border-radius: 4px; font-size: 11px; font-weight: 600;"><?= h(!empty($row['process_name']) ? $row['process_name'] : ($row['process'] ?? 'N/A')) ?></span>
                                    </td>

                                    <!-- Remarks Dropdown -->
                                    <td>
                                        <select class="form-select form-select-sm p-1" style="font-size: 11px; width: 110px;" data-prev="<?= h($row['remarks'] ?? '') ?>" onchange="updateInlineField(<?= $row['id'] ?>, 'remarks', this.value, this)">
                                            <option value="">Select</option>
                                            <?php 
                                            $remarks_options = ['N/A', 'Hold', 'Chk Highlights', 'Doubt', 'Query', 'Not in server', 'Not in server ref', 'Not in server content', 'Not in server input file', 'Not in drive', 'Take drive', 'Chk', 'Query Sent', 'Query Received', 'Chk mail', 'High priority', 'Send Today', 'Client priority', 'AP team inform', 'PAG team inform', 'Update AOP', 'Invoice', 'Before 11 AM', 'Before 1 PM', 'Before 4 PM', 'Before 5 PM', 'Reference pending/Doubt', 'Reference reorder/Duplicate', 'Image take from source file'];
                                            $rem_val = (isset($row['remarks']) && $row['remarks'] === 'Urgent') ? 'High priority' : ($row['remarks'] ?? '');
                                            foreach($remarks_options as $opt) {
                                                $selected = ($rem_val === $opt) ? 'selected' : '';
                                                echo "<option value=\"".h($opt)."\" $selected>".h($opt)."</option>";
                                            }
                                            ?>
                                        </select>
                                    </td>

                                    <!-- 9. CE Assignment (Content) -->
                                    <?php
                                        $assigned_content = trim($row['assigned_to_content'] ?? '');
                                        $ce_done = (($row['ce_status'] ?? '') === 'Completed') || (empty($row['ce_status']) && in_array($row['status'], ['CE Done', 'CE & REF Done', 'Completed']));
                                        $ce_inprogress = (!$ce_done && (($row['ce_status'] ?? '') === 'In Progress'));
                                        $ce_curr_status = $ce_done ? 'Completed' : ($ce_inprogress ? 'In Progress' : 'Need to Assign');
                                        $ce_state_cls = getUqAssignCellStateClass($assigned_content, $ce_curr_status);
                                        $ce_comp_dm = !empty($row['ce_comp_date']) ? date('d-m', strtotime($row['ce_comp_date'])) : '';
                                    ?>
                                    <td class="assignment-cell uq-assign-cell <?= $ce_state_cls ?>" style="<?= getUqAssignCellInlineStyle($assigned_content, $ce_curr_status) ?>" data-stage="ce" data-id="<?= $row['id'] ?>" data-job-id="<?= $row['job_id'] ?>">
                                        <?= renderUqAssignCellInner([
                                            'assigned_user'    => $assigned_content,
                                            'status'           => $ce_curr_status,
                                            'is_tl_or_subtl'   => $is_tl_or_subtl,
                                            'current_username' => $current_username,
                                            'tms'              => $ce_only_tms,
                                            'select_class'     => 'assign-select content-select-' . $row['id'],
                                            'assign_onchange'  => 'quickAssign(' . $row['id'] . ', ' . $row['job_id'] . ", 'content', this)",
                                            'ip_onchange'      => 'uqCeToggleStatus(this, ' . $row['id'] . ", 'ce', 'In Progress')",
                                            'done_onchange'    => 'uqCeToggleStatus(this, ' . $row['id'] . ", 'ce', 'Completed')",
                                            'placeholder'      => 'Select Content TM',
                                            'completed_clean'  => true,
                                            'completed_date'   => $ce_comp_dm,
                                            'show_pause_btn'   => true,
                                            'is_paused'        => !empty($ce_pause_map[(int)$row['id']]['ce']),
                                            'pause_onclick'    => 'uqCeTogglePause(this, ' . $row['id'] . ", 'ce')",
                                        ]) ?>
                                    </td>

                                    <!-- 10. Word Count -->
                                    <td>
                                         <?php 
                                         $word_count = 0;
                                         if (!empty($row['word_count']) && (int)$row['word_count'] > 0) {
                                             $word_count = (int)$row['word_count'];
                                         } elseif (!empty($row['job_word_count']) && (int)$row['job_word_count'] > 0) {
                                             $word_count = (int)$row['job_word_count'];
                                         }
                                         ?>
                                         <input type="number" class="form-control form-control-sm p-1 text-center fw-bold text-primary" style="width: 70px; font-size:13px; border: 1px solid #667eea;" value="<?= h($word_count) ?>" onchange="updateInlineField(<?= $row['id'] ?>, 'word_count', this.value)">
                                    </td>

                                    <!-- REF/QC Assignment -->
                                    <?php
                                        $assigned_ref_qc = trim($row['assigned_to_ref_qc'] ?? '');
                                        $ref_qc_done = (($row['ref_qc_status'] ?? '') === 'Completed');
                                        $ref_qc_inprogress = (!$ref_qc_done && (($row['ref_qc_status'] ?? '') === 'In Progress'));
                                        $ref_qc_curr_status = $ref_qc_done ? 'Completed' : ($ref_qc_inprogress ? 'In Progress' : 'Need to Assign');
                                        $ref_qc_state_cls = getUqAssignCellStateClass($assigned_ref_qc, $ref_qc_curr_status);
                                        $ref_qc_comp_dm = !empty($row['ref_qc_comp_date']) ? date('d-m', strtotime($row['ref_qc_comp_date'])) : '';
                                    ?>
                                    <td class="assignment-cell uq-assign-cell <?= $ref_qc_state_cls ?>" style="<?= getUqAssignCellInlineStyle($assigned_ref_qc, $ref_qc_curr_status) ?>" data-stage="ref_qc" data-id="<?= $row['id'] ?>" data-job-id="<?= $row['job_id'] ?>">
                                        <?= renderUqAssignCellInner([
                                            'assigned_user'    => $assigned_ref_qc,
                                            'status'           => $ref_qc_curr_status,
                                            'is_tl_or_subtl'   => $is_tl_or_subtl,
                                            'current_username' => $current_username,
                                            'tms'              => $ce_ref_qc_tms,
                                            'select_class'     => 'assign-select ref-qc-select-' . $row['id'],
                                            'assign_onchange'  => 'quickAssign(' . $row['id'] . ', ' . $row['job_id'] . ", 'ref_qc', this)",
                                            'ip_onchange'      => 'uqCeToggleStatus(this, ' . $row['id'] . ", 'ref_qc', 'In Progress')",
                                            'done_onchange'    => 'uqCeToggleStatus(this, ' . $row['id'] . ", 'ref_qc', 'Completed')",
                                            'placeholder'      => 'Select REF/QC TM',
                                            'completed_clean'  => true,
                                            'completed_date'   => $ref_qc_comp_dm,
                                            'allow_self_assign' => true,
                                            'show_pause_btn'   => true,
                                            'is_paused'        => !empty($ce_pause_map[(int)$row['id']]['ref_qc']),
                                            'pause_onclick'    => 'uqCeTogglePause(this, ' . $row['id'] . ", 'ref_qc')",
                                        ]) ?>
                                    </td>

                                    <!-- 11. REF Assignment (Reference/Images) -->
                                    <?php
                                        $assigned_img = trim($row['assigned_to_img'] ?? '');
                                        $ref_done = (($row['ref_status'] ?? '') === 'Completed') || (empty($row['ref_status']) && in_array($row['status'], ['REF Done', 'CE & REF Done']) && !empty($assigned_img));
                                        $ref_inprogress = (!$ref_done && (($row['ref_status'] ?? '') === 'In Progress'));
                                        $ref_curr_status = $ref_done ? 'Completed' : ($ref_inprogress ? 'In Progress' : 'Need to Assign');
                                        $ref_state_cls = getUqAssignCellStateClass($assigned_img, $ref_curr_status);
                                        $ref_comp_dm = !empty($row['ref_comp_date']) ? date('d-m', strtotime($row['ref_comp_date'])) : '';
                                    ?>
                                    <td class="assignment-cell uq-assign-cell <?= $ref_state_cls ?>" style="<?= getUqAssignCellInlineStyle($assigned_img, $ref_curr_status) ?>" data-stage="ref" data-id="<?= $row['id'] ?>" data-job-id="<?= $row['job_id'] ?>">
                                        <?= renderUqAssignCellInner([
                                            'assigned_user'    => $assigned_img,
                                            'status'           => $ref_curr_status,
                                            'is_tl_or_subtl'   => $is_tl_or_subtl,
                                            'current_username' => $current_username,
                                            'tms'              => $ce_ref_tms,
                                            'select_class'     => 'assign-select images-select-' . $row['id'],
                                            'assign_onchange'  => 'quickAssign(' . $row['id'] . ', ' . $row['job_id'] . ", 'images', this)",
                                            'ip_onchange'      => 'uqCeToggleStatus(this, ' . $row['id'] . ", 'ref', 'In Progress')",
                                            'done_onchange'    => 'uqCeToggleStatus(this, ' . $row['id'] . ", 'ref', 'Completed')",
                                            'placeholder'      => 'Select REF TM',
                                            'completed_clean'  => true,
                                            'completed_date'   => $ref_comp_dm,
                                            'show_pause_btn'   => true,
                                            'is_paused'        => !empty($ce_pause_map[(int)$row['id']]['ref']),
                                            'pause_onclick'    => 'uqCeTogglePause(this, ' . $row['id'] . ", 'ref')",
                                        ]) ?>
                                    </td>

                                    <!-- 12. REF Count (Editable) -->
                                    <td>
                                        <input type="number" class="form-control form-control-sm p-1 text-center" style="width: 50px; font-size:11px;" value="<?= h($row['ref'] ?? '0') ?>" onchange="updateInlineField(<?= $row['id'] ?>, 'ref', this.value)">
                                    </td>

                                    <!-- 13. FQA Assignment -->
                                    <?php 
                                        $raw_fqa_user = $row['assigned_to'] ?? '';
                                        $is_tl_default = (in_array($raw_fqa_user, ['T.G. Bragadeeshwaran', 'TL- TPS004', 'TL- TPS032', 'TL- TPS002', 'TL- TPS005', 'TL']) || ($raw_fqa_user === $reporting_manager && !empty($reporting_manager)));
                                        $fqa_user = $is_tl_default ? '' : trim($raw_fqa_user);
                                        $fqa_done = (($row['fqa_status'] ?? '') === 'Completed') || (empty($row['fqa_status']) && $row['status'] === 'Completed' && !empty($fqa_user));
                                        $fqa_inprogress = (!$fqa_done && (($row['fqa_status'] ?? '') === 'In Progress'));
                                        $fqa_curr_status = $fqa_done ? 'Completed' : ($fqa_inprogress ? 'In Progress' : 'Need to Assign');
                                        $fqa_state_cls = getUqAssignCellStateClass($fqa_user, $fqa_curr_status);
                                        $fqa_comp_dm = !empty($row['fqa_comp_date']) ? date('d-m', strtotime($row['fqa_comp_date'])) : '';
                                    ?>
                                    <td class="assignment-cell uq-assign-cell <?= $fqa_state_cls ?>" style="<?= getUqAssignCellInlineStyle($fqa_user, $fqa_curr_status) ?>" data-stage="fqa" data-id="<?= $row['id'] ?>" data-job-id="<?= $row['job_id'] ?>">
                                        <?= renderUqAssignCellInner([
                                            'assigned_user'    => $fqa_user,
                                            'status'           => $fqa_curr_status,
                                            'is_tl_or_subtl'   => $is_tl_or_subtl,
                                            'current_username' => $current_username,
                                            'tms'              => $ce_fqa_tms,
                                            'select_class'     => 'assign-select fqa-select-' . $row['id'],
                                            'assign_onchange'  => 'quickAssign(' . $row['id'] . ', ' . $row['job_id'] . ", 'fqa', this)",
                                            'ip_onchange'      => 'uqCeToggleStatus(this, ' . $row['id'] . ", 'fqa', 'In Progress')",
                                            'done_onchange'    => 'uqCeToggleStatus(this, ' . $row['id'] . ", 'fqa', 'Completed')",
                                            'placeholder'      => 'Select FQA TM',
                                            'completed_clean'  => true,
                                            'completed_date'   => $fqa_comp_dm,
                                            'show_pause_btn'   => true,
                                            'is_paused'        => !empty($ce_pause_map[(int)$row['id']]['fqa']),
                                            'pause_onclick'    => 'uqCeTogglePause(this, ' . $row['id'] . ", 'fqa')",
                                        ]) ?>
                                    </td>

                                    <!-- 14. FQA Count (Editable) -->
                                    <td>
                                        <input type="number" class="form-control form-control-sm p-1 text-center" style="width: 50px; font-size:11px;" value="<?= h($row['fqa_count'] ?? '0') ?>" onchange="updateInlineField(<?= $row['id'] ?>, 'fqa_count', this.value)">
                                    </td>

                                    <!-- 15. Rework Assignment -->
                                    <?php
                                        $rework_user = trim($row['rework_assigned_to'] ?? '');
                                        $rework_done = (($row['rework_status'] ?? '') === 'Completed');
                                        $rework_inprogress = (!$rework_done && (($row['rework_status'] ?? '') === 'In Progress'));
                                        $rework_curr_status = $rework_done ? 'Completed' : ($rework_inprogress ? 'In Progress' : 'Need to Assign');
                                        $rework_state_cls = getUqAssignCellStateClass($rework_user, $rework_curr_status);
                                        $rework_comp_dm = !empty($row['rework_comp_date']) ? date('d-m', strtotime($row['rework_comp_date'])) : '';
                                    ?>
                                    <td class="assignment-cell uq-assign-cell <?= $rework_state_cls ?>" style="<?= getUqAssignCellInlineStyle($rework_user, $rework_curr_status) ?>" data-stage="rework" data-id="<?= $row['id'] ?>" data-job-id="<?= $row['job_id'] ?>">
                                        <?= renderUqAssignCellInner([
                                            'assigned_user'    => $rework_user,
                                            'status'           => $rework_curr_status,
                                            'is_tl_or_subtl'   => $is_tl_or_subtl,
                                            'current_username' => $current_username,
                                            'tms'              => $ce_only_tms,
                                            'select_class'     => 'assign-select rework-select-' . $row['id'],
                                            'assign_onchange'  => 'quickAssign(' . $row['id'] . ', ' . $row['job_id'] . ", 'rework', this)",
                                            'ip_onchange'      => 'uqCeToggleStatus(this, ' . $row['id'] . ", 'rework', 'In Progress')",
                                            'done_onchange'    => 'uqCeToggleStatus(this, ' . $row['id'] . ", 'rework', 'Completed')",
                                            'placeholder'      => 'Select Rework TM',
                                            'completed_clean'  => true,
                                            'completed_date'   => $rework_comp_dm,
                                            'allow_self_assign' => true,
                                            'show_all_members'  => true,
                                            'show_pause_btn'   => true,
                                            'is_paused'        => !empty($ce_pause_map[(int)$row['id']]['rework']),
                                            'pause_onclick'    => 'uqCeTogglePause(this, ' . $row['id'] . ", 'rework')",
                                        ]) ?>
                                    </td>

                                    <!-- 16. Rework Count (Editable) -->
                                    <td>
                                        <input type="number" class="form-control form-control-sm p-1 text-center" style="width: 50px; font-size:11px;" value="<?= h($row['rework_count'] ?? '0') ?>" onchange="updateInlineField(<?= $row['id'] ?>, 'rework_count', this.value)">
                                    </td>

                                    <!-- Priority -->
                                    <td>
                                        <select class="form-select form-select-sm p-1" style="font-size: 11px; width: 110px;" onchange="updateInlineField(<?= $row['id'] ?>, 'priority', this.value)">
                                            <option value="">Select Priority</option>
                                            <option value="Client Priority" <?= ($row['priority'] ?? '') == 'Client Priority' ? 'selected' : '' ?>>Client Priority</option>
                                            <option value="Urgent" <?= ($row['priority'] ?? '') == 'Urgent' ? 'selected' : '' ?>>Urgent</option>
                                        </select>
                                    </td>

                                    <!-- 8. Due Date -->
                                    <td>
                                        <?php $display_due = $computed_due ?: ($row['due_date'] ?? ''); ?>
                                        <?php if ($display_due && $display_due != '0000-00-00' && $display_due != '0000-00-00 00:00:00'): ?>
                                            <span class="due-date <?= $due_class ?>">
                                                <?= formatDate($display_due, 'd M') ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>

                                    <!-- Status Column with Move Button -->
                                    <td style="text-align: center; vertical-align: middle;">
                                        <?php $is_client_crx = (strtoupper(str_replace(' ', '', $row['process_name'] ?? $row['process'] ?? '')) === 'CLIENT-CRX'); ?>
                                        <button type="button" class="btn btn-sm btn-success move-btn-<?= $row['id'] ?>"
                                                style="font-size: 11px; padding: 3px 10px; font-weight: 600; border-radius: 4px;"
                                                onclick="moveCeJob(<?= $row['id'] ?>, <?= $is_client_crx ? 'true' : 'false' ?>)"
                                                title="<?= $is_client_crx ? 'Move to CE Report' : 'Move to LE Assign' ?>">
                                            <i class="fas fa-paper-plane me-1"></i> Move
                                        </button>
                                    </td>

                                    <!-- TAT -->
                                    <td>
                                        <?php 
                                            if (!empty($row['job_date'])) {
                                                $tat_days = (int)$row['tat_days'];
                                                if ($tat_days <= 2) {
                                                    echo '<span class="badge bg-success">' . $tat_days . ' Days</span>';
                                                } else {
                                                    echo '<span class="badge bg-danger">' . $tat_days . ' Days</span>';
                                                }
                                            } else {
                                                echo '<span class="text-muted">-</span>';
                                            }
                                        ?>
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
                                <td colspan="16" class="empty-state">
                                    <i class="fas fa-check-circle"></i>
                                    <h6>No Pending Assignments</h6>
                                    <p class="text-muted small">All CE jobs have been assigned or completed.</p>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>

    <!-- Full Assignment Modal -->
    <div class="modal fade" id="assignmentModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-user-plus me-2"></i>Complete Assignment Details
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="modalBody">
                    <!-- Will be loaded via AJAX -->
                </div>
            </div>
        </div>
    </div>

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

        // Update Summary Cards immediately after any AJAX update
        function updateStatsCards(stats) {
            if (!stats) return;
            if (document.getElementById('stat-total')) document.getElementById('stat-total').textContent = stats.total ?? 0;
            if (document.getElementById('stat-need')) document.getElementById('stat-need').textContent = stats.need_assign ?? 0;
            if (document.getElementById('stat-progress')) document.getElementById('stat-progress').textContent = stats.in_progress ?? 0;
            if (document.getElementById('stat-completed')) document.getElementById('stat-completed').textContent = stats.completed ?? 0;
            if (document.getElementById('stat-content')) document.getElementById('stat-content').textContent = stats.content_assigned ?? 0;
            if (document.getElementById('stat-images')) document.getElementById('stat-images').textContent = stats.images_assigned ?? 0;
        }

        // Pause / Resume toggle for CE / REF / FQA / Rework (SubTL only)
        function uqCeTogglePause(btn, ceId, stage) {
            const cell = btn.closest('td.uq-assign-cell');
            const doneChk = cell ? cell.querySelector('.uq-chk-done') : null;
            btn.disabled = true;

            fetch('ce_assign_tm.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'ajax=toggle_pause&ce_id=' + ceId + '&stage=' + encodeURIComponent(stage)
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
                    if (doneChk) {
                        doneChk.disabled = isPaused;
                        doneChk.style.cursor = isPaused ? 'not-allowed' : 'pointer';
                        doneChk.style.opacity = isPaused ? '0.55' : '1';
                        doneChk.closest('label').title = isPaused
                            ? 'Paused - Resume first before marking Completed'
                            : 'Completed (records End Time)';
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

        // Checkbox Status Toggle for CE / REF / FQA
        function uqCeToggleStatus(chk, ceId, type, targetStatus) {
            const cell = chk.closest('td.uq-assign-cell');
            const pauseBtn = cell ? cell.querySelector('.uq-btn-pause') : null;
            if (targetStatus === 'Completed' && chk.checked && pauseBtn && pauseBtn.getAttribute('data-paused') === '1') {
                chk.checked = false;
                showNotification('warning', 'Please resume the task before marking it as Completed.');
                return;
            }
            const prevState = uqGetCellPrevState(cell);
            let newStatus = targetStatus;
            if (targetStatus === 'In Progress') {
                newStatus = chk.checked ? 'In Progress' : 'Need to Assign';
            } else if (targetStatus === 'Completed') {
                newStatus = chk.checked ? 'Completed' : 'In Progress';
            }

            uqSyncCheckboxesFromState(cell, newStatus);
            const ipChk = cell ? cell.querySelector('.uq-chk-ip') : null;
            const doneChk = cell ? cell.querySelector('.uq-chk-done') : null;
            if (ipChk) ipChk.disabled = true;
            if (doneChk) doneChk.disabled = true;

            fetch('ce_assign_tm.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'ajax=update_status&ce_id=' + ceId + '&type=' + encodeURIComponent(type) + '&status=' + encodeURIComponent(newStatus)
            })
            .then(response => response.json())
            .then(data => {
                if (ipChk) ipChk.disabled = false;
                if (doneChk) doneChk.disabled = false;
                if (data.success) {
                    updateStatsCards(data.stats);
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
                showNotification('danger', 'Network error. Please try again.');
            });
        }

       // Status Update Function (legacy fallback)
        function updateStatus(ceId, type, newStatus, selectElement) {
            const select = selectElement || (typeof event !== 'undefined' ? event.target : null);
            const prevValue = select ? (select.getAttribute('data-prev') || select.value) : '';

            // Frontend validation to enforce TM assignment, stage completion & time completion
            if (newStatus === 'Completed') {
                let row = document.getElementById('row-' + ceId);
                if (row) {
                    // Check if a Team Member is assigned before allowing Completed
                    let tmSelector = type === 'ce' ? ('.content-select-' + ceId) : (type === 'ref' ? ('.images-select-' + ceId) : ('.fqa-select-' + ceId));
                    let tmSelect = row.querySelector(tmSelector);
                    let cell = select ? select.closest('.assignment-cell') : null;
                    let hasBadge = cell ? cell.querySelector('.tm-badge') : null;
                    if ((!tmSelect || !tmSelect.value) && !hasBadge) {
                        let stageLabel = type === 'ce' ? 'Content' : (type === 'ref' ? 'REF' : 'FQA');
                        showNotification('danger', 'Please select a ' + stageLabel + ' Team Member before marking as Completed!');
                        if (select) { select.value = prevValue; }
                        return;
                    }

                    let startTitle = type === 'ce' ? 'CE Start' : (type === 'ref' ? 'REF Start' : 'FQA Start');
                    let endTitle = type === 'ce' ? 'CE End' : (type === 'ref' ? 'REF End' : 'FQA End');
                    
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

            if (select) { select.disabled = true; }

            fetch('ce_assign_tm.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'ajax=update_status&ce_id=' + ceId + '&type=' + encodeURIComponent(type) + '&status=' + encodeURIComponent(newStatus)
            })
            .then(response => response.json())
            .then(data => {
                if (select) { select.disabled = false; }
                if (data.success) {
                    updateStatsCards(data.stats);
                    showNotification('success', 'Status updated successfully!');
                    if (select) { 
                        select.setAttribute('data-prev', newStatus);
                        
                        // INSTANT UI BADGE UPDATE (Green for Completed, Purple for In Progress)
                        const cell = select.closest('.assignment-cell');
                        if (cell) {
                            const badge = cell.querySelector('.tm-badge');
                            if (badge) {
                                badge.classList.remove('completed', 'in-progress');
                                if (newStatus === 'Completed') {
                                    badge.classList.add('completed');
                                } else if (newStatus === 'In Progress') {
                                    badge.classList.add('in-progress');
                                }
                            }
                        }
                    }
                } else { 
                    if (select) { select.value = prevValue; }
                    showNotification('danger', 'Error updating status: ' + (data.message || '')); 
                }
            }).catch(error => { 
                if (select) { 
                    select.disabled = false; 
                    select.value = prevValue;
                }
                console.error('Error:', error); 
                showNotification('danger', 'Network error. Please try again.');
            });
        }

        // Inline Field Editor (For Counts and Time)
        function updateInlineField(ceId, field, value, element = null) {
            // Check CE, REF, and FQA are all assigned & Completed before allowing 'Moved'
            if (field === 'remarks' && value === 'Moved') {
                const rowEl = document.getElementById('row-' + ceId);
                if (rowEl) {
                    const ceCell = rowEl.querySelector('td[data-stage="ce"]');
                    const refCell = rowEl.querySelector('td[data-stage="ref"]');
                    const fqaCell = rowEl.querySelector('td[data-stage="fqa"]');

                    const isCellInProcess = (stCell) => {
                        if (!stCell || stCell.classList.contains('uq-state-completed')) return false;
                        if (stCell.classList.contains('uq-state-inprogress')) return true;
                        const ipChk = stCell.querySelector('.uq-chk-ip');
                        if (ipChk && ipChk.checked) return true;
                        const tmName = stCell.querySelector('.uq-tm-name');
                        if (tmName && tmName.textContent.trim() !== '') return true;
                        const sel = stCell.querySelector('.uq-assign-dropdown-wrap select');
                        return !!(sel && ((sel.getAttribute('data-assigned') || '').trim() !== '' || (sel.value || '').trim() !== ''));
                    };
                    const fqaOk = fqaCell && fqaCell.classList.contains('uq-state-completed');

                    if (!fqaOk || isCellInProcess(ceCell) || isCellInProcess(refCell)) {
                        if (element) {
                            element.value = element.getAttribute('data-prev') || '';
                        }
                        showNotification('danger', 'Cannot move! FQA must be Completed, and any in-process CE or REF Assignment must be Completed.');
                        return;
                    }
                }
            }
            
            // --- BACKDATE PREVENTION LOGIC START ---
            if ((field.includes('start_time') || field.includes('end_time')) && value !== '') {
                const now = new Date();
                const currentHour = String(now.getHours()).padStart(2, '0');
                const currentMinute = String(now.getMinutes()).padStart(2, '0');
                const currentTime = currentHour + ':' + currentMinute;

                // Compare selected time with current time (Forces ONLY current time)
                if (value !== currentTime) {
                    if (element) {
                        element.value = currentTime; 
                        value = currentTime;
                    } else {
                        return;
                    }
                }
            }
            // --- BACKDATE PREVENTION LOGIC END ---

            fetch('ce_assign_tm.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'ajax=inline_edit&ce_id=' + ceId + '&field=' + encodeURIComponent(field) + '&value=' + encodeURIComponent(value)
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) { 
                    updateStatsCards(data.stats);
                    if (element) {
                        element.setAttribute('data-prev', value);
                    }
                    if (field === 'remarks' && value === 'Moved') {
                        showNotification('success', 'Job moved to LE Assign successfully!');
                        const rowEl = document.getElementById('row-' + ceId);
                        if (rowEl) {
                            rowEl.style.transition = 'all 0.4s ease';
                            rowEl.style.opacity = '0';
                            setTimeout(() => { 
                                rowEl.remove(); 
                            }, 400);
                        }
                    } else {
                        showNotification('success', 'Value updated successfully!'); 
                    }
                } 
                else { 
                    if (element) {
                        element.value = element.getAttribute('data-prev') || '';
                    }
                    showNotification('danger', data.message || 'Update failed'); 
                }
            }).catch(error => { 
                console.error('Error:', error); 
                if (element) {
                    element.value = element.getAttribute('data-prev') || '';
                }
            });
        }

        // Move CE Job button handler (Preserves exact CE/REF/FQA Completed validation)
        function moveCeJob(ceId, isClientCrx = false) {
            const rowEl = document.getElementById('row-' + ceId);
            if (rowEl && isClientCrx) {
                const anyDone = ['ce', 'ref_qc', 'ref', 'fqa', 'rework'].some(st => {
                    const c = rowEl.querySelector(`td[data-stage="${st}"]`);
                    return c && c.classList.contains('uq-state-completed');
                });
                if (!anyDone) {
                    showNotification('danger', 'Please complete at least one stage before moving Client-CRX.');
                    return;
                }
            } else if (rowEl) {
                const ceCell = rowEl.querySelector('td[data-stage="ce"]');
                const refCell = rowEl.querySelector('td[data-stage="ref"]');
                const fqaCell = rowEl.querySelector('td[data-stage="fqa"]');

                const isCellInProcess = (stCell) => {
                    if (!stCell || stCell.classList.contains('uq-state-completed')) return false;
                    if (stCell.classList.contains('uq-state-inprogress')) return true;
                    const ipChk = stCell.querySelector('.uq-chk-ip');
                    if (ipChk && ipChk.checked) return true;
                    const tmName = stCell.querySelector('.uq-tm-name');
                    if (tmName && tmName.textContent.trim() !== '') return true;
                    const sel = stCell.querySelector('.uq-assign-dropdown-wrap select');
                    return !!(sel && ((sel.getAttribute('data-assigned') || '').trim() !== '' || (sel.value || '').trim() !== ''));
                };
                const fqaOk = fqaCell && fqaCell.classList.contains('uq-state-completed');

                if (!fqaOk || isCellInProcess(ceCell) || isCellInProcess(refCell)) {
                    showNotification('danger', 'Cannot move! FQA must be Completed, and any in-process CE or REF Assignment must be Completed.');
                    return;
                }
            }

            if (!confirm('Are you sure you want to move this job?')) {
                return;
            }

            showLoading();
            fetch('ce_assign_tm.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'ajax=move_ce&ce_id=' + encodeURIComponent(ceId)
            })
            .then(response => response.json())
            .then(data => {
                hideLoading();
                if (data.success) {
                    updateStatsCards(data.stats);
                    showNotification('success', 'Job moved to LE Assign successfully!');
                    if (rowEl) {
                        rowEl.style.transition = 'all 0.4s ease';
                        rowEl.style.opacity = '0';
                        setTimeout(() => {
                            rowEl.remove();
                        }, 400);
                    }
                } else {
                    showNotification('danger', data.message || 'Failed to move job');
                }
            })
            .catch(error => {
                hideLoading();
                console.error('Error:', error);
                showNotification('danger', 'Network error. Please try again.');
            });
        }
        
        // Quick assign function with instant TM badge update
        function quickAssign(ceId, jobId, type, selectElement) {
            const selectedValue = (selectElement.value || '').trim();
            const isTlOrSubtl = <?= $is_tl_or_subtl ? 'true' : 'false' ?>;
            const currentUsername = <?= json_encode($current_username) ?>;
            const assignedVal = (selectElement.getAttribute('data-assigned') || '').trim();
            const prevVal = (selectElement.getAttribute('data-previous') || assignedVal).trim();
            
            // If empty selection: if already assigned and TL/SubTL, unassign back to Assign button; otherwise revert
            if (!selectedValue) {
                if (assignedVal === '' || !isTlOrSubtl) {
                    selectElement.value = assignedVal;
                    return;
                }
            }
            
            // Permission check for Executive
            if (!isTlOrSubtl) {
                // Rule 1: Once assigned, Executive cannot change/reassign
                if (assignedVal !== '') {
                    showNotification('warning', 'Only SubTL and Team Lead have access to reassign members.');
                    selectElement.value = assignedVal;
                    selectElement.setAttribute('data-previous', assignedVal);
                    return;
                }
                
                // Rule 2: Unassigned task: Executive can ONLY assign themself
                if (selectedValue !== currentUsername) {
                    showNotification('warning', 'Only SubTL and Team Lead have access to assign to other members.');
                    selectElement.value = '';
                    selectElement.setAttribute('data-previous', '');
                    return;
                }
            }
            
            const selectedOption = selectElement.options[selectElement.selectedIndex];
            const tmName = selectedOption.getAttribute('data-name') || selectedValue;
            
            let typeLabel = 'Content';
            if(type === 'images') typeLabel = 'Images';
            if(type === 'fqa') typeLabel = 'FQA';
            if(type === 'rework') typeLabel = 'Rework';
            if(type === 'ref_qc') typeLabel = 'REF/QC';
            
            showLoading();
            selectElement.disabled = true;
            
            fetch('ce_assign_tm.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'ajax=quick_assign&ce_id=' + encodeURIComponent(ceId) + '&job_id=' + encodeURIComponent(jobId) + '&type=' + encodeURIComponent(type) + '&assigned_to=' + encodeURIComponent(selectedValue)
            })
            .then(response => response.json())
            .then(data => {
                hideLoading();
                selectElement.disabled = false;
                if (data.success) {
                    if (typeof updateStatsCards === 'function') {
                        updateStatsCards(data.stats);
                    }
                    showNotification('success', selectedValue ? `${typeLabel} assigned to ${tmName} successfully!` : `${typeLabel} unassigned successfully!`);
                    if (selectedValue) {
                        const rowEl = document.getElementById('row-' + ceId);
                        if (rowEl) rowEl.classList.add('assigned');
                    }
                    selectElement.setAttribute('data-assigned', selectedValue);
                    selectElement.setAttribute('data-previous', selectedValue);

                    // Update cell UI to show member name + two checkboxes, or reset to Blue Assign button
                    const cell = selectElement.closest('td.uq-assign-cell');
                    if (cell) {
                        if (!selectedValue) {
                            uqResetCellToUnassigned(cell);
                        } else {
                            const stageMap = { content: 'ce', images: 'ref', ref_qc: 'ref_qc', rework: 'rework', fqa: 'fqa' };
                            const stageName = stageMap[type] || 'fqa';
                            const currSt = uqGetCellPrevState(cell);
                            const nextSt = (currSt === 'Need to Assign') ? 'Assigned' : currSt;
                            uqOnMemberAssigned(
                                cell,
                                selectedValue,
                                tmName,
                                isTlOrSubtl,
                                nextSt,
                                `uqCeToggleStatus(this, ${ceId}, '${stageName}', 'In Progress')`,
                                `uqCeToggleStatus(this, ${ceId}, '${stageName}', 'Completed')`,
                                true,
                                `uqCeTogglePause(this, ${ceId}, '${stageName}')`
                            );
                        }
                    }
                } else {
                    showNotification('danger', data.message || 'Failed to assign TM');
                    selectElement.value = assignedVal || '';
                    selectElement.setAttribute('data-previous', assignedVal || '');
                }
            })
            .catch(error => {
                hideLoading(); 
                selectElement.disabled = false;
                showNotification('danger', 'Network error. Please try again.');
                selectElement.value = assignedVal || '';
                selectElement.setAttribute('data-previous', assignedVal || '');
            });
        }
        // Show full assignment modal
        function showFullAssignment(ceId, jobId) {
            const modal = new bootstrap.Modal(document.getElementById('assignmentModal'));
            const modalBody = document.getElementById('modalBody');
            
            // Show loading
            modalBody.innerHTML = `
                <div class="text-center p-4">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <p class="mt-2 small">Loading assignment form...</p>
                </div>
            `;
            modal.show();
            
            // Load assignment form via AJAX
            fetch('get_assignment_form.php?ce_id=' + ceId + '&job_id=' + jobId)
                .then(response => response.text())
                .then(html => {
                    modalBody.innerHTML = html;
                })
                .catch(error => {
                    modalBody.innerHTML = '<div class="alert alert-danger">Error loading form. Please try again.</div>';
                });
        }

        
        // Auto-refresh every 5 minutes
          </script>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script>
        $(document).ready(function() {
            // Activate Search + Dropdown
            $('#clientSearchDropdown').select2({
                width: '100%'
            });
        });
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
    function updateCeRecDatePurple() {
        var now = new Date();
        var curDate = now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0') + '-' + String(now.getDate()).padStart(2, '0');
        var curTime = String(now.getHours()).padStart(2, '0') + ':' + String(now.getMinutes()).padStart(2, '0');
        document.querySelectorAll('tr[data-date]').forEach(function(row) {
            var d = row.getAttribute('data-date') || '';
            var cell = row.querySelector('.col-rec-date');
            if (!cell || !d) return;
            if (d < curDate || (d === curDate && curTime >= '14:00')) {
                cell.classList.add('cell-light-purple');
            }
        });
    }
    document.addEventListener('DOMContentLoaded', updateCeRecDatePurple);
    setInterval(updateCeRecDatePurple, 60000);
})();
</script>
</body>
</html>
