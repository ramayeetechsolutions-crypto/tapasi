<?php
// Start a session if one is not already active
if (session_status() === PHP_SESSION_NONE) {
    session_start();
    if(isset($_SESSION['uid'])) $exeid=$_SESSION['uid'];
}

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require 'db.php';
if ($mysqli->connect_error) {
    header('Content-Type: application/json');
    die(json_encode(["error" => "Connection failed: " . $mysqli->connect_error]));
}
require_once __DIR__ . '/../includes/uq_time_tracking_helper.php';
uq_ensure_time_logs_table($mysqli);

foreach ([
    'table_medium_user', 'table_complex_user', 'table_qc_user',
    'xml_medium_user', 'xml_complex_user', 'xml_qc_user',
    'doaj_pubmed_biblat_user', 'html_qc_user'
] as $_col) {
    $_chk = $mysqli->query("SHOW COLUMNS FROM unique_xml_jobs LIKE '$_col'");
    if ($_chk && $_chk->num_rows === 0) {
        $mysqli->query("ALTER TABLE unique_xml_jobs ADD COLUMN `$_col` VARCHAR(255) NULL DEFAULT NULL");
    }
}

function h($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES);
}

$uid = $_SESSION['uid'] ?? 0;
$username = trim($_SESSION['username'] ?? '');
$role_name = $_SESSION['role_name'] ?? '';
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
$show_completed = isset($_GET['show_completed']) && $_GET['show_completed'] == '1';

function isMultiTmTaskCompleted($val) {
    $tokens = array_values(array_filter(array_map('trim', explode(',', (string)$val)), fn($t) => $t !== '' && $t !== '-'));
    if (empty($tokens)) return false;
    foreach ($tokens as $tok) {
        if (strpos($tok, '✓') === false) return false;
    }
    return true;
}

// Handle filter parameters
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
$sort = trim($_GET['sort'] ?? 'job_date');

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

// ==========================================
// AJAX HANDLERS
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'full_update') {
        handleFullUpdateRequest();
    } elseif ($_POST['action'] === 'complete') {
        handleCompleteRequest();
    } elseif ($_POST['action'] === 'assign_to_me') {
        handleAssignToMeRequest();
    } elseif ($_POST['action'] === 'toggle_pause') {
        handleTogglePauseRequest();
    }
    exit;
}

if (isset($_GET['fetch']) && $_GET['fetch'] === 'data') {
    fetchData();
    exit;
}

function handleFullUpdateRequest() {
    global $mysqli, $username;
    $response = ['success' => false, 'error' => ''];
    
    $record_id = (int)$_POST['id'];
    $status = $_POST['status'] ?? '';
    $billed = $_POST['billed'] ?? '';
    $xml_status = $_POST['xml_status'] ?? '';
    $scielo_status = $_POST['scielo_status'] ?? '';
    $pubmed_status = $_POST['pubmed_status'] ?? '';
    $html_status = $_POST['html_status'] ?? '';
    $remarks = $_POST['remarks'] ?? '';
    $final_remarks = $_POST['final_remarks'] ?? '';
    $instruction = $_POST['instruction'] ?? '';
    
    $despatched_date = !empty($_POST['despatched_date']) ? $_POST['despatched_date'] : null;
    $job_status = $_POST['job_status'] ?? '';
    $status = $_POST['status'] ?? '';

    // If date is entered, force Despatched status and Green status
    if (!empty($despatched_date)) {
        if ($job_status !== 'Rework/Correction') {
            $job_status = 'Despatched';
        }
        $status = 'Completed'; 
    }
    
    try {
        $current_datetime = date('Y-m-d H:i:s');
        
        $query = "UPDATE unique_xml_jobs SET 
                  status = ?, Billed = ?, xml_status = ?, scielo_ebsco_status = ?, pubmed_biblat_status = ?, 
                  html_status = ?, remarks = ?, `final Remarks` = ?, instruction_to_image = ?, 
                  despatched_date = ?, job_status = ?,
                  updated_at = ?, updated_by = ? WHERE id = ?";
        
        $stmt = $mysqli->prepare($query);
        $stmt->bind_param("sssssssssssssi", $status, $billed, $xml_status, $scielo_status, $pubmed_status, $html_status, $remarks, $final_remarks, $instruction, $despatched_date, $job_status, $current_datetime, $username, $record_id);
        
        if (!$stmt->execute()) {
            throw new Exception("Execute failed: " . $stmt->error);
        }
        $stmt->close();
        
        $check = $mysqli->prepare("SELECT Image_user, table_medium_user, table_complex_user, table_qc_user, WPContent_user, nlm_user, jats_user, clockss_user, HTML_user, new_html_user, direct_html_user, html_qc_user, Scielo_user, ebsco_user, xml_medium_user, xml_complex_user, xml_qc_user, pubmed_user, biblat_user, doaj_user, doaj_pubmed_biblat_user, QC_user FROM unique_xml_jobs WHERE id = ?");
        $check->bind_param("i", $record_id);
        $check->execute();
        $res = $check->get_result()->fetch_assoc();
        $check->close();

        $all_done = true;
        $has_valid_task = false;
        
        foreach($res as $col => $val) {
            $v = trim((string)$val);
            if ($v === 'N/A' || $v === 'NA' || $v === '-') { continue; }
            
            $has_valid_task = true;
            if ($v === '' || !isMultiTmTaskCompleted($v)) { 
                $all_done = false; 
                break; 
            }
        }

        if ($all_done && $has_valid_task) {
            $curr_check = $mysqli->query("SELECT job_status FROM unique_xml_jobs WHERE id = $record_id");
            $curr_job_status = ($curr_check && $row_c = $curr_check->fetch_assoc()) ? trim((string)$row_c['job_status']) : '';

            if ($curr_job_status === 'Rework/Correction' || $curr_job_status === 'Sample') {
                $mysqli->query("UPDATE unique_xml_jobs SET status = 'Completed', despatched_date = IF(despatched_date IS NULL OR despatched_date < '2000-01-01', NOW(), despatched_date), updated_at = NOW() WHERE id = $record_id");
            } else {
                $mysqli->query("UPDATE unique_xml_jobs SET status = 'Completed', job_status = 'Despatched', updated_at = NOW() WHERE id = $record_id");
            }
            $status = 'Completed'; 
        }
        // ----------------------------------------------------------------------------------------------------

        if ($status === 'Completed' && ($curr_job_status ?? '') !== 'Rework/Correction' && ($curr_job_status ?? '') !== 'Sample') {
            $stmt = $mysqli->prepare("SELECT job_id FROM unique_xml_jobs WHERE id = ?");
            $stmt->bind_param("i", $record_id);
            $stmt->execute();
            $stmt->bind_result($xml_job_id);
            if ($stmt->fetch() && $xml_job_id) {
                $stmt->close();
                updateJobsTableForXMLCompletion($xml_job_id, $username);
            } else {
                $stmt->close();
            }
        }
        
        $response['success'] = true;
        $response['message'] = 'Row details saved successfully.';
    } catch (Exception $e) {
        $response['error'] = $e->getMessage();
    }
    
    header('Content-Type: application/json');
    echo json_encode($response);
    exit;
}

function handleAssignToMeRequest() {
    global $mysqli, $username;
    $response = ['success' => false, 'error' => '', 'message' => ''];
    
    $record_id = (int)$_POST['id'];
    $field = $_POST['field'] ?? '';
    
    try {
        $assign_value = $username . '/' . date('d-m');

        $cur_check = $mysqli->prepare("SELECT job_id, `$field` FROM unique_xml_jobs WHERE id = ?");
        $cur_check->bind_param("i", $record_id);
        $cur_check->execute();
        $cur_row = $cur_check->get_result()->fetch_assoc();
        $cur_check->close();
        $cur_job_id = (int)($cur_row['job_id'] ?? 0);
        $existing_val = trim((string)($cur_row[$field] ?? ''));
        if ($existing_val !== '' && $existing_val !== '-' && strcasecmp($existing_val, 'N/A') !== 0) {
            $tokens = array_values(array_filter(array_map('trim', explode(',', $existing_val)), fn($t) => $t !== '' && $t !== '-'));
            $updated = false;
            foreach ($tokens as $idx => $tok) {
                $t_user = trim(explode('/', $tok)[0]);
                if (strcasecmp($t_user, $username) === 0 && strpos($tok, '/') === false) {
                    $tokens[$idx] = $assign_value;
                    $updated = true;
                    break;
                }
            }
            if ($updated) {
                $assign_value = implode(', ', $tokens);
            }
        }
        
        $stat_check = $mysqli->query("SELECT job_status FROM unique_xml_jobs WHERE id = $record_id");
        $curr_stat = ($stat_check && $sc_row = $stat_check->fetch_assoc()) ? trim((string)$sc_row['job_status']) : '';

        if ($curr_stat === 'Rework/Correction') {
            $query = "UPDATE unique_xml_jobs SET 
                      $field = ?, updated_at = NOW(),
                      status = 'Inprocess'
                      WHERE id = ?";
        } else {
            $query = "UPDATE unique_xml_jobs SET 
                      $field = ?, updated_at = NOW(),
                      status = 'Inprocess', job_status = 'Inprocess'
                      WHERE id = ?";
        }
        
        $stmt = $mysqli->prepare($query);
        $stmt->bind_param("si", $assign_value, $record_id);
        $stmt->execute();
        $stmt->close();

        uq_time_log_start($mysqli, $record_id, $cur_job_id, $username, $field);

        $response['success'] = true;
        $response['message'] = 'Task assigned successfully.';
    } catch (Exception $e) {
        $response['error'] = $e->getMessage();
    }
    
    header('Content-Type: application/json');
    echo json_encode($response);
    exit;
}

function handleTogglePauseRequest() {
    global $mysqli, $username;
    $record_id = (int)($_POST['id'] ?? 0);
    $field = trim((string)($_POST['field'] ?? ''));
    $pause_action = trim((string)($_POST['pause_action'] ?? 'pause'));
    if ($record_id <= 0 || $field === '' || $username === '') {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'Invalid request.']);
        exit;
    }
    if ($pause_action === 'resume') {
        $ok = uq_time_log_resume($mysqli, $record_id, $username, $field);
        $msg = $ok ? 'Timer resumed.' : 'Could not resume timer.';
    } else {
        $ok = uq_time_log_pause($mysqli, $record_id, $username, $field);
        $msg = $ok ? 'Timer paused.' : 'Could not pause timer.';
    }
    header('Content-Type: application/json');
    echo json_encode(['success' => (bool)$ok, 'message' => $msg, 'error' => $ok ? '' : $msg]);
    exit;
}

