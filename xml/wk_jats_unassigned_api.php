<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/db.php';
header('Content-Type: application/json; charset=utf-8');

if ($mysqli->connect_error) {
    echo json_encode(['success' => false, 'error' => 'Database connection failed.']);
    exit;
}

$uid = (int)($_SESSION['uid'] ?? 0);
$username = trim((string)($_SESSION['username'] ?? ''));
$user_role_id = 0;
if ($uid > 0) {
    $r_stmt = $mysqli->prepare("SELECT user_role_id FROM employee_master WHERE employee_id = ?");
    if ($r_stmt) {
        $r_stmt->bind_param("i", $uid);
        $r_stmt->execute();
        $r_stmt->bind_result($user_role_id);
        $r_stmt->fetch();
        $r_stmt->close();
    }
}
$is_tl = ((int)$user_role_id === 3);

$stage_cols = ['image_user', 'xml_medium_user', 'xml_complex_user', 'xml_qc_user', 'ocr_user', 'ocr_qc_user', 'doaj_user', 'doaj_qc_user'];

$chk_tbl = $mysqli->query("SHOW TABLES LIKE 'wk_jats_jobs'");
if (!$chk_tbl || $chk_tbl->num_rows === 0) {
    echo json_encode(['success' => true, 'data' => [], 'username' => $username, 'is_tl' => $is_tl]);
    exit;
}

// Ensure remarks column exists on wk_jats_jobs
$chk_rem = $mysqli->query("SHOW COLUMNS FROM `wk_jats_jobs` LIKE 'remarks'");
if ($chk_rem && $chk_rem->num_rows === 0) {
    @$mysqli->query("ALTER TABLE `wk_jats_jobs` ADD COLUMN `remarks` TEXT DEFAULT NULL");
}

function wkCalcTatDays($rec_date, $des_date) {
    $r = trim((string)$rec_date);
    $d = trim((string)$des_date);
    if ($r === '' || $r === '0000-00-00' || $d === '' || $d === '0000-00-00') return '—';
    try {
        $start_dt = new DateTime($r);
        $end_dt   = new DateTime($d);
    } catch (Exception $e) {
        return '—';
    }
    if ($end_dt <= $start_dt) return '0 days';

    $annual_map = array_flip(['01-01', '01-15', '01-16', '01-26', '05-01', '08-15', '10-02']);
    $floating_map = array_flip([
        '2026-10-19', '2026-11-07', '2026-11-08',
        '2027-10-09', '2027-10-29', '2027-10-30',
        '2028-09-28', '2028-10-17',
        '2029-10-16', '2029-11-05',
        '2030-10-06', '2030-10-26',
    ]);

    $days = 0;
    $cur = clone $start_dt;
    $cur->modify('+1 day');
    while ($cur <= $end_dt) {
        $dow = (int)$cur->format('w');
        $ymd = $cur->format('Y-m-d');
        $md  = $cur->format('m-d');
        if ($dow !== 0 && !isset($annual_map[$md]) && !isset($floating_map[$ymd])) {
            $days++;
        }
        $cur->modify('+1 day');
    }
    return $days . ($days === 1 ? ' day' : ' days');
}

