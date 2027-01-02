<?php
// Start session if not already active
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
$mysqli->query("SET time_zone = '+05:30'");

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

function journalTitleAttr($journals_map) {
    if (empty($journals_map) || !is_array($journals_map)) return '';
    $names = array_keys($journals_map);
    return ' data-bs-toggle="tooltip" data-bs-placement="top" data-bs-custom-class="uq-client-tooltip" title="' . htmlspecialchars(implode(', ', $names), ENT_QUOTES, 'UTF-8') . '" style="cursor: pointer;"';
}

function fmtPending($pending, $has_activity = false) {
    if ($pending == 0) {
        if ($has_activity) {
            return '<span class="text-success fw-bold">0</span>';
        } else {
            return '<span class="text-muted opacity-50">—</span>';
        }
    } elseif ($pending > 0) {
        return '<span class="text-danger fw-bold">' . number_format($pending) . '</span>';
    } else {
        return '<span class="text-dark fw-bold">' . number_format($pending) . '</span>';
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
        if ($d !== false) return $d->format('Y-m-d');
    }
    $ts = strtotime($s);
    return ($ts !== false && $ts > 0) ? date('Y-m-d', $ts) : '';
}

function wkSumAreStagesDone($row, $cols, $extraNa = []) {
    $hasValid = false;
    foreach ($cols as $c) {
        $v = trim((string)($row[$c] ?? ''));
        if (strcasecmp($v, 'N/A') === 0 || strcasecmp($v, 'NA') === 0) continue;
        $skip = false;
        foreach ($extraNa as $na) {
            if (strcasecmp($v, $na) === 0) { $skip = true; break; }
        }
        if ($skip) continue;
        if ($v === '' || $v === '-') return false;
        $hasValid = true;
        $tokens = array_values(array_filter(array_map('trim', explode(',', $v)), fn($t) => $t !== '' && $t !== '-'));
        if (empty($tokens)) return false;
        foreach ($tokens as $tok) {
            $low = strtolower($tok);
            if (strpos($tok, '✓') === false && strpos($low, 'done') === false && strpos($low, 'completed') === false) {
                return false;
            }
        }
    }
    return $hasValid;
}

// -------------------------------------------------------------------
// 1. DATE / MONTH SELECTION
// -------------------------------------------------------------------
$selected_month = isset($_GET['month']) ? (int)$_GET['month'] : (int)date('m');
$selected_year  = isset($_GET['year'])  ? (int)$_GET['year']  : (int)date('Y');
if ($selected_month < 1 || $selected_month > 12) $selected_month = (int)date('m');
if ($selected_year < 2020 || $selected_year > 2035) $selected_year = (int)date('Y');

$days_in_month    = cal_days_in_month(CAL_GREGORIAN, $selected_month, $selected_year);
$month_start_date = sprintf('%04d-%02d-01', $selected_year, $selected_month);
$month_end_date   = sprintf('%04d-%02d-%02d', $selected_year, $selected_month, $days_in_month);
$month_label      = date('F Y', strtotime($month_start_date));

$prev_month_ts    = strtotime("-1 month", strtotime($month_start_date));
$prev_year        = (int)date('Y', $prev_month_ts);
$prev_month       = (int)date('m', $prev_month_ts);
$prev_month_start = sprintf('%04d-%02d-01', $prev_year, $prev_month);
$prev_month_end   = date('Y-m-t', strtotime($prev_month_start));

$filter_active_only = isset($_GET['active_only']) && $_GET['active_only'] === '1';

