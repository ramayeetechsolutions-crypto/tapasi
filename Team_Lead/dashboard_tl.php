<?php
require 'db.php';
session_start();

$pageTitle = "Dashboard";
$currentPage = "dashboard";
include 'header.php';

// Get current user
$current_user = $_SESSION['username'] ?? '';
$is_wk_ce_tl = ((int)($team ?? 0) === 6 || strtoupper(trim($current_user)) === 'TPS001');
require_once __DIR__ . '/../includes/wk_ts/wk_ts_dashboard_widgets.php';
$is_wk_ts_dashboard = !empty($is_wk_ts_tl);

// Get username from request (example: from form, session, or GET/POST)
$employee_username = $current_user; // Replace with actual username source

// Prepare SQL query to fetch employee_name
$sql = "SELECT `employee_name` FROM `employee_master` WHERE `employee_username` = ?";

$stmt = $mysqli->prepare($sql);
$stmt->bind_param("s", $employee_username);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    // Fetch the employee name
    $row = $result->fetch_assoc();
    $current_user_name = $row['employee_name'];

}
// Count total clients
// $client_count = 0;
// $client_stmt = $mysqli->prepare("SELECT COUNT(*) as total FROM client_master WHERE status='Active'");
// if ($client_stmt) {
//     $client_stmt->execute();
//     $client_result = $client_stmt->get_result();
//     $client_data = $client_result->fetch_assoc();
//     $client_count = $client_data['total'];
//     $client_stmt->close();
// }

// // Count jobs by status
// // Count jobs by status
// $need_to_assign_count = 0;
// $in_progress_count = 0;
// $completed_count = 0;

// // Initialize metric counters (Point 3 Part 1)
// $total_ce_words = 0;
// $total_pag_pages = 0;
// $total_ap_errors = 0;

// $ename=$_SESSION["ename"];
// // Get all jobs, calculate status, and fetch counts
// $jobs_sql = "
//     SELECT 
//     j.job_id, 
//     j.job_date,
//     j.word_count,
//     j.page_count,
//     j.errors,
//     jm.job_name AS process,
//     ce.status AS ce_status,
//     le.status AS le_status,
//     pag.status AS pag_status,
//     qc.status AS qc_status
// FROM 
//     jobs j
// JOIN 
//     job_master jm ON j.process_id = jm.job_id
// LEFT JOIN 
//     ce ON ce.job_id = j.job_id
// LEFT JOIN 
//     le ON le.job_id = j.job_id
// LEFT JOIN 
//     pag ON pag.job_id = j.job_id
// LEFT JOIN 
//     qc ON qc.job_id = j.job_id
// WHERE 
//     j.assigned_to='$ename'
// ";

// $jobs_stmt = $mysqli->prepare($jobs_sql);
// if ($jobs_stmt) {
//     $jobs_stmt->execute();
//     $jobs_result = $jobs_stmt->get_result();
    
//     // Process stage mapping
//     $processStageMap = [
//         'CE' => ['CE', 'LE'],
//         'PAG' => ['PAG', 'QC'],
//         'CE+PAG' => ['CE', 'LE', 'PAG', 'QC'],
//         'CE+PAG+XML' => ['CE', 'LE', 'PAG', 'QC', 'XML'],
//         'CE+XML' => ['CE', 'LE', 'XML'],
//         'PAG+XML' => ['PAG', 'QC', 'XML'],
//         'XML' => ['XML'],
//     ];
    
//     while ($row = $jobs_result->fetch_assoc()) {
//         $process_name = $row['process'];
//         $normalized_process = strtoupper(str_replace(' ', '', $process_name));
//         $required_stages = $processStageMap[$normalized_process] ?? [];
        
//         // Determine final status based on required stages
//         $all_completed = true;
//         $has_in_progress = false;
//         $has_need_to_assign = false;

//         // Accumulate metric values inside the loop
//         $total_ce_words += (int)($row['word_count'] ?? 0);
//         $total_pag_pages += (int)($row['page_count'] ?? 0);
//         $total_ap_errors += (int)($row['errors'] ?? 0);
        
//         foreach ($required_stages as $stage) {
//             $status_field = strtolower($stage) . '_status';
//             $stage_status = $row[$status_field] ?? 'Need to Assign';
            
//             if ($stage_status !== 'Completed') {
//                 $all_completed = false;
                
//                 if ($stage_status === 'In Progress') {
//                     $has_in_progress = true;
//                 } elseif ($stage_status === 'Need to Assign') {
//                     $has_need_to_assign = true;
//                 }
//             }
//         }
        
//         // Determine final status and count
//         if ($all_completed) {
//             $completed_count++;
//         } elseif ($has_in_progress) {
//             $in_progress_count++;
//         } elseif ($has_need_to_assign) {
//             $need_to_assign_count++;
//         } else {
//             $in_progress_count++;
//         }
//     }
//     $jobs_stmt->close();
// }

// // Count today's new jobs
// $today = date('Y-m-d');
// $today_jobs_count = 0;
// $today_stmt = $mysqli->prepare("SELECT COUNT(*) as total FROM jobs WHERE DATE(job_date) = ?");
// if ($today_stmt) {
//     $today_stmt->bind_param("s", $today);
//     $today_stmt->execute();
//     $today_result = $today_stmt->get_result();
//     $today_data = $today_result->fetch_assoc();
//     $today_jobs_count = $today_data['total'];
//     $today_stmt->close();
// }