function wkUnIsMultiTmCompleted($val) {
    $tokens = array_values(array_filter(array_map('trim', explode(',', (string)$val)), fn($t) => $t !== '' && $t !== '-'));
    if (empty($tokens)) return false;
    foreach ($tokens as $tok) {
        if (strpos($tok, '✓') === false && stripos($tok, 'done') === false && stripos($tok, 'completed') === false) {
            return false;
        }
    }
    return true;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = trim((string)$_POST['action']);
    $record_id = (int)($_POST['id'] ?? 0);

    if ($action === 'save_row') {
        if ($record_id <= 0) {
            echo json_encode(['success' => false, 'error' => 'Invalid job ID.']);
            exit;
        }
        $remarks = trim((string)($_POST['remarks'] ?? ''));
        $st_up = $mysqli->prepare("UPDATE wk_jats_jobs SET remarks = ? WHERE id = ? AND is_deleted = 0");
        $st_up->bind_param("si", $remarks, $record_id);
        $st_up->execute();
        $st_up->close();
        echo json_encode(['success' => true, 'message' => 'Row details saved successfully.']);
        exit;
    }

    $field = trim((string)($_POST['field'] ?? ''));

    if ($record_id <= 0 || !in_array($field, $stage_cols, true)) {
        echo json_encode(['success' => false, 'error' => 'Invalid job or stage field.']);
        exit;
    }
    if ($username === '') {
        echo json_encode(['success' => false, 'error' => 'User session not found.']);
        exit;
    }

    if ($action === 'assign_to_me') {
        $assign_val = $username . '/' . date('d-m');
        $st_cur = $mysqli->prepare("SELECT `$field`, status FROM wk_jats_jobs WHERE id = ? AND is_deleted = 0 LIMIT 1");
        $st_cur->bind_param("i", $record_id);
        $st_cur->execute();
        $cur = $st_cur->get_result()->fetch_assoc();
        $st_cur->close();

        if (!$cur) {
            echo json_encode(['success' => false, 'error' => 'Job not found.']);
            exit;
        }

        $existing = trim((string)($cur[$field] ?? ''));
        if ($existing !== '' && $existing !== '-' && strcasecmp($existing, 'N/A') !== 0) {
            $tokens = array_values(array_filter(array_map('trim', explode(',', $existing)), fn($t) => $t !== '' && $t !== '-'));
            $updated = false;
            foreach ($tokens as $idx => $tok) {
                $t_user = trim(explode('/', $tok)[0]);
                if (strcasecmp($t_user, $username) === 0 && strpos($tok, '/') === false) {
                    $tokens[$idx] = $assign_val;
                    $updated = true;
                    break;
                }
            }
            if (!$updated) {
                echo json_encode(['success' => false, 'error' => 'This stage is already assigned.']);
                exit;
            }
            $assign_val = implode(', ', $tokens);
        }

        $cur_status = trim((string)($cur['status'] ?? ''));
        if ($cur_status === '' || strcasecmp($cur_status, 'Need to Assign') === 0) {
            $st_up = $mysqli->prepare("UPDATE wk_jats_jobs SET `$field` = ?, status = 'In Progress' WHERE id = ?");
        } else {
            $st_up = $mysqli->prepare("UPDATE wk_jats_jobs SET `$field` = ? WHERE id = ?");
        }
        $st_up->bind_param("si", $assign_val, $record_id);
        $st_up->execute();
        $st_up->close();

        echo json_encode(['success' => true, 'message' => 'Task assigned to you successfully.']);
        exit;
    }

    if ($action === 'complete') {
        $seq_number = trim((string)($_POST['seq_number'] ?? ''));
        if ($seq_number === '') {
            echo json_encode(['success' => false, 'error' => 'Please enter a value.']);
            exit;
        }

        $st_cur = $mysqli->prepare("SELECT image_user, xml_medium_user, xml_complex_user, xml_qc_user, ocr_user, ocr_qc_user, doaj_user, doaj_qc_user, status FROM wk_jats_jobs WHERE id = ? AND is_deleted = 0 LIMIT 1");
        $st_cur->bind_param("i", $record_id);
        $st_cur->execute();
        $row_data = $st_cur->get_result()->fetch_assoc();
        $st_cur->close();

        if (!$row_data) {
            echo json_encode(['success' => false, 'error' => 'Job not found.']);
            exit;
        }

        $cur_val = trim((string)($row_data[$field] ?? ''));
        $tokens = array_values(array_filter(array_map('trim', explode(',', $cur_val)), fn($t) => $t !== '' && $t !== '-'));
        $match_idx = -1;
        foreach ($tokens as $idx => $tok) {
            $parts = explode('/', $tok);
            if (strcasecmp(trim($parts[0]), $username) === 0) {
                $match_idx = $idx;
                break;
            }
        }

        if ($match_idx === -1) {
            echo json_encode(['success' => false, 'error' => 'Action Denied: You can only complete tasks assigned to you.']);
            exit;
        }

        $tokens[$match_idx] = $username . '/' . date('d-m') . '/' . $seq_number . ' ✓';
        $new_val = implode(', ', $tokens);

        $st_up = $mysqli->prepare("UPDATE wk_jats_jobs SET `$field` = ? WHERE id = ?");
        $st_up->bind_param("si", $new_val, $record_id);
        $st_up->execute();
        $st_up->close();

        // Check if all applicable stages are now completed
        $row_data[$field] = $new_val;
        $all_done = true;
        $has_valid_task = false;
        foreach ($stage_cols as $sc) {
            $v = trim((string)($row_data[$sc] ?? ''));
            if (strcasecmp($v, 'N/A') === 0 || strcasecmp($v, 'NA') === 0) {
                continue;
            }
            $has_valid_task = true;
            if ($v === '' || $v === '-' || !wkUnIsMultiTmCompleted($v)) {
                $all_done = false;
                break;
            }
        }

        if ($all_done && $has_valid_task) {
            $st_done = $mysqli->prepare("UPDATE wk_jats_jobs SET status = 'Completed', des_date = IF(des_date IS NULL, CURDATE(), des_date) WHERE id = ?");
            $st_done->bind_param("i", $record_id);
            $st_done->execute();
            $st_done->close();
        }

        echo json_encode(['success' => true, 'message' => 'Task marked as completed.']);
        exit;
    }

    echo json_encode(['success' => false, 'error' => 'Unknown action.']);
    exit;
}

