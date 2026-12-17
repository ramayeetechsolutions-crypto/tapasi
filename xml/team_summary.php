<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

if (!isset($_SESSION['uid'])) {
    header("Location: ../index.php");
    exit;
}

require_once __DIR__ . '/db.php';

if (!function_exists('h')) {
    function h($s) {
        return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    }
}

function cleanNum($val) {
    if (empty($val)) return 0;
    $s = trim((string)$val);
    if ($s === '-' || strtolower($s) === 'n/a' || strtolower($s) === 'na' || strtolower($s) === 'pending') {
        return 0;
    }
    $s = str_replace([',', ' '], '', $s);
    return is_numeric($s) ? (float)$s : 0;
}

function fmtVal($num) {
    if ($num <= 0) return '<span class="text-muted opacity-50">—</span>';
    return number_format($num);
}

function fmtPending($pending, $has_activity = false) {
    if ($pending == 0) {
        if ($has_activity) {
            return '<span class="text-success fw-bold">0</span>';
        }
        return '<span class="text-muted opacity-50">—</span>';
    } elseif ($pending > 0) {
        return '<span class="text-danger fw-bold">' . number_format($pending) . '</span>';
    }
    return '<span class="text-dark fw-bold">' . number_format($pending) . '</span>';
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

function parseToDateStr($date_val) {
    if (empty($date_val)) return '';
    $s = trim((string)$date_val);
    if ($s === '0000-00-00' || $s === '0000-00-00 00:00:00' || $s === '—' || $s === '-' || strtolower($s) === 'null') {
        return '';
    }

    $formats = [
        'Y-m-d H:i:s', 'Y-m-d',
        'd-M-Y H:i:s', 'd-M-Y H:i', 'd-M-Y',
        'd-m-Y H:i:s', 'd-m-Y H:i', 'd-m-Y',
        'Y/m/d H:i:s', 'Y/m/d', 'm/d/Y'
    ];
    foreach ($formats as $fmt) {
        $d = DateTime::createFromFormat($fmt, $s);
        if ($d !== false) {
            return $d->format('Y-m-d');
        }
    }
    $ts = strtotime($s);
    if ($ts !== false && $ts > 0) {
        return date('Y-m-d', $ts);
    }
    return '';
}

function getTaskCompletionInfo($user_val, $qty, $job_status, $qc_user, $job_desp_date, $job_rec_date, $fallback_year) {
    if ($qty <= 0) {
        return ['is_completed' => false, 'date' => ''];
    }
    $u = trim((string)$user_val);
    $qc = trim((string)$qc_user);
    $status = strtolower(trim((string)$job_status));

    $is_subtask_done = (strpos($u, '✓') !== false || stripos($u, 'done') !== false || stripos($u, 'completed') !== false);
    $is_qc_done = (strpos($qc, '✓') !== false || stripos($qc, 'done') !== false || stripos($qc, 'completed') !== false);
    $today_str = date('Y-m-d');
    $is_job_despatched = ($status === 'despatched' && !empty($job_desp_date) && $job_desp_date <= $today_str && $u !== 'Assign' && $u !== 'N/A' && $u !== '-');

    if (!$is_subtask_done && !$is_qc_done && !$is_job_despatched) {
        return ['is_completed' => false, 'date' => ''];
    }

    $comp_date = '';
    if ($is_subtask_done && preg_match('/(\d{1,2})[-.\/](\d{1,2})(?:[-.\/](\d{2,4}))?/', $u, $matches)) {
        $day = (int)$matches[1];
        $month = (int)$matches[2];
        $year = !empty($matches[3]) ? (int)$matches[3] : $fallback_year;
        if ($year < 100) $year += 2000;
        if (checkdate($month, $day, $year)) {
            $comp_date = sprintf('%04d-%02d-%02d', $year, $month, $day);
        }
    }

    if (empty($comp_date)) {
        if (!empty($job_desp_date) && $job_desp_date <= $today_str) {
            $comp_date = $job_desp_date;
        } elseif (!empty($job_rec_date)) {
            $comp_date = $job_rec_date;
        } else {
            $comp_date = $today_str;
        }
    }
    return ['is_completed' => true, 'date' => $comp_date];
}

/**
 * Extract clean member token from subtask user string (e.g. "TPS007/26-11/10 ✓" -> "TPS007")
 */
function extractMemberToken($user_val) {
    $s = trim((string)$user_val);
    if ($s === '') return '';
    $s = preg_split('/[\/#]/', $s)[0];
    $s = str_replace('✓', '', $s);
    $s = preg_replace('/\b(done|completed)\b/i', '', $s);
    $s = trim($s);
    $low = strtolower($s);
    if ($s === '' || $s === '-' || $low === 'assign' || $low === 'n/a' || $low === 'na' || $low === 'pending') {
        return '';
    }
    return $s;
}

// -------------------------------------------------------------------
// 1. FILTERS (MONTH, YEAR, TEAM MEMBER)
// -------------------------------------------------------------------
$current_time  = time();
$default_year  = (int)date('Y', $current_time);
$default_month = (int)date('m', $current_time);
$today_str     = date('Y-m-d');

$selected_year   = isset($_GET['year']) ? (int)$_GET['year'] : $default_year;
$selected_month  = isset($_GET['month']) ? (int)$_GET['month'] : $default_month;
$selected_member = trim((string)($_GET['member'] ?? ''));

if ($selected_year < 2000 || $selected_year > 2099) $selected_year = $default_year;
if ($selected_month < 1 || $selected_month > 12) $selected_month = $default_month;

$days_in_month    = cal_days_in_month(CAL_GREGORIAN, $selected_month, $selected_year);
$month_start_date = sprintf('%04d-%02d-01', $selected_year, $selected_month);
$month_end_date   = sprintf('%04d-%02d-%02d', $selected_year, $selected_month, $days_in_month);
$month_label      = date('F Y', strtotime($month_start_date));
$prev_month_ts    = strtotime("-1 month", strtotime($month_start_date));
$prev_year        = (int)date('Y', $prev_month_ts);
$prev_month       = (int)date('m', $prev_month_ts);

// Determine TL reporting_manager name (logged-in TL if they have direct reports, else 'M. Selvarani')
$current_user_uname = $_SESSION['username'] ?? '';
$tl_name_for_query = 'M. Selvarani';
if ($current_user_uname !== '') {
    $st_me = $mysqli->prepare("SELECT employee_name FROM employee_master WHERE employee_username = ? LIMIT 1");
    if ($st_me) {
        $st_me->bind_param("s", $current_user_uname);
        $st_me->execute();
        if ($r_me = $st_me->get_result()->fetch_assoc()) {
            $my_emp_name = trim((string)$r_me['employee_name']);
            if ($my_emp_name !== '') {
                $st_chk = $mysqli->prepare("SELECT COUNT(*) AS cnt FROM employee_master WHERE reporting_manager = ? AND status = 'Active'");
                if ($st_chk) {
                    $st_chk->bind_param("s", $my_emp_name);
                    $st_chk->execute();
                    if (($r_chk = $st_chk->get_result()->fetch_assoc()) && (int)$r_chk['cnt'] > 0) {
                        $tl_name_for_query = $my_emp_name;
                    }
                    $st_chk->close();
                }
            }
        }
        $st_me->close();
    }
}

// Fetch the reporting manager's active XML team members (excludes TL themselves)
$emp_by_username = []; // lower(username) => ['username' => ..., 'name' => ...]
$emp_by_name     = []; // lower(name)     => ['username' => ..., 'name' => ...]
$members_data    = []; // pre-seeded with all active team members under reporting_manager

$st_emp = $mysqli->prepare("SELECT employee_id, employee_username, employee_name FROM employee_master WHERE reporting_manager = ? AND status = 'Active' ORDER BY employee_username ASC");
if ($st_emp) {
    $st_emp->bind_param("s", $tl_name_for_query);
    $st_emp->execute();
    $res_emp = $st_emp->get_result();
    while ($er = $res_emp->fetch_assoc()) {
        $eid   = (int)$er['employee_id'];
        $uname = trim((string)$er['employee_username']);
        $ename = trim((string)$er['employee_name']);
        if ($uname !== '' || $ename !== '') {
            $entry = ['employee_id' => $eid, 'username' => $uname, 'name' => ($ename !== '' ? $ename : $uname)];
            if ($uname !== '') $emp_by_username[strtolower($uname)] = $entry;
            if ($ename !== '') $emp_by_name[strtolower($ename)]     = $entry;

            $key = $uname !== '' ? $uname : $ename;
            $display = ($ename !== '' && $uname !== '' && strcasecmp($ename, $uname) !== 0)
                ? $ename . ' (' . $uname . ')'
                : $entry['name'];
            $members_data[$key] = createEmptyBucket($selected_year, $selected_month, $days_in_month, [
                'key' => $key, 'employee_id' => $eid, 'name' => $entry['name'], 'username' => $uname, 'display' => $display
            ]);
        }
    }
    $st_emp->close();
}

// Fetch Daily Production Entry totals from daily_achieved_xml for selected month
$daily_prod_by_emp = []; // [employee_id][date] => total_achieved
$st_ach = $mysqli->prepare("SELECT tm_id, target_date, COALESCE(SUM(achieved_target), 0) AS total_ach FROM daily_achieved_xml WHERE target_date BETWEEN ? AND ? GROUP BY tm_id, target_date");
if ($st_ach) {
    $st_ach->bind_param("ss", $month_start_date, $month_end_date);
    $st_ach->execute();
    $res_ach = $st_ach->get_result();
    while ($ar = $res_ach->fetch_assoc()) {
        $tid = (int)$ar['tm_id'];
        $tdt = trim((string)$ar['target_date']);
        if ($tid > 0 && $tdt !== '') {
            $daily_prod_by_emp[$tid][$tdt] = (float)$ar['total_ach'];
        }
    }
    $st_ach->close();
}

// Fetch Daily Production Entry remarks from daily_production_remarks_xml for selected month
$daily_remarks_by_date = []; // [date][tm_id] => remark
$chk_rem_tbl = $mysqli->query("SHOW TABLES LIKE 'daily_production_remarks_xml'");
if ($chk_rem_tbl && $chk_rem_tbl->num_rows > 0) {
    $st_rem = $mysqli->prepare("SELECT tm_id, target_date, remarks FROM daily_production_remarks_xml WHERE target_date BETWEEN ? AND ? AND remarks IS NOT NULL AND TRIM(remarks) != ''");
    if ($st_rem) {
        $st_rem->bind_param("ss", $month_start_date, $month_end_date);
        $st_rem->execute();
        $res_rem = $st_rem->get_result();
        while ($rr = $res_rem->fetch_assoc()) {
            $tid = (int)$rr['tm_id'];
            $tdt = trim((string)$rr['target_date']);
            $rem = trim((string)$rr['remarks']);
            if ($tid > 0 && $tdt !== '' && $rem !== '') {
                $daily_remarks_by_date[$tdt][$tid] = $rem;
            }
        }
        $st_rem->close();
    }
}

function resolveMemberInfo($raw_token, $emp_by_username, $emp_by_name) {
    if ($raw_token === '') return null;
    $low = strtolower($raw_token);
    if (isset($emp_by_username[$low])) {
        $e = $emp_by_username[$low];
        $key = $e['username'] !== '' ? $e['username'] : $e['name'];
        $display = ($e['name'] !== '' && $e['username'] !== '' && strcasecmp($e['name'], $e['username']) !== 0)
            ? $e['name'] . ' (' . $e['username'] . ')'
            : $e['name'];
        return ['key' => $key, 'name' => $e['name'], 'username' => $e['username'], 'display' => $display];
    }
    if (isset($emp_by_name[$low])) {
        $e = $emp_by_name[$low];
        $key = $e['username'] !== '' ? $e['username'] : $e['name'];
        $display = ($e['name'] !== '' && $e['username'] !== '' && strcasecmp($e['name'], $e['username']) !== 0)
            ? $e['name'] . ' (' . $e['username'] . ')'
            : $e['name'];
        return ['key' => $key, 'name' => $e['name'], 'username' => $e['username'], 'display' => $display];
    }
    return null;
}

function createEmptyBucket($selected_year, $selected_month, $days_in_month, $meta = []) {
    $daily = [];
    for ($d = 1; $d <= $days_in_month; $d++) {
        $dt_str = sprintf('%04d-%02d-%02d', $selected_year, $selected_month, $d);
        $daily[$dt_str] = [
            'day'                 => $d,
            'date_str'            => $dt_str,
            'date_label'          => date('d-M', strtotime($dt_str)),
            'day_name'            => date('D', strtotime($dt_str)),
            'is_weekend'          => in_array(date('N', strtotime($dt_str)), [6, 7]),
            'has_activity'        => false,
            'xml_in'              => 0, 'xml_out'         => 0, 'xml_pending'         => 0,
            'pubmed_in'           => 0, 'pubmed_out'      => 0, 'pubmed_pending'      => 0,
            'html_in'             => 0, 'html_out'        => 0, 'html_pending'        => 0,
            'direct_html_in'      => 0, 'direct_html_out' => 0, 'direct_html_pending' => 0,
            'total_in'            => 0, 'total_out'       => 0, 'closing_backlog'     => 0,
        ];
    }
    return [
        'employee_id'        => (int)($meta['employee_id'] ?? 0),
        'name'               => $meta['name'] ?? '',
        'username'           => $meta['username'] ?? '',
        'display'            => $meta['display'] ?? '',
        'opening_backlog'    => 0,
        'total_input_month'  => 0,
        'total_output_month' => 0,
        'closing_backlog'    => 0,
        'process_opening'    => ['xml' => 0, 'pubmed' => 0, 'html' => 0, 'direct_html' => 0],
        'process_totals'     => [
            'xml'         => ['in' => 0, 'out' => 0],
            'pubmed'      => ['in' => 0, 'out' => 0],
            'html'        => ['in' => 0, 'out' => 0],
            'direct_html' => ['in' => 0, 'out' => 0],
        ],
        'daily_data'         => $daily,
    ];
}

// -------------------------------------------------------------------
// 2. FETCH JOBS DATA DIRECTLY FROM UQ PROCESS (unique_xml_jobs)
// -------------------------------------------------------------------
$sql = "SELECT 
            j.job_id, j.job_date, j.dispatch_date, j.client_id,
            cjt.rec_date,
            cjt.nlm, cjt.jats, cjt.clockss, cjt.scielo, cjt.ebsco,
            cjt.pubmed, cjt.biblat, cjt.doaj,
            cjt.html, cjt.new_html, cjt.direct_html,
            cjt.nlm_user, cjt.jats_user, cjt.clockss_user, cjt.Scielo_user, cjt.ebsco_user,
            cjt.pubmed_user, cjt.biblat_user, cjt.doaj_user,
            cjt.HTML_user, cjt.new_html_user, cjt.direct_html_user,
            cjt.job_status, cjt.despatched_date, cjt.QC_user
        FROM unique_xml_jobs cjt
        JOIN jobs j ON cjt.job_id = j.job_id
        ORDER BY j.job_id ASC";

$result = $mysqli->query($sql);
$all_jobs = [];
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $all_jobs[] = $row;
    }
}