// -------------------------------------------------------------------
// 2. FETCH WK JOBS FROM SSR, AOP, AND PMC JATS TABLES
// -------------------------------------------------------------------
$ssr_jobs = [];
$chk_ssr = $mysqli->query("SHOW TABLES LIKE 'wk_jats_jobs'");
if ($chk_ssr && $chk_ssr->num_rows > 0) {
    $res = $mysqli->query("SELECT id, rec_date, journal_name, pages, status, des_date, process_type,
                                  image_user, xml_medium_user, xml_complex_user, xml_qc_user,
                                  ocr_user, ocr_qc_user, doaj_user, doaj_qc_user
                           FROM wk_jats_jobs WHERE is_deleted = 0");
    if ($res) $ssr_jobs = $res->fetch_all(MYSQLI_ASSOC);
}

$aop_jobs = [];
$chk_aop = $mysqli->query("SHOW TABLES LIKE 'wk_aop_jobs'");
if ($chk_aop && $chk_aop->num_rows > 0) {
    $res = $mysqli->query("SELECT id, rec_date, journal_name, pages, status, des_date,
                                  image_user, aop_user, aop_qc_user
                           FROM wk_aop_jobs WHERE is_deleted = 0");
    if ($res) $aop_jobs = $res->fetch_all(MYSQLI_ASSOC);
}

$pmc_jobs = [];
$chk_pmc = $mysqli->query("SHOW TABLES LIKE 'wk_pmc_jats_jobs'");
if ($chk_pmc && $chk_pmc->num_rows > 0) {
    $res = $mysqli->query("SELECT id, rec_date, journal_name, pages, status, pmc_sent_date,
                                  table_medium_user, table_complex_user, table_qc_user,
                                  pmc_jats_user, pmc_jats_complex_user, pmc_jats_qc_user
                           FROM wk_pmc_jats_jobs WHERE is_deleted = 0");
    if ($res) $pmc_jobs = $res->fetch_all(MYSQLI_ASSOC);
}

// -------------------------------------------------------------------
// 3. AGGREGATE CALCULATIONS (5 WK PROCESSES)
// -------------------------------------------------------------------
$wk_cats = ['ssr_jats', 'doaj', 'ocr_jats', 'aop_jats', 'pmc_jats'];

$daily_data = [];
for ($d = 1; $d <= $days_in_month; $d++) {
    $dt_str = sprintf('%04d-%02d-%02d', $selected_year, $selected_month, $d);
    $rowInit = [
        'day'             => $d,
        'date_str'        => $dt_str,
        'date_label'      => date('d-M', strtotime($dt_str)),
        'day_name'        => date('D', strtotime($dt_str)),
        'is_weekend'      => in_array(date('N', strtotime($dt_str)), [6, 7]),
        'has_activity'    => false,
        'total_in'        => 0,
        'total_out'       => 0,
        'closing_backlog' => 0,
    ];
    foreach ($wk_cats as $cat) {
        $rowInit[$cat . '_in']          = 0;
        $rowInit[$cat . '_out']         = 0;
        $rowInit[$cat . '_in_clients']  = [];
        $rowInit[$cat . '_out_clients'] = [];
        $rowInit[$cat . '_pending']     = 0;
    }
    $daily_data[$dt_str] = $rowInit;
}

$opening_backlog    = 0;
$total_input_month  = 0;
$total_output_month = 0;

$process_opening = array_fill_keys($wk_cats, 0);
$process_totals  = [];
foreach ($wk_cats as $cat) {
    $process_totals[$cat] = ['in' => 0, 'out' => 0];
}

// Helper to record one process entry into Opening / Daily I/P / Daily O/P
$recordEntry = function($cat, $qty, $rec_day, $comp_dt, $is_comp, $status_low, $journal) use (
    &$daily_data, &$opening_backlog, &$process_opening, &$process_totals,
    &$total_input_month, &$total_output_month,
    $prev_month_start, $prev_month_end, $month_start_date
) {
    if ($qty <= 0) return;

    // 1. Dynamic Opening Backlog from prior month
    if (!empty($rec_day) && $rec_day >= $prev_month_start && $rec_day <= $prev_month_end) {
        $is_pending_status = !in_array($status_low, ['completed', 'uploaded', 'despatched', 'done'], true);
        $completed_before_month = ($is_comp && !empty($comp_dt) && $comp_dt < $month_start_date);
        if (($is_pending_status || !$is_comp) && !$completed_before_month) {
            $opening_backlog += $qty;
            $process_opening[$cat] += $qty;
        }
    }

    // 2. Current month Daily Input (I/P = rec_date)
    if (!empty($rec_day) && isset($daily_data[$rec_day])) {
        $daily_data[$rec_day][$cat . '_in'] += $qty;
        $daily_data[$rec_day]['total_in']   += $qty;
        $daily_data[$rec_day]['has_activity'] = true;
        if ($journal !== '') {
            $daily_data[$rec_day][$cat . '_in_clients'][$journal] = true;
        }
        $process_totals[$cat]['in'] += $qty;
        $total_input_month          += $qty;
    }

    // 3. Current month Daily Output (O/P = completed/despatched date)
    if ($is_comp && !empty($comp_dt) && isset($daily_data[$comp_dt])) {
        $daily_data[$comp_dt][$cat . '_out'] += $qty;
        $daily_data[$comp_dt]['total_out']   += $qty;
        $daily_data[$comp_dt]['has_activity'] = true;
        if ($journal !== '') {
            $daily_data[$comp_dt][$cat . '_out_clients'][$journal] = true;
        }
        $process_totals[$cat]['out'] += $qty;
        $total_output_month          += $qty;
    }
};

// A) SSR JATS, DOAJ, OCR-JATS from wk_jats_jobs (strictly separated by process_type)
foreach ($ssr_jobs as $job) {
    $qty        = (int)($job['pages'] ?? 0);
    if ($qty <= 0) continue;
    $rec_day    = parseToDateStr($job['rec_date'] ?? '');
    $des_day    = parseToDateStr($job['des_date'] ?? '');
    $status_low = strtolower(trim((string)($job['status'] ?? '')));
    $journal    = trim((string)($job['journal_name'] ?? ''));
    $ptype      = strtoupper(trim((string)($job['process_type'] ?? '')));

    $ssr_all_done = wkSumAreStagesDone($job, [
        'image_user', 'xml_medium_user', 'xml_complex_user', 'xml_qc_user',
        'ocr_user', 'ocr_qc_user', 'doaj_user', 'doaj_qc_user'
    ]);
    $is_status_done = in_array($status_low, ['completed', 'uploaded', 'despatched'], true);

    if (strpos($ptype, 'DOAJ') !== false) {
        // DOAJ process entry -> only DOAJ column
        $doaj_done = wkSumAreStagesDone($job, ['doaj_user', 'doaj_qc_user']);
        $doaj_comp = ($doaj_done || $ssr_all_done || $is_status_done);
        $doaj_dt   = $doaj_comp ? ($des_day ?: $rec_day) : '';
        $recordEntry('doaj', $qty, $rec_day, $doaj_dt, $doaj_comp, $status_low, $journal);
    } elseif (strpos($ptype, 'OCR') !== false) {
        // OCR process entry -> only OCR-JATS column
        $ocr_done = wkSumAreStagesDone($job, ['ocr_user', 'ocr_qc_user']);
        $ocr_comp = ($ocr_done || $ssr_all_done || $is_status_done);
        $ocr_dt   = $ocr_comp ? ($des_day ?: $rec_day) : '';
        $recordEntry('ocr_jats', $qty, $rec_day, $ocr_dt, $ocr_comp, $status_low, $journal);
    } else {
        // SSR / SSR JATS / JATS entry -> only SSR JATS column
        $ssr_comp = ($ssr_all_done || $is_status_done);
        $ssr_dt   = $ssr_comp ? ($des_day ?: $rec_day) : '';
        $recordEntry('ssr_jats', $qty, $rec_day, $ssr_dt, $ssr_comp, $status_low, $journal);
    }
}

// B) AOP-JATS from wk_aop_jobs
foreach ($aop_jobs as $job) {
    $qty        = (int)($job['pages'] ?? 0);
    if ($qty <= 0) continue;
    $rec_day    = parseToDateStr($job['rec_date'] ?? '');
    $des_day    = parseToDateStr($job['des_date'] ?? '');
    $status_low = strtolower(trim((string)($job['status'] ?? '')));
    $journal    = trim((string)($job['journal_name'] ?? ''));

    $aop_done = wkSumAreStagesDone($job, ['image_user', 'aop_user', 'aop_qc_user']);
    $aop_comp = ($aop_done || in_array($status_low, ['completed', 'uploaded', 'despatched'], true));
    $aop_dt   = $aop_comp ? ($des_day ?: $rec_day) : '';
    $recordEntry('aop_jats', $qty, $rec_day, $aop_dt, $aop_comp, $status_low, $journal);
}

// C) PMC-JATS from wk_pmc_jats_jobs
foreach ($pmc_jobs as $job) {
    $qty        = (int)($job['pages'] ?? 0);
    if ($qty <= 0) continue;
    $rec_day    = parseToDateStr($job['rec_date'] ?? '');
    $pmc_day    = parseToDateStr($job['pmc_sent_date'] ?? '');
    $status_low = strtolower(trim((string)($job['status'] ?? '')));
    $journal    = trim((string)($job['journal_name'] ?? ''));

    $pmc_done = wkSumAreStagesDone($job, [
        'table_medium_user', 'table_complex_user', 'table_qc_user',
        'pmc_jats_user', 'pmc_jats_complex_user', 'pmc_jats_qc_user'
    ], ['no Table']);
    $pmc_comp = ($pmc_done || ($pmc_day !== '' && in_array($status_low, ['completed', 'uploaded', 'despatched', 'done'], true)));
    $pmc_dt   = $pmc_comp ? ($pmc_day ?: $rec_day) : '';
    $recordEntry('pmc_jats', $qty, $rec_day, $pmc_dt, $pmc_comp, $status_low, $journal);
}

// Running Closing Backlog & Category-wise Cumulative Pending
$running_backlog = $opening_backlog;
$running_cat     = $process_opening;

foreach ($daily_data as $dt_str => &$day_row) {
    $running_backlog = $running_backlog + $day_row['total_in'] - $day_row['total_out'];
    $day_row['closing_backlog'] = $running_backlog;
    foreach ($wk_cats as $cat) {
        $running_cat[$cat] = $running_cat[$cat] + $day_row[$cat . '_in'] - $day_row[$cat . '_out'];
        $day_row[$cat . '_pending'] = $running_cat[$cat];
    }
}
unset($day_row);

$closing_backlog = $opening_backlog + $total_input_month - $total_output_month;
// Only yellow-highlighted processes (SSR JATS, DOAJ, OCR-JATS) count toward Monthly Target / Achievement
$monthly_achievement = $process_totals['ssr_jats']['out'] + $process_totals['doaj']['out'] + $process_totals['ocr_jats']['out'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>WK Summary - Team Production - Tapasi ERP</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../custom_style.css?v=<?= file_exists(__DIR__ . '/../custom_style.css') ? filemtime(__DIR__ . '/../custom_style.css') : 1 ?>">

    <style>
        :root {
            --uq-header-bg: #5e6b77;
            --uq-border: #dee2e6;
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
            padding: 15px 3%;
        }
        .filter-banner {
            background-color: var(--uq-header-bg);
            border-radius: 12px;
            padding: 14px 20px;
            color: #ffffff;
            box-shadow: 0 4px 14px rgba(0,0,0,0.08);
            margin-bottom: 20px;
        }
        .filter-banner select, .filter-banner input {
            font-size: 12.5px;
            height: 34px;
            border-radius: 6px;
        }
        .table-card {
            background: #ffffff;
            border-radius: 8px;
            box-shadow: 0 1px 10px rgba(0,0,0,0.05);
            border: 1px solid #dee2e6;
            overflow: hidden;
            margin-bottom: 25px;
        }
        .table-card-header {
            padding: 12px 18px;
            background: #ffffff;
            border-bottom: 1px solid #dee2e6;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .table-responsive-custom, .table-responsive {
            max-height: 65vh;
            overflow-y: auto !important;
            overflow-x: auto !important;
            scrollbar-color: #6c757d #f1f1f1 !important;
            scrollbar-width: thin !important;
        }
        .sheet-table, .uq-style-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            font-size: 12.5px;
        }
        .sheet-table thead th, .uq-style-table thead th, .table th {
            background-color: #5e6b77 !important;
            color: #ffffff !important;
            font-weight: 600 !important;
            font-size: 12.5px !important;
            padding: 8px 10px !important;
            white-space: nowrap !important;
            position: sticky !important;
            top: 0 !important;
            z-index: 20 !important;
            text-align: center !important;
            border-top: 1px solid #dee2e6 !important;
            border-right: 1px solid #dee2e6 !important;
            border-bottom: 1px solid #dee2e6 !important;
        }
        .sheet-table thead tr.sub-header th, .uq-style-table thead tr.sub-header th {
            background-color: #5e6b77 !important;
            color: #ffffff !important;
            font-size: 11.5px !important;
            top: 36px !important;
            z-index: 19 !important;
        }
        .sheet-table tbody td, .uq-style-table tbody td, .table td {
            vertical-align: middle !important;
            text-align: center !important;
            border-bottom: 1px solid #dee2e6 !important;
            border-right: 1px solid #dee2e6 !important;
            padding: 6px 10px !important;
            white-space: nowrap !important;
            font-size: 12.5px !important;
            transition: background-color 0.15s ease;
        }
        .sheet-table thead th:first-child, .sheet-table tbody td:first-child,
        .uq-style-table thead th:first-child, .uq-style-table tbody td:first-child {
            border-left: 1px solid #dee2e6 !important;
        }
        .sheet-table tbody tr:not(.week-total-row):not(.month-total-row):not(.wk-highlight-row):nth-child(even) td,
        .uq-style-table tbody tr:not(.week-row-styled):not(.month-row-styled):not(.wk-highlight-row):nth-child(even) td {
            background-color: #f2f4f6 !important;
        }
        .sheet-table tbody tr:not(.week-total-row):not(.month-total-row):not(.wk-highlight-row):nth-child(odd) td,
        .uq-style-table tbody tr:not(.week-row-styled):not(.month-row-styled):not(.wk-highlight-row):nth-child(odd) td {
            background-color: #ffffff !important;
        }
        .uq-style-table tbody tr.wk-highlight-row td {
            background-color: #ffff00 !important;
            color: #111827 !important;
            font-weight: 700 !important;
        }
        .sheet-table tbody tr:not(.month-total-row):not(.wk-highlight-row):hover td,
        .uq-style-table tbody tr:not(.month-row-styled):not(.wk-highlight-row):hover td {
            background-color: #e9ecef !important;
        }
        .date-col {
            font-weight: 600;
            text-align: left !important;
            padding-left: 14px !important;
            position: sticky !important;
            left: 0 !important;
            z-index: 10 !important;
            border-right: 1px solid #dee2e6 !important;
        }
        .sheet-table tbody tr:not(.week-total-row):not(.month-total-row):nth-child(even) .date-col { background-color: #f2f4f6 !important; }
        .sheet-table tbody tr:not(.week-total-row):not(.month-total-row):nth-child(odd) .date-col { background-color: #ffffff !important; }
        .sheet-table tbody tr:not(.month-total-row):hover .date-col { background-color: #e9ecef !important; }
        .sheet-table tbody tr.week-total-row td, .uq-style-table tbody tr.week-row-styled td {
            background-color: #f0f3f6 !important;
            font-weight: 700 !important;
            color: #2c3e50 !important;
        }
        .sheet-table tbody tr.month-total-row, .uq-style-table tbody tr.month-row-styled {
            position: sticky !important;
            bottom: 0 !important;
            z-index: 25 !important;
        }
        .sheet-table tbody tr.month-total-row td, .uq-style-table tbody tr.month-row-styled td {
            background-color: #dbeafe !important;
            color: #0f172a !important;
            font-weight: 800 !important;
            font-size: 13px !important;
            border-top: 2px solid #93c5fd !important;
            border-bottom: 2px solid #93c5fd !important;
        }
        .sheet-table tbody tr.month-total-row .date-col {
            background-color: #dbeafe !important;
            color: #1e40af !important;
            z-index: 26 !important;
        }
        .nav-pills-custom .nav-link {
            border-radius: 8px;
            color: #64748b;
            font-weight: 600;
            padding: 7px 16px;
            margin-right: 6px;
            transition: all 0.2s;
            border: 1px solid transparent;
        }
        .nav-pills-custom .nav-link:hover { background: #f1f5f9; color: #334155; }
        .nav-pills-custom .nav-link.active {
            background: #5e6b77;
            color: #ffffff;
            box-shadow: 0 2px 8px rgba(94, 107, 119, 0.35);
        }
        html body .sys-kpi-card.kpi-emerald { background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%) !important; }
        html body .sys-kpi-card.kpi-indigo  { background: linear-gradient(135deg, #eef2ff 0%, #e0e7ff 100%) !important; }
        html body .sys-kpi-card.kpi-blue    { background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%) !important; }
        html body .sys-kpi-card.kpi-amber   { background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%) !important; }
        .uq-client-tooltip.tooltip { --bs-tooltip-opacity: 1; }
        .uq-client-tooltip .tooltip-inner {
            background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%) !important;
            color: #1e3a8a !important;
            border: 1px solid #93c5fd !important;
            font-weight: 600 !important;
            font-size: 12px !important;
            padding: 6px 12px !important;
            border-radius: 8px !important;
        }
    </style>
</head>
<body>
    <?php require 'header.php'; ?>

    <div class="main-content">
        <!-- TOP BANNER WITH MONTH PICKER & ACTIONS -->
        <div class="filter-banner">
            <div class="row align-items-center g-3">
                <div class="col-md-5">
                    <div class="d-flex align-items-center">
                        <div class="bg-white bg-opacity-10 p-2 rounded-3 me-3">
                            <i class="fas fa-chart-line fa-lg"></i>
                        </div>
                        <div>
                            <h4 class="fw-bold mb-0 text-white" style="letter-spacing: 0.5px;">
                                WK SUMMARY – <?= strtoupper($month_label) ?>
                            </h4>
                        </div>
                    </div>
                </div>
                <div class="col-md-7">
                    <form method="GET" class="d-flex flex-wrap align-items-center justify-content-md-end gap-2">
                        <a href="?year=<?= $prev_year ?>&month=<?= $prev_month ?><?= $filter_active_only ? '&active_only=1' : '' ?>" class="btn btn-sm btn-outline-light" title="Previous Month">
                            <i class="fas fa-chevron-left"></i>
                        </a>
                        <select name="month" class="form-select form-select-sm bg-white text-dark w-auto">
                            <?php for ($m = 1; $m <= 12; $m++): ?>
                                <option value="<?= $m ?>" <?= $selected_month === $m ? 'selected' : '' ?>>
                                    <?= date('F', mktime(0, 0, 0, $m, 10)) ?>
                                </option>
                            <?php endfor; ?>
                        </select>
                        <select name="year" class="form-select form-select-sm bg-white text-dark w-auto">
                            <?php for ($y = 2024; $y <= 2030; $y++): ?>
                                <option value="<?= $y ?>" <?= $selected_year === $y ? 'selected' : '' ?>><?= $y ?></option>
                            <?php endfor; ?>
                        </select>
                        <button type="submit" class="btn btn-sm btn-primary fw-bold text-white shadow-sm" style="background-color: #0d6efd; border-color: #0d6efd;">
                            <i class="fas fa-filter me-1"></i> Apply Filters
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- TOP 4 STAT CARDS -->
        <div class="row g-3 mb-4">
            <div class="col-lg-3 col-sm-6">
                <div class="sys-kpi-card kpi-emerald">
                    <div class="sys-kpi-icon"><i class="fas fa-trophy"></i></div>
                    <div class="sys-kpi-body">
                        <div class="sys-kpi-label">Monthly Achievement</div>
                        <div class="sys-kpi-value"><?= number_format($monthly_achievement) ?></div>
                        <div class="sys-kpi-sub">SSR JATS + DOAJ + OCR-JATS</div>
                    </div>
                </div>
            </div>
            <div class="col-lg-3 col-sm-6">
                <div class="sys-kpi-card kpi-indigo">
                    <div class="sys-kpi-icon"><i class="fas fa-hourglass-start"></i></div>
                    <div class="sys-kpi-body">
                        <div class="sys-kpi-label">Opening Backlog</div>
                        <div class="sys-kpi-value"><?= number_format($opening_backlog) ?></div>
                        <div class="sys-kpi-sub">Prior Month</div>
                    </div>
                </div>
            </div>
            <div class="col-lg-3 col-sm-6">
                <div class="sys-kpi-card kpi-blue">
                    <div class="sys-kpi-icon"><i class="fas fa-inbox"></i></div>
                    <div class="sys-kpi-body">
                        <div class="sys-kpi-label">Total Input</div>
                        <div class="sys-kpi-value"><?= number_format($total_input_month) ?></div>
                        <div class="sys-kpi-sub"><?= date('M Y', strtotime($month_start_date)) ?></div>
                    </div>
                </div>
            </div>
            <div class="col-lg-3 col-sm-6">
                <div class="sys-kpi-card kpi-amber">
                    <div class="sys-kpi-icon"><i class="fas fa-flag-checkered"></i></div>
                    <div class="sys-kpi-body">
                        <div class="sys-kpi-label">Closing Backlog</div>
                        <div class="sys-kpi-value"><?= number_format($closing_backlog) ?></div>
                        <div class="sys-kpi-sub">Current Balance</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- SECTION TABS -->
        <div class="mb-3">
            <ul class="nav nav-pills nav-pills-custom" id="summaryTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" id="tab-sheet-btn" data-bs-toggle="pill" data-bs-target="#tab-sheet" type="button" role="tab">
                        <i class="fas fa-table me-1"></i> Daily Input &amp; Output Summary
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="tab-daily-btn" data-bs-toggle="pill" data-bs-target="#tab-daily" type="button" role="tab">
                        <i class="fas fa-calculator me-1"></i> Overall Production Summary
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="tab-target-btn" data-bs-toggle="pill" data-bs-target="#tab-target" type="button" role="tab">
                        <i class="fas fa-bullseye me-1"></i> Target Achievement &amp; Monthly Summary
                    </button>
                </li>
            </ul>
        </div>

        <div class="tab-content" id="summaryTabsContent">
            <!-- TAB 1: DAILY INPUT & OUTPUT SUMMARY -->
            <div class="tab-pane fade show active" id="tab-sheet" role="tabpanel">
                <div class="table-card">
                    <div class="table-card-header">
                        <div>
                            <h6 class="fw-bold mb-0 text-dark">
                                <i class="fas fa-calendar-alt text-secondary me-2"></i> WK Summary – <?= $month_label ?>
                            </h6>
                            <span class="text-muted" style="font-size: 11px;">
                                Opening backlog: <strong class="text-danger"><?= number_format($opening_backlog) ?></strong>
                                <span class="ms-1 text-secondary">(SSR JATS: <?= number_format($process_opening['ssr_jats']) ?>, DOAJ: <?= number_format($process_opening['doaj']) ?>, OCR-JATS: <?= number_format($process_opening['ocr_jats']) ?>, AOP-JATS: <?= number_format($process_opening['aop_jats']) ?>, PMC-JATS: <?= number_format($process_opening['pmc_jats']) ?>)</span>
                            </span>
                        </div>
                        <div>
                            <span class="badge bg-secondary py-1 px-3" style="font-size: 11px;">Monthly Report</span>
                        </div>
                    </div>

                    <div class="table-responsive-custom">
                        <table class="table table-bordered sheet-table mb-0">
                            <thead>
                                <tr>
                                    <th rowspan="2" class="date-col" style="min-width: 120px;">DATE</th>
                                    <th colspan="3" style="border-right: 2px solid #374151;">SSR JATS</th>
                                    <th colspan="3" style="border-right: 2px solid #374151;">DOAJ</th>
                                    <th colspan="3" style="border-right: 2px solid #374151;">OCR-JATS</th>
                                    <th colspan="3" style="border-right: 2px solid #374151;">AOP-JATS</th>
                                    <th colspan="3">PMC-JATS</th>
                                </tr>
                                <tr class="sub-header">
                                    <?php foreach ($wk_cats as $idxCat => $cName):
                                        $br = ($idxCat < count($wk_cats) - 1) ? ' border-right: 2px solid #374151;' : '';
                                    ?>
                                        <th style="min-width: 65px;">I/P</th>
                                        <th style="min-width: 65px;">O/P</th>
                                        <th style="min-width: 65px;<?= $br ?>">PENDING</th>
                                    <?php endforeach; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $grand_totals = [];
                                $week_totals  = [];
                                $week_clients = [];
                                foreach ($wk_cats as $c) {
                                    $grand_totals[$c . '_in']  = 0;
                                    $grand_totals[$c . '_out'] = 0;
                                    $week_totals[$c . '_in']   = 0;
                                    $week_totals[$c . '_out']  = 0;
                                    $week_clients[$c . '_in']  = [];
                                    $week_clients[$c . '_out'] = [];
                                }

                                foreach ($daily_data as $dt => $day_info):
                                    $day_idx = $day_info['day'];
                                    $is_sunday = ($day_info['day_name'] === 'Sun');

                                    foreach ($wk_cats as $c) {
                                        $week_totals[$c . '_in']   += $day_info[$c . '_in'];
                                        $week_totals[$c . '_out']  += $day_info[$c . '_out'];
                                        $grand_totals[$c . '_in']  += $day_info[$c . '_in'];
                                        $grand_totals[$c . '_out'] += $day_info[$c . '_out'];
                                        if (!empty($day_info[$c . '_in_clients']))  $week_clients[$c . '_in']  += $day_info[$c . '_in_clients'];
                                        if (!empty($day_info[$c . '_out_clients'])) $week_clients[$c . '_out'] += $day_info[$c . '_out_clients'];
                                    }

                                    $is_week_end = ($day_info['day_name'] === 'Sat' || $day_idx === $days_in_month);
                                    if ($is_sunday) continue;
                                    if ($filter_active_only && !$day_info['has_activity']) {
                                        if ($is_week_end) {
                                            foreach ($wk_cats as $c) {
                                                $week_totals[$c . '_in'] = 0; $week_totals[$c . '_out'] = 0;
                                                $week_clients[$c . '_in'] = []; $week_clients[$c . '_out'] = [];
                                            }
                                        }
                                        continue;
                                    }
                                ?>
                                    <tr class="<?= $day_info['has_activity'] ? 'row-has-data' : '' ?>">
                                        <td class="date-col">
                                            <?= $day_info['date_label'] ?>
                                            <span class="text-muted" style="font-size: 11px; font-weight: normal;">(<?= $day_info['day_name'] ?>)</span>
                                        </td>
                                        <?php foreach ($wk_cats as $idxCat => $c):
                                            $has_act = ($day_info[$c . '_in'] > 0 || $day_info[$c . '_out'] > 0);
                                            $br = ($idxCat < count($wk_cats) - 1) ? ' style="border-right: 2px solid #dee2e6;"' : '';
                                        ?>
                                            <td<?= journalTitleAttr($day_info[$c . '_in_clients']) ?>><?= fmtVal($day_info[$c . '_in']) ?></td>
                                            <td<?= journalTitleAttr($day_info[$c . '_out_clients']) ?>><?= fmtVal($day_info[$c . '_out']) ?></td>
                                            <td<?= $br ?>><?= fmtPending($day_info[$c . '_pending'], $has_act) ?></td>
                                        <?php endforeach; ?>
                                    </tr>
                                    <?php if ($is_week_end):
                                        $curr_fiscal_w = calculateFiscalWeekNumber($dt);
                                    ?>
                                        <tr class="week-total-row">
                                            <td class="date-col">
                                                <i class="fas fa-calendar-week me-1 text-secondary"></i> Week <?= $curr_fiscal_w ?> Total
                                            </td>
                                            <?php foreach ($wk_cats as $idxCat => $c):
                                                $w_has = ($week_totals[$c . '_in'] > 0 || $week_totals[$c . '_out'] > 0);
                                                $br = ($idxCat < count($wk_cats) - 1) ? ' style="border-right: 2px solid #dee2e6;"' : '';
                                            ?>
                                                <td<?= journalTitleAttr($week_clients[$c . '_in']) ?>><?= fmtVal($week_totals[$c . '_in']) ?></td>
                                                <td<?= journalTitleAttr($week_clients[$c . '_out']) ?>><?= fmtVal($week_totals[$c . '_out']) ?></td>
                                                <td<?= $br ?>><?= fmtPending($day_info[$c . '_pending'], $w_has) ?></td>
                                            <?php endforeach; ?>
                                        </tr>
                                    <?php
                                        foreach ($wk_cats as $c) {
                                            $week_totals[$c . '_in'] = 0; $week_totals[$c . '_out'] = 0;
                                            $week_clients[$c . '_in'] = []; $week_clients[$c . '_out'] = [];
                                        }
                                    endif;
                                endforeach; ?>
                                <tr class="month-total-row">
                                    <td class="date-col"><i class="fas fa-award me-1"></i> Month Total</td>
                                    <?php foreach ($wk_cats as $idxCat => $c):
                                        $m_pend = $process_opening[$c] + $grand_totals[$c . '_in'] - $grand_totals[$c . '_out'];
                                        $br = ($idxCat < count($wk_cats) - 1) ? ' style="border-right: 2px solid #93c5fd;"' : '';
                                    ?>
                                        <td><?= number_format($grand_totals[$c . '_in']) ?></td>
                                        <td><?= number_format($grand_totals[$c . '_out']) ?></td>
                                        <td<?= $br ?>><?= number_format($m_pend) ?></td>
                                    <?php endforeach; ?>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- TAB 2: OVERALL PRODUCTION SUMMARY -->
            <div class="tab-pane fade" id="tab-daily" role="tabpanel">
                <div class="row">
                    <div class="col-lg-8 mx-auto">
                        <div class="table-card shadow-sm border">
                            <div class="table-card-header bg-light">
                                <h6 class="fw-bold mb-0 text-dark">
                                    <i class="fas fa-calendar-day text-secondary me-2"></i> Overall Production Summary
                                </h6>
                            </div>
                            <div class="table-responsive-custom" style="max-height: 65vh;">
                                <table class="table table-bordered mb-0 text-center uq-style-table align-middle">
                                    <thead>
                                        <tr>
                                            <th class="text-start ps-3" style="min-width: 140px;">DATE</th>
                                            <th style="min-width: 110px;">TOTAL I/P</th>
                                            <th style="min-width: 110px;">TOTAL O/P</th>
                                            <th style="min-width: 130px;">CLOSING BACKLOG</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr class="table-light fw-bold" style="background-color: #f8fafc;">
                                            <td class="text-start ps-3 text-secondary">
                                                <i class="fas fa-hourglass-start me-1 text-muted"></i> Opening
                                            </td>
                                            <td class="text-muted">—</td>
                                            <td class="text-muted">—</td>
                                            <td class="fw-bold fs-6 text-dark"><?= number_format($opening_backlog) ?></td>
                                        </tr>
                                        <?php
                                        $w_inp = 0; $w_out = 0;
                                        $tot_day_in = 0; $tot_day_out = 0;
                                        foreach ($daily_data as $dt => $day_info):
                                            $day_num = $day_info['day'];
                                            $is_sunday = ($day_info['day_name'] === 'Sun');
                                            $w_inp += $day_info['total_in'];
                                            $w_out += $day_info['total_out'];
                                            $tot_day_in += $day_info['total_in'];
                                            $tot_day_out += $day_info['total_out'];
                                            $is_week_end = ($day_info['day_name'] === 'Sat' || $day_num === $days_in_month);
                                            if ($is_sunday) continue;
                                        ?>
                                            <tr class="<?= $day_info['has_activity'] ? 'row-has-data' : '' ?>">
                                                <td class="text-start ps-3 font-monospace">
                                                    <?= $day_info['date_label'] ?>
                                                    <span class="text-muted small">(<?= $day_info['day_name'] ?>)</span>
                                                </td>
                                                <td><?= fmtVal($day_info['total_in']) ?></td>
                                                <td><?= fmtVal($day_info['total_out']) ?></td>
                                                <td class="fw-bold <?= $day_info['closing_backlog'] > 0 ? 'text-dark' : 'text-success' ?>">
                                                    <?= number_format($day_info['closing_backlog']) ?>
                                                </td>
                                            </tr>
                                            <?php if ($is_week_end):
                                                $curr_fiscal_w = calculateFiscalWeekNumber($dt);
                                            ?>
                                                <tr class="week-row-styled">
                                                    <td class="text-start ps-3">
                                                        <i class="fas fa-calendar-week me-2 text-secondary"></i> Week <?= $curr_fiscal_w ?> Total
                                                    </td>
                                                    <td><?= number_format($w_inp) ?></td>
                                                    <td><?= number_format($w_out) ?></td>
                                                    <td><?= number_format($day_info['closing_backlog']) ?></td>
                                                </tr>
                                            <?php
                                                $w_inp = 0; $w_out = 0;
                                            endif;
                                        endforeach; ?>
                                        <tr class="month-row-styled">
                                            <td class="text-start ps-3"><i class="fas fa-award me-2"></i> Month Total</td>
                                            <td><?= number_format($tot_day_in) ?></td>
                                            <td><?= number_format($tot_day_out) ?></td>
                                            <td><?= number_format($closing_backlog) ?></td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- TAB 3: TARGET ACHIEVEMENT & MONTHLY SUMMARY -->
            <div class="tab-pane fade" id="tab-target" role="tabpanel">
                <div class="row g-4">
                    <div class="col-lg-6">
                        <div class="table-card h-100">
                            <div class="table-card-header">
                                <h6 class="fw-bold mb-0 text-dark">
                                    <i class="fas fa-layer-group text-secondary me-2"></i> Category-wise Process Summary
                                </h6>
                                <span class="badge bg-warning text-dark">Highlighted = Monthly Target</span>
                            </div>
                            <div class="p-3">
                                <table class="table table-bordered mb-0 text-center align-middle uq-style-table" style="font-size: 12.5px;">
                                    <thead>
                                        <tr>
                                            <th class="text-start ps-3">PROCESS</th>
                                            <th>TOTAL I/P</th>
                                            <th>TOTAL O/P</th>
                                            <th>CLOSING PENDING</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        $catDisplay = [
                                            ['key' => 'ssr_jats', 'label' => 'SSR JATS', 'hl' => true],
                                            ['key' => 'doaj',     'label' => 'DOAJ',     'hl' => true],
                                            ['key' => 'ocr_jats', 'label' => 'OCR-JATS', 'hl' => true],
                                            ['key' => 'aop_jats', 'label' => 'AOP',      'hl' => false],
                                            ['key' => 'pmc_jats', 'label' => 'PMC JATS', 'hl' => false],
                                        ];
                                        foreach ($catDisplay as $cd):
                                            $k = $cd['key'];
                                            $pend = $process_opening[$k] + $process_totals[$k]['in'] - $process_totals[$k]['out'];
                                        ?>
                                        <tr class="<?= $cd['hl'] ? 'wk-highlight-row' : '' ?>">
                                            <td class="text-start ps-3 fw-bold"><?= h($cd['label']) ?></td>
                                            <td><?= number_format($process_totals[$k]['in']) ?></td>
                                            <td class="<?= $cd['hl'] ? '' : 'text-success' ?> fw-bold"><?= number_format($process_totals[$k]['out']) ?></td>
                                            <td class="fw-bold"><?= number_format($pend) ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                        <tr class="table-light fw-bold fs-6">
                                            <td class="text-start ps-3 text-dark">Team Total</td>
                                            <td><?= number_format($total_input_month) ?></td>
                                            <td class="text-success"><?= number_format($total_output_month) ?></td>
                                            <td class="text-danger"><?= number_format($closing_backlog) ?></td>
                                        </tr>
                                    </tbody>
                                </table>
                                <div class="text-muted mt-2" style="font-size: 11.5px;">
                                    <i class="fas fa-info-circle text-warning me-1"></i> The highlighted pages (<strong>SSR JATS, DOAJ, OCR-JATS</strong>) only are added to the Monthly Target.
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-6">
                        <div class="table-card h-100">
                            <div class="table-card-header">
                                <h6 class="fw-bold mb-0 text-dark">
                                    <i class="fas fa-medal text-secondary me-2"></i> Target Achievement Summary
                                </h6>
                                <span class="badge bg-success">Performance</span>
                            </div>
                            <div class="p-4">
                                <h5 class="fw-bold text-dark mb-1"><?= $month_label ?> – Production Target</h5>
                                <div class="text-success fw-bold my-3" style="font-size: 38px; line-height: 1;">
                                    <?= number_format($monthly_achievement) ?> <span style="font-size: 18px; font-weight: normal; color: #64748b;">Pages</span>
                                </div>
                                <table class="table table-bordered text-center mb-0 uq-style-table">
                                    <thead>
                                        <tr>
                                            <th class="text-start ps-3">PROCESS (MONTHLY TARGET)</th>
                                            <th class="text-end pe-3">UPLOADED PAGES</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr class="wk-highlight-row">
                                            <td class="text-start ps-3">SSR JATS</td>
                                            <td class="text-end pe-3 fw-bold"><?= number_format($process_totals['ssr_jats']['out']) ?></td>
                                        </tr>
                                        <tr class="wk-highlight-row">
                                            <td class="text-start ps-3">DOAJ</td>
                                            <td class="text-end pe-3 fw-bold"><?= number_format($process_totals['doaj']['out']) ?></td>
                                        </tr>
                                        <tr class="wk-highlight-row">
                                            <td class="text-start ps-3">OCR-JATS</td>
                                            <td class="text-end pe-3 fw-bold"><?= number_format($process_totals['ocr_jats']['out']) ?></td>
                                        </tr>
                                        <tr class="table-success fw-bold">
                                            <td class="text-start ps-3">Total Achievement</td>
                                            <td class="text-end pe-3 text-success fs-6"><?= number_format($monthly_achievement) ?></td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            let hash = window.location.hash;
            if (hash) {
                let triggerEl = document.querySelector('button[data-bs-target="' + hash + '"]');
                if (triggerEl) new bootstrap.Tab(triggerEl).show();
            }
            if (typeof bootstrap !== 'undefined' && bootstrap.Tooltip) {
                document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(function(el) {
                    new bootstrap.Tooltip(el);
                });
            }
        });
    </script>
</body>
</html>