// GET fetch
$show_completed = isset($_GET['show_completed']) && $_GET['show_completed'] === '1';
$search         = trim((string)($_GET['search'] ?? ''));
$f_statuses     = array_values(array_filter(array_map('trim', (array)($_GET['statuses'] ?? [])), fn($v) => $v !== ''));
$f_processes    = array_values(array_filter(array_map('trim', (array)($_GET['processes'] ?? [])), fn($v) => $v !== ''));
$f_journals     = array_values(array_filter(array_map('trim', (array)($_GET['journals'] ?? [])), fn($v) => $v !== ''));
$f_rec_dates    = array_values(array_filter(array_map('trim', (array)($_GET['rec_dates'] ?? [])), fn($v) => $v !== ''));
$f_tms          = array_values(array_filter(array_map('trim', (array)($_GET['tms'] ?? [])), fn($v) => $v !== ''));
$f_eq_tms       = array_values(array_filter(array_map('trim', (array)($_GET['eq_tms'] ?? [])), fn($v) => $v !== ''));
$f_ref_tms      = array_values(array_filter(array_map('trim', (array)($_GET['ref_tms'] ?? [])), fn($v) => $v !== ''));
$f_qc_tms       = array_values(array_filter(array_map('trim', (array)($_GET['qc_tms'] ?? [])), fn($v) => $v !== ''));

$emp_lookup = [];
$emp_res = $mysqli->query("SELECT employee_username, employee_name FROM employee_master");
if ($emp_res) {
    while ($er = $emp_res->fetch_assoc()) {
        $u = trim((string)$er['employee_username']);
        $n = trim((string)$er['employee_name']);
        if ($u !== '') $emp_lookup[$u] = $n;
    }
}

$xml_employees = [];
$xml_emp_res = $mysqli->query("SELECT employee_username, employee_name FROM employee_master WHERE team_id = 3 ORDER BY employee_name ASC");
if ($xml_emp_res) {
    while ($xr = $xml_emp_res->fetch_assoc()) {
        $u = trim((string)$xr['employee_username']);
        $n = trim((string)$xr['employee_name']);
        if ($u !== '') $xml_employees[] = ['username' => $u, 'name' => $n];
    }
}

$journal_opts = [];
$j_res = $mysqli->query("SELECT DISTINCT journal_name FROM wk_jats_jobs WHERE is_deleted = 0 AND TRIM(COALESCE(journal_name, '')) <> '' ORDER BY journal_name ASC");
if ($j_res) {
    while ($jr = $j_res->fetch_assoc()) $journal_opts[] = trim((string)$jr['journal_name']);
}

$rec_date_opts = [];
$rd_res = $mysqli->query("SELECT DISTINCT rec_date FROM wk_jats_jobs WHERE is_deleted = 0 AND rec_date IS NOT NULL ORDER BY rec_date DESC");
if ($rd_res) {
    while ($rd = $rd_res->fetch_assoc()) {
        $d_str = trim((string)$rd['rec_date']);
        if ($d_str !== '' && $d_str !== '0000-00-00') {
            $rec_date_opts[] = $d_str;
        }
    }
}

$where = ["is_deleted = 0"];
$params = [];
$types = '';

if (!$show_completed && empty($f_statuses)) {
    $where[] = "LOWER(TRIM(COALESCE(status, ''))) NOT IN ('completed', 'uploaded', 'despatched')";
}

if ($search !== '') {
    $like = '%' . $search . '%';
    $where[] = "(journal_name LIKE ? OR pubcode LIKE ? OR issn LIKE ? OR year_volume_issue LIKE ? OR pes LIKE ? OR mail_reference LIKE ? OR path LIKE ?)";
    array_push($params, $like, $like, $like, $like, $like, $like, $like);
    $types .= 'sssssss';
}

if (!empty($f_processes)) {
    $pOr = [];
    foreach ($f_processes as $pr) {
        if (strtoupper($pr) === 'SSO') {
            $pOr[] = "(UPPER(TRIM(COALESCE(process_type,''))) IN ('SSO', 'SSR JATS') OR UPPER(COALESCE(process_type,'')) LIKE '%SSO%')";
        } else {
            $pOr[] = "UPPER(COALESCE(process_type,'')) LIKE ?";
            $params[] = '%' . strtoupper($pr) . '%';
            $types .= 's';
        }
    }
    $where[] = "(" . implode(" OR ", $pOr) . ")";
}