// -------------------------------------------------------------------
// 3. AGGREGATE PER-MEMBER INPUT, OUTPUT, PENDING
// -------------------------------------------------------------------
foreach ($all_jobs as $job) {
    $rec_day = parseToDateStr($job['rec_date']);
    if (empty($rec_day)) {
        $rec_day = parseToDateStr($job['job_date']);
    }

    $desp_day = parseToDateStr($job['despatched_date']);
    if (empty($desp_day)) {
        $desp_day = parseToDateStr($job['dispatch_date']);
    }

    $status  = strtolower(trim((string)($job['job_status'] ?? '')));
    $qc_user = trim((string)($job['QC_user'] ?? ''));

    // Exclude Rework/Correction and Sample jobs (matching UQ Process / UQ Summary)
    if ($status === 'rework/correction' || $status === 'sample' || $status === 'rework' || $status === 'correction') {
        continue;
    }

    $subtasks = [
        ['cat' => 'xml',         'qty' => cleanNum($job['nlm']),         'user' => $job['nlm_user'] ?? ''],
        ['cat' => 'xml',         'qty' => cleanNum($job['jats']),        'user' => $job['jats_user'] ?? ''],
        ['cat' => 'xml',         'qty' => cleanNum($job['clockss']),     'user' => $job['clockss_user'] ?? ''],
        ['cat' => 'xml',         'qty' => cleanNum($job['scielo']),      'user' => $job['Scielo_user'] ?? ($job['scielo_user'] ?? '')],
        ['cat' => 'xml',         'qty' => cleanNum($job['ebsco']),       'user' => $job['ebsco_user'] ?? ''],
        ['cat' => 'pubmed',      'qty' => cleanNum($job['pubmed']),      'user' => $job['pubmed_user'] ?? ''],
        ['cat' => 'pubmed',      'qty' => cleanNum($job['biblat']),      'user' => $job['biblat_user'] ?? ''],
        ['cat' => 'pubmed',      'qty' => cleanNum($job['doaj']),        'user' => $job['doaj_user'] ?? ''],
        ['cat' => 'html',        'qty' => cleanNum($job['html']),        'user' => $job['HTML_user'] ?? ($job['html_user'] ?? '')],
        ['cat' => 'html',        'qty' => cleanNum($job['new_html']),    'user' => $job['new_html_user'] ?? ''],
        ['cat' => 'direct_html', 'qty' => cleanNum($job['direct_html']), 'user' => $job['direct_html_user'] ?? ''],
    ];

    foreach ($subtasks as $st) {
        $qty = $st['qty'];
        if ($qty <= 0) continue;

        $raw_token = extractMemberToken($st['user']);
        $m_meta = resolveMemberInfo($raw_token, $emp_by_username, $emp_by_name);
        if (!$m_meta) continue;

        $m_key = $m_meta['key'];
        if (!isset($members_data[$m_key])) {
            continue;
        }

        $cat      = $st['cat'];
        $user_val = $st['user'];
        $comp     = getTaskCompletionInfo($user_val, $qty, $status, $qc_user, $desp_day, $rec_day, $selected_year);
        $is_comp  = $comp['is_completed'];
        $comp_dt  = $comp['date'];

        // 1. Opening Backlog: received before current month and not completed before current month
        if (!empty($rec_day) && $rec_day < $month_start_date) {
            $completed_before_month = ($is_comp && !empty($comp_dt) && $comp_dt < $month_start_date);
            if (!$completed_before_month) {
                $members_data[$m_key]['opening_backlog'] += $qty;
                $members_data[$m_key]['process_opening'][$cat] += $qty;
            }
        }

        // 2. Current Month Daily Inputs
        if (!empty($rec_day) && isset($members_data[$m_key]['daily_data'][$rec_day])) {
            $members_data[$m_key]['daily_data'][$rec_day][$cat . '_in'] += $qty;
            $members_data[$m_key]['daily_data'][$rec_day]['total_in']   += $qty;
            $members_data[$m_key]['daily_data'][$rec_day]['has_activity'] = true;

            $members_data[$m_key]['process_totals'][$cat]['in'] += $qty;
            $members_data[$m_key]['total_input_month']          += $qty;
        }

        // 3. Current Month Daily Outputs
        if ($is_comp && !empty($comp_dt) && isset($members_data[$m_key]['daily_data'][$comp_dt])) {
            $members_data[$m_key]['daily_data'][$comp_dt][$cat . '_out'] += $qty;
            $members_data[$m_key]['daily_data'][$comp_dt]['total_out']   += $qty;
            $members_data[$m_key]['daily_data'][$comp_dt]['has_activity'] = true;

            $members_data[$m_key]['process_totals'][$cat]['out'] += $qty;
            $members_data[$m_key]['total_output_month']          += $qty;
        }
    }
}

