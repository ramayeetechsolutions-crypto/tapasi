<?php
date_default_timezone_set('Asia/Kolkata');
// Start a session if one is not already active
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require 'db.php';
$mysqli->query("SET time_zone = '+05:30'");
require_once __DIR__ . '/../includes/uq_time_tracking_helper.php';
uq_ensure_time_logs_table($mysqli);

$active_uq_tab = (($_GET['tab'] ?? '') === 'time_tracking') ? 'time_tracking' : 'uq_process';
$tt_filters = [
    'q'           => trim($_GET['tt_q'] ?? ''),
    'emp'         => trim($_GET['tt_emp'] ?? ''),
    'proc'        => trim($_GET['tt_proc'] ?? ''),
    'from'        => trim($_GET['tt_from'] ?? ''),
    'to'          => trim($_GET['tt_to'] ?? ''),
    'active_only' => trim($_GET['tt_active'] ?? ''),
];

if (isset($_GET['export_time_tracking']) && $_GET['export_time_tracking'] == '1') {
    require_once __DIR__ . '/../includes/master_excel_helper.php';
    $exp_emp_lookup = [];
    $exp_emp_res = $mysqli->query("SELECT employee_username, employee_name FROM employee_master");
    if ($exp_emp_res) {
        while ($er = $exp_emp_res->fetch_assoc()) {
            $exp_emp_lookup[trim($er['employee_username'])] = trim($er['employee_name']);
        }
    }
    $tt_proc_cols = uq_tracking_process_columns();
    $tt_jobs = uq_fetch_job_wise_time_tracking($mysqli, $tt_filters, $exp_emp_lookup);

    $excel_headers = ['S.No', 'Rec Date (Time)', 'Client Name', 'Journal / Issue', 'No.of Article'];
    foreach ($tt_proc_cols as $meta) {
        $excel_headers[] = $meta['label'];
        $excel_headers[] = $meta['label'] . ' (Member / Start / End)';
    }

    $excel_rows = [];
    foreach ($tt_jobs as $idx => $job) {
        $rec_disp = !empty($job['rec_date']) ? date('d-M-Y H:i', strtotime($job['rec_date'])) : '-';
        $row_arr = [
            $idx + 1,
            $rec_disp,
            $job['client_name'],
            $job['journal_issue'],
            $job['articles'],
        ];
        foreach ($tt_proc_cols as $field => $meta) {
            $pdata = $job['processes'][$field] ?? ['is_na' => true, 'display' => 'N/A', 'members' => []];
            $row_arr[] = $pdata['display'];
            if ($pdata['is_na']) {
                $row_arr[] = 'N/A';
            } elseif (empty($pdata['members'])) {
                $row_arr[] = 'Unassigned';
            } else {
                $lines = [];
                foreach ($pdata['members'] as $m) {
                    $st_disp = !empty($m['in_time']) ? date('d-m-Y h:i A', strtotime($m['in_time'])) : 'Not Started';
                    $en_disp = !empty($m['out_time'])
                        ? date('d-m-Y h:i A', strtotime($m['out_time']))
                        : ($m['status'] === 'Assigned' ? '-' : $m['status']);
                    $lines[] = $m['name'] . ' (' . $m['username'] . ') | Start: ' . $st_disp . ' | End: ' . $en_disp;
                }
                $row_arr[] = implode("\n", $lines);
            }
        }
        $excel_rows[] = $row_arr;
    }
    tapasi_output_excel_xls(
        'member_wise_process_time_tracking_' . date('Ymd') . '.xls',
        $excel_headers,
        $excel_rows
    );
}

$_rec_col = $mysqli->query("SHOW COLUMNS FROM unique_xml_jobs LIKE 'rec_date'");
if ($_rec_col && ($_rec_row = $_rec_col->fetch_assoc()) && strtolower($_rec_row['Type']) === 'date') {
    $mysqli->query("ALTER TABLE unique_xml_jobs MODIFY COLUMN `rec_date` DATETIME NULL");
}

foreach ([
    'path' => 'TEXT NULL',
    'image_path' => 'TEXT NULL',
    'table_medium_user' => 'VARCHAR(255) NULL DEFAULT NULL',
    'table_complex_user' => 'VARCHAR(255) NULL DEFAULT NULL',
    'table_qc_user' => 'VARCHAR(255) NULL DEFAULT NULL',
    'xml_medium_user' => 'VARCHAR(255) NULL DEFAULT NULL',
    'xml_complex_user' => 'VARCHAR(255) NULL DEFAULT NULL',
    'xml_qc_user' => 'VARCHAR(255) NULL DEFAULT NULL',
    'doaj_pubmed_biblat_user' => 'VARCHAR(255) NULL DEFAULT NULL',
    'html_qc_user' => 'VARCHAR(255) NULL DEFAULT NULL',
] as $_col => $_def) {
    $_chk = $mysqli->query("SHOW COLUMNS FROM unique_xml_jobs LIKE '$_col'");
    if ($_chk && $_chk->num_rows === 0) {
        $mysqli->query("ALTER TABLE unique_xml_jobs ADD COLUMN `$_col` $_def");
    }
}

$emp_lookup = [];
$emp_res = $mysqli->query("SELECT employee_username, employee_name FROM employee_master");
if($emp_res) {
    while($r = $emp_res->fetch_assoc()) {
        $emp_lookup[trim($r['employee_username'])] = trim($r['employee_name']);
    }
}
// -------------------------------------------------------------------
// SAMPLE EXCEL DOWNLOAD FOR UQ PROCESS IMPORT
// -------------------------------------------------------------------
if (isset($_GET['action']) && $_GET['action'] === 'download_sample') {
    header("Content-Type: application/vnd.ms-excel; charset=utf-8");
    header("Content-Disposition: attachment; filename=\"Sample_UQ_Process_Import.xls\"");
    header("Pragma: no-cache");
    header("Expires: 0");

    echo '<html xmlns:x="urn:schemas-microsoft-com:office:excel">';
    echo '<head><meta http-equiv="content-type" content="text/plain; charset=UTF-8"/></head>';
    echo '<body>';
    echo '<table border="1" style="font-family: Calibri, sans-serif; font-size: 11pt;">';
    echo '<tr style="background-color: #bcbcbc; font-weight: bold; text-align: center;">';

    $headers = [
        'Rec Date (YYYY-MM-DD HH:MM)', 'Client Name', 'Mail Subject', 'Journal / Issue', 'Path',
        'No. of Articles', 'NLM', 'JATS', 'Clockss', 'Scielo', 'EBSCO', 'PubMed', 'Biblat', 'DOAJ',
        'HTML', 'New HTML', 'Direct HTML', 'TAT to Client (YYYY-MM-DD)', 'Job Status', 'Remarks'
    ];
    foreach ($headers as $colHeader) {
        echo '<th>' . htmlspecialchars($colHeader, ENT_QUOTES, 'UTF-8') . '</th>';
    }
    echo '</tr>';

    echo '<tr style="text-align: center;">';
    echo '<td>' . date('Y-m-d H:i') . '</td><td>BJBMS_Bosnia</td><td>Sample Mail Subject</td><td>Issue 01</td><td>/path/to/files</td>';
    echo '<td>10</td><td>10</td><td></td><td></td><td></td><td></td><td></td><td></td><td></td>';
    echo '<td></td><td></td><td></td><td>' . date('Y-m-d', strtotime('+2 days')) . '</td><td>In-Process</td><td>Sample remarks</td>';
    echo '</tr>';

    echo '</table></body></html>';
    exit;
}

function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES); }

function formatDateTime($datetime, $format = 'd-m-Y') {
    if (empty($datetime) || $datetime == '0000-00-00 00:00:00' || $datetime == '0000-00-00') {
        return '—';
    }
    $dateObj = DateTime::createFromFormat('Y-m-d H:i:s', $datetime);
    if (!$dateObj) {
        $dateObj = DateTime::createFromFormat('Y-m-d', $datetime);
    }
    if (!$dateObj) {
        $timestamp = strtotime($datetime);
        if ($timestamp !== false) {
            $dateObj = new DateTime();
            $dateObj->setTimestamp($timestamp);
        }
    }
    return $dateObj ? $dateObj->format($format) : h($datetime);
}

// Function to determine cell color class for user assignment (supports single & comma-separated multi-TM)
function getUserColorClass($val) {
    $v = trim((string)$val);
    
    // If marked explicitly as N/A, make it white (blank background)
    if ($v === 'N/A' || $v === 'NA') {
        return ''; 
    }
    // If applicable but Not Assigned yet -> Show Blue background
    if ($v === '' || $v === '-') {
        return 'bg-primary text-white fw-bold'; 
    }
    // Split by comma for multi-TM support: Green only if ALL assigned TMs are completed
    $tokens = array_values(array_filter(array_map('trim', explode(',', $v)), fn($t) => $t !== '' && $t !== '-'));
    if (empty($tokens)) {
        return 'bg-primary text-white fw-bold';
    }
    $any_started = false;
    foreach ($tokens as $tok) {
        if (strpos($tok, '/') !== false) {
            $any_started = true;
        }
    }
    if (!$any_started) {
        foreach ($tokens as $tok) {
            $low = strtolower($tok);
            if (strpos($tok, '✓') === false && strpos($low, 'done') === false && strpos($low, 'completed') === false) {
                return 'bg-cell-preassigned';
            }
        }
    }
    foreach ($tokens as $tok) {
        $low = strtolower($tok);
        if (strpos($tok, '✓') === false && strpos($low, 'done') === false && strpos($low, 'completed') === false) {
            return 'bg-cell-assigned';
        }
    }
    return 'bg-cell-completed'; 
}

function renderUserVal($val) {
    global $emp_lookup; 
    
    $v = trim((string)$val);
    
    // Explicitly handle N/A (Not Applicable)
    if ($v === 'N/A' || $v === 'NA') {
        return 'N/A';
    }
    // Applicable but not yet assigned -> Show 'Assign'
    if ($v === '' || $v === '-') {
        return 'Assign';
    }
    
    $tokens = array_values(array_filter(array_map('trim', explode(',', $v)), fn($t) => $t !== ''));
    $any_started = false;
    $mapped = [];
    foreach ($tokens as $tok) {
        $low = strtolower($tok);
        if (strpos($tok, '/') !== false || strpos($tok, '✓') !== false || strpos($low, 'done') !== false || strpos($low, 'completed') !== false) {
            $any_started = true;
        }
        $parts = preg_split('/[\/\s]+/', $tok);
        $possible_username = $parts[0] ?? '';
        if (!empty($possible_username) && isset($emp_lookup[$possible_username])) {
            $name = $emp_lookup[$possible_username];
            $tok = preg_replace('/^' . preg_quote($possible_username, '/') . '/', $name, $tok, 1);
        }
        $mapped[] = h($tok);
    }

    if (!$any_started && !empty($mapped)) {
        return 'Assigned to ' . implode(' / ', $mapped);
    }
    return implode(' / ', $mapped);
}

// Helper to determine the actual rendered status for all 15 task columns of a job
function getJobTaskStatusList($row) {
    $safe_trim = function($val) { return trim((string)$val); };
    
    $img_na = ($safe_trim($row['instruction_to_image'] ?? '') === '' || $safe_trim($row['instruction_to_image'] ?? '') === '-' || strtolower($safe_trim($row['instruction_to_image'] ?? '')) === 'no images');
    $nlm_na = ($safe_trim($row['nlm'] ?? '') === '' || $safe_trim($row['nlm'] ?? '') === '-');
    $jats_na = ($safe_trim($row['jats'] ?? '') === '' || $safe_trim($row['jats'] ?? '') === '-');
    $clockss_na = ($safe_trim($row['clockss'] ?? '') === '' || $safe_trim($row['clockss'] ?? '') === '-');

    $html_na = ($safe_trim($row['html'] ?? '') === '' || $safe_trim($row['html'] ?? '') === '-');
    $nhtml_na = ($safe_trim($row['new_html'] ?? '') === '' || $safe_trim($row['new_html'] ?? '') === '-');
    $dhtml_na = ($safe_trim($row['direct_html'] ?? '') === '' || $safe_trim($row['direct_html'] ?? '') === '-');

    $scielo_na = ($safe_trim($row['scielo'] ?? '') === '' || $safe_trim($row['scielo'] ?? '') === '-');
    $ebsco_na = ($safe_trim($row['ebsco'] ?? '') === '' || $safe_trim($row['ebsco'] ?? '') === '-');

    $pubmed_na = ($safe_trim($row['pubmed'] ?? '') === '' || $safe_trim($row['pubmed'] ?? '') === '-');
    $biblat_na = ($safe_trim($row['biblat'] ?? '') === '' || $safe_trim($row['biblat'] ?? '') === '-');
    $doaj_na = ($safe_trim($row['doaj'] ?? '') === '' || $safe_trim($row['doaj'] ?? '') === '-');

    $resolve_task = function($is_col_na, $user_val) use ($safe_trim) {
        $u = $safe_trim($user_val);
        // If explicitly assigned as N/A, keep it as N/A (do not convert to '-' / Assign)
        if (strcasecmp($u, 'N/A') === 0 || strcasecmp($u, 'NA') === 0) {
            return 'N/A';
        }
        // If the task metric is not applicable to this job and not assigned
        if ($is_col_na && ($u === '' || $u === '-')) {
            return 'N/A';
        }
        // If applicable but unassigned
        if ($u === '' || $u === '-') {
            return '-';
        }
        return $u;
    };

    $is_assigned_val = function($val) use ($safe_trim) {
        $t = $safe_trim($val);
        return ($t !== '' && $t !== '-' && strcasecmp($t, 'N/A') !== 0 && strcasecmp($t, 'NA') !== 0);
    };
    $tbl_med_na  = $is_assigned_val($row['table_complex_user'] ?? '');
    $tbl_comp_na = $is_assigned_val($row['table_medium_user'] ?? '');
    $xml_med_na  = $is_assigned_val($row['xml_complex_user'] ?? '');
    $xml_comp_na = $is_assigned_val($row['xml_medium_user'] ?? '');

    return [
        'valImg'        => $resolve_task($img_na, $row['Image_user'] ?? ''),
        'valTbl'        => $resolve_task(false, $row['Table_user'] ?? ''),
        'valTblMed'     => $resolve_task($tbl_med_na, $row['table_medium_user'] ?? ''),
        'valTblComp'    => $resolve_task($tbl_comp_na, $row['table_complex_user'] ?? ''),
        'valTblQc'      => $resolve_task(true, $row['table_qc_user'] ?? ''),
        'valWp'         => $resolve_task(false, $row['WPContent_user'] ?? ''),
        'valNlm'        => $resolve_task($nlm_na, $row['nlm_user'] ?? ''),
        'valJats'       => $resolve_task($jats_na, $row['jats_user'] ?? ''),
        'valClockss'    => $resolve_task($clockss_na, $row['clockss_user'] ?? ''),
        'valHtml'       => $resolve_task($html_na, $row['HTML_user'] ?? ''),
        'valNhtml'      => $resolve_task($nhtml_na, $row['new_html_user'] ?? ''),
        'valDhtml'      => $resolve_task($dhtml_na, $row['direct_html_user'] ?? ''),
        'valHtmlQc'     => $resolve_task(true, $row['html_qc_user'] ?? ''),
        'valScielo'     => $resolve_task($scielo_na, $row['Scielo_user'] ?? ''),
        'valEbsco'      => $resolve_task($ebsco_na, $row['ebsco_user'] ?? ''),
        'valXmlMed'     => $resolve_task($xml_med_na, $row['xml_medium_user'] ?? ''),
        'valXmlComp'    => $resolve_task($xml_comp_na, $row['xml_complex_user'] ?? ''),
        'valXmlQc'      => $resolve_task(true, $row['xml_qc_user'] ?? ''),
        'valPubmed'     => $resolve_task($pubmed_na, $row['pubmed_user'] ?? ''),
        'valBiblat'     => $resolve_task($biblat_na, $row['biblat_user'] ?? ''),
        'valDoaj'       => $resolve_task($doaj_na, $row['doaj_user'] ?? ''),
        'valDoajPubBib' => $resolve_task(false, $row['doaj_pubmed_biblat_user'] ?? ''),
        'valQc'         => $resolve_task(true, $row['QC_user'] ?? '')
    ];
}

// Strict check: Returns true ONLY if ALL assigned & required tasks are 100% completed (has ✓, done, completed)
// If even ONE assigned task (or one TM in a multi-TM task) is unassigned or in-progress, returns FALSE
function isTaskTokenListCompleted($val) {
    $tokens = array_values(array_filter(array_map('trim', explode(',', (string)$val)), fn($t) => $t !== '' && $t !== '-'));
    if (empty($tokens)) return false;
    foreach ($tokens as $tok) {
        $low = strtolower($tok);
        if (strpos($tok, '✓') === false && strpos($low, 'done') === false && strpos($low, 'completed') === false) {
            return false;
        }
    }
    return true;
}

function isJobFullyCompleted($taskValues) {
    if (empty($taskValues) || !is_array($taskValues)) {
        return false;
    }
    
    // 1. Core Production Tasks
    $core_tasks = [
        'valNlm', 'valJats', 'valClockss', 
        'valHtml', 'valNhtml', 'valDhtml', 
        'valScielo', 'valEbsco', 'valPubmed', 
        'valBiblat', 'valDoaj'
    ];
    
    $has_valid_task = false;
    foreach ($core_tasks as $k) {
        $v = trim((string)($taskValues[$k] ?? ''));
        // Not Applicable to this job -> skip
        if ($v === 'N/A' || $v === 'NA') {
            continue;
        }
        $has_valid_task = true;
        // If applicable but unassigned ('-' or empty), job is NOT completed
        if ($v === '' || $v === '-') {
            return false;
        }
        // If any assigned TM in this task is not completed, job is NOT completed
        if (!isTaskTokenListCompleted($v)) {
            return false;
        }
    }
    
    if (!$has_valid_task) {
        return false;
    }
    
    // 2. Optional Tasks (Image, Table Medium/Complex/QC, WPContent, XML Medium/Complex/QC, DOAJ/PubMed/Biblat, HTML QC): If assigned to someone, all assigned TMs must be completed with ✓
    foreach (['valImg', 'valTblMed', 'valTblComp', 'valTblQc', 'valWp', 'valXmlMed', 'valXmlComp', 'valXmlQc', 'valDoajPubBib', 'valHtmlQc'] as $k) {
        $v = trim((string)($taskValues[$k] ?? ''));
        if ($v === 'N/A' || $v === 'NA' || $v === '-' || $v === '') {
            continue; // Not assigned for this job
        }
        if (!isTaskTokenListCompleted($v)) {
            return false;
        }
    }
    
    // 3. QC Check: If QC is assigned, all assigned QC users must be completed with ✓. If QC is explicitly marked as N/A, it is skipped.
    $qc = trim((string)($taskValues['valQc'] ?? ''));
    if ($qc === 'N/A' || $qc === 'NA') {
        // QC explicitly not needed for this job -> allowed as completed
    } else {
        if ($qc === '' || $qc === '-') {
            return false;
        }
        if (!isTaskTokenListCompleted($qc)) {
            return false;
        }
    }
    
    return true;
}

// Detect current page for menu highlighting
$currentPage  = basename($_SERVER['PHP_SELF']);
$username     = htmlspecialchars($_SESSION['username'] ?? 'User');
$current_user = $_SESSION['username'] ?? '';
$employee_id  = $_SESSION['uid'] ?? 0; // set at login

// Step 1: Fetch employee process IDs (Determine if TL/Admin)
$sql = "SELECT * FROM employee_master WHERE employee_id = ?";
$stmt = $mysqli->prepare($sql);
$stmt->bind_param("i", $employee_id);
$stmt->execute();
$result = $stmt->get_result();

$tl = false;
$team = false;

if ($row = $result->fetch_assoc()) {
    $tl = $row['user_role_id'];
    $team = $row['team_id'];
}
$stmt->close();

// ONLY enable assignment if the role ID equals 3
$can_assign = ($tl == 3);

// Fetch Team Members from employee_master for the Assignment Dropdown (team_id = 3)
$tm_users = [];
$user_query = "SELECT employee_name, employee_username FROM employee_master WHERE team_id = 3 ORDER BY employee_name ASC";
$user_result = $mysqli->query($user_query);
if ($user_result) {
    while ($r = $user_result->fetch_assoc()) {
        $tm_users[] = [
            'name' => $r['employee_name'],
            'username' => $r['employee_username']
        ];
    }
}

// Ensure client_team column exists on client_master
$chk_ct = $mysqli->query("SHOW COLUMNS FROM `client_master` LIKE 'client_team'");
if ($chk_ct && $chk_ct->num_rows === 0) {
    $mysqli->query("ALTER TABLE `client_master` ADD COLUMN `client_team` VARCHAR(20) NOT NULL DEFAULT 'Common' AFTER `team_client_name`");
}

// Fetch clients for the Add Job dropdown (XML, Common & UQ & XML)
$clients = [];
$client_query = "SELECT client_id, client_name, team_client_name FROM client_master WHERE status IN ('Active', 'Passive') AND COALESCE(NULLIF(client_team, ''), 'Common') IN ('XML', 'Common', 'UQ & XML') ORDER BY team_client_name";
$client_result = $mysqli->query($client_query);
if ($client_result) {
    while ($row = $client_result->fetch_assoc()) {
        $clients[] = $row;
    }
}

// Fetch clients specifically for this page (XML jobs) - dynamic dropdown
$page_clients = [];
$cl_q = "SELECT DISTINCT COALESCE(NULLIF(c.team_client_name, ''), c.client_name) AS display_client, c.client_name, c.team_client_name 
         FROM jobs j 
         JOIN client_master c ON j.client_id = c.client_id 
         JOIN job_master jm ON j.process_id = jm.job_id 
         WHERE jm.job_name LIKE '%XML%' 
         ORDER BY display_client ASC";
$cl_res = $mysqli->query($cl_q);
if ($cl_res) {
    while ($cl_row = $cl_res->fetch_assoc()) {
        if (!empty($cl_row['display_client'])) {
            $page_clients[] = $cl_row;
        }
    }
}

if (isset($_SESSION['uq_flash_msg'])) {
    $message = $_SESSION['uq_flash_msg'];
    $message_type = $_SESSION['uq_flash_type'] ?? 'success';
    unset($_SESSION['uq_flash_msg'], $_SESSION['uq_flash_type']);
}