// // Total jobs count
// $total_jobs_count = $need_to_assign_count + $in_progress_count + $completed_count;

// --- 1. CLIENT LOGIC: Get separate counts for Active, Passive and Inactive ---
$total_client_count = 0;
$active_client_count = 0;
$passive_client_count = 0;
$inactive_client_count = 0;
$total_active_in_master = 0;
$client_res = $mysqli->query("SELECT status, COUNT(*) as count FROM client_master GROUP BY status");
while($c = $client_res->fetch_assoc()){
    if($c['status'] == 'Active') $total_active_in_master = (int)$c['count'];
    if($c['status'] == 'Inactive') $inactive_client_count = (int)$c['count'];
}
$active_clients_res = $mysqli->query("SELECT COUNT(DISTINCT client_id) as cnt FROM jobs WHERE client_id IN (SELECT client_id FROM client_master WHERE status = 'Active')");
if ($active_clients_res && $row_act = $active_clients_res->fetch_assoc()) {
    $active_client_count = (int)$row_act['cnt'];
}
$passive_client_count = max(0, $total_active_in_master - $active_client_count);
$total_client_count = $active_client_count + $passive_client_count + $inactive_client_count;

// --- 2. JOB LOGIC: Initialize metrics ---
$need_to_assign_count = 0;
$in_progress_count = 0;
$completed_count = 0;
$total_ce_words = 0;
$total_pag_pages = 0;
$total_ap_articles = 0; 
$total_xml_articles = 0;

$ename = trim((string)($_SESSION['ename'] ?? ''));
if ($ename === '' && !empty($current_user)) {
    $emp_stmt = $mysqli->prepare("SELECT employee_name FROM employee_master WHERE employee_username = ? LIMIT 1");
    if ($emp_stmt) {
        $emp_stmt->bind_param("s", $current_user);
        $emp_stmt->execute();
        $emp_res = $emp_stmt->get_result()->fetch_assoc();
        $emp_stmt->close();
        if (!empty($emp_res['employee_name'])) {
            $ename = trim($emp_res['employee_name']);
        }
    }
}
if ($ename === '') {
    $ename = (string)$current_user;
}
$ename_esc = $mysqli->real_escape_string($ename);

