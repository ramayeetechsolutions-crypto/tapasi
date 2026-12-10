<?php
// Helper function to safely print data and prevent errors
if (!function_exists('h')) {
    function h($s) {
        return htmlspecialchars((string)$s, ENT_QUOTES);
    }
}

// Start session and check login
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['username'])) {
    if (isset($_POST['ajax'])) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'Unauthorized']);
        exit;
    }
    header("Location: ../index.php");
    exit;
}

require_once 'db.php';

// --- AUTO ENSURE COLUMNS EXIST IN weekly_targets ---
$chk_cols = $mysqli->query("SHOW COLUMNS FROM weekly_targets LIKE 'reason'");
if ($chk_cols && $chk_cols->num_rows == 0) {
    @$mysqli->query("ALTER TABLE weekly_targets ADD COLUMN reason TEXT DEFAULT NULL");
}
$chk_leave = $mysqli->query("SHOW COLUMNS FROM weekly_targets LIKE 'leave_count'");
if ($chk_leave && $chk_leave->num_rows == 0) {
    @$mysqli->query("ALTER TABLE weekly_targets ADD COLUMN leave_count INT DEFAULT 0");
}
$chk_ie = $mysqli->query("SHOW COLUMNS FROM article_errors LIKE 'internal_external'");
if ($chk_ie && $chk_ie->num_rows == 0) {
    @$mysqli->query("ALTER TABLE article_errors ADD COLUMN internal_external VARCHAR(50) DEFAULT 'Internal'");
}

