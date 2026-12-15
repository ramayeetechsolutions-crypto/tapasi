<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
ini_set('display_errors', 1);
error_reporting(E_ALL);

if (!isset($_SESSION['username'])) {
    header("Location: ../index.php");
    exit;
}

require 'db.php';

function h($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES);
}

$current_user = $_SESSION['username'] ?? '';
$employee_id  = (int)($_SESSION['uid'] ?? 0);
$current_user_name = '';
$tl_role = 0;

if ($employee_id > 0) {
    $u_stmt = $mysqli->prepare("SELECT employee_name, user_role_id FROM employee_master WHERE employee_id = ?");
    if ($u_stmt) {
        $u_stmt->bind_param("i", $employee_id);
        $u_stmt->execute();
        $u_stmt->bind_result($current_user_name, $tl_role);
        $u_stmt->fetch();
        $u_stmt->close();
    }
}

// Fetch employee username -> name lookup for displaying assigned TMs
$emp_lookup = [];
$emp_res = $mysqli->query("SELECT employee_username, employee_name FROM employee_master");
if ($emp_res) {
    while ($er = $emp_res->fetch_assoc()) {
        $emp_lookup[trim($er['employee_username'])] = trim($er['employee_name']);
    }
}

// Fetch Image Team Members for Assignment Dropdown
$image_tms = [];
$tm_sql = "SELECT em.employee_username, em.employee_name
           FROM employee_master em
           LEFT JOIN team_master tm ON em.team_id = tm.team_id
           WHERE em.status = 'Active'
             AND (
                 LOWER(COALESCE(tm.team_name, '')) LIKE '%image%'
                 OR TRIM(em.reporting_manager) = ?
                 OR EXISTS (
                     SELECT 1 FROM employee_master rm
                     LEFT JOIN team_master rtm ON rm.team_id = rtm.team_id
                     WHERE TRIM(rm.employee_name) = TRIM(em.reporting_manager)
                       AND LOWER(COALESCE(rtm.team_name, '')) LIKE '%image%'
                 )
             )
           ORDER BY em.employee_name ASC";
$tm_stmt = $mysqli->prepare($tm_sql);
if ($tm_stmt) {
    $tm_stmt->bind_param("s", $current_user_name);
    $tm_stmt->execute();
    $tm_res = $tm_stmt->get_result();
    while ($tr = $tm_res->fetch_assoc()) {
        $image_tms[] = $tr;
    }
    $tm_stmt->close();
}

