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

$emp_lookup = [];
$emp_res = $mysqli->query("SELECT employee_username, employee_name FROM employee_master");
if ($emp_res) {
    while ($er = $emp_res->fetch_assoc()) {
        $emp_lookup[trim($er['employee_username'])] = trim($er['employee_name']);
    }
}

// AJAX Handlers
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    $action = $_POST['action'];
    $job_id = (int)($_POST['job_id'] ?? 0);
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

    if ($action === 'save_row') {
        if ($job_id <= 0 || $current_user === '') {
            echo json_encode(['success' => false, 'error' => 'Invalid request.']);
            exit;
        }
        $img_inst = trim((string)($_POST['instruction_to_image'] ?? ''));
        $img_path = trim((string)($_POST['image_path'] ?? ''));
        $remarks  = trim((string)($_POST['remarks'] ?? ''));

        $upd = $mysqli->prepare("UPDATE unique_xml_jobs SET instruction_to_image=?, image_path=?, remarks=?, updated_at=NOW(), updated_by=? WHERE job_id=?");
        if ($upd) {
            $upd->bind_param("ssssi", $img_inst, $img_path, $remarks, $current_user, $job_id);
            if ($upd->execute()) {
                if (in_array(strtolower($remarks), ['query', 'query sent', 'query received'], true)) {
                    require_once __DIR__ . '/../query_sync_helper.php';
                    $q_job_stmt = $mysqli->prepare("SELECT j.job_date, COALESCE(NULLIF(c.team_client_name,''), c.client_name) AS client_name, j.journal_issue, j.article FROM jobs j LEFT JOIN client_master c ON j.client_id = c.client_id WHERE j.job_id = ?");
                    $q_job = null;
                    if ($q_job_stmt) {
                        $q_job_stmt->bind_param("i", $job_id);
                        $q_job_stmt->execute();
                        $q_job = $q_job_stmt->get_result()->fetch_assoc();
                        $q_job_stmt->close();
                    }
                    syncUqRemarkToQueries(
                        $mysqli,
                        'uq_xml:' . $job_id,
                        $remarks,
                        (string)($q_job['job_date'] ?? ''),
                        (string)($q_job['client_name'] ?? ''),
                        (string)($q_job['journal_issue'] ?? ''),
                        (string)($q_job['article'] ?? '')
                    );
                }
                echo json_encode(['success' => true, 'message' => 'Row details saved successfully.']);
            } else {
                echo json_encode(['success' => false, 'error' => 'Failed to save row details.']);
            }
            $upd->close();
        } else {
            echo json_encode(['success' => false, 'error' => 'Failed to prepare statement.']);
        }
        exit;
    }

    echo json_encode(['success' => false, 'error' => 'Unknown action.']);
    exit;
}

function formatDateTimeDisp($dt) {
    $v = trim((string)$dt);
    if ($v === '' || $v === '0000-00-00' || $v === '0000-00-00 00:00:00') return '-';
    $ts = strtotime($v);
    return $ts ? date('d-M-Y H:i', $ts) : h($v);
}