// --- AUTO ENSURE CE MEETING TABLES EXIST ---
@$mysqli->query("CREATE TABLE IF NOT EXISTS ce_meeting_extra_points (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tm_id VARCHAR(100) NOT NULL,
    process_name VARCHAR(100) NOT NULL,
    period_from DATE NOT NULL,
    period_to DATE NOT NULL,
    extra_points DECIMAL(10,4) NOT NULL DEFAULT 1.0000,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_tm_proc_period (tm_id, process_name, period_from, period_to)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

@$mysqli->query("CREATE TABLE IF NOT EXISTS ce_meeting_small_box (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tm_id VARCHAR(100) NOT NULL,
    period_from DATE NOT NULL,
    period_to DATE NOT NULL,
    target_val DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    daily_points DECIMAL(10,2) NOT NULL DEFAULT 100.00,
    working_days DECIMAL(10,2) NOT NULL DEFAULT 6.00,
    leave_count INT NOT NULL DEFAULT 0,
    total_points DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_tm_period (tm_id, period_from, period_to)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Auto-ensure default values for NOT NULL columns to prevent strict mode errors on live/fresh DBs
@$mysqli->query("ALTER TABLE weekly_targets MODIFY COLUMN from_date DATE DEFAULT '2000-01-01'");
@$mysqli->query("ALTER TABLE weekly_targets MODIFY COLUMN to_date DATE DEFAULT '2000-01-01'");
@$mysqli->query("ALTER TABLE weekly_targets MODIFY COLUMN tl_id INT DEFAULT 0");
@$mysqli->query("ALTER TABLE weekly_targets MODIFY COLUMN assigned_by INT DEFAULT 0");
@$mysqli->query("ALTER TABLE weekly_targets MODIFY COLUMN target_limit INT DEFAULT 0");

// --- APRIL-BASED OPERATIONAL WEEK DATE CALCULATOR (Matches target_assignment.php) ---
if (!function_exists('getOpWeekDates')) {
    function getOpWeekDates($week_number, $year = null) {
        if ($year === null) $year = date('Y');
        $april_first = strtotime($year . '-04-01');
        $day_of_week = date('N', $april_first);
        $first_monday = ($day_of_week == 1) ? $april_first : strtotime('+' . (8 - $day_of_week) . ' days', $april_first);
        $week_start = strtotime('+' . (($week_number - 1) * 7) . ' days', $first_monday);
        $week_end = strtotime('+5 days', $week_start); // Monday to Saturday
        return [
            'from_date' => date('Y-m-d', $week_start),
            'to_date' => date('Y-m-d', $week_end)
        ];
    }
}

// --- AJAX SAVE LOGIC FOR WEEKLY DATA & LEAVE ---
if (isset($_POST['ajax']) && $_POST['ajax'] == 'save_weekly_data') {
    header('Content-Type: application/json');
    try {
        $emp_id = $_POST['emp_id'] ?? '';
        $week_num = (int)($_POST['week_num'] ?? 0);
        $reason = trim($_POST['reason'] ?? '');
        $year = !empty($_POST['year']) ? (int)$_POST['year'] : date('Y');

        $dates = getOpWeekDates($week_num, $year);
        $from_date = $dates['from_date'] ?? date('Y-m-d');
        $to_date = $dates['to_date'] ?? date('Y-m-d');

        // Check if data already exists for this week
        $check_sql = "SELECT id FROM weekly_targets WHERE tm_id = ? AND week_number = ? AND year = ?";
        $stmt_chk = $mysqli->prepare($check_sql);
        $stmt_chk->bind_param("sii", $emp_id, $week_num, $year);
        $stmt_chk->execute();
        $res_chk = $stmt_chk->get_result();
        
        if ($res_chk->num_rows > 0) {
            $upd = $mysqli->prepare("UPDATE weekly_targets SET reason=? WHERE tm_id=? AND week_number=? AND year=?");
            $upd->bind_param("ssii", $reason, $emp_id, $week_num, $year);
            $upd->execute();
        } else {
            $ins = $mysqli->prepare("INSERT INTO weekly_targets 
                (tl_id, tm_id, target_limit, from_date, to_date, assigned_by, assigned_date, achieved_target, status, week_number, year, reason, leave_count) 
                VALUES (0, ?, 0, ?, ?, 0, NOW(), 0, 'Active', ?, ?, ?, 0)");
            $ins->bind_param("ssssss", $emp_id, $from_date, $to_date, $week_num, $year, $reason);
            $ins->execute();
        }
        echo json_encode(['success' => true]);
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// --- AJAX INLINE SAVE FOR EXTRA POINTS (MAIN BOX) ---
if (isset($_POST['ajax']) && $_POST['ajax'] == 'save_extra_points') {
    header('Content-Type: application/json');
    try {
        $emp_id = trim($_POST['emp_id'] ?? '');
        $process_name = trim($_POST['process_name'] ?? '');
        $period_from = trim($_POST['period_from'] ?? '');
        $period_to = trim($_POST['period_to'] ?? '');
        $extra_points = (float)($_POST['extra_points'] ?? 1);
        if ($extra_points < 0) $extra_points = 0;

        if ($emp_id === '' || $process_name === '' || $period_from === '' || $period_to === '') {
            echo json_encode(['success' => false, 'error' => 'Missing parameters']);
            exit;
        }

        $stmt_ep = $mysqli->prepare("INSERT INTO ce_meeting_extra_points (tm_id, process_name, period_from, period_to, extra_points)
            VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE extra_points = VALUES(extra_points)");
        $stmt_ep->bind_param("ssssd", $emp_id, $process_name, $period_from, $period_to, $extra_points);
        $stmt_ep->execute();
        $stmt_ep->close();

        echo json_encode(['success' => true]);
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// --- AJAX INLINE SAVE FOR 2ND SMALL BOX ---
if (isset($_POST['ajax']) && $_POST['ajax'] == 'save_small_box') {
    header('Content-Type: application/json');
    try {
        $emp_id = trim($_POST['emp_id'] ?? '');
        $period_from = trim($_POST['period_from'] ?? '');
        $period_to = trim($_POST['period_to'] ?? '');
        $week_num = (int)($_POST['week_num'] ?? 0);
        $year = !empty($_POST['year']) ? (int)$_POST['year'] : (int)date('Y');
        $target_val = (float)($_POST['target_val'] ?? 0);
        $daily_points = (float)($_POST['daily_points'] ?? 0);
        $working_days = (float)($_POST['working_days'] ?? 0);
        $leave_count = max(0, (int)($_POST['leave_count'] ?? 0));
        $total_points = (float)($_POST['total_points'] ?? 0);

        if ($emp_id === '' || $period_from === '' || $period_to === '') {
            echo json_encode(['success' => false, 'error' => 'Missing parameters']);
            exit;
        }

        $stmt_sb = $mysqli->prepare("INSERT INTO ce_meeting_small_box (tm_id, period_from, period_to, target_val, daily_points, working_days, leave_count, total_points)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                daily_points = VALUES(daily_points),
                working_days = VALUES(working_days),
                leave_count = VALUES(leave_count),
                total_points = VALUES(total_points)");
        $stmt_sb->bind_param("sssdddid", $emp_id, $period_from, $period_to, $target_val, $daily_points, $working_days, $leave_count, $total_points);
        $stmt_sb->execute();
        $stmt_sb->close();

        // Sync leave_count to weekly_targets when within a single week window
        $days_span = (strtotime($period_to) - strtotime($period_from)) / 86400;
        if ($week_num > 0 && $days_span <= 7) {
            $stmt_chk = $mysqli->prepare("SELECT id FROM weekly_targets WHERE tm_id = ? AND week_number = ? AND year = ? LIMIT 1");
            $stmt_chk->bind_param("sii", $emp_id, $week_num, $year);
            $stmt_chk->execute();
            $res_chk = $stmt_chk->get_result();
            if ($res_chk->num_rows > 0) {
                $upd = $mysqli->prepare("UPDATE weekly_targets SET leave_count = ? WHERE tm_id = ? AND week_number = ? AND year = ?");
                $upd->bind_param("isii", $leave_count, $emp_id, $week_num, $year);
                $upd->execute();
                $upd->close();
            } else {
                $dates = getOpWeekDates($week_num, $year);
                $f_d = $dates['from_date'] ?? $period_from;
                $t_d = $dates['to_date'] ?? $period_to;
                $ins = $mysqli->prepare("INSERT INTO weekly_targets
                    (tl_id, tm_id, target_limit, from_date, to_date, assigned_by, assigned_date, achieved_target, status, week_number, year, reason, leave_count)
                    VALUES (0, ?, 0, ?, ?, 0, NOW(), 0, 'Active', ?, ?, '', ?)");
                $ins->bind_param("sssiii", $emp_id, $f_d, $t_d, $week_num, $year, $leave_count);
                $ins->execute();
                $ins->close();
            }
            $stmt_chk->close();
        }

        echo json_encode(['success' => true]);
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// --- AJAX INLINE SAVE FOR LEAVE ---
if (isset($_POST['ajax']) && $_POST['ajax'] == 'save_leave_count') {
    header('Content-Type: application/json');
    try {
        $emp_id = $_POST['emp_id'] ?? '';
        $week_num = (int)($_POST['week_num'] ?? 0);
        $leave_val = (int)($_POST['leave_val'] ?? 0);
        $year = !empty($_POST['year']) ? (int)$_POST['year'] : date('Y');

        $dates = getOpWeekDates($week_num, $year);
        $from_date = $dates['from_date'] ?? date('Y-m-d');
        $to_date = $dates['to_date'] ?? date('Y-m-d');

        $check_sql = "SELECT id FROM weekly_targets WHERE tm_id = ? AND week_number = ? AND year = ?";
        $stmt_chk = $mysqli->prepare($check_sql);
        $stmt_chk->bind_param("sii", $emp_id, $week_num, $year);
        $stmt_chk->execute();
        $res_chk = $stmt_chk->get_result();

        if ($res_chk->num_rows > 0) {
            $upd = $mysqli->prepare("UPDATE weekly_targets SET leave_count=? WHERE tm_id=? AND week_number=? AND year=?");
            $upd->bind_param("isii", $leave_val, $emp_id, $week_num, $year);
            $upd->execute();
        } else {
            $ins = $mysqli->prepare("INSERT INTO weekly_targets 
                (tl_id, tm_id, target_limit, from_date, to_date, assigned_by, assigned_date, achieved_target, status, week_number, year, reason, leave_count) 
                VALUES (0, ?, 0, ?, ?, 0, NOW(), 0, 'Active', ?, ?, '', ?)");
            $ins->bind_param("sssssi", $emp_id, $from_date, $to_date, $week_num, $year, $leave_val);
            $ins->execute();
        }
        echo json_encode(['success' => true]);
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

require 'header.php'; // Include your existing header

// --- APRIL-BASED OPERATIONAL WEEK DATE CALCULATOR (Matches target_assignment.php) ---
if (!function_exists('getOpWeekDates')) {
    function getOpWeekDates($week_number, $year = null) {
        if ($year === null) $year = date('Y');
        $april_first = strtotime($year . '-04-01');
        $day_of_week = date('N', $april_first);
        $first_monday = ($day_of_week == 1) ? $april_first : strtotime('+' . (8 - $day_of_week) . ' days', $april_first);
        $week_start = strtotime('+' . (($week_number - 1) * 7) . ' days', $first_monday);
        $week_end = strtotime('+5 days', $week_start); // Monday to Saturday
        return [
            'from_date' => date('Y-m-d', $week_start),
            'to_date' => date('Y-m-d', $week_end)
        ];
    }
}

// Current Operational Week (April based)
if (!function_exists('getCurrentOpWeek')) {
    function getCurrentOpWeek($year = null) {
        if ($year === null) $year = date('Y');
        $now = time();
        $april_first = strtotime($year . '-04-01');
        if ($now < $april_first) {
            $year = $year - 1;
            $april_first = strtotime($year . '-04-01');
        }
        $day_of_week = date('N', $april_first);
        $first_monday = ($day_of_week == 1) ? $april_first : strtotime('+' . (8 - $day_of_week) . ' days', $april_first);
        $diff_weeks = floor(($now - $first_monday) / (7 * 86400)) + 1;
        return max(1, min(53, (int)$diff_weeks));
    }
}

// Fiscal Weeks Calculation function (April 1st based)
if (!function_exists('getFiscalWeeks')) {
    function getFiscalWeeks($fy_year) {
        $weeks = [];
        $fy_start = new DateTime("{$fy_year}-04-01");
        $fy_end = new DateTime(($fy_year + 1) . "-03-31");
        $cur_start = clone $fy_start;
        $w = 1;
        while ($cur_start <= $fy_end) {
            $end = clone $cur_start;
            $end->modify('+5 days');
            if ($end > $fy_end) { $end = clone $fy_end; }
            $weeks[$w] = [
                'week' => $w,
                'start' => $cur_start->format('Y-m-d'),
                'end' => $end->format('Y-m-d'),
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

// --- FILTERS & DYNAMIC WEEKS / MONTH LOGIC ---
$current_user = $_SESSION['username'] ?? '';

// Get Filters
$start_date_param = trim($_GET['start_date'] ?? '');
$end_date_param = trim($_GET['end_date'] ?? '');
$filter_tm = $_GET['filter_tm'] ?? '';
$filter_process = $_GET['filter_process'] ?? [];

$today_dt = new DateTime();
$curr_fy_y = (int)$today_dt->format('Y');
if ((int)$today_dt->format('n') < 4) { $curr_fy_y--; }

if (!empty($start_date_param) && !empty($end_date_param)) {
    $w1_from = $start_date_param;
    $w1_to = $end_date_param;
    $s_dt = new DateTime($w1_from);
    $fy_y = (int)$s_dt->format('Y');
    if ((int)$s_dt->format('n') < 4) { $fy_y--; }
    $filter_year = $fy_y;
    $filter_week = calculateFiscalWeekNumber($w1_from);
} else {
    $filter_week = (int)($_GET['filter_week'] ?? calculateFiscalWeekNumber(date('Y-m-d')));
    $filter_year = (int)($_GET['filter_year'] ?? $curr_fy_y);
    $fy_weeks = getFiscalWeeks($filter_year);
    if (isset($fy_weeks[$filter_week])) {
        $w1_from = $fy_weeks[$filter_week]['start'];
        $w1_to = $fy_weeks[$filter_week]['end'];
    } else {
        $w1_dates = getOpWeekDates($filter_week, $filter_year);
        $w1_from = $w1_dates['from_date'];
        $w1_to = $w1_dates['to_date'];
    }
}

// Calculate 4 Dynamic Weeks for Columns (Forward Order)
$w1 = (int)$filter_week;
$w2 = $w1 + 1 <= 53 ? $w1 + 1 : ($w1 + 1) - 53;
$w3 = $w2 + 1 <= 53 ? $w2 + 1 : ($w2 + 1) - 53;
$w4 = $w3 + 1 <= 53 ? $w3 + 1 : ($w3 + 1) - 53;

// Default Working Days (Mon-Sat, excluding Sundays) for selected period
$default_working_days = 0;
try {
    $d_cur = new DateTime($w1_from);
    $d_end = new DateTime($w1_to);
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

// Preload saved Extra Points & 2nd Small Box data for this period
$saved_extra_points = [];
$stmt_ep_load = $mysqli->prepare("SELECT tm_id, process_name, extra_points FROM ce_meeting_extra_points WHERE period_from = ? AND period_to = ?");
if ($stmt_ep_load) {
    $stmt_ep_load->bind_param("ss", $w1_from, $w1_to);
    $stmt_ep_load->execute();
    $res_ep = $stmt_ep_load->get_result();
    while ($ep_r = $res_ep->fetch_assoc()) {
        $saved_extra_points[$ep_r['tm_id']][$ep_r['process_name']] = (float)$ep_r['extra_points'];
    }
    $stmt_ep_load->close();
}

$saved_small_box = [];
$stmt_sb_load = $mysqli->prepare("SELECT tm_id, target_val, daily_points, working_days, leave_count, total_points FROM ce_meeting_small_box WHERE period_from = ? AND period_to = ?");
if ($stmt_sb_load) {
    $stmt_sb_load->bind_param("ss", $w1_from, $w1_to);
    $stmt_sb_load->execute();
    $res_sb = $stmt_sb_load->get_result();
    while ($sb_r = $res_sb->fetch_assoc()) {
        $saved_small_box[$sb_r['tm_id']] = $sb_r;
    }
    $stmt_sb_load->close();
}

// 1. Get the logged-in user's employee_name / Reporting Manager (Login-wise dynamic)
$user_employee_name = '';
$logged_in_name = '';
$user_reporting_manager = '';
$user_sql = "SELECT employee_name, reporting_manager FROM employee_master WHERE employee_username = ?";
$stmt_user = $mysqli->prepare($user_sql);
if ($stmt_user) {
    $stmt_user->bind_param("s", $current_user);
    $stmt_user->execute();
    $stmt_user->bind_result($logged_in_name, $user_reporting_manager);
    $stmt_user->fetch();
    $stmt_user->close();
}
// If user has a reporting manager, use that; if user is TL/Admin with empty RM, use their own name
$user_employee_name = !empty($user_reporting_manager) ? $user_reporting_manager : $logged_in_name;

// Target, Production and Error queries using selected date range
// Auto-ensure weekly_targets.process_name and ce.fqa_count exist
if ($chk_wtp = $mysqli->query("SHOW COLUMNS FROM weekly_targets LIKE 'process_name'")) {
    if ($chk_wtp->num_rows == 0) {
        $mysqli->query("ALTER TABLE weekly_targets ADD COLUMN process_name VARCHAR(100) NULL DEFAULT NULL AFTER tm_id");
    }
    $chk_wtp->free();
}
if ($chk_fqc = $mysqli->query("SHOW COLUMNS FROM ce LIKE 'fqa_count'")) {
    if ($chk_fqc->num_rows == 0) {
        $mysqli->query("ALTER TABLE ce ADD COLUMN fqa_count VARCHAR(50) NULL DEFAULT '0' AFTER ref");
    }
    $chk_fqc->free();
}

$target_sql = "SELECT SUM(target_limit) as total_target, SUM(leave_count) as total_leave FROM weekly_targets WHERE tm_id = ? AND week_number = ? AND year = ? AND (process_name IS NULL OR process_name = '')";
$stmt_target = $mysqli->prepare($target_sql);

$target_proc_sql = "SELECT SUM(target_limit) as total_target, SUM(leave_count) as total_leave FROM weekly_targets WHERE tm_id = ? AND week_number = ? AND year = ? AND process_name = ?";
$stmt_target_proc = $mysqli->prepare($target_proc_sql);

$target_proc_fallback_sql = "SELECT target_limit FROM weekly_targets WHERE tm_id = ? AND process_name = ? AND target_limit > 0 ORDER BY id DESC LIMIT 1";
$stmt_target_proc_fallback = $mysqli->prepare($target_proc_fallback_sql);

// Process-specific production queries (CE -> Word Count, Reference-CE -> REF Count, FQA-CE -> FQA Count)
$stmt_prod_ce = $mysqli->prepare("
    SELECT COALESCE(SUM(COALESCE(NULLIF(c.word_count,0), NULLIF(j.word_count,0), 0)), 0) AS total_prod
    FROM jobs j
    LEFT JOIN ce c ON j.job_id = c.job_id
    WHERE (c.assigned_to_content = ? OR (c.assigned_to_content IS NULL AND j.assigned_ce = ?))
      AND (c.ce_status = 'Completed' OR (c.ce_status IS NULL AND c.status IN ('Completed', 'CE Done', 'CE & REF Done')))
      AND DATE(COALESCE(c.ce_comp_date, c.ce_date, c.date, j.job_date)) BETWEEN ? AND ?
");
$stmt_prod_ref = $mysqli->prepare("
    SELECT COALESCE(SUM(CAST(COALESCE(NULLIF(c.ref,''), 0) AS UNSIGNED)), 0) AS total_prod
    FROM ce c
    WHERE c.assigned_to_img = ?
      AND (c.ref_status = 'Completed' OR (c.ref_status IS NULL AND c.status IN ('Completed', 'REF Done', 'CE & REF Done')))
      AND DATE(COALESCE(c.ref_comp_date, c.ce_date, c.date)) BETWEEN ? AND ?
");
$stmt_prod_fqa = $mysqli->prepare("
    SELECT COALESCE(SUM(CAST(COALESCE(NULLIF(c.fqa_count,''), 0) AS UNSIGNED)), 0) AS total_prod
    FROM jobs j
    LEFT JOIN ce c ON j.job_id = c.job_id
    WHERE (j.assigned_to = ? OR c.done_by = ?)
      AND (c.fqa_status = 'Completed' OR (c.fqa_status IS NULL AND c.status = 'Completed'))
      AND DATE(COALESCE(c.fqa_comp_date, c.ce_date, c.date, j.job_date)) BETWEEN ? AND ?
");

// Filter using Exact April-based Week/Date Range (BETWEEN start_date AND end_date)
$prod_sql = "
    SELECT (
        SELECT COALESCE(SUM(COALESCE(NULLIF(c.word_count,0), NULLIF(j.word_count,0), 0)), 0)
        FROM jobs j
        LEFT JOIN ce c ON j.job_id = c.job_id
        WHERE (
            -- 1. Content CE Assignment: counts immediately when marked Completed (without waiting for Move)
            (
                (c.assigned_to_content = ? OR (c.assigned_to_content IS NULL AND j.assigned_ce = ?))
                AND (c.ce_status = 'Completed' OR (c.ce_status IS NULL AND c.status IN ('Completed', 'CE Done', 'CE & REF Done')))
                AND DATE(COALESCE(c.ce_comp_date, c.ce_date, c.date, j.job_date)) BETWEEN ? AND ?
            )
            OR
            -- 2. REF Assignment: counts immediately when marked Completed (without waiting for Move)
            (
                c.assigned_to_img = ?
                AND (c.ref_status = 'Completed' OR (c.ref_status IS NULL AND c.status IN ('Completed', 'REF Done', 'CE & REF Done')))
                AND DATE(COALESCE(c.ref_comp_date, c.ce_date, c.date, j.job_date)) BETWEEN ? AND ?
            )
            OR
            -- 3. FQA Assignment / Done By: counts when FQA completed
            (
                (j.assigned_to = ? OR c.done_by = ?)
                AND (c.fqa_status = 'Completed' OR (c.fqa_status IS NULL AND c.status = 'Completed'))
                AND DATE(COALESCE(c.fqa_comp_date, c.ce_date, c.date, j.job_date)) BETWEEN ? AND ?
            )
        )
    ) + (
        SELECT COALESCE(SUM(COALESCE(NULLIF(l.word_count,0), NULLIF(j.word_count,0), 0)), 0)
        FROM jobs j
        LEFT JOIN le l ON j.job_id = l.job_id
        WHERE (l.assigned_to_le = ? OR l.assigned_to_le_qc = ? OR j.assigned_le = ?)
        AND DATE(COALESCE(l.le_date, l.date, j.job_date)) BETWEEN ? AND ?
    ) + (
        SELECT COALESCE(SUM(p.pages), 0)
        FROM jobs j
        LEFT JOIN pag p ON j.job_id = p.job_id
        WHERE (p.assigned_to_pag = ? OR p.done_by = ? OR j.assigned_pag = ?)
        AND DATE(COALESCE(p.last_updated, p.created_at, j.job_date)) BETWEEN ? AND ?
    ) + (
        SELECT COALESCE(SUM(q.pages), 0)
        FROM jobs j
        LEFT JOIN qc q ON j.job_id = q.job_id
        WHERE (q.assigned_to_qc = ? OR q.done_by = ? OR j.assigned_qc = ?)
        AND DATE(COALESCE(q.last_updated, q.created_at, j.job_date)) BETWEEN ? AND ?
    ) AS total_prod
";
$stmt_prod = $mysqli->prepare($prod_sql);

$internal_error_sql = "SELECT COUNT(*) as error_count FROM article_errors WHERE team_error_made_by = ? AND (LOWER(internal_external) = 'internal' OR internal_external IS NULL OR internal_external = '') AND DATE(date) BETWEEN ? AND ?";
$stmt_internal_error = $mysqli->prepare($internal_error_sql);

$external_error_sql = "SELECT COUNT(*) as error_count FROM article_errors WHERE team_error_made_by = ? AND LOWER(internal_external) = 'external' AND DATE(date) BETWEEN ? AND ?";
$stmt_external_error = $mysqli->prepare($external_error_sql);

// Fallback query to get the latest target if current week has no target assigned
$target_fallback_sql = "SELECT target_limit FROM weekly_targets WHERE tm_id = ? AND (process_name IS NULL OR process_name = '') AND target_limit > 0 ORDER BY id DESC LIMIT 1";
$stmt_target_fallback = $mysqli->prepare($target_fallback_sql);

// 2. Fetch all team members under this TL with Filters & Ascending Order
$team_data = [];
$employees_grouped = [];
$small_box_rows = [];
if (!empty($user_employee_name)) {
    $tm_sql = "SELECT em.employee_id, em.employee_username, em.employee_name, em.process, em.joining_date 
               FROM employee_master em 
               WHERE (em.reporting_manager = ? OR em.reporting_manager LIKE CONCAT('%', ?, '%')) 
                 AND em.status = 'Active' 
                 AND em.department = 'CE'";
    
    // Apply TM Filter
    if (!empty($filter_tm)) {
        $tm_sql .= " AND em.employee_username = '" . $mysqli->real_escape_string($filter_tm) . "'";
    }
    // Apply Process Filter (Multiple Checkboxes)
    if (!empty($filter_process) && is_array($filter_process)) {
        $process_conditions = [];
        $proc_map_res = $mysqli->query("SELECT process_id, process_name FROM process_master");
        $id_to_name = [];
        $name_to_id = [];
        if ($proc_map_res) {
            while ($pm = $proc_map_res->fetch_assoc()) {
                $id_to_name[(string)$pm['process_id']] = trim($pm['process_name']);
                $name_to_id[strtoupper(trim($pm['process_name']))] = (string)$pm['process_id'];
            }
        }
        foreach ($filter_process as $p_val) {
            $p_val = trim((string)$p_val);
            if ($p_val === '') continue;
            $vals_to_match = [$p_val];
            if (isset($id_to_name[$p_val])) {
                $vals_to_match[] = $id_to_name[$p_val];
            }
            if (isset($name_to_id[strtoupper($p_val)])) {
                $vals_to_match[] = $name_to_id[strtoupper($p_val)];
            }
            $sub_conds = [];
            foreach (array_unique($vals_to_match) as $mv) {
                $esc = $mysqli->real_escape_string($mv);
                $sub_conds[] = "FIND_IN_SET('$esc', REPLACE(REPLACE(em.process, ', ', ','), ' ,', ','))";
            }
            $process_conditions[] = "(" . implode(" OR ", $sub_conds) . ")";
        }
        if (!empty($process_conditions)) {
            $tm_sql .= " AND (" . implode(" OR ", $process_conditions) . ")";
        }
    }
    
    $tm_sql .= " ORDER BY em.employee_username ASC";
    
    $stmt_tm = $mysqli->prepare($tm_sql);
    
    if ($stmt_tm) {
        $stmt_tm->bind_param("ss", $user_employee_name, $user_employee_name);
        $stmt_tm->execute();
        $res_tm = $stmt_tm->get_result();
        
        while($row = $res_tm->fetch_assoc()) {
            $emp_username = $row['employee_username'];
            $emp_name = $row['employee_name'];
            
            // Process Name Conversion
            $process_ids = $row['process'];
            $process_names_array = [];
            if (!empty($process_ids) && $process_ids != '0') {
                $process_sql = "SELECT process_id, process_name FROM process_master WHERE process_id IN ($process_ids) ORDER BY FIELD(process_id, $process_ids)";
                $process_res = $mysqli->query($process_sql);
                if ($process_res) {
                    while($p_row = $process_res->fetch_assoc()) {
                        $process_names_array[] = trim($p_row['process_name']);
                    }
                }
            }
            if (empty($process_names_array)) {
                $process_names_array = ['CE'];
            }

            // If Process Filter checkboxes are active, show only the matching process rows
            if (!empty($filter_process) && is_array($filter_process)) {
                $allowed_filter_names = [];
                foreach ($filter_process as $fp_val) {
                    $fp_val = trim((string)$fp_val);
                    if ($fp_val === '') continue;
                    $allowed_filter_names[] = strtoupper($fp_val);
                    if (isset($id_to_name[$fp_val])) {
                        $allowed_filter_names[] = strtoupper($id_to_name[$fp_val]);
                    }
                }
                $filtered_procs = array_values(array_filter($process_names_array, function($pn) use ($allowed_filter_names) {
                    return in_array(strtoupper($pn), $allowed_filter_names, true);
                }));
                if (!empty($filtered_procs)) {
                    $process_names_array = $filtered_procs;
                }
            }
            
            // Experience Calculation
            $exp_str = '-';
            if (!empty($row['joining_date']) && $row['joining_date'] != '0000-00-00') {
                try {
                    $doj_date = new DateTime($row['joining_date']);
                    $today = new DateTime('today');
                    if ($doj_date > $today) {
                        $exp_str = '0 Y 0 M';
                    } else {
                        $diff = $today->diff($doj_date);
                        $exp_str = $diff->y . ' Y ' . $diff->m . ' M';
                    }
                } catch (Exception $e) {
                    $exp_str = '-';
                }
            }

            // Get Internal & External Errors (shared per TM)
            $internal_errors = 0;
            if ($stmt_internal_error) {
                $stmt_internal_error->bind_param("sss", $emp_name, $w1_from, $w1_to);
                $stmt_internal_error->execute();
                $res_ie = $stmt_internal_error->get_result()->fetch_assoc();
                $internal_errors = (int)($res_ie['error_count'] ?? 0);
            }

            $external_errors = 0;
            if ($stmt_external_error) {
                $stmt_external_error->bind_param("sss", $emp_name, $w1_from, $w1_to);
                $stmt_external_error->execute();
                $res_ee = $stmt_external_error->get_result()->fetch_assoc();
                $external_errors = (int)($res_ee['error_count'] ?? 0);
            }

            $internal_err_points = $internal_errors * 2;
            $external_err_points = $external_errors * 4;
            $total_error_points = $internal_err_points + $external_err_points;

            $proc_count = count($process_names_array);
            $emp_processes = [];
            $emp_first_target = 0;
            $emp_legacy_leave = 0;
            $sum_main_total_points = 0;

            foreach ($process_names_array as $proc_name) {
                // Get Target & Leave for this specific Process
                $target = 0;
                $leave_count = 0;
                if ($stmt_target_proc) {
                    $stmt_target_proc->bind_param("siis", $emp_username, $w1, $filter_year, $proc_name);
                    $stmt_target_proc->execute();
                    $res_tp = $stmt_target_proc->get_result()->fetch_assoc();
                    $target = (float)($res_tp['total_target'] ?? 0);
                    $leave_count = (int)($res_tp['total_leave'] ?? 0);
                }
                if ($target == 0 && $stmt_target_proc_fallback) {
                    $stmt_target_proc_fallback->bind_param("ss", $emp_username, $proc_name);
                    $stmt_target_proc_fallback->execute();
                    $res_tpf = $stmt_target_proc_fallback->get_result()->fetch_assoc();
                    $target = (float)($res_tpf['target_limit'] ?? 0);
                }
                // Legacy fallback (rows without process_name) for CE or single-process TM
                if ($target == 0 && ($proc_name === 'CE' || $proc_count === 1) && $stmt_target) {
                    $stmt_target->bind_param("sii", $emp_username, $w1, $filter_year);
                    $stmt_target->execute();
                    $res_target = $stmt_target->get_result()->fetch_assoc();
                    $target = (float)($res_target['total_target'] ?? 0);
                    if ($leave_count == 0) {
                        $leave_count = (int)($res_target['total_leave'] ?? 0);
                    }
                    if ($target == 0 && isset($stmt_target_fallback)) {
                        $stmt_target_fallback->bind_param("s", $emp_username);
                        $stmt_target_fallback->execute();
                        $res_fallback = $stmt_target_fallback->get_result()->fetch_assoc();
                        $target = (float)($res_fallback['target_limit'] ?? 0);
                    }
                }
                if ($emp_first_target == 0 && $target > 0) {
                    $emp_first_target = $target;
                }
                if ($emp_legacy_leave == 0 && $leave_count > 0) {
                    $emp_legacy_leave = $leave_count;
                }

                // Get Production for this specific Process (from existing DB tables)
                $production = 0;
                if ($proc_name === 'CE' && $stmt_prod_ce) {
                    $stmt_prod_ce->bind_param("ssss", $emp_username, $emp_username, $w1_from, $w1_to);
                    $stmt_prod_ce->execute();
                    $res_p = $stmt_prod_ce->get_result()->fetch_assoc();
                    $production = (float)($res_p['total_prod'] ?? 0);
                } elseif (($proc_name === 'Reference-CE' || $proc_name === 'CE-REF') && $stmt_prod_ref) {
                    $stmt_prod_ref->bind_param("sss", $emp_username, $w1_from, $w1_to);
                    $stmt_prod_ref->execute();
                    $res_p = $stmt_prod_ref->get_result()->fetch_assoc();
                    $production = (float)($res_p['total_prod'] ?? 0);
                } elseif ($proc_name === 'FQA-CE' && $stmt_prod_fqa) {
                    $stmt_prod_fqa->bind_param("ssss", $emp_username, $emp_username, $w1_from, $w1_to);
                    $stmt_prod_fqa->execute();
                    $res_p = $stmt_prod_fqa->get_result()->fetch_assoc();
                    $production = (float)($res_p['total_prod'] ?? 0);
                } elseif ($stmt_prod) {
                    $types26 = str_repeat("s", 26);
                    $stmt_prod->bind_param($types26, 
                        $emp_username, $emp_username, $w1_from, $w1_to,
                        $emp_username, $w1_from, $w1_to,
                        $emp_username, $emp_username, $w1_from, $w1_to,
                        $emp_username, $emp_username, $emp_username, $w1_from, $w1_to,
                        $emp_username, $emp_username, $emp_username, $w1_from, $w1_to,
                        $emp_username, $emp_username, $emp_username, $w1_from, $w1_to
                    );
                    $stmt_prod->execute();
                    $res_prod = $stmt_prod->get_result()->fetch_assoc();
                    $production = (float)($res_prod['total_prod'] ?? 0);
                }

                // Prod Points = Production / (Target / 100)
                if ($target > 0) {
                    $production_points = round($production / ($target / 100), 2);
                } else {
                    $production_points = round($production, 2);
                }

                // Extra Points (editable multiplier in Main Box, default 1) & Total Points = Prod Points * Extra Points
                $extra_points = isset($saved_extra_points[$emp_username][$proc_name])
                    ? (float)$saved_extra_points[$emp_username][$proc_name]
                    : 1.0;
                $row_total_points = round($production_points * $extra_points, 2);
                $sum_main_total_points += $row_total_points;

                $emp_processes[] = [
                    'process' => $proc_name,
                    'target' => $target,
                    'production' => $production,
                    'prod_points' => $production_points,
                    'extra_points' => $extra_points,
                    'total_points' => $row_total_points
                ];
            }

            // Fallback check for legacy leave_count if not found per process
            if ($emp_legacy_leave == 0 && $stmt_target) {
                $stmt_target->bind_param("sii", $emp_username, $w1, $filter_year);
                $stmt_target->execute();
                $res_tl_chk = $stmt_target->get_result()->fetch_assoc();
                $emp_legacy_leave = (int)($res_tl_chk['total_leave'] ?? 0);
            }

            // 2nd Small Box values (Target read-only from weekly_targets; Daily Points, Days, Leave, Total Points editable)
            $sb_target = $emp_first_target;
            $sb_saved = $saved_small_box[$emp_username] ?? null;
            if ($sb_saved !== null) {
                $sb_daily_points = (float)$sb_saved['daily_points'];
                $sb_days = (float)$sb_saved['working_days'];
                $sb_leave = (int)$sb_saved['leave_count'];
                $sb_total_points = (float)$sb_saved['total_points'];
            } else {
                $sb_daily_points = ($sb_target > 0) ? 100.0 : 0.0;
                $sb_days = (float)$default_working_days;
                $sb_leave = $emp_legacy_leave;
                $sb_total_points = round($sb_daily_points * $sb_days, 2);
            }

            // Main Box Summary Metrics using Main Total Points & 2nd Box Total Points & 2-type Error Points
            $prod_pct = ($sb_total_points > 0) ? round(($sum_main_total_points / $sb_total_points) * 100, 2) : 0;

            $accuracy = 0;
            if ($sum_main_total_points > 0) {
                $accuracy = round((($sum_main_total_points - $total_error_points) / $sum_main_total_points) * 100, 2);
                if ($accuracy < 0) $accuracy = 0;
                if ($accuracy > 100) $accuracy = 100;
            }

            $net_prod_pct = ($sb_total_points > 0) ? round($prod_pct - $total_error_points, 2) : 0;
            if ($net_prod_pct < 0) $net_prod_pct = 0;

            $employees_grouped[] = [
                'id' => $emp_username,
                'name' => $emp_name,
                'exp' => $exp_str,
                'internal_errors' => $internal_errors,
                'internal_err_points' => $internal_err_points,
                'external_errors' => $external_errors,
                'external_err_points' => $external_err_points,
                'err_points' => $total_error_points,
                'sum_main_total_points' => round($sum_main_total_points, 2),
                'small_box_total_points' => $sb_total_points,
                'prod_pct' => $prod_pct,
                'accuracy' => $accuracy,
                'net_prod_pct' => $net_prod_pct,
                'leave' => $sb_leave,
                'processes' => $emp_processes
            ];

            $small_box_rows[] = [
                'id' => $emp_username,
                'name' => $emp_name,
                'target' => $sb_target,
                'daily_points' => $sb_daily_points,
                'days' => $sb_days,
                'leave' => $sb_leave,
                'total_points' => $sb_total_points
            ];

            // Chart & reasons lookup compatibility
            $team_data[] = [
                'id' => $emp_username,
                'name' => $emp_name,
                'err_points' => $total_error_points,
                'small_box_total_points' => $sb_total_points,
                'prod_pct' => $prod_pct,
                'accuracy' => $accuracy,
                'net_prod_pct' => $net_prod_pct
            ];
        }
        $stmt_tm->close();
    }
}
if($stmt_target) $stmt_target->close();
if($stmt_target_proc) $stmt_target_proc->close();
if($stmt_target_proc_fallback) $stmt_target_proc_fallback->close();
if($stmt_prod) $stmt_prod->close();
if($stmt_prod_ce) $stmt_prod_ce->close();
if($stmt_prod_ref) $stmt_prod_ref->close();
if($stmt_prod_fqa) $stmt_prod_fqa->close();
if($stmt_internal_error) $stmt_internal_error->close();
if($stmt_external_error) $stmt_external_error->close();

// Fetch weekly reasons for team members
$weekly_reasons = [];
if (!empty($team_data)) {
    $emp_ids_clean = [];
    foreach ($team_data as $t_emp) {
        $emp_ids_clean[] = "'" . $mysqli->real_escape_string($t_emp['id']) . "'";
    }
    $in_ids = implode(',', $emp_ids_clean);
    $weeks_list = implode(',', [(int)$w1, (int)$w2, (int)$w3, (int)$w4]);
    $curr_y = (int)date('Y');
    $f_y = (int)$filter_year;
    $res_q = $mysqli->query("SELECT tm_id, week_number, reason FROM weekly_targets WHERE tm_id IN ($in_ids) AND week_number IN ($weeks_list) AND (year = $f_y OR year = $curr_y) AND reason IS NOT NULL AND TRIM(reason) != '' ORDER BY id ASC");
    if ($res_q) {
        while ($r_row = $res_q->fetch_assoc()) {
            $weekly_reasons[$r_row['tm_id']][$r_row['week_number']] = $r_row['reason'];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CE Meeting Report</title>
    <!-- Include Bootstrap -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet" />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <!-- Include Chart.js and DataLabels Plugin -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chartjs-plugin-datalabels@2.0.0"></script>
    
    <style>
        /* Ash Page Header Banner (Matching Navbar Color) */
        .page-title-container {
            background: var(--ash, #6c757d) !important;
            color: white !important;
            padding: 8px 18px !important;
            border-radius: 8px !important;
            margin-top: 6px !important;
            margin-bottom: 12px !important;
            display: flex !important;
            align-items: center !important;
            justify-content: space-between !important;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.08) !important;
            flex-wrap: nowrap !important;
            gap: 12px !important;
        }

        .page-title-container h1,
        .page-title-container h2,
        .page-title-container h3,
        .page-title-container h4,
        .page-title-container h5,
        .page-title-container h6 {
            margin: 0 !important;
            font-size: 1.15rem !important;
            font-weight: 600 !important;
            color: white !important;
            display: flex !important;
            align-items: center !important;
            gap: 8px !important;
            line-height: 1.2 !important;
        }

        .page-title-container p {
            color: rgba(255, 255, 255, 0.85) !important;
            margin: 2px 0 0 0 !important;
            font-size: 0.8rem !important;
            line-height: 1.2 !important;
        }

        .page-title-container i {
            color: white !important;
        }

        /* Header Action Button & Hover State (No pure white washout) */
        .page-title-container .btn-outline-light,
        .page-title-container .btn-outline-secondary {
            background-color: transparent !important;
            border-color: rgba(255, 255, 255, 0.85) !important;
            color: #ffffff !important;
            transition: all 0.2s ease-in-out !important;
        }

        .page-title-container .btn-outline-light *,
        .page-title-container .btn-outline-secondary * {
            color: #ffffff !important;
        }

        .page-title-container .btn-outline-light:hover,
        .page-title-container .btn-outline-light:focus,
        .page-title-container .btn-outline-light:active,
        .page-title-container .btn-outline-secondary:hover,
        .page-title-container .btn-outline-secondary:focus,
        .page-title-container .btn-outline-secondary:active {
            background-color: rgba(255, 255, 255, 0.2) !important;
            border-color: #ffffff !important;
            color: #ffffff !important;
        }

        .page-title-container .btn-outline-light:hover *,
        .page-title-container .btn-outline-light:focus *,
        .page-title-container .btn-outline-light:active *,
        .page-title-container .btn-outline-secondary:hover *,
        .page-title-container .btn-outline-secondary:focus *,
        .page-title-container .btn-outline-secondary:active * {
            color: #ffffff !important;
        }

        * { font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif; }
        body { background-color: #f8fafc; }
        
        .table-container {
            background: white;
            border-radius: 12px;
            border: 1px solid #e2e8f0;
            overflow: hidden;
            box-shadow: 0 2px 4px rgba(0,0,0,0.02);
            margin-bottom: 2rem;
        }
        
        .table { 
            margin-bottom: 0; 
            border-collapse: separate !important;
            border-spacing: 0 !important;
        }
        .table th,
        .table thead th {
            background-color: #5e6b77 !important; 
            color: #ffffff !important;
            font-weight: 600;
            font-size: 12.5px;
            text-transform: uppercase;
            letter-spacing: 0.025em;
            padding: 8px 10px;
            border-top: 1px solid #dee2e6 !important;
            border-bottom: 1px solid #dee2e6 !important;
            border-right: 1px solid #dee2e6 !important;
            border-left: none !important;
            white-space: nowrap;
            text-align: center;
            vertical-align: middle;
            box-shadow: none !important;
        }
        .table th:first-child,
        .table thead th:first-child {
            border-left: 1px solid #dee2e6 !important;
        }
        .table td,
        .table tbody td {
            padding: 6px 10px;
            font-size: 12.5px;
            color: #334155;
            vertical-align: middle;
            border-top: none !important;
            border-bottom: 1px solid #dee2e6 !important;
            border-right: 1px solid #dee2e6 !important;
            border-left: none !important;
            text-align: center;
        }
        .table td:first-child,
        .table tbody td:first-child {
            border-left: 1px solid #dee2e6 !important;
        }
        .sticky-assign-col-last {
            border-right: 1px solid #dee2e6 !important;
        }
        .table> :not(caption)>*>*,
        .table-striped>tbody>tr:nth-of-type(odd)>*,
        .table-striped>tbody>tr:nth-of-type(even)>* {
            --bs-table-accent-bg: transparent !important;
            box-shadow: none !important;
        }

        /* Clean Original Grey Zebra Striping per employee group */
        #ceMainTable tbody tr.emp-row-odd td,
        #smallBoxTable tbody tr.emp-row-odd td {
            background-color: #ffffff !important;
        }
        #ceMainTable tbody tr.emp-row-even td,
        #smallBoxTable tbody tr.emp-row-even td {
            background-color: #f2f4f6 !important;
        }
        #ceMainTable tbody tr:hover td,
        #smallBoxTable tbody tr:hover td {
            background-color: #c4cbd3 !important;
            transition: background-color 0.1s ease;
        }
        #ceMainTable tbody tr.emp-block-end td,
        #ceMainTable tbody td.emp-span-cell {
            border-bottom: 1px solid #dee2e6 !important;
        }
        .ce-report-banner {
            background-color: #475569;
            color: #ffffff;
            padding: 8px 14px;
            font-size: 1rem;
            font-weight: 700;
            text-transform: uppercase;
            text-align: center;
            border-bottom: 1px solid #dee2e6;
        }
        .inline-edit-input {
            width: 72px;
            text-align: center;
            border: 1px solid #cbd5e1;
            border-radius: 4px;
            padding: 3px 6px;
            font-size: 12.5px;
            font-weight: 600;
            color: #334155;
            background-color: #ffffff;
            transition: border-color 0.15s, box-shadow 0.15s, background-color 0.15s;
        }
        .inline-edit-input:focus {
            outline: none;
            border-color: #64748b;
            box-shadow: 0 0 0 2px rgba(100, 116, 139, 0.2);
            background-color: #ffffff;
            color: #0f172a;
        }
        .inline-edit-input.saved-flash {
            border-color: #64748b !important;
            background-color: #e2e8f0 !important;
            color: #0f172a !important;
        }
        .small-box-wrapper {
            max-width: 920px;
        }
        .text-start { text-align: left !important; }
        
        .text-danger-fw { color: #dc2626; font-weight: 600; }
        .text-primary-fw { color: #2563eb; font-weight: 600; }

        .btn-edit {
            font-size: 0.75rem;
            padding: 0.3rem 0.6rem;
            color: #475569;
            background-color: #f1f5f9;
            border: 1px solid #cbd5e1;
            border-radius: 4px;
            text-decoration: none;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            white-space: nowrap;
        }
        .btn-edit:hover {
            background-color: #e2e8f0;
            color: #1e293b;
        }
        .reason-cell-btn {
            font-size: 0.75rem;
            padding: 0.25rem 0.5rem;
            color: #1e40af;
            background-color: #eff6ff;
            border: 1px solid #bfdbfe;
            border-radius: 4px;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: space-between;
            gap: 6px;
            max-width: 140px;
            text-align: left;
            cursor: pointer;
            transition: all 0.2s;
        }
        .reason-cell-btn:hover {
            background-color: #dbeafe;
            border-color: #93c5fd;
            color: #1d4ed8;
        }
        .reason-cell-btn .reason-text {
            display: inline-block;
            max-width: 105px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            vertical-align: middle;
            font-weight: 500;
        }
        
        .chart-card {
            background: white;
            border-radius: 12px;
            border: 1px solid #e2e8f0;
            overflow: hidden;
            box-shadow: 0 2px 4px rgba(0,0,0,0.02);
            margin-bottom: 2rem;
            padding: 0 !important;
        }
        .chart-header {
            background-color: var(--ash, #5e6b77) !important;
            color: #ffffff !important;
            padding: 10px 16px !important;
            display: flex !important;
            align-items: center !important;
            gap: 8px !important;
            border-top-left-radius: 11px;
            border-top-right-radius: 11px;
        }
        .chart-header h5,
        .chart-header h6,
        .chart-header i {
            color: #ffffff !important;
            margin: 0 !important;
            font-weight: 700 !important;
            font-size: 1rem !important;
            display: flex !important;
            align-items: center !important;
            gap: 8px !important;
        }
        .chart-body {
            padding: 1.5rem;
        }
        .section-title {
            font-weight: 700;
            color: #1e293b;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        #prodTabs.nav-pills {
            background: #f1f5f9;
            padding: 3px;
            border-radius: 8px;
            gap: 4px;
            display: inline-flex;
        }
        #prodTabs .nav-link {
            border-radius: 6px;
            font-size: 0.78rem;
            font-weight: 600;
            color: #475569;
            padding: 5px 12px !important;
        }
        #prodTabs .nav-link.active {
            background: #2563eb;
            color: #ffffff;
            box-shadow: 0 1px 3px rgba(37, 99, 235, 0.3);
        }
        .meeting-kpi-card {
            border-radius: 12px;
            padding: 14px 16px;
            display: flex;
            align-items: center;
            gap: 14px;
            border: 1px solid rgba(15, 23, 42, 0.06);
            box-shadow: 0 2px 6px rgba(15, 23, 42, 0.04);
        }
        .meeting-kpi-card.kpi-blue    { background: linear-gradient(135deg, #eef2ff 0%, #e0e7ff 100%); }
        .meeting-kpi-card.kpi-emerald { background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%); }
        .meeting-kpi-card.kpi-cyan    { background: linear-gradient(135deg, #ecfeff 0%, #cffafe 100%); }
        .meeting-kpi-card.kpi-amber   { background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%); }
        .meeting-kpi-icon {
            width: 44px; height: 44px; border-radius: 10px;
            display: flex; align-items: center; justify-content: center;
            font-size: 1.15rem; color: #fff; flex-shrink: 0;
        }
        .kpi-blue .meeting-kpi-icon    { background: #2563eb; }
        .kpi-emerald .meeting-kpi-icon { background: #059669; }
        .kpi-cyan .meeting-kpi-icon    { background: #0891b2; }
        .kpi-amber .meeting-kpi-icon   { background: #d97706; }
        .meeting-kpi-label { font-size: 0.72rem; font-weight: 700; text-transform: uppercase; color: #475569; letter-spacing: 0.03em; }
        .meeting-kpi-value { font-size: 1.45rem; font-weight: 800; color: #0f172a; line-height: 1.15; }
        .meeting-kpi-sub   { font-size: 0.72rem; color: #64748b; }
    </style>
</head>
<body>

<div class="container-fluid px-4">
    <div class="page-title-container">
        <div>
            <h4 class="text-white">
                <i class="fas fa-handshake me-2"></i>
                CE Meeting
            </h4>
            <p>Weekly Production & Accuracy Report</p>
        </div>
        <div>
            <a href="jobmgmt_ce.php" class="btn btn-outline-light btn-sm" style="font-size: 0.8rem; padding: 4px 12px;">
                <i class="fas fa-arrow-left me-1"></i> Back to Reports
            </a>
        </div>
    </div>

<?php
        // Fetch values for Dropdowns (Only CE Department Members)
        $tm_filter_qry = $mysqli->query("SELECT em.employee_username, em.employee_name 
                                         FROM employee_master em 
                                         WHERE (em.reporting_manager LIKE '%Bragadeeshwaran%' OR em.reporting_manager = 'T.G. Bragadeeshwaran') 
                                           AND em.status = 'Active' 
                                           AND em.department = 'CE' 
                                         ORDER BY em.employee_name ASC");
        
        // Exact 17 processes from screenshot (CE & PAG Processes)
        $required_processes = [
            'CE', 'LE', 'Front Matter-CE', 'Content-CE', 'Equation-CE', 'Table-CE', 
            'Image-CE', 'Reference-CE', 'FQA-CE', 'Sub TL', 
            'QC', 'AP', 'TAB/IMG', 'PRE-PAG', 'AP_CRX', 'CE-REF', 'PAG'
        ];
        
        $proc_db_res = $mysqli->query("SELECT process_id, process_name FROM process_master");
        $process_db_map = [];
        if ($proc_db_res) {
            while ($p_row = $proc_db_res->fetch_assoc()) {
                $process_db_map[strtoupper(trim($p_row['process_name']))] = $p_row['process_id'];
            }
        }

        // Build list guaranteeing PAG is always included
        $process_filter_list = [];
        foreach ($required_processes as $p_name) {
            $upper = strtoupper($p_name);
            $p_id = $process_db_map[$upper] ?? $p_name;
            $process_filter_list[] = [
                'id' => $p_id,
                'name' => $p_name
            ];
        }
    ?>
    <?php
    $dash_members = count($team_data ?? []);
    $dash_total_pts = 0.0;
    $dash_prod_sum = 0.0;
    $dash_acc_sum = 0.0;
    foreach (($team_data ?? []) as $td_item) {
        $dash_total_pts += (float)($td_item['small_box_total_points'] ?? 0);
        $dash_prod_sum  += (float)($td_item['net_prod_pct'] ?? 0);
        $dash_acc_sum   += (float)($td_item['accuracy'] ?? 0);
    }
    $dash_avg_prod = $dash_members > 0 ? round($dash_prod_sum / $dash_members, 2) : 0;
    $dash_avg_acc  = $dash_members > 0 ? round($dash_acc_sum / $dash_members, 2) : 0;
    ?>
    <!-- Dynamic Meeting Dashboard Cards -->
    <div class="row mb-3 g-3">
        <div class="col-md-3 col-sm-6">
            <div class="meeting-kpi-card kpi-blue">
                <div class="meeting-kpi-icon"><i class="fas fa-users"></i></div>
                <div>
                    <div class="meeting-kpi-label">Team Members</div>
                    <div class="meeting-kpi-value"><?= $dash_members ?></div>
                    <div class="meeting-kpi-sub">Filtered members</div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="meeting-kpi-card kpi-emerald">
                <div class="meeting-kpi-icon"><i class="fas fa-star"></i></div>
                <div>
                    <div class="meeting-kpi-label">Total Points</div>
                    <div class="meeting-kpi-value"><?= number_format($dash_total_pts, 2) ?></div>
                    <div class="meeting-kpi-sub">Week <?= $w1 ?> summary</div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="meeting-kpi-card kpi-cyan">
                <div class="meeting-kpi-icon"><i class="fas fa-chart-line"></i></div>
                <div>
                    <div class="meeting-kpi-label">Avg Net Prod %</div>
                    <div class="meeting-kpi-value"><?= $dash_avg_prod ?>%</div>
                    <div class="meeting-kpi-sub">Net production</div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="meeting-kpi-card kpi-amber">
                <div class="meeting-kpi-icon"><i class="fas fa-check-double"></i></div>
                <div>
                    <div class="meeting-kpi-label">Avg Accuracy %</div>
                    <div class="meeting-kpi-value"><?= $dash_avg_acc ?>%</div>
                    <div class="meeting-kpi-sub">Quality accuracy</div>
                </div>
            </div>
        </div>
    </div>

    <!-- FILTER FORM (Matching XML Meeting Report) -->
    <div class="card mb-3 shadow-sm border-0">
        <div class="card-body py-3">
            <form method="GET" class="row g-3 align-items-end">
                <?php
                $active_tab = $_GET['active_tab'] ?? '#weeklyReportPane';
                if (!in_array($active_tab, ['#weeklyReportPane', '#pointsTargetPane', '#chartPane'], true)) {
                    $active_tab = '#weeklyReportPane';
                }
                ?>
                <input type="hidden" name="active_tab" id="activeTabInput" value="<?= h($active_tab) ?>">
                <div class="col-md-2">
                    <label class="form-label small fw-bold mb-1">Start Date</label>
                    <input type="date" name="start_date" class="form-control form-control-sm" value="<?= h($w1_from) ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold mb-1">End Date</label>
                    <input type="date" name="end_date" class="form-control form-control-sm" value="<?= h($w1_to) ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold mb-1">Select Week</label>
                    <select id="week_selector" class="form-select form-select-sm">
                        <option value="">Custom Date</option>
                        <?php
                        $fiscal_weeks = getFiscalWeeks($filter_year);
                        foreach ($fiscal_weeks as $fw) {
                            $w = $fw['week'];
                            $w_start = $fw['start'];
                            $w_end = $fw['end'];
                            $w_start_dmy = date('d-m-Y', strtotime($w_start));
                            $val = "{$w_start}|{$w_end}";
                            $selected = ($val === "$w1_from|$w1_to" || ((int)$filter_week === $w && empty($start_date_param))) ? 'selected' : '';
                            echo "<option value='{$val}' {$selected} data-week='{$w}' data-year='{$filter_year}'>Week {$w} ({$w_start_dmy})</option>";
                        }
                        ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold mb-1">Select Month</label>
                    <select id="month_selector" class="form-select form-select-sm">
                        <option value="">Select Month</option>
                        <?php
                        $fy_base = $filter_year;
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
                            $selected = ($val === "$w1_from|$w1_to") ? 'selected' : '';
                            echo "<option value='{$val}' {$selected}>{$fym['name']} {$y_str}</option>";
                        }
                        ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold mb-1">Select Year</label>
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
                            $selected = ($val === "$w1_from|$w1_to") ? 'selected' : '';
                            echo "<option value='{$val}' {$selected}>{$fy} - {$fy_next} (April - March)</option>";
                        }
                        ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold mb-1">Team Member</label>
                    <select name="filter_tm" class="form-select form-select-sm">
                        <option value="">All Team Members</option>
                        <?php if($tm_filter_qry) while($t = $tm_filter_qry->fetch_assoc()): ?>
                            <option value="<?= h($t['employee_username']) ?>" <?= $filter_tm == $t['employee_username'] ? 'selected' : '' ?>><?= h($t['employee_name']) ?> (<?= h($t['employee_username']) ?>)</option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <?php
                    $selected_process_names = [];
                    if (!empty($filter_process) && is_array($filter_process)) {
                        foreach ($process_filter_list as $p) {
                            if (in_array((string)$p['id'], $filter_process) || in_array($p['name'], $filter_process)) {
                                $selected_process_names[] = $p['name'];
                            }
                        }
                    }
                    $process_btn_label = !empty($selected_process_names) ? implode(', ', $selected_process_names) : 'Select Processes';
                ?>
                <div class="col-md-2">
                    <label class="form-label small fw-bold mb-1">Process</label>
                    <div style="position: relative;">
                        <button class="btn w-100 bg-white shadow-none" type="button" id="processBtn" onclick="toggleProcessMenu(event)" title="<?= h($process_btn_label) ?>" style="border: 1px solid #dee2e6; font-size: 0.875rem; padding: 0.25rem 0.5rem; text-align: left; display: flex; justify-content: space-between; align-items: center; gap: 6px;">
                            <span id="processBtnText" class="text-truncate"><?= h($process_btn_label) ?></span> <i class="fas fa-chevron-down flex-shrink-0" style="font-size:0.7rem; color:#6c757d;"></i>
                        </button>
                        
                        <div id="processMenu" class="shadow-sm border bg-white" style="display: none; position: absolute; top: 100%; left: 0; right: 0; z-index: 1050; max-height: 250px; overflow-y: auto; padding: 10px; border-radius: 4px; margin-top: 2px;">
                            <?php foreach($process_filter_list as $p): 
                                $safe_proc_id = preg_replace('/[^a-zA-Z0-9_-]/', '_', (string)$p['id']);
                            ?>
                                <div class="form-check mb-1">
                                    <input class="form-check-input process-filter-cb" type="checkbox" name="filter_process[]" value="<?= h($p['id']) ?>" id="proc_<?= h($safe_proc_id) ?>" onchange="updateProcessBtnText()" <?= (is_array($filter_process) && (in_array((string)$p['id'], $filter_process) || in_array($p['name'], $filter_process))) ? 'checked' : '' ?>>
                                    <label class="form-check-label w-100" for="proc_<?= h($safe_proc_id) ?>" style="cursor: pointer; font-size: 0.85rem;">
                                        <?= h($p['name']) ?>
                                    </label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <input type="hidden" name="filter_week" id="hidden_week" value="<?= h($filter_week) ?>">
                <input type="hidden" name="filter_year" id="hidden_year" value="<?= h($filter_year) ?>">

                <div class="col-12 mt-3">
                    <button type="submit" class="btn btn-primary btn-sm me-2"><i class="fas fa-filter me-1"></i> Apply Filters</button>
                    <a href="ce_meeting.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-undo me-1"></i> Reset</a>
                </div>
            </form>
        </div>
    </div>

    <script>
        function updateProcessBtnText() {
            var checkboxes = document.querySelectorAll('#processMenu input.process-filter-cb:checked');
            var names = [];
            checkboxes.forEach(function(cb) {
                var lbl = document.querySelector('label[for="' + cb.id + '"]');
                if (lbl) names.push(lbl.textContent.trim());
            });
            var text = names.length > 0 ? names.join(', ') : 'Select Processes';
            var span = document.getElementById('processBtnText');
            var btn = document.getElementById('processBtn');
            if (span) span.textContent = text;
            if (btn) btn.title = text;
        }
        function toggleProcessMenu(e) {
            e.preventDefault();
            var menu = document.getElementById('processMenu');
            if(menu.style.display === 'none' || menu.style.display === '') {
                menu.style.display = 'block';
            } else {
                menu.style.display = 'none';
            }
        }
        document.addEventListener('click', function(e) {
            var menu = document.getElementById('processMenu');
            var btn = document.getElementById('processBtn');
            if (menu && btn && !menu.contains(e.target) && !btn.contains(e.target)) {
                menu.style.display = 'none';
            }
        });

        // Auto-fill Start and End dates when a Week/Month/Year is selected
        document.addEventListener('DOMContentLoaded', function() {
            var weekSel = document.getElementById('week_selector');
            var monthSel = document.getElementById('month_selector');
            var yearSel = document.getElementById('year_selector');
            var startDateInput = document.querySelector('input[name="start_date"]');
            var endDateInput = document.querySelector('input[name="end_date"]');
            var hiddenWeek = document.getElementById('hidden_week');
            var hiddenYear = document.getElementById('hidden_year');

            if (weekSel) {
                weekSel.addEventListener('change', function() {
                    var val = this.value;
                    if (val) {
                        var dates = val.split('|');
                        if (startDateInput) startDateInput.value = dates[0];
                        if (endDateInput) endDateInput.value = dates[1];
                        if (monthSel) monthSel.value = '';
                        if (yearSel) yearSel.value = '';
                        var opt = this.options[this.selectedIndex];
                        if (hiddenWeek && opt.dataset.week) hiddenWeek.value = opt.dataset.week;
                        if (hiddenYear && opt.dataset.year) hiddenYear.value = opt.dataset.year;
                    }
                });
            }

            if (monthSel) {
                monthSel.addEventListener('change', function() {
                    var val = this.value;
                    if (val) {
                        var dates = val.split('|');
                        if (startDateInput) startDateInput.value = dates[0];
                        if (endDateInput) endDateInput.value = dates[1];
                        if (weekSel) weekSel.value = '';
                        if (yearSel) yearSel.value = '';
                        if (hiddenWeek) hiddenWeek.value = '';
                    }
                });
            }

            if (yearSel) {
                yearSel.addEventListener('change', function() {
                    var val = this.value;
                    if (val) {
                        var dates = val.split('|');
                        if (startDateInput) startDateInput.value = dates[0];
                        if (endDateInput) endDateInput.value = dates[1];
                        if (weekSel) weekSel.value = '';
                        if (monthSel) monthSel.value = '';
                        if (hiddenWeek) hiddenWeek.value = '';
                    }
                });
            }
        });
    </script>
    
    <!-- View Switcher Tabs -->
    <div class="mb-3">
        <ul class="nav nav-pills nav-pills-sm" id="prodTabs" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link <?= $active_tab === '#weeklyReportPane' ? 'active' : '' ?> py-1 px-3" data-bs-toggle="tab" data-bs-target="#weeklyReportPane" type="button" role="tab">
                    Weekly Report Data
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link <?= $active_tab === '#pointsTargetPane' ? 'active' : '' ?> py-1 px-3" data-bs-toggle="tab" data-bs-target="#pointsTargetPane" type="button" role="tab">
                    Points Target Summary (Week <?= $w1 ?>)
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link <?= $active_tab === '#chartPane' ? 'active' : '' ?> py-1 px-3" id="chartTabBtn" data-bs-toggle="tab" data-bs-target="#chartPane" type="button" role="tab">
                    Production vs Accuracy Chart
                </button>
            </li>
        </ul>
    </div>

    <div class="tab-content">
        <div class="tab-pane fade <?= $active_tab === '#weeklyReportPane' ? 'show active' : '' ?>" id="weeklyReportPane" role="tabpanel">
    <!-- REPORT TABLE -->
    <h5 class="section-title"><i class="fas fa-table text-primary"></i> Weekly Report Data</h5>
    <div class="table-container">
        <div class="ce-report-banner">
            WEEKLY REPORT (<?= date('d-m-Y', strtotime($w1_from)) ?> to <?= date('d-m-Y', strtotime($w1_to)) ?>)
        </div>
        <div class="table-responsive">
            <table class="table table-hover table-bordered align-middle" id="ceMainTable">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Name</th>
                        <th>Exp</th>
                        <th>Process</th>
                        <th>Target</th>
                        <th>Production</th>
                        <th>Points</th>
                        <th>Extra Points</th>
                        <th>Total Points</th>
                        <th>Internal Error</th>
                        <th>Error Points</th>
                        <th>External Error</th>
                        <th>Error Points</th>
                        <th>Production %</th>
                        <th>Accuracy %</th>
                        <th>NET Prod %</th>
                        <th>Leave</th>
                        <th>Week <?= $w1 ?></th>
                        <th>Week <?= $w2 ?></th>
                        <th>Week <?= $w3 ?></th>
                        <th>Week <?= $w4 ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($employees_grouped)): ?>
                        <?php foreach ($employees_grouped as $emp_idx => $emp): 
                            $row_cls = ($emp_idx % 2 === 0) ? 'emp-row-odd' : 'emp-row-even';
                            $proc_rows = $emp['processes'];
                            $row_span = count($proc_rows);
                            $emp_id_safe = h($emp['id']);
                        ?>
                            <?php foreach ($proc_rows as $p_idx => $proc):
                                $end_cls = ($p_idx === $row_span - 1) ? ' emp-block-end' : '';
                            ?>
                                <tr class="<?= $row_cls . $end_cls ?>" data-emp-row="<?= $emp_id_safe ?>">
                                    <?php if ($p_idx === 0): ?>
                                        <td rowspan="<?= $row_span ?>" class="emp-span-cell fw-500"><?= $emp_id_safe ?></td>
                                        <td rowspan="<?= $row_span ?>" class="emp-span-cell text-start fw-500" style="white-space: nowrap;"><?= h($emp['name']) ?></td>
                                        <td rowspan="<?= $row_span ?>" class="emp-span-cell" style="white-space: nowrap;"><?= h($emp['exp']) ?></td>
                                    <?php endif; ?>

                                    <td><span class="badge bg-light text-dark border"><?= h($proc['process']) ?></span></td>
                                    <td class="text-danger-fw"><?= h($proc['target']) ?></td>
                                    <td><?= h($proc['production']) ?></td>
                                    <td class="fw-bold text-success"><?= number_format((float)$proc['prod_points'], 2, '.', '') ?></td>
                                    <td>
                                        <input type="number" step="0.01" min="0"
                                               class="inline-edit-input main-extra-points-input"
                                               data-emp-id="<?= $emp_id_safe ?>"
                                               data-process="<?= h($proc['process']) ?>"
                                               data-prod-points="<?= (float)$proc['prod_points'] ?>"
                                               value="<?= h($proc['extra_points']) ?>"
                                               onchange="onExtraPointsChange(this)"
                                               oninput="onExtraPointsInput(this)">
                                    </td>
                                    <td class="fw-bold text-dark main-row-total-points"
                                        data-emp-id="<?= $emp_id_safe ?>"
                                        data-process="<?= h($proc['process']) ?>">
                                        <?= number_format((float)$proc['total_points'], 2, '.', '') ?>
                                    </td>

                                    <?php if ($p_idx === 0): ?>
                                        <td rowspan="<?= $row_span ?>" class="emp-span-cell fw-bold" style="<?= $emp['internal_errors'] > 0 ? 'background-color: #ffc000 !important; color: #000000 !important;' : '' ?>"><?= (int)$emp['internal_errors'] ?></td>
                                        <td rowspan="<?= $row_span ?>" class="emp-span-cell fw-bold text-danger"><?= (int)$emp['internal_err_points'] ?></td>
                                        <td rowspan="<?= $row_span ?>" class="emp-span-cell fw-bold" style="<?= $emp['external_errors'] > 0 ? 'background-color: #ff0000 !important; color: #ffffff !important;' : '' ?>"><?= (int)$emp['external_errors'] ?></td>
                                        <td rowspan="<?= $row_span ?>" class="emp-span-cell fw-bold text-danger"><?= (int)$emp['external_err_points'] ?></td>
                                        <td rowspan="<?= $row_span ?>" class="emp-span-cell text-primary-fw" id="main_prod_pct_<?= $emp_id_safe ?>"><?= number_format((float)$emp['prod_pct'], 2, '.', '') ?>%</td>
                                        <td rowspan="<?= $row_span ?>" class="emp-span-cell text-primary-fw" id="main_accuracy_<?= $emp_id_safe ?>"><?= number_format((float)$emp['accuracy'], 2, '.', '') ?>%</td>
                                        <td rowspan="<?= $row_span ?>" class="emp-span-cell text-primary-fw fw-bold" id="main_net_prod_<?= $emp_id_safe ?>"><?= number_format((float)$emp['net_prod_pct'], 2, '.', '') ?>%</td>
                                        <td rowspan="<?= $row_span ?>" class="emp-span-cell">
                                            <span id="main_leave_<?= $emp_id_safe ?>"
                                                  class="fw-bold <?= ((int)$emp['leave'] > 0) ? 'text-danger' : 'text-primary' ?>">
                                                <?= (int)$emp['leave'] ?>
                                            </span>
                                        </td>
                                        <?php foreach ([$w1, $w2, $w3, $w4] as $wn): 
                                            $r_txt = trim($weekly_reasons[$emp['id']][$wn] ?? '');
                                        ?>
                                            <td rowspan="<?= $row_span ?>" class="emp-span-cell">
                                                <?php if ($r_txt !== ''): ?>
                                                    <a href="javascript:void(0);" 
                                                       class="reason-cell-btn" 
                                                       data-emp-id="<?= $emp_id_safe ?>" 
                                                       data-emp-name="<?= h($emp['name']) ?>" 
                                                       data-week-num="<?= $wn ?>" 
                                                       data-reason="<?= h($r_txt) ?>" 
                                                       onclick="openEditModalFromEl(this)" 
                                                       title="<?= h($r_txt) ?> (Click to edit)">
                                                        <span class="reason-text"><?= h($r_txt) ?></span>
                                                        <i class="fas fa-edit text-primary"></i>
                                                    </a>
                                                <?php else: ?>
                                                    <a href="javascript:void(0);" 
                                                       class="btn-edit" 
                                                       data-emp-id="<?= $emp_id_safe ?>" 
                                                       data-emp-name="<?= h($emp['name']) ?>" 
                                                       data-week-num="<?= $wn ?>" 
                                                       data-reason="" 
                                                       onclick="openEditModalFromEl(this)">
                                                        <i class="fas fa-edit"></i> Edit
                                                    </a>
                                                <?php endif; ?>
                                            </td>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="21" class="text-center py-4">No team members found under your profile.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
        </div>

        <div class="tab-pane fade <?= $active_tab === '#pointsTargetPane' ? 'show active' : '' ?>" id="pointsTargetPane" role="tabpanel">
    <!-- 2ND SMALL BOX: TARGET, DAILY POINTS, DAYS, LEAVE, TOTAL POINTS -->
    <h5 class="section-title"><i class="fas fa-calculator" style="color:#5e6b77;"></i> Points Target Summary (Week <?= $w1 ?>)</h5>
    <div class="table-container small-box-wrapper">
        <div class="table-responsive">
            <table class="table table-hover table-bordered align-middle" id="smallBoxTable">
                <thead>
                    <tr>
                        <th colspan="2" style="background-color: #475569 !important;">Week <?= $w1 ?></th>
                        <th colspan="3" style="background-color: #475569 !important;"><?= date('d-M-y', strtotime($w1_from)) ?></th>
                        <th colspan="2" style="background-color: #475569 !important;"><?= date('d-M-y', strtotime($w1_to)) ?></th>
                    </tr>
                    <tr>
                        <th>ID</th>
                        <th>Members</th>
                        <th>Target</th>
                        <th>Daily Points</th>
                        <th>Days</th>
                        <th>Leave</th>
                        <th>Total Points</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($small_box_rows)): ?>
                        <?php foreach ($small_box_rows as $sb_idx => $sb):
                            $sb_cls = ($sb_idx % 2 === 0) ? 'emp-row-odd' : 'emp-row-even';
                            $sb_id = h($sb['id']);
                        ?>
                            <tr class="<?= $sb_cls ?>" data-sb-emp="<?= $sb_id ?>">
                                <td class="fw-500"><?= $sb_id ?></td>
                                <td class="text-start fw-500"><?= h($sb['name']) ?></td>
                                <td class="text-danger-fw" id="sb_target_<?= $sb_id ?>"><?= h($sb['target']) ?></td>
                                <td>
                                    <input type="number" step="0.01" min="0"
                                           class="inline-edit-input sb-input sb-daily"
                                           id="sb_daily_<?= $sb_id ?>"
                                           data-emp-id="<?= $sb_id ?>"
                                           value="<?= h($sb['daily_points']) ?>"
                                           oninput="onSmallBoxFieldInput('<?= $sb_id ?>', 'daily')"
                                           onchange="onSmallBoxFieldChange('<?= $sb_id ?>', 'daily')">
                                </td>
                                <td>
                                    <input type="number" step="0.5" min="0"
                                           class="inline-edit-input sb-input sb-days"
                                           id="sb_days_<?= $sb_id ?>"
                                           data-emp-id="<?= $sb_id ?>"
                                           value="<?= h($sb['days']) ?>"
                                           oninput="onSmallBoxFieldInput('<?= $sb_id ?>', 'days')"
                                           onchange="onSmallBoxFieldChange('<?= $sb_id ?>', 'days')"
                                           style="width: 60px;">
                                </td>
                                <td>
                                    <input type="number" step="1" min="0" max="31"
                                           class="inline-edit-input sb-input sb-leave text-danger"
                                           id="sb_leave_<?= $sb_id ?>"
                                           data-emp-id="<?= $sb_id ?>"
                                           value="<?= (int)$sb['leave'] ?>"
                                           oninput="onSmallBoxFieldInput('<?= $sb_id ?>', 'leave')"
                                           onchange="onSmallBoxFieldChange('<?= $sb_id ?>', 'leave')"
                                           style="width: 58px;">
                                </td>
                                <td>
                                    <input type="number" step="0.01" min="0"
                                           class="inline-edit-input sb-input sb-total fw-bold"
                                           id="sb_total_<?= $sb_id ?>"
                                           data-emp-id="<?= $sb_id ?>"
                                           value="<?= h($sb['total_points']) ?>"
                                           oninput="onSmallBoxFieldInput('<?= $sb_id ?>', 'total')"
                                           onchange="onSmallBoxFieldChange('<?= $sb_id ?>', 'total')"
                                           style="width: 82px;">
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" class="text-center py-3">No team members found.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
        </div>

        <div class="tab-pane fade <?= $active_tab === '#chartPane' ? 'show active' : '' ?>" id="chartPane" role="tabpanel">
    <!-- BAR DIAGRAM -->
    <div class="chart-card">
        <div class="chart-header">
            <h5 class="mb-0 text-white"><i class="fas fa-chart-bar text-white"></i> Production vs Accuracy Chart</h5>
        </div>
        <div class="chart-body">
            <canvas id="productionChart" height="100"></canvas>
        </div>
    </div>
        </div>
    </div>

</div>

<!-- EDIT WEEKLY DATA MODAL -->
<div class="modal fade" id="editWeekModal" tabindex="-1" aria-labelledby="editWeekModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <form id="editWeekForm">
          <div class="modal-header">
            <h5 class="modal-title" id="editWeekModalLabel" style="font-weight: 700; color: #1e293b;">Edit Weekly Data</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body">
            <input type="hidden" id="editEmpId" name="emp_id">
            <input type="hidden" id="editWeekNum" name="week_num">
            
            <div class="mb-3">
                <label class="form-label text-muted small fw-bold">Employee Name</label>
                <input type="text" class="form-control bg-light" id="editEmpName" readonly>
            </div>
            
            <div class="mb-3">
                <label class="form-label text-muted small fw-bold">Reason (Optional)</label>
                <textarea class="form-control" id="editReason" name="reason" rows="2" placeholder="Enter reason for errors / production delay..."></textarea>
            </div>

            <!-- <div class="row">
                <div class="col-md-6 mb-3">
                    <label class="form-label text-muted small fw-bold">Target</label>
                    <input type="number" class="form-control" id="editTarget" name="target" placeholder="Enter target">
                </div>
                <div class="col-md-6 mb-3">
                    <label class="form-label text-muted small fw-bold">Production</label>
                    <input type="number" class="form-control" id="editProduction" name="production" placeholder="Enter production">
                </div>
            </div>
            
            <div class="mb-3">
                <label class="form-label text-muted small fw-bold">Errors</label>
                <input type="number" class="form-control" id="editErrors" name="errors" placeholder="Enter errors count">
            </div> -->
            
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
            <button type="button" class="btn btn-primary" onclick="saveWeeklyData()">Save Changes</button>
          </div>
      </form>
    </div>
  </div>
</div>

<!-- Include Bootstrap JS for Modal to work -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<!-- Scripts for Chart.js & Dynamic Data & Modals -->
<script>
    // --- MODAL JAVASCRIPT LOGIC ---
    function openEditModalFromEl(el) {
        const empId = el.getAttribute('data-emp-id') || '';
        const empName = el.getAttribute('data-emp-name') || '';
        const weekNum = el.getAttribute('data-week-num') || '';
        const reason = el.getAttribute('data-reason') || '';
        openEditModal(empId, empName, weekNum, reason);
    }

    function openEditModal(empId, empName, weekNum, currentReason = '') {
        // Set values in the modal
        document.getElementById('editEmpId').value = empId;
        document.getElementById('editEmpName').value = empName;
        document.getElementById('editWeekNum').value = weekNum;
        document.getElementById('editWeekModalLabel').innerText = "Edit Week " + weekNum + " Data";
        
        // Populate existing reason if available
        document.getElementById('editReason').value = currentReason || '';

        // Show the Bootstrap modal
        var editModal = new bootstrap.Modal(document.getElementById('editWeekModal'));
        editModal.show();
    }

    function saveWeeklyData() {
        let empId = document.getElementById('editEmpId').value;
        let weekNum = document.getElementById('editWeekNum').value;
        let reason = document.getElementById('editReason').value;

        // AJAX call to save data
        let formData = new URLSearchParams();
        formData.append('ajax', 'save_weekly_data');
        formData.append('emp_id', empId);
        formData.append('week_num', weekNum);
        formData.append('reason', reason);
        formData.append('year', '<?= (int)($filter_year ?? date('Y')) ?>');

        fetch('ce_meeting.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: formData.toString()
        })
        .then(async response => {
            const text = await response.text();
            try {
                return JSON.parse(text);
            } catch (err) {
                throw new Error(text.replace(/<[^>]*>/g, ' ').substring(0, 150));
            }
        })
        .then(data => {
            if(data.success) {
                var editModalElement = document.getElementById('editWeekModal');
                var modalInstance = bootstrap.Modal.getInstance(editModalElement);
                if (modalInstance) {
                    modalInstance.hide();
                }
                location.reload(); 
            } else {
                alert("Error saving data: " + (data.error || "Unknown server error"));
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert("Error saving data: " + error.message);
        });
    }

    const PERIOD_FROM = <?= json_encode($w1_from) ?>;
    const PERIOD_TO = <?= json_encode($w1_to) ?>;
    const FILTER_WEEK = <?= (int)$w1 ?>;
    const FILTER_YEAR = <?= (int)$filter_year ?>;

    function flashSaved(el) {
        if (!el) return;
        el.classList.add('saved-flash');
        setTimeout(() => el.classList.remove('saved-flash'), 900);
    }

    function round2(n) {
        return Math.round((n + Number.EPSILON) * 100) / 100;
    }

    // --- LIVE RECALCULATION OF MAIN BOX METRICS & CHART FOR AN EMPLOYEE ---
    function recalculateEmployeeMetrics(empId) {
        const empObj = teamData.find(e => e.id === empId);
        if (!empObj) return;

        // 1. Sum Main Box Total Points across all process rows for this employee
        let sumMainTotalPoints = 0;
        document.querySelectorAll('.main-extra-points-input[data-emp-id="' + CSS.escape(empId) + '"]').forEach(inp => {
            const prodPts = parseFloat(inp.getAttribute('data-prod-points')) || 0;
            const extraPts = parseFloat(inp.value);
            const mult = isNaN(extraPts) ? 0 : extraPts;
            const rowTotal = round2(prodPts * mult);
            sumMainTotalPoints += rowTotal;

            const proc = inp.getAttribute('data-process');
            const totalCell = document.querySelector('.main-row-total-points[data-emp-id="' + CSS.escape(empId) + '"][data-process="' + CSS.escape(proc) + '"]');
            if (totalCell) totalCell.textContent = rowTotal.toFixed(2);
        });
        sumMainTotalPoints = round2(sumMainTotalPoints);

        // 2. Read 2nd Small Box Total Points
        const sbTotalInput = document.getElementById('sb_total_' + empId);
        const sbTotalPoints = sbTotalInput ? (parseFloat(sbTotalInput.value) || 0) : (parseFloat(empObj.small_box_total_points) || 0);

        // 3. Calculate Production %, Accuracy %, NET Prod %
        const errPts = parseFloat(empObj.err_points) || 0;
        const prodPct = (sbTotalPoints > 0) ? round2((sumMainTotalPoints / sbTotalPoints) * 100) : 0;

        let accuracy = 0;
        if (sumMainTotalPoints > 0) {
            accuracy = round2(((sumMainTotalPoints - errPts) / sumMainTotalPoints) * 100);
            if (accuracy < 0) accuracy = 0;
            if (accuracy > 100) accuracy = 100;
        }

        let netProdPct = (sbTotalPoints > 0) ? round2(prodPct - errPts) : 0;
        if (netProdPct < 0) netProdPct = 0;

        // 4. Update Main Box DOM cells
        const prodPctEl = document.getElementById('main_prod_pct_' + empId);
        const accEl = document.getElementById('main_accuracy_' + empId);
        const netEl = document.getElementById('main_net_prod_' + empId);
        if (prodPctEl) prodPctEl.textContent = prodPct.toFixed(2) + '%';
        if (accEl) accEl.textContent = accuracy.toFixed(2) + '%';
        if (netEl) netEl.textContent = netProdPct.toFixed(2) + '%';

        // 5. Update Chart.js
        empObj.prod_pct = prodPct;
        empObj.accuracy = accuracy;
        empObj.net_prod_pct = netProdPct;
        empObj.small_box_total_points = sbTotalPoints;

        if (typeof productionChartInstance !== 'undefined' && productionChartInstance) {
            const idx = teamData.findIndex(e => e.id === empId);
            if (idx !== -1) {
                productionChartInstance.data.datasets[0].data[idx] = netProdPct;
                productionChartInstance.data.datasets[1].data[idx] = accuracy;
                const allVals = [...productionChartInstance.data.datasets[0].data, ...productionChartInstance.data.datasets[1].data];
                const newMax = Math.max(100, ...allVals);
                productionChartInstance.options.scales.y.max = Math.ceil((newMax + 15) / 50) * 50;
                productionChartInstance.update();
            }
        }
    }

    // --- EXTRA POINTS HANDLERS (MAIN BOX) ---
    function onExtraPointsInput(inputEl) {
        const empId = inputEl.getAttribute('data-emp-id');
        recalculateEmployeeMetrics(empId);
    }

    function onExtraPointsChange(inputEl) {
        const empId = inputEl.getAttribute('data-emp-id');
        const processName = inputEl.getAttribute('data-process');
        let val = parseFloat(inputEl.value);
        if (isNaN(val) || val < 0) {
            val = 0;
            inputEl.value = 0;
        }
        recalculateEmployeeMetrics(empId);

        let formData = new URLSearchParams();
        formData.append('ajax', 'save_extra_points');
        formData.append('emp_id', empId);
        formData.append('process_name', processName);
        formData.append('period_from', PERIOD_FROM);
        formData.append('period_to', PERIOD_TO);
        formData.append('extra_points', val);

        fetch('ce_meeting.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: formData.toString()
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                flashSaved(inputEl);
            } else {
                alert('Failed to save Extra Points: ' + (data.error || 'Unknown error'));
            }
        })
        .catch(err => console.error('Extra points save error:', err));
    }

    // --- 2ND SMALL BOX HANDLERS ---
    function syncSmallBoxLeaveToMain(empId, leaveVal) {
        const mainLeaveEl = document.getElementById('main_leave_' + empId);
        if (mainLeaveEl) {
            const intLeave = Math.max(0, parseInt(leaveVal, 10) || 0);
            mainLeaveEl.textContent = intLeave;
            mainLeaveEl.classList.remove('text-danger', 'text-primary');
            mainLeaveEl.classList.add(intLeave > 0 ? 'text-danger' : 'text-primary');
        }
    }

    function onSmallBoxFieldInput(empId, field) {
        const dailyEl = document.getElementById('sb_daily_' + empId);
        const daysEl = document.getElementById('sb_days_' + empId);
        const totalEl = document.getElementById('sb_total_' + empId);
        const leaveEl = document.getElementById('sb_leave_' + empId);

        if (field === 'daily' || field === 'days') {
            const dPts = parseFloat(dailyEl ? dailyEl.value : 0) || 0;
            const days = parseFloat(daysEl ? daysEl.value : 0) || 0;
            if (totalEl) totalEl.value = round2(dPts * days);
        }
        if (field === 'leave' && leaveEl) {
            syncSmallBoxLeaveToMain(empId, leaveEl.value);
        }
        recalculateEmployeeMetrics(empId);
    }

    function onSmallBoxFieldChange(empId, field) {
        onSmallBoxFieldInput(empId, field);

        const targetEl = document.getElementById('sb_target_' + empId);
        const dailyEl = document.getElementById('sb_daily_' + empId);
        const daysEl = document.getElementById('sb_days_' + empId);
        const leaveEl = document.getElementById('sb_leave_' + empId);
        const totalEl = document.getElementById('sb_total_' + empId);

        const targetVal = parseFloat(targetEl ? targetEl.textContent : 0) || 0;
        const dailyVal = parseFloat(dailyEl ? dailyEl.value : 0) || 0;
        const daysVal = parseFloat(daysEl ? daysEl.value : 0) || 0;
        const leaveVal = Math.max(0, parseInt(leaveEl ? leaveEl.value : 0, 10) || 0);
        const totalVal = parseFloat(totalEl ? totalEl.value : 0) || 0;

        syncSmallBoxLeaveToMain(empId, leaveVal);

        let formData = new URLSearchParams();
        formData.append('ajax', 'save_small_box');
        formData.append('emp_id', empId);
        formData.append('period_from', PERIOD_FROM);
        formData.append('period_to', PERIOD_TO);
        formData.append('week_num', FILTER_WEEK);
        formData.append('year', FILTER_YEAR);
        formData.append('target_val', targetVal);
        formData.append('daily_points', dailyVal);
        formData.append('working_days', daysVal);
        formData.append('leave_count', leaveVal);
        formData.append('total_points', totalVal);

        fetch('ce_meeting.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: formData.toString()
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                if (field === 'daily') { flashSaved(dailyEl); flashSaved(totalEl); }
                if (field === 'days') { flashSaved(daysEl); flashSaved(totalEl); }
                if (field === 'leave') flashSaved(leaveEl);
                if (field === 'total') flashSaved(totalEl);
            } else {
                alert('Failed to save small box data: ' + (data.error || 'Unknown error'));
            }
        })
        .catch(err => console.error('Small box save error:', err));
    }

    // --- CHART JAVASCRIPT LOGIC ---
    Chart.register(ChartDataLabels);

    // Get Dynamic PHP Data to JS
    const teamData = <?= json_encode($team_data) ?>;
    
    // Extract data for chart (1 bar group per employee)
    const chartLabels = teamData.map(emp => emp.name.split(' '));
    const netProdValues = teamData.map(emp => parseFloat(emp.net_prod_pct) || 0);
    const accuracyValues = teamData.map(emp => parseFloat(emp.accuracy) || 0);

    const ctx = document.getElementById('productionChart').getContext('2d');

    const maxVal = Math.max(100, ...netProdValues, ...accuracyValues);
    const yMax = Math.ceil((maxVal + 15) / 50) * 50;

    const data = {
        labels: chartLabels,
        datasets: [
            {
                label: 'NET Prod',
                data: netProdValues,
                backgroundColor: '#1d4ed8', // Changed to match your Blue
                borderRadius: 4,
                barPercentage: 0.8,
                categoryPercentage: 0.8
            },
            {
                label: 'Accuracy',
                data: accuracyValues,
                backgroundColor: '#15803d', // Changed to match your Green
                borderRadius: 4,
                barPercentage: 0.8,
                categoryPercentage: 0.8
            }
        ]
    };

    const config = {
        type: 'bar',
        data: data,
        options: {
            responsive: true,
            layout: { padding: { top: 30 } },
            scales: {
                y: {
                    beginAtZero: true,
                    max: yMax,
                    grid: { color: '#f1f5f9' },
                    ticks: {
                        stepSize: 50,
                        callback: function(value) {
                            return value + '%';
                        },
                        font: { family: 'Inter', weight: '600', color: '#64748b' }
                    }
                },
                x: {
                    grid: { display: false },
                    ticks: {
                        font: { family: 'Inter', weight: '600', size: 11, color: '#475569' },
                        autoSkip: false
                    }
                }
            },
            plugins: {
                legend: {
                    position: 'top',
                    labels: {
                        usePointStyle: true,
                        boxWidth: 8,
                        font: { family: 'Inter', weight: '600', color: '#1e293b' },
                        padding: 20
                    }
                },
                tooltip: {
                    backgroundColor: '#1e293b',
                    titleFont: { family: 'Inter' },
                    bodyFont: { family: 'Inter' },
                    callbacks: {
                        label: function(context) {
                            return context.dataset.label + ': ' + parseFloat(Number(context.parsed.y).toFixed(2)) + '%';
                        }
                    }
                },
                datalabels: {
                    anchor: 'end',
                    align: 'top',
                    formatter: function(value, context) {
                        if (!value || value === 0) return ''; 
                        return parseFloat(Number(value).toFixed(2)) + '%';
                    },
                    color: function(context) { return context.dataset.backgroundColor; },
                    font: { family: 'Inter', weight: '700', size: 11 }
                }
            }
        }
    };

    const productionChartInstance = new Chart(ctx, config);
    const chartTabBtn = document.getElementById('chartTabBtn');
    if (chartTabBtn) {
        chartTabBtn.addEventListener('shown.bs.tab', function () {
            productionChartInstance.resize();
            productionChartInstance.update();
        });
    }
    document.querySelectorAll('#prodTabs button[data-bs-toggle="tab"]').forEach(function (tabBtn) {
        tabBtn.addEventListener('shown.bs.tab', function (e) {
            const activeTabInput = document.getElementById('activeTabInput');
            if (activeTabInput) {
                activeTabInput.value = e.target.getAttribute('data-bs-target') || '#weeklyReportPane';
            }
        });
    });
</script>

</body>
</html>