// Handle POST Actions (Assign Image/Table/WP or Update Remarks/Despatch)
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    $job_id = (int)($_POST['job_id'] ?? 0);

    if ($action === 'assign_to_me' || $action === 'complete_task') {
        header('Content-Type: application/json');
        $valid_fields = ['Image_user', 'Table_user', 'WPContent_user'];

        if ($action === 'assign_to_me') {
            $field = $_POST['field'] ?? '';
            if ($job_id <= 0 || $current_user === '' || !in_array($field, $valid_fields, true)) {
                echo json_encode(['success' => false, 'error' => 'Invalid request.']);
                exit;
            }
            $cur_res = $mysqli->query("SELECT `$field`, instruction_to_image FROM unique_xml_jobs WHERE job_id = $job_id LIMIT 1");
            if (!$cur_res || !($cur_row = $cur_res->fetch_assoc())) {
                echo json_encode(['success' => false, 'error' => 'Job record not found.']);
                exit;
            }
            if ($field === 'Image_user') {
                $inst = strtolower(trim((string)($cur_row['instruction_to_image'] ?? '')));
                if ($inst === '' || $inst === '-' || $inst === 'no images') {
                    echo json_encode(['success' => false, 'error' => 'Image task is N/A for this job.']);
                    exit;
                }
            }
            $cur_val = trim((string)($cur_row[$field] ?? ''));
            if ($cur_val !== '' && $cur_val !== '-') {
                $msg = (strcasecmp($cur_val, 'N/A') === 0 || strcasecmp($cur_val, 'NA') === 0)
                    ? 'This task is N/A.'
                    : 'Task is already assigned.';
                echo json_encode(['success' => false, 'error' => $msg]);
                exit;
            }
            $assign_value = $current_user . '/' . date('d-m');
            $upd = $mysqli->prepare("UPDATE unique_xml_jobs SET `$field`=?, updated_at=NOW(), updated_by=? WHERE job_id=?");
            if ($upd) {
                $upd->bind_param("ssi", $assign_value, $current_user, $job_id);
                if ($upd->execute()) {
                    echo json_encode(['success' => true, 'message' => 'Task assigned successfully.']);
                } else {
                    echo json_encode(['success' => false, 'error' => 'Database update failed.']);
                }
                $upd->close();
            } else {
                echo json_encode(['success' => false, 'error' => 'Failed to prepare statement.']);
            }
            exit;
        }

        if ($action === 'complete_task') {
            $field = $_POST['field'] ?? '';
            $seq_number = trim((string)($_POST['seq_number'] ?? ''));
            if ($job_id <= 0 || $current_user === '' || !in_array($field, $valid_fields, true)) {
                echo json_encode(['success' => false, 'error' => 'Invalid request.']);
                exit;
            }
            if ($seq_number === '') {
                echo json_encode(['success' => false, 'error' => 'Please enter a value.']);
                exit;
            }
            $cur_res = $mysqli->query("SELECT `$field` FROM unique_xml_jobs WHERE job_id = $job_id LIMIT 1");
            if (!$cur_res || !($cur_row = $cur_res->fetch_assoc())) {
                echo json_encode(['success' => false, 'error' => 'Job record not found.']);
                exit;
            }
            $tokens = array_values(array_filter(array_map('trim', explode(',', (string)$cur_row[$field])), fn($t) => $t !== '' && $t !== '-'));
            $match_idx = -1;
            $matched_uname = $current_user;
            foreach ($tokens as $idx => $tok) {
                $uname = trim(explode('/', $tok)[0]);
                if (strcasecmp($uname, $current_user) === 0) {
                    $match_idx = $idx;
                    $matched_uname = $uname;
                    break;
                }
            }
            if ($match_idx === -1) {
                echo json_encode(['success' => false, 'error' => 'Action Denied: You can only complete tasks assigned to you.']);
                exit;
            }
            $tokens[$match_idx] = $matched_uname . '/' . date('d-m') . '/' . $seq_number . ' ✓';
            $new_val = implode(', ', $tokens);
            $upd = $mysqli->prepare("UPDATE unique_xml_jobs SET `$field`=?, updated_at=NOW(), updated_by=? WHERE job_id=?");
            if ($upd) {
                $upd->bind_param("ssi", $new_val, $current_user, $job_id);
                if ($upd->execute()) {
                    echo json_encode(['success' => true, 'message' => 'Task marked as completed.']);
                } else {
                    echo json_encode(['success' => false, 'error' => 'Database update failed.']);
                }
                $upd->close();
            } else {
                echo json_encode(['success' => false, 'error' => 'Failed to prepare statement.']);
            }
            exit;
        }
    }

    if ($action === 'assign_image_tasks' && $job_id > 0) {
        $existing_row = [];
        $ex_res = $mysqli->query("SELECT Image_user, Table_user, WPContent_user FROM unique_xml_jobs WHERE job_id = $job_id LIMIT 1");
        if ($ex_res) {
            $existing_row = $ex_res->fetch_assoc() ?: [];
        }

        $resolveAssignInput = function($postKey, $dbCol) use ($existing_row) {
            $raw = $_POST[$postKey] ?? [];
            if (is_array($raw)) {
                $vals = array_values(array_filter(array_map('trim', $raw), fn($v) => $v !== ''));
                if (empty($vals)) return '';
                if (in_array('N/A', $vals, true) && count($vals) === 1) return 'N/A';
                $vals = array_values(array_filter($vals, fn($v) => $v !== 'N/A'));
                if (empty($vals)) return 'N/A';

                $existing_map = [];
                $ex_tokens = array_filter(array_map('trim', explode(',', (string)($existing_row[$dbCol] ?? ''))));
                foreach ($ex_tokens as $et) {
                    $eu = trim(explode('/', $et)[0]);
                    if ($eu !== '') $existing_map[$eu] = $et;
                }
                $out = [];
                foreach ($vals as $u) {
                    $out[] = $existing_map[$u] ?? $u;
                }
                return implode(', ', $out);
            }
            $val = trim((string)$raw);
            if ($val === '' || strcasecmp($val, 'N/A') === 0) return $val;
            $ex_tokens = array_filter(array_map('trim', explode(',', (string)($existing_row[$dbCol] ?? ''))));
            foreach ($ex_tokens as $et) {
                $eu = trim(explode('/', $et)[0]);
                if (strcasecmp($eu, $val) === 0) return $et;
            }
            return $val;
        };

        $img_u = $resolveAssignInput('image_user', 'Image_user');
        $tbl_u = $resolveAssignInput('table_user', 'Table_user');
        $wp_u  = $resolveAssignInput('wp_user', 'WPContent_user');

        $upd = $mysqli->prepare("UPDATE unique_xml_jobs SET Image_user=?, Table_user=?, WPContent_user=?, updated_at=NOW(), updated_by=? WHERE job_id=?");
        if ($upd) {
            $upd->bind_param("ssssi", $img_u, $tbl_u, $wp_u, $current_user, $job_id);
            if ($upd->execute()) {
                $message = "Image tasks assigned successfully.";
                $message_type = "success";
            } else {
                $message = "Failed to assign tasks: " . $upd->error;
                $message_type = "danger";
            }
            $upd->close();
        }
    } elseif ($action === 'update_image_details' && $job_id > 0) {
        $img_inst       = trim($_POST['instruction_to_image'] ?? '');
        $img_path       = trim($_POST['image_path'] ?? '');
        $desp_raw       = trim($_POST['despatched_date'] ?? '');
        $despatched_dt  = !empty($desp_raw) ? date('Y-m-d H:i:s', strtotime($desp_raw)) : null;
        $remarks        = trim($_POST['remarks'] ?? '');

        $upd = $mysqli->prepare("UPDATE unique_xml_jobs SET instruction_to_image=?, image_path=?, despatched_date=?, remarks=?, updated_at=NOW(), updated_by=? WHERE job_id=?");
        if ($upd) {
            $upd->bind_param("sssssi", $img_inst, $img_path, $despatched_dt, $remarks, $current_user, $job_id);
            if ($upd->execute()) {
                $message = "Job details updated successfully.";
                $message_type = "success";
            } else {
                $message = "Failed to update job details: " . $upd->error;
                $message_type = "danger";
            }
            $upd->close();
        }
    } elseif ($action === 'delete_job' && $job_id > 0) {
        $mysqli->begin_transaction();
        try {
            $stmt1 = $mysqli->prepare("DELETE FROM unique_xml_jobs WHERE job_id = ?");
            $stmt1->bind_param("i", $job_id);
            $stmt1->execute();
            $stmt1->close();

            $stmt2 = $mysqli->prepare("DELETE FROM jobs WHERE job_id = ?");
            $stmt2->bind_param("i", $job_id);
            $stmt2->execute();
            $stmt2->close();

            $mysqli->commit();
            $message = "Record deleted successfully!";
            $message_type = "success";
        } catch (Exception $e) {
            $mysqli->rollback();
            $message = "Error deleting record: " . $e->getMessage();
            $message_type = "danger";
        }
    }
}

