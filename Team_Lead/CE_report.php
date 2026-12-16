<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
require 'db.php';
require_once __DIR__ . '/../meeting_production_helper.php';
if (session_status() === PHP_SESSION_NONE) { 
    session_start(); 
}

// Get current user (team leader)
$current_username = $_SESSION['username'] ?? '';

// Helper functions
if (!function_exists('h')) {
    function h($s) { 
        return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); 
    }
}

function calculateExperience($joining_date) {
    if (empty($joining_date)) return '0 Y 0 M';
    
    $join_date = new DateTime($joining_date);
    $current_date = new DateTime();
    $interval = $current_date->diff($join_date);
    
    $years = $interval->y;
    $months = $interval->m;
    
    return $years . ' Y ' . $months . ' M';
}

if (!function_exists('getFiscalWeeks')) {
    function getFiscalWeeks($fy_year) {
        $cur_start = new DateTime("$fy_year-04-01");
        $fy_end = new DateTime(($fy_year + 1) . "-03-31");
        $weeks = [];
        $w = 1;
        while ($cur_start <= $fy_end) {
            $w_start = $cur_start->format('Y-m-d');
            $end = clone $cur_start;
            while ($end->format('N') != 6 && $end < $fy_end) {
                $end->modify('+1 day');
            }
            $w_end = $end->format('Y-m-d');
            $weeks[$w] = [
                'week' => $w,
                'start' => $w_start,
                'end' => $w_end,
                'year' => $fy_year
            ];
            $cur_start = clone $end;
            while ($cur_start->format('N') != 1 && $cur_start <= $fy_end) {
                $cur_start->modify('+1 day');
            }
            $w++;
        }
        return $weeks;
    }
}

if (!function_exists('calculateFiscalWeekNumber')) {
    function calculateFiscalWeekNumber($dateStr) {
        if (!$dateStr) return 1;
        $d = new DateTime($dateStr);
        $year = (int)$d->format('Y');
        $month = (int)$d->format('m');
        $fiscalStart = ($month < 4) ? new DateTime(($year - 1) . '-04-01') : new DateTime($year . '-04-01');
        if ($d < $fiscalStart) return 1;
        $cur = clone $fiscalStart;
        $sundays = 0;
        while ($cur < $d) {
            if ($cur->format('w') == 0) $sundays++;
            $cur->modify('+1 day');
        }
        return (1 + $sundays);
    }
}

// Get current team leader's team_id
$team_leader_team = null;
$team_leader_name = '';
$team_leader_team_name = '';
if ($current_username) {
    $stmt = $mysqli->prepare("SELECT e.team_id, e.employee_name, t.team_name FROM employee_master e, team_master t WHERE employee_username = ? AND e.team_id=t.team_id AND e.status = 'Active'");
    $stmt->bind_param("s", $current_username);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        $team_leader_team = $row['team_id'];
        $team_leader_name = $row['employee_name'];
        $team_leader_team_name = $row['team_name'];
    }
    $stmt->close();
}

// Calculate Default Financial Week (Starts April 1st)
$today = new DateTime();
$curr_y = (int)$today->format('Y');
if ((int)$today->format('n') < 4) { $curr_y--; }
$default_week = calculateFiscalWeekNumber($today->format('Y-m-d'));

// Get parameters
$start_date_param = trim($_GET['start_date'] ?? '');
$end_date_param   = trim($_GET['end_date'] ?? '');
$employee_id      = trim($_GET['employee_id'] ?? '');
$team_id          = strtoupper(trim($_GET['team_id'] ?? 'CE'));
if (!in_array($team_id, ['CE', 'LE', 'TS', 'QC', 'AP'], true)) {
    $team_id = 'CE';
}
$process          = trim($_GET['process'] ?? '');

if (!empty($start_date_param) && !empty($end_date_param)) {
    $start_date = $start_date_param;
    $end_date = $end_date_param;
    $s_dt = new DateTime($start_date);
    $fy_calc_y = (int)$s_dt->format('Y');
    if ((int)$s_dt->format('n') < 4) { $fy_calc_y--; }
    $week = isset($_GET['week']) && $_GET['week'] !== '' ? (int)$_GET['week'] : calculateFiscalWeekNumber($start_date);
    $year = isset($_GET['year']) && $_GET['year'] !== '' ? (int)$_GET['year'] : $fy_calc_y;
} else {
    $year = (int)($_GET['year'] ?? $curr_y);
    $week = (int)($_GET['week'] ?? $default_week);
    $fy_weeks = getFiscalWeeks($year);
    if (isset($fy_weeks[$week])) {
        $start_date = $fy_weeks[$week]['start'];
        $end_date = $fy_weeks[$week]['end'];
    } else {
        $start_date = date('Y-m-d');
        $end_date = date('Y-m-d');
    }
}

$week_str = "Week " . (int)$week . ", " . (int)$year;