function handleCompleteRequest() {
    global $mysqli, $username;
    $response = ['success' => false, 'error' => ''];
    
    $record_id = (int)$_POST['id'];
    $field = $_POST['field'];
    $seq_number = $_POST['seq_number'] ?? '';

    if (trim($seq_number) === '') {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'Please enter a value.']);
        exit;
    }

    // --- NEW VALIDATION: User Check & Target Number Check ---
    $val_stmt = $mysqli->prepare("SELECT * FROM unique_xml_jobs WHERE id = ?");
    $val_stmt->bind_param("i", $record_id);
    $val_stmt->execute();
    $row_data = $val_stmt->get_result()->fetch_assoc();
    $val_stmt->close();

    $current_task_val = $row_data[$field] ?? '';
    $tokens = array_values(array_filter(array_map('trim', explode(',', (string)$current_task_val)), fn($t) => $t !== '' && $t !== '-'));
    $match_idx = -1;
    foreach ($tokens as $idx => $tok) {
        $task_parts = explode('/', $tok);
        if (trim($task_parts[0]) === $username) {
            $match_idx = $idx;
            break;
        }
    }
    
    if ($match_idx === -1) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'Action Denied: You can only complete tasks assigned to you.']);
        exit;
    }

    $targetNum = '';
    if ($field === 'nlm_user') $targetNum = $row_data['nlm'] ?? '';
    else if ($field === 'jats_user') $targetNum = $row_data['jats'] ?? '';
    else if ($field === 'clockss_user') $targetNum = $row_data['clockss'] ?? '';
    else if ($field === 'HTML_user') $targetNum = $row_data['html'] ?? '';
    else if ($field === 'new_html_user') $targetNum = $row_data['new_html'] ?? '';
    else if ($field === 'direct_html_user') $targetNum = $row_data['direct_html'] ?? '';
    else if ($field === 'Scielo_user') $targetNum = $row_data['scielo'] ?? '';
    else if ($field === 'ebsco_user') $targetNum = $row_data['ebsco'] ?? '';
    else if ($field === 'pubmed_user') $targetNum = $row_data['pubmed'] ?? '';
    else if ($field === 'biblat_user') $targetNum = $row_data['biblat'] ?? '';
    else if ($field === 'doaj_user') $targetNum = $row_data['doaj'] ?? '';

    $targetNum = trim((string)$targetNum);
    if ($targetNum !== '' && $targetNum !== '-') {
        if (count($tokens) <= 1) {
            if (trim($seq_number) !== $targetNum) {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'error' => "Invalid value! You must enter exactly '$targetNum' to complete this task."]);
                exit;
            }
        } elseif (is_numeric($targetNum) && (!is_numeric($seq_number) || (float)$seq_number <= 0 || (float)$seq_number > (float)$targetNum)) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => "Invalid value! Enter a count between 1 and '$targetNum'."]);
            exit;
        }
    }
    try {
        $mysqli->begin_transaction();
        $check_stmt = $mysqli->prepare("SELECT job_id FROM unique_xml_jobs WHERE id = ?");
        $check_stmt->bind_param("i", $record_id);
        $check_stmt->execute();
        $check_stmt->bind_result($xml_job_id);
        $check_stmt->fetch();
        $check_stmt->close();
        
        $tokens[$match_idx] = $username . '/' . date('d-m') . '/' . $seq_number . ' ✓';
        $new_value = implode(', ', $tokens);
        $stmt = $mysqli->prepare("UPDATE unique_xml_jobs SET $field = ?, updated_at = NOW(), updated_by = ? WHERE id = ?");
        $stmt->bind_param("ssi", $new_value, $username, $record_id);
        $stmt->execute();
        $stmt->close();

        uq_time_log_complete($mysqli, $record_id, $username, $field, $seq_number);

        // Sync numeric completion count to daily_achieved_xml for Daily Production Entry (target_executive.php)
        $xml_proc_map = [
            'nlm_user'                => 14,
            'jats_user'               => 6,
            'clockss_user'            => 15,
            'Scielo_user'             => 16,
            'ebsco_user'              => 17,
            'xml_medium_user'         => 18,
            'xml_complex_user'        => 19,
            'xml_qc_user'             => 20,
            'pubmed_user'             => 21,
            'biblat_user'             => 22,
            'doaj_user'               => 23,
            'doaj_pubmed_biblat_user' => 5,
            'HTML_user'               => 13,
            'new_html_user'           => 25,
            'direct_html_user'        => 26,
            'html_qc_user'            => 27,
            'table_medium_user'       => 8,
            'table_complex_user'      => 29,
            'table_qc_user'           => 9,
            'WPContent_user'          => 10,
            'QC_user'                 => 3,
        ];
        $completed_qty = is_numeric($seq_number) ? (int)$seq_number : 0;
        if ($completed_qty > 0 && isset($xml_proc_map[$field])) {
            $sync_proc_id = (int)$xml_proc_map[$field];
            $emp_stmt = $mysqli->prepare("SELECT employee_id FROM employee_master WHERE employee_username = ? LIMIT 1");
            if ($emp_stmt) {
                $emp_stmt->bind_param("s", $username);
                $emp_stmt->execute();
                $emp_res = $emp_stmt->get_result()->fetch_assoc();
                $emp_stmt->close();
                $sync_tm_id = (int)($emp_res['employee_id'] ?? 0);
                if ($sync_tm_id > 0) {
                    $today_dt = date('Y-m-d');
                    $chk_ach = $mysqli->prepare("SELECT id FROM daily_achieved_xml WHERE tm_id = ? AND process_id = ? AND target_date = ? LIMIT 1");
                    if ($chk_ach) {
                        $chk_ach->bind_param("iis", $sync_tm_id, $sync_proc_id, $today_dt);
                        $chk_ach->execute();
                        $ach_row = $chk_ach->get_result()->fetch_assoc();
                        $chk_ach->close();
                        if ($ach_row) {
                            $upd_ach = $mysqli->prepare("UPDATE daily_achieved_xml SET achieved_target = achieved_target + ? WHERE id = ?");
                            if ($upd_ach) {
                                $upd_ach->bind_param("ii", $completed_qty, $ach_row['id']);
                                $upd_ach->execute();
                                $upd_ach->close();
                            }
                        } else {
                            $ins_ach = $mysqli->prepare("INSERT INTO daily_achieved_xml (tm_id, process_id, achieved_target, target_date, entry_date, status) VALUES (?, ?, ?, ?, NOW(), 'Active')");
                            if ($ins_ach) {
                                $ins_ach->bind_param("iiis", $sync_tm_id, $sync_proc_id, $completed_qty, $today_dt);
                                $ins_ach->execute();
                                $ins_ach->close();
                            }
                        }
                    }
                }
            }
        }
        
        $check = $mysqli->prepare("SELECT Image_user, table_medium_user, table_complex_user, table_qc_user, WPContent_user, nlm_user, jats_user, clockss_user, HTML_user, new_html_user, direct_html_user, html_qc_user, Scielo_user, ebsco_user, xml_medium_user, xml_complex_user, xml_qc_user, pubmed_user, biblat_user, doaj_user, doaj_pubmed_biblat_user, QC_user FROM unique_xml_jobs WHERE id = ?");
        $check->bind_param("i", $record_id);
        $check->execute();
        $res = $check->get_result()->fetch_assoc();
        $check->close();

        $all_done = true;
        foreach($res as $col => $val) {
            $v = trim((string)$val);
            if ($v === 'N/A' || $v === 'NA' || $v === '-') { continue; }
            if (empty($v) || !isMultiTmTaskCompleted($v)) { $all_done = false; break; }
        }

        if ($all_done) {
            $stat_check = $mysqli->query("SELECT job_status FROM unique_xml_jobs WHERE id = $record_id");
            $curr_stat = ($stat_check && $sc_row = $stat_check->fetch_assoc()) ? trim((string)$sc_row['job_status']) : '';

            if ($curr_stat === 'Rework/Correction' || $curr_stat === 'Sample') {
                $mysqli->query("UPDATE unique_xml_jobs SET status = 'Completed', despatched_date = IF(despatched_date IS NULL OR despatched_date < '2000-01-01', NOW(), despatched_date), updated_at = NOW() WHERE id = $record_id");
                $response['message'] = 'All tasks completed! Row is now Green.';
            } else {
                // FIX: Mark as Despatched so color turns GREEN
                $mysqli->query("UPDATE unique_xml_jobs SET status = 'Completed', job_status = 'Despatched', updated_at = NOW() WHERE id = $record_id");
                if ($xml_job_id) updateJobsTableForXMLCompletion($xml_job_id, $username);
                $response['message'] = 'All tasks completed! Row is now Green.';
            }
        } else {
            $response['message'] = 'Task saved successfully.';
        }
        
        $mysqli->commit();
        $response['success'] = true;
    } catch (Exception $e) {
        $mysqli->rollback();
        $response['error'] = $e->getMessage();
    }
    
    header('Content-Type: application/json');
    echo json_encode($response);
    exit;
}

function updateJobsTableForXMLCompletion($job_id, $username) {
    global $mysqli;
    $check_stmt = $mysqli->prepare("SELECT job_id FROM jobs WHERE job_id = ?");
    $check_stmt->bind_param("i", $job_id);
    $check_stmt->execute();
    $check_stmt->store_result();
    $job_exists = $check_stmt->num_rows > 0;
    $check_stmt->close();
    
    if ($job_exists) {
        // FIX: Added $username to bind_param because there are two '?' in the query
        $update_stmt = $mysqli->prepare("UPDATE jobs SET assigned_xml = ?, due_date_xml = CASE WHEN due_date_xml IS NULL THEN CURDATE() ELSE due_date_xml END WHERE job_id = ?");
        $update_stmt->bind_param("si", $username, $job_id); 
        $update_stmt->execute();
        $update_stmt->close();
        return true;
    }
    return false;
}