// Helper functions (matching xml_unique_start.php)
function formatDateTimeDisp($dt) {
    $v = trim((string)$dt);
    if ($v === '' || $v === '0000-00-00' || $v === '0000-00-00 00:00:00') return '-';
    $ts = strtotime($v);
    return $ts ? date('d-M-Y H:i', $ts) : h($v);
}

function getUserColorClass($val) {
    $v = trim((string)$val);
    if (strcasecmp($v, 'N/A') === 0 || strcasecmp($v, 'NA') === 0) return 'bg-cell-na';
    if ($v === '' || $v === '-') return 'bg-cell-unassigned';
    $tokens = array_values(array_filter(array_map('trim', explode(',', $v)), fn($t) => $t !== '' && $t !== '-'));
    if (empty($tokens)) return 'bg-cell-unassigned';
    foreach ($tokens as $tok) {
        $low = strtolower($tok);
        if (strpos($tok, '✓') === false && strpos($low, 'done') === false && strpos($low, 'completed') === false) {
            return 'bg-cell-assigned';
        }
    }
    return 'bg-cell-completed';
}

function getUserCellStyle($cls) {
    $reset = '--bs-table-bg:transparent;--bs-table-accent-bg:transparent;--bs-table-bg-state:transparent;--bs-table-bg-type:transparent;box-shadow:none !important;vertical-align:middle !important;text-align:center !important;';
    if ($cls === 'bg-cell-unassigned') {
        return $reset . 'background-color:#0d6efd !important;background:#0d6efd !important;color:#ffffff !important;font-weight:bold !important;';
    }
    if ($cls === 'bg-cell-assigned') {
        return $reset . 'background-color:#fd7e14 !important;background:#fd7e14 !important;color:#ffffff !important;font-weight:bold !important;';
    }
    if ($cls === 'bg-cell-completed') {
        return $reset . 'background-color:#198754 !important;background:#198754 !important;color:#ffffff !important;font-weight:bold !important;';
    }
    return $reset . 'background-color:#f8f9fa !important;background:#f8f9fa !important;color:#212529 !important;font-weight:500 !important;';
}

function renderUserVal($val) {
    global $emp_lookup;
    $v = trim((string)$val);
    if (strcasecmp($v, 'N/A') === 0 || strcasecmp($v, 'NA') === 0) return 'N/A';
    if ($v === '' || $v === '-') return 'Assign';
    $tokens = array_values(array_filter(array_map('trim', explode(',', $v)), fn($t) => $t !== ''));
    $mapped = [];
    foreach ($tokens as $tok) {
        $parts = preg_split('/[\/\s]+/', $tok);
        $uname = $parts[0] ?? '';
        if ($uname !== '' && isset($emp_lookup[$uname])) {
            $tok = preg_replace('/^' . preg_quote($uname, '/') . '/', $emp_lookup[$uname], $tok, 1);
        }
        $mapped[] = h($tok);
    }
    return implode(', ', $mapped);
}

function resolveImageTaskVal($is_col_na, $user_val) {
    $u = trim((string)$user_val);
    if (strcasecmp($u, 'N/A') === 0 || strcasecmp($u, 'NA') === 0) return 'N/A';
    if ($is_col_na && ($u === '' || $u === '-')) return 'N/A';
    if ($u === '' || $u === '-') return '-';
    return $u;
}

function isAssignedToUser($val, $username) {
    if ($username === '') return false;
    $tokens = array_filter(array_map('trim', explode(',', (string)$val)));
    foreach ($tokens as $tok) {
        $uname = trim(explode('/', $tok)[0]);
        if (strcasecmp($uname, $username) === 0) return true;
    }
    return false;
}

function isUserTaskDone($val, $username) {
    $tokens = array_filter(array_map('trim', explode(',', (string)$val)));
    foreach ($tokens as $tok) {
        $uname = trim(explode('/', $tok)[0]);
        if (strcasecmp($uname, $username) === 0 && strpos($tok, '✓') !== false) return true;
    }
    return false;
}

function renderProcessTaskCell($val, $cls, $jid, $field, $current_user) {
    global $emp_lookup;
    $v = trim((string)$val);
    if (strcasecmp($v, 'N/A') === 0 || strcasecmp($v, 'NA') === 0) {
        return 'N/A';
    }
    if ($cls === 'bg-cell-unassigned') {
        return '<button type="button" class="uq-assign-text-btn" '
            . 'onclick="assignTask(' . (int)$jid . ', \'' . h($field) . '\')">'
            . 'Assign</button>';
    }
    if ($cls === 'bg-cell-assigned') {
        $tokens = array_values(array_filter(array_map('trim', explode(',', $v)), fn($t) => $t !== '' && $t !== '-'));
        $is_mine = isAssignedToUser($v, $current_user) && !isUserTaskDone($v, $current_user);
        if ($is_mine && count($tokens) === 1) {
            $uname = trim(explode('/', $tokens[0])[0]);
            $disp_name = $emp_lookup[$uname] ?? $uname;
            return '<div class="uq-inline-complete">'
                . '<span class="uq-assignee-name">' . h($disp_name) . '</span>'
                . '<input type="text" id="seq_' . h($field) . '_' . (int)$jid . '" class="form-control shadow-none" '
                . 'placeholder="#" onkeydown="if(event.key===\'Enter\'){event.preventDefault();completeTask(' . (int)$jid . ',\'' . h($field) . '\');}">'
                . '<button type="button" class="btn uq-tick-btn" '
                . 'onclick="completeTask(' . (int)$jid . ', \'' . h($field) . '\')" title="Complete Task">✓</button>'
                . '</div>';
        }
        return '<span class="fw-semibold text-white" style="font-size:11.5px;">' . renderUserVal($v) . '</span>';
    }
    return '<span class="text-white" style="font-size:11.5px; font-weight:700;">' . renderUserVal($v) . '</span>';
}