// Handle Excel Download - Simple .xls without libraries
if (isset($_GET['download']) && $_GET['download'] == 'excel') {
    $sql = "SELECT 
        em.employee_id,
        em.employee_name,
        em.employee_username,
        em.designation_id,
        em.joining_date,
        COALESCE(wt.target_limit, 0) as target_limit,
        COALESCE(wt.achieved_target, 0) as achieved_target,
        COALESCE(ec.error_count, 0) as error_count,
        pm.process_name,
        d.designation_name
    FROM employee_master em
    LEFT JOIN weekly_targets wt ON em.employee_username = wt.tm_id AND wt.week_number = ? AND wt.year = ?
    LEFT JOIN (
        SELECT 
            error_made_by AS employee_username,
            COUNT(*) as error_count
        FROM error_log
        WHERE week = ? AND status = 'Active'
        GROUP BY error_made_by
    ) ec ON em.employee_username = ec.employee_username COLLATE utf8mb4_general_ci
    LEFT JOIN process_master pm ON em.designation_id = pm.process_id AND pm.status = 'Active'
    LEFT JOIN designation_master d ON em.designation_id = d.designation_id AND d.status = 'Active'
    WHERE em.status = 'Active' 
    AND em.team_id = ?
    ORDER BY em.employee_name ASC";
    
    $stmt = $mysqli->prepare($sql);
    $stmt->bind_param("iisi", $week, $year, $week_str, $team_leader_team);
    $stmt->execute();
    $excel_data = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    
    $filename = "Weekly_Report_Week_{$week}_{$year}_Team_{$team_leader_team_name}.xls";
    
    header('Content-Type: application/vnd.ms-excel');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');
    
    echo '<html><head><meta charset="UTF-8"><style>';
    echo 'table { border-collapse: collapse; width: 100%; }';
    echo 'th { background-color: #2c3e50; color: white; font-weight: bold; padding: 8px; border: 1px solid #ddd; text-align: center; }';
    echo 'td { padding: 8px; border: 1px solid #ddd; }';
    echo '.title { font-size: 18px; font-weight: bold; text-align: center; background-color: #f2f2f2; padding: 10px; }';
    echo '.subtitle { text-align: center; padding: 5px; }';
    echo '.header-row { background-color: #f8f9fa; }';
    echo '.summary-row { background-color: #e9ecef; font-weight: bold; }';
    echo '</style></head><body>';
    echo '<table>';
    echo '<tr><td colspan="14" class="title">Meeting Report</td></tr>';
    echo '<tr><td colspan="14" class="subtitle">Week: ' . $week . ', Year: ' . $year . '</td></tr>';
    echo '<tr><td colspan="14" class="subtitle">Team: ' . $team_leader_team_name . '</td></tr>';
    echo '<tr><td colspan="14">&nbsp;</td></tr>';
    echo '<tr class="header-row">';
    echo '<th>S.No</th><th>Employee ID</th><th>Employee Name</th><th>Experience</th><th>Designation</th><th>Process</th>';
    echo '<th>Target</th><th>Achieved</th><th>Points</th><th>Errors</th><th>Error Points</th><th>Production %</th><th>Accuracy %</th><th>NET Prod %</th>';
    echo '</tr>';
    
    $team_totals = ['target' => 0, 'achieved' => 0, 'points' => 0, 'errors' => 0, 'error_points' => 0];
    $sno = 1;
    foreach ($excel_data as $emp) {
        $achieved = $emp['achieved_target'] > 0 ? $emp['achieved_target'] : 0;
        $points = $achieved / 250;
        $error_points = $emp['error_count'];
        $production_percentage = $emp['target_limit'] > 0 ? ($achieved / $emp['target_limit']) * 100 : 0;
        if ($achieved > 0) {
            $accuracy_percentage = (($achieved - ($emp['error_count'] * 100)) / $achieved) * 100;
            $accuracy_percentage = max(0, min(100, $accuracy_percentage));
        } else {
            $accuracy_percentage = 0;
        }
        $net_prod = ($production_percentage * $accuracy_percentage) / 100;
        
        $team_totals['target'] += $emp['target_limit'];
        $team_totals['achieved'] += $achieved;
        $team_totals['points'] += $points;
        $team_totals['errors'] += $emp['error_count'];
        $team_totals['error_points'] += $error_points;
        
        echo '<tr>';
        echo '<td>' . $sno++ . '</td>';
        echo '<td>' . htmlspecialchars($emp['employee_username']) . '</td>';
        echo '<td>' . htmlspecialchars($emp['employee_name']) . '</td>';
        echo '<td>' . htmlspecialchars(calculateExperience($emp['joining_date'])) . '</td>';
        echo '<td>' . htmlspecialchars($emp['designation_name'] ?: $emp['designation_id']) . '</td>';
        echo '<td>' . htmlspecialchars($emp['process_name'] ?: $emp['designation_id']) . '</td>';
        echo '<td>' . number_format($emp['target_limit']) . '</td>';
        echo '<td>' . number_format($achieved) . '</td>';
        echo '<td>' . number_format($points, 2) . '</td>';
        echo '<td>' . $emp['error_count'] . '</td>';
        echo '<td>' . $error_points . '</td>';
        echo '<td>' . number_format($production_percentage, 1) . '%</td>';
        echo '<td>' . number_format($accuracy_percentage, 1) . '%</td>';
        echo '<td>' . number_format($net_prod, 1) . '%</td>';
        echo '</tr>';
    }
    
    $team_avg_production = $team_totals['target'] > 0 ? ($team_totals['achieved'] / $team_totals['target']) * 100 : 0;
    if ($team_totals['achieved'] > 0) {
        $team_avg_accuracy = (($team_totals['achieved'] - ($team_totals['errors'] * 100)) / $team_totals['achieved']) * 100;
        $team_avg_accuracy = max(0, min(100, $team_avg_accuracy));
    } else {
        $team_avg_accuracy = 0;
    }
    $team_avg_net = ($team_avg_production * $team_avg_accuracy) / 100;
    
    echo '<tr class="summary-row">';
    echo '<td colspan="6" style="text-align: right;"><strong>TEAM SUMMARY:</strong></td>';
    echo '<td>' . number_format($team_totals['target']) . '</td>';
    echo '<td>' . number_format($team_totals['achieved']) . '</td>';
    echo '<td>' . number_format($team_totals['points'], 2) . '</td>';
    echo '<td>' . $team_totals['errors'] . '</td>';
    echo '<td>' . $team_totals['error_points'] . '</td>';
    echo '<td>' . number_format($team_avg_production, 1) . '%</td>';
    echo '<td>' . number_format($team_avg_accuracy, 1) . '%</td>';
    echo '<td>' . number_format($team_avg_net, 1) . '%</td>';
    echo '</tr></table></body></html>';
    exit();
}

// Fetch Teams for Filter Dropdown
$teams_filter_list = [];
$teams_res = $mysqli->query("SELECT team_id, team_name FROM team_master WHERE status = 'Active' ORDER BY team_name");
if ($teams_res) {
    while ($t = $teams_res->fetch_assoc()) {
        $teams_filter_list[] = $t;
    }
}

// Fetch Employees for Filter Dropdown (all active team members, excluding TL)
$all_emp_filter_list = [];
$safe_tl_uname = $mysqli->real_escape_string($current_username);
$safe_tl_name = $mysqli->real_escape_string($team_leader_name);
if (stripos((string)$team_leader_team_name, 'image') !== false) {
    $team_scope_cond = "(TRIM(em.reporting_manager) = '{$safe_tl_name}' OR TRIM(em.reporting_manager) = '{$safe_tl_uname}') AND em.employee_username != '{$safe_tl_uname}'";
} else {
    $team_scope_cond = "(
        em.reporting_manager LIKE '%Bragadeeshwaran%'
        OR em.reporting_manager LIKE '%Jayachandran%'
        OR em.employee_username IN ('TPS005', 'TPS032')
        OR em.employee_name LIKE '%Dhanalakshmi%'
        OR em.employee_name LIKE '%Manjuparkavi%'
        " . (!empty($team_leader_team) ? "OR em.team_id = " . (int)$team_leader_team : "") . "
    ) AND em.employee_username != '{$safe_tl_uname}' AND em.employee_username != 'TPS002' AND em.employee_name NOT LIKE '%Bragadeeshwaran%'";
}

$emp_filter_sql = "SELECT employee_id, employee_name, employee_username FROM employee_master em WHERE em.status = 'Active' AND {$team_scope_cond} ORDER BY em.employee_name ASC";
$all_emp_filter_res = $mysqli->query($emp_filter_sql);
if ($all_emp_filter_res) {
    while ($e = $all_emp_filter_res->fetch_assoc()) {
        $all_emp_filter_list[] = $e;
    }
}

// Fetch Processes for Filter Dropdown & Mapping
$all_proc_filter_list = [];
$all_proc_filter_res = $mysqli->query("SELECT process_id, process_name FROM process_master WHERE status = 'Active' ORDER BY process_name");
if ($all_proc_filter_res) {
    while ($p = $all_proc_filter_res->fetch_assoc()) {
        $all_proc_filter_list[] = $p;
    }
}

$process_map = [];
$pm_result = $mysqli->query("SELECT process_id, process_name FROM process_master");
if ($pm_result) {
    while ($row = $pm_result->fetch_assoc()) {
        if (!empty($row['process_name'])) {
            $process_map[$row['process_id']] = trim($row['process_name']);
        }
    }
}