// Sort members in ascending order by Employee ID / Username (e.g. TPS007, TPS025, ...)
uasort($members_data, function($a, $b) {
    $uA = $a['username'] !== '' ? $a['username'] : $a['name'];
    $uB = $b['username'] !== '' ? $b['username'] : $b['name'];
    return strnatcasecmp($uA, $uB);
});

// Calculate running pending per member per day
foreach ($members_data as $m_key => &$m_info) {
    $run_total       = $m_info['opening_backlog'];
    $run_xml         = $m_info['process_opening']['xml'];
    $run_pubmed      = $m_info['process_opening']['pubmed'];
    $run_html        = $m_info['process_opening']['html'];
    $run_direct_html = $m_info['process_opening']['direct_html'];

    foreach ($m_info['daily_data'] as $dt_str => &$day_row) {
        $run_total       = $run_total + $day_row['total_in'] - $day_row['total_out'];
        $run_xml         = $run_xml + $day_row['xml_in'] - $day_row['xml_out'];
        $run_pubmed      = $run_pubmed + $day_row['pubmed_in'] - $day_row['pubmed_out'];
        $run_html        = $run_html + $day_row['html_in'] - $day_row['html_out'];
        $run_direct_html = $run_direct_html + $day_row['direct_html_in'] - $day_row['direct_html_out'];

        $day_row['closing_backlog']     = $run_total;
        $day_row['xml_pending']         = $run_xml;
        $day_row['pubmed_pending']      = $run_pubmed;
        $day_row['html_pending']        = $run_html;
        $day_row['direct_html_pending'] = $run_direct_html;
    }
    unset($day_row);

    $m_info['closing_backlog'] = $m_info['opening_backlog'] + $m_info['total_input_month'] - $m_info['total_output_month'];
}
unset($m_info);