// Filters
$search        = trim($_GET['search'] ?? '');
$filter_client = trim($_GET['client'] ?? '');
$filter_status = trim($_GET['status'] ?? '');
$filter_month  = trim($_GET['month'] ?? '');
$from_date     = trim($_GET['from_date'] ?? '');
$to_date       = trim($_GET['to_date'] ?? '');

// Fetch all team_client_name values from client_master for Client filter
$clients_list = [];
$cl_res = $mysqli->query("SELECT DISTINCT TRIM(team_client_name) AS team_client_name FROM client_master WHERE team_client_name IS NOT NULL AND TRIM(team_client_name) != '' ORDER BY team_client_name ASC");
if ($cl_res) {
    while ($cl_row = $cl_res->fetch_assoc()) {
        $clients_list[] = $cl_row['team_client_name'];
    }
}

$rec_date_expr = "CASE WHEN cjt.rec_date IS NOT NULL AND CAST(cjt.rec_date AS CHAR) NOT IN ('', '0000-00-00', '0000-00-00 00:00:00') THEN cjt.rec_date ELSE j.job_date END";

$where = [];
$params = [];
$types = '';

// Only XML jobs that have Image work (instruction_to_image present or Image/Table/WP assigned)
$where[] = "jm.job_name LIKE '%XML%'";
$where[] = "(
    (cjt.instruction_to_image IS NOT NULL AND TRIM(cjt.instruction_to_image) != '' AND TRIM(cjt.instruction_to_image) != '-' AND LOWER(TRIM(cjt.instruction_to_image)) != 'no images')
    OR (cjt.Image_user IS NOT NULL AND TRIM(cjt.Image_user) NOT IN ('', '-', 'N/A', 'NA'))
    OR (cjt.Table_user IS NOT NULL AND TRIM(cjt.Table_user) NOT IN ('', '-', 'N/A', 'NA'))
    OR (cjt.WPContent_user IS NOT NULL AND TRIM(cjt.WPContent_user) NOT IN ('', '-', 'N/A', 'NA'))
)";

if ($search !== '') {
    $where[] = "(c.client_name LIKE ? OR c.team_client_name LIKE ? OR j.journal_issue LIKE ? OR cjt.journal_name_client LIKE ? OR cjt.issue LIKE ? OR j.article LIKE ? OR cjt.articles LIKE ? OR cjt.remarks LIKE ?)";
    $like = "%$search%";
    $params = array_merge($params, [$like, $like, $like, $like, $like, $like, $like, $like]);
    $types .= "ssssssss";
}
if ($filter_client !== '') {
    $where[] = "(TRIM(c.client_name) = ? OR TRIM(c.team_client_name) = ?)";
    $params[] = $filter_client;
    $params[] = $filter_client;
    $types .= "ss";
}
if ($filter_month !== '') {
    $where[] = "DATE_FORMAT($rec_date_expr, '%Y-%m') = ?";
    $params[] = $filter_month;
    $types .= "s";
}
if ($from_date !== '') {
    $where[] = "DATE($rec_date_expr) >= ?";
    $params[] = $from_date;
    $types .= "s";
}
if ($to_date !== '') {
    $where[] = "DATE($rec_date_expr) <= ?";
    $params[] = $to_date;
    $types .= "s";
}

$where_sql = "WHERE " . implode(" AND ", $where);

$sql = "SELECT
            j.job_id, j.job_date, j.client_id, c.client_name, c.team_client_name,
            j.journal_issue, j.article,
            cjt.rec_date, cjt.journal_name_client, cjt.issue, cjt.articles,
            cjt.instruction_to_image, cjt.image_path,
            cjt.Image_user, cjt.Table_user, cjt.WPContent_user,
            cjt.despatched_date, cjt.remarks, cjt.job_status
        FROM jobs j
        JOIN client_master c ON j.client_id = c.client_id
        JOIN job_master jm ON j.process_id = jm.job_id
        LEFT JOIN unique_xml_jobs cjt ON cjt.job_id = j.job_id
        $where_sql
        ORDER BY $rec_date_expr DESC, j.job_id DESC";

$stmt = $mysqli->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$res = $stmt->get_result();

$rows = [];
$stat_total = 0;
$stat_unassigned = 0;
$stat_inprogress = 0;
$stat_completed = 0;

while ($r = $res->fetch_assoc()) {

    $inst = trim((string)($r['instruction_to_image'] ?? ''));
    $img_na = ($inst === '' || $inst === '-' || strtolower($inst) === 'no images');

    $valImg = resolveImageTaskVal($img_na, $r['Image_user'] ?? '');
    $valTbl = resolveImageTaskVal(false, $r['Table_user'] ?? '');
    $valWp  = resolveImageTaskVal(false, $r['WPContent_user'] ?? '');

    $clsImg = getUserColorClass($valImg);
    $clsTbl = getUserColorClass($valTbl);
    $clsWp  = getUserColorClass($valWp);

    $classes = [$clsImg, $clsTbl, $clsWp];
    $has_unassigned = in_array('bg-cell-unassigned', $classes, true);
    $has_assigned   = in_array('bg-cell-assigned', $classes, true);
    $has_completed  = in_array('bg-cell-completed', $classes, true);

    if ($has_assigned) {
        $row_state = 'inprogress';
    } elseif ($has_unassigned && !$has_completed) {
        $row_state = 'unassigned';
    } elseif (!$has_unassigned && !$has_assigned && $has_completed) {
        $row_state = 'completed';
    } elseif ($has_unassigned) {
        $row_state = 'unassigned';
    } else {
        $row_state = 'completed';
    }

    if ($filter_status !== '' && $filter_status !== $row_state) {
        continue;
    }

    $stat_total++;
    if ($row_state === 'unassigned') $stat_unassigned++;
    elseif ($row_state === 'inprogress') $stat_inprogress++;
    elseif ($row_state === 'completed') $stat_completed++;

    $r['_valImg'] = $valImg;
    $r['_valTbl'] = $valTbl;
    $r['_valWp']  = $valWp;
    $r['_clsImg'] = $clsImg;
    $r['_clsTbl'] = $clsTbl;
    $r['_clsWp']  = $clsWp;
    $rows[] = $r;
}
$stmt->close();