// Build Employee Filter Conditions (UQ Team scope + department/process matching)
$is_uq_team = (strtoupper(trim((string)$team_leader_team_name)) === 'UQ');
$emp_conds = ["em.status = 'Active'"];
if (!empty($employee_id)) {
    $emp_conds[] = "em.employee_id = " . (int)$employee_id;
} else {
    $norm_proc_expr = "REPLACE(REPLACE(COALESCE(em.process, ''), ', ', ','), ' ,', ',')";
    if ($team_id === 'CE') {
        $emp_conds[] = $team_scope_cond;
        $emp_conds[] = "(
            em.department = 'CE'
            OR (
                em.employee_username != 'TPS026' AND (
                    FIND_IN_SET('1', {$norm_proc_expr})
                    OR FIND_IN_SET('11', {$norm_proc_expr})
                    OR FIND_IN_SET('12', {$norm_proc_expr})
                    OR EXISTS (SELECT 1 FROM process_master pm2 WHERE FIND_IN_SET(pm2.process_id, {$norm_proc_expr}) AND pm2.process_name LIKE '%CE%')
                    OR pm.process_name LIKE '%CE%'
                )
            )
        )";
    } elseif ($team_id === 'LE') {
        $emp_conds[] = $team_scope_cond;
        $emp_conds[] = "(
            em.department = 'LE'
            OR FIND_IN_SET('2', {$norm_proc_expr})
            OR em.process = 'LE'
            OR em.team_id = 10
            OR EXISTS (SELECT 1 FROM process_master pm2 WHERE FIND_IN_SET(pm2.process_id, {$norm_proc_expr}) AND (pm2.process_name LIKE '%LE%' OR pm2.process_name LIKE '%Language%'))
            OR pm.process_name LIKE '%LE%'
            OR pm.process_name LIKE '%Language%'
        )";
    } elseif ($team_id === 'TS') {
        $emp_conds[] = $team_scope_cond;
        $emp_conds[] = "(
            em.department = 'TS'
            OR FIND_IN_SET('3', {$norm_proc_expr})
            OR FIND_IN_SET('20', {$norm_proc_expr})
            OR FIND_IN_SET('68', {$norm_proc_expr})
            OR FIND_IN_SET('67', {$norm_proc_expr})
            OR FIND_IN_SET('9', {$norm_proc_expr})
            OR em.process = 'TS'
            OR em.team_id = 5
            OR EXISTS (SELECT 1 FROM process_master pm2 WHERE FIND_IN_SET(pm2.process_id, {$norm_proc_expr}) AND (pm2.process_name LIKE '%TS%' OR pm2.process_name LIKE '%PAG%'))
        )";
    } elseif ($team_id === 'QC') {
        $emp_conds[] = $team_scope_cond;
        $emp_conds[] = "(
            em.department = 'QC'
            OR EXISTS (SELECT 1 FROM process_master pm2 WHERE FIND_IN_SET(pm2.process_id, {$norm_proc_expr}) AND pm2.process_name LIKE '%QC%')
            OR pm.process_name LIKE '%QC%'
        )";
    } elseif ($team_id === 'AP') {
        if (!$is_uq_team) {
            $emp_conds[] = $team_scope_cond;
        }
        $emp_conds[] = "(
            em.department = 'AP'
            OR EXISTS (SELECT 1 FROM process_master pm2 WHERE FIND_IN_SET(pm2.process_id, {$norm_proc_expr}) AND pm2.process_name LIKE '%AP%')
            OR pm.process_name LIKE '%AP%'
        )";
    }
}

if (!empty($process)) {
    $p_esc = $mysqli->real_escape_string($process);
    $norm_proc_expr = "REPLACE(REPLACE(COALESCE(em.process, ''), ', ', ','), ' ,', ',')";
    $emp_conds[] = "(pm.process_name LIKE '%$p_esc%' OR em.process LIKE '%$p_esc%' OR EXISTS (SELECT 1 FROM process_master pm_f WHERE FIND_IN_SET(pm_f.process_id, {$norm_proc_expr}) AND pm_f.process_name LIKE '%$p_esc%'))";
}

$employees_sql = "SELECT 
    em.employee_id,
    em.employee_name,
    em.employee_username,
    em.team_id,
    em.designation_id,
    em.joining_date,
    em.process,
    pm.process_name,
    d.designation_name
FROM employee_master em
LEFT JOIN process_master pm ON em.designation_id = pm.process_id AND pm.status = 'Active'
LEFT JOIN designation_master d ON em.designation_id = d.designation_id AND d.status = 'Active'
WHERE " . implode(" AND ", $emp_conds) . "
ORDER BY em.employee_username ASC";

$employees_res = $mysqli->query($employees_sql)->fetch_all(MYSQLI_ASSOC);

// Default Working Days (Mon-Sat, excluding Sundays) for selected period
$default_working_days = 0;
try {
    $d_cur = new DateTime($start_date);
    $d_end = new DateTime($end_date);
    while ($d_cur <= $d_end) {
        if ((int)$d_cur->format('N') !== 7) {
            $default_working_days++;
        }
        $d_cur->modify('+1 day');
    }
} catch (Exception $e) {
    $default_working_days = 6;
}
if ($default_working_days <= 0) $default_working_days = 6;

// Preload saved Extra Points & Small Box data from the selected team's meeting tables
$meeting_prefix_map = [
    'CE' => 'ce_meeting',
    'LE' => 'le_meeting',
    'TS' => 'ts_meeting',
    'QC' => 'qc_meeting',
    'AP' => 'ap_meeting',
];
$m_prefix = $meeting_prefix_map[$team_id] ?? 'ce_meeting';
$ep_table = $m_prefix . '_extra_points';
$sb_table = $m_prefix . '_small_box';

$saved_extra_points = [];
$chk_ep_tbl = $mysqli->query("SHOW TABLES LIKE '{$ep_table}'");
if ($chk_ep_tbl && $chk_ep_tbl->num_rows > 0) {
    $stmt_ep_load = $mysqli->prepare("SELECT tm_id, process_name, extra_points FROM `{$ep_table}` WHERE period_from = ? AND period_to = ?");
    if ($stmt_ep_load) {
        $stmt_ep_load->bind_param("ss", $start_date, $end_date);
        $stmt_ep_load->execute();
        $res_ep = $stmt_ep_load->get_result();
        while ($ep_r = $res_ep->fetch_assoc()) {
            $saved_extra_points[$ep_r['tm_id']][$ep_r['process_name']] = (float)$ep_r['extra_points'];
        }
        $stmt_ep_load->close();
    }
}

$saved_small_box = [];
$chk_sb_tbl = $mysqli->query("SHOW TABLES LIKE '{$sb_table}'");
if ($chk_sb_tbl && $chk_sb_tbl->num_rows > 0) {
    $stmt_sb_load = $mysqli->prepare("SELECT tm_id, target_val, daily_points, working_days, leave_count, total_points FROM `{$sb_table}` WHERE period_from = ? AND period_to = ?");
    if ($stmt_sb_load) {
        $stmt_sb_load->bind_param("ss", $start_date, $end_date);
        $stmt_sb_load->execute();
        $res_sb = $stmt_sb_load->get_result();
        while ($sb_r = $res_sb->fetch_assoc()) {
            $saved_small_box[$sb_r['tm_id']] = $sb_r;
        }
        $stmt_sb_load->close();
    }
}

// Prepared statements matching the 5 meeting pages (weekly_targets & article_errors)
$stmt_target_proc = $mysqli->prepare("SELECT SUM(target_limit) as total_target, SUM(leave_count) as total_leave FROM weekly_targets WHERE tm_id = ? AND week_number = ? AND year = ? AND process_name = ?");
$stmt_target_proc_fallback = $mysqli->prepare("SELECT target_limit FROM weekly_targets WHERE tm_id = ? AND process_name = ? AND target_limit > 0 ORDER BY id DESC LIMIT 1");
$stmt_target = $mysqli->prepare("SELECT SUM(target_limit) as total_target, SUM(leave_count) as total_leave FROM weekly_targets WHERE tm_id = ? AND week_number = ? AND year = ?");
$stmt_target_fallback = $mysqli->prepare("SELECT target_limit FROM weekly_targets WHERE tm_id = ? AND (process_name IS NULL OR process_name = '') AND target_limit > 0 ORDER BY id DESC LIMIT 1");
$stmt_target_any_fallback = $mysqli->prepare("SELECT target_limit FROM weekly_targets WHERE tm_id = ? AND target_limit > 0 ORDER BY id DESC LIMIT 1");