// Build combined bucket for Tab 2 when "All Team Members" is selected
$has_selected_member = ($selected_member !== '' && isset($members_data[$selected_member]));
if ($has_selected_member) {
    $active_sheet_bucket = $members_data[$selected_member];
} else {
    $active_sheet_bucket = createEmptyBucket($selected_year, $selected_month, $days_in_month, [
        'name' => 'All Team Members', 'username' => '', 'display' => 'All Team Members'
    ]);
    foreach ($members_data as $m_info) {
        $active_sheet_bucket['opening_backlog']    += $m_info['opening_backlog'];
        $active_sheet_bucket['total_input_month']  += $m_info['total_input_month'];
        $active_sheet_bucket['total_output_month'] += $m_info['total_output_month'];
        $active_sheet_bucket['closing_backlog']    += $m_info['closing_backlog'];
        foreach (['xml', 'pubmed', 'html', 'direct_html'] as $cat) {
            $active_sheet_bucket['process_opening'][$cat]       += $m_info['process_opening'][$cat];
            $active_sheet_bucket['process_totals'][$cat]['in']  += $m_info['process_totals'][$cat]['in'];
            $active_sheet_bucket['process_totals'][$cat]['out'] += $m_info['process_totals'][$cat]['out'];
        }
        foreach ($m_info['daily_data'] as $dt_str => $drow) {
            if ($drow['has_activity']) $active_sheet_bucket['daily_data'][$dt_str]['has_activity'] = true;
            foreach (['xml', 'pubmed', 'html', 'direct_html'] as $cat) {
                $active_sheet_bucket['daily_data'][$dt_str][$cat . '_in']      += $drow[$cat . '_in'];
                $active_sheet_bucket['daily_data'][$dt_str][$cat . '_out']     += $drow[$cat . '_out'];
                $active_sheet_bucket['daily_data'][$dt_str][$cat . '_pending'] += $drow[$cat . '_pending'];
            }
            $active_sheet_bucket['daily_data'][$dt_str]['total_in']        += $drow['total_in'];
            $active_sheet_bucket['daily_data'][$dt_str]['total_out']       += $drow['total_out'];
            $active_sheet_bucket['daily_data'][$dt_str]['closing_backlog'] += $drow['closing_backlog'];
        }
    }
}