function checkDuplicateXmlJob($mysqli, $exclude_job_id, $journal_str, $procs) {
    $normJournal = strtolower(trim((string)$journal_str));
    if ($normJournal === '') return false;
    $normProc = function($v) {
        $s = strtolower(trim((string)$v));
        return ($s === '-' || $s === '') ? '' : $s;
    };
    $target_procs = [
        'nlm'         => $normProc($procs['nlm'] ?? ''),
        'jats'        => $normProc($procs['jats'] ?? ''),
        'clockss'     => $normProc($procs['clockss'] ?? ''),
        'scielo'      => $normProc($procs['scielo'] ?? ''),
        'ebsco'       => $normProc($procs['ebsco'] ?? ''),
        'pubmed'      => $normProc($procs['pubmed'] ?? ''),
        'biblat'      => $normProc($procs['biblat'] ?? ''),
        'doaj'        => $normProc($procs['doaj'] ?? ''),
        'html'        => $normProc($procs['html'] ?? ''),
        'new_html'    => $normProc($procs['new_html'] ?? ''),
        'direct_html' => $normProc($procs['direct_html'] ?? '')
    ];

    $dup_sql = "SELECT j.job_id, cjt.journal_name_client, j.journal_issue,
                       cjt.nlm, cjt.jats, cjt.clockss, cjt.scielo, cjt.ebsco,
                       cjt.pubmed, cjt.biblat, cjt.doaj, cjt.html, cjt.new_html, cjt.direct_html
                FROM jobs j
                JOIN job_master jm ON j.process_id = jm.job_id
                LEFT JOIN unique_xml_jobs cjt ON cjt.job_id = j.job_id
                WHERE jm.job_name LIKE '%XML%'
                  AND j.job_id != ?";
    $stmt_dup = $mysqli->prepare($dup_sql);
    if (!$stmt_dup) return false;
    $stmt_dup->bind_param("i", $exclude_job_id);
    $stmt_dup->execute();
    $res = $stmt_dup->get_result();
    $is_dup = false;
    while ($r = $res->fetch_assoc()) {
        $rowJournal = trim((string)($r['journal_name_client'] ?? ''));
        if ($rowJournal === '') {
            $rowJournal = trim((string)($r['journal_issue'] ?? ''));
        }
        if (strtolower($rowJournal) !== $normJournal) {
            continue;
        }
        $all_match = true;
        foreach ($target_procs as $col => $val) {
            if ($normProc($r[$col] ?? '') !== $val) {
                $all_match = false;
                break;
            }
        }
        if ($all_match) {
            $is_dup = true;
            break;
        }
    }
    $stmt_dup->close();
    return $is_dup;
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'import_excel') {
        if (!isset($_FILES['excel_file']) || $_FILES['excel_file']['error'] !== 0) {
            $_SESSION['uq_flash_msg'] = "File upload error. Please select a valid file.";
            $_SESSION['uq_flash_type'] = "danger";
            header("Location: xml_unique_start.php");
            exit;
        }

        $file_tmp = $_FILES['excel_file']['tmp_name'];
        $file_name = $_FILES['excel_file']['name'];
        $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
        $dataRows = [];

        if ($file_ext === 'csv') {
            if (($handle = fopen($file_tmp, "r")) !== false) {
                while (($row = fgetcsv($handle, 10000, ",")) !== false) {
                    $dataRows[] = $row;
                }
                fclose($handle);
            }
        } elseif ($file_ext === 'xlsx') {
            $libPath = dirname(__DIR__) . '/simplexlsx-master/src/SimpleXLSX.php';
            if (file_exists($libPath)) {
                require_once $libPath;
                if ($xlsx = \Shuchkin\SimpleXLSX::parse($file_tmp)) {
                    $dataRows = $xlsx->rows();
                }
            }
        } elseif ($file_ext === 'xls') {
            $htmlContent = file_get_contents($file_tmp);
            libxml_use_internal_errors(true);
            $dom = new DOMDocument();
            if (@$dom->loadHTML($htmlContent)) {
                $trs = $dom->getElementsByTagName('tr');
                foreach ($trs as $tr) {
                    $rowData = [];
                    $cells = $tr->getElementsByTagName('td');
                    if ($cells->length === 0) $cells = $tr->getElementsByTagName('th');
                    foreach ($cells as $cell) {
                        $rowData[] = trim($cell->nodeValue);
                    }
                    if (!empty($rowData)) $dataRows[] = $rowData;
                }
            }
            libxml_clear_errors();
        } else {
            $_SESSION['uq_flash_msg'] = "Invalid file format. Please upload .xls, .xlsx, or .csv files only.";
            $_SESSION['uq_flash_type'] = "warning";
            header("Location: xml_unique_start.php");
            exit;
        }

        if (count($dataRows) <= 1) {
            $_SESSION['uq_flash_msg'] = "No data rows found in the uploaded file.";
            $_SESSION['uq_flash_type'] = "warning";
            header("Location: xml_unique_start.php");
            exit;
        }

        // Lookup XML process_id once
        $process_id = 0;
        $proc_res = $mysqli->query("SELECT job_id FROM job_master WHERE job_name = 'XML' LIMIT 1");
        if ($proc_res && $proc_res->num_rows > 0) {
            $process_id = (int)$proc_res->fetch_assoc()['job_id'];
        } else {
            $mysqli->query("INSERT INTO job_master (job_name) VALUES ('XML')");
            $process_id = (int)$mysqli->insert_id;
        }

        // Lookup clients once
        $clientLookup = [];
        $clRes = $mysqli->query("SELECT client_id, client_name, team_client_name FROM client_master");
        if ($clRes) {
            while ($clRow = $clRes->fetch_assoc()) {
                if (!empty($clRow['team_client_name'])) {
                    $clientLookup[strtolower(trim($clRow['team_client_name']))] = (int)$clRow['client_id'];
                }
                if (!empty($clRow['client_name'])) {
                    $clientLookup[strtolower(trim($clRow['client_name']))] = (int)$clRow['client_id'];
                }
            }
        }

        $imported = 0;
        $skipped = 0;
        $current_user_imp = $_SESSION['username'] ?? 'System';

        $mysqli->begin_transaction();
        try {
            $stmt_job = $mysqli->prepare("INSERT INTO jobs (client_id, process_id, job_date, journal_issue, mail_subject, article, dispatch_date) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt_track = $mysqli->prepare("INSERT INTO unique_xml_jobs (
                job_id, rec_date, journal_name_client, path, issue, articles,
                nlm, jats, clockss, scielo, ebsco, pubmed, biblat, doaj,
                html, new_html, direct_html,
                tat_to_client, remarks, job_status, despatched_date, created_by
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

            foreach ($dataRows as $idx => $r) {
                if ($idx === 0) continue; // skip header
                $client_name_val = trim($r[1] ?? '');
                $issue_val       = trim($r[3] ?? '');
                if ($client_name_val === '' && $issue_val === '') {
                    $skipped++;
                    continue;
                }

                $rec_raw    = trim($r[0] ?? '');
                $rec_date   = !empty($rec_raw) ? date('Y-m-d H:i:s', strtotime($rec_raw)) : date('Y-m-d H:i:s');
                $job_date   = date('Y-m-d', strtotime($rec_date));
                $mail_subj  = trim($r[2] ?? '');
                $path_val   = trim($r[4] ?? '');
                $articles   = trim($r[5] ?? '');
                $nlm        = trim($r[6] ?? '');
                $jats       = trim($r[7] ?? '');
                $clockss    = trim($r[8] ?? '');
                $scielo     = trim($r[9] ?? '');
                $ebsco      = trim($r[10] ?? '');
                $pubmed     = trim($r[11] ?? '');
                $biblat     = trim($r[12] ?? '');
                $doaj       = trim($r[13] ?? '');
                $html       = trim($r[14] ?? '');
                $new_html   = trim($r[15] ?? '');
                $direct_html= trim($r[16] ?? '');
                $tat_raw    = trim($r[17] ?? '');
                $tat_date   = !empty($tat_raw) ? date('Y-m-d', strtotime($tat_raw)) : null;
                $job_status = trim($r[18] ?? '');
                if ($job_status === '') $job_status = 'In-Process';
                $remarks    = trim($r[19] ?? '');
                $desp_date  = ($job_status === 'Despatched') ? date('Y-m-d H:i:s') : null;

                $client_id_val = $clientLookup[strtolower($client_name_val)] ?? 0;
                $journal_issue_combined = trim($client_name_val . ' ' . $issue_val);

                $stmt_job->bind_param("iisssss", $client_id_val, $process_id, $job_date, $journal_issue_combined, $mail_subj, $articles, $desp_date);
                $stmt_job->execute();
                $new_job_id = (int)$stmt_job->insert_id;

                $stmt_track->bind_param("isssssssssssssssssssss", $new_job_id, $rec_date, $client_name_val, $path_val, $issue_val, $articles, $nlm, $jats, $clockss, $scielo, $ebsco, $pubmed, $biblat, $doaj, $html, $new_html, $direct_html, $tat_date, $remarks, $job_status, $desp_date, $current_user_imp);
                $stmt_track->execute();
                $imported++;
            }

            $stmt_job->close();
            $stmt_track->close();
            $mysqli->commit();

            $_SESSION['uq_flash_msg'] = "Import complete: $imported job(s) imported" . ($skipped > 0 ? ", $skipped row(s) skipped." : ".");
            $_SESSION['uq_flash_type'] = $imported > 0 ? "success" : "warning";
        } catch (Exception $e) {
            $mysqli->rollback();
            $_SESSION['uq_flash_msg'] = "Import failed: " . $e->getMessage();
            $_SESSION['uq_flash_type'] = "danger";
        }

        header("Location: xml_unique_start.php");
        exit;
    }

    if ($action === 'check_duplicate') {
        header('Content-Type: application/json');
        $dup_job_id = isset($_POST['job_id']) && $_POST['job_id'] !== '' ? (int)$_POST['job_id'] : 0;
        $dup_journal = trim(trim($_POST['journal'] ?? '') . ' ' . trim($_POST['issue'] ?? ''));
        $is_dup = checkDuplicateXmlJob($mysqli, $dup_job_id, $dup_journal, $_POST);
        echo json_encode(['duplicate' => $is_dup]);
        exit;
    }
    
    if ($action === 'save_job') {
        $job_id = isset($_POST['job_id']) && $_POST['job_id'] !== '' ? (int)$_POST['job_id'] : 0;
        
        $rec_date_raw = $_POST['rec_date'] ?? '';
        $rec_date = !empty($rec_date_raw) ? date('Y-m-d H:i:s', strtotime($rec_date_raw)) : null;
        
        $client_id = (int)($_POST['client_id'] ?? 0);
        $mail_subject = trim($_POST['mail_subject'] ?? '');
        $journal = trim($_POST['journal'] ?? '');
        $path = trim($_POST['path'] ?? '');
        $issue = trim($_POST['issue'] ?? '');
        $no_articles = trim($_POST['no_articles'] ?? '');
        
        $nlm = trim($_POST['nlm'] ?? '');
        $jats = trim($_POST['jats'] ?? '');
        $clockss = trim($_POST['clockss'] ?? '');
        $scielo = trim($_POST['scielo'] ?? '');
        $ebsco = trim($_POST['ebsco'] ?? '');
        $pubmed = trim($_POST['pubmed'] ?? '');
        $biblat = trim($_POST['biblat'] ?? '');
        $doaj = trim($_POST['doaj'] ?? '');
        $html = trim($_POST['html'] ?? '');
        $new_html = trim($_POST['new_html'] ?? '');
        $direct_html = trim($_POST['direct_html'] ?? '');
        
        $tat_to_client_raw = trim($_POST['tat_to_client'] ?? '');
        $tat_to_client = !empty($tat_to_client_raw) ? date('Y-m-d', strtotime($tat_to_client_raw)) : null;
        
        $despatched_date_raw = trim($_POST['despatched_date'] ?? '');
        $despatched_date = !empty($despatched_date_raw) ? date('Y-m-d H:i:s', strtotime($despatched_date_raw)) : null;
        
        // $missed_tat = trim($_POST['missed_tat'] ?? '');
        // $job_status = trim($_POST['job_status'] ?? ''); 
        // $inst_to_image = trim($_POST['inst_to_image'] ?? '');
        $missed_tat = trim($_POST['missed_tat'] ?? '');
        $job_status = trim($_POST['job_status'] ?? ''); 
        
        // --- 1. AUTOMATIC DISPATCH & COMPLETION LOGIC ---
        // Helper function to check if a task string indicates completion
        $isCompleted = function($val) {
            $v = strtolower(trim((string)$val));
            return (strpos($v, '✓') !== false || strpos($v, 'done') !== false || strpos($v, 'completed') !== false);
        };

        // If explicitly set to Despatched or if Despatch Date is entered, sync both
        if ($job_status === 'Despatched' && empty($despatched_date)) {
            $despatched_date = date('Y-m-d H:i:s');
        } elseif (!empty($despatched_date) && empty($job_status)) {
            $job_status = 'Despatched';
        }

        $inst_to_image = trim($_POST['inst_to_image'] ?? '');
        $image_path = trim($_POST['image_path'] ?? '');
        $remarks = trim($_POST['remarks'] ?? '');

        $job_date = !empty($rec_date) ? date('Y-m-d', strtotime($rec_date)) : date('Y-m-d');
        $journal_issue_combined = trim($journal . ' ' . $issue);

        if (checkDuplicateXmlJob($mysqli, $job_id, $journal_issue_combined, $_POST)) {
            $_SESSION['uq_flash_msg'] = "Duplicate Entry! Same Journal / Issue with the same Process values (NLM to Direct HTML) already exists.";
            $_SESSION['uq_flash_type'] = "danger";
            header("Location: " . ($_SERVER['REQUEST_URI'] ?? 'xml_unique_start.php'));
            exit;
        }

        $mysqli->begin_transaction();
        try {
            if ($job_id === 0) {
                // ADD NEW JOB
                $process_name = 'XML';
                $proc_sql = "SELECT job_id FROM job_master WHERE job_name = ?";
                $stmt_proc = $mysqli->prepare($proc_sql);
                $stmt_proc->bind_param("s", $process_name);
                $stmt_proc->execute();
                $proc_res = $stmt_proc->get_result();
                
                if ($proc_res->num_rows > 0) {
                    $process_id = $proc_res->fetch_assoc()['job_id'];
                } else {
                    $stmt_insert_proc = $mysqli->prepare("INSERT INTO job_master (job_name) VALUES (?)");
                    $stmt_insert_proc->bind_param("s", $process_name);
                    $stmt_insert_proc->execute();
                    $process_id = $stmt_insert_proc->insert_id;
                    $stmt_insert_proc->close();
                }
                $stmt_proc->close();

                // Insert into jobs (syncing article count, mail_subject and dispatch_date)
                $sql = "INSERT INTO jobs (client_id, process_id, job_date, journal_issue, mail_subject, article, dispatch_date) VALUES (?, ?, ?, ?, ?, ?, ?)";
                $stmt = $mysqli->prepare($sql);
                $stmt->bind_param("iisssss", $client_id, $process_id, $job_date, $journal_issue_combined, $mail_subject, $no_articles, $despatched_date);
                $stmt->execute();
                $job_id = $stmt->insert_id;
                $stmt->close();
                
                $sql_track = "INSERT INTO unique_xml_jobs (
                    job_id, rec_date, journal_name_client, path, issue, articles, 
                    nlm, jats, clockss, scielo, ebsco, pubmed, biblat, doaj, 
                    html, new_html, direct_html, 
                    tat_to_client, missed_tat, instruction_to_image, image_path, remarks, job_status, despatched_date, created_by
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                
                $stmt_t = $mysqli->prepare($sql_track);
                $stmt_t->bind_param("issssssssssssssssssssssss", $job_id, $rec_date, $journal, $path, $issue, $no_articles, $nlm, $jats, $clockss, $scielo, $ebsco, $pubmed, $biblat, $doaj, $html, $new_html, $direct_html, $tat_to_client, $missed_tat, $inst_to_image, $image_path, $remarks, $job_status, $despatched_date, $current_user);
                $stmt_t->execute();
                $stmt_t->close();
                
                $message = "New XML Job added successfully!";
            } else {
                // EDIT EXISTING JOB - Sync article count, mail_subject and dispatch_date into jobs
                $sql = "UPDATE jobs SET client_id = ?, job_date = ?, journal_issue = ?, mail_subject = ?, article = ?, dispatch_date = ? WHERE job_id = ?";
                $stmt = $mysqli->prepare($sql);
                $stmt->bind_param("isssssi", $client_id, $job_date, $journal_issue_combined, $mail_subject, $no_articles, $despatched_date, $job_id);
                $stmt->execute();
                $stmt->close();
                
                $check_sql = "SELECT id FROM unique_xml_jobs WHERE job_id = ?";
                $check_stmt = $mysqli->prepare($check_sql);
                $check_stmt->bind_param("i", $job_id);
                $check_stmt->execute();
                $has_tracking = $check_stmt->get_result()->num_rows > 0;
                $check_stmt->close();
                
                if ($has_tracking) {
                    $sql_track = "UPDATE unique_xml_jobs SET 
                            rec_date = ?, journal_name_client = ?, path = ?, issue = ?, articles = ?,
                            nlm = ?, jats = ?, clockss = ?, scielo = ?, ebsco = ?, pubmed = ?, biblat = ?, doaj = ?, 
                            html = ?, new_html = ?, direct_html = ?, 
                            tat_to_client = ?, missed_tat = ?, instruction_to_image = ?, image_path = ?, remarks = ?, job_status = ?, despatched_date = ?,
                            updated_at = NOW(), updated_by = ? 
                            WHERE job_id = ?";
                    $stmt_t = $mysqli->prepare($sql_track);
                    $stmt_t->bind_param("ssssssssssssssssssssssssi", $rec_date, $journal, $path, $issue, $no_articles, $nlm, $jats, $clockss, $scielo, $ebsco, $pubmed, $biblat, $doaj, $html, $new_html, $direct_html, $tat_to_client, $missed_tat, $inst_to_image, $image_path, $remarks, $job_status, $despatched_date, $current_user, $job_id);
                    $stmt_t->execute();
                    $stmt_t->close();
                } else {
                    $sql_track = "INSERT INTO unique_xml_jobs (
                        job_id, rec_date, journal_name_client, path, issue, articles, 
                        nlm, jats, clockss, scielo, ebsco, pubmed, biblat, doaj, 
                        html, new_html, direct_html, 
                        tat_to_client, missed_tat, instruction_to_image, image_path, remarks, job_status, despatched_date, created_by
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                    $stmt_t = $mysqli->prepare($sql_track);
                    $stmt_t->bind_param("issssssssssssssssssssssss", $job_id, $rec_date, $journal, $path, $issue, $no_articles, $nlm, $jats, $clockss, $scielo, $ebsco, $pubmed, $biblat, $doaj, $html, $new_html, $direct_html, $tat_to_client, $missed_tat, $inst_to_image, $image_path, $remarks, $job_status, $despatched_date, $current_user);
                    $stmt_t->execute();
                    $stmt_t->close();
                }
                $message = "XML Job updated successfully!";
            }
            $mysqli->commit();
            $message_type = "success";
        } catch (Exception $e) {
            $mysqli->rollback();
            $message = "Error saving job: " . $e->getMessage();
            $message_type = "danger";
        }
        $_SESSION['uq_flash_msg'] = $message;
        $_SESSION['uq_flash_type'] = $message_type;
        header("Location: " . ($_SERVER['REQUEST_URI'] ?? 'xml_unique_start.php'));
        exit;
    } 
    // Assign Job POST logic
    elseif ($action === 'assign_job') {
        $job_id = isset($_POST['job_id']) ? (int)$_POST['job_id'] : 0;

        // Fetch existing task values so already-completed TM tokens (e.g. TPS007/01-12/10 ✓) are preserved
        $existing_row = [];
        if ($job_id > 0) {
            $ex_res = $mysqli->query("SELECT * FROM unique_xml_jobs WHERE job_id = $job_id LIMIT 1");
            if ($ex_res) $existing_row = $ex_res->fetch_assoc() ?: [];
        }

        $resolveAssignInput = function($postKey, $dbCol) use ($existing_row) {
            $raw = $_POST[$postKey] ?? '';
            if (is_array($raw)) {
                $vals = array_values(array_filter(array_map('trim', $raw), fn($v) => $v !== ''));
                if (empty($vals)) return '';
                if (in_array('N/A', $vals, true) && count($vals) === 1) return 'N/A';
                $vals = array_values(array_filter($vals, fn($v) => $v !== 'N/A'));
                if (empty($vals)) return 'N/A';

                // Map existing tokens by username so completed tokens aren't overwritten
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
            return trim((string)$raw);
        };
        
        $img_u          = $resolveAssignInput('image_user', 'Image_user');
        $tbl_med_u      = $resolveAssignInput('table_medium_user', 'table_medium_user');
        $tbl_comp_u     = $resolveAssignInput('table_complex_user', 'table_complex_user');
        $tbl_qc_u       = $resolveAssignInput('table_qc_user', 'table_qc_user');
        $wp_u           = $resolveAssignInput('wp_user', 'WPContent_user');
        $nlm_u          = $resolveAssignInput('nlm_user', 'nlm_user');
        $jats_u         = $resolveAssignInput('jats_user', 'jats_user');
        $clockss_u      = $resolveAssignInput('clockss_user', 'clockss_user');
        $html_u         = $resolveAssignInput('html_user', 'HTML_user');
        $nhtml_u        = $resolveAssignInput('new_html_user', 'new_html_user');
        $dhtml_u        = $resolveAssignInput('direct_html_user', 'direct_html_user');
        $html_qc_u      = $resolveAssignInput('html_qc_user', 'html_qc_user');
        $scielo_u       = $resolveAssignInput('scielo_user', 'Scielo_user');
        $ebsco_u        = $resolveAssignInput('ebsco_user', 'ebsco_user');
        $xml_med_u      = $resolveAssignInput('xml_medium_user', 'xml_medium_user');
        $xml_comp_u     = $resolveAssignInput('xml_complex_user', 'xml_complex_user');
        $xml_qc_u       = $resolveAssignInput('xml_qc_user', 'xml_qc_user');
        $pubmed_u       = $resolveAssignInput('pubmed_user', 'pubmed_user');
        $biblat_u       = $resolveAssignInput('biblat_user', 'biblat_user');
        $doaj_u         = $resolveAssignInput('doaj_user', 'doaj_user');
        $doaj_pub_bib_u = $resolveAssignInput('doaj_pubmed_biblat_user', 'doaj_pubmed_biblat_user');
        $qc_u           = $resolveAssignInput('qc_user', 'QC_user');

        if ($job_id > 0) {
            // Check if QC or all assignments are completed
            $all_done = (strpos($qc_u, '✓') !== false);

            // Check current status to preserve Rework/Correction and Sample
            $curr_stat_res = $mysqli->query("SELECT job_status FROM unique_xml_jobs WHERE job_id = $job_id LIMIT 1");
            $curr_status = ($curr_stat_res && $cs_row = $curr_stat_res->fetch_assoc()) ? trim((string)$cs_row['job_status']) : '';

            if ($curr_status === 'Rework/Correction' || $curr_status === 'Sample') {
                $new_status = $curr_status;
            } else {
                $new_status = $all_done ? 'Despatched' : 'Inprocess';
            }
            $auto_dispatch = $all_done ? date('Y-m-d H:i:s') : null;

            $upd_sql = "UPDATE unique_xml_jobs SET 
                        Image_user=?, table_medium_user=?, table_complex_user=?, table_qc_user=?, WPContent_user=?, 
                        nlm_user=?, jats_user=?, clockss_user=?, HTML_user=?, new_html_user=?, direct_html_user=?, html_qc_user=?,
                        Scielo_user=?, ebsco_user=?, xml_medium_user=?, xml_complex_user=?, xml_qc_user=?,
                        pubmed_user=?, biblat_user=?, doaj_user=?, doaj_pubmed_biblat_user=?, QC_user=?,
                        job_status=?,
                        despatched_date = IF(? IS NOT NULL, ?, despatched_date),
                        updated_at=NOW(), updated_by=? 
                        WHERE job_id=?";
            $upd_stmt = $mysqli->prepare($upd_sql);
            if ($upd_stmt) {
                $upd_stmt->bind_param("ssssssssssssssssssssssssssi", $img_u, $tbl_med_u, $tbl_comp_u, $tbl_qc_u, $wp_u, $nlm_u, $jats_u, $clockss_u, $html_u, $nhtml_u, $dhtml_u, $html_qc_u, $scielo_u, $ebsco_u, $xml_med_u, $xml_comp_u, $xml_qc_u, $pubmed_u, $biblat_u, $doaj_u, $doaj_pub_bib_u, $qc_u, $new_status, $auto_dispatch, $auto_dispatch, $current_user, $job_id);
                $upd_stmt->execute();
                $upd_stmt->close();

                if ($all_done && $curr_status !== 'Rework/Correction' && $curr_status !== 'Sample') {
                    $mysqli->query("UPDATE jobs SET dispatch_date = CURDATE() WHERE job_id = $job_id");
                }

                $message = "Tasks successfully assigned! Status updated.";
                $message_type = "success";
            } else {
                $message = "Database error assigning tasks.";
                $message_type = "danger";
            }
        }
    }
    elseif ($action === 'delete_job') {
        $job_id = isset($_POST['job_id']) ? (int)$_POST['job_id'] : 0;
        if ($job_id > 0) {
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
}

// Get filter & sorting parameters
$search = trim($_GET['search'] ?? '');
$filter_client = trim($_GET['client'] ?? '');
$filter_process = trim($_GET['process'] ?? '');
$filter_processes = (array)($_GET['processes'] ?? []);
if (!empty($filter_process) && empty($filter_processes)) {
    $filter_processes = [$filter_process];
}
$filter_processes = array_filter(array_map('trim', $filter_processes));

$process_btn_text = '';
if (!empty($filter_processes)) {
    if (count($filter_processes) <= 2) {
        $process_btn_text = implode(', ', $filter_processes);
    } else {
        $process_btn_text = count($filter_processes) . ' Processes Selected';
    }
}

$filter_job_status = trim($_GET['job_status'] ?? '');
$filter_job_statuses = (array)($_GET['job_statuses'] ?? []);
if (!empty($filter_job_status) && empty($filter_job_statuses)) {
    $filter_job_statuses = [$filter_job_status];
}
$filter_job_statuses = array_values(array_filter(array_map('trim', $filter_job_statuses), fn($v) => $v !== ''));

$status_btn_text = '';
if (!empty($filter_job_statuses)) {
    if (count($filter_job_statuses) <= 2) {
        $status_btn_text = implode(', ', $filter_job_statuses);
    } else {
        $status_btn_text = count($filter_job_statuses) . ' Statuses Selected';
    }
}

$months_list = [
    '1' => 'January', '2' => 'February', '3' => 'March', '4' => 'April',
    '5' => 'May', '6' => 'June', '7' => 'July', '8' => 'August',
    '9' => 'September', '10' => 'October', '11' => 'November', '12' => 'December'
];
$filter_month = trim($_GET['month'] ?? '');
$filter_months = (array)($_GET['months'] ?? []);
if (!empty($filter_month) && empty($filter_months)) {
    $filter_months = [$filter_month];
}
$filter_months = array_values(array_unique(array_filter(array_map('intval', $filter_months), fn($m) => $m >= 1 && $m <= 12)));

$month_btn_text = '';
if (!empty($filter_months)) {
    if (count($filter_months) <= 2) {
        $m_names = array_map(fn($m) => $months_list[(string)$m] ?? (string)$m, $filter_months);
        $month_btn_text = implode(', ', $m_names);
    } else {
        $month_btn_text = count($filter_months) . ' Months Selected';
    }
}
$filter_date_from = trim($_GET['date_from'] ?? '');
$filter_date_to = trim($_GET['date_to'] ?? '');
$filter_tat = strtolower(trim($_GET['tat'] ?? ''));
$filter_missed_tat = strtolower(trim($_GET['missed_tat'] ?? ''));

$sort = $_GET['sort'] ?? 'job_date';
$dir = strtoupper($_GET['dir'] ?? 'DESC');
if (!in_array($dir,['ASC', 'DESC'], true)) $dir = 'DESC';

$sort_map =[
    'job_id' => 'j.job_id',
    'job_date' => 'j.job_date',
    'client_name' => 'COALESCE(NULLIF(c.team_client_name, ""), c.client_name)',
    'tat_to_client' => 'cjt.tat_to_client',
    'rec_date' => 'cjt.rec_date'
];
$order_by = $sort_map[$sort] ?? 'j.job_date';

$where = [];
$params =[];
$types = '';

// CRUCIAL: Only show XML based jobs
$where[] = "jm.job_name LIKE '%XML%'";

if ($search) {
    $where[] = "(c.client_name LIKE ? OR c.team_client_name LIKE ? OR j.journal_issue LIKE ? OR j.article LIKE ? OR j.job_id LIKE ?)";
    $params = array_merge($params,["%$search%", "%$search%", "%$search%", "%$search%", "%$search%"]);
    $types .= "sssss";
}
if ($filter_client) {
    $where[] = "(c.client_name = ? OR c.team_client_name = ?)";
    $params = array_merge($params, [$filter_client, $filter_client]);
    $types .= "ss";
}

// Process filter mapping (NLM, JATS, Clockss, Scielo, EBSCO, PubMed, Biblat, DOAJ, HTML, New HTML, Direct HTML)
$process_col_map = [
    'nlm' => 'cjt.nlm',
    'jats' => 'cjt.jats',
    'clockss' => 'cjt.clockss',
    'scielo' => 'cjt.scielo',
    'ebsco' => 'cjt.ebsco',
    'pubmed' => 'cjt.pubmed',
    'biblat' => 'cjt.biblat',
    'doaj' => 'cjt.doaj',
    'html' => 'cjt.html',
    'new_html' => 'cjt.new_html',
    'direct_html' => 'cjt.direct_html',
    'new html' => 'cjt.new_html',
    'direct html' => 'cjt.direct_html'
];
if (!empty($filter_processes)) {
    $proc_or = [];
    foreach ($filter_processes as $fp) {
        $clean_proc = strtolower(trim($fp));
        if (isset($process_col_map[$clean_proc])) {
            $pcol = $process_col_map[$clean_proc];
            $proc_or[] = "($pcol IS NOT NULL AND $pcol != '' AND $pcol != '-' AND $pcol != '0')";
        } else {
            $proc_or[] = "jm.job_name = '" . $mysqli->real_escape_string($fp) . "'";
        }
    }
    if (!empty($proc_or)) {
        $where[] = "(" . implode(" OR ", $proc_or) . ")";
    }
}

// Job Status filter (Need to assign, Query, Rework/Correction, Sample, Hold, Inprocess, Despatched, PNR) - Multi-select
if (!empty($filter_job_statuses)) {
    $unassigned_tasks = "(
        (cjt.nlm_user IS NULL OR cjt.nlm_user = '' OR cjt.nlm_user = '-' OR cjt.nlm_user = 'N/A' OR cjt.nlm_user = 'NA') AND
        (cjt.jats_user IS NULL OR cjt.jats_user = '' OR cjt.jats_user = '-' OR cjt.jats_user = 'N/A' OR cjt.jats_user = 'NA') AND
        (cjt.clockss_user IS NULL OR cjt.clockss_user = '' OR cjt.clockss_user = '-' OR cjt.clockss_user = 'N/A' OR cjt.clockss_user = 'NA') AND
        (cjt.HTML_user IS NULL OR cjt.HTML_user = '' OR cjt.HTML_user = '-' OR cjt.HTML_user = 'N/A' OR cjt.HTML_user = 'NA') AND
        (cjt.new_html_user IS NULL OR cjt.new_html_user = '' OR cjt.new_html_user = '-' OR cjt.new_html_user = 'N/A' OR cjt.new_html_user = 'NA') AND
        (cjt.direct_html_user IS NULL OR cjt.direct_html_user = '' OR cjt.direct_html_user = '-' OR cjt.direct_html_user = 'N/A' OR cjt.direct_html_user = 'NA') AND
        (cjt.Scielo_user IS NULL OR cjt.Scielo_user = '' OR cjt.Scielo_user = '-' OR cjt.Scielo_user = 'N/A' OR cjt.Scielo_user = 'NA') AND
        (cjt.ebsco_user IS NULL OR cjt.ebsco_user = '' OR cjt.ebsco_user = '-' OR cjt.ebsco_user = 'N/A' OR cjt.ebsco_user = 'NA') AND
        (cjt.pubmed_user IS NULL OR cjt.pubmed_user = '' OR cjt.pubmed_user = '-' OR cjt.pubmed_user = 'N/A' OR cjt.pubmed_user = 'NA') AND
        (cjt.biblat_user IS NULL OR cjt.biblat_user = '' OR cjt.biblat_user = '-' OR cjt.biblat_user = 'N/A' OR cjt.biblat_user = 'NA') AND
        (cjt.doaj_user IS NULL OR cjt.doaj_user = '' OR cjt.doaj_user = '-' OR cjt.doaj_user = 'N/A' OR cjt.doaj_user = 'NA') AND
        (cjt.Image_user IS NULL OR cjt.Image_user = '' OR cjt.Image_user = '-' OR cjt.Image_user = 'N/A' OR cjt.Image_user = 'NA') AND
        (cjt.table_medium_user IS NULL OR cjt.table_medium_user = '' OR cjt.table_medium_user = '-' OR cjt.table_medium_user = 'N/A' OR cjt.table_medium_user = 'NA') AND
        (cjt.table_complex_user IS NULL OR cjt.table_complex_user = '' OR cjt.table_complex_user = '-' OR cjt.table_complex_user = 'N/A' OR cjt.table_complex_user = 'NA') AND
        (cjt.table_qc_user IS NULL OR cjt.table_qc_user = '' OR cjt.table_qc_user = '-' OR cjt.table_qc_user = 'N/A' OR cjt.table_qc_user = 'NA') AND
        (cjt.WPContent_user IS NULL OR cjt.WPContent_user = '' OR cjt.WPContent_user = '-' OR cjt.WPContent_user = 'N/A' OR cjt.WPContent_user = 'NA') AND
        (cjt.xml_medium_user IS NULL OR cjt.xml_medium_user = '' OR cjt.xml_medium_user = '-' OR cjt.xml_medium_user = 'N/A' OR cjt.xml_medium_user = 'NA') AND
        (cjt.xml_complex_user IS NULL OR cjt.xml_complex_user = '' OR cjt.xml_complex_user = '-' OR cjt.xml_complex_user = 'N/A' OR cjt.xml_complex_user = 'NA') AND
        (cjt.xml_qc_user IS NULL OR cjt.xml_qc_user = '' OR cjt.xml_qc_user = '-' OR cjt.xml_qc_user = 'N/A' OR cjt.xml_qc_user = 'NA') AND
        (cjt.doaj_pubmed_biblat_user IS NULL OR cjt.doaj_pubmed_biblat_user = '' OR cjt.doaj_pubmed_biblat_user = '-' OR cjt.doaj_pubmed_biblat_user = 'N/A' OR cjt.doaj_pubmed_biblat_user = 'NA') AND
        (cjt.html_qc_user IS NULL OR cjt.html_qc_user = '' OR cjt.html_qc_user = '-' OR cjt.html_qc_user = 'N/A' OR cjt.html_qc_user = 'NA') AND
        (cjt.QC_user IS NULL OR cjt.QC_user = '' OR cjt.QC_user = '-' OR cjt.QC_user = 'N/A' OR cjt.QC_user = 'NA')
    )";

    $status_or = [];
    foreach ($filter_job_statuses as $f_status) {
        if (strcasecmp($f_status, 'Need to assign') === 0 || strcasecmp($f_status, 'Need to Assign') === 0) {
            $status_or[] = "(cjt.job_status = 'Need to Assign' OR cjt.job_status = 'Need to assign' OR cjt.job_status IS NULL OR cjt.job_status = '' OR cjt.job_status = '-' OR ($unassigned_tasks AND (cjt.job_status != 'Despatched' AND cjt.job_status != 'Rework/Correction' AND cjt.job_status != 'Sample')))";
        } elseif (strcasecmp($f_status, 'Inprocess') === 0) {
            $status_or[] = "((cjt.job_status = 'Inprocess' OR cjt.job_status = 'In Progress') AND NOT $unassigned_tasks)";
        } else {
            $status_or[] = "cjt.job_status = ?";
            $params[] = $f_status;
            $types .= "s";
        }
    }
    if (!empty($status_or)) {
        $where[] = "(" . implode(" OR ", $status_or) . ")";
    }
}

// Month filter (1 to 12) - Multi-select
if (!empty($filter_months)) {
    $m_placeholders = implode(',', array_fill(0, count($filter_months), '?'));
    $where[] = "MONTH(COALESCE(cjt.rec_date, j.job_date)) IN ($m_placeholders)";
    foreach ($filter_months as $fm) {
        $params[] = (int)$fm;
        $types .= "i";
    }
}

if ($filter_date_from) {
    $where[] = "j.job_date >= ?";
    $params[] = $filter_date_from;
    $types .= "s";
}
if ($filter_date_to) {
    $where[] = "j.job_date <= ?";
    $params[] = $filter_date_to . ' 23:59:59';
    $types .= "s";
}

// Missed TAT Sort & Filter (Ascending / Descending directly by missed days count: 19 days -> 28 days -> 29 days)
if ($filter_missed_tat === 'asc' || $filter_missed_tat === 'desc') {
    $where[] = "((cjt.tat_to_client IS NOT NULL AND cjt.tat_to_client < CURDATE() AND (cjt.job_status != 'Despatched' OR cjt.job_status IS NULL)) OR LOWER(TRIM(cjt.missed_tat)) = 'yes')";
    $order_by = "DATEDIFF(CURDATE(), cjt.tat_to_client)";
    $dir = strtoupper($filter_missed_tat);
}
// TAT Sort (Ascending / Descending by date)
elseif ($filter_tat === 'asc' || $filter_tat === 'desc') {
    $order_by = "(CASE WHEN cjt.tat_to_client IS NULL THEN 1 ELSE 0 END) ASC, cjt.tat_to_client";
    $dir = strtoupper($filter_tat);
}

$where_sql = $where ? "WHERE " . implode(" AND ", $where) : "";

// Auto-dispatch is now strictly verified across all 15 task columns during row evaluation below.

// 2. Second: Fetch fresh, updated data for the table display
$sql = "SELECT 
    j.job_id, j.job_date, j.client_id, c.client_name, c.team_client_name, j.journal_issue, j.mail_subject, j.article,
    jm.job_name AS process, j.dispatch_date,
    cjt.rec_date, cjt.journal_name_client, cjt.path, cjt.issue, cjt.articles,
    cjt.nlm, cjt.jats, cjt.clockss, cjt.scielo, cjt.ebsco, cjt.pubmed, cjt.biblat, cjt.doaj,
    cjt.html, cjt.new_html, cjt.direct_html, cjt.html_status,
    cjt.tat_to_client, cjt.missed_tat, cjt.instruction_to_image, cjt.image_path, cjt.remarks, cjt.job_status, cjt.despatched_date,
    cjt.Image_user, cjt.Table_user, cjt.table_medium_user, cjt.table_complex_user, cjt.table_qc_user, cjt.WPContent_user, 
    cjt.nlm_user, cjt.jats_user, cjt.clockss_user, 
    cjt.Scielo_user, cjt.ebsco_user, cjt.xml_medium_user, cjt.xml_complex_user, cjt.xml_qc_user, cjt.pubmed_user, cjt.biblat_user, cjt.doaj_user, cjt.doaj_pubmed_biblat_user, 
    cjt.HTML_user, cjt.new_html_user, cjt.direct_html_user, cjt.html_qc_user, cjt.QC_user,
    cjt.`final Remarks` as final_remarks, cjt.Billed, cjt.status as tracking_status
FROM jobs j
JOIN client_master c ON j.client_id = c.client_id
JOIN job_master jm ON j.process_id = jm.job_id
LEFT JOIN unique_xml_jobs cjt ON cjt.job_id = j.job_id
$where_sql
ORDER BY (CASE WHEN cjt.job_status = 'Despatched' THEN 1 ELSE 0 END) ASC, $order_by $dir";

$stmt = $mysqli->prepare($sql);
if ($params) $stmt->bind_param($types, ...$params);
$stmt->execute();
$results = $stmt->get_result();

$stats =[
    'total_jobs' => $results->num_rows,
    'pnr' => 0, 'inprocess' => 0, 'need_to_assign' => 0, 'completed' => 0,
    'query' => 0, 'sample' => 0, 'hold' => 0, 'rework_correction' => 0,
    'cepagxml' => 0, 'pagxml' => 0, 'cexml' => 0, 'xml' => 0,
    'missed_tat' => 0, 'billed' => 0, 'xml_pending' => 0, 'html_pending' => 0
];

$main_jobs = [];
$rework_jobs = [];

if ($results && $results->num_rows > 0) {
    while ($row = $results->fetch_assoc()) {
        if ($row['process'] == 'CE+PAG+XML') $stats['cepagxml']++;
        if ($row['process'] == 'PAG+XML') $stats['pagxml']++;
        if ($row['process'] == 'CE+XML') $stats['cexml']++;
        if ($row['process'] == 'XML') $stats['xml']++;

        if (!empty($row['rec_date'])) {
            if (strtolower(trim((string)$row['missed_tat'])) === 'yes') $stats['missed_tat']++;
            if (strtolower(trim((string)$row['Billed'])) === 'yes') $stats['billed']++;
            if (empty($row['nlm']) || strtolower(trim((string)($row['nlm'] ?? ''))) === 'pending') $stats['xml_pending']++;
            if (empty($row['html_status']) || strtolower(trim((string)($row['html_status'] ?? ''))) === 'pending') $stats['html_pending']++;
        } else {
            $stats['xml_pending']++;
        }

        $job_st_clean = trim((string)($row['job_status'] ?? ''));
        $job_st_lower = strtolower($job_st_clean);
        if (empty($row['rec_date']) || $job_st_clean === '' || $job_st_clean === '-' || $job_st_lower === 'need to assign') {
            $stats['need_to_assign']++;
        } elseif ($job_st_lower === 'pnr') {
            $stats['pnr']++;
        } elseif ($job_st_lower === 'inprocess' || $job_st_lower === 'in progress') {
            $stats['inprocess']++;
        } elseif ($job_st_lower === 'despatched' || $job_st_lower === 'completed') {
            $stats['completed']++;
        } elseif ($job_st_lower === 'query') {
            $stats['query']++;
        } elseif ($job_st_lower === 'sample') {
            $stats['sample']++;
        } elseif ($job_st_lower === 'hold') {
            $stats['hold']++;
        } elseif ($job_st_lower === 'rework/correction' || $job_st_lower === 'rework and correction') {
            $stats['rework_correction']++;
        }

        // Separate jobs: Rework/Correction and Sample jobs go to bottom table, all other jobs stay in top table
        if ($job_st_clean === 'Rework/Correction' || $job_st_clean === 'Sample') {
            $rework_jobs[] = $row;
        } else {
            $main_jobs[] = $row;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Processes Status</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css"/>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css"/>
    <style>
        #trackingTable, #reworkTable {
            border-collapse: separate !important;
            border-spacing: 0 !important;
            width: 100% !important;
            margin-top: 0 !important;
            font-size: 12.5px;
        }
        #trackingTable thead, #reworkTable thead {
            position: static !important;
        }

        /* 1. Header Styling matching xml/xml.php */
        #trackingTable thead th, #reworkTable thead th { 
            position: sticky !important;
            top: 0 !important;
            z-index: 20 !important;
            background-color: #5e6b77 !important; 
            color: #ffffff !important; 
            font-size: 12.5px;
            font-weight: 600;
            text-align: center;
            border-bottom: 1px solid #dee2e6 !important;
            border-right: 1px solid #dee2e6 !important;
            border-top: 1px solid #dee2e6 !important;
            padding: 8px 10px !important;
            white-space: nowrap;
        }
        #trackingTable thead th:first-child, #reworkTable thead th:first-child {
            border-left: 1px solid #dee2e6 !important;
        }

        /* 2. Cell Padding & Text Alignments matching xml/xml.php */
        #trackingTable tbody td, #reworkTable tbody td { 
            vertical-align: middle !important; 
            text-align: center;
            border-bottom: 1px solid #dee2e6 !important;
            border-right: 1px solid #dee2e6 !important;
            padding: 6px 10px !important;
            white-space: nowrap;
            font-size: 12.5px;
            transition: transform 0.15s ease, background-color 0.15s ease;
        }
        #trackingTable tbody td:first-child, #reworkTable tbody td:first-child {
            border-left: 1px solid #dee2e6 !important;
        }

        /* Darker table line divider after Missed TAT column (using table's slate gray, not black) */
        .border-missed-tat,
        #trackingTable thead th.border-missed-tat,
        #trackingTable tbody td.border-missed-tat,
        #reworkTable thead th.border-missed-tat,
        #reworkTable tbody td.border-missed-tat {
            border-right: 2px solid #6c757d !important;
        }

        /* 7. Frozen Bottom TOTAL Row */
        #trackingTable tfoot tr {
            position: sticky !important;
            bottom: 0 !important;
            z-index: 25 !important;
        }
        #trackingTable tfoot td {
            position: sticky !important;
            bottom: 0 !important;
            background-color: #f1f5f9 !important;
            color: #0f172a !important;
            font-weight: 700 !important;
            font-size: 12.5px !important;
            border-top: 1px solid #dee2e6 !important;
            border-bottom: 1px solid #dee2e6 !important;
            border-right: 1px solid #dee2e6 !important;
            z-index: 25 !important;
            box-shadow: none !important;
        }
        #trackingTable tfoot td:first-child {
            border-left: 1px solid #dee2e6 !important;
        }
        #trackingTable tfoot td.sticky-col-1,
        #trackingTable tfoot td.sticky-col-2,
        #trackingTable tfoot td.sticky-col-3,
        #trackingTable tfoot td.sticky-col-4 {
            background-color: #e2e8f0 !important;
            color: #0f172a !important;
            z-index: 30 !important;
        }
        #trackingTable tfoot tr:hover td {
            transform: none !important;
        }

        /* 3. Sticky Columns Setup (Exact Widths matching xml/xml.php) */
        .table th.sticky-col-1, .table td.sticky-col-1,
        #trackingTable thead th.sticky-col-1, #trackingTable tbody td.sticky-col-1,
        #reworkTable thead th.sticky-col-1, #reworkTable tbody td.sticky-col-1 { 
            position: sticky !important; 
            left: 0 !important; 
            min-width: 45px !important; 
            max-width: 45px !important; 
            width: 45px !important; 
            box-sizing: border-box !important; 
        }
        .table th.sticky-col-2, .table td.sticky-col-2,
        #trackingTable thead th.sticky-col-2, #trackingTable tbody td.sticky-col-2,
        #reworkTable thead th.sticky-col-2, #reworkTable tbody td.sticky-col-2 { 
            position: sticky !important; 
            left: 45px !important; 
            min-width: 140px !important; 
            max-width: 140px !important; 
            width: 140px !important; 
            box-sizing: border-box !important; 
        }
        .table th.sticky-col-3, .table td.sticky-col-3,
        #trackingTable thead th.sticky-col-3, #trackingTable tbody td.sticky-col-3,
        #reworkTable thead th.sticky-col-3, #reworkTable tbody td.sticky-col-3 { 
            position: sticky !important; 
            left: 185px !important; 
            min-width: 140px !important; 
            max-width: 140px !important; 
            width: 140px !important; 
            box-sizing: border-box !important; 
            overflow: hidden !important; 
            text-overflow: ellipsis !important; 
            white-space: nowrap !important; 
        }
        .table th.sticky-col-4, .table td.sticky-col-4,
        #trackingTable thead th.sticky-col-4, #trackingTable tbody td.sticky-col-4,
        #reworkTable thead th.sticky-col-4, #reworkTable tbody td.sticky-col-4 { 
            position: sticky !important; 
            left: 325px !important; 
            border-right: 1px solid #dee2e6 !important; 
            min-width: 145px !important; 
            max-width: 145px !important; 
            width: 145px !important; 
            box-sizing: border-box !important; 
            overflow: hidden !important; 
            text-overflow: ellipsis !important; 
            white-space: nowrap !important; 
        }

        .table td.sticky-col-1,
        .table td.sticky-col-2,
        .table td.sticky-col-3,
        .table td.sticky-col-4,
        #trackingTable tbody td.sticky-col-1,
        #trackingTable tbody td.sticky-col-2,
        #trackingTable tbody td.sticky-col-3,
        #trackingTable tbody td.sticky-col-4,
        #reworkTable tbody td.sticky-col-1,
        #reworkTable tbody td.sticky-col-2,
        #reworkTable tbody td.sticky-col-3,
        #reworkTable tbody td.sticky-col-4 {
            z-index: 10 !important;
        }

        /* 4. Header Colors & Z-Index (Above scrolling headers during horizontal scroll) */
        .table thead th.sticky-col-1, 
        .table thead th.sticky-col-2, 
        .table thead th.sticky-col-3,
        .table thead th.sticky-col-4,
        #trackingTable thead th.sticky-col-1,
        #trackingTable thead th.sticky-col-2,
        #trackingTable thead th.sticky-col-3,
        #trackingTable thead th.sticky-col-4,
        #reworkTable thead th.sticky-col-1,
        #reworkTable thead th.sticky-col-2,
        #reworkTable thead th.sticky-col-3,
        #reworkTable thead th.sticky-col-4 {
            position: sticky !important;
            top: 0 !important;
            background-color: #5e6b77 !important;
            color: #ffffff !important;
            z-index: 120 !important;
        }

        /* Fixed background for sticky columns to avoid see-through */
        .table tbody tr:nth-child(even) td.sticky-col-1,
        .table tbody tr:nth-child(even) td.sticky-col-2,
        .table tbody tr:nth-child(even) td.sticky-col-3,
        .table tbody tr:nth-child(even) td.sticky-col-4,
        #trackingTable tbody tr:nth-child(even) td.sticky-col-1,
        #trackingTable tbody tr:nth-child(even) td.sticky-col-2,
        #trackingTable tbody tr:nth-child(even) td.sticky-col-3,
        #trackingTable tbody tr:nth-child(even) td.sticky-col-4,
        #reworkTable tbody tr:nth-child(even) td.sticky-col-1,
        #reworkTable tbody tr:nth-child(even) td.sticky-col-2,
        #reworkTable tbody tr:nth-child(even) td.sticky-col-3,
        #reworkTable tbody tr:nth-child(even) td.sticky-col-4 {
            background-color: #f2f4f6 !important;
        }
        .table tbody tr:nth-child(odd) td.sticky-col-1,
        .table tbody tr:nth-child(odd) td.sticky-col-2,
        .table tbody tr:nth-child(odd) td.sticky-col-3,
        .table tbody tr:nth-child(odd) td.sticky-col-4,
        #trackingTable tbody tr:nth-child(odd) td.sticky-col-1,
        #trackingTable tbody tr:nth-child(odd) td.sticky-col-2,
        #trackingTable tbody tr:nth-child(odd) td.sticky-col-3,
        #trackingTable tbody tr:nth-child(odd) td.sticky-col-4,
        #reworkTable tbody tr:nth-child(odd) td.sticky-col-1,
        #reworkTable tbody tr:nth-child(odd) td.sticky-col-2,
        #reworkTable tbody tr:nth-child(odd) td.sticky-col-3,
        #reworkTable tbody tr:nth-child(odd) td.sticky-col-4 {
            background-color: #ffffff !important;
        }

        /* 5. Zebra Striping Logic (matching xml/xml.php) - Exclude status colored cells */
        #trackingTable tbody tr:nth-child(even) td:not(.bg-primary):not(.bg-cell-completed):not(.bg-cell-assigned):not(.bg-cell-preassigned):not(.bg-cell-unassigned),
        #reworkTable tbody tr:nth-child(even) td:not(.bg-primary):not(.bg-cell-completed):not(.bg-cell-assigned):not(.bg-cell-preassigned):not(.bg-cell-unassigned) {
            background-color: #f2f4f6 !important;
        }
        #trackingTable tbody tr:nth-child(odd) td:not(.bg-primary):not(.bg-cell-completed):not(.bg-cell-assigned):not(.bg-cell-preassigned):not(.bg-cell-unassigned),
        #reworkTable tbody tr:nth-child(odd) td:not(.bg-primary):not(.bg-cell-completed):not(.bg-cell-assigned):not(.bg-cell-preassigned):not(.bg-cell-unassigned) {
            background-color: #ffffff !important;
        }

        /* 6. FULL ROW HOVER EFFECT - Zoom text only on hover, brighten, no shadow */
        #trackingTable tbody tr:hover td:not(.bg-primary):not(.bg-cell-completed):not(.bg-cell-assigned):not(.bg-cell-preassigned):not(.bg-cell-unassigned),
        #reworkTable tbody tr:hover td:not(.bg-primary):not(.bg-cell-completed):not(.bg-cell-assigned):not(.bg-cell-preassigned):not(.bg-cell-unassigned) {
            background-color: #e9ecef !important;
        }
        #trackingTable tbody tr:hover td,
        #reworkTable tbody tr:hover td {
            cursor: pointer;
            transform: scale(1.025);
            box-shadow: none !important;
            text-shadow: none !important;
            z-index: 15 !important;
            position: relative;
        }

        /* Highlight the sticky columns too when hovering & maintain sticky alignment */
        #trackingTable tbody tr:hover td.sticky-col-1,
        #reworkTable tbody tr:hover td.sticky-col-1 {
            background-color: #e9ecef !important;
            transform-origin: left center;
            z-index: 25 !important;
            box-shadow: none !important;
        }
        #trackingTable tbody tr:hover td.sticky-col-2,
        #trackingTable tbody tr:hover td.sticky-col-3,
        #trackingTable tbody tr:hover td.sticky-col-4,
        #reworkTable tbody tr:hover td.sticky-col-2,
        #reworkTable tbody tr:hover td.sticky-col-3,
        #reworkTable tbody tr:hover td.sticky-col-4 {
            background-color: #e9ecef !important;
            z-index: 25 !important;
            box-shadow: none !important;
        }
        #trackingTable tbody tr:hover td.sticky-act-col,
        #reworkTable tbody tr:hover td.sticky-act-col {
            background-color: #e9ecef !important;
            transform-origin: right center;
            z-index: 25 !important;
            box-shadow: none !important;
        }

        /* 7. Sticky Right Column (Act.) */
        #trackingTable thead th.sticky-act-col,
        #reworkTable thead th.sticky-act-col {
            position: sticky !important;
            top: 0 !important;
            right: 0 !important;
            z-index: 120 !important;
            background-color: #5e6b77 !important;
            color: #ffffff !important;
            border-left: 2px solid #dee2e6 !important;
            min-width: 85px !important;
            width: 85px !important;
            box-sizing: border-box !important;
        }
        #trackingTable tbody td.sticky-act-col,
        #reworkTable tbody td.sticky-act-col {
            position: sticky !important;
            right: 0 !important;
            z-index: 10 !important;
            border-left: 2px solid #dee2e6 !important;
            min-width: 85px !important;
            width: 85px !important;
            box-sizing: border-box !important;
        }
        #trackingTable tbody tr:nth-child(even) td.sticky-act-col,
        #reworkTable tbody tr:nth-child(even) td.sticky-act-col { background-color: #f2f4f6 !important; }
        #trackingTable tbody tr:nth-child(odd) td.sticky-act-col,
        #reworkTable tbody tr:nth-child(odd) td.sticky-act-col { background-color: #ffffff !important; }
        #trackingTable tbody tr:hover td.sticky-act-col,
        #reworkTable tbody tr:hover td.sticky-act-col { background-color: #c4cbd3 !important; }

        /* 8. Reworks & Corrections completed row highlight (Darker Purple Highlight) */
        #reworkTable tbody tr.row-rework-completed td:not(.bg-primary):not(.bg-cell-completed):not(.bg-cell-assigned):not(.bg-cell-unassigned),
        #reworkTable tbody tr.row-rework-completed:nth-child(odd) td:not(.bg-primary):not(.bg-cell-completed):not(.bg-cell-assigned):not(.bg-cell-unassigned),
        #reworkTable tbody tr.row-rework-completed:nth-child(even) td:not(.bg-primary):not(.bg-cell-completed):not(.bg-cell-assigned):not(.bg-cell-unassigned),
        #reworkTable tbody tr.row-rework-completed td.sticky-col-1,
        #reworkTable tbody tr.row-rework-completed td.sticky-col-2,
        #reworkTable tbody tr.row-rework-completed td.sticky-col-3,
        #reworkTable tbody tr.row-rework-completed td.sticky-col-4,
        #reworkTable tbody tr.row-rework-completed:nth-child(odd) td.sticky-col-1,
        #reworkTable tbody tr.row-rework-completed:nth-child(odd) td.sticky-col-2,
        #reworkTable tbody tr.row-rework-completed:nth-child(odd) td.sticky-col-3,
        #reworkTable tbody tr.row-rework-completed:nth-child(odd) td.sticky-col-4,
        #reworkTable tbody tr.row-rework-completed:nth-child(even) td.sticky-col-1,
        #reworkTable tbody tr.row-rework-completed:nth-child(even) td.sticky-col-2,
        #reworkTable tbody tr.row-rework-completed:nth-child(even) td.sticky-col-3,
        #reworkTable tbody tr.row-rework-completed:nth-child(even) td.sticky-col-4,
        #reworkTable tbody tr.row-rework-completed td.sticky-act-col,
        #reworkTable tbody tr.row-rework-completed:nth-child(odd) td.sticky-act-col,
        #reworkTable tbody tr.row-rework-completed:nth-child(even) td.sticky-act-col {
            background-color: #d8b4fe !important;
        }
        #reworkTable tbody tr.row-rework-completed:hover td:not(.bg-primary):not(.bg-cell-completed):not(.bg-cell-assigned):not(.bg-cell-unassigned),
        #reworkTable tbody tr.row-rework-completed:hover td.sticky-col-1,
        #reworkTable tbody tr.row-rework-completed:hover td.sticky-col-2,
        #reworkTable tbody tr.row-rework-completed:hover td.sticky-col-3,
        #reworkTable tbody tr.row-rework-completed:hover td.sticky-col-4,
        #reworkTable tbody tr.row-rework-completed:hover td.sticky-act-col {
            background-color: #c49bfb !important;
        }

        body { background-color: #f5f7fa; font-size: 12.5px; }
        .card { border: none; border-radius: 8px; box-shadow: 0 1px 10px rgba(0,0,0,0.05); }
        
        /* Dashboard Card Styles */
        .filter-card { background: #5e6b77 !important; color: white; }
        .stat-card { transition: transform 0.3s; padding: 10px; border-radius: 8px; min-width: 140px;}
        .stat-card:hover { transform: translateY(-3px); }
        .report-icon { font-size: 2rem; opacity: 0.3; }
        
        /* Grid Table Styles - Full Width Wide Table */
        .table-responsive { 
            max-height: 65vh; 
            overflow-y: auto !important; 
            overflow-x: auto !important; 
            scrollbar-color: #6c757d #f1f1f1 !important;
            scrollbar-width: thin !important;
        }
        .table-responsive::-webkit-scrollbar {
            width: 10px !important;
            height: 10px !important;
        }
        .table-responsive::-webkit-scrollbar-track {
            background: #f1f1f1 !important;
            border-radius: 4px;
        }
        .table-responsive::-webkit-scrollbar-thumb {
            background: #6c757d !important;
            border-radius: 4px;
        }
        .table-responsive::-webkit-scrollbar-thumb:hover {
            background: #5a6268 !important;
        }
        .table th { background-color: #5e6b77 !important; color:  #ffffff !important; font-weight: 600; font-size: 12.5px; padding: 8px 10px; white-space: nowrap; position: sticky; top: 0; z-index: 10; text-align: center; }
        .table td { vertical-align: middle; padding: 6px 10px; font-size: 12.5px; text-align: center; white-space: nowrap; }
        
        /* Custom Colors for Assigned User Columns (High Specificity to preserve exact colors) */
        #trackingTable tbody td.bg-primary,
        #trackingTable tbody tr td.bg-primary,
        #reworkTable tbody td.bg-primary,
        #reworkTable tbody tr td.bg-primary,
        .bg-primary { background-color: #0d6efd !important; color: #ffffff !important; font-weight: bold !important; }
        
        #trackingTable tbody td.bg-cell-completed,
        #trackingTable tbody tr td.bg-cell-completed,
        #reworkTable tbody td.bg-cell-completed,
        #reworkTable tbody tr td.bg-cell-completed,
        .bg-cell-completed { background-color: #198754 !important; color: #ffffff !important; font-weight: bold !important; }
        
        #trackingTable tbody td.bg-cell-assigned,
        #trackingTable tbody tr td.bg-cell-assigned,
        #reworkTable tbody td.bg-cell-assigned,
        #reworkTable tbody tr td.bg-cell-assigned,
        .bg-cell-assigned { background-color: #fd7e14 !important; color: #ffffff !important; font-weight: bold !important; }

        #trackingTable tbody td.bg-cell-preassigned,
        #trackingTable tbody tr td.bg-cell-preassigned,
        #reworkTable tbody td.bg-cell-preassigned,
        #reworkTable tbody tr td.bg-cell-preassigned,
        .bg-cell-preassigned { background-color: #c27ba0 !important; color: #ffffff !important; font-weight: bold !important; }
        
        #trackingTable tbody td.bg-cell-unassigned,
        #trackingTable tbody tr td.bg-cell-unassigned,
        #reworkTable tbody td.bg-cell-unassigned,
        #reworkTable tbody tr td.bg-cell-unassigned,
        .bg-cell-unassigned { background-color: #ffc107 !important; color: #000000 !important; font-weight: bold !important; }

        /* Row hover state brightens task status cell colors with zero shadow */
        #trackingTable tbody tr:hover td.bg-primary,
        #reworkTable tbody tr:hover td.bg-primary { background-color: #267dff !important; color: #ffffff !important; box-shadow: none !important; }
        #trackingTable tbody tr:hover td.bg-cell-completed,
        #reworkTable tbody tr:hover td.bg-cell-completed { background-color: #20a768 !important; color: #ffffff !important; box-shadow: none !important; }
        #trackingTable tbody tr:hover td.bg-cell-assigned,
        #reworkTable tbody tr:hover td.bg-cell-assigned { background-color: #ff8f33 !important; color: #ffffff !important; box-shadow: none !important; }
        #trackingTable tbody tr:hover td.bg-cell-preassigned,
        #reworkTable tbody tr:hover td.bg-cell-preassigned { background-color: #e04c96 !important; color: #ffffff !important; box-shadow: none !important; }
        #trackingTable tbody tr:hover td.bg-cell-unassigned,
        #reworkTable tbody tr:hover td.bg-cell-unassigned { background-color: #ffd233 !important; color: #000000 !important; box-shadow: none !important; }
        
        /* Status Badges */
        .badge-cyan { color: #000; font-weight: 700; font-size: 12px; }
        .badge-blue { background-color: #0d6efd; color: #fff; font-weight: 700; padding: 3px 10px; border-radius: 12px; font-size: 10px; }
        .badge-grey { background-color: #6c757d; color: #fff; font-weight: 700; padding: 3px 8px; border-radius: 12px; font-size: 10px; }
        /* Job Status */
        .status-inprocess { background-color: #fd7e14 !important; color: white !important; border-radius: 12px; padding: 3px 10px; font-weight: 700; font-size: 10px; }
        .status-despatched { background-color: #198754 !important; color: white !important; border-radius: 12px; padding: 3px 10px; font-weight: 700; font-size: 10px; }
        
        .modal-lg { max-width: 900px; }
        .compact-filter .form-label { font-size: 12.5px; margin-bottom: 2px; color: #6c757d; font-weight: bold; }
        .compact-filter .form-control, .compact-filter .form-select { font-size: 12.5px; padding: 4px 8px; height: 32px; }
        
        .text-truncate-custom { max-width: 150px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; display: inline-block; cursor: pointer; vertical-align: bottom; }
        .text-truncate-custom:hover { overflow: visible; white-space: normal; background: white; box-shadow: 0 0 10px rgba(0,0,0,0.1); z-index: 1000; position: absolute; border-radius: 4px; padding: 5px; text-align: left; }

        .stat-card { border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.06); transition: transform 0.25s ease-out, box-shadow 0.25s ease-out !important; border: none !important; border-left: 4px solid var(--card-accent, #4361ee) !important; cursor: pointer; position: relative; will-change: transform, box-shadow; }
        .stat-card::after { content: ""; position: absolute; top: 0; left: 0; right: 0; bottom: -10px; pointer-events: none; z-index: -1; }
        .stat-card:hover { animation: salesCardBounce 0.45s ease-in-out forwards !important; box-shadow: 0 10px 24px rgba(0,0,0,0.16) !important; z-index: 2; }
        .stat-card:hover::after { pointer-events: auto; }
        .stat-card .report-icon { font-size: 15px; width: 34px; height: 34px; min-width: 34px; border-radius: 10px; display: inline-flex; align-items: center; justify-content: center; color: #ffffff !important; background: linear-gradient(135deg, var(--card-accent, #4361ee), var(--card-accent-end, #3f37c9)); flex-shrink: 0; box-shadow: 0 2px 6px rgba(0,0,0,0.12); transition: transform 0.28s cubic-bezier(0.22, 1, 0.36, 1), box-shadow 0.28s ease !important; opacity: 1 !important; }
        .stat-card:hover .report-icon { transform: scale(1.14) !important; box-shadow: 0 6px 14px rgba(0,0,0,0.16) !important; }
        .stat-card.ps-purple { --card-accent: #8b5cf6; --card-accent-end: #7c3aed; background: linear-gradient(135deg, #f5f3ff 0%, #ede9fe 100%) !important; }
        .stat-card.ps-pink { --card-accent: #ec4899; --card-accent-end: #db2777; background: linear-gradient(135deg, #fdf2f8 0%, #fce7f3 100%) !important; }
        .stat-card.ps-slate { --card-accent: #64748b; --card-accent-end: #475569; background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%) !important; }
        .stat-card.ps-emerald { --card-accent: #10b981; --card-accent-end: #059669; background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%) !important; }
        .stat-card.ps-blue { --card-accent: #3b82f6; --card-accent-end: #2563eb; background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%) !important; }
        .stat-card.ps-amber { --card-accent: #f59e0b; --card-accent-end: #d97706; background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%) !important; }
        .stat-card.ps-rose { --card-accent: #ef4444; --card-accent-end: #dc2626; background: linear-gradient(135deg, #fef2f2 0%, #fee2e2 100%) !important; }
        .stat-card.ps-orange { --card-accent: #ea580c; --card-accent-end: #c2410c; background: linear-gradient(135deg, #fff7ed 0%, #ffedd5 100%) !important; }
        .stat-card.ps-indigo { --card-accent: #4f46e5; --card-accent-end: #4338ca; background: linear-gradient(135deg, #eef2ff 0%, #e0e7ff 100%) !important; }
        .stat-card.ps-cyan { --card-accent: #06b6d4; --card-accent-end: #0891b2; background: linear-gradient(135deg, #ecfeff 0%, #cffafe 100%) !important; }
        .stat-card h6 { color: #64748b !important; font-weight: 600 !important; font-size: 0.68rem !important; letter-spacing: 0.3px; }
        .stat-card h4 { color: #0f172a !important; font-size: 1.25rem !important; line-height: 1.15; }
    </style>
</head>
<body>
    <?php require 'header.php'; ?>
    
    <div class="container-fluid mt-2">
        <?php if (isset($message)): ?>
            <div class="alert alert-<?= $message_type ?> alert-dismissible fade show py-2" style="font-size: 13px;">
                <?= h($message) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" style="padding: 8px;"></button>
            </div>
        <?php endif; ?>

        <!-- Section Tabs -->
        <div class="mb-3">
            <ul class="nav nav-pills" id="uqMainTabs" role="tablist" style="gap: 8px;">
                <li class="nav-item" role="presentation">
                    <button class="nav-link fw-bold <?= $active_uq_tab === 'uq_process' ? 'active' : '' ?>" id="tab-uq-process-btn" data-bs-toggle="pill" data-bs-target="#tab-uq-process" type="button" role="tab">
                        <i class="fas fa-clipboard-check me-1"></i> UQ Process
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link fw-bold <?= $active_uq_tab === 'time_tracking' ? 'active' : '' ?>" id="tab-time-tracking-btn" data-bs-toggle="pill" data-bs-target="#tab-time-tracking" type="button" role="tab">
                        <i class="fas fa-clock me-1"></i> Member-wise process time tracking
                    </button>
                </li>
            </ul>
            <script>
            document.addEventListener('DOMContentLoaded', function () {
                var uqTabs = document.getElementById('uqMainTabs');
                if (!uqTabs) return;
                uqTabs.addEventListener('shown.bs.tab', function (e) {
                    if (!window.history || !window.history.replaceState) return;
                    var url = new URL(window.location.href);
                    if (e.target && e.target.id === 'tab-time-tracking-btn') {
                        url.searchParams.set('tab', 'time_tracking');
                    } else {
                        url.searchParams.delete('tab');
                    }
                    window.history.replaceState({}, '', url.toString());
                });
            });
            </script>
        </div>

        <div class="tab-content" id="uqMainTabsContent">
        <div class="tab-pane fade <?= $active_uq_tab === 'uq_process' ? 'show active' : '' ?>" id="tab-uq-process" role="tabpanel">
        <!-- Title Header -->
        <div class="row mb-3">
            <div class="col-12">
                <div class="card filter-card py-1">
                    <div class="card-body py-2 d-flex justify-content-between align-items-center">
                        <div>
                            <h5 class="card-title mb-0 text-white" style="font-size: 16px;">
                                <i class="fas fa-clipboard-check me-2"></i>Process Status
                            </h5>
                        </div>
                        <div>
                            <button type="button" class="btn btn-success btn-sm fw-bold shadow-sm me-2" data-bs-toggle="modal" data-bs-target="#importExcelModal">
                                <i class="fas fa-file-excel me-1"></i> Import Excel
                            </button>
                            <button type="button" class="btn btn-light btn-sm fw-bold shadow-sm me-2" onclick="openJobModal()">
                                <i class="fas fa-plus-circle me-1"></i> Add New Job
                            </button>
                            <a href="?" class="btn btn-secondary btn-sm"><i class="fas fa-sync-alt"></i> Refresh</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row mb-3 g-2 flex-nowrap pt-2 pb-2" style="overflow: visible;">
            <div class="col">
                <div class="card stat-card ps-purple h-100">
                    <div class="card-body p-2 d-flex align-items-center gap-2">
                        <i class="fas fa-tasks report-icon"></i>
                        <div>
                            <h6 class="mb-0 text-uppercase small">Total Records</h6>
                            <h4 class="mb-0 fw-bold"><?= $stats['total_jobs'] ?></h4>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col">
                <div class="card stat-card ps-indigo h-100">
                    <div class="card-body p-2 d-flex align-items-center gap-2">
                        <i class="fas fa-file-circle-question report-icon"></i>
                        <div>
                            <h6 class="mb-0 text-uppercase small">PNR</h6>
                            <h4 class="mb-0 fw-bold"><?= $stats['pnr'] ?></h4>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col">
                <div class="card stat-card ps-amber h-100">
                    <div class="card-body p-2 d-flex align-items-center gap-2">
                        <i class="fas fa-spinner report-icon"></i>
                        <div>
                            <h6 class="mb-0 text-uppercase small">Inprocess</h6>
                            <h4 class="mb-0 fw-bold"><?= $stats['inprocess'] ?></h4>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col">
                <div class="card stat-card ps-blue h-100">
                    <div class="card-body p-2 d-flex align-items-center gap-2">
                        <i class="fas fa-user-plus report-icon"></i>
                        <div>
                            <h6 class="mb-0 text-uppercase small">Need to Assign</h6>
                            <h4 class="mb-0 fw-bold"><?= $stats['need_to_assign'] ?></h4>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col">
                <div class="card stat-card ps-emerald h-100">
                    <div class="card-body p-2 d-flex align-items-center gap-2">
                        <i class="fas fa-check-circle report-icon"></i>
                        <div>
                            <h6 class="mb-0 text-uppercase small">Completed</h6>
                            <h4 class="mb-0 fw-bold"><?= $stats['completed'] ?></h4>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col">
                <div class="card stat-card ps-cyan h-100">
                    <div class="card-body p-2 d-flex align-items-center gap-2">
                        <i class="fas fa-question-circle report-icon"></i>
                        <div>
                            <h6 class="mb-0 text-uppercase small">Query</h6>
                            <h4 class="mb-0 fw-bold"><?= $stats['query'] ?></h4>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col">
                <div class="card stat-card ps-pink h-100">
                    <div class="card-body p-2 d-flex align-items-center gap-2">
                        <i class="fas fa-vial report-icon"></i>
                        <div>
                            <h6 class="mb-0 text-uppercase small">Sample</h6>
                            <h4 class="mb-0 fw-bold"><?= $stats['sample'] ?></h4>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col">
                <div class="card stat-card ps-orange h-100">
                    <div class="card-body p-2 d-flex align-items-center gap-2">
                        <i class="fas fa-pause-circle report-icon"></i>
                        <div>
                            <h6 class="mb-0 text-uppercase small">Hold</h6>
                            <h4 class="mb-0 fw-bold"><?= $stats['hold'] ?></h4>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col">
                <div class="card stat-card ps-rose h-100">
                    <div class="card-body p-2 d-flex align-items-center gap-2">
                        <i class="fas fa-tools report-icon"></i>
                        <div>
                            <h6 class="mb-0 text-uppercase small">Rework and Correction</h6>
                            <h4 class="mb-0 fw-bold"><?= $stats['rework_correction'] ?></h4>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Search & Filter Bar -->
        <div class="card mb-3 shadow-sm border">
            <div class="card-body p-2">
                <form method="get" class="row g-2 compact-filter align-items-end">
                    <div class="col-md-2">
                        <input type="text" name="search" placeholder="Sort by ID/Client/Article" value="<?= h($search) ?>" class="form-control">
                    </div>
                    <div class="col-md-2">
                        <select name="client" class="form-select">
                            <option value="">Sort by Client</option>
                            <?php foreach ($page_clients as $pc): 
                                $c_name = $pc['display_client'];
                            ?>
                                <option value="<?= h($c_name) ?>" <?= ($filter_client === $c_name) ? 'selected' : '' ?>><?= h($c_name) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <div class="dropdown w-100" id="procDropdownWrap" style="position: relative;">
                            <button class="btn btn-white border form-select text-start text-truncate d-flex justify-content-between align-items-center" 
                                    type="button" id="processDropdownBtn" aria-expanded="false" 
                                    style="background-color: #fff; height: 32px; font-size: 12.5px; padding: 4px 24px 4px 8px; cursor: pointer;">
                                <span id="processDropdownText" class="text-truncate me-1">
                                    <?= !empty($process_btn_text) ? h($process_btn_text) : 'Sort by Process' ?>
                                </span>
                            </button>
                            <ul class="dropdown-menu p-2 shadow-sm w-100" id="processDropdownMenu" aria-labelledby="processDropdownBtn" style="top: 100%; left: 0; margin-top: 2px; max-height: 420px; overflow-y: auto; font-size: 12.5px; z-index: 9999;">
                                <li class="d-flex justify-content-between align-items-center px-2 py-1 mb-1 border-bottom">
                                    <span class="text-muted fw-bold" style="font-size: 11px;">SELECT PROCESSES</span>
                                    <a href="javascript:void(0)" class="text-danger small text-decoration-none" id="clearProcessesLink" style="font-size: 11px;">Clear</a>
                                </li>
                                <?php 
                                $available_processes = ['NLM', 'JATS', 'Clockss', 'Scielo', 'EBSCO', 'PubMed', 'Biblat', 'DOAJ', 'HTML', 'New HTML', 'Direct HTML'];
                                $selected_processes_lower = array_map('strtolower', $filter_processes);
                                foreach ($available_processes as $p_opt): 
                                    $p_checked = in_array(strtolower($p_opt), $selected_processes_lower);
                                ?>
                                <li class="px-2" style="padding-top: 2px; padding-bottom: 2px;">
                                    <div class="form-check mb-0">
                                        <input class="form-check-input process-check-item" type="checkbox" name="processes[]" value="<?= h($p_opt) ?>" id="p_check_<?= preg_replace('/[^a-zA-Z0-9]/', '_', $p_opt) ?>" <?= $p_checked ? 'checked' : '' ?>>
                                        <label class="form-check-label w-100" for="p_check_<?= preg_replace('/[^a-zA-Z0-9]/', '_', $p_opt) ?>" style="cursor: pointer;">
                                            <?= h($p_opt) ?>
                                        </label>
                                    </div>
                                </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="dropdown w-100" id="statusDropdownWrap" style="position: relative;">
                            <button class="btn btn-white border form-select text-start text-truncate d-flex justify-content-between align-items-center" 
                                    type="button" id="statusDropdownBtn" aria-expanded="false" 
                                    style="background-color: #fff; height: 32px; font-size: 12.5px; padding: 4px 24px 4px 8px; cursor: pointer;">
                                <span id="statusDropdownText" class="text-truncate me-1">
                                    <?= !empty($status_btn_text) ? h($status_btn_text) : 'Filter by Job Status' ?>
                                </span>
                            </button>
                            <ul class="dropdown-menu p-2 shadow-sm w-100" id="statusDropdownMenu" aria-labelledby="statusDropdownBtn" style="top: 100%; left: 0; margin-top: 2px; max-height: 420px; overflow-y: auto; font-size: 12.5px; z-index: 9999;">
                                <li class="d-flex justify-content-between align-items-center px-2 py-1 mb-1 border-bottom">
                                    <span class="text-muted fw-bold" style="font-size: 11px;">SELECT JOB STATUS</span>
                                    <a href="javascript:void(0)" class="text-danger small text-decoration-none" id="clearStatusesLink" style="font-size: 11px;">Clear</a>
                                </li>
                                <?php 
                                $available_statuses = ['Need to assign', 'Query', 'Rework/Correction', 'Sample', 'Hold', 'Inprocess', 'Despatched', 'PNR'];
                                $selected_statuses_lower = array_map('strtolower', $filter_job_statuses);
                                foreach ($available_statuses as $s_opt): 
                                    $s_checked = in_array(strtolower($s_opt), $selected_statuses_lower);
                                    $s_id = 's_check_' . preg_replace('/[^a-zA-Z0-9]/', '_', $s_opt);
                                ?>
                                <li class="px-2" style="padding-top: 2px; padding-bottom: 2px;">
                                    <div class="form-check mb-0">
                                        <input class="form-check-input status-check-item" type="checkbox" name="job_statuses[]" value="<?= h($s_opt) ?>" id="<?= $s_id ?>" <?= $s_checked ? 'checked' : '' ?>>
                                        <label class="form-check-label w-100" for="<?= $s_id ?>" style="cursor: pointer;">
                                            <?= h($s_opt) ?>
                                        </label>
                                    </div>
                                </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <div class="dropdown w-100" id="monthDropdownWrap" style="position: relative;">
                            <button class="btn btn-white border form-select text-start text-truncate d-flex justify-content-between align-items-center" 
                                    type="button" id="monthDropdownBtn" aria-expanded="false" 
                                    style="background-color: #fff; height: 32px; font-size: 12.5px; padding: 4px 24px 4px 8px; cursor: pointer;">
                                <span id="monthDropdownText" class="text-truncate me-1">
                                    <?= !empty($month_btn_text) ? h($month_btn_text) : 'Filter by Month' ?>
                                </span>
                            </button>
                            <ul class="dropdown-menu p-2 shadow-sm w-100" id="monthDropdownMenu" aria-labelledby="monthDropdownBtn" style="top: 100%; left: 0; margin-top: 2px; max-height: 420px; overflow-y: auto; font-size: 12.5px; z-index: 9999;">
                                <li class="d-flex justify-content-between align-items-center px-2 py-1 mb-1 border-bottom">
                                    <span class="text-muted fw-bold" style="font-size: 11px;">SELECT MONTHS</span>
                                    <a href="javascript:void(0)" class="text-danger small text-decoration-none" id="clearMonthsLink" style="font-size: 11px;">Clear</a>
                                </li>
                                <?php foreach ($months_list as $mnum => $mname): 
                                    $m_checked = in_array((int)$mnum, $filter_months, true);
                                    $m_id = 'm_check_' . $mnum;
                                ?>
                                <li class="px-2" style="padding-top: 2px; padding-bottom: 2px;">
                                    <div class="form-check mb-0">
                                        <input class="form-check-input month-check-item" type="checkbox" name="months[]" value="<?= $mnum ?>" data-label="<?= h($mname) ?>" id="<?= $m_id ?>" <?= $m_checked ? 'checked' : '' ?>>
                                        <label class="form-check-label w-100" for="<?= $m_id ?>" style="cursor: pointer;">
                                            <?= h($mname) ?>
                                        </label>
                                    </div>
                                </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    </div>

                    <div class="col-md-3">
                        <div class="input-group input-group-sm">
                            <input type="date" name="date_from" value="<?= h($filter_date_from) ?>" class="form-control" title="Date From">
                            <input type="date" name="date_to" value="<?= h($filter_date_to) ?>" class="form-control" title="Date To">
                        </div>
                    </div>
                    <div class="col-md-2">
                        <select name="tat" class="form-select">
                            <option value="">Sort by TAT</option>
                            <option value="asc" <?= $filter_tat === 'asc' ? 'selected' : '' ?>>Ascending</option>
                            <option value="desc" <?= $filter_tat === 'desc' ? 'selected' : '' ?>>Descending</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="missed_tat" class="form-select">
                            <option value="">Missed TAT</option>
                            <option value="asc" <?= $filter_missed_tat === 'asc' ? 'selected' : '' ?>>Ascending</option>
                            <option value="desc" <?= $filter_missed_tat === 'desc' ? 'selected' : '' ?>>Descending</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="sort" class="form-select"> 
                            <option value="job_date" <?= $sort === 'job_date' ? 'selected' : '' ?>>Sort by Job Date</option>
                            <option value="job_id" <?= $sort === 'job_id' ? 'selected' : '' ?>>Sort by Job ID</option>
                            <option value="client_name" <?= $sort === 'client_name' ? 'selected' : '' ?>>Sort by Client</option>
                            <option value="tat_to_client" <?= $sort === 'tat_to_client' ? 'selected' : '' ?>>Sort by TAT Date</option>
                            <option value="rec_date" <?= $sort === 'rec_date' ? 'selected' : '' ?>>Sort by Rec Date</option>
                        </select>
                    </div>
                    <div class="col-md-3 d-flex gap-1">
                        <button type="submit" class="btn btn-primary btn-sm flex-grow-1"><i class="fas fa-filter me-1"></i> Apply Filters</button>
                        <a href="xml_unique_start.php" class="btn btn-outline-secondary btn-sm text-nowrap" title="Reset Filters"><i class="fas fa-undo me-1"></i> Reset</a>
                    </div>
                </form>
            </div>
        </div>

        <!-- Main Data Table -->
        <div class="card shadow-sm border">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-bordered mb-0" id="trackingTable">
                        <thead>
                            <tr>
                                <th class="sticky-col-1">S.No</th>
                                <th class="sticky-col-2">Rec Date (Time)</th>
                                <th>Mail Subject</th>
                                <th class="sticky-col-3">Client Name</th>
                                <th class="sticky-col-4">Journal / Issue</th>
                                <th>Path</th>
                                <th>No.of Article</th>
                                
                                <th>NLM</th>
                                <th>JATS</th>
                                <th>Clockss</th>
                                <th>Scielo</th>
                                <th>EBSCO</th>
                                <th>PubMed</th>
                                <th>Biblat</th>
                                <th>DOAJ</th>
                                
                                <th>HTML</th>
                                <th>New HTML</th>
                                <th>Direct HTML</th>
                                <th>Job Status</th>
                                <th>TAT</th>
                                <th class="border-missed-tat">Missed TAT</th>
                                
                                <th>Img Inst.</th>
                                <th>Image Path</th>

                                <th>Image</th>
                                <th>Table Medium</th>
                                <th>Table Complex</th>
                                <th>Table QC</th>
                                <th>WP</th>
                                <th>NLM</th>
                                <th>JATS</th>
                                <th>Clockss</th>
                                <th>Scielo</th>
                                <th>EBSCO</th>
                                <th>XML Medium</th>
                                <th>XML Complex</th>
                                <th>XML QC</th>
                                <th>PubMed</th>
                                <th>Biblat</th>
                                <th>DOAJ</th>
                                <th>DOAJ/PubMed/Biblat QC</th>
                                <th>HTML</th>
                                <th>New HTML</th>
                                <th>Direct HTML</th>
                                <th>HTML QC</th>
                                <th>QC</th>
                                
                                <th>Despatched Date</th>
                                <th>Remarks</th>
                                <th class="sticky-act-col">Act.</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $tot_articles    = 0;
                            $tot_nlm         = 0;
                            $tot_jats        = 0;
                            $tot_clockss     = 0;
                            $tot_scielo      = 0;
                            $tot_ebsco       = 0;
                            $tot_pubmed      = 0;
                            $tot_biblat      = 0;
                            $tot_doaj        = 0;
                            $tot_html        = 0;
                            $tot_new_html    = 0;
                            $tot_direct_html = 0;

                            $parse_num = function($val) {
                                if (empty($val) || $val === '-' || strtolower(trim((string)$val)) === 'n/a' || strtolower(trim((string)$val)) === 'na') {
                                    return 0;
                                }
                                if (is_numeric($val)) return (float)$val;
                                if (preg_match('/(\d+(\.\d+)?)/', (string)$val, $m)) {
                                    return (float)$m[1];
                                }
                                return 0;
                            };

                            if (count($main_jobs) > 0): $i=0;
                                foreach($main_jobs as $row): $i=$i+1; 
                                    $tot_articles    += $parse_num($row['article'] ?? 0);
                                    $tot_nlm         += $parse_num($row['nlm'] ?? 0);
                                    $tot_jats        += $parse_num($row['jats'] ?? 0);
                                    $tot_clockss     += $parse_num($row['clockss'] ?? 0);
                                    $tot_scielo      += $parse_num($row['scielo'] ?? 0);
                                    $tot_ebsco       += $parse_num($row['ebsco'] ?? 0);
                                    $tot_pubmed      += $parse_num($row['pubmed'] ?? 0);
                                    $tot_biblat      += $parse_num($row['biblat'] ?? 0);
                                    $tot_doaj        += $parse_num($row['doaj'] ?? 0);
                                    $tot_html        += $parse_num($row['html'] ?? 0);
                                    $tot_new_html    += $parse_num($row['new_html'] ?? 0);
                                    $tot_direct_html += $parse_num($row['direct_html'] ?? 0);

                                    $is_tracked = !empty($row['rec_date']);
                                    
                                    // Raw value formatted for Datetime-Local Picker
                                    $recDateRaw = (!empty($row['rec_date']) && $row['rec_date'] != '0000-00-00 00:00:00') ? date('Y-m-d\TH:i', strtotime($row['rec_date'])) : '';
                                    
                                    // Parse TAT Date for the picker
                                    $tatValRaw = $row['tat_to_client'];
                                    $tatModalVal = '';
                                    if(!empty($tatValRaw)) {
                                        $tTime = strtotime($tatValRaw);
                                        if($tTime) $tatModalVal = date('Y-m-d', $tTime);
                                    }

                                    // --- STRICT AUTO-DISPATCH CHECK FOR ALL 15 TASKS ---
                                    $taskVals = $is_tracked ? getJobTaskStatusList($row) : [];
                                    $has_orange_assigned = false;
                                    $has_any_completed   = false;
                                    if ($is_tracked) {
                                        foreach ($taskVals as $col_val) {
                                            $color = getUserColorClass($col_val);
                                            if ($color === 'bg-cell-assigned' || $color === 'bg-cell-preassigned') {
                                                $has_orange_assigned = true;
                                            }
                                            if ($color === 'bg-cell-completed') {
                                                $has_any_completed = true;
                                            }
                                        }
                                        $is_completed = isJobFullyCompleted($taskVals);
                                        if ($is_completed) {
                                            // All applicable tasks are 100% completed (has ✓ / Done)
                                            if ($row['job_status'] !== 'Despatched' || empty($row['despatched_date']) || $row['despatched_date'] == '0000-00-00' || $row['despatched_date'] == '0000-00-00 00:00:00') {
                                                $row['job_status'] = 'Despatched'; 
                                                
                                                if (empty($row['despatched_date']) || $row['despatched_date'] == '0000-00-00' || $row['despatched_date'] == '0000-00-00 00:00:00') {
                                                    $row['despatched_date'] = date('Y-m-d H:i:s'); 
                                                }
                                                
                                                $upd_id = (int)$row['job_id'];
                                                $upd_date = $row['despatched_date'];
                                                $mysqli->query("UPDATE unique_xml_jobs SET job_status = 'Despatched', despatched_date = '$upd_date' WHERE job_id = $upd_id");
                                                $mysqli->query("UPDATE jobs SET dispatch_date = '$upd_date' WHERE job_id = $upd_id");
                                            }
                                        } else {
                                            // Job has unassigned (Assign / Blue) or in-progress (Orange) tasks!
                                            // If it was prematurely marked as Despatched, revert it to prevent false dispatch date
                                            if ($row['job_status'] === 'Despatched') {
                                                $upd_id = (int)$row['job_id'];
                                                $has_any_assigned = false;
                                                foreach ($taskVals as $tv) {
                                                    if ($tv !== 'N/A' && $tv !== 'NA' && $tv !== '-' && $tv !== '') {
                                                        $has_any_assigned = true;
                                                        break;
                                                    }
                                                }
                                                $revert_status = $has_any_assigned ? 'Inprocess' : 'Need to Assign';
                                                $row['job_status'] = $revert_status;
                                                $row['despatched_date'] = null;
                                                $mysqli->query("UPDATE unique_xml_jobs SET job_status = '$revert_status', despatched_date = NULL WHERE job_id = $upd_id");
                                                $mysqli->query("UPDATE jobs SET dispatch_date = NULL WHERE job_id = $upd_id");
                                            }
                                        }
                                    }
                            ?>
                            <tr>
                                <td class="fw-bold sticky-col-1"><?= $i ?></td>
                                <td class="sticky-col-2"><?= $is_tracked ? formatDateTime($row['rec_date'], 'd-M-Y H:i') : '-' ?></td>
                                <td class="text-start" title="<?= h($row['mail_subject'] ?? '') ?>"><?= !empty($row['mail_subject']) ? h($row['mail_subject']) : '-' ?></td>
                                <td class="text-primary fw-bold text-start sticky-col-3" title="<?= h($row['team_client_name'] ?: $row['client_name']) ?>"><?= h($row['team_client_name'] ?: $row['client_name']) ?></td>
                                <td class="text-start sticky-col-4" title="<?= h($row['journal_issue']) ?>"><?= h($row['journal_issue']) ?: '-' ?></td>
                                <td class="text-start" title="<?= h($row['path'] ?? '') ?>"><?= !empty($row['path']) ? h($row['path']) : '-' ?></td>
                                <td><span class="fw-bold text-dark" style="font-size: 12px;"><?= h($row['article']) ?: '-' ?></span></td>
                                
                                
                                                                                            
                                <td>
                                    <?php if(!empty($row['nlm']) && $row['nlm'] !== '-'): ?>
                                        <span class="badge-cyan"><?= h($row['nlm']) ?></span>
                                    <?php else: ?><span class="text-muted">-</span><?php endif; ?>
                                </td>
                                <td>
                                    <?php if(!empty($row['jats']) && $row['jats'] !== '-'): ?>
                                        <span class="badge-cyan"><?= h($row['jats']) ?></span>
                                    <?php else: ?><span class="text-muted">-</span><?php endif; ?>
                                </td>
                                <td>
                                    <?php if(!empty($row['clockss']) && $row['clockss'] !== '-'): ?>
                                        <span class="badge-cyan"><?= h($row['clockss']) ?></span>
                                    <?php else: ?><span class="text-muted">-</span><?php endif; ?>
                                </td>
                                <td>
                                    <?php if(!empty($row['scielo']) && $row['scielo'] !== '-'): ?>
                                        <span class="badge-cyan"><?= h($row['scielo']) ?></span>
                                    <?php else: ?><span class="text-muted">-</span><?php endif; ?>
                                </td>
                                <td>
                                    <?php if(!empty($row['ebsco']) && $row['ebsco'] !== '-'): ?>
                                        <span class="badge-cyan"><?= h($row['ebsco']) ?></span>
                                    <?php else: ?><span class="text-muted">-</span><?php endif; ?>
                                </td>
                                <td>
                                    <?php if(!empty($row['pubmed']) && $row['pubmed'] !== '-'): ?>
                                        <span class="badge-cyan"><?= h($row['pubmed']) ?></span>
                                    <?php else: ?><span class="text-muted">-</span><?php endif; ?>
                                </td>
                                <td>
                                    <?php if(!empty($row['biblat']) && $row['biblat'] !== '-'): ?>
                                        <span class="badge-cyan"><?= h($row['biblat']) ?></span>
                                    <?php else: ?><span class="text-muted">-</span><?php endif; ?>
                                </td>
                                <td>
                                    <?php if(!empty($row['doaj']) && $row['doaj'] !== '-'): ?>
                                        <span class="badge-cyan"><?= h($row['doaj']) ?></span>
                                    <?php else: ?><span class="text-muted">-</span><?php endif; ?>
                                </td>
                                
                                <td>
                                    <?php if(!empty($row['html']) && $row['html'] !== '-'): ?>
                                        <span class="badge-cyan"><?= h($row['html']) ?></span>
                                    <?php else: ?><span class="text-muted">-</span><?php endif; ?>
                                </td>
                                <td>
                                    <?php if(!empty($row['new_html']) && $row['new_html'] !== '-'): ?>
                                        <span class="badge-cyan"><?= h($row['new_html']) ?></span>
                                    <?php else: ?><span class="text-muted">-</span><?php endif; ?>
                                </td>
                                <td>
                                    <?php if(!empty($row['direct_html']) && $row['direct_html'] !== '-'): ?>
                                        <span class="badge-cyan"><?= h($row['direct_html']) ?></span>
                                    <?php else: ?><span class="text-muted">-</span><?php endif; ?>
                                </td>  
                                <td>
                                    <?php 
                                    // Status check pandrom
                                    $j_stat = ($is_tracked && !empty($row['job_status'])) ? h(trim((string)$row['job_status'])) : '';
                                    
                                    // Empty-ah illana dash (-) nu iruntha "Need to Assign" nu set pandrom
                                    if ($j_stat === '' || $j_stat === '-') {
                                        $j_stat = 'Need to Assign';
                                    }
                                    
                                    $badge_class = 'badge-blue'; // Default color (Blue for Need to Assign)
                                    
                                    if (strtolower($j_stat) === 'inprocess' || strtolower($j_stat) === 'in progress') {
                                        $badge_class = 'status-inprocess'; // Orange
                                    } elseif (strtolower($j_stat) === 'despatched') {
                                        $badge_class = 'status-despatched'; // Green
                                    }
                                    
                                    echo "<span class=\"{$badge_class}\">{$j_stat}</span>";
                                    ?>
                                </td>
                                <td class="fw-bold"><?= $is_tracked && !empty($row['tat_to_client']) ? formatDateTime($row['tat_to_client'], 'd-M-Y') : '-' ?></td>
                                <!-- <td><?= $is_tracked && !empty($row['missed_tat']) ? h($row['missed_tat']) : '-' ?></td> -->
                                 <!-- <td>
    <?php 
    if ($is_tracked && !empty($row['tat_to_client'])) {
        $today_ts = strtotime(date('Y-m-d'));
        $tat_ts = strtotime($row['tat_to_client']);
        
        // Logic: If today is past TAT date AND job is not yet Despatched
        if ($today_ts > $tat_ts && $row['job_status'] !== 'Despatched') {
            echo '<span class="badge bg-danger">Yes</span>';
            
            // Optional: Automatically update DB if you want to store 'Yes'
            // $mysqli->query("UPDATE unique_xml_jobs SET missed_tat='Yes' WHERE job_id=".$row['job_id']);
        } else {
            // Show existing value or No
            echo !empty($row['missed_tat']) ? h($row['missed_tat']) : '-';
        }
    } else {
        echo '-';
    }
    ?>
</td> -->

<td class="border-missed-tat">
    <?php 
    if ($is_tracked && !empty($row['tat_to_client'])) {
        $today_ts = strtotime(date('Y-m-d'));
        $tat_ts = strtotime($row['tat_to_client']);
        
        // If today is past TAT date AND job is not yet Despatched
        if ($today_ts > $tat_ts && $row['job_status'] !== 'Despatched') {
            $diff = $today_ts - $tat_ts;
            $days = floor($diff / (60 * 60 * 24)); // Convert seconds to days
            $dayText = ($days > 1) ? " days" : " day";
            echo '<span class="badge bg-danger">' . $days . $dayText . '</span>';
        } else {
            echo !empty($row['missed_tat']) ? h($row['missed_tat']) : '-';
        }
    } else {
        echo '-';
    }
    ?>
</td>
                               
                                <td><?= h($row['instruction_to_image']) ?: '-' ?></td>
                                <td class="text-start" title="<?= h($row['image_path'] ?? '') ?>"><?= !empty($row['image_path']) ? h($row['image_path']) : '-' ?></td>
                              
                                <!-- Exact Columns Assigned Users -->
                                <?php if($is_tracked): 
                                    $valImg        = $taskVals['valImg'];
                                    $valTblMed     = $taskVals['valTblMed'];
                                    $valTblComp    = $taskVals['valTblComp'];
                                    $valTblQc      = $taskVals['valTblQc'];
                                    $valWp         = $taskVals['valWp'];
                                    $valNlm        = $taskVals['valNlm'];
                                    $valJats       = $taskVals['valJats'];
                                    $valClockss    = $taskVals['valClockss'];
                                    $valScielo     = $taskVals['valScielo'];
                                    $valEbsco      = $taskVals['valEbsco'];
                                    $valXmlMed     = $taskVals['valXmlMed'];
                                    $valXmlComp    = $taskVals['valXmlComp'];
                                    $valXmlQc      = $taskVals['valXmlQc'];
                                    $valPubmed     = $taskVals['valPubmed'];
                                    $valBiblat     = $taskVals['valBiblat'];
                                    $valDoaj       = $taskVals['valDoaj'];
                                    $valDoajPubBib = $taskVals['valDoajPubBib'];
                                    $valHtml       = $taskVals['valHtml'];
                                    $valNhtml      = $taskVals['valNhtml'];
                                    $valDhtml      = $taskVals['valDhtml'];
                                    $valHtmlQc     = $taskVals['valHtmlQc'];
                                    $valQc         = $taskVals['valQc'];
                                ?>
                                    <td class="<?= getUserColorClass($valImg) ?>"><?= renderUserVal($valImg) ?></td>
                                    <td class="<?= getUserColorClass($valTblMed) ?>"><?= renderUserVal($valTblMed) ?></td>
                                    <td class="<?= getUserColorClass($valTblComp) ?>"><?= renderUserVal($valTblComp) ?></td>
                                    <td class="<?= getUserColorClass($valTblQc) ?>"><?= renderUserVal($valTblQc) ?></td>
                                    <td class="<?= getUserColorClass($valWp) ?>"><?= renderUserVal($valWp) ?></td>
                                    
                                    <td class="<?= getUserColorClass($valNlm) ?>"><?= renderUserVal($valNlm) ?></td>
                                    <td class="<?= getUserColorClass($valJats) ?>"><?= renderUserVal($valJats) ?></td>
                                    <td class="<?= getUserColorClass($valClockss) ?>"><?= renderUserVal($valClockss) ?></td>
                                    <td class="<?= getUserColorClass($valScielo) ?>"><?= renderUserVal($valScielo) ?></td>
                                    <td class="<?= getUserColorClass($valEbsco) ?>"><?= renderUserVal($valEbsco) ?></td>
                                    <td class="<?= getUserColorClass($valXmlMed) ?>"><?= renderUserVal($valXmlMed) ?></td>
                                    <td class="<?= getUserColorClass($valXmlComp) ?>"><?= renderUserVal($valXmlComp) ?></td>
                                    <td class="<?= getUserColorClass($valXmlQc) ?>"><?= renderUserVal($valXmlQc) ?></td>
                                    <td class="<?= getUserColorClass($valPubmed) ?>"><?= renderUserVal($valPubmed) ?></td>
                                    <td class="<?= getUserColorClass($valBiblat) ?>"><?= renderUserVal($valBiblat) ?></td>
                                    <td class="<?= getUserColorClass($valDoaj) ?>"><?= renderUserVal($valDoaj) ?></td>
                                    <td class="<?= getUserColorClass($valDoajPubBib) ?>"><?= renderUserVal($valDoajPubBib) ?></td>
                                    <td class="<?= getUserColorClass($valHtml) ?>"><?= renderUserVal($valHtml) ?></td>
                                    <td class="<?= getUserColorClass($valNhtml) ?>"><?= renderUserVal($valNhtml) ?></td>
                                    <td class="<?= getUserColorClass($valDhtml) ?>"><?= renderUserVal($valDhtml) ?></td>
                                    <td class="<?= getUserColorClass($valHtmlQc) ?>"><?= renderUserVal($valHtmlQc) ?></td>

                                    <td class="<?= getUserColorClass($valQc) ?>"><?= renderUserVal($valQc) ?></td>
                                <?php else: ?>
                                    <td colspan="22" class="bg-cell-unassigned text-center">-</td>
                                <?php endif; ?>
                                
                                <td>
                                    <?php 
                                    // Strictly show Despatched Date ONLY when ALL tasks are 100% completed (Zero Blue and Zero Orange)
                                    if ($is_tracked && isJobFullyCompleted($taskVals) && !empty($row['despatched_date']) && $row['despatched_date'] !== '0000-00-00' && $row['despatched_date'] !== '0000-00-00 00:00:00') {
                                        echo formatDateTime($row['despatched_date'], 'd-M-Y H:i');
                                    } else {
                                        echo '-';
                                    }
                                    ?>
                                </td>
                                <!-- <td><?= $is_tracked && !empty($row['Billed']) ? h($row['Billed']) : '-' ?></td> -->

                                <td>
                                    <?php if($is_tracked && !empty($row['remarks'])): ?>
                                        <div class="text-truncate-custom" title="<?= h($row['remarks']) ?>"><?= h($row['remarks']) ?></div>
                                    <?php else: ?>-<?php endif; ?>
                                </td>
                                
                                <td class="align-middle sticky-act-col">
                                    <div class="d-flex justify-content-center gap-1">
                                        <!-- Edit Job Button -->
                                        <button class="btn btn-sm btn-primary py-0 px-2 shadow-sm" title="Edit Job"
                                            onclick="openJobModal(this)"
                                            data-job-id="<?= $row['job_id'] ?>"
                                            data-client-id="<?= $row['client_id'] ?>"
                                            data-rec-date="<?= $recDateRaw ?>"
                                            data-mail-subject="<?= h($row['mail_subject'] ?? '') ?>"
                                            data-journal="<?= h(!empty($row['journal_issue']) ? $row['journal_issue'] : trim(($row['journal_name_client'] ?? '') . ' ' . ($row['issue'] ?? ''))) ?>"
                                            data-path="<?= h($row['path'] ?? '') ?>"
                                            data-articles="<?= h($row['articles'] ?? '') ?>"
                                            data-nlm="<?= h($row['nlm'] ?? '') ?>"
                                            data-jats="<?= h($row['jats'] ?? '') ?>"
                                            data-clockss="<?= h($row['clockss'] ?? '') ?>"
                                            data-scielo="<?= h($row['scielo'] ?? '') ?>"
                                            data-ebsco="<?= h($row['ebsco'] ?? '') ?>"
                                            data-pubmed="<?= h($row['pubmed'] ?? '') ?>"
                                            data-biblat="<?= h($row['biblat'] ?? '') ?>"
                                            data-doaj="<?= h($row['doaj'] ?? '') ?>"
                                            data-html="<?= h($row['html'] ?? '') ?>"
                                            data-new-html="<?= h($row['new_html'] ?? '') ?>"
                                            data-direct-html="<?= h($row['direct_html'] ?? '') ?>"
                                            data-tat="<?= $tatModalVal ?>"
                                            data-missed-tat="<?= h($row['missed_tat'] ?? '') ?>"
                                            data-job-status="<?= h($row['job_status'] ?? '') ?>"
                                            data-despatched-date="<?= !empty($row['despatched_date']) ? date('Y-m-d\TH:i', strtotime($row['despatched_date'])) : '' ?>"
                                            data-instruction="<?= h($row['instruction_to_image'] ?? '') ?>"
                                            data-image-path="<?= h($row['image_path'] ?? '') ?>"
                                            data-remarks="<?= h($row['remarks'] ?? '') ?>">
                                            <i class="fas fa-edit"></i>
                                        </button>

                                        <!-- INSERT THE DELETE BUTTON HERE -->
        <button class="btn btn-sm btn-danger py-0 px-2 shadow-sm" title="Delete Job" 
                onclick="deleteJob(<?= $row['job_id'] ?>)">
            <i class="fas fa-trash"></i>
        </button>

                                        <!-- Assign TM Button -->
                                        <?php if($is_tracked && $can_assign && ($has_orange_assigned || !$has_any_completed)): ?>
                                               <button class="btn btn-sm btn-warning py-0 px-2 shadow-sm" title="Assign to TMs"
                                                onclick="openAssignModal(this)"
                                                data-job-id="<?= $row['job_id'] ?>"
                                                data-img="<?= h($row['Image_user'] ?? '') ?>"
                                                data-tbl-med="<?= h($row['table_medium_user'] ?? '') ?>"
                                                data-tbl-comp="<?= h($row['table_complex_user'] ?? '') ?>"
                                                data-tbl-qc="<?= h($row['table_qc_user'] ?? '') ?>"
                                                data-wp="<?= h($row['WPContent_user'] ?? '') ?>"
                                                data-nlm="<?= h($row['nlm_user'] ?? '') ?>"
                                                data-jats="<?= h($row['jats_user'] ?? '') ?>"
                                                data-clockss="<?= h($row['clockss_user'] ?? '') ?>"
                                                data-scielo="<?= h($row['Scielo_user'] ?? '') ?>"
                                                data-ebsco="<?= h($row['ebsco_user'] ?? '') ?>"
                                                data-xml-med="<?= h($row['xml_medium_user'] ?? '') ?>"
                                                data-xml-comp="<?= h($row['xml_complex_user'] ?? '') ?>"
                                                data-xml-qc="<?= h($row['xml_qc_user'] ?? '') ?>"
                                                data-pubmed="<?= h($row['pubmed_user'] ?? '') ?>"
                                                data-biblat="<?= h($row['biblat_user'] ?? '') ?>"
                                                data-doaj="<?= h($row['doaj_user'] ?? '') ?>"
                                                data-doaj-pub-bib="<?= h($row['doaj_pubmed_biblat_user'] ?? '') ?>"
                                                data-html="<?= h($row['HTML_user'] ?? '') ?>"
                                                data-nhtml="<?= h($row['new_html_user'] ?? '') ?>"
                                                data-dhtml="<?= h($row['direct_html_user'] ?? '') ?>"
                                                data-html-qc="<?= h($row['html_qc_user'] ?? '') ?>"
                                                data-qc="<?= h($row['QC_user'] ?? '') ?>"
                                                
                                                data-val-img="<?= h($row['instruction_to_image'] ?? '') ?>"
                                                data-val-nlm="<?= h($row['nlm'] ?? '') ?>"
                                                data-val-jats="<?= h($row['jats'] ?? '') ?>"
                                                data-val-clockss="<?= h($row['clockss'] ?? '') ?>"
                                                data-val-scielo="<?= h($row['scielo'] ?? '') ?>"
                                                data-val-ebsco="<?= h($row['ebsco'] ?? '') ?>"
                                                data-val-pubmed="<?= h($row['pubmed'] ?? '') ?>"
                                                data-val-biblat="<?= h($row['biblat'] ?? '') ?>"
                                                data-val-doaj="<?= h($row['doaj'] ?? '') ?>"
                                                data-val-html="<?= h($row['html'] ?? '') ?>"
                                                data-val-nhtml="<?= h($row['new_html'] ?? '') ?>"
                                                data-val-dhtml="<?= h($row['direct_html'] ?? '') ?>"
                                                >
                                                <i class="fas fa-user-tag"></i>
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; else: ?>
                            <tr>
                                <td colspan="33" class="text-center py-4 text-muted">
                                    <i class="fas fa-inbox fa-2x mb-2"></i>
                                    <h6>No XML jobs found</h6>
                                    <p class="mb-0">Try adjusting your filters or add a new job.</p>
                                </td>
                            </tr>
                            <?php endif; ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <td class="sticky-col-1 fw-bold text-center"></td>
                                <td class="sticky-col-2 fw-bold text-center"></td>
                                <td class="fw-bold text-center"></td>
                                <td class="sticky-col-3 fw-bold text-center"></td>
                                <td class="sticky-col-4 fw-bold text-center text-uppercase">TOTAL</td>
                                <td class="fw-bold text-center"></td>
                                <td class="fw-bold text-center text-dark" style="font-size: 12px;"><?= $tot_articles > 0 ? $tot_articles : '-' ?></td>
                                
                                <td><span class="badge-cyan fw-bold"><?= $tot_nlm > 0 ? $tot_nlm : '-' ?></span></td>
                                <td><span class="badge-cyan fw-bold"><?= $tot_jats > 0 ? $tot_jats : '-' ?></span></td>
                                <td><span class="badge-cyan fw-bold"><?= $tot_clockss > 0 ? $tot_clockss : '-' ?></span></td>
                                <td><span class="badge-cyan fw-bold"><?= $tot_scielo > 0 ? $tot_scielo : '-' ?></span></td>
                                <td><span class="badge-cyan fw-bold"><?= $tot_ebsco > 0 ? $tot_ebsco : '-' ?></span></td>
                                <td><span class="badge-cyan fw-bold"><?= $tot_pubmed > 0 ? $tot_pubmed : '-' ?></span></td>
                                <td><span class="badge-cyan fw-bold"><?= $tot_biblat > 0 ? $tot_biblat : '-' ?></span></td>
                                <td><span class="badge-cyan fw-bold"><?= $tot_doaj > 0 ? $tot_doaj : '-' ?></span></td>
                                
                                <td><span class="badge-cyan fw-bold"><?= $tot_html > 0 ? $tot_html : '-' ?></span></td>
                                <td><span class="badge-cyan fw-bold"><?= $tot_new_html > 0 ? $tot_new_html : '-' ?></span></td>
                                <td><span class="badge-cyan fw-bold"><?= $tot_direct_html > 0 ? $tot_direct_html : '-' ?></span></td>
                                
                                <td>-</td>
                                <td>-</td>
                                <td class="border-missed-tat">-</td>
                                
                                <td>-</td>
                                <td>-</td>
                                <td>-</td>
                                <td>-</td>
                                <td>-</td>
                                <td>-</td>
                                <td>-</td>
                                <td>-</td>
                                <td>-</td>
                                <td>-</td>
                                <td>-</td>
                                <td>-</td>
                                <td>-</td>
                                <td>-</td>
                                <td>-</td>
                                <td>-</td>
                                <td>-</td>
                                <td>-</td>
                                <td>-</td>
                                <td class="sticky-act-col"></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>

        <!-- Reworks and Corrections Data Table -->
        <div class="card shadow-sm border mt-4 mb-4">
            <div class="card-header py-2 d-flex justify-content-between align-items-center" style="background-color: #5e6b77; color: #ffffff;">
                <h6 class="mb-0 fw-bold" style="font-size: 14px;"><i class="fas fa-tools me-2"></i>Reworks, Corrections & Samples</h6>
                <span class="badge bg-light text-dark fw-bold"><?= count($rework_jobs) ?> Records</span>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-bordered mb-0" id="reworkTable">
                        <thead>
                            <tr>
                                <th class="sticky-col-1">S.No</th>
                                <th class="sticky-col-2">Rec Date (Time)</th>
                                <th>Mail Subject</th>
                                <th class="sticky-col-3">Client Name</th>
                                <th class="sticky-col-4">Journal / Issue</th>
                                <th>Path</th>
                                <th>No.of Article</th>
                                
                                <th>NLM</th>
                                <th>JATS</th>
                                <th>Clockss</th>
                                <th>Scielo</th>
                                <th>EBSCO</th>
                                <th>PubMed</th>
                                <th>Biblat</th>
                                <th>DOAJ</th>
                                
                                <th>HTML</th>
                                <th>New HTML</th>
                                <th>Direct HTML</th>
                                <th>Job Status</th>
                                <th>TAT</th>
                                <th class="border-missed-tat">Missed TAT</th>
                                
                                <th>Img Inst.</th>
                                <th>Image Path</th>

                                <th>Image</th>
                                <th>Table Medium</th>
                                <th>Table Complex</th>
                                <th>Table QC</th>
                                <th>WP</th>
                                <th>NLM</th>
                                <th>JATS</th>
                                <th>Clockss</th>
                                <th>Scielo</th>
                                <th>EBSCO</th>
                                <th>XML Medium</th>
                                <th>XML Complex</th>
                                <th>XML QC</th>
                                <th>PubMed</th>
                                <th>Biblat</th>
                                <th>DOAJ</th>
                                <th>DOAJ/PubMed/Biblat QC</th>
                                <th>HTML</th>
                                <th>New HTML</th>
                                <th>Direct HTML</th>
                                <th>HTML QC</th>
                                <th>QC</th>
                                
                                <th>Despatched Date</th>
                                <th>Remarks</th>
                                <th class="sticky-act-col">Act.</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($rework_jobs) > 0): $k=0;
                                foreach($rework_jobs as $row): $k=$k+1; 
                                    $is_tracked = !empty($row['rec_date']);
                                    
                                    // Raw value formatted for Datetime-Local Picker
                                    $recDateRaw = (!empty($row['rec_date']) && $row['rec_date'] != '0000-00-00 00:00:00') ? date('Y-m-d\TH:i', strtotime($row['rec_date'])) : '';
                                    
                                    // Parse TAT Date for the picker
                                    $tatValRaw = $row['tat_to_client'];
                                    $tatModalVal = '';
                                    if(!empty($tatValRaw)) {
                                        $tTime = strtotime($tatValRaw);
                                        if($tTime) $tatModalVal = date('Y-m-d', $tTime);
                                    }

                                    // --- STRICT AUTO-DISPATCH CHECK FOR REMARKS AND CORRECTIONS ---
                                    $taskVals = $is_tracked ? getJobTaskStatusList($row) : [];
                                    $has_orange_assigned = false;
                                    $has_any_completed   = false;
                                    if ($is_tracked) {
                                        foreach ($taskVals as $col_val) {
                                            $color = getUserColorClass($col_val);
                                            if ($color === 'bg-cell-assigned' || $color === 'bg-cell-preassigned') {
                                                $has_orange_assigned = true;
                                            }
                                            if ($color === 'bg-cell-completed') {
                                                $has_any_completed = true;
                                            }
                                        }
                                        $is_completed = isJobFullyCompleted($taskVals);
                                        // For Rework/Correction jobs: preserve job_status = 'Rework/Correction' so it strictly stays in this table, but record dispatched date
                                        if ($is_completed) {
                                            if (empty($row['despatched_date']) || $row['despatched_date'] == '0000-00-00' || $row['despatched_date'] == '0000-00-00 00:00:00') {
                                                $row['despatched_date'] = date('Y-m-d H:i:s'); 
                                                $upd_id = (int)$row['job_id'];
                                                $upd_date = $row['despatched_date'];
                                                $mysqli->query("UPDATE unique_xml_jobs SET despatched_date = '$upd_date' WHERE job_id = $upd_id");
                                            }
                                        } else {
                                            // If tasks are still in Assign or In-Progress, clear any premature dispatched date
                                            if (!empty($row['despatched_date']) && $row['despatched_date'] !== '0000-00-00') {
                                                $upd_id = (int)$row['job_id'];
                                                $row['despatched_date'] = null;
                                                $mysqli->query("UPDATE unique_xml_jobs SET despatched_date = NULL WHERE job_id = $upd_id");
                                            }
                                        }
                                    }
                                    $is_rework_done = $is_tracked && ($is_completed || (!empty($row['despatched_date']) && $row['despatched_date'] !== '0000-00-00' && $row['despatched_date'] !== '0000-00-00 00:00:00'));
                            ?>
                            <tr class="<?= $is_rework_done ? 'row-rework-completed' : '' ?>">
                                <td class="fw-bold sticky-col-1"><?= $k ?></td>
                                <td class="sticky-col-2"><?= $is_tracked ? formatDateTime($row['rec_date'], 'd-M-Y H:i') : '-' ?></td>
                                <td class="text-start" title="<?= h($row['mail_subject'] ?? '') ?>"><?= !empty($row['mail_subject']) ? h($row['mail_subject']) : '-' ?></td>
                                <td class="text-primary fw-bold text-start sticky-col-3" title="<?= h($row['team_client_name'] ?: $row['client_name']) ?>"><?= h($row['team_client_name'] ?: $row['client_name']) ?></td>
                                <td class="text-start sticky-col-4" title="<?= h($row['journal_issue']) ?>"><?= h($row['journal_issue']) ?: '-' ?></td>
                                <td class="text-start" title="<?= h($row['path'] ?? '') ?>"><?= !empty($row['path']) ? h($row['path']) : '-' ?></td>
                                <td><span class="fw-bold text-dark" style="font-size: 12px;"><?= h($row['article']) ?: '-' ?></span></td>
                                
                                <td>
                                    <?php if(!empty($row['nlm']) && $row['nlm'] !== '-'): ?>
                                        <span class="badge-cyan"><?= h($row['nlm']) ?></span>
                                    <?php else: ?><span class="text-muted">-</span><?php endif; ?>
                                </td>
                                <td>
                                    <?php if(!empty($row['jats']) && $row['jats'] !== '-'): ?>
                                        <span class="badge-cyan"><?= h($row['jats']) ?></span>
                                    <?php else: ?><span class="text-muted">-</span><?php endif; ?>
                                </td>
                                <td>
                                    <?php if(!empty($row['clockss']) && $row['clockss'] !== '-'): ?>
                                        <span class="badge-cyan"><?= h($row['clockss']) ?></span>
                                    <?php else: ?><span class="text-muted">-</span><?php endif; ?>
                                </td>
                                <td>
                                    <?php if(!empty($row['scielo']) && $row['scielo'] !== '-'): ?>
                                        <span class="badge-cyan"><?= h($row['scielo']) ?></span>
                                    <?php else: ?><span class="text-muted">-</span><?php endif; ?>
                                </td>
                                <td>
                                    <?php if(!empty($row['ebsco']) && $row['ebsco'] !== '-'): ?>
                                        <span class="badge-cyan"><?= h($row['ebsco']) ?></span>
                                    <?php else: ?><span class="text-muted">-</span><?php endif; ?>
                                </td>
                                <td>
                                    <?php if(!empty($row['pubmed']) && $row['pubmed'] !== '-'): ?>
                                        <span class="badge-cyan"><?= h($row['pubmed']) ?></span>
                                    <?php else: ?><span class="text-muted">-</span><?php endif; ?>
                                </td>
                                <td>
                                    <?php if(!empty($row['biblat']) && $row['biblat'] !== '-'): ?>
                                        <span class="badge-cyan"><?= h($row['biblat']) ?></span>
                                    <?php else: ?><span class="text-muted">-</span><?php endif; ?>
                                </td>
                                <td>
                                    <?php if(!empty($row['doaj']) && $row['doaj'] !== '-'): ?>
                                        <span class="badge-cyan"><?= h($row['doaj']) ?></span>
                                    <?php else: ?><span class="text-muted">-</span><?php endif; ?>
                                </td>
                                
                                <td>
                                    <?php if(!empty($row['html']) && $row['html'] !== '-'): ?>
                                        <span class="badge-cyan"><?= h($row['html']) ?></span>
                                    <?php else: ?><span class="text-muted">-</span><?php endif; ?>
                                </td>
                                <td>
                                    <?php if(!empty($row['new_html']) && $row['new_html'] !== '-'): ?>
                                        <span class="badge-cyan"><?= h($row['new_html']) ?></span>
                                    <?php else: ?><span class="text-muted">-</span><?php endif; ?>
                                </td>
                                <td>
                                    <?php if(!empty($row['direct_html']) && $row['direct_html'] !== '-'): ?>
                                        <span class="badge-cyan"><?= h($row['direct_html']) ?></span>
                                    <?php else: ?><span class="text-muted">-</span><?php endif; ?>
                                </td>  
                                <td>
                                    <?php if (trim((string)($row['job_status'] ?? '')) === 'Sample'): ?>
                                        <span class="badge" style="background-color: #0dcaf0; color: #000; font-weight: 700; padding: 3px 10px; border-radius: 12px; font-size: 10px;">Sample</span>
                                    <?php else: ?>
                                        <span class="badge" style="background-color: #6f42c1; color: #fff; font-weight: 700; padding: 3px 10px; border-radius: 12px; font-size: 10px;">Rework/Correction</span>
                                    <?php endif; ?>
                                </td>
                                <td class="fw-bold"><?= $is_tracked && !empty($row['tat_to_client']) ? formatDateTime($row['tat_to_client'], 'd-M-Y') : '-' ?></td>
                                <td class="border-missed-tat">
                                    <?php 
                                    if ($is_tracked && !empty($row['tat_to_client'])) {
                                        $today_ts = strtotime(date('Y-m-d'));
                                        $tat_ts = strtotime($row['tat_to_client']);
                                        
                                        if ($today_ts > $tat_ts && empty($row['despatched_date'])) {
                                            $diff = $today_ts - $tat_ts;
                                            $days = floor($diff / (60 * 60 * 24));
                                            $dayText = ($days > 1) ? " days" : " day";
                                            echo '<span class="badge bg-danger">' . $days . $dayText . '</span>';
                                        } else {
                                            echo !empty($row['missed_tat']) ? h($row['missed_tat']) : '-';
                                        }
                                    } else {
                                        echo '-';
                                    }
                                    ?>
                                </td>
                                
                                <td><?= h($row['instruction_to_image']) ?: '-' ?></td>
                                <td class="text-start" title="<?= h($row['image_path'] ?? '') ?>"><?= !empty($row['image_path']) ? h($row['image_path']) : '-' ?></td>
                              
                                <!-- Exact Columns Assigned Users -->
                                <?php if($is_tracked): 
                                    $valImg        = $taskVals['valImg'];
                                    $valTblMed     = $taskVals['valTblMed'];
                                    $valTblComp    = $taskVals['valTblComp'];
                                    $valTblQc      = $taskVals['valTblQc'];
                                    $valWp         = $taskVals['valWp'];
                                    $valNlm        = $taskVals['valNlm'];
                                    $valJats       = $taskVals['valJats'];
                                    $valClockss    = $taskVals['valClockss'];
                                    $valScielo     = $taskVals['valScielo'];
                                    $valEbsco      = $taskVals['valEbsco'];
                                    $valXmlMed     = $taskVals['valXmlMed'];
                                    $valXmlComp    = $taskVals['valXmlComp'];
                                    $valXmlQc      = $taskVals['valXmlQc'];
                                    $valPubmed     = $taskVals['valPubmed'];
                                    $valBiblat     = $taskVals['valBiblat'];
                                    $valDoaj       = $taskVals['valDoaj'];
                                    $valDoajPubBib = $taskVals['valDoajPubBib'];
                                    $valHtml       = $taskVals['valHtml'];
                                    $valNhtml      = $taskVals['valNhtml'];
                                    $valDhtml      = $taskVals['valDhtml'];
                                    $valHtmlQc     = $taskVals['valHtmlQc'];
                                    $valQc         = $taskVals['valQc'];
                                ?>
                                    <td class="<?= getUserColorClass($valImg) ?>"><?= renderUserVal($valImg) ?></td>
                                    <td class="<?= getUserColorClass($valTblMed) ?>"><?= renderUserVal($valTblMed) ?></td>
                                    <td class="<?= getUserColorClass($valTblComp) ?>"><?= renderUserVal($valTblComp) ?></td>
                                    <td class="<?= getUserColorClass($valTblQc) ?>"><?= renderUserVal($valTblQc) ?></td>
                                    <td class="<?= getUserColorClass($valWp) ?>"><?= renderUserVal($valWp) ?></td>
                                    
                                    <td class="<?= getUserColorClass($valNlm) ?>"><?= renderUserVal($valNlm) ?></td>
                                    <td class="<?= getUserColorClass($valJats) ?>"><?= renderUserVal($valJats) ?></td>
                                    <td class="<?= getUserColorClass($valClockss) ?>"><?= renderUserVal($valClockss) ?></td>
                                    <td class="<?= getUserColorClass($valScielo) ?>"><?= renderUserVal($valScielo) ?></td>
                                    <td class="<?= getUserColorClass($valEbsco) ?>"><?= renderUserVal($valEbsco) ?></td>
                                    <td class="<?= getUserColorClass($valXmlMed) ?>"><?= renderUserVal($valXmlMed) ?></td>
                                    <td class="<?= getUserColorClass($valXmlComp) ?>"><?= renderUserVal($valXmlComp) ?></td>
                                    <td class="<?= getUserColorClass($valXmlQc) ?>"><?= renderUserVal($valXmlQc) ?></td>
                                    <td class="<?= getUserColorClass($valPubmed) ?>"><?= renderUserVal($valPubmed) ?></td>
                                    <td class="<?= getUserColorClass($valBiblat) ?>"><?= renderUserVal($valBiblat) ?></td>
                                    <td class="<?= getUserColorClass($valDoaj) ?>"><?= renderUserVal($valDoaj) ?></td>
                                    <td class="<?= getUserColorClass($valDoajPubBib) ?>"><?= renderUserVal($valDoajPubBib) ?></td>
                                    <td class="<?= getUserColorClass($valHtml) ?>"><?= renderUserVal($valHtml) ?></td>
                                    <td class="<?= getUserColorClass($valNhtml) ?>"><?= renderUserVal($valNhtml) ?></td>
                                    <td class="<?= getUserColorClass($valDhtml) ?>"><?= renderUserVal($valDhtml) ?></td>
                                    <td class="<?= getUserColorClass($valHtmlQc) ?>"><?= renderUserVal($valHtmlQc) ?></td>

                                    <td class="<?= getUserColorClass($valQc) ?>"><?= renderUserVal($valQc) ?></td>
                                <?php else: ?>
                                    <td colspan="22" class="bg-cell-unassigned text-center">-</td>
                                <?php endif; ?>
                                
                                <td>
                                    <?php 
                                    // Strictly show Despatched Date ONLY when ALL tasks are 100% completed (Zero Blue and Zero Orange)
                                    if ($is_tracked && isJobFullyCompleted($taskVals) && !empty($row['despatched_date']) && $row['despatched_date'] !== '0000-00-00' && $row['despatched_date'] !== '0000-00-00 00:00:00') {
                                        echo formatDateTime($row['despatched_date'], 'd-M-Y H:i');
                                    } else {
                                        echo '-';
                                    }
                                    ?>
                                </td>

                                <td>
                                    <?php if($is_tracked && !empty($row['remarks'])): ?>
                                        <div class="text-truncate-custom" title="<?= h($row['remarks']) ?>"><?= h($row['remarks']) ?></div>
                                    <?php else: ?>-<?php endif; ?>
                                </td>
                                
                                <td class="align-middle sticky-act-col">
                                    <div class="d-flex justify-content-center gap-1">
                                        <!-- Edit Job Button -->
                                        <button class="btn btn-sm btn-primary py-0 px-2 shadow-sm" title="Edit Job"
                                            onclick="openJobModal(this)"
                                            data-job-id="<?= $row['job_id'] ?>"
                                            data-client-id="<?= $row['client_id'] ?>"
                                            data-rec-date="<?= $recDateRaw ?>"
                                            data-mail-subject="<?= h($row['mail_subject'] ?? '') ?>"
                                            data-journal="<?= h(!empty($row['journal_issue']) ? $row['journal_issue'] : trim(($row['journal_name_client'] ?? '') . ' ' . ($row['issue'] ?? ''))) ?>"
                                            data-path="<?= h($row['path'] ?? '') ?>"
                                            data-articles="<?= h($row['articles'] ?? '') ?>"
                                            data-nlm="<?= h($row['nlm'] ?? '') ?>"
                                            data-jats="<?= h($row['jats'] ?? '') ?>"
                                            data-clockss="<?= h($row['clockss'] ?? '') ?>"
                                            data-scielo="<?= h($row['scielo'] ?? '') ?>"
                                            data-ebsco="<?= h($row['ebsco'] ?? '') ?>"
                                            data-pubmed="<?= h($row['pubmed'] ?? '') ?>"
                                            data-biblat="<?= h($row['biblat'] ?? '') ?>"
                                            data-doaj="<?= h($row['doaj'] ?? '') ?>"
                                            data-html="<?= h($row['html'] ?? '') ?>"
                                            data-new-html="<?= h($row['new_html'] ?? '') ?>"
                                            data-direct-html="<?= h($row['direct_html'] ?? '') ?>"
                                            data-tat="<?= $tatModalVal ?>"
                                            data-missed-tat="<?= h($row['missed_tat'] ?? '') ?>"
                                            data-job-status="<?= h($row['job_status'] ?? '') ?>"
                                            data-despatched-date="<?= !empty($row['despatched_date']) ? date('Y-m-d\TH:i', strtotime($row['despatched_date'])) : '' ?>"
                                            data-instruction="<?= h($row['instruction_to_image'] ?? '') ?>"
                                            data-image-path="<?= h($row['image_path'] ?? '') ?>"
                                            data-remarks="<?= h($row['remarks'] ?? '') ?>">
                                            <i class="fas fa-edit"></i>
                                        </button>

                                        <!-- Delete Job Button -->
                                        <button class="btn btn-sm btn-danger py-0 px-2 shadow-sm" title="Delete Job" 
                                                onclick="deleteJob(<?= $row['job_id'] ?>)">
                                            <i class="fas fa-trash"></i>
                                        </button>

                                        <!-- Assign TM Button -->
                                        <?php if($is_tracked && $can_assign && ($has_orange_assigned || !$has_any_completed)): ?>
                                            <button class="btn btn-sm btn-warning py-0 px-2 shadow-sm" title="Assign to TMs"
                                                onclick="openAssignModal(this)"
                                                data-job-id="<?= $row['job_id'] ?>"
                                                data-img="<?= h($row['Image_user'] ?? '') ?>"
                                                data-tbl-med="<?= h($row['table_medium_user'] ?? '') ?>"
                                                data-tbl-comp="<?= h($row['table_complex_user'] ?? '') ?>"
                                                data-tbl-qc="<?= h($row['table_qc_user'] ?? '') ?>"
                                                data-wp="<?= h($row['WPContent_user'] ?? '') ?>"
                                                data-nlm="<?= h($row['nlm_user'] ?? '') ?>"
                                                data-jats="<?= h($row['jats_user'] ?? '') ?>"
                                                data-clockss="<?= h($row['clockss_user'] ?? '') ?>"
                                                data-scielo="<?= h($row['Scielo_user'] ?? '') ?>"
                                                data-ebsco="<?= h($row['ebsco_user'] ?? '') ?>"
                                                data-xml-med="<?= h($row['xml_medium_user'] ?? '') ?>"
                                                data-xml-comp="<?= h($row['xml_complex_user'] ?? '') ?>"
                                                data-xml-qc="<?= h($row['xml_qc_user'] ?? '') ?>"
                                                data-pubmed="<?= h($row['pubmed_user'] ?? '') ?>"
                                                data-biblat="<?= h($row['biblat_user'] ?? '') ?>"
                                                data-doaj="<?= h($row['doaj_user'] ?? '') ?>"
                                                data-doaj-pub-bib="<?= h($row['doaj_pubmed_biblat_user'] ?? '') ?>"
                                                data-html="<?= h($row['HTML_user'] ?? '') ?>"
                                                data-nhtml="<?= h($row['new_html_user'] ?? '') ?>"
                                                data-dhtml="<?= h($row['direct_html_user'] ?? '') ?>"
                                                data-html-qc="<?= h($row['html_qc_user'] ?? '') ?>"
                                                data-qc="<?= h($row['QC_user'] ?? '') ?>"
                                                
                                                data-val-img="<?= h($row['instruction_to_image'] ?? '') ?>"
                                                data-val-nlm="<?= h($row['nlm'] ?? '') ?>"
                                                data-val-jats="<?= h($row['jats'] ?? '') ?>"
                                                data-val-clockss="<?= h($row['clockss'] ?? '') ?>"
                                                data-val-scielo="<?= h($row['scielo'] ?? '') ?>"
                                                data-val-ebsco="<?= h($row['ebsco'] ?? '') ?>"
                                                data-val-pubmed="<?= h($row['pubmed'] ?? '') ?>"
                                                data-val-biblat="<?= h($row['biblat'] ?? '') ?>"
                                                data-val-doaj="<?= h($row['doaj'] ?? '') ?>"
                                                data-val-html="<?= h($row['html'] ?? '') ?>"
                                                data-val-nhtml="<?= h($row['new_html'] ?? '') ?>"
                                                data-val-dhtml="<?= h($row['direct_html'] ?? '') ?>"
                                                >
                                                <i class="fas fa-user-tag"></i>
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; else: ?>
                            <tr>
                                <td colspan="41" class="text-center py-4 text-muted">
                                    <i class="fas fa-inbox fa-2x mb-2"></i>
                                    <h6>No Reworks and Corrections records found</h6>
                                </td>
                            </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        </div>

        <!-- Tab 2: Member-wise process time tracking -->
        <div class="tab-pane fade <?= $active_uq_tab === 'time_tracking' ? 'show active' : '' ?>" id="tab-time-tracking" role="tabpanel">
            <?php
            $tt_proc_cols = uq_tracking_process_columns();
            $tt_jobs = uq_fetch_job_wise_time_tracking($mysqli, $tt_filters, $emp_lookup);
            $tt_process_options = array_map(fn($m) => $m['label'], array_values($tt_proc_cols));
            $tt_export_url = '?' . http_build_query(array_merge($tt_filters, ['export_time_tracking' => '1']));
            $tt_total_cols = 5 + (count($tt_proc_cols) * 2);
            $tt_total_count = count($tt_jobs);
            $tt_active_count = 0;
            foreach ($tt_jobs as $_tj) {
                if (!empty($_tj['has_tracking'])) $tt_active_count++;
            }
            ?>
            <style>
                #timeTrackingTable {
                    border-collapse: separate;
                    border-spacing: 0;
                }
                #timeTrackingTable th, #timeTrackingTable td {
                    vertical-align: middle;
                    font-size: 11.5px;
                    white-space: nowrap;
                    border-color: #dee2e6;
                }
                #timeTrackingTable tbody tr {
                    background-color: #ffffff;
                }
                #timeTrackingTable tbody tr:nth-child(even) {
                    background-color: #f9fbfd;
                }
                #timeTrackingTable tbody tr:hover {
                    background-color: #f1f6fb;
                }
                /* Freeze first 5 columns cleanly */
                #timeTrackingTable .tt-freeze-1 { position: sticky; left: 0px;   width: 50px;  min-width: 50px;  max-width: 50px;  z-index: 5; box-sizing: border-box; }
                #timeTrackingTable .tt-freeze-2 { position: sticky; left: 50px;  width: 140px; min-width: 140px; max-width: 140px; z-index: 5; box-sizing: border-box; overflow: hidden; text-overflow: ellipsis; }
                #timeTrackingTable .tt-freeze-3 { position: sticky; left: 190px; width: 140px; min-width: 140px; max-width: 140px; z-index: 5; box-sizing: border-box; overflow: hidden; text-overflow: ellipsis; }
                #timeTrackingTable .tt-freeze-4 { position: sticky; left: 330px; width: 160px; min-width: 160px; max-width: 160px; z-index: 5; box-sizing: border-box; overflow: hidden; text-overflow: ellipsis; }
                #timeTrackingTable .tt-freeze-5 { position: sticky; left: 490px; width: 115px; min-width: 115px; max-width: 115px; z-index: 5; box-sizing: border-box; box-shadow: 3px 0 6px -2px rgba(0,0,0,0.15); }

                #timeTrackingTable thead .tt-freeze-1,
                #timeTrackingTable thead .tt-freeze-2,
                #timeTrackingTable thead .tt-freeze-3,
                #timeTrackingTable thead .tt-freeze-4,
                #timeTrackingTable thead .tt-freeze-5 {
                    z-index: 15;
                    background-color: #4f5b66 !important;
                    color: #ffffff !important;
                }
                #timeTrackingTable tbody td.tt-freeze-1,
                #timeTrackingTable tbody td.tt-freeze-2,
                #timeTrackingTable tbody td.tt-freeze-3,
                #timeTrackingTable tbody td.tt-freeze-4,
                #timeTrackingTable tbody td.tt-freeze-5 {
                    background-color: #ffffff;
                }
                #timeTrackingTable tbody tr:nth-child(even) td.tt-freeze-1,
                #timeTrackingTable tbody tr:nth-child(even) td.tt-freeze-2,
                #timeTrackingTable tbody tr:nth-child(even) td.tt-freeze-3,
                #timeTrackingTable tbody tr:nth-child(even) td.tt-freeze-4,
                #timeTrackingTable tbody tr:nth-child(even) td.tt-freeze-5 {
                    background-color: #f9fbfd;
                }

                /* Exact UQ Process Dark Status Cell Colors */
                #timeTrackingTable tbody td.bg-primary {
                    background-color: #0d6efd !important;
                    color: #ffffff !important;
                    font-weight: 700 !important;
                }
                #timeTrackingTable tbody td.bg-cell-preassigned {
                    background-color: #c27ba0 !important;
                    color: #ffffff !important;
                    font-weight: 700 !important;
                }
                #timeTrackingTable tbody td.bg-cell-assigned {
                    background-color: #fd7e14 !important;
                    color: #ffffff !important;
                    font-weight: 700 !important;
                }
                #timeTrackingTable tbody td.bg-cell-completed {
                    background-color: #198754 !important;
                    color: #ffffff !important;
                    font-weight: 700 !important;
                }

                .tt-grp-even { background-color: #55626e !important; color: #fff; }
                .tt-grp-odd  { background-color: #47535e !important; color: #fff; }
                .tt-sub-even { background-color: #64727f !important; color: #f8f9fa; font-size: 10.5px !important; font-weight: 600; }
                .tt-sub-odd  { background-color: #53606c !important; color: #f8f9fa; font-size: 10.5px !important; font-weight: 600; }

                .tt-cell-na {
                    background-color: #f8f9fa !important;
                    color: #adb5bd;
                    font-size: 11px;
                }
                .tt-unassigned-txt {
                    color: #9aa5b1;
                    font-size: 11px;
                    font-weight: 500;
                }
                .tt-dash-muted {
                    color: #ced4da;
                    font-size: 12px;
                }
                .tt-status-pill {
                    display: inline-block;
                    padding: 2px 7px;
                    border-radius: 10px;
                    font-size: 10.5px;
                    font-weight: 600;
                }
                .tt-status-completed { background: #d1e7dd; color: #0f5132; }
                .tt-status-inprogress { background: #fff3cd; color: #664d03; }
                .tt-status-assigned { background: #fce8f3; color: #9d174d; }

                .tt-member-stack {
                    display: flex;
                    flex-direction: column;
                    gap: 4px;
                    min-width: 210px;
                    text-align: left;
                }
                .tt-member-card {
                    background: #f8f9fa;
                    border: 1px solid #dee2e6;
                    border-left: 3px solid #6c757d;
                    border-radius: 5px;
                    padding: 4px 7px;
                    line-height: 1.3;
                }
                .tt-member-card.tt-completed {
                    background: #f0faf4;
                    border-color: #c3e6cb;
                    border-left-color: #198754;
                }
                .tt-member-card.tt-inprogress {
                    background: #fffaf0;
                    border-color: #ffe5b4;
                    border-left-color: #fd7e14;
                }
                .tt-member-card.tt-assigned {
                    background: #f9f2f6;
                    border-color: #e6c6d7;
                    border-left-color: #c27ba0;
                }
                .tt-member-top {
                    display: flex;
                    justify-content: space-between;
                    align-items: center;
                    gap: 8px;
                }
                .tt-member-name {
                    font-weight: 700;
                    color: #212529;
                    font-size: 11px;
                }
                .tt-dur-badge {
                    font-size: 10px;
                    font-weight: 700;
                    padding: 1px 6px;
                    border-radius: 8px;
                    background: rgba(0, 0, 0, 0.06);
                    color: #343a40;
                }
                .tt-member-time {
                    font-size: 10.5px;
                    color: #495057;
                    margin-top: 2px;
                }
            </style>
            <div class="row mb-3">
                <div class="col-12">
                    <div class="card filter-card py-1">
                        <div class="card-body py-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <div class="d-flex align-items-center gap-3">
                                <h5 class="card-title mb-0 text-white" style="font-size: 16px;">
                                    <i class="fas fa-clock me-2"></i>Member-wise process time tracking
                                </h5>
                                <span class="badge bg-light text-dark">Jobs: <?= $tt_total_count ?></span>
                                <span class="badge bg-info text-dark">With Tracking: <?= $tt_active_count ?></span>
                            </div>
                            <div>
                                <a href="<?= h($tt_export_url) ?>" class="btn btn-success btn-sm fw-bold shadow-sm">
                                    <i class="fas fa-file-excel me-1"></i> Export Excel
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card mb-3 border-0 shadow-sm">
                <div class="card-body py-2">
                    <form method="GET" action="" class="row g-2 align-items-center">
                        <input type="hidden" name="tab" value="time_tracking">
                        <div class="col-md-2">
                            <input type="text" name="tt_q" class="form-control form-control-sm" placeholder="Search ID, Name, Client, Journal..." value="<?= h($tt_filters['q']) ?>">
                        </div>
                        <div class="col-md-2">
                            <?php
                            $tt_filter_members = [];
                            $tt_mem_res = $mysqli->query("SELECT employee_name, employee_username FROM employee_master WHERE team_id = 3 AND (user_role_id IS NULL OR user_role_id != 3) ORDER BY employee_name ASC");
                            if ($tt_mem_res) {
                                while ($tm_r = $tt_mem_res->fetch_assoc()) {
                                    $tt_filter_members[] = $tm_r;
                                }
                            }
                            ?>
                            <select name="tt_emp" class="form-select form-select-sm">
                                <option value="">All Members</option>
                                <?php foreach ($tt_filter_members as $tu): ?>
                                    <option value="<?= h($tu['employee_username']) ?>" <?= $tt_filters['emp'] === $tu['employee_username'] ? 'selected' : '' ?>><?= h($tu['employee_name']) ?> (<?= h($tu['employee_username']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <select name="tt_proc" class="form-select form-select-sm">
                                <option value="">All Processes</option>
                                <?php foreach ($tt_process_options as $po): ?>
                                    <option value="<?= h($po) ?>" <?= $tt_filters['proc'] === $po ? 'selected' : '' ?>><?= h($po) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <input type="date" name="tt_from" class="form-control form-control-sm" value="<?= h($tt_filters['from']) ?>" title="From Date">
                        </div>
                        <div class="col-md-2">
                            <input type="date" name="tt_to" class="form-control form-control-sm" value="<?= h($tt_filters['to']) ?>" title="To Date">
                        </div>
                        <div class="col-md-2 d-flex gap-2">
                            <button type="submit" class="btn btn-primary btn-sm fw-semibold flex-grow-1 text-nowrap"><i class="fas fa-filter me-1"></i> Apply Filters</button>
                            <a href="?tab=time_tracking" class="btn btn-outline-secondary btn-sm fw-semibold text-nowrap"><i class="fas fa-undo me-1"></i> Reset</a>
                        </div>
                        <div class="col-12 pt-1">
                            <div class="form-check form-switch mb-0">
                                <input class="form-check-input" type="checkbox" id="ttActiveOnlySwitch" name="tt_active" value="1" <?= !empty($tt_filters['active_only']) ? 'checked' : '' ?> onchange="this.form.submit()">
                                <label class="form-check-label small fw-semibold text-secondary" for="ttActiveOnlySwitch">
                                    Show only jobs with member assignment / time tracking
                                </label>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <div class="card border-0 shadow-sm">
                <div class="card-body p-0">
                    <div class="table-responsive" style="max-height: 70vh; overflow: auto;">
                        <table id="timeTrackingTable" class="table table-bordered table-sm align-middle mb-0 text-center">
                            <thead style="position: sticky; top: 0; z-index: 20;">
                                <tr>
                                    <th rowspan="2" class="py-2 px-2 tt-freeze-1">S.No</th>
                                    <th rowspan="2" class="py-2 px-2 tt-freeze-2">Rec Date (Time)</th>
                                    <th rowspan="2" class="py-2 px-2 tt-freeze-3">Client Name</th>
                                    <th rowspan="2" class="py-2 px-2 tt-freeze-4">Journal / Issue</th>
                                    <th rowspan="2" class="py-2 px-2 tt-freeze-5">No.of Article</th>
                                    <?php $p_idx = 0; foreach ($tt_proc_cols as $meta):
                                        $grp_cls = ($p_idx % 2 === 0) ? 'tt-grp-even' : 'tt-grp-odd';
                                        $p_idx++;
                                    ?>
                                        <th colspan="2" class="py-1 px-2 <?= $grp_cls ?>"><?= h($meta['label']) ?></th>
                                    <?php endforeach; ?>
                                </tr>
                                <tr>
                                    <?php $p_idx = 0; foreach ($tt_proc_cols as $meta):
                                        $sub_cls = ($p_idx % 2 === 0) ? 'tt-sub-even' : 'tt-sub-odd';
                                        $p_idx++;
                                    ?>
                                        <th class="py-1 px-2 <?= $sub_cls ?>">Count / Status</th>
                                        <th class="py-1 px-2 <?= $sub_cls ?>">Member &amp; Time</th>
                                    <?php endforeach; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($tt_jobs)): foreach ($tt_jobs as $tidx => $job):
                                    $rec_disp = !empty($job['rec_date']) ? date('d-M-Y H:i', strtotime($job['rec_date'])) : '-';
                                ?>
                                <tr>
                                    <td class="fw-bold tt-freeze-1"><?= $tidx + 1 ?></td>
                                    <td class="tt-freeze-2"><?= h($rec_disp) ?></td>
                                    <td class="text-start text-primary fw-bold tt-freeze-3" title="<?= h($job['client_name'] ?: '-') ?>"><?= h($job['client_name'] ?: '-') ?></td>
                                    <td class="text-start tt-freeze-4" title="<?= h($job['journal_issue'] ?: '-') ?>"><?= h($job['journal_issue'] ?: '-') ?></td>
                                    <td class="fw-bold tt-freeze-5"><?= h($job['articles'] ?: '-') ?></td>
                                    <?php foreach ($tt_proc_cols as $field => $meta):
                                        $pdata = $job['processes'][$field] ?? ['is_na' => true, 'display' => 'N/A', 'members' => []];
                                    ?>
                                        <?php if ($pdata['is_na']): ?>
                                            <td class="tt-cell-na">N/A</td>
                                            <td class="tt-cell-na">N/A</td>
                                        <?php else:
                                            $members_list = $pdata['members'] ?? [];
                                            if (empty($members_list)) {
                                                $td_color_cls = 'bg-primary text-white fw-bold';
                                            } else {
                                                $all_done_m = true;
                                                $any_started_m = false;
                                                foreach ($members_list as $_m) {
                                                    if (!empty($_m['in_time']) || $_m['status'] === 'In-Progress' || $_m['status'] === 'Paused' || $_m['status'] === 'Completed') {
                                                        $any_started_m = true;
                                                    }
                                                    if ($_m['status'] !== 'Completed') {
                                                        $all_done_m = false;
                                                    }
                                                }
                                                if ($all_done_m) {
                                                    $td_color_cls = 'bg-cell-completed';
                                                } elseif (!$any_started_m) {
                                                    $td_color_cls = 'bg-cell-preassigned';
                                                } else {
                                                    $td_color_cls = 'bg-cell-assigned';
                                                }
                                            }
                                        ?>
                                            <td class="<?= $td_color_cls ?>">
                                                <?= h($pdata['display']) ?>
                                            </td>
                                            <td>
                                                <?php if (empty($pdata['members'])): ?>
                                                    <span class="tt-dash-muted">—</span>
                                                <?php else: ?>
                                                    <div class="tt-member-stack">
                                                        <?php foreach ($pdata['members'] as $m):
                                                            $st_disp = !empty($m['in_time']) ? date('d-M h:i A', strtotime($m['in_time'])) : 'Not Started';
                                                            $en_disp = !empty($m['out_time'])
                                                                ? date('d-M h:i A', strtotime($m['out_time']))
                                                                : ($m['status'] === 'Assigned' ? 'Not Started' : $m['status']);
                                                            $dur_disp = !empty($m['in_time'])
                                                                ? uq_format_duration($m['in_time'], $m['out_time'], $m['paused_seconds'] ?? 0, $m['is_paused'] ?? 0, $m['last_paused_at'] ?? null)
                                                                : '';
                                                            $card_cls = $m['status'] === 'Completed'
                                                                ? 'tt-completed'
                                                                : ($m['status'] === 'Assigned' ? 'tt-assigned' : 'tt-inprogress');
                                                        ?>
                                                            <div class="tt-member-card <?= $card_cls ?>">
                                                                <div class="tt-member-top">
                                                                    <span class="tt-member-name"><?= h($m['name']) ?> (<?= h($m['username']) ?>)</span>
                                                                    <?php if ($dur_disp !== '' && $dur_disp !== '-'): ?>
                                                                        <span class="tt-dur-badge"><?= h($dur_disp) ?></span>
                                                                    <?php endif; ?>
                                                                </div>
                                                                <div class="tt-member-time">
                                                                    <?php if ($st_disp === 'Not Started'): ?>
                                                                        <?= $m['status'] === 'Completed' ? 'Completed' : ($m['status'] === 'In-Progress' ? 'In Progress' : 'Assigned (Not Started)') ?>
                                                                    <?php else: ?>
                                                                        <?= h($st_disp) ?> &rarr; <?= h($en_disp) ?>
                                                                    <?php endif; ?>
                                                                </div>
                                                            </div>
                                                        <?php endforeach; ?>
                                                    </div>
                                                <?php endif; ?>
                                            </td>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </tr>
                                <?php endforeach; else: ?>
                                <tr>
                                    <td colspan="<?= $tt_total_cols ?>" class="text-center text-muted py-4">No process time tracking records found yet.</td>
                                </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        </div>
    </div>

    <!-- EXCEL ALIGNED ADD/EDIT MODAL -->
    <!-- IMPORT EXCEL MODAL -->
    <div class="modal fade" id="importExcelModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="POST" action="" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="import_excel">
                    <div class="modal-header bg-success text-white">
                        <h5 class="modal-title"><i class="fas fa-file-excel me-2"></i>Import UQ Process Jobs</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="d-flex justify-content-between align-items-center mb-3 p-2 bg-light rounded border">
                            <span class="small text-muted">Download the sample Excel format before importing:</span>
                            <a href="?action=download_sample" class="btn btn-outline-success btn-sm fw-bold">
                                <i class="fas fa-download me-1"></i> Sample Download
                            </a>
                        </div>
                        <div class="mb-3">
                            <label for="uq_excel_file" class="form-label fw-bold">Select Excel / CSV File <span class="text-danger">*</span></label>
                            <input type="file" class="form-control" id="uq_excel_file" name="excel_file" accept=".xls,.xlsx,.csv" required>
                            <small class="text-muted">Supported formats: .xls, .xlsx, .csv</small>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-success btn-sm fw-bold">
                            <i class="fas fa-upload me-1"></i> Import
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade" id="jobModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form method="post" id="jobForm">
                    <input type="hidden" name="action" value="save_job">
                    <input type="hidden" name="job_id" id="modalJobId">
                    
                    <!-- <div class="modal-header text-white py-2" style="background-color: #2c3e50;"> -->
                        <div class="modal-header text-white py-2" style="background-color: #5e6b77;">
                        <h5 class="modal-title" id="jobModalTitle" style="font-size: 16px;"><i class="fas fa-table me-2"></i>Job Details (Excel Format)</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    
                    <div class="modal-body py-3 bg-light">
                        <!-- Row 1 -->
                        <div class="row g-2 mb-3">
                            <div class="col-md-4">
                                <label class="form-label ">Rec. Date & Time *</label>
                                <input type="datetime-local" name="rec_date" id="rec_date" class="form-control form-control-sm" onchange="updateTAT()" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Mail Subject</label>
                                <input type="text" name="mail_subject" id="modalMailSubject" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Client Name *</label>
                                <select name="client_id" id="modalClientId" class="form-select form-select-sm" required>
                                    <option value="">Select Client...</option>
                                    <?php 
                                    $displayed_clients = [];
                                    foreach($clients as $c): 
                                        $display_name = !empty($c['team_client_name']) ? $c['team_client_name'] : $c['client_name'];
                                        
                                        // Duplicate aagama 1 time mattum print panna check pandrom
                                        if (!in_array($display_name, $displayed_clients)):
                                            $displayed_clients[] = $display_name;
                                    ?>
                                        <option value="<?= $c['client_id'] ?>"><?= h($display_name) ?></option>
                                    <?php 
                                        endif;
                                    endforeach; 
                                    ?>
                                </select>
                            </div>
                        </div>

                        <!-- Row 2 -->
                        <div class="row g-2 mb-3">
                            <div class="col-md-4">
                                <label class="form-label">Journal / Issue</label>
                                <input type="text" name="journal" id="modalJournal" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Path</label>
                                <input type="text" name="path" id="modalPath" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">No. Articles</label>
                                <input type="text" name="no_articles" id="modalNoArticles" class="form-control form-control-sm">
                            </div>
                        </div>

                        <!-- Row 3 -->
                        <div class="row g-2 mb-3">
                            <div class="col-md-3">
                                <label class="form-label">NLM</label>
                                <input type="text" name="nlm" id="modalNlm" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">JATS</label>
                                <input type="text" name="jats" id="modalJats" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Clockss</label>
                                <input type="text" name="clockss" id="modalClockss" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Scielo</label>
                                <input type="text" name="scielo" id="modalScielo" class="form-control form-control-sm">
                            </div>
                        </div>

                        <!-- Row 4 -->
                        <div class="row g-2 mb-3">
                            <div class="col-md-4">
                                <label class="form-label">EBSCO</label>
                                <input type="text" name="ebsco" id="modalEbsco" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">PubMed</label>
                                <input type="text" name="pubmed" id="modalPubmed" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Biblat</label>
                                <input type="text" name="biblat" id="modalBiblat" class="form-control form-control-sm">
                            </div>
                        </div>

                        <!-- Row 5 -->
                        <div class="row g-2 mb-3">
                            <div class="col-md-3">
                                <label class="form-label">DOAJ</label>
                                <input type="text" name="doaj" id="modalDoaj" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">HTML</label>
                                <input type="text" name="html" id="modalHtml" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">New HTML</label>
                                <input type="text" name="new_html" id="modalNewHtml" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Direct HTML</label>
                                <input type="text" name="direct_html" id="modalDirectHtml" class="form-control form-control-sm">
                            </div>
                        </div>

                        <!-- Row 6 -->
                        <div class="row g-2 mb-3">
                            <div class="col-md-3">
                                <label class="form-label">TAT to Client</label>
                                <input type="date" name="tat_to_client" id="modalTat" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Missed TAT</label>
                                <input type="text" name="missed_tat" id="modalMissedTat" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Job Status</label>
                                <select name="job_status" id="modalJobStatus" class="form-select form-select-sm">
                                    <option value="">Select...</option>
                                    <option value="Query">Query</option>
                                    <option value="Rework/Correction">Rework/Correction</option>
                                    <option value="Sample">Sample</option>
                                    <option value="Hold">Hold</option>
                                    <option value="Inprocess">Inprocess</option>
                                    <option value="Despatched">Despatched</option>
                                    <option value="PNR">PNR</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Despatched Date</label>
                                <input type="datetime-local" name="despatched_date" id="modalDespatchedDate" class="form-control form-control-sm">
                            </div>
                        </div>

                        <!-- Row 7 -->
                        <div class="row g-2 mb-3">
                            <div class="col-md-4">
                                <label class="form-label">Inst. to Image</label>
                                <select name="inst_to_image" id="modalInstruction" class="form-select form-select-sm">
                                    <option value="">Select...</option>
                                    <option value="Both">Both</option>
                                    <option value="Figure & Inline">Figure & Inline</option>
                                    <option value="Figures Only">Figures Only</option>
                                    <option value="No Images">No Images</option>
                                </select>
                            </div>
                            <div class="col-md-8">
                                <label class="form-label">Image Path</label>
                                <input type="text" name="image_path" id="modalImagePath" class="form-control form-control-sm">
                            </div>
                        </div>
                        
                        <!-- Extra Row for Remarks -->
                        <div class="row g-2">
                            <div class="col-12">
                                <label class="form-label">Remarks</label>
                                <input type="text" name="remarks" id="modalRemarks" class="form-control form-control-sm" placeholder="Any tracking remarks...">
                            </div>
                        </div>
                    </div>
                    
                    <div class="modal-footer py-2">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-save me-1"></i>Save Record</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- TEAM MEMBER ASSIGNMENT MODAL -->
    <?php if($can_assign): ?>
    <div class="modal fade" id="assignModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form method="post" id="assignForm">
                    <input type="hidden" name="action" value="assign_job">
                    <input type="hidden" name="job_id" id="assignJobId">
                    
                    <div class="modal-header text-white py-2" style="background-color: #5e6b77;">
                        <h5 class="modal-title" style="font-size: 16px;"><i class="fas fa-user-tag me-2"></i>Assign Tasks to Team Members</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    
                    <div class="modal-body py-3 bg-light">
                        <p class="text-muted small mb-3"><i class="fas fa-info-circle"></i> Select the responsible team member for each sub-task. Dropdowns are disabled automatically if the task is not applicable to this job. <strong>(Assigning tasks will set the Job Status to 'Inprocess')</strong></p>
                        
                        <?php 
                        // Helper to generate Multi-Select Checkbox Dropdown for TM assignment
                        function renderUserDropdown($name, $id, $label, $tm_users) {
                            $html = '<div class="col-md-4 mb-3">';
                            $html .= '<label class="form-label fw-bold">'.h($label).'</label>';
                            $html .= '<div class="dropdown w-100 assign-multi-wrap" id="'.$id.'_wrap" style="position: relative;">';
                            $html .= '<button type="button" id="'.$id.'_btn" class="btn btn-white border form-select text-start text-truncate assign-multi-btn" style="background-color: #fff; height: 31px; font-size: 12.5px; padding: 4px 24px 4px 8px;">';
                            $html .= '<span id="'.$id.'_text" class="text-truncate">-- Unassigned --</span>';
                            $html .= '</button>';
                            $html .= '<input type="hidden" name="'.h($name).'[]" id="'.$id.'_na" value="" disabled>';
                            $html .= '<ul class="dropdown-menu p-2 shadow-sm assign-multi-menu" id="'.$id.'_menu" style="top: 100%; left: 0; margin-top: 2px; min-width: 100%; width: max-content; max-height: none; overflow-y: visible; font-size: 11.5px; z-index: 1095;">';
                            $html .= '<li class="d-flex justify-content-between align-items-center px-2 pb-1 mb-1 border-bottom">';
                            $html .= '<span class="text-muted fw-bold" style="font-size: 10.5px;">SELECT TMs</span>';
                            $html .= '<a href="javascript:void(0)" class="text-danger small text-decoration-none assign-clear-link" data-target="'.$id.'" style="font-size: 10.5px;">Clear</a>';
                            $html .= '</li>';
                            foreach($tm_users as $idx => $tm) {
                                $val = is_array($tm) ? $tm['username'] : $tm;
                                $display = is_array($tm) ? $tm['name'] . ' (' . $tm['username'] . ')' : $tm;
                                $chkId = $id . '_tm_' . $idx;
                                $html .= '<li class="px-2" style="padding-top: 0; padding-bottom: 0; line-height: 1.25;">';
                                $html .= '<div class="form-check mb-0">';
                                $html .= '<input class="form-check-input assign-tm-check" type="checkbox" name="'.h($name).'[]" value="'.h($val).'" data-label="'.h(is_array($tm) ? $tm['name'] : $tm).'" data-target="'.$id.'" id="'.$chkId.'">';
                                $html .= '<label class="form-check-label w-100 text-nowrap" for="'.$chkId.'" style="cursor: pointer;">'.h($display).'</label>';
                                $html .= '</div></li>';
                            }
                            $html .= '<li class="px-2 border-top mt-1 pt-1">';
                            $html .= '<div class="form-check mb-0">';
                            $html .= '<input class="form-check-input assign-na-check" type="checkbox" name="'.h($name).'[]" value="N/A" data-label="N/A" data-target="'.$id.'" id="'.$id.'_tm_na">';
                            $html .= '<label class="form-check-label w-100 text-muted" for="'.$id.'_tm_na" style="cursor: pointer;">N/A</label>';
                            $html .= '</div></li>';
                            $html .= '</ul></div></div>';
                            return $html;
                        }
                        ?>
                        
                        <div class="row g-2">
                            <?= renderUserDropdown('image_user', 'assign_img', 'Image User', $tm_users) ?>
                            <?= renderUserDropdown('table_medium_user', 'assign_tbl_med', 'Table Medium User', $tm_users) ?>
                            <?= renderUserDropdown('table_complex_user', 'assign_tbl_comp', 'Table Complex User', $tm_users) ?>
                            <?= renderUserDropdown('table_qc_user', 'assign_tbl_qc', 'Table QC User', $tm_users) ?>
                            <?= renderUserDropdown('wp_user', 'assign_wp', 'WPContent User', $tm_users) ?>

                            <?= renderUserDropdown('nlm_user', 'assign_nlm', 'NLM User', $tm_users) ?>
                            <?= renderUserDropdown('jats_user', 'assign_jats', 'JATS User', $tm_users) ?>
                            <?= renderUserDropdown('clockss_user', 'assign_clockss', 'Clockss User', $tm_users) ?>

                            <?= renderUserDropdown('scielo_user', 'assign_scielo', 'Scielo User', $tm_users) ?>
                            <?= renderUserDropdown('ebsco_user', 'assign_ebsco', 'EBSCO User', $tm_users) ?>
                            <?= renderUserDropdown('xml_medium_user', 'assign_xml_med', 'XML Medium User', $tm_users) ?>
                            <?= renderUserDropdown('xml_complex_user', 'assign_xml_comp', 'XML Complex User', $tm_users) ?>
                            <?= renderUserDropdown('xml_qc_user', 'assign_xml_qc', 'XML QC User', $tm_users) ?>

                            <?= renderUserDropdown('pubmed_user', 'assign_pubmed', 'PubMed User', $tm_users) ?>
                            <?= renderUserDropdown('biblat_user', 'assign_biblat', 'Biblat User', $tm_users) ?>
                            <?= renderUserDropdown('doaj_user', 'assign_doaj', 'DOAJ User', $tm_users) ?>
                            <?= renderUserDropdown('doaj_pubmed_biblat_user', 'assign_doaj_pub_bib', 'DOAJ/PubMed/Biblat QC User', $tm_users) ?>
                            
                            <?= renderUserDropdown('html_user', 'assign_html', 'HTML User', $tm_users) ?>
                            <?= renderUserDropdown('new_html_user', 'assign_nhtml', 'New HTML User', $tm_users) ?>
                            <?= renderUserDropdown('direct_html_user', 'assign_dhtml', 'Direct HTML User', $tm_users) ?>
                            <?= renderUserDropdown('html_qc_user', 'assign_html_qc', 'HTML QC User', $tm_users) ?>
                            <?= renderUserDropdown('qc_user', 'assign_qc', 'QC User', $tm_users) ?>
                        </div>
                    </div>
                    
                    <div class="modal-footer py-2">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary btn-sm fw-bold"><i class="fas fa-check-circle me-1"></i>Save Assignments</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    // Update Multi-Select Dropdown Button Labels dynamically based on checked items
    function updateMultiDropdownText(itemSelector, textId, defaultLabel, pluralSuffix) {
        const checked = [];
        document.querySelectorAll(itemSelector + ':checked').forEach(el => {
            checked.push(el.dataset.label || el.value);
        });
        const btnText = document.getElementById(textId);
        if (!btnText) return;
        if (checked.length === 0) {
            btnText.textContent = defaultLabel;
        } else if (checked.length <= 2) {
            btnText.textContent = checked.join(', ');
        } else {
            btnText.textContent = checked.length + ' ' + pluralSuffix + ' Selected';
        }
    }

    function syncMonthToDateInputs() {
        const dateFromInput = document.querySelector('input[name="date_from"]');
        const dateToInput = document.querySelector('input[name="date_to"]');
        if (!dateFromInput || !dateToInput) return;

        const selectedMonths = [];
        document.querySelectorAll('.month-check-item:checked').forEach(el => {
            const m = parseInt(el.value, 10);
            if (!isNaN(m) && m >= 1 && m <= 12) selectedMonths.push(m);
        });

        if (selectedMonths.length === 0) {
            dateFromInput.value = '';
            dateToInput.value = '';
            return;
        }

        const year = new Date().getFullYear();
        const minMonth = Math.min(...selectedMonths);
        const maxMonth = Math.max(...selectedMonths);
        const pad = n => String(n).padStart(2, '0');
        const lastDay = new Date(year, maxMonth, 0).getDate();

        dateFromInput.value = `${year}-${pad(minMonth)}-01`;
        dateToInput.value = `${year}-${pad(maxMonth)}-${pad(lastDay)}`;
    }

    // Enable all selects automatically upon submitting so disabled inputs accurately submit 'N/A' to DB
    document.addEventListener("DOMContentLoaded", function() {
        if (window.history && window.history.replaceState) {
            window.history.replaceState(null, null, window.location.href);
        }
        const multiDropdowns = [
            { btnId: 'processDropdownBtn', menuId: 'processDropdownMenu', itemSel: '.process-check-item', clearId: 'clearProcessesLink', textId: 'processDropdownText', defLabel: 'Sort by Process', plural: 'Processes' },
            { btnId: 'statusDropdownBtn',  menuId: 'statusDropdownMenu',  itemSel: '.status-check-item',  clearId: 'clearStatusesLink',  textId: 'statusDropdownText',  defLabel: 'Filter by Job Status', plural: 'Statuses' },
            { btnId: 'monthDropdownBtn',   menuId: 'monthDropdownMenu',   itemSel: '.month-check-item',   clearId: 'clearMonthsLink',    textId: 'monthDropdownText',   defLabel: 'Filter by Month', plural: 'Months', isMonth: true }
        ];

        multiDropdowns.forEach(cfg => {
            const btn = document.getElementById(cfg.btnId);
            const menu = document.getElementById(cfg.menuId);
            if (btn && menu) {
                btn.addEventListener('click', function(e) {
                    e.stopPropagation();
                    multiDropdowns.forEach(other => {
                        if (other.menuId !== cfg.menuId) {
                            const om = document.getElementById(other.menuId);
                            if (om) om.classList.remove('show');
                        }
                    });
                    menu.classList.toggle('show');
                });
                menu.addEventListener('click', function(e) {
                    e.stopPropagation();
                });
            }

            document.querySelectorAll(cfg.itemSel).forEach(el => {
                el.addEventListener('change', function() {
                    updateMultiDropdownText(cfg.itemSel, cfg.textId, cfg.defLabel, cfg.plural);
                    if (cfg.isMonth) syncMonthToDateInputs();
                });
            });

            const clearLink = document.getElementById(cfg.clearId);
            if (clearLink) {
                clearLink.addEventListener('click', function(e) {
                    e.preventDefault();
                    document.querySelectorAll(cfg.itemSel).forEach(el => el.checked = false);
                    updateMultiDropdownText(cfg.itemSel, cfg.textId, cfg.defLabel, cfg.plural);
                    if (cfg.isMonth) syncMonthToDateInputs();
                });
            }
        });

        document.addEventListener('click', function(e) {
            multiDropdowns.forEach(cfg => {
                const btn = document.getElementById(cfg.btnId);
                const menu = document.getElementById(cfg.menuId);
                if (btn && menu && !btn.contains(e.target) && !menu.contains(e.target)) {
                    menu.classList.remove('show');
                }
            });
        });

        const assignForm = document.getElementById('assignForm');
        if(assignForm) {
            document.querySelectorAll('.assign-multi-btn').forEach(btn => {
                btn.addEventListener('click', function(e) {
                    e.stopPropagation();
                    if (this.disabled) return;
                    const menu = this.parentElement.querySelector('.assign-multi-menu');
                    document.querySelectorAll('.assign-multi-menu').forEach(m => { if (m !== menu) m.classList.remove('show'); });
                    if (menu) menu.classList.toggle('show');
                });
            });
            document.querySelectorAll('.assign-multi-menu').forEach(m => {
                m.addEventListener('click', e => e.stopPropagation());
            });
            document.addEventListener('click', () => {
                document.querySelectorAll('.assign-multi-menu').forEach(m => m.classList.remove('show'));
            });
            document.querySelectorAll('.assign-tm-check').forEach(chk => {
                chk.addEventListener('change', function() {
                    const id = this.dataset.target;
                    const naChk = document.getElementById(id + '_tm_na');
                    if (this.checked && naChk) naChk.checked = false;
                    updateAssignMultiText(id);
                });
            });
            document.querySelectorAll('.assign-na-check').forEach(chk => {
                chk.addEventListener('change', function() {
                    const id = this.dataset.target;
                    if (this.checked) {
                        document.querySelectorAll('.assign-tm-check[data-target="' + id + '"]').forEach(c => c.checked = false);
                    }
                    updateAssignMultiText(id);
                });
            });
            document.querySelectorAll('.assign-clear-link').forEach(lnk => {
                lnk.addEventListener('click', function(e) {
                    e.preventDefault();
                    const id = this.dataset.target;
                    document.querySelectorAll('.assign-tm-check[data-target="' + id + '"]').forEach(c => c.checked = false);
                    const naChk = document.getElementById(id + '_tm_na');
                    if (naChk) naChk.checked = false;
                    updateAssignMultiText(id);
                });
            });
            assignForm.addEventListener('submit', function() {
                document.querySelectorAll('.assign-tm-check, .assign-na-check').forEach(el => {
                    if (el.checked) el.disabled = false;
                });
            });
        }

        function showTopRightToast(message, type = 'danger') {
            let container = document.getElementById('uqToastContainer');
            if (!container) {
                container = document.createElement('div');
                container.id = 'uqToastContainer';
                container.style.cssText = 'position: fixed; top: 15px; right: 15px; z-index: 1090; max-width: 380px;';
                document.body.appendChild(container);
            }
            const bgClass = type === 'success' ? 'bg-success' : 'bg-danger';
            const toast = document.createElement('div');
            toast.className = `toast show align-items-center text-white ${bgClass} border-0 mb-2 shadow`;
            toast.setAttribute('role', 'alert');
            toast.innerHTML = `
                <div class="d-flex">
                    <div class="toast-body fw-medium" style="font-size: 13px;">
                        <i class="fas fa-exclamation-triangle me-2"></i>${message}
                    </div>
                    <button type="button" class="btn-close btn-close-white me-2 m-auto" aria-label="Close"></button>
                </div>`;
            toast.querySelector('.btn-close').addEventListener('click', () => toast.remove());
            container.appendChild(toast);
            setTimeout(() => { if (toast.parentNode) toast.remove(); }, 4500);
        }

        const jobForm = document.getElementById('jobForm');
        if (jobForm) {
            let dupVerified = false;
            jobForm.addEventListener('submit', async function(e) {
                if (dupVerified) return;
                e.preventDefault();
                const fd = new FormData(jobForm);
                fd.set('action', 'check_duplicate');
                try {
                    const resp = await fetch(window.location.pathname, { method: 'POST', body: fd });
                    const data = await resp.json();
                    if (data && data.duplicate) {
                        showTopRightToast('Duplicate Entry! Same Journal / Issue with the same Process values (NLM to Direct HTML) already exists.', 'danger');
                        return;
                    }
                } catch (err) {
                    // Fallback to server-side validation on submit
                }
                dupVerified = true;
                jobForm.submit();
            });
        }
    });

    // function updateTAT() {
    //     let recInput = document.getElementById('rec_date').value;
    //     if (recInput) {
    //         let d = new Date(recInput);
    //         let hour = d.getHours();
    //         let addDays = hour >= 17 ? 6 : 5;
            
    //         let tatD = new Date(d);
    //         tatD.setDate(tatD.getDate() + addDays);
            
    //         let formattedDate = tatD.getFullYear() + "-" + 
    //                             String(tatD.getMonth() + 1).padStart(2, '0') + "-" + 
    //                             String(tatD.getDate()).padStart(2, '0');
    //         document.getElementById('modalTat').value = formattedDate;
    //     }
    // }
    function updateTAT() {
    let recInput = document.getElementById('rec_date').value; 
    let articleCount = parseInt(document.getElementById('modalNoArticles').value) || 0; 
    let tatInput = document.getElementById('modalTat'); 

    if (recInput) {
        let d = new Date(recInput);
        let daysToAdd = 2; // Default

        // Set days to add based on article count
        if (articleCount > 0 && articleCount <= 100) {
            daysToAdd = 3; 
        } else if (articleCount > 100) {
            daysToAdd = 5; 
        }
        
        let tatD = new Date(d);
        let addedCount = 0;

        // Loop to add working days (Excluding Sundays)
        while (addedCount < daysToAdd) {
            tatD.setDate(tatD.getDate() + 1); // Move to next day
            
            // 0 is Sunday. If it's NOT Sunday, count it as a day added.
            if (tatD.getDay() !== 0) {
                addedCount++;
            }
        }
        
        // Format the date for the input field (YYYY-MM-DD)
        let y = tatD.getFullYear();
        let m = String(tatD.getMonth() + 1).padStart(2, '0');
        let day = String(tatD.getDate()).padStart(2, '0');
        
        tatInput.value = `${y}-${m}-${day}`;
    }
}
// Add these listeners at the end of $(document).ready
document.getElementById('modalNoArticles').addEventListener('input', updateTAT);
document.getElementById('rec_date').addEventListener('change', updateTAT);

    function openJobModal(btn = null) {
        document.getElementById('jobForm').reset();
        
        if (btn) {
            // Edit Mode
            document.getElementById('jobModalTitle').innerHTML = '<i class="fas fa-edit me-2"></i>Edit Record (Excel Format)';
            document.getElementById('modalJobId').value = btn.dataset.jobId;
            document.getElementById('modalClientId').value = btn.dataset.clientId;
            
            document.getElementById('rec_date').value = btn.dataset.recDate || '';
            document.getElementById('modalMailSubject').value = btn.dataset.mailSubject || '';
            document.getElementById('modalJournal').value = btn.dataset.journal || '';
            document.getElementById('modalPath').value = btn.dataset.path || '';
            document.getElementById('modalNoArticles').value = btn.dataset.articles || '';

            document.getElementById('modalNlm').value = btn.dataset.nlm || '';
            document.getElementById('modalJats').value = btn.dataset.jats || '';
            document.getElementById('modalClockss').value = btn.dataset.clockss || '';
            document.getElementById('modalScielo').value = btn.dataset.scielo || '';
            document.getElementById('modalEbsco').value = btn.dataset.ebsco || '';
            document.getElementById('modalPubmed').value = btn.dataset.pubmed || '';
            document.getElementById('modalBiblat').value = btn.dataset.biblat || '';
            document.getElementById('modalDoaj').value = btn.dataset.doaj || '';
            document.getElementById('modalHtml').value = btn.dataset.html || '';
            document.getElementById('modalNewHtml').value = btn.dataset.newHtml || '';
            document.getElementById('modalDirectHtml').value = btn.dataset.directHtml || '';
            
            document.getElementById('modalTat').value = btn.dataset.tat || '';
            document.getElementById('modalMissedTat').value = btn.dataset.missedTat || '';
            document.getElementById('modalJobStatus').value = btn.dataset.jobStatus || '';
            document.getElementById('modalDespatchedDate').value = btn.dataset.despatchedDate || '';
            document.getElementById('modalImagePath').value = btn.dataset.imagePath || '';
            document.getElementById('modalRemarks').value = btn.dataset.remarks || '';

            // Handle Instruction Select - Safely match case variations like "both" vs "Both"
            let instVal = (btn.dataset.instruction || '').trim().toLowerCase();
            let selectInst = document.getElementById('modalInstruction');
            selectInst.value = ''; // default empty
            Array.from(selectInst.options).forEach(opt => {
                if(opt.value.toLowerCase() === instVal) {
                    selectInst.value = opt.value;
                }
            });

        } else {
            // Add Mode
            document.getElementById('jobModalTitle').innerHTML = '<i class="fas fa-plus-circle me-2"></i>Add New Record (Excel Format)';
            document.getElementById('modalJobId').value = '';
            document.getElementById('modalJobStatus').value = '';
            document.getElementById('modalInstruction').value = '';
            document.getElementById('modalDespatchedDate').value = '';
            
            let now = new Date();
            let offset = now.getTimezoneOffset() * 60000;
            let localISOTime = (new Date(now - offset)).toISOString().slice(0,16);
            
            document.getElementById('rec_date').value = localISOTime;
            
            updateTAT();
        }
        
        const modal = new bootstrap.Modal(document.getElementById('jobModal'));
        modal.show();
    }

    function updateAssignMultiText(id) {
        const btnText = document.getElementById(id + '_text');
        const naHidden = document.getElementById(id + '_na');
        const btn = document.getElementById(id + '_btn');
        if (!btnText || !btn) return;
        if (btn.disabled && naHidden && !naHidden.disabled && naHidden.value === 'N/A') {
            btnText.textContent = 'N/A';
            return;
        }
        const naChk = document.getElementById(id + '_tm_na');
        if (naChk && naChk.checked) {
            btnText.textContent = 'N/A';
            return;
        }
        const checked = [];
        document.querySelectorAll('.assign-tm-check[data-target="' + id + '"]:checked').forEach(el => {
            checked.push(el.dataset.label || el.value);
        });
        if (checked.length === 0) {
            btnText.textContent = '-- Unassigned --';
        } else if (checked.length <= 2) {
            btnText.textContent = checked.join(', ');
        } else {
            btnText.textContent = checked.length + ' TMs Selected';
        }
    }

    // Logic to populate and conditionally enable fields in the Assignment Modal
    function openAssignModal(btn) {
        document.getElementById('assignJobId').value = btn.dataset.jobId;
        document.querySelectorAll('.assign-multi-menu').forEach(m => m.classList.remove('show'));
        
        // Checks if there's a valid data entry showing the task needs assignment
        const isValValid = (val) => {
            if (val === undefined || val === null) return false;
            const v = val.trim().toLowerCase();
            return v !== '' && v !== '-' && v !== 'n/a' && v !== 'na';
        };

        // Safely set multi-TM checkbox values and disable button if task is not applicable
        const setSelectVal = (id, assignedUser, taskValue) => {
            const btnEl = document.getElementById(id + '_btn');
            const naHidden = document.getElementById(id + '_na');
            const naChk = document.getElementById(id + '_tm_na');
            const tmChks = document.querySelectorAll('.assign-tm-check[data-target="' + id + '"]');
            if (!btnEl) return;

            tmChks.forEach(c => { c.checked = false; c.disabled = false; });
            if (naChk) { naChk.checked = false; naChk.disabled = false; }
            if (naHidden) { naHidden.value = ''; naHidden.disabled = true; }

            const u = (assignedUser || '').trim();
            if (u.toLowerCase() === 'n/a' || u.toLowerCase() === 'na') {
                if (naChk) naChk.checked = true;
            } else if (u !== '' && u !== '-') {
                const tokens = u.split(',').map(s => s.trim()).filter(Boolean);
                tokens.forEach(tok => {
                    const uname = tok.split('/')[0].trim();
                    tmChks.forEach(c => {
                        if (c.value === uname) c.checked = true;
                    });
                });
            }

            if (taskValue !== undefined && !isValValid(taskValue)) {
                tmChks.forEach(c => { c.checked = false; c.disabled = true; });
                if (naChk) { naChk.checked = false; naChk.disabled = true; }
                if (naHidden) { naHidden.value = 'N/A'; naHidden.disabled = false; }
                btnEl.disabled = true;
                btnEl.style.backgroundColor = '#e9ecef';
            } else {
                btnEl.disabled = false;
                btnEl.style.backgroundColor = '#fff';
            }
            updateAssignMultiText(id);
        };

        // Bind assigned user data alongside the database "value" dependencies
        setSelectVal('assign_img', btn.dataset.img, btn.dataset.valImg);
        setSelectVal('assign_tbl_med', btn.dataset.tblMed);
        setSelectVal('assign_tbl_comp', btn.dataset.tblComp);
        setSelectVal('assign_tbl_qc', btn.dataset.tblQc);
        setSelectVal('assign_wp', btn.dataset.wp);
        setSelectVal('assign_nlm', btn.dataset.nlm, btn.dataset.valNlm);
        setSelectVal('assign_jats', btn.dataset.jats, btn.dataset.valJats);
        setSelectVal('assign_clockss', btn.dataset.clockss, btn.dataset.valClockss);
        
        setSelectVal('assign_scielo', btn.dataset.scielo, btn.dataset.valScielo);
        setSelectVal('assign_ebsco', btn.dataset.ebsco, btn.dataset.valEbsco);
        setSelectVal('assign_xml_med', btn.dataset.xmlMed);
        setSelectVal('assign_xml_comp', btn.dataset.xmlComp);
        setSelectVal('assign_xml_qc', btn.dataset.xmlQc);
        setSelectVal('assign_pubmed', btn.dataset.pubmed, btn.dataset.valPubmed);
        
        setSelectVal('assign_biblat', btn.dataset.biblat, btn.dataset.valBiblat);
        setSelectVal('assign_doaj', btn.dataset.doaj, btn.dataset.valDoaj);
        setSelectVal('assign_doaj_pub_bib', btn.dataset.doajPubBib);

        setSelectVal('assign_html', btn.dataset.html, btn.dataset.valHtml);
        setSelectVal('assign_nhtml', btn.dataset.nhtml, btn.dataset.valNhtml);
        setSelectVal('assign_dhtml', btn.dataset.dhtml, btn.dataset.valDhtml);
        setSelectVal('assign_html_qc', btn.dataset.htmlQc);
        setSelectVal('assign_qc', btn.dataset.qc);

        const modal = new bootstrap.Modal(document.getElementById('assignModal'));
        modal.show();
    }
    // --- INSERT THE DELETE FUNCTION HERE ---
    function deleteJob(jobId) {
        if (confirm("Are you sure you want to delete this record? This action cannot be undone.")) {
            const form = document.createElement('form');
            form.method = 'POST';
            form.innerHTML = `
                <input type="hidden" name="action" value="delete_job">
                <input type="hidden" name="job_id" value="${jobId}">
            `;
            document.body.appendChild(form);
            form.submit();
        }
    }

    // Preserve horizontal & vertical table scroll position across page reloads
    (function() {
        const KEY = 'uq_process_scroll_pos';
        function getScrollEl() {
            const t = document.getElementById('trackingTable') || document.querySelector('table');
            return t ? t.closest('.table-responsive') : document.querySelector('.table-responsive');
        }
        function savePos() {
            const el = getScrollEl();
            try {
                sessionStorage.setItem(KEY, JSON.stringify({
                    left: el ? el.scrollLeft : 0,
                    top: el ? el.scrollTop : 0,
                    winY: window.scrollY || 0
                }));
            } catch (e) {}
        }
        window.addEventListener('beforeunload', savePos);
        document.addEventListener('submit', savePos, true);
        document.addEventListener('DOMContentLoaded', function() {
            try {
                const raw = sessionStorage.getItem(KEY);
                if (!raw) return;
                const pos = JSON.parse(raw);
                const apply = function() {
                    const el = getScrollEl();
                    if (el) {
                        if (pos.left) el.scrollLeft = pos.left;
                        if (pos.top) el.scrollTop = pos.top;
                    }
                    if (pos.winY) window.scrollTo(0, pos.winY);
                };
                requestAnimationFrame(apply);
                setTimeout(apply, 80);
            } catch (e) {}
        });
    })();
    </script>
</body>
</html>