function formatDateTimeInput($dt) {
    $v = trim((string)$dt);
    if ($v === '' || $v === '0000-00-00' || $v === '0000-00-00 00:00:00') return '';
    $ts = strtotime($v);
    return $ts ? date('Y-m-d\TH:i', $ts) : '';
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
    $reset = '--bs-table-bg:transparent;--bs-table-accent-bg:transparent;--bs-table-bg-state:transparent;--bs-table-bg-type:transparent;box-shadow:none !important;vertical-align:middle !important;';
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

function renderUnassignedTaskCell($val, $cls, $jid, $field, $current_user) {
    global $emp_lookup;
    $v = trim((string)$val);
    if (strcasecmp($v, 'N/A') === 0 || strcasecmp($v, 'NA') === 0) {
        return 'N/A';
    }
    if ($cls === 'bg-cell-unassigned') {
        return '<button type="button" class="uq-assign-pill-btn" '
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

$search         = trim($_GET['search'] ?? '');
$filter_client  = trim($_GET['client'] ?? '');
$filter_status  = trim($_GET['status'] ?? '');
$filter_month   = trim($_GET['month'] ?? '');
$from_date      = trim($_GET['from_date'] ?? '');
$to_date        = trim($_GET['to_date'] ?? '');
$show_completed = isset($_GET['show_completed']) && $_GET['show_completed'] == '1';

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

while ($r = $res->fetch_assoc()) {

    $inst = trim((string)($r['instruction_to_image'] ?? ''));
    $img_na = ($inst === '' || $inst === '-' || strtolower($inst) === 'no images');

    $valImg = resolveImageTaskVal($img_na, $r['Image_user'] ?? '');
    $valTbl = resolveImageTaskVal(false, $r['Table_user'] ?? '');
    $valWp  = resolveImageTaskVal(false, $r['WPContent_user'] ?? '');

    $clsImg = getUserColorClass($valImg);
    $clsTbl = getUserColorClass($valTbl);
    $clsWp  = getUserColorClass($valWp);

    $all_completed = (
        ($clsImg === 'bg-cell-na' || $clsImg === 'bg-cell-completed') &&
        ($clsTbl === 'bg-cell-na' || $clsTbl === 'bg-cell-completed') &&
        ($clsWp === 'bg-cell-na'  || $clsWp === 'bg-cell-completed')
    );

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

    if (!$show_completed && $all_completed && $filter_status !== 'completed') {
        continue;
    }

    if ($filter_status !== '' && $filter_status !== $row_state) continue;

    $r['_valImg'] = $valImg;
    $r['_valTbl'] = $valTbl;
    $r['_valWp']  = $valWp;
    $r['_clsImg'] = $clsImg;
    $r['_clsTbl'] = $clsTbl;
    $r['_clsWp']  = $clsWp;
    $rows[] = $r;
}
$stmt->close();

$inst_options = ['Both', 'Figure & Inline', 'Figures Only', 'No Images'];

require 'header.php';
?>
<style>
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
        white-space: normal !important; word-break: break-word !important; overflow-wrap: anywhere !important; overflow: hidden !important;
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
</style>
<div class="container-fluid px-4 py-3 uq-image-page">
    <div class="page-title-container">
        <h4><i class="fas fa-table"></i> Unassigned Jobs</h4>
        <div class="d-flex align-items-center flex-wrap gap-3">
            <span class="uq-user-pill"><i class="fas fa-user-circle"></i> <?= h($current_user) ?></span>
            <div class="form-check form-switch m-0">
                <input class="form-check-input" type="checkbox" id="showCompletedToggle" <?= $show_completed ? 'checked' : '' ?> onchange="toggleShowCompleted(this.checked)">
                <label class="form-check-label text-white small fw-semibold" for="showCompletedToggle">Show Completed</label>
            </div>
            <a href="uq_xml_unassigned.php" class="btn btn-light btn-sm uq-refresh-btn"><i class="fas fa-sync-alt me-1"></i> Refresh</a>
        </div>
    </div>

    <div id="ajaxAlertPlaceholder"></div>

    <!-- Filters -->
    <div class="card jobs-filter-card mb-3">
        <div class="card-body py-2 px-3">
            <form method="GET" class="uq-filter-form">
                <?php if ($show_completed): ?>
                    <input type="hidden" name="show_completed" value="1">
                <?php endif; ?>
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
                    <label class="uq-filter-label">Jobs</label>
                    <select name="status" class="form-select form-select-sm">
                        <option value="">All Jobs</option>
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
                    <a href="uq_xml_unassigned.php" class="btn btn-outline-secondary btn-sm text-nowrap"><i class="fas fa-undo me-1"></i>Reset</a>
                </div>
            </form>
        </div>
    </div>

    <!-- Table (13 Columns) -->
    <div class="card jobs-table-card">
        <div class="card-body p-0">
            <div class="table-responsive" style="max-height: 75vh; overflow: auto;">
                <table class="table table-hover mb-0 uq-table">
                    <thead style="position: sticky; top: 0; z-index: 5;">
                        <tr>
                            <th>S.NO</th>
                            <th>REC. DATE (TIME)</th>
                            <th>CLIENT NAME</th>
                            <th>JOURNAL / ISSUE</th>
                            <th>NO.OF ARTICLE</th>
                            <th style="min-width:140px;">IMG INST.</th>
                            <th style="min-width:160px;">IMAGE PATH</th>
                            <th style="min-width:150px;">IMAGE</th>
                            <th style="min-width:150px;">TABLE</th>
                            <th style="min-width:150px;">WP</th>
                            <th style="min-width:165px;">DESPATCHED DATE</th>
                            <th style="min-width:160px;">REMARKS</th>
                            <th>ACTION</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($rows)): ?>
                            <tr><td colspan="13" class="text-center text-muted py-4">No Unassigned Image XML jobs found.</td></tr>
                        <?php else: ?>
                            <?php $sno = 1; foreach ($rows as $row):
                                $rec_disp     = formatDateTimeDisp($row['rec_date'] ?: $row['job_date']);
                                $client_disp  = $row['team_client_name'] ?: $row['client_name'];
                                $journal_disp = trim((string)($row['journal_name_client'] ?: $row['journal_issue']));
                                $art_disp     = trim((string)($row['articles'] ?: $row['article']));
                                $inst_val     = trim((string)($row['instruction_to_image'] ?? ''));
                                if ($inst_val === '-') $inst_val = '';
                                $path_val     = trim((string)($row['image_path'] ?? ''));
                                $desp_disp    = formatDateTimeDisp($row['despatched_date'] ?? '');
                                $remarks_val  = trim((string)($row['remarks'] ?? ''));
                                $jid          = (int)$row['job_id'];
                            ?>
                                <tr>
                                    <td class="col-sno"><?= $sno++ ?></td>
                                    <td class="col-datetime"><?= h($rec_disp) ?></td>
                                    <td class="col-client text-nowrap"><?= h($client_disp) ?></td>
                                    <td class="col-journal"><?= h($journal_disp) ?></td>
                                    <td class="col-article"><?= h($art_disp !== '' ? $art_disp : '-') ?></td>
                                    <td>
                                        <select id="inst_<?= $jid ?>" class="form-select form-select-sm" style="min-width:130px; font-size:0.76rem;">
                                            <option value="">-- Select --</option>
                                            <?php foreach ($inst_options as $opt): ?>
                                                <option value="<?= h($opt) ?>" <?= strcasecmp($inst_val, $opt) === 0 ? 'selected' : '' ?>><?= h($opt) ?></option>
                                            <?php endforeach; ?>
                                            <?php if ($inst_val !== '' && !in_array($inst_val, $inst_options, true)): ?>
                                                <option value="<?= h($inst_val) ?>" selected><?= h($inst_val) ?></option>
                                            <?php endif; ?>
                                        </select>
                                    </td>
                                    <td>
                                        <input type="text" id="path_<?= $jid ?>" class="form-control form-control-sm" style="min-width:150px; font-size:0.76rem;" value="<?= h($path_val) ?>">
                                    </td>
                                    <td class="<?= h($row['_clsImg']) ?>" style="<?= getUserCellStyle($row['_clsImg']) ?>"><?= renderUnassignedTaskCell($row['_valImg'], $row['_clsImg'], $jid, 'Image_user', $current_user) ?></td>
                                    <td class="<?= h($row['_clsTbl']) ?>" style="<?= getUserCellStyle($row['_clsTbl']) ?>"><?= renderUnassignedTaskCell($row['_valTbl'], $row['_clsTbl'], $jid, 'Table_user', $current_user) ?></td>
                                    <td class="<?= h($row['_clsWp']) ?>" style="<?= getUserCellStyle($row['_clsWp']) ?>"><?= renderUnassignedTaskCell($row['_valWp'], $row['_clsWp'], $jid, 'WPContent_user', $current_user) ?></td>
                                    <td class="col-datetime"><?= h($desp_disp) ?></td>
                                    <td>
                                        <input type="text" id="remarks_<?= $jid ?>" class="form-control form-control-sm" style="min-width:150px; font-size:0.76rem;" value="<?= h($remarks_val) ?>">
                                    </td>
                                    <td class="text-nowrap">
                                        <button type="button" class="btn btn-primary btn-sm uq-save-btn" onclick="saveRow(<?= $jid ?>)">
                                            <i class="fas fa-save me-1"></i> Save
                                        </button>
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
    fetch('uq_xml_unassigned.php', { method: 'POST', body: fd })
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
    fetch('uq_xml_unassigned.php', { method: 'POST', body: fd })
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

function saveRow(jobId) {
    var fd = new FormData();
    fd.append('action', 'save_row');
    fd.append('job_id', jobId);
    fd.append('instruction_to_image', (document.getElementById('inst_' + jobId) || {}).value || '');
    fd.append('image_path', (document.getElementById('path_' + jobId) || {}).value || '');
    fd.append('remarks', (document.getElementById('remarks_' + jobId) || {}).value || '');
    fetch('uq_xml_unassigned.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            if (res.success) {
                showAjaxAlert(res.message || 'Row saved successfully.', 'success');
            } else {
                showAjaxAlert(res.error || 'Failed to save row.', 'danger');
            }
        })
        .catch(() => showAjaxAlert('Network error while saving row.', 'danger'));
}

function toggleShowCompleted(checked) {
    var url = new URL(window.location.href);
    if (checked) {
        url.searchParams.set('show_completed', '1');
    } else {
        url.searchParams.delete('show_completed');
    }
    window.location.href = url.toString();
}
</script>
</body>
</html>