$kpi_achievement = $active_sheet_bucket['total_output_month'];
$kpi_opening     = $active_sheet_bucket['opening_backlog'];
$kpi_input       = $active_sheet_bucket['total_input_month'];
$kpi_closing     = $active_sheet_bucket['closing_backlog'];

$is_today_in_month = ($today_str >= $month_start_date && $today_str <= $month_end_date);
$today_members = $has_selected_member ? [$selected_member => $members_data[$selected_member]] : $members_data;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Team Summary - Tapasi ERP</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../custom_style.css?v=<?= file_exists(__DIR__ . '/../custom_style.css') ? filemtime(__DIR__ . '/../custom_style.css') : 1 ?>">
    <style>
        :root {
            --uq-header-bg: #5e6b77;
            --uq-sub-header: #4f5a65;
            --uq-border: #dee2e6;
            --uq-stripe-even: #f2f4f6;
            --uq-hover-bg: #e9ecef;
            --uq-bg: #f5f7fa;
        }
        body {
            background-color: var(--uq-bg);
            font-family: var(--erp-font-family, 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif);
            font-size: 12.5px;
            color: #212529;
        }
        .main-content {
            margin-top: 75px;
            padding: 15px 6px;
        }
        .filter-banner {
            background: #5e6b77;
            color: #ffffff;
            border-radius: 12px;
            padding: 14px 22px;
            margin-bottom: 18px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
        }
        .nav-pills-custom {
            gap: 8px;
            background: #ffffff;
            padding: 6px;
            border-radius: 10px;
            border: 1px solid var(--uq-border);
            display: inline-flex;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.04);
        }
        .nav-pills-custom .nav-link {
            color: #475569;
            font-weight: 600;
            font-size: 13px;
            border-radius: 8px;
            padding: 8px 16px;
            transition: all 0.2s ease;
        }
        .nav-pills-custom .nav-link:hover {
            background: #f1f5f9;
            color: #1e293b;
        }
        .nav-pills-custom .nav-link.active {
            background: #0d6efd;
            color: #ffffff;
            box-shadow: 0 2px 8px rgba(13, 110, 253, 0.35);
        }
        .table-card {
            background: #ffffff;
            border: 1px solid var(--uq-border);
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.04);
            margin-bottom: 22px;
        }
        .table-card-header {
            background: #f8f9fa;
            border-bottom: 1px solid var(--uq-border);
            padding: 12px 18px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
        }
        .table-responsive-custom {
            max-height: 540px;
            overflow-y: auto;
            overflow-x: hidden;
            scrollbar-width: thin;
            scrollbar-color: #808080 #f1f5f9;
        }
        .table-responsive-custom::-webkit-scrollbar {
            width: 6px;
            height: 6px;
        }
        .table-responsive-custom::-webkit-scrollbar-track {
            background: #f1f5f9;
        }
        .table-responsive-custom::-webkit-scrollbar-thumb {
            background: #808080;
            border-radius: 3px;
        }
        .table-responsive-custom::-webkit-scrollbar-thumb:hover {
            background: #666666;
        }
        .sheet-table {
            border-collapse: separate;
            border-spacing: 0;
            width: 100%;
            font-size: 11px;
        }
        #teamSummaryTable thead th,
        .sheet-table thead th {
            position: sticky;
            top: 0;
            z-index: 4;
            background: var(--uq-header-bg);
            color: #ffffff;
            text-align: center;
            vertical-align: middle;
            font-weight: 700;
            font-size: 9.5px !important;
            line-height: 1.2 !important;
            padding: 6px 3px !important;
            border: 1px solid #454f59;
            white-space: nowrap !important;
            text-transform: none !important;
        }
        .sheet-table tbody td,
        .sheet-table tfoot td {
            padding: 5px 3px;
            text-align: center;
        }
        .sheet-table thead tr.sub-header th {
            top: 33px;
            z-index: 3;
            background: var(--uq-sub-header);
            font-size: 11px;
            padding: 6px 5px;
        }
        .sheet-table th.date-col,
        .sheet-table td.date-col {
            position: sticky;
            left: 0;
            z-index: 2;
            background: #ffffff;
            border-right: 2px solid #cbd5e1 !important;
        }
        .sheet-table thead th.date-col {
            z-index: 6;
            background: var(--uq-header-bg);
        }
        .sheet-table tbody tr:nth-child(even) td {
            background-color: var(--uq-stripe-even);
        }
        .sheet-table tbody tr:nth-child(even) td.date-col {
            background-color: var(--uq-stripe-even);
        }
        .sheet-table tbody tr:hover td {
            background-color: var(--uq-hover-bg);
        }
        .sheet-table tbody td {
            text-align: center;
            vertical-align: middle;
            padding: 6px 6px;
            border: 1px solid #e2e8f0;
            white-space: nowrap;
        }
        .sheet-table tbody tr.today-row td {
            background-color: #e8f2ff !important;
            font-weight: 600;
        }
        .sheet-table tbody tr.week-total-row td {
            background-color: #f1f5f9 !important;
            font-weight: 700;
            border-top: 1.5px solid #94a3b8;
            border-bottom: 1.5px solid #94a3b8;
        }
        .sheet-table tfoot tr.month-total-row td {
            position: sticky;
            bottom: 0;
            z-index: 4;
            background-color: #dbeafe !important;
            font-weight: 800;
            border-top: 2px solid #3b82f6;
            padding: 8px 6px;
            text-align: center;
        }
        .sheet-table tfoot tr.month-total-row td.date-col {
            z-index: 6;
            color: #1e40af;
        }
        html body .sys-kpi-card.kpi-emerald { background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%) !important; }
        html body .sys-kpi-card.kpi-indigo { background: linear-gradient(135deg, #eef2ff 0%, #e0e7ff 100%) !important; }
        html body .sys-kpi-card.kpi-blue { background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%) !important; }
        html body .sys-kpi-card.kpi-amber { background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%) !important; }
    </style>