$stmt_internal_error = $mysqli->prepare("SELECT COUNT(*) as error_count FROM article_errors WHERE team_error_made_by = ? AND (LOWER(internal_external) = 'internal' OR internal_external IS NULL OR internal_external = '') AND DATE(date) BETWEEN ? AND ?");
$stmt_external_error = $mysqli->prepare("SELECT COUNT(*) as error_count FROM article_errors WHERE team_error_made_by = ? AND LOWER(internal_external) = 'external' AND DATE(date) BETWEEN ? AND ?");

// Helper: Fetch process-wise achieved count using meeting_production_helper.php + meeting page fallbacks
function getUqProcessAchieved($mysqli, $emp_username, $proc_name, $from_date, $to_date, $team_mode = 'CE') {
    $proc = strtoupper(trim((string)$proc_name));
    if ($proc === '' || $proc === 'UNASSIGNED') return 0.0;
    if ($proc === 'LANGUAGE EDITOR') $proc = 'LE';

    if ($team_mode === 'LE' || $proc === 'LE') {
        $stmt = $mysqli->prepare(
            "SELECT COALESCE(SUM(COALESCE(NULLIF(CAST(l.wc_exref AS UNSIGNED), 0), NULLIF(l.word_count, 0), NULLIF(c.word_count, 0), NULLIF(j.word_count, 0), 0)), 0) AS total_prod
             FROM jobs j
             LEFT JOIN le l ON j.job_id = l.job_id
             LEFT JOIN ce c ON j.job_id = c.job_id
             WHERE (
                 ((l.assigned_to_le = ? OR j.assigned_to = ? OR j.assigned_le = ?)
                  AND (l.status IN ('Completed', 'LE Done', 'Done', 'LE & LE-QC Done') OR l.le_comp_date IS NOT NULL)
                  AND DATE(COALESCE(l.le_comp_date, l.le_date, l.date, j.job_date)) BETWEEN ? AND ?)
                 OR
                 (l.assigned_to_le_qc = ?
                  AND (l.status IN ('Completed', 'LE Done', 'Done', 'LE & LE-QC Done') OR l.leqc_comp_date IS NOT NULL)
                  AND DATE(COALESCE(l.leqc_comp_date, l.le_comp_date, l.le_date, l.date, j.job_date)) BETWEEN ? AND ?)
             )"
        );
        if ($stmt) {
            $stmt->bind_param("ssssssss", $emp_username, $emp_username, $emp_username, $from_date, $to_date, $emp_username, $from_date, $to_date);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            return (float)($row['total_prod'] ?? 0);
        }
        return 0.0;
    }

    if ($team_mode === 'AP') {
        $stmt = $mysqli->prepare(
            "SELECT COALESCE(SUM(
                (CASE WHEN a.process_member = ? AND a.process_status = 'Completed' THEN COALESCE(NULLIF(j.word_count, 0), 0) ELSE 0 END) +
                (CASE WHEN a.supplements_member = ? AND a.supplements_status = 'Completed' THEN COALESCE(NULLIF(j.word_count, 0), 0) ELSE 0 END) +
                (CASE WHEN a.supplements_member_2 = ? AND a.supplements_status_2 = 'Completed' THEN COALESCE(NULLIF(j.word_count, 0), 0) ELSE 0 END)
            ), 0) AS total_prod
            FROM ap_assign a
            JOIN jobs j ON a.job_id = j.job_id
            WHERE (
                (a.process_member = ? AND a.process_status = 'Completed')
                OR (a.supplements_member = ? AND a.supplements_status = 'Completed')
                OR (a.supplements_member_2 = ? AND a.supplements_status_2 = 'Completed')
            )
            AND DATE(COALESCE(a.last_updated, a.date, j.job_date)) BETWEEN ? AND ?"
        );
        if ($stmt) {
            $stmt->bind_param("ssssssss", $emp_username, $emp_username, $emp_username, $emp_username, $emp_username, $emp_username, $from_date, $to_date);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            return (float)($row['total_prod'] ?? 0);
        }
        return 0.0;
    }

    if (in_array($proc, ['TABLE_FQA', 'TABLE FQA', 'TAB_FQA'], true)) {
        $stmt = $mysqli->prepare(
            "SELECT COALESCE(SUM(CAST(p.table_fqa_count AS UNSIGNED)), 0) AS total_prod
             FROM pag p
             WHERE p.assigned_to_table_fqa = ?
               AND p.table_fqa_status IN ('FQA completed', 'FQA Completed', 'Completed')
               AND DATE(COALESCE(p.last_updated, p.created_at)) BETWEEN ? AND ?"
        );
        if ($stmt) {
            $stmt->bind_param("sss", $emp_username, $from_date, $to_date);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            return (float)($row['total_prod'] ?? 0);
        }
        return 0.0;
    }

    $res = getMeetingProcessProduction($mysqli, $emp_username, $proc, $from_date, $to_date);
    return $res !== null ? (float)$res : 0.0;
}

// Calculate metrics for each employee matching the selected team's meeting page
$performance_data = [];
$chart_labels = [];
$chart_net_prod = [];
$chart_accuracy = [];
$team_stats = [
    'total_employees' => 0,
    'total_target' => 0,
    'total_achieved' => 0,
    'total_errors' => 0,
    'total_internal_errors' => 0,
    'total_external_errors' => 0,
    'total_points' => 0,
    'total_sb_points' => 0,
    'total_error_points' => 0,
    'avg_production' => 0,
    'avg_accuracy' => 0,
    'avg_net_prod' => 0
];