// Fetch all jobs to calculate statuses and production sums
$jobs_res = $mysqli->query("SELECT j.*, jm.job_name AS process, ce.status AS ce_status, le.status AS le_status, pag.status AS pag_status, qc.status AS qc_status 
                             FROM jobs j JOIN job_master jm ON j.process_id = jm.job_id 
                             LEFT JOIN ce ON ce.job_id = j.job_id LEFT JOIN le ON le.job_id = j.job_id 
                             LEFT JOIN pag ON pag.job_id = j.job_id LEFT JOIN qc ON qc.job_id = j.job_id 
                             WHERE j.assigned_to='$ename_esc'");

while ($row = $jobs_res->fetch_assoc()) {
    $pname = strtoupper(str_replace(' ', '', $row['process']));
    
    //PRODUCTION SUMS
    $total_ce_words += (int)($row['word_count'] ?? 0);
    $total_pag_pages += (int)($row['page_count'] ?? 0);
    
    // ARTICLE CATEGORIES
    if (strpos($pname, 'XML') !== false) $total_xml_articles++;
    if (strpos($pname, 'AP') !== false) $total_ap_articles++;

    // STATUS LOGIC
    $processStageMap = ['CE'=>['CE','LE'],'PAG'=>['PAG','QC'],'CE+PAG'=>['CE','LE','PAG','QC'],'CE+PAG+XML'=>['CE','LE','PAG','QC','XML'],'CE+XML'=>['CE','LE','XML'],'PAG+XML'=>['PAG','QC','XML'],'XML'=>['XML']];
    $required = $processStageMap[$pname] ?? [];
    $is_done = true; $is_ip = false;

    foreach($required as $s) {
        $st = $row[strtolower($s).'_status'] ?? 'Need to Assign';
        if($st !== 'Completed') $is_done = false;
        if($st === 'In Progress') $is_ip = true;
    }

    if($is_done) $completed_count++; 
    elseif($is_ip) $in_progress_count++; 
    else $need_to_assign_count++;
}
$total_jobs_count = $need_to_assign_count + $in_progress_count + $completed_count;

// --- 3. UI PERCENTAGES ---
$nta_per = $total_jobs_count > 0 ? round(($need_to_assign_count / $total_jobs_count) * 100) : 0;
$ip_per = $total_jobs_count > 0 ? round(($in_progress_count / $total_jobs_count) * 100) : 0;
$c_per = $total_jobs_count > 0 ? round(($completed_count / $total_jobs_count) * 100) : 0;

// --- 4. TODAY'S OVERVIEW & PROCESS COUNTS (CORRECTED) ---
$today = date('Y-m-d');

// Input/Output Logic (Keeping TL filter for these)
$today_input_count = $mysqli->query("SELECT COUNT(*) FROM jobs WHERE DATE(job_date) = '$today' AND assigned_to = '$ename_esc'")->fetch_row()[0];
$today_output_count = $mysqli->query("SELECT COUNT(q.id) FROM qc q JOIN jobs j ON q.job_id = j.job_id WHERE q.status = 'Completed' AND DATE(q.last_updated) = '$today' AND j.assigned_to = '$ename_esc'")->fetch_row()[0];

// --- 5. DIRECT PROCESS COUNTS (To match your tables exactly) ---
// CE In-Progress (Ippo ithu 10-nu correct-ah varum)
$ce_ip = $mysqli->query("SELECT COUNT(*) FROM ce WHERE status = 'In Progress'")->fetch_row()[0];

// LE In-Progress (Unna screenshot padi 7 varum)
$le_ip = $mysqli->query("SELECT COUNT(*) FROM le WHERE status = 'In Progress'")->fetch_row()[0];

// PAG In-Progress (Unna screenshot padi 6 varum)
$pag_ip = $mysqli->query("SELECT COUNT(*) FROM pag WHERE status = 'In Progress'")->fetch_row()[0];

// QC In-Progress
$qc_ip = $mysqli->query("SELECT COUNT(*) FROM qc WHERE status = 'In Progress'")->fetch_row()[0];

// Today's Overview "In Progress Articles" count
$current_ip_count = $ce_ip; 

// Percentage Calculation (Base is Total Jobs 30)
$total_assigned = ($total_jobs_count > 0) ? $total_jobs_count : 1;
$ce_per  = round(($ce_ip / $total_assigned) * 100);
$le_per  = round(($le_ip / $total_assigned) * 100);
$pag_per = round(($pag_ip / $total_assigned) * 100);
$qc_per  = round(($qc_ip / $total_assigned) * 100);

if (!empty($is_wk_ts_dashboard)) {
    $tsDash = tapasi_fetch_wk_ts_dashboard_metrics($mysqli);
    $total_client_count    = $tsDash['total_journals'];
    $active_client_count   = $tsDash['active_journals'];
    $passive_client_count  = $tsDash['passive_journals'];
    $inactive_client_count = $tsDash['inactive_journals'];
    $total_jobs_count      = $tsDash['total_jobs'];
    $need_to_assign_count  = $tsDash['need_to_assign'];
    $in_progress_count     = $tsDash['in_progress'];
    $completed_count       = $tsDash['completed'];
    $nta_per               = $tsDash['nta_pct'];
    $ip_per                = $tsDash['ip_pct'];
    $c_per                 = $tsDash['comp_pct'];
    $today_input_count     = $tsDash['today_input'];
    $today_output_count    = $tsDash['today_output'];
    $current_ip_count      = $tsDash['today_in_progress'];
}
?>

<main class="main-content">
<?php require_once __DIR__ . '/../includes/celebration_wish_banner.php'; tapasi_render_celebration_wish_banner($mysqli); ?>
<?php require_once __DIR__ . '/../includes/team_message_banner.php'; tapasi_render_team_message_banner($mysqli); ?>
    
    <!-- Dashboard Header (Matched to Super Admin) -->
    <div class="dashboard-header" style="background: linear-gradient(135deg, #6c757d 0%, #525960 100%) !important; color: #ffffff !important; padding: 18px 24px !important; border-radius: 14px !important; margin-bottom: 22px !important; box-shadow: 0 4px 14px rgba(0, 0, 0, 0.08) !important; width: 100% !important;">
        <div class="d-flex justify-content-between align-items-center w-100" style="width: 100% !important;">
            <div>
                <h1 class="dashboard-title mb-1 text-white" style="color: #ffffff !important; font-size: 1.5rem !important; font-weight: 600 !important;"><i class="fas fa-chart-line me-2" style="color: #ffffff !important;"></i>Dashboard</h1>
                <p class="dashboard-subtitle mb-0" style="color: rgba(255,255,255,0.88) !important; font-size: 0.9rem !important;">Welcome back, <strong><?php echo htmlspecialchars((string)$ename); ?></strong></p>
            </div>
            <div class="d-flex align-items-center gap-2 ms-auto" style="margin-left: auto !important;">
                <span class="date-badge bg-white text-dark" style="background-color: #ffffff !important; color: #212529 !important; padding: 6px 14px; border-radius: 20px; font-size: 0.85rem; font-weight: 600; box-shadow: 0 2px 6px rgba(0,0,0,0.08);">
                    <i class="fas fa-calendar-alt me-1" style="color: #212529 !important;"></i><?php echo date('M j, Y'); ?>
                </span>
            </div>
        </div>
    </div>
    
    <!-- <div class="stats-cards">
        <div class="stat-card">
            <div class="stat-icon clients">
                <i class="fas fa-users"></i>
            </div>
            <div class="stat-info">
                <h3><?= number_format($client_count) ?></h3>
                <p>Total Clients</p>
            </div>
        </div> -->
        
        <!-- <div class="stat-card">
            <div class="stat-icon pending">
                <i class="fas fa-clock"></i>
            </div>
            <div class="stat-info">
                <h3><?= number_format($need_to_assign_count) ?></h3>
                <p>Need to Assign</p>
            </div>
        </div> -->
        
        <!-- <div class="stat-card">
            <div class="stat-icon progress">
                <i class="fas fa-spinner"></i>
            </div>
            <div class="stat-info">
                <h3><?= number_format($in_progress_count) ?></h3>
                <p>In Progress</p>
            </div>
        </div> -->
        
        <!-- <div class="stat-card">
            <div class="stat-icon completed">
                <i class="fas fa-check-circle"></i>
            </div>
            <div class="stat-info">
                <h3><?= number_format($completed_count) ?></h3>
                <p>Completed</p>
            </div>
        </div> -->
        
        <!--div class="stat-card">
            <div class="stat-icon today">
                <i class="fas fa-calendar-day"></i>
            </div>
            <div class="stat-info">
                <h3><?= number_format($today_jobs_count) ?></h3>
                <p>Today's New Jobs</p>
            </div>
        </div-->
        
        <!-- <div class="stat-card">
            <div class="stat-icon total">
                <i class="fas fa-tasks"></i>
            </div>
            <div class="stat-info">
                <h3><?= number_format($total_jobs_count) ?></h3>
                <p>Total Jobs</p>
            </div>
        </div>
    </div> -->

    <!-- CE Words Card -->
        <!-- <div class="stat-card" style="border-left-color: #667eea;">
            <div class="stat-icon" style="background: linear-gradient(45deg, #667eea, #764ba2);">
                <i class="fas fa-file-word"></i>
            </div>
            <div class="stat-info">
                <h3><?= number_format($total_ce_words) ?></h3>
                <p>CE Words</p>
            </div>
        </div> -->

        <!-- PAG Pages Card -->
        <!-- <div class="stat-card" style="border-left-color: #38f9d7;">
            <div class="stat-icon" style="background: linear-gradient(45deg, #43e97b, #38f9d7);">
                <i class="fas fa-file-alt"></i>
            </div>
            <div class="stat-info">
                <h3><?= number_format($total_pag_pages) ?></h3>
                <p>PAG Pages</p>
            </div>
        </div> -->

        <!-- AP Errors Card -->
        <!-- <div class="stat-card" style="border-left-color: #f5576c;">
            <div class="stat-icon" style="background: linear-gradient(45deg, #f093fb, #f5576c);">
                <i class="fas fa-exclamation-triangle"></i>
            </div>
            <div class="stat-info">
                <h3><?= number_format($total_ap_errors) ?></h3>
                <p>AP Errors</p>
            </div>
        </div> -->

    <?php if (!empty($wk_ap_role)): ?>
    <?php require_once __DIR__ . '/../includes/wk_ap/wk_ap_reports.php'; wk_ap_dashboard_cards(); ?>
    <?php else: ?>
    <?php if ($is_wk_ce_tl): ?>
    <!-- WK-CE ROW 1: JOURNALS -->
    <div class="row mb-3 g-3">
        <div class="col-md-3 col-sm-6">
            <div class="sys-kpi-card kpi-blue">
                <div class="sys-kpi-icon"><i class="fas fa-book"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">Total Journals</div>
                    <div class="sys-kpi-value"><?= (int)$total_client_count ?></div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="sys-kpi-card kpi-cyan">
                <div class="sys-kpi-icon"><i class="fas fa-check-circle"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">Active Journals</div>
                    <div class="sys-kpi-value"><?= number_format((int)$active_client_count) ?></div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="sys-kpi-card kpi-amber">
                <div class="sys-kpi-icon"><i class="fas fa-pause-circle"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">Passive Journals</div>
                    <div class="sys-kpi-value"><?= number_format((int)$passive_client_count) ?></div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="sys-kpi-card kpi-rose">
                <div class="sys-kpi-icon"><i class="fas fa-ban"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">Inactive Journals</div>
                    <div class="sys-kpi-value"><?= number_format((int)$inactive_client_count) ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- WK-CE ROW 2: JOBS -->
    <div class="row mb-4 g-3">
        <div class="col-md-3 col-sm-6">
            <div class="sys-kpi-card kpi-cyan">
                <div class="sys-kpi-icon"><i class="fas fa-tasks"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">Total Jobs</div>
                    <div class="sys-kpi-value d-flex align-items-center gap-2"><?= (int)$total_jobs_count ?> <span style="font-size: 0.72rem; font-weight: 700; padding: 2px 8px; border-radius: 999px; background: #ccfbf1; color: #0f766e;">100%</span></div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="sys-kpi-card kpi-amber">
                <div class="sys-kpi-icon"><i class="fas fa-clock"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">Need to Assign</div>
                    <div class="sys-kpi-value d-flex align-items-center gap-2"><?= (int)$need_to_assign_count ?> <span style="font-size: 0.72rem; font-weight: 700; padding: 2px 8px; border-radius: 999px; background: #fef3c7; color: #b45309;"><?= $nta_per ?>%</span></div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="sys-kpi-card kpi-blue">
                <div class="sys-kpi-icon"><i class="fas fa-spinner"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">In Progress</div>
                    <div class="sys-kpi-value d-flex align-items-center gap-2"><?= (int)$in_progress_count ?> <span style="font-size: 0.72rem; font-weight: 700; padding: 2px 8px; border-radius: 999px; background: #dbeafe; color: #1d4ed8;"><?= $ip_per ?>%</span></div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="sys-kpi-card kpi-emerald">
                <div class="sys-kpi-icon"><i class="fas fa-check-circle"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">Completed</div>
                    <div class="sys-kpi-value d-flex align-items-center gap-2"><?= (int)$completed_count ?> <span style="font-size: 0.72rem; font-weight: 700; padding: 2px 8px; border-radius: 999px; background: #d1fae5; color: #047857;"><?= $c_per ?>%</span></div>
                </div>
            </div>
        </div>
    </div>
    <?php elseif (!empty($is_wk_ts_dashboard)): ?>
    <?php tapasi_render_wk_ts_kpi_cards($total_client_count, $active_client_count, $passive_client_count, $inactive_client_count, $total_jobs_count, $need_to_assign_count, $in_progress_count, $completed_count, $nta_per, $ip_per, $c_per); ?>
    <?php else: ?>
        <!-- ROW 1: CLIENTS -->
    <div class="row mb-3 g-3">
        <div class="col-md-3 col-sm-6">
            <div class="sys-kpi-card kpi-blue">
                <div class="sys-kpi-icon"><i class="fas fa-users"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">Total Clients</div>
                    <div class="sys-kpi-value"><?= $total_client_count ?></div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="sys-kpi-card kpi-cyan">
                <div class="sys-kpi-icon"><i class="fas fa-user-check"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">Active Clients</div>
                    <div class="sys-kpi-value"><?= number_format($active_client_count) ?></div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="sys-kpi-card kpi-amber">
                <div class="sys-kpi-icon"><i class="fas fa-user-clock"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">Passive Clients</div>
                    <div class="sys-kpi-value"><?= number_format($passive_client_count) ?></div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="sys-kpi-card kpi-rose">
                <div class="sys-kpi-icon"><i class="fas fa-user-slash"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">Inactive Clients</div>
                    <div class="sys-kpi-value"><?= number_format($inactive_client_count) ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- ROW 2: PRODUCTION METRICS -->
    <div class="row mb-3 g-3">
        <div class="col-md-3 col-sm-6">
            <div class="sys-kpi-card kpi-indigo">
                <div class="sys-kpi-icon"><i class="fas fa-file-word"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">CE Words</div>
                    <div class="sys-kpi-value"><?= number_format($total_ce_words) ?></div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="sys-kpi-card kpi-emerald">
                <div class="sys-kpi-icon"><i class="fas fa-file-alt"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">TS Pages</div>
                    <div class="sys-kpi-value"><?= $total_pag_pages ?></div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="sys-kpi-card kpi-rose">
                <div class="sys-kpi-icon"><i class="fas fa-exclamation-circle"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">AP Articles</div>
                    <div class="sys-kpi-value"><?= $total_ap_articles ?></div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="sys-kpi-card kpi-slate">
                <div class="sys-kpi-icon"><i class="fas fa-code"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">XML Articles</div>
                    <div class="sys-kpi-value"><?= $total_xml_articles ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- ROW 3: JOB STATUS & PERCENTAGES -->
    <div class="row mb-4 g-3">
        <div class="col-md-3 col-sm-6">
            <div class="sys-kpi-card kpi-amber">
                <div class="sys-kpi-icon"><i class="fas fa-clock"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">Need to Assign</div>
                    <div class="sys-kpi-value d-flex align-items-center gap-2"><?= $need_to_assign_count ?> <span style="font-size: 0.72rem; font-weight: 700; padding: 2px 8px; border-radius: 999px; background: #fef3c7; color: #b45309;"><?= $nta_per ?>%</span></div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="sys-kpi-card kpi-blue">
                <div class="sys-kpi-icon"><i class="fas fa-spinner"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">In Progress</div>
                    <div class="sys-kpi-value d-flex align-items-center gap-2"><?= $in_progress_count ?> <span style="font-size: 0.72rem; font-weight: 700; padding: 2px 8px; border-radius: 999px; background: #dbeafe; color: #1d4ed8;"><?= $ip_per ?>%</span></div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="sys-kpi-card kpi-emerald">
                <div class="sys-kpi-icon"><i class="fas fa-check-circle"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">Completed</div>
                    <div class="sys-kpi-value d-flex align-items-center gap-2"><?= $completed_count ?> <span style="font-size: 0.72rem; font-weight: 700; padding: 2px 8px; border-radius: 999px; background: #d1fae5; color: #047857;"><?= $c_per ?>%</span></div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="sys-kpi-card kpi-cyan">
                <div class="sys-kpi-icon"><i class="fas fa-tasks"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">Total Jobs</div>
                    <div class="sys-kpi-value d-flex align-items-center gap-2"><?= $total_jobs_count ?> <span style="font-size: 0.72rem; font-weight: 700; padding: 2px 8px; border-radius: 999px; background: #ccfbf1; color: #0f766e;">100%</span></div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Main Statistics Row (Side-by-Side) -->
    <div class="row mt-4">
        
        <!-- LEFT: Today's Overview -->
        <div class="col-md-6">
            <div class="card h-100">
                <div class="card-header bg-white py-3">
                    <h5 class="mb-0" style="font-weight: 700; color: #2c3e50 !important;"><i class="fas fa-calendar-check me-2" style="color: #2c3e50 !important;"></i>Today's Overview</h5>
                </div>
                <div class="card-body">
                    <div class="today-stats">
                        <div class="today-stat-item" style="border-left-color: #0d6efd;">
                            <div class="mini-stat-icon bg-primary"><i class="fas fa-file-import"></i></div>
                            <div class="today-stat-info">
                                <h4 style="color: #1e293b !important;"><?= number_format($today_input_count) ?></h4>
                                <p style="color: #64748b !important;">Input Articles</p>
                            </div>
                        </div>
                        <div class="today-stat-item" style="border-left-color: #198754;">
                            <div class="mini-stat-icon bg-success"><i class="fas fa-file-export"></i></div>
                            <div class="today-stat-info">
                                <h4 style="color: #1e293b !important;"><?= number_format($today_output_count) ?></h4>
                                <p style="color: #64748b !important;">Output Articles</p>
                            </div>
                        </div>
                        <div class="today-stat-item" style="border-left-color: #f59e0b;">
                            <div class="mini-stat-icon bg-warning text-white"><i class="fas fa-spinner fa-spin"></i></div>
                            <div class="today-stat-info">
                                <h4 style="color: #1e293b !important;"><?= number_format($current_ip_count) ?></h4>
                                <p style="color: #64748b !important;">In Progress Articles</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- RIGHT: Job In-Progress Distribution with Percentage -->
        <div class="col-md-6">
            <div class="card h-100">
                <div class="card-header bg-white py-3">
                    <h5 class="mb-0" style="font-weight: 700; color: #2c3e50 !important;"><i class="fas fa-chart-pie me-2" style="color: #2c3e50 !important;"></i>Job In-Progress Distribution</h5>
                </div>
                <div class="card-body<?= ($is_wk_ce_tl || !empty($is_wk_ts_dashboard)) ? ' d-flex flex-column' : '' ?>">
                    <?php if ($is_wk_ce_tl): ?>
                    <div class="table-responsive flex-grow-1 d-flex">
                        <table class="table table-hover table-bordered align-middle mb-0 text-center w-100" style="height: 100%;">
                            <thead class="table-light">
                                <tr>
                                    <th class="text-center" style="text-align: center !important;">Process</th>
                                    <th class="text-center" style="text-align: center !important;">In-Progress</th>
                                    <th class="text-center" style="text-align: center !important;">Completed</th>
                                    <th class="text-center" style="text-align: center !important;">Pending</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td class="text-start fw-semibold">Reference</td>
                                    <td>0</td>
                                    <td>0</td>
                                    <td>0</td>
                                </tr>
                                <tr>
                                    <td class="text-start fw-semibold">Tables</td>
                                    <td>0</td>
                                    <td>0</td>
                                    <td>0</td>
                                </tr>
                                <tr>
                                    <td class="text-start fw-semibold">CE</td>
                                    <td><?= (int)$ce_ip ?></td>
                                    <td>0</td>
                                    <td>0</td>
                                </tr>
                                <tr>
                                    <td class="text-start fw-semibold">LE</td>
                                    <td><?= (int)$le_ip ?></td>
                                    <td>0</td>
                                    <td>0</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <?php elseif (!empty($is_wk_ts_dashboard)): ?>
                    <?php tapasi_render_wk_ts_distribution_table($tsDash['stages'] ?? null); ?>
                    <?php else: ?>
                    <div class="progress-stats">
                        
                        <!-- CE Bar -->
                        <div class="progress-item mb-4">
                            <span class="progress-label d-flex justify-content-between mb-1">
                                <span class="small fw-bold">CE Jobs (In Progress)</span>
                                <strong><?= $ce_ip ?></strong>
                            </span>
                            <div class="progress" style="height: 22px; border-radius: 12px; background-color: #f0f0f0;">
                                <div class="progress-bar bg-primary progress-bar-striped progress-bar-animated" 
                                     style="width: <?= $ce_per ?>%; min-width: <?= $ce_per > 0 ? '34px' : '0' ?>; font-size: 11px; font-weight: 800; line-height: 22px;">
                                     <?= $ce_per ?>%
                                </div>
                            </div>
                        </div>
                        
                        <!-- LE Bar -->
                        <div class="progress-item mb-4">
                            <span class="progress-label d-flex justify-content-between mb-1">
                                <span class="small fw-bold">LE Jobs (In Progress)</span>
                                <strong><?= $le_ip ?></strong>
                            </span>
                            <div class="progress" style="height: 22px; border-radius: 12px; background-color: #f0f0f0;">
                                <div class="progress-bar bg-info progress-bar-striped progress-bar-animated" 
                                     style="width: <?= $le_per ?>%; min-width: <?= $le_per > 0 ? '34px' : '0' ?>; font-size: 11px; font-weight: 800; line-height: 22px;">
                                     <?= $le_per ?>%
                                </div>
                            </div>
                        </div>

                        <!-- PAG Bar -->
                        <div class="progress-item mb-4">
                            <span class="progress-label d-flex justify-content-between mb-1">
                                <span class="small fw-bold">TS Jobs (In Progress)</span>
                                <strong><?= $pag_ip ?></strong>
                            </span>
                            <div class="progress" style="height: 22px; border-radius: 12px; background-color: #f0f0f0;">
                                <div class="progress-bar bg-warning text-dark progress-bar-striped progress-bar-animated" 
                                     style="width: <?= $pag_per ?>%; min-width: <?= $pag_per > 0 ? '34px' : '0' ?>; font-size: 11px; font-weight: 800; line-height: 22px;">
                                     <?= $pag_per ?>%
                                </div>
                            </div>
                        </div>

                        <!-- QC Bar -->
                        <div class="progress-item">
                            <span class="progress-label d-flex justify-content-between mb-1">
                                <span class="small fw-bold">QC Jobs (In Progress)</span>
                                <strong><?= $qc_ip ?></strong>
                            </span>
                            <div class="progress" style="height: 22px; border-radius: 12px; background-color: #f0f0f0;">
                                <div class="progress-bar bg-danger progress-bar-striped progress-bar-animated" 
                                     style="width: <?= $qc_per ?>%; font-size: 11px; font-weight: 800; line-height: 22px;">
                                     <?= ($qc_per > 0) ? $qc_per.'%' : '' ?>
                                </div>
                            </div>
                        </div>

                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

    </div>
        
        <!-- <div class="col-md-6">
            <div class="card">
                <div class="card-header">
                    <h5><i class="fas fa-calendar-check me-2"></i>Today's Overview</h5>
                </div>
                <div class="card-body">
                    <div class="today-stats">
                        <div class="today-stat-item">
                            <i class="fas fa-plus-circle text-primary"></i>
                            <div class="today-stat-info">
                                <h4><?= number_format($today_jobs_count) ?></h4>
                                <p>Today's Job</p>
                            </div>
                        </div>
                        <div class="today-stat-item">
                            <i class="fas fa-building text-success"></i>
                            <div class="today-stat-info">
                                <h4><?= number_format($client_count) ?></h4>
                                <p>Active Clients</p>
                            </div>
                        </div>
                        <div class="today-stat-item">
                            <i class="fas fa-chart-line text-info"></i>
                            <div class="today-stat-info">
                                <h4><?= number_format($total_jobs_count) ?></h4>
                                <p>Total Jobs</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div> -->
         <!-- <div class="col-md-6">
            <div class="card">
                <div class="card-header">
                    <h5><i class="fas fa-chart-pie me-2"></i>Job Status Distribution</h5>
                </div>
                <div class="card-body">
                    <div class="progress-stats">
                        <div class="progress-item">
                            <span class="progress-label">Need to Assign</span>
                            <div class="progress">
                                <div class="progress-bar bg-warning" style="width: <?= $total_jobs_count > 0 ? ($need_to_assign_count / $total_jobs_count) * 100 : 0 ?>%">
                                    <?= $total_jobs_count > 0 ? round(($need_to_assign_count / $total_jobs_count) * 100, 1) : 0 ?>%
                                </div>
                            </div>
                        </div>
                        <div class="progress-item">
                            <span class="progress-label">In Progress</span>
                            <div class="progress">
                                <div class="progress-bar bg-info" style="width: <?= $total_jobs_count > 0 ? ($in_progress_count / $total_jobs_count) * 100 : 0 ?>%">
                                    <?= $total_jobs_count > 0 ? round(($in_progress_count / $total_jobs_count) * 100, 1) : 0 ?>%
                                </div>
                            </div>
                        </div>
                        <div class="progress-item">
                            <span class="progress-label">Completed</span>
                            <div class="progress">
                                <div class="progress-bar bg-success" style="width: <?= $total_jobs_count > 0 ? ($completed_count / $total_jobs_count) * 100 : 0 ?>%">
                                    <?= $total_jobs_count > 0 ? round(($completed_count / $total_jobs_count) * 100, 1) : 0 ?>%
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div> -->
        
    </div>

    <?php endif; ?>

</main>

<style>
/* .stats-cards {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 20px;
    margin-bottom: 30px;
}

.stat-card {
    background: white;
    border-radius: 12px;
    padding: 25px;
    box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
    border-left: 4px solid #007bff;
    display: flex;
    align-items: center;
    transition: transform 0.3s ease, box-shadow 0.3s ease;
}

.stat-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 8px 15px rgba(0, 0, 0, 0.2);
}

.stat-icon {
    width: 60px;
    height: 60px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-right: 20px;
    font-size: 24px;
    color: white;
}

.stat-icon.clients { background: linear-gradient(45deg, #667eea, #764ba2); }
.stat-icon.pending { background: linear-gradient(45deg, #f093fb, #f5576c); }
.stat-icon.progress { background: linear-gradient(45deg, #4facfe, #00f2fe); }
.stat-icon.completed { background: linear-gradient(45deg, #43e97b, #38f9d7); }
.stat-icon.today { background: linear-gradient(45deg, #fa709a, #fee140); }
.stat-icon.total { background: linear-gradient(45deg, #a8edea, #fed6e3); }

.stat-info h3 {
    font-size: 2rem;
    font-weight: bold;
    margin: 0;
    color: #2c3e50;
} */

/* Super Admin Enhanced Stat Cards */
.stat-card.sa-stat-card {
    --card-accent: #4361ee;
    --card-accent-end: #3f37c9;
    background: #ffffff;
    border-radius: 12px;
    padding: 18px 20px;
    height: 100%;
    border-left: 4px solid var(--card-accent);
    box-shadow: 0 2px 10px rgba(0, 0, 0, 0.06);
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    animation: tlCardFadeIn 0.5s ease-out;
}

.stat-card.sa-stat-card .stat-header {
    display: flex;
    align-items: center;
    margin-bottom: 12px;
}

.stat-card.sa-stat-card .stat-icon {
    width: 44px;
    height: 44px;
    border-radius: 10px;
    background: linear-gradient(135deg, var(--card-accent), var(--card-accent-end));
    color: #ffffff;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 18px;
    margin-right: 12px;
    flex-shrink: 0;
    box-shadow: 0 4px 10px rgba(0, 0, 0, 0.12);
    transition: transform 0.25s ease;
}

.stat-card.sa-stat-card:hover .stat-icon {
    transform: scale(1.1);
}

.stat-card.sa-stat-card .stat-header h6 {
    color: #6c757d !important;
    font-weight: 600 !important;
    margin: 0;
    font-size: 0.78rem !important;
    text-transform: uppercase;
    letter-spacing: 0.4px;
}

.stat-card.sa-stat-card .stat-body h2 {
    font-size: 1.85rem !important;
    font-weight: 700 !important;
    color: #212529 !important;
    margin: 0 0 6px 0;
    line-height: 1.15;
}

.stat-card.sa-stat-card .stat-trend {
    font-size: 0.8rem;
    line-height: 1.2;
}

@keyframes tlCardFadeIn {
    from { opacity: 0; transform: translateY(14px); }
    to { opacity: 1; transform: translateY(0); }
}

.progress-stats {
    display: flex;
    flex-direction: column;
    gap: 15px;
}

.progress-item {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.progress-label {
    font-weight: 600;
    color: #2c3e50;
    font-size: 0.9rem;
}

.progress {
    height: 25px;
    border-radius: 12px;
    overflow: hidden;
}

.progress-bar {
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 600;
    font-size: 0.8rem;
    color: white;
}

.today-stats {
    display: flex;
    flex-direction: column;
    gap: 14px;
}

.today-stat-item {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 16px 18px;
    background: #f8f9fa;
    border-radius: 10px;
    border-left: 4px solid #0d6efd;
    transition: transform 0.2s ease, background-color 0.25s ease, box-shadow 0.25s ease;
}

.today-stat-item:hover {
    background: #f1f4f8;
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.06);
}

.today-stat-item .mini-stat-icon {
    width: 46px;
    height: 46px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #ffffff;
    font-size: 18px;
    flex-shrink: 0;
    box-shadow: 0 3px 8px rgba(0, 0, 0, 0.12);
}

.today-stat-info h4 {
    margin: 0;
    font-size: 1.45rem;
    font-weight: 700;
    color: #212529;
}

.today-stat-info p {
    margin: 2px 0 0 0;
    color: #6c757d;
    font-size: 0.85rem;
    font-weight: 500;
}

.card {
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.06);
    transition: transform 0.25s ease, box-shadow 0.25s ease;
}