</head>
<body>
<?php require 'header.php'; ?>

<div class="main-content">
    <!-- TOP BANNER WITH FILTERS -->
    <div class="filter-banner">
        <div class="row align-items-center g-3">
            <div class="col-lg-5">
                <div class="d-flex align-items-center">
                    <div class="bg-white bg-opacity-10 p-2 rounded-3 me-3">
                        <i class="fas fa-users fa-2x text-white"></i>
                    </div>
                    <div>
                        <h4 class="fw-bold mb-0 text-white" style="font-size: 18px; letter-spacing: -0.3px;">
                            TEAM SUMMARY – <?= strtoupper(h($month_label)) ?>
                        </h4>
                    </div>
                </div>
            </div>

            <div class="col-lg-7">
                <form method="GET" class="d-flex flex-wrap align-items-center justify-content-lg-end gap-2">
                    <a href="?year=<?= $prev_year ?>&month=<?= $prev_month ?><?= $has_selected_member ? '&member=' . urlencode($selected_member) : '' ?>"
                       class="btn btn-sm btn-outline-light" title="Previous Month">
                        <i class="fas fa-chevron-left"></i>
                    </a>

                    <select name="member" class="form-select form-select-sm bg-white text-dark w-auto">
                        <option value="">All Team Members (<?= count($members_data) ?>)</option>
                        <?php foreach ($members_data as $m_key => $m_info): ?>
                            <option value="<?= h($m_key) ?>" <?= $selected_member === $m_key ? 'selected' : '' ?>>
                                <?= h($m_info['display']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <select name="month" class="form-select form-select-sm bg-white text-dark w-auto">
                        <?php for ($m = 1; $m <= 12; $m++): ?>
                            <option value="<?= $m ?>" <?= $selected_month === $m ? 'selected' : '' ?>>
                                <?= date('F', mktime(0, 0, 0, $m, 10)) ?>
                            </option>
                        <?php endfor; ?>
                    </select>

                    <select name="year" class="form-select form-select-sm bg-white text-dark w-auto">
                        <?php for ($y = 2024; $y <= 2030; $y++): ?>
                            <option value="<?= $y ?>" <?= $selected_year === $y ? 'selected' : '' ?>>
                                <?= $y ?>
                            </option>
                        <?php endfor; ?>
                    </select>

                    <button type="submit" class="btn btn-sm btn-primary fw-bold text-white shadow-sm">
                        <i class="fas fa-filter me-1"></i> Apply Filters
                    </button>
                    <?php if ($has_selected_member): ?>
                        <a href="?year=<?= $selected_year ?>&month=<?= $selected_month ?>" class="btn btn-sm btn-outline-light">
                            Reset
                        </a>
                    <?php endif; ?>
                </form>
            </div>
        </div>
    </div>

    <!-- TOP 4 KPI CARDS (Daily Production Entry Totals) -->
    <?php
    $visible_members = ($has_selected_member && isset($members_data[$selected_member]))
        ? [$selected_member => $members_data[$selected_member]]
        : $members_data;

    $kpi_monthly_total = 0;
    $kpi_today_total   = 0;
    $kpi_top_name      = '-';
    $kpi_top_total     = 0;

    foreach ($members_data as $m_info) {
        $eid = (int)($m_info['employee_id'] ?? 0);
        $m_sum = 0;
        if ($eid > 0 && isset($daily_prod_by_emp[$eid])) {
            foreach ($daily_prod_by_emp[$eid] as $dt_val) {
                $m_sum += $dt_val;
            }
        }
        if ($m_sum > $kpi_top_total) {
            $kpi_top_total = $m_sum;
            $kpi_top_name  = $m_info['name'];
        }
    }

    foreach ($visible_members as $m_info) {
        $eid = (int)($m_info['employee_id'] ?? 0);
        if ($eid > 0 && isset($daily_prod_by_emp[$eid])) {
            foreach ($daily_prod_by_emp[$eid] as $dt_key => $dt_val) {
                $kpi_monthly_total += $dt_val;
                if ($dt_key === $today_str) {
                    $kpi_today_total += $dt_val;
                }
            }
        }
    }
    ?>
    <div class="row g-3 mb-4">
        <div class="col-lg-4 col-sm-6">
            <div class="sys-kpi-card kpi-emerald">
                <div class="sys-kpi-icon"><i class="fas fa-trophy"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">Monthly Total Production</div>
                    <div class="sys-kpi-value"><?= number_format($kpi_monthly_total) ?></div>
                    <div class="sys-kpi-sub"><?= h($active_sheet_bucket['display']) ?></div>
                </div>
            </div>
        </div>
        <div class="col-lg-4 col-sm-6">
            <div class="sys-kpi-card kpi-indigo">
                <div class="sys-kpi-icon"><i class="fas fa-bolt"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">Today's Total</div>
                    <div class="sys-kpi-value"><?= number_format($kpi_today_total) ?></div>
                    <div class="sys-kpi-sub"><?= date('d M Y', strtotime($today_str)) ?></div>
                </div>
            </div>
        </div>
        <div class="col-lg-4 col-sm-12">
            <div class="sys-kpi-card kpi-blue">
                <div class="sys-kpi-icon"><i class="fas fa-users"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">Active Members</div>
                    <div class="sys-kpi-value"><?= count($members_data) ?></div>
                    <div class="sys-kpi-sub"><?= h($month_label) ?></div>
                </div>
            </div>
        </div>
    </div>

    <?php if (empty($members_data)): ?>
        <div class="alert alert-info shadow-sm">
            <i class="fas fa-info-circle me-2"></i>No team member data found for <?= h($month_label) ?>.
        </div>
    <?php else: ?>
        <!-- DATE-WISE TEAM MEMBER PRODUCTION TABLE -->
        <div class="table-card">
            <div class="table-card-header">
                <div>
                    <h6 class="fw-bold mb-0 text-dark">
                        <i class="fas fa-calendar-check text-secondary me-2"></i><?= h($active_sheet_bucket['display']) ?> – <?= h($month_label) ?>
                    </h6>
                    <span class="text-muted" style="font-size: 11px;">
                        Source: Daily Production Entry &nbsp;|&nbsp;
                        Monthly Total: <strong class="text-success"><?= number_format($kpi_monthly_total) ?></strong>
                        &nbsp;|&nbsp; Today: <strong class="text-primary"><?= number_format($kpi_today_total) ?></strong>
                    </span>
                </div>
                <div>
                    <span class="badge bg-secondary py-1 px-3" style="font-size: 11px;">
                        <?= $has_selected_member ? 'Individual Member' : 'All ' . count($visible_members) . ' Team Members' ?>
                    </span>
                </div>
            </div>

            <div class="table-responsive-custom">
                <table id="teamSummaryTable" class="table table-bordered sheet-table mb-0">
                    <thead>
                        <tr>
                            <th class="date-col" style="width: 88px;">DATE</th>
                            <?php foreach ($visible_members as $m_info): ?>
                                <th>
                                    <?= h($m_info['name']) ?>
                                    <?php if (!empty($m_info['username'])): ?>
                                        <br><small class="opacity-75 fw-normal" style="font-size: 9px;"><?= h($m_info['username']) ?></small>
                                    <?php endif; ?>
                                </th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $current_week_num = null;
                        $wk_member_totals = array_fill_keys(array_keys($visible_members), 0.0);
                        $month_member_totals = array_fill_keys(array_keys($visible_members), 0.0);

                        $day_keys = array_keys($active_sheet_bucket['daily_data']);
                        $last_day_key = end($day_keys);

                        foreach ($active_sheet_bucket['daily_data'] as $dt_str => $day_row):
                            if ($day_row['day_name'] === 'Sun') continue;

                            $wk_num = calculateFiscalWeekNumber($dt_str);
                            if ($current_week_num === null) {
                                $current_week_num = $wk_num;
                            }

                            $is_today_row = ($dt_str === $today_str);

                            $date_remarks_list = [];
                            if (isset($daily_remarks_by_date[$dt_str])) {
                                foreach ($visible_members as $m_info) {
                                    $eid = (int)($m_info['employee_id'] ?? 0);
                                    if ($eid > 0 && isset($daily_remarks_by_date[$dt_str][$eid])) {
                                        $date_remarks_list[] = [
                                            'name'     => $m_info['name'] ?? '',
                                            'username' => $m_info['username'] ?? '',
                                            'remark'   => $daily_remarks_by_date[$dt_str][$eid],
                                        ];
                                    }
                                }
                            }
                            $has_date_remarks = !empty($date_remarks_list);
                            $rem_popover_html = '';
                            if ($has_date_remarks) {
                                foreach ($date_remarks_list as $dr) {
                                    $rem_popover_html .= '<div class="date-remark-item">'
                                        . '<span class="date-remark-member">' . h($dr['name']) . ':</span> '
                                        . '<span class="date-remark-text">' . nl2br(h($dr['remark'])) . '</span>'
                                        . '</div>';
                                }
                            }
                        ?>
                            <tr class="<?= $is_today_row ? 'today-row' : '' ?>">
                                <td class="date-col text-start px-2 <?= $has_date_remarks ? 'date-remark-trigger has-remarks' : '' ?>"
                                    <?php if ($has_date_remarks): ?>
                                        tabindex="0"
                                        data-remark-content="<?= htmlspecialchars($rem_popover_html, ENT_QUOTES, 'UTF-8') ?>"
                                    <?php endif; ?>>
                                    <?= h($day_row['date_label']) ?> <span class="text-muted">(<?= h($day_row['day_name']) ?>)</span>
                                    <?php if ($has_date_remarks): ?>
                                        <i class="fas fa-comment-dots text-primary ms-1" style="font-size: 10px;"></i>
                                    <?php endif; ?>
                                    <?php if ($is_today_row): ?>
                                        <span class="badge bg-primary ms-1" style="font-size: 9px;">TODAY</span>
                                    <?php endif; ?>
                                </td>
                                <?php foreach ($visible_members as $m_key => $m_info):
                                    $eid = (int)($m_info['employee_id'] ?? 0);
                                    $val = ($eid > 0 && isset($daily_prod_by_emp[$eid][$dt_str])) ? (float)$daily_prod_by_emp[$eid][$dt_str] : 0.0;
                                    $wk_member_totals[$m_key] += $val;
                                    $month_member_totals[$m_key] += $val;
                                ?>
                                    <td><?= fmtVal($val) ?></td>
                                <?php endforeach; ?>
                            </tr>
                            <?php
                            $next_dt = date('Y-m-d', strtotime($dt_str . ' +1 day'));
                            $is_end_of_week = ($day_row['day_name'] === 'Sat' || $dt_str === $last_day_key || (isset($active_sheet_bucket['daily_data'][$next_dt]) && $active_sheet_bucket['daily_data'][$next_dt]['day_name'] === 'Sun'));
                            if ($is_end_of_week):
                            ?>
                                <tr class="week-total-row">
                                    <td class="date-col text-start px-2">
                                        <i class="fas fa-calendar-week text-secondary me-1"></i>Week <?= (int)$current_week_num ?> Total
                                    </td>
                                    <?php foreach ($visible_members as $m_key => $m_info): ?>
                                        <td><?= fmtVal($wk_member_totals[$m_key]) ?></td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php
                                $wk_member_totals = array_fill_keys(array_keys($visible_members), 0.0);
                                $current_week_num = null;
                            endif;
                        endforeach;
                        ?>
                    </tbody>
                    <tfoot>
                        <tr class="month-total-row">
                            <td class="date-col text-start px-2">
                                <i class="fas fa-award me-1"></i>Month Total
                            </td>
                            <?php foreach ($visible_members as $m_key => $m_info): ?>
                                <td><?= number_format($month_member_totals[$m_key]) ?></td>
                            <?php endforeach; ?>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>

<style>
    .date-remark-trigger {
        cursor: pointer;
        transition: background-color 0.15s ease;
    }
    .date-remark-trigger.has-remarks:hover {
        background-color: #eff6ff !important;
    }
    .date-remark-popover {
        position: fixed;
        top: 0;
        left: 0;
        z-index: 9999;
        display: none;
        width: max-content;
        max-width: 340px;
        background-color: #ffffff;
        color: #1e293b;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        padding: 8px 12px;
        box-shadow: 0 8px 22px rgba(15, 23, 42, 0.14);
        opacity: 0;
        transition: opacity 0.14s ease;
        pointer-events: auto;
        font-size: 0.78rem;
        line-height: 1.45;
    }
    .date-remark-popover.show {
        opacity: 1;
    }
    .date-remark-popover-body {
        max-height: 240px;
        overflow-y: auto;
    }
    .date-remark-item + .date-remark-item {
        margin-top: 5px;
        padding-top: 5px;
        border-top: 1px solid #e2e8f0;
    }
    .date-remark-member {
        font-weight: 700;
        color: #1d4ed8;
    }
    .date-remark-text {
        color: #334155;
        word-break: break-word;
    }
</style>

<div id="dateRemarkPopover" class="date-remark-popover" role="tooltip">
    <div id="dateRemarkPopoverBody" class="date-remark-popover-body"></div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const popEl = document.getElementById('dateRemarkPopover');
    const popBody = document.getElementById('dateRemarkPopoverBody');
    let hideTimer = null;

    function showDateRemarkPopover(trigger) {
        if (hideTimer) {
            clearTimeout(hideTimer);
            hideTimer = null;
        }
        const content = trigger.getAttribute('data-remark-content') || '';
        if (!content) return;
        popBody.innerHTML = content;

        popEl.style.display = 'block';
        popEl.classList.remove('show');

        const rect = trigger.getBoundingClientRect();
        const popRect = popEl.getBoundingClientRect();
        const gap = 10;

        let left = rect.right + gap;
        if (left + popRect.width > window.innerWidth - 12) {
            left = Math.max(12, window.innerWidth - popRect.width - 12);
        }

        let top = rect.top + (rect.height / 2) - (popRect.height / 2);
        if (top + popRect.height > window.innerHeight - 12) {
            top = window.innerHeight - popRect.height - 12;
        }
        if (top < 12) {
            top = 12;
        }

        popEl.style.left = Math.round(left) + 'px';
        popEl.style.top = Math.round(top) + 'px';

        requestAnimationFrame(function () {
            popEl.classList.add('show');
        });
    }

    function scheduleHideDateRemarkPopover() {
        hideTimer = setTimeout(function () {
            popEl.classList.remove('show');
            setTimeout(function () {
                if (!popEl.classList.contains('show')) {
                    popEl.style.display = 'none';
                }
            }, 150);
        }, 120);
    }

    document.querySelectorAll('.date-remark-trigger').forEach(function (el) {
        el.addEventListener('mouseenter', function () { showDateRemarkPopover(el); });
        el.addEventListener('focus', function () { showDateRemarkPopover(el); });
        el.addEventListener('mouseleave', scheduleHideDateRemarkPopover);
        el.addEventListener('blur', scheduleHideDateRemarkPopover);
    });

    popEl.addEventListener('mouseenter', function () {
        if (hideTimer) {
            clearTimeout(hideTimer);
            hideTimer = null;
        }
    });
    popEl.addEventListener('mouseleave', scheduleHideDateRemarkPopover);
});
</script>
</body>
</html>
