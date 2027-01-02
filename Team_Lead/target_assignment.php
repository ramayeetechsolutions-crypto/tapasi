<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require 'db.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['uid'])) {
    header("Location: ../index.php");
    exit;
}

require_once __DIR__ . '/../includes/wk_ap/wk_ap_access.php';
$is_wk_ap = wk_ap_member_role($mysqli, $_SESSION['username'] ?? '') !== '';

// Ensure process_name column exists in weekly_targets
$check_wt_proc = $mysqli->query("SHOW COLUMNS FROM weekly_targets LIKE 'process_name'");
if ($check_wt_proc && $check_wt_proc->num_rows == 0) {
    $mysqli->query("ALTER TABLE weekly_targets ADD COLUMN process_name VARCHAR(100) NULL DEFAULT NULL AFTER tm_id");
}

// Ensure team_target_revisions table exists for Team Revision tab
$mysqli->query("CREATE TABLE IF NOT EXISTS team_target_revisions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    team_code VARCHAR(100) NOT NULL,
    rev_month VARCHAR(20) NOT NULL,
    rev_year VARCHAR(10) NOT NULL,
    current_target INT DEFAULT 0,
    target_revision INT DEFAULT 0,
    updated_by INT DEFAULT 0,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)");

function h($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function getCurrentFiscalWeekAndYear() {
    $d = new DateTime('today');
    $y = (int)$d->format('Y');
    $m = (int)$d->format('n');
    $fy = ($m < 4) ? ($y - 1) : $y;
    $fiscalStart = new DateTime($fy . '-04-01');
    $cur = clone $fiscalStart;
    $sundays = 0;
    while ($cur < $d) {
        if ($cur->format('w') == 0) $sundays++;
        $cur->modify('+1 day');
    }
    $week = 1 + $sundays;
    // Monday-Saturday of current week
    $wStart = clone $d;
    if ($wStart->format('N') != 1) $wStart->modify('last monday');
    $wEnd = clone $wStart;
    $wEnd->modify('+5 days');
    return [$week, $fy, $wStart->format('Y-m-d'), $wEnd->format('Y-m-d')];
}

list($curr_week, $curr_fy, $curr_w_start, $curr_w_end) = getCurrentFiscalWeekAndYear();

$current_user = $_SESSION['username'] ?? '';
$current_user_id = (int)($_SESSION['uid'] ?? 0);
$stmt_u = $mysqli->prepare("SELECT employee_id, employee_name FROM employee_master WHERE employee_username = ? LIMIT 1");
if ($stmt_u) {
    $stmt_u->bind_param("s", $current_user);
    $stmt_u->execute();
    $u_row = $stmt_u->get_result()->fetch_assoc();
    if ($u_row) {
        $current_user_id = (int)$u_row['employee_id'];
    }
    $stmt_u->close();
}

$current_folder = basename(__DIR__);
$is_view_only = ($current_folder === 'Executive') || (isset($_SESSION['role_name']) && $_SESSION['role_name'] === 'TM');

$success_message = '';
$errors = [];
$active_tab = '#assignedPane';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_single_target') {
    header('Content-Type: application/json');
    if ($is_view_only) {
        echo json_encode(['success' => false, 'message' => 'View-only access']);
        exit;
    }
    $tm_username = trim((string)($_POST['tm_id'] ?? ''));
    $proc_name = trim((string)($_POST['process_name'] ?? ''));
    $limit_str = trim((string)($_POST['target_limit'] ?? ''));
    $limit_val = ($limit_str === '') ? 0 : max(0, (int)$limit_str);

    if ($tm_username === '' || $proc_name === '') {
        echo json_encode(['success' => false, 'message' => 'Invalid input']);
        exit;
    }

    try {
        $chk = $mysqli->prepare("SELECT id, target_limit, week_number, year FROM weekly_targets WHERE tm_id = ? AND process_name = ? ORDER BY id DESC LIMIT 1");
        $chk->bind_param("ss", $tm_username, $proc_name);
        $chk->execute();
        $latest = $chk->get_result()->fetch_assoc();
        $chk->close();

        if ($latest) {
            if ((int)$latest['target_limit'] !== $limit_val) {
                if ((int)$latest['week_number'] === $curr_week && (int)$latest['year'] === $curr_fy) {
                    $upd = $mysqli->prepare("UPDATE weekly_targets SET target_limit = ?, assigned_by = ?, assigned_date = NOW(), status = 'Active' WHERE id = ?");
                    $upd->bind_param("iii", $limit_val, $current_user_id, $latest['id']);
                    $upd->execute();
                    $upd->close();
                } else {
                    $ins = $mysqli->prepare("INSERT INTO weekly_targets (tl_id, tm_id, process_name, target_limit, from_date, to_date, assigned_by, assigned_date, status, week_number, year) VALUES (0, ?, ?, ?, ?, ?, ?, NOW(), 'Active', ?, ?)");
                    $ins->bind_param("ssissiii", $tm_username, $proc_name, $limit_val, $curr_w_start, $curr_w_end, $current_user_id, $curr_week, $curr_fy);
                    $ins->execute();
                    $ins->close();
                }
            }
        } elseif ($limit_val > 0) {
            $ins = $mysqli->prepare("INSERT INTO weekly_targets (tl_id, tm_id, process_name, target_limit, from_date, to_date, assigned_by, assigned_date, status, week_number, year) VALUES (0, ?, ?, ?, ?, ?, ?, NOW(), 'Active', ?, ?)");
            $ins->bind_param("ssissiii", $tm_username, $proc_name, $limit_val, $curr_w_start, $curr_w_end, $current_user_id, $curr_week, $curr_fy);
            $ins->execute();
            $ins->close();
        }
        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $is_view_only) {
    $errors[] = "View-only access: only Team Lead and SubTL can modify targets.";
}

// Handle Matrix Save
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_matrix' && !$is_view_only) {
    $targets_data = $_POST['targets'] ?? [];
    $mysqli->begin_transaction();
    try {
        foreach ($targets_data as $tm_username => $process_targets) {
            $tm_username = trim((string)$tm_username);
            if ($tm_username === '' || !is_array($process_targets)) continue;

            foreach ($process_targets as $proc_name => $limit) {
                $proc_name = trim((string)$proc_name);
                if ($proc_name === '') continue;
                $limit_str = trim((string)$limit);
                $limit_val = ($limit_str === '') ? 0 : max(0, (int)$limit_str);

                // Check latest target for this (tm_username, proc_name)
                $chk = $mysqli->prepare("SELECT id, target_limit, week_number, year FROM weekly_targets WHERE tm_id = ? AND process_name = ? ORDER BY id DESC LIMIT 1");
                $chk->bind_param("ss", $tm_username, $proc_name);
                $chk->execute();
                $res = $chk->get_result();
                $latest = $res->fetch_assoc();
                $chk->close();

                if ($latest) {
                    if ((int)$latest['target_limit'] !== $limit_val) {
                        // If latest row is in current fiscal week & year, update it; otherwise insert new week row
                        if ((int)$latest['week_number'] === $curr_week && (int)$latest['year'] === $curr_fy) {
                            $upd = $mysqli->prepare("UPDATE weekly_targets SET target_limit = ?, assigned_by = ?, assigned_date = NOW(), status = 'Active' WHERE id = ?");
                            $upd->bind_param("iii", $limit_val, $current_user_id, $latest['id']);
                            $upd->execute();
                            $upd->close();
                        } else {
                            $ins = $mysqli->prepare("INSERT INTO weekly_targets (tl_id, tm_id, process_name, target_limit, from_date, to_date, assigned_by, assigned_date, status, week_number, year) VALUES (0, ?, ?, ?, ?, ?, ?, NOW(), 'Active', ?, ?)");
                            $ins->bind_param("ssissiii", $tm_username, $proc_name, $limit_val, $curr_w_start, $curr_w_end, $current_user_id, $curr_week, $curr_fy);
                            $ins->execute();
                            $ins->close();
                        }
                    }
                } elseif ($limit_val > 0) {
                    $ins = $mysqli->prepare("INSERT INTO weekly_targets (tl_id, tm_id, process_name, target_limit, from_date, to_date, assigned_by, assigned_date, status, week_number, year) VALUES (0, ?, ?, ?, ?, ?, ?, NOW(), 'Active', ?, ?)");
                    $ins->bind_param("ssissiii", $tm_username, $proc_name, $limit_val, $curr_w_start, $curr_w_end, $current_user_id, $curr_week, $curr_fy);
                    $ins->execute();
                    $ins->close();
                }
            }
        }
        $mysqli->commit();
        $success_message = "Targets saved successfully!";
    } catch (Exception $e) {
        $mysqli->rollback();
        $errors[] = "Error saving targets: " . $e->getMessage();
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_revisions' && !$is_view_only) {
    $active_tab = '#revisionPane';
    $tm_ids = $_POST['tm_id_rev'] ?? [];
    $current_targets = $_POST['current_target'] ?? [];
    $slot_targets = $_POST['rev_slot_target'] ?? [];
    $slot_months  = $_POST['rev_slot_month'] ?? [];
    $success_count = 0;

    for ($i = 0; $i < count($tm_ids); $i++) {
        $tm = trim((string)$tm_ids[$i]);
        if ($tm === '') continue;
        $ct = !empty($current_targets[$i]) ? (int)$current_targets[$i] : 0;

        for ($slot = 1; $slot <= 5; $slot++) {
            $rm = trim((string)($slot_months[$tm][$slot] ?? ''));
            $rt = !empty($slot_targets[$tm][$slot]) ? (int)$slot_targets[$tm][$slot] : 0;

            if ($rm !== '') {
                $check = $mysqli->prepare("SELECT id FROM weekly_targets WHERE tm_id = ? AND revision_month = ? AND week_number = 0 LIMIT 1");
                $check->bind_param("ss", $tm, $rm);
                $check->execute();
                $res = $check->get_result();

                if ($res->num_rows > 0) {
                    $row = $res->fetch_assoc();
                    $upd = $mysqli->prepare("UPDATE weekly_targets SET target_limit = ?, revision_target = ?, assigned_by = ?, assigned_date = NOW() WHERE id = ?");
                    $upd->bind_param("iiii", $ct, $rt, $current_user_id, $row['id']);
                    if ($upd->execute()) $success_count++;
                    $upd->close();
                } else {
                    $ins = $mysqli->prepare("INSERT INTO weekly_targets (tl_id, tm_id, revision_month, target_limit, revision_target, week_number, year, assigned_by, assigned_date, from_date, to_date, status) VALUES (0, ?, ?, ?, ?, 0, 0, ?, NOW(), CURDATE(), CURDATE(), 'Active')");
                    $ins->bind_param("ssiii", $tm, $rm, $ct, $rt, $current_user_id);
                    if ($ins->execute()) $success_count++;
                    $ins->close();
                }
                $check->close();
            }
        }
    }
    $success_message = "$success_count Target Revisions saved successfully!";
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_team_revisions' && !$is_view_only) {
    $active_tab = '#teamRevisionPane';
    $team_codes = $_POST['tr_id'] ?? [];
    $tr_months = $_POST['tr_month'] ?? [];
    $tr_cts = $_POST['tr_current_target'] ?? [];
    $tr_rts = $_POST['tr_target_revision'] ?? [];

    $saved_cnt = 0;
    for ($i = 0; $i < count($team_codes); $i++) {
        $tc = trim((string)($team_codes[$i] ?? ''));
        $rm = trim((string)($tr_months[$i] ?? ''));
        $ct = (isset($tr_cts[$i]) && $tr_cts[$i] !== '' && $tr_cts[$i] !== null) ? (int)$tr_cts[$i] : 0;
        $rt = ($tr_rts[$i] !== '' && $tr_rts[$i] !== null) ? (int)$tr_rts[$i] : 0;

        if ($tc !== '' && $rm !== '') {
            $ry = substr($rm, 0, 4);
            $chk = $mysqli->prepare("SELECT id FROM team_target_revisions WHERE team_code = ? AND rev_month = ? LIMIT 1");
            $chk->bind_param("ss", $tc, $rm);
            $chk->execute();
            $res = $chk->get_result();

            if ($res->num_rows > 0) {
                $row = $res->fetch_assoc();
                $upd = $mysqli->prepare("UPDATE team_target_revisions SET rev_year = ?, current_target = ?, target_revision = ?, updated_by = ? WHERE id = ?");
                $upd->bind_param("siiii", $ry, $ct, $rt, $current_user_id, $row['id']);
                if ($upd->execute()) $saved_cnt++;
                $upd->close();
            } else {
                $ins = $mysqli->prepare("INSERT INTO team_target_revisions (team_code, rev_month, rev_year, current_target, target_revision, updated_by) VALUES (?, ?, ?, ?, ?, ?)");
                $ins->bind_param("sssiii", $tc, $rm, $ry, $ct, $rt, $current_user_id);
                if ($ins->execute()) $saved_cnt++;
                $ins->close();
            }
            $chk->close();
        }
    }
    $success_message = "$saved_cnt Team Revision(s) saved successfully!";
}

// Load process_master map for department inference
$proc_map = [];
if ($pr = $mysqli->query("SELECT process_id, process_name FROM process_master")) {
    while ($p = $pr->fetch_assoc()) {
        $proc_map[(string)$p['process_id']] = trim((string)$p['process_name']);
    }
    $pr->free();
}

// Fetch active team members with Department (WK_AP logins: WK_AP only; others: UQ team)
$hasDeptCol = ($chkDept = $mysqli->query("SHOW COLUMNS FROM employee_master LIKE 'department'")) && $chkDept->num_rows > 0;
if ($chkDept) $chkDept->free();
$deptSelect = $hasDeptCol ? ", department" : "";

$tm_scope = $is_wk_ap
    ? "team_id IN (SELECT team_id FROM team_master WHERE team_name = 'WK_AP')"
    : "(reporting_manager LIKE '%Bragadeeshwaran%' OR reporting_manager = 'T.G. Bragadeeshwaran')";
$tms = [];
$tm_res = $mysqli->query("SELECT employee_id, employee_username, employee_name, process, user_role_id, joining_date{$deptSelect}
                          FROM employee_master
                          WHERE status = 'Active'
                            AND $tm_scope
                          ORDER BY employee_name ASC");
if ($tm_res) {
    while ($r = $tm_res->fetch_assoc()) {
        $exp_display = '—';
        $jDate = trim((string)($r['joining_date'] ?? ''));
        if ($jDate !== '' && $jDate !== '0000-00-00') {
            $jTs = strtotime($jDate);
            if ($jTs !== false) {
                $diff = (new DateTime())->diff(new DateTime(date('Y-m-d', $jTs)));
                $exp_display = $diff->y . ' Y ' . $diff->m . ' M';
            }
        }
        $r['exp_display'] = $exp_display;
        $dept = strtoupper(trim((string)($r['department'] ?? '')));
        if ($dept === 'PAG') $dept = 'TS';

        $proc_names = [];
        $pids = array_filter(array_map('trim', explode(',', (string)($r['process'] ?? ''))));
        foreach ($pids as $pid) {
            if (isset($proc_map[$pid])) $proc_names[] = $proc_map[$pid];
        }
        $proc_str = !empty($proc_names) ? implode(', ', $proc_names) : ($dept ?: '');

        if ($dept === '') {
            if ((int)$r['user_role_id'] === 3) $dept = 'TL';
            elseif ((int)$r['user_role_id'] === 11) $dept = 'Sub TL';
            else {
                $p_low = strtolower($proc_str);
                if (strpos($p_low, 'le') !== false) $dept = 'LE';
                elseif (strpos($p_low, 'pag') !== false || strpos($p_low, 'ts') !== false) $dept = 'TS';
                elseif (strpos($p_low, 'qc') !== false) $dept = 'QC';
                elseif (strpos($p_low, 'ap') !== false) $dept = 'AP';
                else $dept = 'CE';
            }
        }
        $r['department_display'] = $dept;
        $p1_names = [];
        $raw_p1_ids = trim((string)($r['p1_process'] ?? ''));
        if ($raw_p1_ids !== '') {
            foreach (explode(',', $raw_p1_ids) as $p1id) {
                $p1int = (int)trim($p1id);
                if ($p1int > 0 && isset($proc_id_map[$p1int])) {
                    $pn = strtoupper(trim($proc_id_map[$p1int]));
                    if (in_array($pn, ['CE', 'CONTENT-CE', 'FRONT MATTER-CE'], true)) $p1_names[] = 'Content-CE';
                    elseif ($pn === 'FQA-CE') $p1_names[] = 'FQA-CE';
                    elseif ($pn === 'REF/QC') $p1_names[] = 'REF/QC';
                    elseif (in_array($pn, ['REFERENCE-CE', 'CE-REF'], true)) $p1_names[] = 'CE-REF';
                    elseif (in_array($pn, ['TABLE-CE', 'EQUATION-CE', 'IMAGE-CE'], true)) $p1_names[] = 'Table-CE';
                    elseif ($pn === 'LE') $p1_names[] = 'LE';
                    elseif ($pn === 'LE-FQA') $p1_names[] = 'LE-FQA';
                    elseif (in_array($pn, ['PRE-PAG', 'WORD PROCESS-TS'], true)) $p1_names[] = 'PRE-PAG';
                    elseif ($pn === 'TEMPLATE') $p1_names[] = 'TEMPLATE';
                    elseif (in_array($pn, ['PAG', 'TS', 'PAGINATOR-TS'], true)) $p1_names[] = 'PAG';
                    elseif (in_array($pn, ['TAB/IMG', 'TABLE-TS', 'IMAGE-TS'], true)) $p1_names[] = 'TAB/IMG';
                    elseif ($pn === 'QC') $p1_names[] = 'QC';
                    elseif ($pn === 'AP') $p1_names[] = 'AP';
                    elseif ($pn === 'AP_CRX') $p1_names[] = 'AP_CRX';
                }
            }
        }
        $r['p1_proc_names'] = array_values(array_unique($p1_names));
        $tms[] = $r;
    }
}

// Order members by Department in the same order as Production page (CE, LE, TS, QC, AP, TL, Sub TL)
$team_order = ['CE' => 1, 'LE' => 2, 'TS' => 3, 'QC' => 4, 'AP' => 5, 'TL' => 6, 'SUB TL' => 7];
usort($tms, function ($a, $b) use ($team_order) {
    $oa = $team_order[strtoupper($a['department_display'] ?? '')] ?? 99;
    $ob = $team_order[strtoupper($b['department_display'] ?? '')] ?? 99;
    if ($oa !== $ob) return $oa <=> $ob;
    return strcmp($a['employee_username'], $b['employee_username']);
});

$selected_tm_username = trim((string)($_GET['tm_id'] ?? ''));
$filter_week = trim((string)($_GET['week'] ?? ''));
$filter_month = trim((string)($_GET['month'] ?? ''));
$filter_year = trim((string)($_GET['year'] ?? ''));
$filter_dept = trim((string)($_GET['dept'] ?? ''));

$rev_filter_tm = trim((string)($_GET['rev_tm_id'] ?? ''));
$rev_filter_dept = trim((string)($_GET['rev_dept'] ?? ''));
$rev_filter_month = trim((string)($_GET['rev_month_filter'] ?? ''));

$tr_filter_tm = trim((string)($_GET['tr_tm_id'] ?? ''));
$tr_filter_dept = trim((string)($_GET['tr_dept'] ?? ''));
$tr_filter_month = trim((string)($_GET['tr_month_filter'] ?? ''));

if (isset($_GET['active_tab']) && in_array($_GET['active_tab'], ['#assignedPane', '#revisionPane', '#teamRevisionPane'], true)) {
    $active_tab = $_GET['active_tab'];
}

$cur_cal_yr = (int)date('Y');
$week_options = [];
for ($w = 1; $w <= 53; $w++) {
    $week_options[(string)$w] = 'W' . $w;
}

// Filter displayed TMs independently per tab
$display_tms = array_values(array_filter($tms, function ($t) use ($selected_tm_username, $filter_dept) {
    if ($selected_tm_username !== '' && $t['employee_username'] !== $selected_tm_username) return false;
    if ($filter_dept !== '' && strtoupper($t['department_display'] ?? '') !== strtoupper($filter_dept)) return false;
    return true;
}));

$rev_display_tms = array_values(array_filter($tms, function ($t) use ($rev_filter_tm, $rev_filter_dept) {
    if ($rev_filter_tm !== '' && $t['employee_username'] !== $rev_filter_tm) return false;
    if ($rev_filter_dept !== '' && strtoupper($t['department_display'] ?? '') !== strtoupper($rev_filter_dept)) return false;
    return true;
}));

$tr_display_tms = array_values(array_filter($tms, function ($t) use ($tr_filter_tm, $tr_filter_dept) {
    if ($tr_filter_tm !== '' && $t['employee_username'] !== $tr_filter_tm) return false;
    if ($tr_filter_dept !== '' && strtoupper($t['department_display'] ?? '') !== strtoupper($tr_filter_dept)) return false;
    return true;
}));

// UQ Processes (aligned with Meeting pages & process_master)
$uq_process_names = [
    'Content-CE', 'FQA-CE', 'REF/QC', 'CE-REF', 'Table-CE',
    'LE', 'LE-FQA',
    'PRE-PAG', 'TEMPLATE', 'PAG', 'TAB/IMG',
    'QC',
    'AP', 'AP_CRX',
    'Trainning'
];
$uq_legacy_proc_map = [
    'CE-Content'  => 'Content-CE',
    'CE'          => 'Content-CE',
    'CE-FQA'      => 'FQA-CE',
    'CE-Ref'      => 'CE-REF',
    'TAB/EQ'      => 'Table-CE',
    'Equation-CE' => 'Table-CE',
    'LE-Content'  => 'LE',
    'PRE'         => 'PRE-PAG',
    'AP-QC'       => 'AP',
    'AP-CRX'      => 'AP_CRX',
];

// Fetch targets from weekly_targets (filtered by Week / Month / Year if selected, else latest)
$matrix_data = [];
$row_totals = [];
$revision_rows = [];
$emp_name_map = [];
foreach ($tms as $t) {
    $emp_name_map[$t['employee_username']] = $t['employee_name'];
}
$wt_where = ["process_name IS NOT NULL", "process_name != ''"];
if ($filter_week !== '' && is_numeric($filter_week)) {
    $wt_where[] = "week_number = " . (int)$filter_week;
}
if ($filter_month !== '' && is_numeric($filter_month) && (int)$filter_month >= 1 && (int)$filter_month <= 12) {
    $m_int = (int)$filter_month;
    $wt_where[] = "(MONTH(from_date) = $m_int OR MONTH(assigned_date) = $m_int)";
}
if ($filter_year !== '' && is_numeric($filter_year)) {
    $y_int = (int)$filter_year;
    $wt_where[] = "(year = $y_int OR YEAR(from_date) = $y_int OR YEAR(assigned_date) = $y_int)";
}
$wt_sql = "SELECT id, tm_id, process_name, target_limit, week_number, year, assigned_date, status FROM weekly_targets WHERE " . implode(' AND ', $wt_where) . " ORDER BY id ASC";
$wt_res = $mysqli->query($wt_sql);
if ($wt_res) {
    while ($w = $wt_res->fetch_assoc()) {
        $u = trim((string)$w['tm_id']);
        if ($is_wk_ap && !isset($emp_name_map[$u])) continue;
        $raw_p = trim((string)$w['process_name']);
        $p = $uq_legacy_proc_map[$raw_p] ?? $raw_p;
        $matrix_data[$u][$p] = (int)$w['target_limit'];
        if ($selected_tm_username === '' || $selected_tm_username === $u) {
            $revision_rows[] = $w;
        }
    }
}
$revision_rows = array_reverse($revision_rows);
foreach ($display_tms as $tm) {
    $u = $tm['employee_username'];
    $sum = 0;
    foreach ($uq_process_names as $pn) {
        $sum += (int)($matrix_data[$u][$pn] ?? 0);
    }
    $row_totals[$u] = $sum;
}

require 'header.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employee Target</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet" />
    <style>
        :root {
            --bg-color: #f4f6f9;
            --card-bg: #ffffff;
            --text-main: #333333;
            --text-muted: #6c757d;
            --border-light: #e0e0e0;
            --border-input: #ced4da;
            --accent-blue: #0d6efd;
            --cell-active-bg: #eef5ff;
            --cell-active-border: #b6d4fe;
        }
        body {
            background-color: var(--bg-color);
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
            color: var(--text-main);
        }
        .main-container {
            padding: 12px 14px 24px 14px;
            max-width: 100%;
            margin: 0 auto;
        }
        .page-title-container {
            background: #6c757d;
            color: white;
            padding: 12px 20px;
            border-radius: 12px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
        }
        .page-title-container h4 {
            margin: 0;
            font-size: 1.15rem;
            font-weight: 600;
            color: white;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .filter-panel {
            background: var(--card-bg);
            border-radius: 8px;
            padding: 20px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.04);
            margin-bottom: 24px;
            border-left: 4px solid var(--accent-blue);
        }
        .filter-label {
            font-size: 0.75rem;
            font-weight: 700;
            color: var(--text-muted);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 6px;
        }
        .table-container {
            background: var(--card-bg);
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.03);
            overflow-x: auto;
            overflow-y: auto;
            max-height: calc(100vh - 280px);
            border: 1px solid var(--border-light);
        }
        .table {
            margin-bottom: 0;
            border-collapse: separate;
            border-spacing: 0;
            width: 100%;
        }
        .table thead th {
            background-color: #6c757d !important;
            color: #ffffff !important;
            font-weight: 600;
            font-size: 0.67rem;
            line-height: 1.15;
            border-bottom: 1px solid var(--border-light);
            border-right: 1px solid var(--border-light);
            padding: 6px 2px;
            text-align: center;
            vertical-align: middle;
            white-space: nowrap;
            position: sticky;
            top: 0;
            z-index: 10;
        }
        .table tbody td {
            vertical-align: middle;
            border-bottom: 1px solid var(--border-light);
            border-right: 1px solid var(--border-light);
            padding: 4px 2px;
        }
        .col-sno { width: 34px; min-width: 34px; text-align: center; font-weight: 600; color: #555; font-size: 0.76rem; }
        .col-dept { width: 66px; min-width: 66px; text-align: center; }
        .dept-badge {
            display: inline-block;
            padding: 2px 6px;
            border-radius: 999px;
            font-size: 0.68rem;
            font-weight: 700;
            background: #eef2ff;
            color: #3730a3;
            border: 1px solid #c7d2fe;
            white-space: nowrap;
        }
        .col-name {
            width: 138px;
            min-width: 138px;
            max-width: 138px;
            border-right: 2px solid var(--border-light) !important;
        }
        /* Sticky left columns up to Team Member */
        #assignedPane table th.col-sno,
        #assignedPane table td.col-sno { position: sticky !important; left: 0; }
        #assignedPane table th.col-dept,
        #assignedPane table td.col-dept { position: sticky !important; left: 34px; }
        #assignedPane table th.col-name,
        #assignedPane table td.col-name { position: sticky !important; left: 100px; box-shadow: 2px 0 4px rgba(0,0,0,0.08); }
        #assignedPane table thead th.col-sno,
        #assignedPane table thead th.col-dept,
        #assignedPane table thead th.col-name {
            position: sticky !important;
            top: 0 !important;
            z-index: 300 !important;
            background-color: #6c757d !important;
        }
        #assignedPane table thead tr.grp-head-row th {
            height: 32px;
            top: 0 !important;
            z-index: 20;
            font-weight: 700;
            font-size: 0.78rem;
            border-bottom: 1px solid #94a3b8 !important;
        }
        #assignedPane table thead tr.sub-head-row th {
            top: 32px !important;
            z-index: 15;
            background-color: #6c757d !important;
            color: #ffffff !important;
            font-weight: 600;
            font-size: 0.65rem;
            border-bottom: 2px solid #94a3b8 !important;
        }
        #assignedPane table thead th.grp-ce,
        #assignedPane table thead th.grp-le,
        #assignedPane table thead th.grp-pag,
        #assignedPane table thead th.grp-qc,
        #assignedPane table thead th.grp-ap,
        #assignedPane table thead th.grp-trainning { background-color: #6c757d !important; color: #ffffff !important; }
        #assignedPane table thead th.grp-qc,
        #assignedPane table thead th.grp-trainning { z-index: 25; border-bottom: 2px solid #94a3b8 !important; }
        #assignedPane table .grp-sep-left { border-left: 3px solid #b4c6e7 !important; }
        #assignedPane table tbody td.col-sno,
        #assignedPane table tbody td.col-dept,
        #assignedPane table tbody td.col-name {
            position: sticky !important;
            z-index: 20 !important;
            background-color: #ffffff !important;
        }
        #assignedPane table tbody tr:hover td.col-sno,
        #assignedPane table tbody tr:hover td.col-dept,
        #assignedPane table tbody tr:hover td.col-name {
            background-color: #f8fafc !important;
        }
        .emp-name { font-weight: 600; color: #333; font-size: 0.80rem; line-height: 1.2; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .emp-id { font-size: 0.68rem; color: #888; margin-top: 1px; }
        .target-cell { padding: 3px 2px !important; min-width: 50px; }
        .target-input {
            width: 100%;
            min-width: 42px;
            height: 28px;
            border: 1px solid var(--border-input);
            border-radius: 4px;
            text-align: center;
            font-size: 0.78rem;
            padding: 1px 2px;
            color: #333;
            background-color: #ffffff;
            outline: none;
        }
        .target-input.has-value {
            background-color: var(--cell-active-bg);
            border-color: var(--cell-active-border);
            font-weight: 600;
            color: #084298;
        }
        .action-footer {
            background: #ffffff;
            border: 1px solid var(--border-light);
            border-radius: 8px;
            padding: 12px 18px;
            margin-top: 14px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
        }
    </style>
</head>
<body>
    <div class="main-container">
        <div class="page-title-container">
            <h4><i class="fas fa-bullseye"></i> Employee Target</h4>
        </div>

        <?php if (!empty($success_message)): ?>
            <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm" role="alert">
                <i class="fas fa-check-circle me-2"></i><?= h($success_message) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm" role="alert">
                <i class="fas fa-exclamation-circle me-2"></i><?= h(implode(' ', $errors)) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

            <!-- Tabs: Assigned Targets | Target Revision | Team Revision -->
            <ul class="nav nav-pills mb-3 gap-2" id="targetTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link <?= $active_tab === '#assignedPane' ? 'active' : '' ?> fw-semibold px-3 py-2" id="assigned-tab" data-bs-toggle="pill" data-bs-target="#assignedPane" type="button" role="tab">
                        Assigned Targets
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link <?= $active_tab === '#revisionPane' ? 'active' : '' ?> fw-semibold px-3 py-2" id="revision-tab" data-bs-toggle="pill" data-bs-target="#revisionPane" type="button" role="tab">
                        Target Revision
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link <?= $active_tab === '#teamRevisionPane' ? 'active' : '' ?> fw-semibold px-3 py-2" id="team-revision-tab" data-bs-toggle="pill" data-bs-target="#teamRevisionPane" type="button" role="tab">
                        Team Revision
                    </button>
                </li>
            </ul>

            <div class="tab-content" id="targetTabsContent">
                <div class="tab-pane fade <?= $active_tab === '#assignedPane' ? 'show active' : '' ?>" id="assignedPane" role="tabpanel">
                    <div class="filter-panel">
                        <form method="get" class="row g-2 align-items-end">
                            <input type="hidden" name="active_tab" value="#assignedPane">
                            <div class="col-md-3 col-sm-6">
                                <label class="filter-label">Team Member</label>
                                <select name="tm_id" class="form-select form-select-sm" onchange="this.form.submit()">
                                    <option value="">All Team Members (Latest Targets)</option>
                                    <?php foreach ($tms as $tm): ?>
                                        <option value="<?= h($tm['employee_username']) ?>" <?= $selected_tm_username === $tm['employee_username'] ? 'selected' : '' ?>>
                                            <?= h($tm['employee_name']) ?> (<?= h($tm['employee_username']) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-2 col-sm-6">
                                <label class="filter-label">Select Week</label>
                                <select name="week" class="form-select form-select-sm">
                                    <option value="">Select Week</option>
                                    <?php foreach ($week_options as $wk_val => $wk_lbl): ?>
                                        <option value="<?= h($wk_val) ?>" <?= $filter_week === $wk_val ? 'selected' : '' ?>><?= h($wk_lbl) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-2 col-sm-6">
                                <label class="filter-label">Select Month</label>
                                <select name="month" class="form-select form-select-sm">
                                    <option value="">Select Month</option>
                                    <?php for ($m = 1; $m <= 12; $m++): ?>
                                        <option value="<?= $m ?>" <?= ((string)$filter_month === (string)$m) ? 'selected' : '' ?>><?= date('F', mktime(0, 0, 0, $m, 1)) ?></option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                            <div class="col-md-1 col-sm-6">
                                <label class="filter-label">Year</label>
                                <select name="year" class="form-select form-select-sm">
                                    <option value="">Year</option>
                                    <?php for ($y = $cur_cal_yr - 2; $y <= $cur_cal_yr + 1; $y++): ?>
                                        <option value="<?= $y ?>" <?= ((string)$filter_year === (string)$y) ? 'selected' : '' ?>><?= $y ?></option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                            <div class="col-md-2 col-sm-6">
                                <label class="filter-label">Department</label>
                                <select name="dept" class="form-select form-select-sm">
                                    <option value="">All Departments</option>
                                    <?php foreach (['CE', 'LE', 'TS', 'QC', 'AP', 'TL', 'Sub TL'] as $d_opt): ?>
                                        <option value="<?= h($d_opt) ?>" <?= strtoupper($filter_dept) === strtoupper($d_opt) ? 'selected' : '' ?>><?= h($d_opt) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-2 col-sm-12 d-flex align-items-end gap-2">
                                <button type="submit" class="btn btn-primary btn-sm px-3 fw-semibold flex-grow-1">
                                    <i class="fas fa-filter me-1"></i> Apply Filters
                                </button>
                                <a href="target_assignment.php?active_tab=%23assignedPane" class="btn btn-outline-secondary btn-sm px-3">
                                    <i class="fas fa-undo me-1"></i> Reset
                                </a>
                            </div>
                        </form>
                    </div>
                    <?php if (empty($display_tms)): ?>
                        <div class="text-center p-5 bg-white rounded shadow-sm">
                            <i class="fas fa-users-slash fa-3x mb-3 text-muted"></i>
                            <h5 class="text-secondary">No Team Members Found</h5>
                        </div>
                    <?php else: ?>
                    <form method="post" id="matrixForm">
                        <input type="hidden" name="action" value="save_matrix">
                        <div class="table-container">
                            <table class="table table-hover">
                                <thead>
                                    <tr class="grp-head-row">
                                        <th class="col-sno" rowspan="2">S.No</th>
                                        <th class="col-dept" rowspan="2">Department</th>
                                        <th class="col-name text-start ps-3" rowspan="2">Team Member</th>
                                        <th colspan="5" class="grp-ce">CE</th>
                                        <th colspan="2" class="grp-le grp-sep-left">LE</th>
                                        <th colspan="4" class="grp-pag grp-sep-left">TS / PAG</th>
                                        <th colspan="1" class="grp-qc grp-sep-left">QC</th>
                                        <th colspan="2" class="grp-ap grp-sep-left">AP</th>
                                        <th rowspan="2" class="grp-trainning" title="Trainning">Trainning</th>
                                    </tr>
                                    <tr class="sub-head-row">
                                        <th title="Content-CE">Content-CE</th>
                                        <th title="FQA-CE">FQA-CE</th>
                                        <th title="REF/QC">REF/QC</th>
                                        <th title="CE-REF">CE-REF</th>
                                        <th title="Table/Eq-CE">Table/Eq-CE</th>
                                        <th class="grp-sep-left" title="LE">LE</th>
                                        <th title="LE-FQA">LE-FQA</th>
                                        <th class="grp-sep-left" title="PRE-PAG">PRE-PAG</th>
                                        <th title="TEMPLATE">TEMPLATE</th>
                                        <th title="PAG">PAG</th>
                                        <th title="TAB/IMG">TAB/IMG</th>
                                        <th class="grp-sep-left" title="QC">QC</th>
                                        <th class="grp-sep-left" title="AP">AP</th>
                                        <th title="AP_CRX">AP_CRX</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php $sno = 1; foreach ($display_tms as $tm):
                                        $u = $tm['employee_username'];
                                        $emp_total = $row_totals[$u] ?? 0;
                                    ?>
                                        <tr>
                                            <td class="col-sno"><?= $sno++ ?></td>
                                            <td class="col-dept">
                                                <span class="dept-badge"><?= h($tm['department_display'] ?? '-') ?></span>
                                            </td>
                                            <td class="col-name ps-3">
                                                <div class="emp-name"><?= h($tm['employee_name']) ?></div>
                                                <div class="emp-id"><?= h($u) ?></div>
                                            </td>
                                            <?php foreach ($uq_process_names as $proc_name):
                                                $val = $matrix_data[$u][$proc_name] ?? '';
                                                $has_val = ($val !== '' && (int)$val > 0) ? 'has-value' : '';
                                                $is_p1_cell = in_array($proc_name, $tm['p1_proc_names'] ?? [], true);
                                                $sep_cls = in_array($proc_name, ['LE', 'PRE-PAG', 'QC', 'AP'], true) ? ' grp-sep-left' : '';
                                            ?>
                                                <td class="target-cell<?= $sep_cls ?><?= $is_p1_cell ? ' bg-primary-subtle' : '' ?>" style="position:relative;">
                                                    <?php if ($is_p1_cell): ?>
                                                        <span class="badge bg-primary text-white" style="position:absolute; top:1px; right:2px; font-size:8px; padding:1px 3px; line-height:1;">P1</span>
                                                    <?php endif; ?>
                                                    <?php if ($is_view_only): ?>
                                                        <span class="d-inline-block fw-semibold <?= $has_val ? 'text-primary' : 'text-muted' ?>">
                                                            <?= ($val !== '' && (int)$val > 0) ? (int)$val : '-' ?>
                                                        </span>
                                                    <?php else: ?>
                                                        <input type="number"
                                                               name="targets[<?= h($u) ?>][<?= h($proc_name) ?>]"
                                                               value="<?= h($val) ?>"
                                                               class="target-input <?= $has_val ?>"
                                                               min="0"
                                                               placeholder="-"
                                                               data-emp="<?= h($u) ?>"
                                                               data-proc="<?= h($proc_name) ?>">
                                                    <?php endif; ?>
                                                </td>
                                            <?php endforeach; ?>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </form>
                    <?php endif; ?>
                </div>

                <div class="tab-pane fade <?= $active_tab === '#revisionPane' ? 'show active' : '' ?>" id="revisionPane" role="tabpanel">
                    <div class="filter-panel" style="max-width: 100%;">
                        <form method="get" class="row g-2 align-items-end">
                            <input type="hidden" name="active_tab" value="#revisionPane">
                            <div class="col-md-4 col-sm-6">
                                <label class="filter-label">Team Member</label>
                                <select name="rev_tm_id" class="form-select form-select-sm" onchange="this.form.submit()">
                                    <option value="">All Team Members</option>
                                    <?php foreach ($tms as $tm): ?>
                                        <option value="<?= h($tm['employee_username']) ?>" <?= $rev_filter_tm === $tm['employee_username'] ? 'selected' : '' ?>>
                                            <?= h($tm['employee_name']) ?> (<?= h($tm['employee_username']) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3 col-sm-6">
                                <label class="filter-label">Department</label>
                                <select name="rev_dept" class="form-select form-select-sm">
                                    <option value="">All Departments</option>
                                    <?php foreach (['CE', 'LE', 'TS', 'QC', 'AP', 'TL', 'Sub TL'] as $d_opt): ?>
                                        <option value="<?= h($d_opt) ?>" <?= strtoupper($rev_filter_dept) === strtoupper($d_opt) ? 'selected' : '' ?>><?= h($d_opt) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3 col-sm-6">
                                <label class="filter-label">Month with Year</label>
                                <input type="month" name="rev_month_filter" class="form-control form-control-sm" value="<?= h($rev_filter_month) ?>">
                            </div>
                            <div class="col-md-2 col-sm-12 d-flex align-items-end gap-2">
                                <button type="submit" class="btn btn-primary btn-sm px-3 fw-semibold flex-grow-1">
                                    <i class="fas fa-filter me-1"></i> Apply
                                </button>
                                <a href="target_assignment.php?active_tab=%23revisionPane" class="btn btn-outline-secondary btn-sm px-2">
                                    <i class="fas fa-undo"></i>
                                </a>
                            </div>
                        </form>
                    </div>
                    <form method="post">
                        <input type="hidden" name="action" value="save_revisions">
                        <div class="card border-0 shadow-sm mx-auto" style="max-width: 100%;">
                            <div class="card-header bg-white d-flex justify-content-between align-items-center py-2 px-3">
                                <h6 class="mb-0 fw-bold"><i class="fas fa-edit me-2 text-primary"></i>Target Revision</h6>
                                <?php if (!$is_view_only): ?>
                                <button type="submit" class="btn btn-primary btn-sm px-3 fw-semibold">
                                    <i class="fas fa-save me-1"></i> Save Revisions
                                </button>
                                <?php endif; ?>
                            </div>
                            <div class="card-body p-0">
                                <div class="table-responsive" style="border: 0; border-radius: 0;">
                                    <table class="table table-hover table-bordered align-middle mb-0" style="width: 100%; font-size: 12px;">
                                        <thead>
                                            <tr>
                                                <th class="text-start ps-2" style="min-width: 150px;">Team Member</th>
                                                <th style="min-width: 80px;">Department</th>
                                                <th style="min-width: 75px;">EXP</th>
                                                <th style="min-width: 95px;">Current Target</th>
                                                <th style="min-width: 130px;">Revision 1</th>
                                                <th style="min-width: 130px;">Revision 2</th>
                                                <th style="min-width: 130px;">Revision 3</th>
                                                <th style="min-width: 130px;">Revision 4</th>
                                                <th style="min-width: 130px;">Revision 5</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php
                                                $revisions = [];
                                                $rev_res = $mysqli->query("SELECT tm_id, revision_month, target_limit, revision_target FROM weekly_targets WHERE week_number = 0 ORDER BY revision_month ASC, id ASC");
                                                if ($rev_res && $rev_res->num_rows > 0) {
                                                    while ($r_row = $rev_res->fetch_assoc()) {
                                                        $revisions[$r_row['tm_id']][] = $r_row;
                                                    }
                                                }
                                                $rev_rows_shown = 0;
                                            ?>
                                            <?php if (!empty($rev_display_tms)): ?>
                                                <?php foreach ($rev_display_tms as $tm):
                                                    $tm_un = $tm['employee_username'];
                                                    $tmRevs = $revisions[$tm_un] ?? [];
                                                    if ($rev_filter_month !== '') {
                                                        $matchedMonth = false;
                                                        foreach ($tmRevs as $mr) {
                                                            if (($mr['revision_month'] ?? '') === $rev_filter_month) {
                                                                $matchedMonth = true;
                                                                break;
                                                            }
                                                        }
                                                        if (!$matchedMonth) continue;
                                                    }
                                                    $rev_rows_shown++;
                                                    $latestRev = !empty($tmRevs) ? end($tmRevs) : null;
                                                    $saved_ct  = $latestRev ? ($latestRev['target_limit'] ?? '') : '';
                                                ?>
                                                <tr>
                                                    <td class="text-start ps-2">
                                                        <div class="fw-semibold"><?= h($tm['employee_name']) ?></div>
                                                        <small class="text-primary fw-semibold"><?= h($tm_un) ?></small>
                                                        <input type="hidden" name="tm_id_rev[]" value="<?= h($tm_un) ?>">
                                                    </td>
                                                    <td class="text-center">
                                                        <span class="dept-badge"><?= h($tm['department_display'] ?? '-') ?></span>
                                                    </td>
                                                    <td class="text-center text-nowrap"><?= h($tm['exp_display'] ?? '—') ?></td>
                                                    <td>
                                                        <input type="number" class="form-control form-control-sm text-center" name="current_target[]" placeholder="Target" min="0" value="<?= h($saved_ct) ?>" <?= $is_view_only ? 'readonly' : '' ?>>
                                                    </td>
                                                    <?php for ($slot = 1; $slot <= 5; $slot++):
                                                        $sRow = $tmRevs[$slot - 1] ?? null;
                                                        $sRt  = $sRow ? ($sRow['revision_target'] ?? '') : '';
                                                        $sRm  = $sRow ? ($sRow['revision_month'] ?? '') : '';
                                                    ?>
                                                    <td>
                                                        <div class="d-flex flex-column gap-1">
                                                            <input type="number" class="form-control form-control-sm text-center" name="rev_slot_target[<?= h($tm_un) ?>][<?= $slot ?>]" placeholder="Target" min="0" value="<?= h($sRt) ?>" <?= $is_view_only ? 'readonly' : '' ?>>
                                                            <input type="month" class="form-control form-control-sm" name="rev_slot_month[<?= h($tm_un) ?>][<?= $slot ?>]" value="<?= h($sRm) ?>" <?= $is_view_only ? 'readonly' : '' ?>>
                                                        </div>
                                                    </td>
                                                    <?php endfor; ?>
                                                </tr>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                            <?php if ($rev_rows_shown === 0): ?>
                                                <tr>
                                                    <td colspan="9" class="text-center py-4 text-muted">No team members found</td>
                                                </tr>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>

                <div class="tab-pane fade <?= $active_tab === '#teamRevisionPane' ? 'show active' : '' ?>" id="teamRevisionPane" role="tabpanel">
                    <div class="filter-panel mx-auto" style="max-width: 780px;">
                        <form method="get" class="row g-2 align-items-end">
                            <input type="hidden" name="active_tab" value="#teamRevisionPane">
                            <div class="col-md-4 col-sm-6">
                                <label class="filter-label">Team Member</label>
                                <select name="tr_tm_id" class="form-select form-select-sm" onchange="this.form.submit()">
                                    <option value="">All Team Members</option>
                                    <?php foreach ($tms as $tm): ?>
                                        <option value="<?= h($tm['employee_username']) ?>" <?= $tr_filter_tm === $tm['employee_username'] ? 'selected' : '' ?>>
                                            <?= h($tm['employee_name']) ?> (<?= h($tm['employee_username']) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3 col-sm-6">
                                <label class="filter-label">Department</label>
                                <select name="tr_dept" class="form-select form-select-sm">
                                    <option value="">All Departments</option>
                                    <?php foreach (['CE', 'LE', 'TS', 'QC', 'AP', 'TL', 'Sub TL'] as $d_opt): ?>
                                        <option value="<?= h($d_opt) ?>" <?= strtoupper($tr_filter_dept) === strtoupper($d_opt) ? 'selected' : '' ?>><?= h($d_opt) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3 col-sm-6">
                                <label class="filter-label">Month with Year</label>
                                <input type="month" name="tr_month_filter" class="form-control form-control-sm" value="<?= h($tr_filter_month) ?>">
                            </div>
                            <div class="col-md-2 col-sm-12 d-flex align-items-end gap-2">
                                <button type="submit" class="btn btn-primary btn-sm px-3 fw-semibold flex-grow-1">
                                    <i class="fas fa-filter me-1"></i> Apply
                                </button>
                                <a href="target_assignment.php?active_tab=%23teamRevisionPane" class="btn btn-outline-secondary btn-sm px-2">
                                    <i class="fas fa-undo"></i>
                                </a>
                            </div>
                        </form>
                    </div>
                    <form method="post">
                        <input type="hidden" name="action" value="save_team_revisions">
                        <div class="card border-0 shadow-sm mx-auto" style="max-width: 780px;">
                            <div class="card-header bg-white d-flex justify-content-between align-items-center py-2 px-3">
                                <h6 class="mb-0 fw-bold"><i class="fas fa-users-cog me-2 text-primary"></i>Team Revision</h6>
                                <button type="submit" class="btn btn-primary btn-sm px-3 fw-semibold">
                                    <i class="fas fa-save me-1"></i> Save Team Revisions
                                </button>
                            </div>
                            <div class="card-body p-0">
                                <div class="table-container" style="border: 0; border-radius: 0;">
                                    <table class="table table-hover align-middle mb-0" style="table-layout: fixed; width: 100%;">
                                        <thead>
                                            <tr>
                                                <th style="width: 50%;">Month with year</th>
                                                <th style="width: 50%;">Target Revision</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php
                                                $team_revs = [];
                                                $tr_res = $mysqli->query("SELECT team_code, rev_month, current_target, target_revision FROM team_target_revisions ORDER BY id ASC");
                                                if ($tr_res && $tr_res->num_rows > 0) {
                                                    while ($tr_r = $tr_res->fetch_assoc()) {
                                                        $team_revs[$tr_r['team_code']] = $tr_r;
                                                    }
                                                }
                                            ?>
                                            <?php
                                                $tr_rows_shown = 0;
                                            ?>
                                            <?php if (!empty($tr_display_tms)): ?>
                                                <?php foreach ($tr_display_tms as $tm):
                                                    $tm_un = $tm['employee_username'];
                                                    $tr_saved_month = isset($team_revs[$tm_un]) ? ($team_revs[$tm_un]['rev_month'] ?? '') : '';
                                                    if (!preg_match('/^\d{4}-\d{2}$/', $tr_saved_month)) $tr_saved_month = '';
                                                    if ($tr_filter_month !== '' && $tr_saved_month !== $tr_filter_month) continue;
                                                    $tr_rows_shown++;
                                                    $tr_saved_rt = isset($team_revs[$tm_un]) ? ($team_revs[$tm_un]['target_revision'] ?? '') : '';
                                                ?>
                                                <tr>
                                                    <td>
                                                        <input type="hidden" name="tr_id[]" value="<?= h($tm_un) ?>">
                                                        <input type="month" class="form-control form-control-sm mx-auto" style="max-width: 220px;" name="tr_month[]" value="<?= h($tr_saved_month) ?>">
                                                    </td>
                                                    <td>
                                                        <input type="number" class="form-control form-control-sm text-center mx-auto" style="max-width: 150px;" name="tr_target_revision[]" placeholder="Enter Revision" min="0" value="<?= h($tr_saved_rt) ?>">
                                                    </td>
                                                </tr>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                            <?php if ($tr_rows_shown === 0): ?>
                                                <tr>
                                                    <td colspan="2" class="text-center py-4 text-muted">No team members found</td>
                                                </tr>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
    </div>

    <script>
        function syncAssignedStickyOffsets() {
            const tbl = document.querySelector('#assignedPane table');
            if (!tbl) return;
            const clsList = ['col-sno', 'col-dept', 'col-name'];
            let leftAcc = 0;
            clsList.forEach(function(cls) {
                const th = tbl.querySelector('thead th.' + cls);
                if (!th) return;
                const w = th.getBoundingClientRect().width;
                tbl.querySelectorAll('th.' + cls + ', td.' + cls).forEach(function(cell) {
                    cell.style.setProperty('left', leftAcc + 'px', 'important');
                    cell.style.setProperty('position', 'sticky', 'important');
                });
                leftAcc += w;
            });
        }

        document.addEventListener('DOMContentLoaded', function() {
            syncAssignedStickyOffsets();
            window.addEventListener('resize', syncAssignedStickyOffsets);
            setTimeout(syncAssignedStickyOffsets, 150);
            function autoSaveTarget(inp) {
                const emp = inp.getAttribute('data-emp') || '';
                const proc = inp.getAttribute('data-proc') || '';
                if (!emp || !proc) return;
                const fd = new FormData();
                fd.append('action', 'save_single_target');
                fd.append('tm_id', emp);
                fd.append('process_name', proc);
                fd.append('target_limit', inp.value);
                fetch(window.location.pathname, {
                    method: 'POST',
                    body: fd
                })
                .then(r => r.json())
                .then(data => {
                    if (data && data.success) {
                        inp.style.borderColor = '#198754';
                        setTimeout(() => { inp.style.borderColor = ''; }, 1000);
                    } else {
                        inp.style.borderColor = '#dc3545';
                    }
                })
                .catch(() => {
                    inp.style.borderColor = '#dc3545';
                });
            }

            document.querySelectorAll('.target-input').forEach(function(inp) {
                let saveTimer = null;
                inp.addEventListener('input', function() {
                    const emp = this.getAttribute('data-emp');
                    const val = parseInt(this.value, 10) || 0;
                    if (val > 0) {
                        this.classList.add('has-value');
                    } else {
                        this.classList.remove('has-value');
                    }
                    let total = 0;
                    document.querySelectorAll('.target-input[data-emp="' + CSS.escape(emp) + '"]').forEach(function(i) {
                        total += parseInt(i.value, 10) || 0;
                    });
                    const totalEl = document.getElementById('total_' + emp);
                    if (totalEl) totalEl.textContent = total > 0 ? total : '-';

                    clearTimeout(saveTimer);
                    saveTimer = setTimeout(() => autoSaveTarget(this), 600);
                });
                inp.addEventListener('change', function() {
                    clearTimeout(saveTimer);
                    autoSaveTarget(this);
                });
            });
        });
    </script>
</body>
</html>
