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
    return $reset . 'background-color:#e9ecef !important;background:#e9ecef !important;color:#6c757d !important;font-weight:600 !important;';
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
        return '<span style="font-size:11px; font-weight:600; color:#6c757d;">N/A</span>';
    }
    if ($cls === 'bg-cell-unassigned') {
        return '<button type="button" class="btn btn-sm rounded-pill px-3 py-0 shadow-sm" '
            . 'style="font-size:11px; height:24px; line-height:22px; color:#0d6efd !important; background-color:#ffffff !important; font-weight:700; border:none;" '
            . 'onclick="assignTask(' . (int)$jid . ', \'' . h($field) . '\')">Assign</button>';
    }
    if ($cls === 'bg-cell-assigned') {
        $tokens = array_values(array_filter(array_map('trim', explode(',', $v)), fn($t) => $t !== '' && $t !== '-'));
        $is_mine = isAssignedToUser($v, $current_user) && !isUserTaskDone($v, $current_user);
        if ($is_mine && count($tokens) === 1) {
            $uname = trim(explode('/', $tokens[0])[0]);
            $disp_name = $emp_lookup[$uname] ?? $uname;
            return '<div class="d-flex align-items-center justify-content-center gap-1">'
                . '<span class="fw-semibold text-white" style="font-size:11px;">' . h($disp_name) . '</span>'
                . '<input type="text" id="seq_' . h($field) . '_' . (int)$jid . '" class="form-control text-center px-1 shadow-none" '
                . 'style="width:40px; height:24px; font-size:11px; border:1px solid #ffffff; border-radius:4px; color:#000; background-color:#ffffff;" '
                . 'placeholder="#" onkeydown="if(event.key===\'Enter\'){event.preventDefault();completeTask(' . (int)$jid . ',\'' . h($field) . '\');}">'
                . '<button type="button" class="btn btn-sm btn-light p-0 d-flex align-items-center justify-content-center shadow-sm" '
                . 'style="width:24px; height:24px; border-radius:4px; border:none; color:#fd7e14; background-color:#ffffff; font-weight:bold;" '
                . 'onclick="completeTask(' . (int)$jid . ', \'' . h($field) . '\')" title="Complete Task">✓</button>'
                . '</div>';
        }
        return '<span class="fw-semibold text-white" style="font-size:11px;">' . renderUserVal($v) . '</span>';
    }
    return '<span class="text-white" style="font-size:11.5px; font-weight:600;">' . renderUserVal($v) . '</span>';
}