function fetchData() {
    global $mysqli, $username;
    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json');

    $show_completed = isset($_GET['show_completed']) && $_GET['show_completed'] == '1';
    $search = trim($_GET['search'] ?? '');
    $filter_client = trim($_GET['client'] ?? '');
    $filter_process = trim($_GET['process'] ?? '');
    $filter_processes = (array)($_GET['processes'] ?? []);
    if (!empty($filter_process) && empty($filter_processes)) {
        $filter_processes = [$filter_process];
    }
    $filter_processes = array_filter(array_map('trim', $filter_processes));

    $filter_job_status = trim($_GET['job_status'] ?? '');
    $filter_job_statuses = (array)($_GET['job_statuses'] ?? []);
    if (!empty($filter_job_status) && empty($filter_job_statuses)) {
        $filter_job_statuses = [$filter_job_status];
    }
    $filter_job_statuses = array_values(array_filter(array_map('trim', $filter_job_statuses), fn($v) => $v !== ''));

    $filter_month = trim($_GET['month'] ?? '');
    $filter_months = (array)($_GET['months'] ?? []);
    if (!empty($filter_month) && empty($filter_months)) {
        $filter_months = [$filter_month];
    }
    $filter_months = array_values(array_unique(array_filter(array_map('intval', $filter_months), fn($m) => $m >= 1 && $m <= 12)));
    $filter_date_from = trim($_GET['date_from'] ?? '');
    $filter_date_to = trim($_GET['date_to'] ?? '');
    $filter_tat = strtolower(trim($_GET['tat'] ?? ''));
    $filter_missed_tat = strtolower(trim($_GET['missed_tat'] ?? ''));
    $sort = trim($_GET['sort'] ?? 'job_date');

    $base_query = "SELECT u.*, j.assigned_xml as jobs_assigned_xml, j.process_id, j.job_date, j.mail_subject, j.word_count as jobs_word_count, 
                   COALESCE(NULLIF(c.team_client_name, ''), NULLIF(c.client_name, ''), NULLIF(u.journal_name_client, ''), '-') as client_name, 
                   j.journal_issue 
                   FROM unique_xml_jobs u 
                   LEFT JOIN jobs j ON u.job_id = j.job_id 
                   LEFT JOIN client_master c ON j.client_id = c.client_id 
                   WHERE 1=1";

    $params = [];
    $types = '';
    
    // Completely remove 'Despatched' jobs from this page so they move to the Upload Page unless Completed / Despatched is explicitly filtered or toggle is ON
    if (!$show_completed && !in_array('Despatched', $filter_job_statuses, true) && !in_array('Completed', $filter_job_statuses, true)) {
        $base_query .= " AND (u.job_status IS NULL OR u.job_status != 'Despatched')";
        $base_query .= " AND (u.status IS NULL OR u.status != 'Completed')";
    }

    if (!empty($search)) {
        $base_query .= " AND (c.client_name LIKE ? OR c.team_client_name LIKE ? OR u.journal_name_client LIKE ? OR j.journal_issue LIKE ? OR u.issue LIKE ? OR u.job_id LIKE ? OR u.id LIKE ?)";
        $params = array_merge($params, ["%$search%", "%$search%", "%$search%", "%$search%", "%$search%", "%$search%", "%$search%"]);
        $types .= 'sssssss';
    }

    if (!empty($filter_client)) {
        $base_query .= " AND (c.client_name = ? OR c.team_client_name = ?)";
        $params[] = $filter_client;
        $params[] = $filter_client;
        $types .= 'ss';
    }

    $process_col_map = [
        'nlm' => 'u.nlm',
        'jats' => 'u.jats',
        'clockss' => 'u.clockss',
        'scielo' => 'u.scielo',
        'ebsco' => 'u.ebsco',
        'pubmed' => 'u.pubmed',
        'biblat' => 'u.biblat',
        'doaj' => 'u.doaj',
        'html' => 'u.html',
        'new_html' => 'u.new_html',
        'direct_html' => 'u.direct_html',
        'new html' => 'u.new_html',
        'direct html' => 'u.direct_html'
    ];
    if (!empty($filter_processes)) {
        $proc_or = [];
        foreach ($filter_processes as $fp) {
            $clean_proc = strtolower(trim($fp));
            if (isset($process_col_map[$clean_proc])) {
                $pcol = $process_col_map[$clean_proc];
                $proc_or[] = "($pcol IS NOT NULL AND $pcol != '' AND $pcol != '-' AND $pcol != '0')";
            }
        }
        if (!empty($proc_or)) {
            $base_query .= " AND (" . implode(" OR ", $proc_or) . ")";
        }
    }

    if (!empty($filter_job_statuses)) {
        $unassigned_tasks = "(
            (u.nlm_user IS NULL OR u.nlm_user = '' OR u.nlm_user = '-' OR u.nlm_user = 'N/A' OR u.nlm_user = 'NA') AND
            (u.jats_user IS NULL OR u.jats_user = '' OR u.jats_user = '-' OR u.jats_user = 'N/A' OR u.jats_user = 'NA') AND
            (u.clockss_user IS NULL OR u.clockss_user = '' OR u.clockss_user = '-' OR u.clockss_user = 'N/A' OR u.clockss_user = 'NA') AND
            (u.HTML_user IS NULL OR u.HTML_user = '' OR u.HTML_user = '-' OR u.HTML_user = 'N/A' OR u.HTML_user = 'NA') AND
            (u.new_html_user IS NULL OR u.new_html_user = '' OR u.new_html_user = '-' OR u.new_html_user = 'N/A' OR u.new_html_user = 'NA') AND
            (u.direct_html_user IS NULL OR u.direct_html_user = '' OR u.direct_html_user = '-' OR u.direct_html_user = 'N/A' OR u.direct_html_user = 'NA') AND
            (u.Scielo_user IS NULL OR u.Scielo_user = '' OR u.Scielo_user = '-' OR u.Scielo_user = 'N/A' OR u.Scielo_user = 'NA') AND
            (u.ebsco_user IS NULL OR u.ebsco_user = '' OR u.ebsco_user = '-' OR u.ebsco_user = 'N/A' OR u.ebsco_user = 'NA') AND
            (u.pubmed_user IS NULL OR u.pubmed_user = '' OR u.pubmed_user = '-' OR u.pubmed_user = 'N/A' OR u.pubmed_user = 'NA') AND
            (u.biblat_user IS NULL OR u.biblat_user = '' OR u.biblat_user = '-' OR u.biblat_user = 'N/A' OR u.biblat_user = 'NA') AND
            (u.doaj_user IS NULL OR u.doaj_user = '' OR u.doaj_user = '-' OR u.doaj_user = 'N/A' OR u.doaj_user = 'NA') AND
            (u.Image_user IS NULL OR u.Image_user = '' OR u.Image_user = '-' OR u.Image_user = 'N/A' OR u.Image_user = 'NA') AND
            (u.table_medium_user IS NULL OR u.table_medium_user = '' OR u.table_medium_user = '-' OR u.table_medium_user = 'N/A' OR u.table_medium_user = 'NA') AND
            (u.table_complex_user IS NULL OR u.table_complex_user = '' OR u.table_complex_user = '-' OR u.table_complex_user = 'N/A' OR u.table_complex_user = 'NA') AND
            (u.table_qc_user IS NULL OR u.table_qc_user = '' OR u.table_qc_user = '-' OR u.table_qc_user = 'N/A' OR u.table_qc_user = 'NA') AND
            (u.WPContent_user IS NULL OR u.WPContent_user = '' OR u.WPContent_user = '-' OR u.WPContent_user = 'N/A' OR u.WPContent_user = 'NA') AND
            (u.xml_medium_user IS NULL OR u.xml_medium_user = '' OR u.xml_medium_user = '-' OR u.xml_medium_user = 'N/A' OR u.xml_medium_user = 'NA') AND
            (u.xml_complex_user IS NULL OR u.xml_complex_user = '' OR u.xml_complex_user = '-' OR u.xml_complex_user = 'N/A' OR u.xml_complex_user = 'NA') AND
            (u.xml_qc_user IS NULL OR u.xml_qc_user = '' OR u.xml_qc_user = '-' OR u.xml_qc_user = 'N/A' OR u.xml_qc_user = 'NA') AND
            (u.doaj_pubmed_biblat_user IS NULL OR u.doaj_pubmed_biblat_user = '' OR u.doaj_pubmed_biblat_user = '-' OR u.doaj_pubmed_biblat_user = 'N/A' OR u.doaj_pubmed_biblat_user = 'NA') AND
            (u.html_qc_user IS NULL OR u.html_qc_user = '' OR u.html_qc_user = '-' OR u.html_qc_user = 'N/A' OR u.html_qc_user = 'NA') AND
            (u.QC_user IS NULL OR u.QC_user = '' OR u.QC_user = '-' OR u.QC_user = 'N/A' OR u.QC_user = 'NA')
        )";

        $status_or = [];
        foreach ($filter_job_statuses as $f_status) {
            if (strcasecmp($f_status, 'Need to assign') === 0 || strcasecmp($f_status, 'Need to Assign') === 0) {
                $status_or[] = "(u.job_status = 'Need to Assign' OR u.job_status = 'Need to assign' OR u.job_status IS NULL OR u.job_status = '' OR u.job_status = '-' OR ($unassigned_tasks AND (u.job_status != 'Despatched' AND u.job_status != 'Rework/Correction' AND u.job_status != 'Sample')))";
            } elseif (strcasecmp($f_status, 'Inprocess') === 0) {
                $status_or[] = "((u.job_status = 'Inprocess' OR u.job_status = 'In Progress' OR u.status = 'Inprocess' OR u.status = 'In Progress') AND NOT $unassigned_tasks)";
            } else {
                $status_or[] = "(u.job_status = ? OR u.status = ?)";
                $params[] = $f_status;
                $params[] = $f_status;
                $types .= "ss";
            }
        }
        if (!empty($status_or)) {
            $base_query .= " AND (" . implode(" OR ", $status_or) . ")";
        }
    }

    // Month filter (1 to 12) - Multi-select
    if (!empty($filter_months)) {
        $m_placeholders = implode(',', array_fill(0, count($filter_months), '?'));
        $base_query .= " AND MONTH(COALESCE(u.rec_date, j.job_date)) IN ($m_placeholders)";
        foreach ($filter_months as $fm) {
            $params[] = (int)$fm;
            $types .= "i";
        }
    }

    if (!empty($filter_date_from)) {
        $base_query .= " AND j.job_date >= ?";
        $params[] = $filter_date_from;
        $types .= "s";
    }
    if (!empty($filter_date_to)) {
        $base_query .= " AND j.job_date <= ?";
        $params[] = $filter_date_to . ' 23:59:59';
        $types .= "s";
    }

    // Missed TAT Sort & Filter (Ascending / Descending directly by missed days count)
    if ($filter_missed_tat === 'asc' || $filter_missed_tat === 'desc') {
        $base_query .= " AND ((u.tat_to_client IS NOT NULL AND u.tat_to_client < CURDATE() AND (u.job_status != 'Despatched' OR u.job_status IS NULL)) OR LOWER(TRIM(u.missed_tat)) = 'yes')";
        $order_query = " ORDER BY DATEDIFF(CURDATE(), u.tat_to_client) " . strtoupper($filter_missed_tat);
    }
    // TAT Sort (Ascending / Descending by date)
    elseif ($filter_tat === 'asc' || $filter_tat === 'desc') {
        $order_query = " ORDER BY (CASE WHEN u.tat_to_client IS NULL THEN 1 ELSE 0 END) ASC, u.tat_to_client " . strtoupper($filter_tat);
    }
    elseif (!empty($sort)) {
        $sort_map = [
            'job_id' => 'u.job_id',
            'job_date' => 'j.job_date',
            'client_name' => 'COALESCE(NULLIF(c.team_client_name, ""), c.client_name)',
            'tat_to_client' => 'u.tat_to_client',
            'rec_date' => 'u.rec_date'
        ];
        $col = $sort_map[$sort] ?? 'j.job_date';
        $order_query = " ORDER BY $col DESC, u.job_id DESC";
    } else {
        $order_query = " ORDER BY j.job_date DESC, u.job_id DESC";
    }
    $full_query = $base_query . $order_query;
    
    if (!empty($params)) {
        $stmt = $mysqli->prepare($full_query);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
    } else {
        $result = $mysqli->query($full_query);
    }

    // --- NEW LOGIC: Fetch names from DB to replace IDs ---
    $user_map = [];
    $u_res = $mysqli->query("SELECT employee_username, employee_name FROM employee_master");
    if ($u_res) {
        while ($u = $u_res->fetch_assoc()) {
            $user_map[$u['employee_username']] = $u['employee_name'];
        }
    }
    // -----------------------------------------------------
    
    $data =[];
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            foreach ($row as $key => $value) if ($value === null) $row[$key] = '';

            // --- NEW LOGIC: Dynamic N/A calculation exactly like UQ Process ---
            $safe_trim = function($val) { return trim((string)$val); };
            $img_na = ($safe_trim($row['instruction_to_image'])==='' || $safe_trim($row['instruction_to_image'])==='-' || strtolower($safe_trim($row['instruction_to_image']))==='no images');
            $nlm_na = ($safe_trim($row['nlm'])==='' || $safe_trim($row['nlm'])==='-');
            $jats_na = ($safe_trim($row['jats'])==='' || $safe_trim($row['jats'])==='-');
            $clockss_na = ($safe_trim($row['clockss'])==='' || $safe_trim($row['clockss'])==='-');
            $html_na = ($safe_trim($row['html'])==='' || $safe_trim($row['html'])==='-');
            $nhtml_na = ($safe_trim($row['new_html'])==='' || $safe_trim($row['new_html'])==='-');
            $dhtml_na = ($safe_trim($row['direct_html'])==='' || $safe_trim($row['direct_html'])==='-');
            $scielo_na = ($safe_trim($row['scielo'])==='' || $safe_trim($row['scielo'])==='-');
            $ebsco_na = ($safe_trim($row['ebsco'])==='' || $safe_trim($row['ebsco'])==='-');
            $pubmed_na = ($safe_trim($row['pubmed'])==='' || $safe_trim($row['pubmed'])==='-');
            $biblat_na = ($safe_trim($row['biblat'])==='' || $safe_trim($row['biblat'])==='-');
            $doaj_na = ($safe_trim($row['doaj'])==='' || $safe_trim($row['doaj'])==='-');

            // Force N/A to JSON response if data is not applicable
            if ($img_na && $safe_trim($row['Image_user']) === '') $row['Image_user'] = 'N/A';
            if ($nlm_na && $safe_trim($row['nlm_user']) === '') $row['nlm_user'] = 'N/A';
            if ($jats_na && $safe_trim($row['jats_user']) === '') $row['jats_user'] = 'N/A';
            if ($clockss_na && $safe_trim($row['clockss_user']) === '') $row['clockss_user'] = 'N/A';
            if ($html_na && $safe_trim($row['HTML_user']) === '') $row['HTML_user'] = 'N/A';
            if ($nhtml_na && $safe_trim($row['new_html_user']) === '') $row['new_html_user'] = 'N/A';
            if ($dhtml_na && $safe_trim($row['direct_html_user']) === '') $row['direct_html_user'] = 'N/A';
            if ($scielo_na && $safe_trim($row['Scielo_user']) === '') $row['Scielo_user'] = 'N/A';
            if ($ebsco_na && $safe_trim($row['ebsco_user']) === '') $row['ebsco_user'] = 'N/A';
            if ($pubmed_na && $safe_trim($row['pubmed_user']) === '') $row['pubmed_user'] = 'N/A';
            if ($biblat_na && $safe_trim($row['biblat_user']) === '') $row['biblat_user'] = 'N/A';
            if ($doaj_na && $safe_trim($row['doaj_user']) === '') $row['doaj_user'] = 'N/A';
            foreach (['table_qc_user', 'xml_qc_user', 'html_qc_user', 'QC_user'] as $qcCol) {
                $qcVal = $safe_trim($row[$qcCol] ?? '');
                if ($qcVal === '' || $qcVal === '-') {
                    $row[$qcCol] = 'N/A';
                }
            }
            $is_assigned_val = function($v) use ($safe_trim) {
                $t = $safe_trim($v);
                return ($t !== '' && $t !== '-' && strcasecmp($t, 'N/A') !== 0 && strcasecmp($t, 'NA') !== 0);
            };
            if ($is_assigned_val($row['table_complex_user'] ?? '') && ($safe_trim($row['table_medium_user'] ?? '') === '' || $safe_trim($row['table_medium_user'] ?? '') === '-')) {
                $row['table_medium_user'] = 'N/A';
            }
            if ($is_assigned_val($row['table_medium_user'] ?? '') && ($safe_trim($row['table_complex_user'] ?? '') === '' || $safe_trim($row['table_complex_user'] ?? '') === '-')) {
                $row['table_complex_user'] = 'N/A';
            }
            if ($is_assigned_val($row['xml_complex_user'] ?? '') && ($safe_trim($row['xml_medium_user'] ?? '') === '' || $safe_trim($row['xml_medium_user'] ?? '') === '-')) {
                $row['xml_medium_user'] = 'N/A';
            }
            if ($is_assigned_val($row['xml_medium_user'] ?? '') && ($safe_trim($row['xml_complex_user'] ?? '') === '' || $safe_trim($row['xml_complex_user'] ?? '') === '-')) {
                $row['xml_complex_user'] = 'N/A';
            }

            // --- Swap ID with FULL Name for Task Columns (supports single & multi-TM) ---
            $cols_to_map = ['Image_user', 'table_medium_user', 'table_complex_user', 'table_qc_user', 'WPContent_user', 'nlm_user', 'jats_user', 'clockss_user', 'HTML_user', 'new_html_user', 'direct_html_user', 'html_qc_user', 'Scielo_user', 'ebsco_user', 'xml_medium_user', 'xml_complex_user', 'xml_qc_user', 'pubmed_user', 'biblat_user', 'doaj_user', 'doaj_pubmed_biblat_user', 'QC_user'];
                foreach ($cols_to_map as $c) {
                    $val = trim((string)$row[$c]);
                    $row[$c . '_raw'] = $val;   // <-- raw username(s)
                    if ($val !== '' && $val !== '-' && $val !== 'N/A' && $val !== 'NA') {
                        $tokens = array_filter(array_map('trim', explode(',', $val)), fn($t) => $t !== '');
                        $mapped_tokens = [];
                        foreach ($tokens as $tok) {
                            $parts = explode('/', $tok);
                            $uname = trim($parts[0]);
                            if (isset($user_map[$uname])) {
                                $parts[0] = trim($user_map[$uname]);
                            }
                            $mapped_tokens[] = implode('/', $parts);
                        }
                        $row[$c] = implode(', ', $mapped_tokens);
                    }
                }
            
            $tat_status = '';
            if (!empty($row['tat_to_client'])) {
                try {
                    $tat_date = new DateTime($row['tat_to_client']);
                    $current_date = new DateTime();
                    
                    $tat_date->setTime(0, 0, 0);
                    $current_date->setTime(0, 0, 0);
                    
                    $interval = $current_date->diff($tat_date);
                    $days_diff = (int)$interval->format('%R%a');
                    
                    if ($days_diff < 0) {
                        $tat_status = 'Overdue';
                    } elseif ($days_diff === 0) {
                        $tat_status = 'Due Today';
                    } else {
                        $tat_status = $days_diff . ' days left';
                    }
                } catch (Exception $e) { 
                    $tat_status = 'N/A'; 
                }
            }
            $row['tat_status'] = $tat_status;
            $row['time_logs'] = [];

            $data[] = $row;
        }
    }
    if (!empty($data) && $username !== '') {
        $tl_map = [];
        $tl_stmt = $mysqli->prepare("SELECT job_record_id, process_field, is_paused, status FROM uq_process_time_logs WHERE employee_username = ?");
        if ($tl_stmt) {
            $tl_stmt->bind_param("s", $username);
            $tl_stmt->execute();
            $tl_res = $tl_stmt->get_result();
            while ($tlr = $tl_res->fetch_assoc()) {
                $tl_map[(int)$tlr['job_record_id']][$tlr['process_field']] = [
                    'is_paused' => (int)$tlr['is_paused'],
                    'status' => $tlr['status']
                ];
            }
            $tl_stmt->close();
        }
        foreach ($data as &$drow) {
            $rid = (int)($drow['id'] ?? 0);
            if (isset($tl_map[$rid])) {
                $drow['time_logs'] = $tl_map[$rid];
            }
        }
        unset($drow);
    }
    echo json_encode(['data' => $data]);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>XML Jobs Management - Flat Wide Grid</title>
    
    <!-- Bootstrap 5 & DataTables -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    
    <style>
        :root {
            --bg-color: #f5f7fa;
            --header-bg: #5e6b77;
        }
        
        html, body {
            background-color: var(--bg-color);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            font-size: 12.5px;
            color: #2c3e50;
            overflow-x: hidden !important;
            max-width: 100vw;
        }
        .container-fluid {
            max-width: 100%;
            overflow-x: hidden;
        }
        .card {
            max-width: 100%;
            overflow: hidden;
        }

        /* 1. Consistent Header Styling */
        table.dataTable {
            border-collapse: separate !important;
            border-spacing: 0 !important;
            margin-top: 0 !important;
            font-size: 12.5px;
            width: 100% !important;
        }

        table.dataTable thead {
            position: static !important;
        }

        table.dataTable thead th { 
            position: sticky !important;
            top: 0 !important;
            z-index: 20 !important;
            background-color: var(--header-bg) !important; 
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
        table.dataTable thead th:first-child {
            border-left: 1px solid #dee2e6 !important;
        }

        /* 2. Cell Padding & Text Alignments */
        table.dataTable tbody td { 
            vertical-align: middle !important; 
            text-align: center;
            border-bottom: 1px solid #dee2e6 !important;
            border-right: 1px solid #dee2e6 !important;
            padding: 6px 10px !important;
            white-space: nowrap;
            font-size: 12.5px;
        }
        table.dataTable tbody td:first-child {
            border-left: 1px solid #dee2e6 !important;
        }

        /* 3. Zebra Striping matching UQ Process */
        table.dataTable tbody tr:nth-child(even) td {
            background-color: #f2f4f6 !important;
        }
        table.dataTable tbody tr:nth-child(odd) td {
            background-color: #ffffff !important;
        }

        /* 4. Full Row Hover Effect */
        table.dataTable tbody tr:hover td {
            background-color: #c4cbd3 !important;
            cursor: pointer;
            transition: background-color 0.1s ease;
        }

        /* 5. Sticky Columns for Unassigned Jobs (S.No, Rec Date, Client Name, Journal/Issue; Mail Subject scrolls) */
        html body #xmlJobsTable thead th:nth-child(3) {
            position: sticky !important; top: 0 !important; left: auto !important; z-index: 20 !important;
            width: auto !important; min-width: 140px !important; max-width: none !important;
        }
        html body #xmlJobsTable tbody td:nth-child(3) {
            position: static !important; left: auto !important; z-index: auto !important;
            width: auto !important; min-width: 140px !important; max-width: none !important;
        }
        html body #xmlJobsTable thead th:nth-child(1), html body #xmlJobsTable tbody td:nth-child(1) {
            position: sticky !important; left: 0 !important;
            width: 45px !important; min-width: 45px !important; max-width: 45px !important;
            box-sizing: border-box !important;
        }
        html body #xmlJobsTable thead th:nth-child(2), html body #xmlJobsTable tbody td:nth-child(2) {
            position: sticky !important; left: 45px !important;
            width: 140px !important; min-width: 140px !important; max-width: 140px !important;
            box-sizing: border-box !important;
        }
        html body #xmlJobsTable thead th:nth-child(4), html body #xmlJobsTable tbody td:nth-child(4) {
            position: sticky !important; left: 185px !important;
            width: 140px !important; min-width: 140px !important; max-width: 140px !important;
            box-sizing: border-box !important;
            overflow: hidden !important;
            text-overflow: ellipsis !important;
            white-space: nowrap !important;
        }
        html body #xmlJobsTable thead th:nth-child(5), html body #xmlJobsTable tbody td:nth-child(5) {
            position: sticky !important; left: 325px !important;
            width: 145px !important; min-width: 145px !important; max-width: 145px !important;
            border-right: 1px solid #dee2e6 !important;
            box-sizing: border-box !important;
            overflow: hidden !important;
            text-overflow: ellipsis !important;
            white-space: nowrap !important;
        }

        /* Fixed background for sticky columns to avoid see-through/overlap */
        html body #xmlJobsTable tbody tr:nth-child(even) td:nth-child(1),
        html body #xmlJobsTable tbody tr:nth-child(even) td:nth-child(2),
        html body #xmlJobsTable tbody tr:nth-child(even) td:nth-child(4),
        html body #xmlJobsTable tbody tr:nth-child(even) td:nth-child(5) { background-color: #f2f4f6 !important; }
        html body #xmlJobsTable tbody tr:nth-child(odd) td:nth-child(1),
        html body #xmlJobsTable tbody tr:nth-child(odd) td:nth-child(2),
        html body #xmlJobsTable tbody tr:nth-child(odd) td:nth-child(4),
        html body #xmlJobsTable tbody tr:nth-child(odd) td:nth-child(5) { background-color: #ffffff !important; }
        html body #xmlJobsTable tbody tr:hover td:nth-child(1),
        html body #xmlJobsTable tbody tr:hover td:nth-child(2),
        html body #xmlJobsTable tbody tr:hover td:nth-child(4),
        html body #xmlJobsTable tbody tr:hover td:nth-child(5) { background-color: #c4cbd3 !important; }

        html body #xmlJobsTable tbody td:nth-child(1),
        html body #xmlJobsTable tbody td:nth-child(2),
        html body #xmlJobsTable tbody td:nth-child(4),
        html body #xmlJobsTable tbody td:nth-child(5) {
            z-index: 10 !important;
        }

        /* Apply z-index only to the 4 sticky headers */
        html body #xmlJobsTable thead th:nth-child(1),
        html body #xmlJobsTable thead th:nth-child(2),
        html body #xmlJobsTable thead th:nth-child(4),
        html body #xmlJobsTable thead th:nth-child(5) {
            position: sticky !important;
            top: 0 !important;
            z-index: 120 !important;
            background-color: var(--header-bg) !important;
            color: #ffffff !important;
        }

        /* 6. Process Raw Numbers and Badges */
        .badge-article { color: #000; font-weight: bold; font-size: 12px; }
        .badge-cyan-num { color: #000; font-weight: 700; font-size: 12px; }
        .badge-blue-status { background-color: #0d6efd; color: #fff; padding: 3px 10px; border-radius: 12px; font-weight: 700; font-size: 10px; }
        .badge-missed { background-color: #dc3545; color: #fff; padding: 4px 10px; border-radius: 20px; font-size: 11px; font-weight: bold; display: inline-block; }

        .status-inprocess { background-color: #fd7e14 !important; color: white !important; border-radius: 12px; padding: 3px 10px; font-weight: 700; font-size: 10px; }
        .status-despatched { background-color: #198754 !important; color: white !important; border-radius: 12px; padding: 3px 10px; font-weight: 700; font-size: 10px; }
        
        /* Ensure Assign button text inside blue unassigned cells is always visible in blue */
        .btn-assign-task,
        .btn-assign-task *,
        html body [style*="#0d6efd"] .btn-assign-task,
        html body [style*="#0d6efd"] .btn-assign-task * {
            color: #0d6efd !important;
            font-weight: 700 !important;
        }
        .btn-assign-task:hover,
        .btn-assign-task:hover * {
            color: #0b5ed7 !important;
            background-color: #f8f9fa !important;
        }

        /* Darker table line divider after Missed TAT column (using table's slate gray, not black) */
        .border-missed-tat,
        table.dataTable thead th.border-missed-tat,
        table.dataTable tbody td.border-missed-tat {
            border-right: 2px solid #6c757d !important;
        }

        .form-control, .form-select, .input-group-text, .btn-sm {
            font-size: 12.5px !important;
        }
        .notification { position: fixed; top: 20px; right: 20px; z-index: 1060; min-width: 300px; }

        .table-scroll-container {
            max-height: calc(100vh - 380px);
            overflow-x: auto !important;
            overflow-y: auto !important;
            position: relative;
            border-top: 1px solid #dee2e6;
            scrollbar-color: #6c757d #f1f1f1 !important;
            scrollbar-width: thin !important;
        }
        .table-scroll-container::-webkit-scrollbar {
            width: 10px !important;
            height: 10px !important;
        }
        .table-scroll-container::-webkit-scrollbar-track {
            background: #f1f1f1 !important;
            border-radius: 4px;
        }
        .table-scroll-container::-webkit-scrollbar-thumb {
            background: #6c757d !important;
            border-radius: 4px;
        }
        .table-scroll-container::-webkit-scrollbar-thumb:hover {
            background: #5a6268 !important;
        }
        /* Section Nav Tabs (UQ Summary Style) */
        .nav-pills-unassigned .nav-link {
            border-radius: 8px;
            color: #64748b;
            font-weight: 600;
            padding: 7px 16px;
            margin-right: 6px;
            transition: all 0.2s;
            border: 1px solid transparent;
            background: transparent;
        }
        .nav-pills-unassigned .nav-link:hover {
            background: #e2e8f0;
            color: #334155;
        }
        .nav-pills-unassigned .nav-link.active {
            background: #0d6efd !important;
            color: #ffffff !important;
            box-shadow: 0 2px 8px rgba(13, 110, 253, 0.3);
        }
    </style>

</head>
<body>
    <?php require 'header.php'; ?>


    <div id="notificationContainer" class="notification"></div>
    
    <div class="container-fluid mt-4 px-4 pb-5">
        <!-- SECTION TABS (Matching UQ Summary) -->
        <div class="mb-3">
            <ul class="nav nav-pills nav-pills-unassigned" id="unassignedTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" id="tab-uq-unassigned-btn" data-bs-toggle="pill" data-bs-target="#tab-uq-unassigned" type="button" role="tab">
                        <i class="bi bi-table me-1"></i> UQ Unassigned Jobs
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="tab-wk-jats-btn" data-bs-toggle="pill" data-bs-target="#tab-wk-jats" type="button" role="tab">
                        <i class="fas fa-sitemap me-1"></i> WK SSR Process Unassigned Jobs
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="tab-wk-aop-btn" data-bs-toggle="pill" data-bs-target="#tab-wk-aop" type="button" role="tab">
                        <i class="fas fa-layer-group me-1"></i> WK AOP Process Unassigned Jobs
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="tab-wk-pmc-btn" data-bs-toggle="pill" data-bs-target="#tab-wk-pmc" type="button" role="tab">
                        <i class="fas fa-project-diagram me-1"></i> WK PMC JATS Process Unassigned Jobs
                    </button>
                </li>
            </ul>
        </div>

        <div class="tab-content" id="unassignedTabsContent">
            <div class="tab-pane fade show active" id="tab-uq-unassigned" role="tabpanel">
                <div class="card mb-4">
            <!-- Header -->
            <div class="card-header d-flex justify-content-between align-items-center py-3" style="background-color: #5e6b77; border-bottom: 2px solid #475569;">
                <h5 class="mb-0 fw-bold text-white"><i class="bi bi-table me-2 text-white"></i>UQ Unassigned Jobs</h5>
                <div class="d-flex align-items-center gap-3">
                    <span class="badge bg-light text-dark border px-3 py-2 fw-medium rounded-pill">
                        <i class="bi bi-person-circle me-1" style="color: #5e6b77 !important;"></i> <?php echo h($username); ?>
                    </span>
                    <div class="form-check form-switch mb-0">
                        <input class="form-check-input" type="checkbox" id="showCompleted" <?php echo $show_completed ? 'checked' : ''; ?> onchange="toggleShowCompleted()" style="cursor: pointer;">
                        <label class="form-check-label small fw-medium text-white" for="showCompleted" style="cursor: pointer; padding-top:2px;">Show Completed</label>
                    </div>
                </div>
            </div>
            
            <!-- Filter Bar -->
            <div class="card-body bg-white border-bottom p-3">
                <form method="get" class="row g-2 align-items-end">
                    <?php if($show_completed): ?> <input type="hidden" name="show_completed" value="1"> <?php endif; ?>
                    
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
                        <a href="xml.php<?= $show_completed ? '?show_completed=1' : '' ?>" class="btn btn-outline-secondary btn-sm" title="Reset Filters"><i class="fas fa-undo me-1"></i> Reset</a>
                    </div>
                </form>
            </div>

            <!-- Single Line Wide Table Data -->
            <div class="card-body p-0">
                <table id="xmlJobsTable" class="table table-hover w-100 mb-0">
                   <thead>
                        <tr>
                            <th>S.No</th>
                            <th>Rec Date (Time)</th>
                            <th>Mail Subject</th>
                            <th>Client Name</th>
                            <th>Journal / Issue</th>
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
                            <!-- Task Columns -->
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
                            <th>Action</th>
                        </tr>
                    </thead>

                </table>
            </div>
        </div>
            </div>
            <div class="tab-pane fade" id="tab-wk-jats" role="tabpanel">
                <?php require_once __DIR__ . '/wk_jats_unassigned_panel.php'; ?>
            </div>
            <div class="tab-pane fade" id="tab-wk-aop" role="tabpanel">
                <?php require_once __DIR__ . '/wk_aop_unassigned_panel.php'; ?>
            </div>
            <div class="tab-pane fade" id="tab-wk-pmc" role="tabpanel">
                <?php require_once __DIR__ . '/wk_pmc_jats_unassigned_panel.php'; ?>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
    
    <script>
    let table;
    const currentUser = '<?php echo h($username); ?>';
    const isTLUser = <?php echo $is_tl ? 'true' : 'false'; ?>;

    function showNotification(message, type = 'success') {
        const icon = type === 'success' ? '<i class="bi bi-check2-circle"></i>' : '<i class="bi bi-exclamation-circle"></i>';
        const bg = type === 'success' ? 'bg-success' : 'bg-danger';
        const toast = `
            <div class="toast show align-items-center text-white ${bg} border-0 mb-2 shadow" role="alert">
                <div class="d-flex">
                    <div class="toast-body fw-medium" style="font-size: 0.85rem">${icon} ${message}</div>
                    <button type="button" class="btn-close btn-close-white me-2 m-auto" onclick="$(this).closest('.toast').remove()"></button>
                </div>
            </div>`;
        $('#notificationContainer').append(toast);
        setTimeout(() => $('.toast').first().fadeOut(300, function() { $(this).remove(); }), 3500);
    }

    function toggleShowCompleted() {
        let params = new URLSearchParams(window.location.search);
        if ($('#showCompleted').is(':checked')) {
            params.set('show_completed', '1');
        } else {
            params.delete('show_completed');
        }
        window.location.search = params.toString();
    }

    function updateMultiDropdownText(itemSelector, textSelector, defaultLabel, pluralSuffix) {
        let checked = [];
        $(itemSelector + ':checked').each(function() {
            checked.push($(this).data('label') || $(this).val());
        });
        if (checked.length === 0) {
            $(textSelector).text(defaultLabel);
        } else if (checked.length <= 2) {
            $(textSelector).text(checked.join(', '));
        } else {
            $(textSelector).text(checked.length + ' ' + pluralSuffix + ' Selected');
        }
    }

    function syncMonthToDateInputs() {
        const $dateFrom = $('input[name="date_from"]');
        const $dateTo = $('input[name="date_to"]');
        if (!$dateFrom.length || !$dateTo.length) return;

        let selectedMonths = [];
        $('.month-check-item:checked').each(function() {
            const m = parseInt($(this).val(), 10);
            if (!isNaN(m) && m >= 1 && m <= 12) selectedMonths.push(m);
        });

        if (selectedMonths.length === 0) {
            $dateFrom.val('');
            $dateTo.val('');
            return;
        }

        const year = new Date().getFullYear();
        const minMonth = Math.min(...selectedMonths);
        const maxMonth = Math.max(...selectedMonths);
        const pad = n => String(n).padStart(2, '0');
        const lastDay = new Date(year, maxMonth, 0).getDate();

        $dateFrom.val(`${year}-${pad(minMonth)}-01`);
        $dateTo.val(`${year}-${pad(maxMonth)}-${pad(lastDay)}`);
    }

    $(document).ready(function() {
        const multiDropdowns = [
            { wrapSel: '#procDropdownWrap',   btnSel: '#processDropdownBtn', menuSel: '#processDropdownMenu', itemSel: '.process-check-item', clearSel: '#clearProcessesLink', textSel: '#processDropdownText', defLabel: 'Sort by Process', plural: 'Processes' },
            { wrapSel: '#statusDropdownWrap', btnSel: '#statusDropdownBtn',  menuSel: '#statusDropdownMenu',  itemSel: '.status-check-item',  clearSel: '#clearStatusesLink',  textSel: '#statusDropdownText',  defLabel: 'Filter by Job Status', plural: 'Statuses' },
            { wrapSel: '#monthDropdownWrap',  btnSel: '#monthDropdownBtn',   menuSel: '#monthDropdownMenu',   itemSel: '.month-check-item',   clearSel: '#clearMonthsLink',    textSel: '#monthDropdownText',   defLabel: 'Filter by Month', plural: 'Months', isMonth: true }
        ];

        multiDropdowns.forEach(cfg => {
            $(cfg.btnSel).on('click', function(e) {
                e.stopPropagation();
                multiDropdowns.forEach(other => {
                    if (other.menuSel !== cfg.menuSel) {
                        $(other.menuSel).removeClass('show');
                        $(other.btnSel).attr('aria-expanded', 'false');
                    }
                });
                $(cfg.menuSel).toggleClass('show');
                $(this).attr('aria-expanded', $(cfg.menuSel).hasClass('show'));
            });
            $(cfg.menuSel).on('click', function(e) {
                e.stopPropagation();
            });
            $(document).on('change', cfg.itemSel, function() {
                updateMultiDropdownText(cfg.itemSel, cfg.textSel, cfg.defLabel, cfg.plural);
                if (cfg.isMonth) syncMonthToDateInputs();
            });
            $(cfg.clearSel).on('click', function(e) {
                e.preventDefault();
                $(cfg.itemSel).prop('checked', false);
                updateMultiDropdownText(cfg.itemSel, cfg.textSel, cfg.defLabel, cfg.plural);
                if (cfg.isMonth) syncMonthToDateInputs();
            });
        });

        $(document).on('click', function(e) {
            multiDropdowns.forEach(cfg => {
                if (!$(e.target).closest(cfg.wrapSel).length) {
                    $(cfg.menuSel).removeClass('show');
                    $(cfg.btnSel).attr('aria-expanded', 'false');
                }
            });
        });

        let ajaxParams = new URLSearchParams(window.location.search);
        ajaxParams.set('fetch', 'data');
        let ajaxUrl = '?' + ajaxParams.toString();

        table = $('#xmlJobsTable').DataTable({
            ajax: ajaxUrl,
            autoWidth: false,
            ordering: false,
            pageLength: 25,
            dom: '<"top d-flex justify-content-between p-3"i p>r<"table-scroll-container"t>',
           columns:[
               { 
                    data: null, 
                    render: (data, type, row, meta) => `<span class="fw-bold">${meta.row + 1}</span>` 
                },
                { 
                    data: 'rec_date', 
                    render: data => {
                        if (!data) return '-';
                        let d = new Date(data);
                        const months = ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"];
                        let day = ("0" + d.getDate()).slice(-2);
                        let monthName = months[d.getMonth()];
                        let year = d.getFullYear();
                        let timePart = d.getHours().toString().padStart(2, '0') + ':' + d.getMinutes().toString().padStart(2, '0');
                        return `${day}-${monthName}-${year}-${timePart}`;
                    }
                },
                { 
                    data: 'mail_subject', 
                    className: "text-start", 
                    render: data => `<div style="max-width: 140px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="${data ? String(data).replace(/"/g, '&quot;') : ''}">${data || '-'}</div>` 
                },
                { 
                    data: 'client_name', 
                    className: "text-start fw-bold text-primary", 
                    render: data => `<div style="max-width: 115px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="${data ? data.replace(/"/g, '&quot;') : ''}">${data || '-'}</div>` 
                },
                { 
                    data: 'journal_issue', 
                    className: "text-start", 
                    render: data => `<div style="max-width: 120px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="${data ? data.replace(/"/g, '&quot;') : ''}">${data || '-'}</div>` 
                },
                { 
                    data: 'path', 
                    className: "text-start", 
                    render: data => `<div style="max-width: 140px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="${data ? String(data).replace(/"/g, '&quot;') : ''}">${data || '-'}</div>` 
                },
                { data: 'articles', render: data => `<span class="fw-bold text-dark" style="font-size: 12px;">${data || '-'}</span>` },
                
                // Process columns rendered as raw numbers in black text (no background, no rounded badge)
                ...['nlm', 'jats', 'clockss', 'scielo', 'ebsco', 'pubmed', 'biblat', 'doaj', 'html', 'new_html', 'direct_html'].map(field => {
                    return {
                        data: field,
                        render: function(data) {
                            let v = (data === null || data === undefined || String(data).trim() === '' || String(data).trim() === '-') ? '-' : String(data).trim();
                            if (v === '-') return `<span class="text-muted">-</span>`;
                            return `<span class="fw-bold text-dark" style="font-size: 12px;">${v}</span>`;
                        }
                    }
                }),

                { 
                    data: 'job_status', 
                    render: function(data, type, row) {
                        let statusText = data;
                        
                        if (data === 'Rework/Correction') {
                            return `<span class="badge" style="background-color: #6f42c1; color: #fff; font-weight: 700; padding: 3px 10px; border-radius: 12px; font-size: 10px;">Rework/Correction</span>`;
                        }

                        let tasks = [row.Image_user, row.table_medium_user, row.table_complex_user, row.table_qc_user, row.WPContent_user, row.nlm_user, row.jats_user, row.clockss_user, row.HTML_user, row.new_html_user, row.direct_html_user, row.html_qc_user, row.Scielo_user, row.ebsco_user, row.xml_medium_user, row.xml_complex_user, row.xml_qc_user, row.pubmed_user, row.biblat_user, row.doaj_user, row.doaj_pubmed_biblat_user, row.QC_user];
                        let isAssigned = false;
                        
                        for(let i=0; i<tasks.length; i++) {
                            let val = tasks[i] ? String(tasks[i]).trim() : '';
                            if(val !== '' && val !== '-' && val !== 'N/A' && val !== 'NA') {
                                isAssigned = true;
                                break;
                            }
                        }

                        if (!isAssigned) {
                            statusText = 'Need to Assign';
                        } else if (!data || data === '-' || String(data).trim() === '') {
                            statusText = 'Need to Assign';
                        }
                        
                        // Matches UQ Process: Inprocess = Blue, Despatched = Green
                        let colorClass = (statusText === 'Inprocess' || statusText === 'In Progress') ? 'status-inprocess' : (statusText === 'Despatched' ? 'status-despatched' : 'badge-blue-status');
                        return `<span class="badge ${colorClass}">${statusText}</span>`;
                    } 
                },
                { 
                    data: 'tat_to_client', 
                    render: data => {
                        if (!data) return '-';
                        let d = new Date(data);
                        const months = ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"];
                        let day = ("0" + d.getDate()).slice(-2);
                        let monthName = months[d.getMonth()];
                        let year = d.getFullYear();
                        return `<span class="fw-bold">${day}-${monthName}-${year}</span>`;
                    }
                },
                { 
                    data: null, 
                    className: 'border-missed-tat',
                    render: function(data, type, row) {
                        if (!row.tat_to_client) return '<span class="text-muted">-</span>';
                        
                        let tatDate = new Date(row.tat_to_client);
                        let today = new Date();
                        
                        // Reset time to compare only dates
                        tatDate.setHours(0, 0, 0, 0);
                        today.setHours(0, 0, 0, 0);

                        // Calculate difference in days
                        let diffTime = today.getTime() - tatDate.getTime();
                        let diffDays = Math.floor(diffTime / (1000 * 60 * 60 * 24));

                        // Show badge only if overdue and not despatched
                        if (diffDays > 0 && row.job_status !== 'Despatched') {
                            return `<span class="badge-missed">${diffDays} days</span>`;
                        }
                        return '<span class="text-muted">-</span>';
                    }
                },
                { data: 'instruction_to_image', render: (data, type, row) => `<input type="text" id="instruction_${row.id}" class="form-control form-control-sm" style="min-width:120px;" value="${(data||'').replace(/"/g, '&quot;')}">` },
                { 
                    data: 'image_path', 
                    className: "text-start", 
                    render: data => `<div style="max-width: 140px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="${data ? String(data).replace(/"/g, '&quot;') : ''}">${data || '-'}</div>` 
                },

                // Task Columns mapping with 3-Step Flow (Full Cell Coloring - Including Blue for Assign)
                ...[
                    { field: 'Image_user' },
                    { field: 'table_medium_user' }, { field: 'table_complex_user' }, { field: 'table_qc_user' },
                    { field: 'WPContent_user' },
                    { field: 'nlm_user' }, { field: 'jats_user' }, { field: 'clockss_user' },
                    { field: 'Scielo_user' }, { field: 'ebsco_user' },
                    { field: 'xml_medium_user' }, { field: 'xml_complex_user' }, { field: 'xml_qc_user' },
                    { field: 'pubmed_user' }, { field: 'biblat_user' }, { field: 'doaj_user' },
                    { field: 'doaj_pubmed_biblat_user' },
                    { field: 'HTML_user' }, { field: 'new_html_user' }, { field: 'direct_html_user' },
                    { field: 'html_qc_user' },
                    { field: 'QC_user' }
                ].map(task => {
                    return {
                        data: null,
                        createdCell: function(td, cellData, rowData, row, col) {
                            let val = rowData[task.field] ? String(rowData[task.field]).trim() : '';
                            let rawVal = rowData[task.field + '_raw'] ? String(rowData[task.field + '_raw']).trim() : '';

                            // Apply full cell background colors using !important to override zebra stripes
                            if (val === 'N/A' || val === 'NA') {
                                $(td).attr('style', 'background-color: #e9ecef !important; color: #6c757d !important; vertical-align: middle !important;');
                            } else if (!val || val === '-' || val === '') {
                                // Assign State (Full Blue Cell)
                                $(td).attr('style', 'background-color: #0d6efd !important; vertical-align: middle !important;');
                            } else {
                                let rawTokens = rawVal.split(',').map(s => s.trim()).filter(Boolean);
                                if (isTLUser) {
                                    let allDone = rawTokens.length > 0 && rawTokens.every(t => t.includes('✓'));
                                    let anyStarted = rawTokens.some(t => t.includes('/'));
                                    if (allDone) {
                                        $(td).attr('style', 'background-color: #198754 !important; color: #ffffff !important; font-weight: 600 !important; vertical-align: middle !important;');
                                    } else if (!anyStarted) {
                                        $(td).attr('style', 'background-color: #c27ba0 !important; color: #ffffff !important; vertical-align: middle !important;');
                                    } else {
                                        $(td).attr('style', 'background-color: #fd7e14 !important; color: #ffffff !important; vertical-align: middle !important;');
                                    }
                                } else {
                                    let myIdx = rawTokens.findIndex(t => t.split('/')[0].trim() === currentUser);
                                    if (myIdx === -1) {
                                        $(td).attr('style', 'background-color: #e9ecef !important; color: #6c757d !important; vertical-align: middle !important;');
                                    } else if (rawTokens[myIdx].includes('✓')) {
                                        $(td).attr('style', 'background-color: #198754 !important; color: #ffffff !important; font-weight: 600 !important; vertical-align: middle !important;');
                                    } else if (!rawTokens[myIdx].includes('/')) {
                                        $(td).attr('style', 'background-color: #c27ba0 !important; color: #ffffff !important; vertical-align: middle !important;');
                                    } else {
                                        $(td).attr('style', 'background-color: #fd7e14 !important; color: #ffffff !important; vertical-align: middle !important;');
                                    }
                                }
                            }
                        },
                        render: function(data, type, row) {
                            let f = task.field;
                            let val = row[f] ? String(row[f]).trim() : '';
                            let rawVal = row[f + '_raw'] ? String(row[f + '_raw']).trim() : '';

                            // 1. Not Applicable (N/A) -> Plain text since cell is grey
                            if (val === 'N/A' || val === 'NA') {
                                return `<span style="font-size:11px; font-weight: 600;">N/A</span>`;
                            }

                            // 2. Step 1: Initial Unassigned State -> Show [ Assign ] Button (White Button on Blue Cell)
                            if (!val || val === '-' || val === '') {
                                return `<button type="button" class="btn btn-sm btn-assign-task rounded-pill px-3 py-0 shadow-sm" 
                                            style="font-size:11px; height:24px; line-height:22px; color: #0d6efd !important; background-color: #ffffff !important; font-weight: 700; border: none;" 
                                            onclick="assignTask(${row.id}, '${f}')"><span style="color: #0d6efd !important; font-weight: 700;">Assign</span></button>`;
                            }

                            let rawTokens = rawVal.split(',').map(s => s.trim()).filter(Boolean);
                            let dispTokens = val.split(',').map(s => s.trim()).filter(Boolean);

                            if (isTLUser) {
                                let allDone = rawTokens.length > 0 && rawTokens.every(t => t.includes('✓'));
                                if (allDone) {
                                    return `<span style="font-size: 11.5px; display: inline-flex; align-items: center; gap: 4px;">${val}</span>`;
                                }
                                let anyStarted = rawTokens.some(t => t.includes('/'));
                                if (!anyStarted) {
                                    let assignedNames = dispTokens.map(t => t.split('/')[0].trim()).join(' / ');
                                    return `<span class="fw-semibold text-white" style="font-size:11px;">Assigned to ${assignedNames}</span>`;
                                }
                                // If TL assigned to multiple TMs (or another TM), show all assigned TM names in one box
                                if (rawTokens.length > 1 || (rawTokens.length === 1 && rawTokens[0].split('/')[0].trim() !== currentUser)) {
                                    return `<span class="fw-semibold text-white" style="font-size:11px;">${val}</span>`;
                                }
                                // Single-TM assigned to current TL user -> keep # and ✓ controls
                                let p = val.split('/');
                                let user = p[0] || val || currentUser;
                                let seq = p[2] ? p[2].replace('✓', '').trim() : '';
                                return `<div class="d-flex align-items-center justify-content-center gap-1">
                                            <span class="fw-semibold text-white" style="font-size:11px;">${user}</span>
                                            <input type="text" id="seq_${f}_${row.id}" class="form-control text-center px-1 shadow-none" 
                                                style="width: 38px; height: 24px; font-size: 11px; border: 1px solid #ffffff; border-radius: 4px; color: #000; background-color: #ffffff;" 
                                                placeholder="#" value="${seq}" 
                                                onkeydown="if(event.key === 'Enter') { completeTask(${row.id}, '${f}', this.value); }">
                                            <button type="button" class="btn btn-sm btn-light p-0 d-flex align-items-center justify-content-center shadow-sm" 
                                                    style="width: 24px; height: 24px; border-radius: 4px; border: none; color: #fd7e14; background-color: #ffffff;" 
                                                    onclick="completeTask(${row.id}, '${f}')" title="Complete Task">
                                                <i class="bi bi-check-lg" style="font-size:13px; font-weight:bold;"></i>
                                            </button>
                                        </div>`;
                            } else {
                                // TM Login: show ONLY their own name if assigned to them
                                let myIdx = rawTokens.findIndex(t => t.split('/')[0].trim() === currentUser);
                                if (myIdx === -1) {
                                    return `<span class="text-muted" style="font-size:11px;">-</span>`;
                                }
                                let myDisp = dispTokens[myIdx] || rawTokens[myIdx];
                                if (rawTokens[myIdx].includes('✓')) {
                                    return `<span style="font-size: 11.5px; display: inline-flex; align-items: center; gap: 4px;">${myDisp}</span>`;
                                }
                                if (!rawTokens[myIdx].includes('/')) {
                                    let tmName = myDisp.split('/')[0].trim();
                                    return `<button type="button" class="btn btn-sm rounded-pill px-3 py-0 shadow-sm"
                                                style="font-size:11px; height:24px; line-height:22px; color:#c27ba0 !important; background-color:#ffffff !important; font-weight:700; border:none;"
                                                onclick="assignTask(${row.id}, '${f}')"><span style="color:#c27ba0 !important; font-weight:700;">Assigned to ${tmName}</span></button>`;
                                }
                                let p = myDisp.split('/');
                                let user = p[0] || myDisp || currentUser;
                                let seq = p[2] ? p[2].replace('✓', '').trim() : '';
                                let tLog = (row.time_logs && row.time_logs[f]) ? row.time_logs[f] : null;
                                let isPaused = !!(tLog && Number(tLog.is_paused) === 1);
                                return `<div class="d-flex align-items-center justify-content-center gap-1">
                                            <span class="fw-semibold text-white" style="font-size:11px;">${user}</span>
                                            <input type="text" id="seq_${f}_${row.id}" class="form-control text-center px-1 shadow-none" 
                                                style="width: 38px; height: 24px; font-size: 11px; border: 1px solid #ffffff; border-radius: 4px; color: #000; background-color: #ffffff;" 
                                                placeholder="#" value="${seq}" 
                                                onkeydown="if(event.key === 'Enter') { completeTask(${row.id}, '${f}', this.value); }">
                                            <button type="button" class="btn btn-sm btn-light p-0 d-flex align-items-center justify-content-center shadow-sm" 
                                                    style="width: 24px; height: 24px; border-radius: 4px; border: none; color: ${isPaused ? '#198754' : '#0d6efd'}; background-color: #ffffff;" 
                                                    onclick="togglePauseTask(${row.id}, '${f}', ${isPaused ? 1 : 0})" title="${isPaused ? 'Resume Timer' : 'Pause Timer'}">
                                                ${isPaused
                                                    ? '<svg width="13" height="13" viewBox="0 0 16 16" fill="#198754" aria-hidden="true"><path d="m11.596 8.697-6.363 3.692c-.54.313-1.233-.066-1.233-.697V4.308c0-.63.692-1.01 1.233-.696l6.363 3.692a.802.802 0 0 1 0 1.393"/></svg>'
                                                    : '<svg width="13" height="13" viewBox="0 0 16 16" fill="#0d6efd" aria-hidden="true"><path d="M5.5 3.5A1.5 1.5 0 0 1 7 5v6a1.5 1.5 0 0 1-3 0V5a1.5 1.5 0 0 1 1.5-1.5m5 0A1.5 1.5 0 0 1 12 5v6a1.5 1.5 0 0 1-3 0V5a1.5 1.5 0 0 1 1.5-1.5"/></svg>'
                                                }
                                            </button>
                                            <button type="button" class="btn btn-sm btn-light p-0 d-flex align-items-center justify-content-center shadow-sm" 
                                                    style="width: 24px; height: 24px; border-radius: 4px; border: none; color: #fd7e14; background-color: #ffffff;" 
                                                    onclick="completeTask(${row.id}, '${f}')" title="Complete Task">
                                                <i class="bi bi-check-lg" style="font-size:13px; font-weight:bold;"></i>
                                            </button>
                                        </div>`;
                            }
                        }
                    }
                }),

                { 
                    data: 'despatched_date', 
                    render: (data, type, row) => {
                        if (!data || data === '0000-00-00' || row.job_status !== 'Despatched') return '-';
                        
                        let d = new Date(data);
                        const months = ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"];
                        let day = ("0" + d.getDate()).slice(-2);
                        let monthName = months[d.getMonth()];
                        let year = d.getFullYear();
                        return `${day}-${monthName}-${year}`;
                    }
                },
                { data: 'remarks', render: (data, type, row) => `<input type="text" id="remarks_${row.id}" class="form-control form-control-sm" style="min-width:140px;" value="${(data||'').replace(/"/g, '&quot;')}">` },
                { 
                    data: null, 
                    render: (d, t, row) => `
                        <button type="button" class="btn btn-primary btn-sm px-3" onclick="saveRow(${row.id})"><i class="bi bi-save me-1"></i> Save</button>
                        <input type="hidden" id="status_${row.id}" value="${row.status || ''}">
                        <input type="hidden" id="job_status_${row.id}" value="${row.job_status || ''}">
                        <input type="hidden" id="billed_${row.id}" value="${row.Billed || ''}">
                        <input type="hidden" id="xml_status_${row.id}" value="${row.xml_status || ''}">
                        <input type="hidden" id="html_status_${row.id}" value="${row.html_status || ''}">
                        <input type="hidden" id="scielo_status_${row.id}" value="${row.scielo_ebsco_status || ''}">
                        <input type="hidden" id="pubmed_status_${row.id}" value="${row.pubmed_biblat_status || ''}">
                    `
                }
            ],
            language: { 
                search: "", 
                searchPlaceholder: "Search records...",
                info: "<span class='text-muted small'>Showing _START_ to _END_ of _TOTAL_ entries</span>",
                paginate: { previous: "<i class='bi bi-chevron-left'></i>", next: "<i class='bi bi-chevron-right'></i>" }
            }
        });

        table.on('page.dt search.dt order.dt', function () {
            $('.table-scroll-container').scrollLeft(0);
        });
    });

    function assignTask(id, field) {
        if (isTLUser) return;
        $.post('?', { action: 'assign_to_me', id: id, field: field }, function(res) {
            if(res.success) { showNotification(res.message); table.ajax.reload(null, false); } 
            else { showNotification(res.error, 'danger'); }
        }, 'json');
    }

    function togglePauseTask(id, field, currentlyPaused) {
        if (isTLUser) return;
        $.post('?', { action: 'toggle_pause', id: id, field: field, pause_action: currentlyPaused ? 'resume' : 'pause' }, function(res) {
            if (res.success) { showNotification(res.message); table.ajax.reload(null, false); }
            else { showNotification(res.error || 'Action failed', 'danger'); }
        }, 'json');
    }

    function completeTask(id, field, providedValue = null) {
        let seq = (providedValue !== null) ? providedValue : $(`#seq_${field}_${id}`).val();
        
        if (seq === null || seq === undefined || String(seq).trim() === "") {
            showNotification('Please enter a value.', 'danger');
            return;
        }
        
        $.ajax({
            url: '?',
            type: 'POST',
            data: { action: 'complete', id: id, field: field, seq_number: seq },
            dataType: 'json',
            success: function(res) {
                if(res.success) { 
                    showNotification(res.message); 
                    table.ajax.reload(null, false); 
                } else { 
                    showNotification(res.error, 'danger'); 
                }
            },
            error: function(xhr, status, error) {
                console.error(xhr.responseText); // Ithu console-la exact error-ah kaattum
                showNotification('Saving failed. Check console for details.', 'danger');
            }
        });
    }

    function saveRow(id) {
        let payload = {
            action: 'full_update', id: id,
            status: $(`#status_${id}`).val(), 
            job_status: $(`#job_status_${id}`).val(), 
            billed: $(`#billed_${id}`).val(),
            xml_status: $(`#xml_status_${id}`).val(), 
            html_status: $(`#html_status_${id}`).val(),
            scielo_status: $(`#scielo_status_${id}`).val(), 
            pubmed_status: $(`#pubmed_status_${id}`).val(),
            despatched_date: $(`#despatched_date_${id}`).val(),
            instruction: $(`#instruction_${id}`).val(), 
            remarks: $(`#remarks_${id}`).val(), 
            final_remarks: $(`#final_remarks_${id}`).val()
        };
        $.post('?', payload, function(res) {
            if(res.success) { showNotification(res.message); table.ajax.reload(null, false); } 
            else { showNotification(res.error, 'danger'); }
        }, 'json');
    }

    // Preserve horizontal & vertical scroll position across DataTable ajax.reload and page reloads
    (function() {
        const KEY = 'uq_unassigned_scroll_pos';
        let dtSavedLeft = null;
        let dtSavedTop = null;
        function getScrollEl() {
            return document.querySelector('.table-scroll-container') || document.querySelector('.dataTables_scrollBody');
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
        $(document).on('preXhr.dt', '#xmlJobsTable', function() {
            const el = getScrollEl();
            if (el) {
                dtSavedLeft = el.scrollLeft;
                dtSavedTop = el.scrollTop;
            }
        });
        $(document).on('draw.dt', '#xmlJobsTable', function() {
            const el = getScrollEl();
            if (!el) return;
            if (dtSavedLeft !== null || dtSavedTop !== null) {
                const l = dtSavedLeft || 0;
                const t = dtSavedTop || 0;
                requestAnimationFrame(function() {
                    el.scrollLeft = l;
                    el.scrollTop = t;
                });
            } else {
                try {
                    const raw = sessionStorage.getItem(KEY);
                    if (raw) {
                        const pos = JSON.parse(raw);
                        sessionStorage.removeItem(KEY);
                        requestAnimationFrame(function() {
                            if (pos.left) el.scrollLeft = pos.left;
                            if (pos.top) el.scrollTop = pos.top;
                            if (pos.winY) window.scrollTo(0, pos.winY);
                        });
                    }
                } catch (e) {}
            }
        });
    })();
    </script>
</body>
</html>