if (!empty($f_statuses)) {
    $sOr = [];
    foreach ($f_statuses as $stF) {
        $st_low_f = strtolower($stF);
        if (in_array($st_low_f, ['inprocess', 'in progress', 'in-process'], true)) {
            $sOr[] = "LOWER(TRIM(COALESCE(status,''))) IN ('inprocess', 'in progress', 'in-process')";
        } else {
            $sOr[] = "LOWER(TRIM(COALESCE(status,''))) = ?";
            $params[] = $st_low_f;
            $types .= 's';
        }
    }
    $where[] = "(" . implode(" OR ", $sOr) . ")";
}

if (!empty($f_journals)) {
    $ph = implode(',', array_fill(0, count($f_journals), '?'));
    $where[] = "journal_name IN ($ph)";
    foreach ($f_journals as $jv) {
        $params[] = $jv;
        $types .= 's';
    }
}

if (!empty($f_rec_dates)) {
    $ph = implode(',', array_fill(0, count($f_rec_dates), '?'));
    $where[] = "rec_date IN ($ph)";
    foreach ($f_rec_dates as $dv) {
        $params[] = $dv;
        $types .= 's';
    }
}

$addTmFilter = function($selectedList, $cols) use (&$where, &$params, &$types) {
    if (empty($selectedList)) return;
    $orParts = [];
    foreach ($selectedList as $tmU) {
        $likeTm = '%' . $tmU . '%';
        foreach ($cols as $c) {
            $orParts[] = "$c LIKE ?";
            $params[] = $likeTm;
            $types .= 's';
        }
    }
    if (!empty($orParts)) {
        $where[] = "(" . implode(" OR ", $orParts) . ")";
    }
};
$addTmFilter($f_tms, ['image_user', 'xml_medium_user', 'xml_complex_user', 'xml_qc_user', 'ocr_user', 'ocr_qc_user', 'doaj_user', 'doaj_qc_user']);
$addTmFilter($f_eq_tms, ['xml_medium_user', 'xml_complex_user']);
$addTmFilter($f_ref_tms, ['ocr_user', 'doaj_user']);
$addTmFilter($f_qc_tms, ['xml_qc_user', 'ocr_qc_user', 'doaj_qc_user']);

$sql = "SELECT id, rec_date, journal_name, year_volume_issue, pubcode, issn, pages, path, pes, mail_reference, status, published_date, process_type, image_user, xml_medium_user, xml_complex_user, xml_qc_user, ocr_user, ocr_qc_user, doaj_user, doaj_qc_user, des_date, tat, billed, remarks
        FROM wk_jats_jobs
        WHERE " . implode(' AND ', $where) . "
        ORDER BY rec_date DESC, id DESC";

$st = $mysqli->prepare($sql);
if ($types !== '') {
    $st->bind_param($types, ...$params);
}
$st->execute();
$res = $st->get_result();

$rows = [];
while ($r = $res->fetch_assoc()) {
    $all_done = true;
    $has_valid = false;
    foreach ($stage_cols as $sc) {
        $raw = trim((string)($r[$sc] ?? ''));
        $r[$sc . '_raw'] = $raw;
        if ($raw === '' || $raw === '-' || strcasecmp($raw, 'N/A') === 0 || strcasecmp($raw, 'NA') === 0) {
            $r[$sc . '_display'] = ($raw === '' || $raw === '-') ? 'Assign' : 'N/A';
            if ($raw === '' || $raw === '-') {
                $all_done = false;
            }
        } else {
            $has_valid = true;
            if (!wkUnIsMultiTmCompleted($raw)) {
                $all_done = false;
            }
            $tokens = array_values(array_filter(array_map('trim', explode(',', $raw)), fn($t) => $t !== ''));
            $mapped = [];
            foreach ($tokens as $tok) {
                $parts = preg_split('/[\/\s]+/', $tok);
                $u = $parts[0] ?? '';
                if ($u !== '' && isset($emp_lookup[$u])) {
                    $tok = preg_replace('/^' . preg_quote($u, '/') . '/', $emp_lookup[$u], $tok, 1);
                }
                $mapped[] = $tok;
            }
            $r[$sc . '_display'] = implode(', ', $mapped);
        }
    }
    $r['all_stages_completed'] = ($all_done && $has_valid);
    if (!$show_completed && empty($f_statuses) && $r['all_stages_completed']) {
        continue;
    }
    $manualTat = trim((string)($r['tat'] ?? ''));
    if ($manualTat !== '') {
        $r['tat_display'] = $manualTat;
    } elseif ($r['all_stages_completed']) {
        $r['tat_display'] = wkCalcTatDays($r['rec_date'], $r['des_date']);
    } else {
        $r['tat_display'] = '—';
    }
    $rows[] = $r;
}
$st->close();

echo json_encode([
    'success' => true,
    'data' => $rows,
    'username' => $username,
    'is_tl' => $is_tl,
    'filter_options' => [
        'journals' => $journal_opts,
        'rec_dates' => $rec_date_opts,
        'employees' => $xml_employees
    ]
]);