require 'header.php';
?>
<style>
    html body .sys-kpi-card.kpi-slate { --kpi-accent: #8b5cf6; --kpi-accent-end: #7c3aed; --kpi-sub-color: #7c3aed; background: linear-gradient(135deg, #f5f3ff 0%, #ede9fe 100%) !important; background-color: #f5f3ff !important; }
    html body .sys-kpi-card.kpi-blue { background: linear-gradient(135deg, #eef2ff 0%, #e0e7ff 100%) !important; background-color: #eef2ff !important; }
    html body .sys-kpi-card.kpi-amber { background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%) !important; background-color: #fffbeb !important; }
    html body .sys-kpi-card.kpi-emerald { background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%) !important; background-color: #ecfdf5 !important; }
    .uq-image-page .uq-table {
        border-collapse: separate !important;
        border-spacing: 0 !important;
        table-layout: fixed !important;
        width: max-content !important;
        min-width: 100% !important;
    }
    .uq-image-page .uq-table thead {
        position: static !important;
    }
    .uq-image-page .uq-table thead th {
        position: sticky !important;
        top: 0 !important;
        z-index: 100 !important;
        background: #6c757d !important;
        background-color: #6c757d !important;
        border-top: 1px solid rgba(255, 255, 255, 0.2) !important;
        border-right: 1px solid rgba(255, 255, 255, 0.2) !important;
        border-bottom: 1px solid #5a6268 !important;
        overflow: hidden !important;
        text-overflow: ellipsis !important;
        box-sizing: border-box !important;
    }
    .uq-image-page .uq-table thead th:first-child {
        border-left: 1px solid rgba(255, 255, 255, 0.2) !important;
    }
    .uq-image-page .uq-table tbody td {
        border-right: 1px solid #e2e8f0 !important;
        border-bottom: 1px solid #e2e8f0 !important;
        box-sizing: border-box !important;
    }
    .uq-image-page .uq-table tbody td:first-child {
        border-left: 1px solid #e2e8f0 !important;
    }
    .uq-image-page .uq-table thead th:nth-child(1),
    .uq-image-page .uq-table tbody td:nth-child(1) {
        width: 60px !important; min-width: 60px !important; max-width: 60px !important;
        position: sticky !important; left: 0 !important;
    }
    .uq-image-page .uq-table thead th:nth-child(2),
    .uq-image-page .uq-table tbody td:nth-child(2) {
        width: 155px !important; min-width: 155px !important; max-width: 155px !important;
        position: sticky !important; left: 60px !important;
        white-space: nowrap !important;
    }
    .uq-image-page .uq-table thead th:nth-child(3),
    .uq-image-page .uq-table tbody td:nth-child(3) {
        width: 165px !important; min-width: 165px !important; max-width: 165px !important;
        position: sticky !important; left: 215px !important;
        white-space: normal !important; word-break: break-word !important; overflow-wrap: anywhere !important; overflow: hidden !important;
    }
    .uq-image-page .uq-table thead th:nth-child(4),
    .uq-image-page .uq-table tbody td:nth-child(4) {
        width: 175px !important; min-width: 175px !important; max-width: 175px !important;
        position: sticky !important; left: 380px !important;
        white-space: normal !important; word-break: break-word !important; overflow-wrap: anywhere !important; overflow: hidden !important;
        box-shadow: 2px 0 6px rgba(15, 23, 42, 0.08) !important;
    }
    .uq-image-page .uq-table thead th:nth-child(5),
    .uq-image-page .uq-table tbody td:nth-child(5) { width: 120px !important; min-width: 120px !important; }
    .uq-image-page .uq-table thead th:nth-child(6),
    .uq-image-page .uq-table tbody td:nth-child(6) { width: 140px !important; min-width: 140px !important; }
    .uq-image-page .uq-table thead th:nth-child(7),
    .uq-image-page .uq-table tbody td:nth-child(7),
    .uq-image-page .uq-table td.col-path {
        width: 210px !important; min-width: 210px !important; max-width: 210px !important;
        white-space: nowrap !important; overflow: hidden !important; text-overflow: ellipsis !important;
    }
    .uq-image-page .uq-table thead th:nth-child(8),
    .uq-image-page .uq-table tbody td:nth-child(8) { width: 150px !important; min-width: 150px !important; }
    .uq-image-page .uq-table thead th:nth-child(9),
    .uq-image-page .uq-table tbody td:nth-child(9) { width: 150px !important; min-width: 150px !important; }
    .uq-image-page .uq-table thead th:nth-child(10),
    .uq-image-page .uq-table tbody td:nth-child(10) { width: 150px !important; min-width: 150px !important; }
    .uq-image-page .uq-table thead th:nth-child(11),
    .uq-image-page .uq-table tbody td:nth-child(11) { width: 165px !important; min-width: 165px !important; }
    .uq-image-page .uq-table thead th:nth-child(12),
    .uq-image-page .uq-table tbody td:nth-child(12) { width: 160px !important; min-width: 160px !important; }
    .uq-image-page .uq-table thead th:nth-child(13),
    .uq-image-page .uq-table tbody td:nth-child(13) { width: 130px !important; min-width: 130px !important; }
    .uq-image-page .uq-table thead th:nth-child(-n+4) {
        z-index: 120 !important;
        top: 0 !important;
        overflow: hidden !important;
        white-space: nowrap !important;
        background: #6c757d !important;
        background-color: #6c757d !important;
    }
    .uq-image-page .uq-table tbody td:nth-child(-n+4) {
        z-index: 3 !important;
        background-color: #ffffff !important;
    }
    .uq-image-page .uq-table tbody tr:hover td:nth-child(-n+4) {
        background-color: #f8fafc !important;
    }
    .uq-image-page .uq-assign-text-btn {
        background: transparent !important;
        border: none !important;
        box-shadow: none !important;
        color: #ffffff !important;
        font-weight: 700 !important;
        font-size: 0.78rem !important;
        width: 100% !important;
        padding: 4px 8px !important;
        cursor: pointer !important;
        text-align: center !important;
    }
    .uq-image-page .uq-assign-text-btn:hover {
        text-decoration: underline !important;
        color: #ffffff !important;
    }
</style>
<div class="container-fluid px-4 py-3 uq-image-page">
    <div class="page-title-container">
        <h4><i class="fas fa-clipboard-check"></i> UQ XML Process</h4>
        <a href="uq_xml_process.php" class="btn btn-light btn-sm uq-refresh-btn"><i class="fas fa-sync-alt me-1"></i> Refresh</a>
    </div>

    <?php if ($message !== ''): ?>
        <div class="alert alert-<?= h($message_type) ?> alert-dismissible fade show py-2" role="alert">
            <?= h($message) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    <div id="ajaxAlertPlaceholder"></div>

    <!-- Summary Cards (Super Admin KPI Pattern) -->
    <div class="sys-kpi-grid">
        <div class="sys-kpi-card kpi-slate">
            <div class="sys-kpi-icon"><i class="fas fa-list"></i></div>
            <div class="sys-kpi-body">
                <div class="sys-kpi-label">Total Records</div>
                <div class="sys-kpi-value"><?= number_format($stat_total) ?></div>
                <div class="sys-kpi-sub">Image XML jobs</div>
            </div>
        </div>
        <div class="sys-kpi-card kpi-blue">
            <div class="sys-kpi-icon"><i class="fas fa-user-plus"></i></div>
            <div class="sys-kpi-body">
                <div class="sys-kpi-label">Need to Assign</div>
                <div class="sys-kpi-value"><?= number_format($stat_unassigned) ?></div>
                <div class="sys-kpi-sub">Awaiting assignment</div>
            </div>
        </div>
        <div class="sys-kpi-card kpi-amber">
            <div class="sys-kpi-icon"><i class="fas fa-spinner"></i></div>
            <div class="sys-kpi-body">
                <div class="sys-kpi-label">In Progress</div>
                <div class="sys-kpi-value"><?= number_format($stat_inprogress) ?></div>
                <div class="sys-kpi-sub">Currently active</div>
            </div>
        </div>
        <div class="sys-kpi-card kpi-emerald">
            <div class="sys-kpi-icon"><i class="fas fa-check-circle"></i></div>
            <div class="sys-kpi-body">
                <div class="sys-kpi-label">Completed</div>
                <div class="sys-kpi-value"><?= number_format($stat_completed) ?></div>
                <div class="sys-kpi-sub">All sub-tasks done</div>
            </div>
        </div>
    </div>

    <!-- Filters -->
    <div class="card jobs-filter-card mb-3">
        <div class="card-body py-2 px-3">
            <form method="GET" class="uq-filter-form">
                <div class="uq-filter-field uq-filter-search">
                    <label class="uq-filter-label">Search</label>
                    <input type="text" name="search" class="form-control form-control-sm" placeholder="Search Client / Journal / Article..." value="<?= h($search) ?>">
                </div>
                <div class="uq-filter-field uq-filter-client">
                    <label class="uq-filter-label">Client</label>
                    <select name="client" class="form-select form-select-sm">
                        <option value="">All Clients</option>
                        <?php foreach ($clients_list as $cl): ?>
                            <option value="<?= h($cl) ?>" <?= $filter_client === $cl ? 'selected' : '' ?>><?= h($cl) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="uq-filter-field uq-filter-status">
                    <label class="uq-filter-label">Status</label>
                    <select name="status" class="form-select form-select-sm">
                        <option value="">All Status</option>
                        <option value="unassigned" <?= $filter_status === 'unassigned' ? 'selected' : '' ?>>Need to Assign</option>
                        <option value="inprogress" <?= $filter_status === 'inprogress' ? 'selected' : '' ?>>In Progress</option>
                        <option value="completed" <?= $filter_status === 'completed' ? 'selected' : '' ?>>Completed</option>
                    </select>
                </div>
                <div class="uq-filter-field uq-filter-month">
                    <label class="uq-filter-label">Month</label>
                    <input type="month" name="month" class="form-control form-control-sm" value="<?= h($filter_month) ?>" title="Filter by Month">
                </div>
                <div class="uq-filter-field uq-filter-date">
                    <label class="uq-filter-label">From Date</label>
                    <input type="date" name="from_date" class="form-control form-control-sm" value="<?= h($from_date) ?>" title="From Date">
                </div>
                <div class="uq-filter-field uq-filter-date">
                    <label class="uq-filter-label">To Date</label>
                    <input type="date" name="to_date" class="form-control form-control-sm" value="<?= h($to_date) ?>" title="To Date">
                </div>
                <div class="uq-filter-actions">
                    <button type="submit" class="btn btn-primary btn-sm text-nowrap"><i class="fas fa-filter me-1"></i>Apply Filters</button>
                    <a href="uq_xml_process.php" class="btn btn-outline-secondary btn-sm text-nowrap"><i class="fas fa-undo me-1"></i>Reset</a>
                </div>
            </form>
        </div>
    </div>

    <!-- Table (Exact 13 Columns) -->
    <div class="card jobs-table-card">
        <div class="card-body p-0">
            <div class="table-responsive" style="max-height: 70vh; overflow: auto;">
                <table class="table table-hover mb-0 uq-table">
                    <thead style="position: sticky; top: 0; z-index: 5;">
                        <tr>
                            <th>S.NO</th>
                            <th>REC. DATE (TIME)</th>
                            <th>CLIENT NAME</th>
                            <th>JOURNAL / ISSUE</th>
                            <th>NO.OF ARTICLE</th>
                            <th>IMAGE INST.</th>
                            <th>IMAGE PATH</th>
                            <th>IMAGE</th>
                            <th>TABLE</th>
                            <th>WP</th>
                            <th>DESPATCHED DATE</th>
                            <th>REMARKS</th>
                            <th>ACTION</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($rows)): ?>
                            <tr><td colspan="13" class="text-center text-muted py-4">No Image XML jobs found.</td></tr>
                        <?php else: ?>
                            <?php $sno = 1; foreach ($rows as $row):
                                $rec_disp     = formatDateTimeDisp($row['rec_date'] ?: $row['job_date']);
                                $client_disp  = $row['team_client_name'] ?: $row['client_name'];
                                $journal_disp = trim((string)($row['journal_name_client'] ?: $row['journal_issue']));
                                $art_disp     = trim((string)($row['articles'] ?: $row['article']));
                                $inst_disp    = trim((string)($row['instruction_to_image'] ?? '')) ?: '-';
                                $path_disp    = trim((string)($row['image_path'] ?? '')) ?: '-';
                                $desp_disp    = formatDateTimeDisp($row['despatched_date'] ?? '');
                                $remarks_disp = trim((string)($row['remarks'] ?? '')) ?: '-';
                            ?>
                                <tr>
                                    <td class="col-sno"><?= $sno++ ?></td>
                                    <td class="col-datetime"><?= h($rec_disp) ?></td>
                                    <td class="col-client"><?= h($client_disp) ?></td>
                                    <td class="col-journal"><?= h($journal_disp) ?></td>
                                    <td class="col-article"><?= h($art_disp !== '' ? $art_disp : '-') ?></td>
                                    <td><?= $inst_disp !== '-' ? '<span class="uq-inst-chip">' . h($inst_disp) . '</span>' : '<span class="text-muted">-</span>' ?></td>
                                    <td class="col-path" title="<?= h($path_disp) ?>"><?= h($path_disp) ?></td>
                                    <td class="<?= h($row['_clsImg']) ?>" style="<?= getUserCellStyle($row['_clsImg']) ?>"><?= renderProcessTaskCell($row['_valImg'], $row['_clsImg'], (int)$row['job_id'], 'Image_user', $current_user) ?></td>
                                    <td class="<?= h($row['_clsTbl']) ?>" style="<?= getUserCellStyle($row['_clsTbl']) ?>"><?= renderProcessTaskCell($row['_valTbl'], $row['_clsTbl'], (int)$row['job_id'], 'Table_user', $current_user) ?></td>
                                    <td class="<?= h($row['_clsWp']) ?>" style="<?= getUserCellStyle($row['_clsWp']) ?>"><?= renderProcessTaskCell($row['_valWp'], $row['_clsWp'], (int)$row['job_id'], 'WPContent_user', $current_user) ?></td>
                                    <td class="col-datetime"><?= h($desp_disp) ?></td>
                                    <td class="col-remarks"><?= h($remarks_disp) ?></td>
                                    <td class="text-nowrap">
                                        <div class="d-inline-flex align-items-center gap-1">
                                            <button type="button" class="btn btn-sm uq-icon-btn uq-icon-edit" title="Edit Details"
                                                    onclick="openEditModal(this)"
                                                    data-jobid="<?= (int)$row['job_id'] ?>"
                                                    data-inst="<?= h($row['instruction_to_image'] ?? '') ?>"
                                                    data-path="<?= h($row['image_path'] ?? '') ?>"
                                                    data-desp="<?= !empty($row['despatched_date']) && $row['despatched_date'] !== '0000-00-00 00:00:00' ? date('Y-m-d\TH:i', strtotime($row['despatched_date'])) : '' ?>"
                                                    data-remarks="<?= h($row['remarks'] ?? '') ?>">
                                                <i class="far fa-edit"></i>
                                            </button>
                                            <form method="POST" class="d-inline m-0" onsubmit="return confirm('Are you sure you want to delete this record?');">
                                                <input type="hidden" name="action" value="delete_job">
                                                <input type="hidden" name="job_id" value="<?= (int)$row['job_id'] ?>">
                                                <button type="submit" class="btn btn-sm uq-icon-btn uq-icon-delete" title="Delete Record">
                                                    <i class="fas fa-trash-alt"></i>
                                                </button>
                                            </form>
                                            <button type="button" class="btn btn-sm uq-icon-btn uq-icon-assign" title="Assign Tasks to Team Members"
                                                    onclick="openAssignModal(this)"
                                                    data-jobid="<?= (int)$row['job_id'] ?>"
                                                    data-img="<?= h($row['Image_user'] ?? '') ?>"
                                                    data-tbl="<?= h($row['Table_user'] ?? '') ?>"
                                                    data-wp="<?= h($row['WPContent_user'] ?? '') ?>">
                                                <i class="fas fa-user-tag"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Assign Image / Table / WP Modal (Matching xml_unique_start.php) -->
<div class="modal fade uq-modal" id="assignModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="action" value="assign_image_tasks">
                <input type="hidden" name="job_id" id="assign_job_id">
                <div class="modal-header text-white py-2" style="background-color: #6c757d;">
                    <h6 class="modal-title mb-0"><i class="fas fa-users-cog me-2"></i>Assign Tasks to Team Members</h6>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted mb-3"><i class="fas fa-info-circle me-1"></i> Select the responsible team member for each sub-task.</p>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Image User</label>
                            <select name="image_user" id="assign_img" class="form-select form-select-sm">
                                <option value="">-- Unassigned --</option>
                                <option value="N/A">N/A</option>
                                <?php foreach ($image_tms as $tm): ?>
                                    <option value="<?= h($tm['employee_username']) ?>"><?= h($tm['employee_name']) ?> (<?= h($tm['employee_username']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Table User</label>
                            <select name="table_user" id="assign_tbl" class="form-select form-select-sm">
                                <option value="">-- Unassigned --</option>
                                <option value="N/A">N/A</option>
                                <?php foreach ($image_tms as $tm): ?>
                                    <option value="<?= h($tm['employee_username']) ?>"><?= h($tm['employee_name']) ?> (<?= h($tm['employee_username']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">WPContent User</label>
                            <select name="wp_user" id="assign_wp" class="form-select form-select-sm">
                                <option value="">-- Unassigned --</option>
                                <option value="N/A">N/A</option>
                                <?php foreach ($image_tms as $tm): ?>
                                    <option value="<?= h($tm['employee_username']) ?>"><?= h($tm['employee_name']) ?> (<?= h($tm['employee_username']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-check-circle me-1"></i> Save Assignments</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Image Details Modal -->
<div class="modal fade uq-modal" id="editModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="action" value="update_image_details">
                <input type="hidden" name="job_id" id="edit_job_id">
                <div class="modal-header text-white py-2">
                    <h6 class="modal-title mb-0"><i class="fas fa-edit me-2"></i>Update Image Job Details</h6>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-2">
                        <label class="form-label small fw-bold">Image Inst.</label>
                        <select name="instruction_to_image" id="edit_inst" class="form-select form-select-sm">
                            <option value="">-- Select --</option>
                            <option value="Both">Both</option>
                            <option value="Figure & Inline">Figure & Inline</option>
                            <option value="Figures Only">Figures Only</option>
                            <option value="No Images">No Images</option>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-bold">Image Path</label>
                        <input type="text" name="image_path" id="edit_path" class="form-control form-control-sm">
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-bold">Despatched Date</label>
                        <input type="datetime-local" name="despatched_date" id="edit_desp" class="form-control form-control-sm">
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-bold">Remarks</label>
                        <textarea name="remarks" id="edit_remarks" class="form-control form-control-sm" rows="2"></textarea>
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-primary btn-sm">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function showAjaxAlert(msg, type) {
    var box = document.getElementById('ajaxAlertPlaceholder');
    if (!box) return;
    box.innerHTML = '<div class="alert alert-' + type + ' alert-dismissible fade show py-2" role="alert">'
        + msg + '<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
}

function assignTask(jobId, field) {
    var fd = new FormData();
    fd.append('action', 'assign_to_me');
    fd.append('job_id', jobId);
    fd.append('field', field);
    fetch('uq_xml_process.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            if (res.success) {
                location.reload();
            } else {
                showAjaxAlert(res.error || 'Failed to assign task.', 'danger');
            }
        })
        .catch(() => showAjaxAlert('Network error while assigning task.', 'danger'));
}

function completeTask(jobId, field) {
    var inp = document.getElementById('seq_' + field + '_' + jobId);
    var seqVal = inp ? inp.value.trim() : '';
    if (!seqVal) {
        showAjaxAlert('Please enter a value in the # box before completing.', 'danger');
        if (inp) inp.focus();
        return;
    }
    var fd = new FormData();
    fd.append('action', 'complete_task');
    fd.append('job_id', jobId);
    fd.append('field', field);
    fd.append('seq_number', seqVal);
    fetch('uq_xml_process.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            if (res.success) {
                location.reload();
            } else {
                showAjaxAlert(res.error || 'Failed to complete task.', 'danger');
            }
        })
        .catch(() => showAjaxAlert('Network error while completing task.', 'danger'));
}

function setSingleSelect(selectId, rawVal) {
    var sel = document.getElementById(selectId);
    if (!sel) return;
    var firstTok = (rawVal || '').split(',')[0].trim().split('/')[0].trim();
    if (firstTok === '-' || firstTok === '') firstTok = '';
    sel.value = firstTok;
}

function openAssignModal(el) {
    document.getElementById('assign_job_id').value = el.getAttribute('data-jobid') || '';
    setSingleSelect('assign_img', el.getAttribute('data-img'));
    setSingleSelect('assign_tbl', el.getAttribute('data-tbl'));
    setSingleSelect('assign_wp', el.getAttribute('data-wp'));
    new bootstrap.Modal(document.getElementById('assignModal')).show();
}

function openEditModal(el) {
    document.getElementById('edit_job_id').value = el.getAttribute('data-jobid') || '';
    document.getElementById('edit_inst').value   = el.getAttribute('data-inst') || '';
    document.getElementById('edit_path').value   = el.getAttribute('data-path') || '';
    document.getElementById('edit_desp').value   = el.getAttribute('data-desp') || '';
    document.getElementById('edit_remarks').value = el.getAttribute('data-remarks') || '';
    new bootstrap.Modal(document.getElementById('editModal')).show();
}
</script>
</body>
</html>