foreach ($employees_res as $emp) {
    $username = $emp['employee_username'];
    $emp_name = $emp['employee_name'];

    // Process list & display
    $raw_processes = explode(',', (string)($emp['process'] ?? ''));
    $mapped_names = [];
    foreach ($raw_processes as $pid) {
        $pid = trim($pid);
        if (!empty($pid) && isset($process_map[$pid])) {
            $mapped_names[] = $process_map[$pid];
        } elseif (!empty($pid) && !is_numeric($pid)) {
            $mapped_names[] = $pid;
        }
    }
    $emp_proc_list = array_values(array_unique($mapped_names));
    if (empty($emp_proc_list)) {
        $emp_proc_list = !empty($emp['process_name']) ? [$emp['process_name']] : [$team_id];
    }
    $emp['process_display_name'] = implode(', ', $emp_proc_list);

    // Internal & External Errors from article_errors (matching all 5 meeting pages)
    $int_err = 0;
    if ($stmt_internal_error) {
        $stmt_internal_error->bind_param("sss", $emp_name, $start_date, $end_date);
        $stmt_internal_error->execute();
        $res_ie = $stmt_internal_error->get_result()->fetch_assoc();
        $int_err = (int)($res_ie['error_count'] ?? 0);
    }
    $ext_err = 0;
    if ($stmt_external_error) {
        $stmt_external_error->bind_param("sss", $emp_name, $start_date, $end_date);
        $stmt_external_error->execute();
        $res_ee = $stmt_external_error->get_result()->fetch_assoc();
        $ext_err = (int)($res_ee['error_count'] ?? 0);
    }
    $total_err = $int_err + $ext_err;
    $internal_err_points = $int_err * 2;
    $external_err_points = $ext_err * 4;
    $total_error_points = $internal_err_points + $external_err_points;

    $emp_first_target = 0.0;
    $emp_legacy_leave = 0;
    $sum_main_total_points = 0.0;
    $total_target_pages = 0.0;
    $total_achieved_pages = 0.0;

    if ($team_id === 'LE' || $team_id === 'AP') {
        // Single-target & single-production calculation (matching le_meeting.php & ap_meeting.php)
        $target = 0.0;
        $leave_count = 0;
        if ($stmt_target) {
            $stmt_target->bind_param("sii", $username, $week, $year);
            $stmt_target->execute();
            $res_t = $stmt_target->get_result()->fetch_assoc();
            $target = (float)($res_t['total_target'] ?? 0);
            $leave_count = (int)($res_t['total_leave'] ?? 0);
        }
        if ($target == 0 && $stmt_target_any_fallback) {
            $stmt_target_any_fallback->bind_param("s", $username);
            $stmt_target_any_fallback->execute();
            $res_tf = $stmt_target_any_fallback->get_result()->fetch_assoc();
            $target = (float)($res_tf['target_limit'] ?? 0);
        }
        $emp_first_target = $target;
        $emp_legacy_leave = $leave_count;
        $total_target_pages = $target;

        $production = getUqProcessAchieved($mysqli, $username, $team_id, $start_date, $end_date, $team_id);
        $total_achieved_pages = $production;

        $production_points = ($target > 0) ? round($production / ($target / 100), 2) : round($production, 2);
        $p_key = $emp_proc_list[0] ?? $team_id;
        $extra_points = isset($saved_extra_points[$username][$p_key])
            ? (float)$saved_extra_points[$username][$p_key]
            : (isset($saved_extra_points[$username][$emp['process_display_name']]) ? (float)$saved_extra_points[$username][$emp['process_display_name']] : 1.0);
        $sum_main_total_points = round($production_points * $extra_points, 2);
    } else {
        // Multi-process calculation (matching ce_meeting.php, ts_meeting.php, qc_meeting.php)
        $proc_count = count($emp_proc_list);
        foreach ($emp_proc_list as $p_name) {
            $target = 0.0;
            $leave_count = 0;
            if ($stmt_target_proc) {
                $stmt_target_proc->bind_param("siis", $username, $week, $year, $p_name);
                $stmt_target_proc->execute();
                $res_tp = $stmt_target_proc->get_result()->fetch_assoc();
                $target = (float)($res_tp['total_target'] ?? 0);
                $leave_count = (int)($res_tp['total_leave'] ?? 0);
            }
            if ($target == 0 && $stmt_target_proc_fallback) {
                $stmt_target_proc_fallback->bind_param("ss", $username, $p_name);
                $stmt_target_proc_fallback->execute();
                $res_tpf = $stmt_target_proc_fallback->get_result()->fetch_assoc();
                $target = (float)($res_tpf['target_limit'] ?? 0);
            }
            if ($target == 0 && ($p_name === $team_id || $proc_count === 1) && $stmt_target) {
                $stmt_target->bind_param("sii", $username, $week, $year);
                $stmt_target->execute();
                $res_t = $stmt_target->get_result()->fetch_assoc();
                $target = (float)($res_t['total_target'] ?? 0);
                if ($leave_count == 0) {
                    $leave_count = (int)($res_t['total_leave'] ?? 0);
                }
                if ($target == 0 && $stmt_target_fallback) {
                    $stmt_target_fallback->bind_param("s", $username);
                    $stmt_target_fallback->execute();
                    $res_tf = $stmt_target_fallback->get_result()->fetch_assoc();
                    $target = (float)($res_tf['target_limit'] ?? 0);
                }
            }
            if ($emp_first_target == 0 && $target > 0) {
                $emp_first_target = $target;
            }
            if ($emp_legacy_leave == 0 && $leave_count > 0) {
                $emp_legacy_leave = $leave_count;
            }

            $production = getUqProcessAchieved($mysqli, $username, $p_name, $start_date, $end_date, $team_id);
            $total_target_pages += $target;
            $total_achieved_pages += $production;

            $extra_points = isset($saved_extra_points[$username][$p_name])
                ? (float)$saved_extra_points[$username][$p_name]
                : 1.0;

            if ($team_id === 'TS') {
                $row_points = round($production * $extra_points, 2);
            } else {
                $production_points = ($target > 0) ? round($production / ($target / 100), 2) : round($production, 2);
                $row_points = round($production_points * $extra_points, 2);
            }
            $sum_main_total_points += $row_points;
        }
        if ($emp_legacy_leave == 0 && $stmt_target) {
            $stmt_target->bind_param("sii", $username, $week, $year);
            $stmt_target->execute();
            $res_tl_chk = $stmt_target->get_result()->fetch_assoc();
            $emp_legacy_leave = (int)($res_tl_chk['total_leave'] ?? 0);
        }
    }

    // Small box total points & leave (matching meeting pages)
    $sb_target = $emp_first_target;
    $sb_saved = $saved_small_box[$username] ?? null;
    if ($sb_saved !== null) {
        $sb_days = (float)$sb_saved['working_days'];
        $sb_leave = (int)$sb_saved['leave_count'];
        $sb_total_points = (float)$sb_saved['total_points'];
    } else {
        $sb_days = (float)$default_working_days;
        $sb_leave = $emp_legacy_leave;
        if ($team_id === 'TS') {
            $sb_total_points = round($sb_target * $sb_days, 2);
        } else {
            $sb_daily_points = ($sb_target > 0) ? 100.0 : 0.0;
            $sb_total_points = round($sb_daily_points * $sb_days, 2);
        }
    }

    $prod_pct = ($sb_total_points > 0) ? round(($sum_main_total_points / $sb_total_points) * 100, 2) : 0;
    $accuracy = 0;
    if ($sum_main_total_points > 0) {
        $accuracy = round((($sum_main_total_points - $total_error_points) / $sum_main_total_points) * 100, 2);
        if ($accuracy < 0) $accuracy = 0;
        if ($accuracy > 100) $accuracy = 100;
    }
    $net_prod_pct = ($sb_total_points > 0) ? round($prod_pct - $total_error_points, 2) : 0;
    if ($net_prod_pct < 0) $net_prod_pct = 0;

    $emp['target_pages'] = $total_target_pages;
    $emp['achieved_pages'] = $total_achieved_pages;
    $emp['points'] = $sum_main_total_points;
    $emp['internal_errors'] = $int_err;
    $emp['external_errors'] = $ext_err;
    $emp['internal_error_points'] = $internal_err_points;
    $emp['external_error_points'] = $external_err_points;
    $emp['production_percentage'] = $prod_pct;
    $emp['net_prod_percentage'] = $net_prod_pct;
    $emp['accuracy_percentage'] = $accuracy;
    $emp['leave'] = $sb_leave;
    $emp['experience'] = calculateExperience($emp['joining_date']);

    $performance_data[] = $emp;

    $chart_labels[] = $emp['employee_name'];
    $chart_net_prod[] = round($emp['net_prod_percentage'], 2);
    $chart_accuracy[] = round($emp['accuracy_percentage'], 2);

    $team_stats['total_employees']++;
    $team_stats['total_target'] += $total_target_pages;
    $team_stats['total_achieved'] += $total_achieved_pages;
    $team_stats['total_internal_errors'] += $int_err;
    $team_stats['total_external_errors'] += $ext_err;
    $team_stats['total_errors'] += $total_err;
    $team_stats['total_points'] += $sum_main_total_points;
    $team_stats['total_sb_points'] += $sb_total_points;
    $team_stats['total_error_points'] += $total_error_points;
}

if ($team_stats['total_employees'] > 0) {
    $team_stats['avg_production'] = $team_stats['total_sb_points'] > 0
        ? round(($team_stats['total_points'] / $team_stats['total_sb_points']) * 100, 2)
        : 0;
    $team_stats['avg_net_prod'] = $team_stats['total_sb_points'] > 0
        ? max(0, round($team_stats['avg_production'] - $team_stats['total_error_points'], 2))
        : 0;
    if ($team_stats['total_points'] > 0) {
        $team_calc_acc = (($team_stats['total_points'] - $team_stats['total_error_points']) / $team_stats['total_points']) * 100;
        $team_stats['avg_accuracy'] = max(0, min(100, round($team_calc_acc, 2)));
    } else {
        $team_stats['avg_accuracy'] = 0;
    }
}