.card:hover {
    transform: translateY(-4px);
    box-shadow: 0 10px 24px rgba(0, 0, 0, 0.12);
}

.card-header {
    background: white;
    border-bottom: 1px solid #eef2f7;
    padding: 16px 22px;
    border-radius: 12px 12px 0 0 !important;
}

.card-header h5 {
    margin: 0;
    color: #2c3e50;
    font-weight: 600;
}

.card-body {
    padding: 22px;
}

.page-title-container {
    background: var(--ash, #6c757d);
    color: white;
    padding: 12px 20px;
    border-radius: 12px;
    margin-bottom: 14px;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
}

.page-title-container h1 {
    margin: 0;
    font-size: 1.25rem;
    font-weight: 600;
    display: flex;
    align-items: center;
    gap: 10px;
}

.page-description {
    color: #64748b;
    font-size: 0.95rem;
    font-weight: 500;
    margin-bottom: 20px;
}

@media (max-width: 768px) {
    .stat-card.sa-stat-card {
        padding: 16px;
    }

    .dashboard-header h1.dashboard-title {
        font-size: 1.25rem !important;
    }
}
</style>

<script>
    // Mobile menu toggle
    const menuToggle = document.createElement('div');
    menuToggle.className = 'menu-toggle';
    menuToggle.innerHTML = '<span></span><span></span><span></span>';
    
    const headerContainer = document.querySelector('.header-container');
    headerContainer.insertBefore(menuToggle, headerContainer.firstChild);
    
    const mainNav = document.querySelector('.main-nav');
    
    menuToggle.addEventListener('click', () => {
        menuToggle.classList.toggle('active');
        mainNav.classList.toggle('active');
    });
    
    // Close menu when clicking on a link (for mobile)
    const navLinks = document.querySelectorAll('.nav-menu a');
    navLinks.forEach(link => {
        link.addEventListener('click', () => {
            if (window.innerWidth <= 992) {
                menuToggle.classList.remove('active');
                mainNav.classList.remove('active');
            }
        });
    });
</script>

</body>
</html> 

 