$search         = trim($_GET['search'] ?? '');
$filter_client  = trim($_GET['client'] ?? '');
$filter_status  = trim($_GET['status'] ?? '');
$filter_month   = trim($_GET['month'] ?? '');
$from_date      = trim($_GET['from_date'] ?? '');
$to_date        = trim($_GET['to_date'] ?? '');
$show_completed = isset($_GET['show_completed']) && $_GET['show_completed'] == '1';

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
    $where[] = "(c.client_name LIKE ? OR c.team_client_name LIKE ? OR j.journal_issue LIKE ? OR cjt.journal_name_client LIKE ? OR j.article LIKE ? OR cjt.articles LIKE ? OR cjt.remarks LIKE ?)";
    $like = "%$search%";
    $params = array_merge($params, [$like, $like, $like, $like, $like, $like, $like]);
    $types .= "sssssss";
}
if ($filter_client !== '') {
    $where[] = "(c.client_name = ? OR c.team_client_name = ?)";
    $params[] = $filter_client;
    $params[] = $filter_client;
    $types .= "ss";
}
if ($filter_month !== '') {
    $where[] = "DATE_FORMAT(COALESCE(cjt.rec_date, j.job_date), '%Y-%m') = ?";
    $params[] = $filter_month;
    $types .= "s";
}
if ($from_date !== '') {
    $where[] = "DATE(COALESCE(cjt.rec_date, j.job_date)) >= ?";
    $params[] = $from_date;
    $types .= "s";
}
if ($to_date !== '') {
    $where[] = "DATE(COALESCE(cjt.rec_date, j.job_date)) <= ?";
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
        ORDER BY COALESCE(cjt.rec_date, j.job_date) DESC, j.job_id DESC";

$stmt = $mysqli->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$res = $stmt->get_result();

$rows = [];
$clients_list = [];

while ($r = $res->fetch_assoc()) {
    $cname = trim((string)($r['team_client_name'] ?: $r['client_name']));
    if ($cname !== '') $clients_list[$cname] = $cname;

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

    if (!$show_completed && $all_completed && $filter_status !== 'my_done') {
        continue;
    }

    $my_img = isAssignedToUser($r['Image_user'] ?? '', $current_user);
    $my_tbl = isAssignedToUser($r['Table_user'] ?? '', $current_user);
    $my_wp  = isAssignedToUser($r['WPContent_user'] ?? '', $current_user);
    $is_mine = ($my_img || $my_tbl || $my_wp);

    $my_done = false;
    if ($is_mine) {
        $all_mine_done = true;
        if ($my_img && !isUserTaskDone($r['Image_user'] ?? '', $current_user)) $all_mine_done = false;
        if ($my_tbl && !isUserTaskDone($r['Table_user'] ?? '', $current_user)) $all_mine_done = false;
        if ($my_wp && !isUserTaskDone($r['WPContent_user'] ?? '', $current_user)) $all_mine_done = false;
        $my_done = $all_mine_done;
    }

    if ($filter_status === 'my_pending' && (!$is_mine || $my_done)) continue;
    if ($filter_status === 'my_done' && (!$is_mine || !$my_done)) continue;

    $r['_valImg'] = $valImg;
    $r['_valTbl'] = $valTbl;
    $r['_valWp']  = $valWp;
    $r['_clsImg'] = $clsImg;
    $r['_clsTbl'] = $clsTbl;
    $r['_clsWp']  = $clsWp;
    $rows[] = $r;
}
$stmt->close();
ksort($clients_list);

$inst_options = ['Both', 'Figure & Inline', 'Figures Only', 'No Images'];

require 'header.php';
?>
<style>
    .page-title-container {
        background: #6c757d;
        color: #fff;
        padding: 12px 20px;
        border-radius: 12px;
        margin-bottom: 16px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        box-shadow: 0 2px 8px rgba(0,0,0,0.08);
    }
    .page-title-container h4 {
        margin: 0;
        font-size: 1.2rem;
        font-weight: 600;
        color: #fff;
    }
    .uq-table th {
        background: #495057 !important;
        color: #fff !important;
        font-size: 0.75rem;
        text-transform: uppercase;
        white-space: nowrap;
        vertical-align: middle;
        text-align: center;
        border-color: #6c757d;
        padding: 8px 6px;
    }
    .uq-table td {
        font-size: 0.8rem;
        vertical-align: middle;
        text-align: center;
        padding: 6px 8px;
        border: 1px solid #dee2e6;
    }
    .uq-table > tbody > tr > td.bg-cell-unassigned,
    .uq-table > tbody > tr:hover > td.bg-cell-unassigned {
        background-color: #0d6efd !important;
        color: #ffffff !important;
        font-weight: bold !important;
        box-shadow: none !important;
    }
    .uq-table > tbody > tr > td.bg-cell-assigned,
    .uq-table > tbody > tr:hover > td.bg-cell-assigned {
        background-color: #fd7e14 !important;
        color: #ffffff !important;
        font-weight: bold !important;
        box-shadow: none !important;
    }
    .uq-table > tbody > tr > td.bg-cell-completed,
    .uq-table > tbody > tr:hover > td.bg-cell-completed {
        background-color: #198754 !important;
        color: #ffffff !important;
        font-weight: bold !important;
        box-shadow: none !important;
    }
    .uq-table > tbody > tr > td.bg-cell-na,
    .uq-table > tbody > tr:hover > td.bg-cell-na {
        background-color: #e9ecef !important;
        color: #6c757d !important;
        font-weight: 600 !important;
        box-shadow: none !important;
    }
</style>

<div class="container-fluid px-4 py-3">
    <div class="page-title-container">
        <h4><i class="fas fa-table me-2"></i> Unassigned Jobs</h4>
        <div class="d-flex align-items-center gap-3">
            <span class="badge bg-light text-dark px-3 py-1"><?= h($current_user) ?></span>
            <div class="form-check form-switch m-0">
                <input class="form-check-input" type="checkbox" id="showCompletedToggle" <?= $show_completed ? 'checked' : '' ?> onchange="toggleShowCompleted(this.checked)">
                <label class="form-check-label text-white small fw-semibold" for="showCompletedToggle">Show Completed</label>
            </div>
            <a href="uq_xml_unassigned.php" class="btn btn-light btn-sm"><i class="fas fa-sync-alt me-1"></i> Refresh</a>
        </div>
    </div>

    <div id="ajaxAlertPlaceholder"></div>

    <!-- Filters -->
    <div class="card shadow-sm border-0 mb-3">
        <div class="card-body py-2">
            <form method="GET" class="row g-2 align-items-end">
                <?php if ($show_completed): ?>
                    <input type="hidden" name="show_completed" value="1">
                <?php endif; ?>
                <div class="col-md-3">
                    <input type="text" name="search" class="form-control form-control-sm" placeholder="Search Client / Journal / Article..." value="<?= h($search) ?>">
                </div>
                <div class="col-md-2">
                    <select name="client" class="form-select form-select-sm">
                        <option value="">All Clients</option>
                        <?php foreach ($clients_list as $cl): ?>
                            <option value="<?= h($cl) ?>" <?= $filter_client === $cl ? 'selected' : '' ?>><?= h($cl) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <select name="status" class="form-select form-select-sm">
                        <option value="">All Jobs</option>
                        <option value="my_pending" <?= $filter_status === 'my_pending' ? 'selected' : '' ?>>My Pending</option>
                        <option value="my_done" <?= $filter_status === 'my_done' ? 'selected' : '' ?>>My Completed</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <input type="month" name="month" class="form-control form-control-sm" value="<?= h($filter_month) ?>" title="Filter by Month">
                </div>
                <div class="col-md-1">
                    <input type="date" name="from_date" class="form-control form-control-sm" value="<?= h($from_date) ?>" title="From Date">
                </div>
                <div class="col-md-1">
                    <input type="date" name="to_date" class="form-control form-control-sm" value="<?= h($to_date) ?>" title="To Date">
                </div>
                <div class="col-md-1 d-flex gap-1">
                    <button type="submit" class="btn btn-primary btn-sm w-100" title="Apply Filters"><i class="fas fa-filter"></i></button>
                    <a href="uq_xml_unassigned.php" class="btn btn-outline-secondary btn-sm" title="Reset"><i class="fas fa-undo"></i></a>
                </div>
            </form>
        </div>
    </div>

    <!-- Table (13 Columns) -->
    <div class="card shadow-sm border-0">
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
                                    <td><?= $sno++ ?></td>
                                    <td class="text-nowrap"><?= h($rec_disp) ?></td>
                                    <td class="text-start fw-semibold text-primary text-nowrap"><?= h($client_disp) ?></td>
                                    <td class="text-start"><?= h($journal_disp) ?></td>
                                    <td><?= h($art_disp !== '' ? $art_disp : '-') ?></td>
                                    <td>
                                        <select id="inst_<?= $jid ?>" class="form-select form-select-sm" style="min-width:130px; font-size:0.78rem;">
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
                                        <input type="text" id="path_<?= $jid ?>" class="form-control form-control-sm" style="min-width:150px; font-size:0.78rem;" value="<?= h($path_val) ?>">
                                    </td>
                                    <td class="<?= h($row['_clsImg']) ?>" style="<?= getUserCellStyle($row['_clsImg']) ?>"><?= renderUnassignedTaskCell($row['_valImg'], $row['_clsImg'], $jid, 'Image_user', $current_user) ?></td>
                                    <td class="<?= h($row['_clsTbl']) ?>" style="<?= getUserCellStyle($row['_clsTbl']) ?>"><?= renderUnassignedTaskCell($row['_valTbl'], $row['_clsTbl'], $jid, 'Table_user', $current_user) ?></td>
                                    <td class="<?= h($row['_clsWp']) ?>" style="<?= getUserCellStyle($row['_clsWp']) ?>"><?= renderUnassignedTaskCell($row['_valWp'], $row['_clsWp'], $jid, 'WPContent_user', $current_user) ?></td>
                                    <td class="text-nowrap"><?= h($desp_disp) ?></td>
                                    <td>
                                        <input type="text" id="remarks_<?= $jid ?>" class="form-control form-control-sm" style="min-width:150px; font-size:0.78rem;" value="<?= h($remarks_val) ?>">
                                    </td>
                                    <td class="text-nowrap">
                                        <button type="button" class="btn btn-primary btn-sm px-3" onclick="saveRow(<?= $jid ?>)">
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