// Compute Dynamic Header & Chart Period Label
$start_m_d = date('m-d', strtotime($start_date));
$end_m_d   = date('m-d', strtotime($end_date));
$start_y   = (int)date('Y', strtotime($start_date));
$end_y     = (int)date('Y', strtotime($end_date));

$period_label = '';
if ($start_m_d === '04-01' && $end_m_d === '03-31' && $end_y === ($start_y + 1)) {
    $period_label = "{$start_y} - {$end_y} (April - March)";
} else {
    $first_day = date('Y-m-01', strtotime($start_date));
    $last_day  = date('Y-m-t', strtotime($start_date));
    if ($start_date === $first_day && $end_date === $last_day) {
        $period_label = date('F Y', strtotime($start_date));
    } elseif (date('Y-m', strtotime($start_date)) === date('Y-m', strtotime($end_date)) && (strtotime($end_date) - strtotime($start_date)) > 7 * 86400) {
        $period_label = date('F Y', strtotime($start_date));
    } else {
        if (!empty($week)) {
            $period_label = "Week {$week}, {$year}";
        } else {
            $period_label = date('d-M-Y', strtotime($start_date)) . ' to ' . date('d-M-Y', strtotime($end_date));
        }
    }
}

$selected_employee_label = '';
if (!empty($employee_id)) {
    foreach ($all_emp_filter_list as $emp_item) {
        if ((string)$emp_item['employee_id'] === (string)$employee_id) {
            $e_code = !empty($emp_item['employee_username']) ? " (" . $emp_item['employee_username'] . ")" : "";
            $selected_employee_label = " - " . $emp_item['employee_name'] . $e_code;
            break;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Meeting Report - Team <?= h($team_leader_team_name) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        body { background-color: #f8f9fa; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        .main-content { margin-top: 70px; padding: 20px; max-width: 1600px; margin-left: auto; margin-right: auto; }
        .card { box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075); margin-bottom: 20px; }

        /* Ash Page Header Banner (Matching Navbar Color) */
        .page-title-container {
            background: var(--ash, #6c757d);
            color: white;
            padding: 12px 20px;
            border-radius: 12px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
            flex-wrap: wrap;
            gap: 15px;
        }

        .page-title-container h1,
        .page-title-container h4 {
            margin: 0;
            font-size: 1.25rem;
            font-weight: 600;
            color: white;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .filter-box { background-color: white; border-radius: 10px; padding: 20px; margin-bottom: 20px; box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075); }
        .table-container {
            width: 100%;
            position: relative;
            background: #ffffff;
        }
        .table-responsive {
            width: 100%;
            max-height: 70vh !important;
            overflow-y: auto !important;
            overflow-x: auto !important;
            position: relative !important;
            -webkit-overflow-scrolling: touch;
        }
        .table {
            border-collapse: separate !important;
            border-spacing: 0 !important;
            width: 100% !important;
            margin-bottom: 0 !important;
        }
        .table thead {
            position: static !important;
        }
        .table th,
        .table thead th,
        .table-responsive .table thead th {
            background-color: #5e6b77 !important;
            color: #ffffff !important;
            position: sticky !important;
            top: 0 !important;
            z-index: 100 !important;
            border: 1px solid #4f5a64 !important;
            vertical-align: middle !important;
            text-align: center !important;
            padding: 8px 6px !important;
            font-size: 0.8rem !important;
            font-weight: 600 !important;
            line-height: 1.2 !important;
            text-transform: uppercase !important;
            white-space: normal !important;
            box-sizing: border-box !important;
        }
        .table td,
        .table tbody td {
            vertical-align: middle !important;
            border-bottom: 1px solid #dee2e6 !important;
            font-size: 0.74rem !important;
            padding: 0.35rem 0.25rem !important;
            white-space: normal !important;
            word-break: normal !important;
        }
        .table tbody tr:nth-child(even) td:not(.bg-warning):not(.bg-danger) {
            background-color: #f2f4f6 !important;
        }
        .table tbody tr:nth-child(odd) td:not(.bg-warning):not(.bg-danger) {
            background-color: #ffffff !important;
        }
        .table tbody tr:hover td:not(.bg-warning):not(.bg-danger) {
            background-color: #e9ecef !important;
        }
        .table tbody tr:nth-child(even) td.sticky-col-1 {
            background-color: #f2f4f6 !important;
        }
        .table tbody tr:nth-child(odd) td.sticky-col-1 {
            background-color: #ffffff !important;
        }
        .table tbody tr:hover td.sticky-col-1 {
            background-color: #e9ecef !important;
        }
        .table tbody tr.table-secondary td {
            background-color: #e2e3e5 !important;
            font-weight: bold;
        }
        .chart-container { height: 400px; }
        html body .sys-kpi-card.kpi-indigo { background: linear-gradient(135deg, #eef2ff 0%, #e0e7ff 100%) !important; background-color: #eef2ff !important; }
        html body .sys-kpi-card.kpi-rose { background: linear-gradient(135deg, #fef2f2 0%, #fee2e2 100%) !important; background-color: #fef2f2 !important; }
        html body .sys-kpi-card.kpi-cyan { background: linear-gradient(135deg, #ecfeff 0%, #cffafe 100%) !important; background-color: #ecfeff !important; }
        html body .sys-kpi-card.kpi-amber { background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%) !important; background-color: #fffbeb !important; }
    </style>
</head>
<body>
    <?php require 'header.php'; ?>
    
    <div class="main-content">
        <!-- Header with Title -->
        <div class="page-title-container">
            <div>
                <h4 class="mb-1 text-white"><i class="fas fa-file-alt me-2"></i>Meeting Report</h4>
                <p class="text-white-50 mb-0 small">Team: <?= h($team_leader_team_name) ?> (<?= h($team_id) ?>) | <?= h($period_label) ?> (<?= date('d-m-Y', strtotime($start_date)) ?> to <?= date('d-m-Y', strtotime($end_date)) ?>)<?= !empty($selected_employee_label) ? ' | ' . h(ltrim($selected_employee_label, ' - ')) : '' ?></p>
            </div>
        </div>

        <!-- Team Statistics Cards -->
        <div class="row g-3 mb-4">
            <div class="col-md-3">
                <div class="sys-kpi-card kpi-indigo">
                    <div class="sys-kpi-icon"><i class="fas fa-users"></i></div>
                    <div class="sys-kpi-body">
                        <div class="sys-kpi-label">Team Members</div>
                        <div class="sys-kpi-value"><?= $team_stats['total_employees'] ?></div>
                        <div class="sys-kpi-sub">Active members</div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="sys-kpi-card kpi-rose">
                    <div class="sys-kpi-icon"><i class="fas fa-bullseye"></i></div>
                    <div class="sys-kpi-body">
                        <div class="sys-kpi-label">Total Target</div>
                        <div class="sys-kpi-value"><?= number_format($team_stats['total_target']) ?></div>
                        <div class="sys-kpi-sub">Weekly target</div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="sys-kpi-card kpi-cyan">
                    <div class="sys-kpi-icon"><i class="fas fa-check-circle"></i></div>
                    <div class="sys-kpi-body">
                        <div class="sys-kpi-label">Total Achieved</div>
                        <div class="sys-kpi-value"><?= number_format($team_stats['total_achieved']) ?></div>
                        <div class="sys-kpi-sub">Completed output</div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="sys-kpi-card kpi-amber">
                    <div class="sys-kpi-icon"><i class="fas fa-exclamation-triangle"></i></div>
                    <div class="sys-kpi-body">
                        <div class="sys-kpi-label">Total Errors</div>
                        <div class="sys-kpi-value"><?= $team_stats['total_errors'] ?></div>
                        <div class="sys-kpi-sub">Quality issues</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Filter Form -->
        <div class="filter-box">
            <form method="get" class="row g-3 align-items-end">
                <div class="col-md-2">
                    <label class="form-label fw-semibold">Start Date</label>
                    <input type="date" name="start_date" class="form-control form-control-sm" value="<?= h($start_date) ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label fw-semibold">End Date</label>
                    <input type="date" name="end_date" class="form-control form-control-sm" value="<?= h($end_date) ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label fw-semibold">Select Week</label>
                    <select id="week_selector" class="form-select form-select-sm">
                        <option value="">Custom Date</option>
                        <?php
                        $current_month = (int)date('n');
                        $fy_yr = (int)date('Y');
                        if ($current_month < 4) { $fy_yr--; }
                        $fiscal_weeks = getFiscalWeeks($fy_yr);
                        foreach ($fiscal_weeks as $fw) {
                            $w = $fw['week'];
                            $w_start = $fw['start'];
                            $w_end = $fw['end'];
                            $w_start_fmt = date('d-M-y', strtotime($w_start));
                            $w_end_fmt = date('d-M-y', strtotime($w_end));
                            $val = "{$w_start}|{$w_end}";
                            $selected = ($val === "$start_date|$end_date" || ((int)$week === $w && empty($start_date_param))) ? 'selected' : '';
                            echo "<option value='{$val}' {$selected} data-week='{$w}' data-year='{$fy_yr}'>Week {$w} ({$w_start_fmt} to {$w_end_fmt})</option>";
                        }
                        ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label fw-semibold">Select Month</label>
                    <select id="month_selector" class="form-select form-select-sm">
                        <option value="">Select Month</option>
                        <?php
                        $fy_base = date('Y');
                        if (date('n') < 4) { $fy_base--; }
                        $fy_months = [
                            ['m' => 4, 'y' => $fy_base, 'name' => 'April'],
                            ['m' => 5, 'y' => $fy_base, 'name' => 'May'],
                            ['m' => 6, 'y' => $fy_base, 'name' => 'June'],
                            ['m' => 7, 'y' => $fy_base, 'name' => 'July'],
                            ['m' => 8, 'y' => $fy_base, 'name' => 'August'],
                            ['m' => 9, 'y' => $fy_base, 'name' => 'September'],
                            ['m' => 10, 'y' => $fy_base, 'name' => 'October'],
                            ['m' => 11, 'y' => $fy_base, 'name' => 'November'],
                            ['m' => 12, 'y' => $fy_base, 'name' => 'December'],
                            ['m' => 1, 'y' => $fy_base + 1, 'name' => 'January'],
                            ['m' => 2, 'y' => $fy_base + 1, 'name' => 'February'],
                            ['m' => 3, 'y' => $fy_base + 1, 'name' => 'March']
                        ];
                        foreach ($fy_months as $fym) {
                            $m_str = str_pad($fym['m'], 2, '0', STR_PAD_LEFT);
                            $y_str = $fym['y'];
                            $m_start = "{$y_str}-{$m_str}-01";
                            $last_day = date('t', strtotime($m_start));
                            $m_end = "{$y_str}-{$m_str}-{$last_day}";
                            $val = "{$m_start}|{$m_end}";
                            $selected = ($val === "$start_date|$end_date") ? 'selected' : '';
                            echo "<option value='{$val}' {$selected}>{$fym['name']} {$y_str}</option>";
                        }
                        ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label fw-semibold">Select Year</label>
                    <select id="year_selector" class="form-select form-select-sm">
                        <option value="">Select Year</option>
                        <?php
                        $curr_fy_start = (int)date('Y');
                        if ((int)date('n') < 4) { $curr_fy_start--; }
                        for ($fy = $curr_fy_start + 1; $fy >= $curr_fy_start - 3; $fy--) {
                            $fy_next = $fy + 1;
                            $fy_start_date = "$fy-04-01";
                            $fy_end_date = "$fy_next-03-31";
                            $val = "{$fy_start_date}|{$fy_end_date}";
                            $selected = ($val === "$start_date|$end_date") ? 'selected' : '';
                            echo "<option value='{$val}' {$selected}>{$fy} - {$fy_next} (April - March)</option>";
                        }
                        ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label fw-semibold">Employee</label>
                    <select name="employee_id" class="form-select form-select-sm">
                        <option value="">All Employees</option>
                        <?php foreach($all_emp_filter_list as $emp_opt): ?>
                            <option value="<?= $emp_opt['employee_id'] ?>" <?= (string)$employee_id === (string)$emp_opt['employee_id'] ? 'selected' : '' ?>>
                                <?= !empty($emp_opt['employee_username']) ? h($emp_opt['employee_username']) . ' - ' : '' ?><?= h($emp_opt['employee_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label fw-semibold">Team</label>
                    <select name="team_id" class="form-select form-select-sm">
                        <?php foreach(['CE', 'LE', 'TS', 'QC', 'AP'] as $stage_team): ?>
                            <option value="<?= $stage_team ?>" <?= (string)$team_id === $stage_team ? 'selected' : '' ?>>
                                <?= $stage_team ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label fw-semibold">Process</label>
                    <select name="process" class="form-select form-select-sm">
                        <option value="">All Processes</option>
                        <?php foreach($all_proc_filter_list as $proc_opt): ?>
                            <option value="<?= h($proc_opt['process_name']) ?>" <?= $process === $proc_opt['process_name'] ? 'selected' : '' ?>>
                                <?= h($proc_opt['process_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <input type="hidden" name="week" id="hidden_week" value="<?= h($week) ?>">
                <input type="hidden" name="year" id="hidden_year" value="<?= h($year) ?>">
                <div class="col-md-4 d-flex align-items-end gap-2">
                    <button type="submit" class="btn btn-primary btn-sm text-nowrap"><i class="fas fa-filter me-1"></i> Apply Filters</button>
                    <a href="CE_report.php" class="btn btn-outline-secondary btn-sm text-nowrap"><i class="fas fa-undo me-1"></i> Reset</a>
                </div>
            </form>
        </div>

        <!-- Weekly Report Table -->
        <div class="card mb-4">
            <div class="card-header bg-secondary text-white">
                <h5 class="mb-0"><i class="fas fa-table me-2"></i>Production Details (<?= h($team_id) ?>) - <?= h($period_label . $selected_employee_label) ?></h5>
            </div>
            <div class="card-body p-0">
                <div class="table-container">
                <div class="table-responsive">
                    <table class="table table-bordered table-striped align-middle mb-0">
                        <thead>
                            <tr>
                                <th class="sticky-col-1">S.No</th>
                                <th>ID</th>
                                <th>Name</th>
                                <th>Exp</th>
                                <th>Process</th>
                                <th>Target Pages</th>
                                <th>Achieved Pages</th>
                                <th>Production %</th>
                                <th>Internal Error</th>
                                <th>Error Points</th>
                                <th>External Error</th>
                                <th>Error Points</th>
                                <th>NET Prod %</th>
                                <th>Accuracy %</th>
                                <th>Leave</th>
                                <th>Remarks</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if(!empty($performance_data)): ?>
                                <?php $counter = 1; ?>
                                <?php foreach($performance_data as $emp): ?>
                                <tr class="text-center align-middle">
                                    <td class="fw-bold sticky-col-1 text-nowrap"><?= $counter++ ?></td>
                                    <td class="text-nowrap"><?= h($emp['employee_username']) ?></td>
                                    <td class="text-start" style="min-width: 95px;"><?= h($emp['employee_name']) ?></td>
                                    <td class="text-nowrap"><?= h($emp['experience']) ?></td>
                                    <td style="max-width: 120px; font-size: 0.68rem; line-height: 1.2;"><?= h($emp['process_display_name'] ?? 'Unassigned') ?></td>
                                    <td><?= number_format($emp['target_pages']) ?></td>
                                    <td><?= number_format($emp['achieved_pages']) ?></td>
                                    <td><?= number_format($emp['production_percentage'], 1) ?>%</td>
                                    <td class="fw-bold">
                                        <?php if ($emp['internal_errors'] > 0): ?>
                                            <span class="badge" style="background-color: #fd7e14; color: #ffffff; font-size: 0.76rem; padding: 0.3em 0.55em;"><?= $emp['internal_errors'] ?></span>
                                        <?php else: ?>
                                            <?= $emp['internal_errors'] ?>
                                        <?php endif; ?>
                                    </td>
                                    <td class="fw-bold text-danger"><?= $emp['internal_error_points'] ?></td>
                                    <td class="fw-bold">
                                        <?php if ($emp['external_errors'] > 0): ?>
                                            <span class="badge" style="background-color: #dc3545; color: #ffffff; font-size: 0.76rem; padding: 0.3em 0.55em;"><?= $emp['external_errors'] ?></span>
                                        <?php else: ?>
                                            <?= $emp['external_errors'] ?>
                                        <?php endif; ?>
                                    </td>
                                    <td class="fw-bold text-danger"><?= $emp['external_error_points'] ?></td>
                                    <td class="fw-bold"><?= number_format($emp['net_prod_percentage'], 1) ?></td>
                                    <td class="fw-bold"><?= number_format($emp['accuracy_percentage'], 2) ?>%</td>
                                    <td class="p-1">
                                        <input type="text" class="form-control form-control-sm text-center" name="leave[<?= h($emp['employee_username']) ?>]" value="<?= (int)($emp['leave'] ?? 0) ?>" style="width: 44px; min-width: 44px; padding: 0.15rem 0.25rem; font-size: 0.75rem; margin: 0 auto;">
                                    </td>
                                    <td class="p-1">
                                        <span class="text-muted">—</span>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                
                                <!-- Team Summary Row -->
                                <tr class="table-secondary fw-bold text-center">
                                    <td colspan="5" class="text-end">TEAM SUMMARY:</td>
                                    <td><?= number_format($team_stats['total_target']) ?></td>
                                    <td><?= number_format($team_stats['total_achieved']) ?></td>
                                    <td><?= number_format($team_stats['avg_production'], 1) ?></td>
                                    <td><?= $team_stats['total_internal_errors'] ?></td>
                                    <td><?= $team_stats['total_internal_errors'] * 2 ?></td>
                                    <td><?= $team_stats['total_external_errors'] ?></td>
                                    <td><?= $team_stats['total_external_errors'] * 4 ?></td>
                                    <td><?= number_format($team_stats['avg_net_prod'], 1) ?></td>
                                    <td><?= number_format($team_stats['avg_accuracy'], 2) ?>%</td>
                                    <td></td>
                                    <td></td>
                                </tr>
                            <?php else: ?>
                                <tr>
                                    <td colspan="16" class="text-center py-4">
                                        <div class="text-muted">
                                            <i class="fas fa-clipboard-list fa-3x mb-3"></i>
                                            <h5>No production data available</h5>
                                            <p>No team members found or no data for Week <?= $week ?>, <?= $year ?></p>
                                        </div>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                </div>
            </div>
        </div>

        <!-- Performance Chart -->
        <div class="card mb-4">
            <div class="card-header bg-secondary text-white">
                <h5 class="mb-0"><i class="fas fa-chart-line me-2"></i>Performance Chart - <?= h($period_label . $selected_employee_label) ?></h5>
            </div>
            <div class="card-body">
                <div class="chart-container">
                    <canvas id="performanceChart"></canvas>
                </div>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        $('#week_selector').change(function() {
            var val = $(this).val();
            if (val) {
                var dates = val.split('|');
                $('input[name="start_date"]').val(dates[0]);
                $('input[name="end_date"]').val(dates[1]);
                $('#month_selector').val('');
                $('#year_selector').val('');
                var selectedWeek = $(this).find('option:selected').data('week');
                var selectedYear = $(this).find('option:selected').data('year');
                if (selectedWeek) { $('#hidden_week').val(selectedWeek); }
                if (selectedYear) { $('#hidden_year').val(selectedYear); }
            }
        });

        $('#month_selector').change(function() {
            var val = $(this).val();
            if (val) {
                var dates = val.split('|');
                $('input[name="start_date"]').val(dates[0]);
                $('input[name="end_date"]').val(dates[1]);
                $('#week_selector').val('');
                $('#year_selector').val('');
                $('#hidden_week').val('');
            }
        });

        $('#year_selector').change(function() {
            var val = $(this).val();
            if (val) {
                var dates = val.split('|');
                $('input[name="start_date"]').val(dates[0]);
                $('input[name="end_date"]').val(dates[1]);
                $('#week_selector').val('');
                $('#month_selector').val('');
                $('#hidden_week').val('');
            }
        });

        const netProdData = <?= json_encode($chart_net_prod) ?>;
        const accuracyData = <?= json_encode($chart_accuracy) ?>;
        const allValues = [...netProdData, ...accuracyData].map(Number).filter(v => !isNaN(v));
        const maxVal = allValues.length ? Math.max(...allValues) : 100;
        const computedYMax = Math.max(120, Math.ceil((maxVal + 18) / 20) * 20);

        const barTopLabelPlugin = {
            id: 'barTopLabelPlugin',
            afterDatasetsDraw(chart) {
                const ctx = chart.ctx;
                chart.data.datasets.forEach((dataset, datasetIndex) => {
                    const meta = chart.getDatasetMeta(datasetIndex);
                    if (!meta.hidden) {
                        meta.data.forEach((element, index) => {
                            const val = dataset.data[index];
                            if (val !== undefined && val !== null && !isNaN(val) && val > 0) {
                                ctx.save();
                                ctx.font = 'bold 11px sans-serif';
                                ctx.fillStyle = '#1e293b';
                                ctx.textAlign = 'center';
                                ctx.textBaseline = 'bottom';
                                ctx.fillText(val + '%', element.x, element.y - 3);
                                ctx.restore();
                            }
                        });
                    }
                });
            }
        };

        const ctx = document.getElementById('performanceChart').getContext('2d');
        const performanceChart = new Chart(ctx, {
            type: 'bar',
            plugins: [barTopLabelPlugin],
            data: {
                labels: <?= json_encode($chart_labels) ?>,
                datasets: [{
                    label: 'NET Prod %',
                    data: netProdData,
                    backgroundColor: 'rgba(54, 162, 235, 0.7)',
                    borderColor: 'rgba(54, 162, 235, 1)',
                    borderWidth: 1,
                    yAxisID: 'y'
                }, {
                    label: 'Accuracy %',
                    data: accuracyData,
                    backgroundColor: '#198754',
                    borderColor: '#146c43',
                    borderWidth: 1,
                    type: 'bar',
                    yAxisID: 'y'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    x: {
                        ticks: {
                            maxRotation: 45,
                            minRotation: 45
                        }
                    },
                    y: {
                        beginAtZero: true,
                        max: computedYMax,
                        ticks: {
                            stepSize: 20
                        },
                        title: {
                            display: true,
                            text: 'Percentage (%)'
                        }
                    }
                },
                plugins: {
                    legend: {
                        position: 'top',
                    },
                    title: {
                        display: true,
                        text: <?= json_encode('Performance Comparison - ' . $period_label . $selected_employee_label) ?>
                    }
                }
            }
        });
    </script>
</body>
</html>
