<?php
require '../db.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$pageTitle = "Dashboard";
$currentPage = "dashboard";
include 'header.php';

// Get current user
$current_user = $_SESSION['username'] ?? '';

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
// $need_to_assign_count = 0;
// $in_progress_count = 0;
// $completed_count = 0;

// // Get all jobs and calculate status
// $jobs_sql = "
//     SELECT 
//         j.job_id, j.job_date,
//         jm.job_name AS process,
//         ce.status AS ce_status,
//         le.status AS le_status,
//         pag.status AS pag_status,
//         qc.status AS qc_status
//     FROM jobs j
//     JOIN job_master jm ON j.process_id = jm.job_id
//     LEFT JOIN ce ON ce.job_id = j.job_id
//     LEFT JOIN le ON le.job_id = j.job_id
//     LEFT JOIN pag ON pag.job_id = j.job_id
//     LEFT JOIN qc ON qc.job_id = j.job_id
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

// --- 1. CLIENT BREAKDOWN: Active vs Inactive ---
// --- 1. CLIENT BREAKDOWN ---
$total_client_count = 0; $active_client_count = 0; $inactive_client_count = 0;
$client_res = $mysqli->query("SELECT status, COUNT(*) as count FROM client_master GROUP BY status");
if ($client_res) {
    while($c = $client_res->fetch_assoc()){
        if($c['status'] == 'Active') $active_client_count = (int)$c['count'];
        if($c['status'] == 'Inactive') $inactive_client_count = (int)$c['count'];
    }
}
$total_client_count = $active_client_count + $inactive_client_count;

// --- 2. JOB METRICS & STATUS ---
$need_to_assign_count = 0; $in_progress_count = 0; $completed_count = 0;
$total_ce_words = 0; $total_pag_pages = 0; $total_ap_articles = 0; $total_xml_articles = 0;

$jobs_res = $mysqli->query("SELECT j.*, jm.job_name AS process, ce.status AS ce_status, le.status AS le_status, pag.status AS pag_status, qc.status AS qc_status 
                             FROM jobs j JOIN job_master jm ON j.process_id = jm.job_id 
                             LEFT JOIN ce ON ce.job_id = j.job_id LEFT JOIN le ON le.job_id = j.job_id 
                             LEFT JOIN pag ON pag.job_id = j.job_id LEFT JOIN qc ON qc.job_id = j.job_id");

if ($jobs_res) {
    while ($row = $jobs_res->fetch_assoc()) {
        $pname = strtoupper(str_replace(' ', '', $row['process'] ?? ''));
        $total_ce_words += (int)($row['word_count'] ?? 0);
        $total_pag_pages += (int)($row['page_count'] ?? 0);
        if (strpos($pname, 'XML') !== false) $total_xml_articles++;
        if (strpos($pname, 'AP') !== false) $total_ap_articles++;

        $processStageMap = ['CE'=>['CE','LE'],'PAG'=>['PAG','QC'],'CE+PAG'=>['CE','LE','PAG','QC'],'CE+PAG+XML'=>['CE','LE','PAG','QC','XML'],'CE+XML'=>['CE','LE','XML'],'PAG+XML'=>['PAG','QC','XML'],'XML'=>['XML']];
        $required = $processStageMap[$pname] ?? [];
        $all_done = true; $is_ip = false;
        foreach ($required as $stage) {
            $st = $row[strtolower($stage) . '_status'] ?? 'Need to Assign';
            if ($st !== 'Completed') $all_done = false;
            if ($st === 'In Progress') $is_ip = true;
        }
        if ($all_done) $completed_count++; elseif ($is_ip) $in_progress_count++; else $need_to_assign_count++;
    }
}

// --- 3. TOTAL & PERCENTAGES (Calculate ONLY after counting jobs) ---
$total_jobs_count = $need_to_assign_count + $in_progress_count + $completed_count;
$nta_per = $total_jobs_count > 0 ? round(($need_to_assign_count / $total_jobs_count) * 100) : 0;
$ip_per = $total_jobs_count > 0 ? round(($in_progress_count / $total_jobs_count) * 100) : 0;
$c_per = $total_jobs_count > 0 ? round(($completed_count / $total_jobs_count) * 100) : 0;

// --- 4. TODAY'S OVERVIEW LOGIC ---
$today = date('Y-m-d');
$today_jobs_count = 0;
$today_stmt = $mysqli->prepare("SELECT COUNT(*) as total FROM jobs WHERE DATE(job_date) = ?");
if ($today_stmt) {
    $today_stmt->bind_param("s", $today);
    $today_stmt->execute();
    $today_res = $today_stmt->get_result();
    $today_jobs_count = (int)($today_res->fetch_assoc()['total'] ?? 0);
    $today_stmt->close();
}

$current_user_name = $_SESSION['adminname'] ?? $_SESSION['ename'] ?? $_SESSION['username'] ?? 'Admin';
$ename = $current_user_name; // Set this for the welcome message

$total_jobs_count = $need_to_assign_count + $in_progress_count + $completed_count;

?>

<main class="main-content" style="padding: 18px 24px 32px; background: #f4f6f9;">
<?php require_once __DIR__ . '/../includes/celebration_wish_banner.php'; tapasi_render_celebration_wish_banner($mysqli); ?>
<?php require_once __DIR__ . '/../includes/team_message_banner.php'; tapasi_render_team_message_banner($mysqli); ?>
    
    <!-- Dashboard Header Banner -->
    <div class="adm-dash-banner">
        <div>
            <h1 class="adm-dash-title"><i class="fas fa-chart-line me-2"></i>Dashboard</h1>
            <p class="adm-dash-subtitle">Welcome back, <strong><?= htmlspecialchars((string)$ename) ?></strong>! Here's what's happening with your jobs today.</p>
        </div>
        <div class="adm-date-pill">
            <i class="fas fa-calendar-alt me-2"></i><?= date('M j, Y') ?>
        </div>
    </div>

    <!-- ROW 1: CLIENTS OVERVIEW -->
    <div class="adm-section-header">
        <span class="adm-section-title"><i class="fas fa-users text-primary me-2"></i>Clients Overview</span>
    </div>
    <div class="adm-kpi-grid-3 mb-4">
        <div class="adm-kpi-card" style="--accent: #4361ee; --icon-bg: #eef2ff;">
            <div class="adm-kpi-icon"><i class="fas fa-users"></i></div>
            <div class="adm-kpi-body">
                <div class="adm-kpi-label">Total Clients</div>
                <div class="adm-kpi-value"><?= number_format($total_client_count) ?></div>
            </div>
        </div>
        <div class="adm-kpi-card" style="--accent: #0ea5e9; --icon-bg: #e0f2fe;">
            <div class="adm-kpi-icon"><i class="fas fa-user-check"></i></div>
            <div class="adm-kpi-body">
                <div class="adm-kpi-label">Active Clients</div>
                <div class="adm-kpi-value"><?= number_format($active_client_count) ?></div>
            </div>
        </div>
        <div class="adm-kpi-card" style="--accent: #ef4444; --icon-bg: #fee2e2;">
            <div class="adm-kpi-icon"><i class="fas fa-user-slash"></i></div>
            <div class="adm-kpi-body">
                <div class="adm-kpi-label">Inactive Clients</div>
                <div class="adm-kpi-value"><?= number_format($inactive_client_count) ?></div>
            </div>
        </div>
    </div>

    <!-- ROW 2: PRODUCTION VOLUME -->
    <div class="adm-section-header">
        <span class="adm-section-title"><i class="fas fa-industry text-success me-2"></i>Production Volume</span>
    </div>
    <div class="adm-kpi-grid-4 mb-4">
        <div class="adm-kpi-card" style="--accent: #6366f1; --icon-bg: #eef2ff;">
            <div class="adm-kpi-icon"><i class="fas fa-file-word"></i></div>
            <div class="adm-kpi-body">
                <div class="adm-kpi-label">CE Words</div>
                <div class="adm-kpi-value"><?= number_format($total_ce_words) ?></div>
            </div>
        </div>
        <div class="adm-kpi-card" style="--accent: #06b6d4; --icon-bg: #cffafe;">
            <div class="adm-kpi-icon"><i class="fas fa-file-alt"></i></div>
            <div class="adm-kpi-body">
                <div class="adm-kpi-label">PAG Pages</div>
                <div class="adm-kpi-value"><?= number_format($total_pag_pages) ?></div>
            </div>
        </div>
        <div class="adm-kpi-card" style="--accent: #f43f5e; --icon-bg: #ffe4e6;">
            <div class="adm-kpi-icon"><i class="fas fa-exclamation-circle"></i></div>
            <div class="adm-kpi-body">
                <div class="adm-kpi-label">AP Articles</div>
                <div class="adm-kpi-value"><?= number_format($total_ap_articles) ?></div>
            </div>
        </div>
        <div class="adm-kpi-card" style="--accent: #475569; --icon-bg: #f1f5f9;">
            <div class="adm-kpi-icon"><i class="fas fa-code"></i></div>
            <div class="adm-kpi-body">
                <div class="adm-kpi-label">XML Articles</div>
                <div class="adm-kpi-value"><?= number_format($total_xml_articles) ?></div>
            </div>
        </div>
    </div>

    <!-- ROW 3: JOB STATUS -->
    <div class="adm-section-header">
        <span class="adm-section-title"><i class="fas fa-tasks text-warning me-2"></i>Job Status</span>
    </div>
    <div class="adm-kpi-grid-4 mb-4">
        <div class="adm-kpi-card" style="--accent: #f59e0b; --icon-bg: #fef3c7;">
            <div class="adm-kpi-icon"><i class="fas fa-clock"></i></div>
            <div class="adm-kpi-body">
                <div class="adm-kpi-label">Need to Assign</div>
                <div class="adm-kpi-value">
                    <?= number_format($need_to_assign_count) ?>
                    <span class="adm-pct-pill" style="background:#fef3c7; color:#b45309;"><?= $nta_per ?>%</span>
                </div>
            </div>
        </div>
        <div class="adm-kpi-card" style="--accent: #3b82f6; --icon-bg: #dbeafe;">
            <div class="adm-kpi-icon"><i class="fas fa-spinner"></i></div>
            <div class="adm-kpi-body">
                <div class="adm-kpi-label">In Progress</div>
                <div class="adm-kpi-value">
                    <?= number_format($in_progress_count) ?>
                    <span class="adm-pct-pill" style="background:#dbeafe; color:#1d4ed8;"><?= $ip_per ?>%</span>
                </div>
            </div>
        </div>
        <div class="adm-kpi-card" style="--accent: #10b981; --icon-bg: #d1fae5;">
            <div class="adm-kpi-icon"><i class="fas fa-check-circle"></i></div>
            <div class="adm-kpi-body">
                <div class="adm-kpi-label">Completed</div>
                <div class="adm-kpi-value">
                    <?= number_format($completed_count) ?>
                    <span class="adm-pct-pill" style="background:#d1fae5; color:#047857;"><?= $c_per ?>%</span>
                </div>
            </div>
        </div>
        <div class="adm-kpi-card" style="--accent: #0d9488; --icon-bg: #ccfbf1;">
            <div class="adm-kpi-icon"><i class="fas fa-layer-group"></i></div>
            <div class="adm-kpi-body">
                <div class="adm-kpi-label">Total Jobs</div>
                <div class="adm-kpi-value">
                    <?= number_format($total_jobs_count) ?>
                    <span class="adm-pct-pill" style="background:#ccfbf1; color:#0f766e;">100%</span>
                </div>
            </div>
        </div>
    </div>

    
    <!-- <div class="stats-cards">
        <div class="stat-card">
            <div class="stat-icon clients">
                <i class="fas fa-users"></i>
            </div>
            <div class="stat-info">
                <h3><?= number_format((float)($client_count ?? 0)) ?></h3>
                <p>Total Clients</p>
            </div>
        </div>
        
        <div class="stat-card">
            <div class="stat-icon pending">
                <i class="fas fa-clock"></i>
            </div>
            <div class="stat-info">
                <h3><?= number_format($need_to_assign_count) ?></h3>
                <p>Need to Assign</p>
            </div>
        </div>
        
        <div class="stat-card">
            <div class="stat-icon progress">
                <i class="fas fa-spinner"></i>
            </div>
            <div class="stat-info">
                <h3><?= number_format($in_progress_count) ?></h3>
                <p>In Progress</p>
            </div>
        </div>
        
        <div class="stat-card">
            <div class="stat-icon completed">
                <i class="fas fa-check-circle"></i>
            </div>
            <div class="stat-info">
                <h3><?= number_format($completed_count) ?></h3>
                <p>Completed</p>
            </div>
        </div>
        
        <div class="stat-card">
            <div class="stat-icon today">
                <i class="fas fa-calendar-day"></i>
            </div>
            <div class="stat-info">
                <h3><?= number_format($today_jobs_count) ?></h3>
                <p>Today's New Jobs</p>
            </div>
        </div>
        
        <div class="stat-card">
            <div class="stat-icon total">
                <i class="fas fa-tasks"></i>
            </div>
            <div class="stat-info">
                <h3><?= number_format($total_jobs_count) ?></h3>
                <p>Total Jobs</p>
            </div>
        </div>
    </div> -->

        <div class="row mt-4"> 
        <div class="col-md-6">
            <div class="card h-100">
                <div class="card-header bg-white py-3">
                    <h5 class="mb-0" style="font-weight: 700; color: #2c3e50 !important;"><i class="fas fa-calendar-check me-2" style="color: #2c3e50 !important;"></i>Today's Overview</h5>
                </div>
                <div class="card-body">
                    <div class="today-stats">
                        <div class="today-stat-item">
                            <i class="fas fa-plus-circle text-primary"></i>
                            <div class="today-stat-info">
                                <h4><?= number_format($today_jobs_count) ?></h4>
                                <p>New Jobs Today</p>
                            </div>
                        </div>
                        <div class="today-stat-item">
                            <i class="fas fa-building text-success"></i>
                            <div class="today-stat-info">
                                <!-- Changed $client_count to $active_client_count -->
                                <h4><?= number_format($active_client_count) ?></h4>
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
        </div>

        <!-- Quick Stats Section -->
    <!-- <div class="row mt-4"> -->
        <div class="col-md-6">
            <div class="card h-100">
                <div class="card-header bg-white py-3">
                    <h5 class="mb-0" style="font-weight: 700; color: #2c3e50 !important;"><i class="fas fa-chart-pie me-2" style="color: #2c3e50 !important;"></i>Job Status Distribution</h5>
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
        </div> 
            </div>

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
}

.stat-info p {
    margin: 5px 0 0 0;
    color: #7f8c8d;
    font-size: 0.9rem;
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
} */

.today-stats {
    display: flex;
    flex-direction: column;
    gap: 20px;
}

.today-stat-item {
    display: flex;
    align-items: center;
    gap: 15px;
    padding: 15px;
    background: #f8f9fa;
    border-radius: 10px;
    transition: background-color 0.3s ease;
}

.today-stat-item:hover {
    background: #e9ecef;
}

.today-stat-item i {
    font-size: 2rem;
}

.today-stat-info h4 {
    margin: 0;
    font-size: 1.5rem;
    font-weight: bold;
    color: #2c3e50;
}

.today-stat-info p {
    margin: 5px 0 0 0;
    color: #7f8c8d;
    font-size: 0.9rem;
}

/* Compact Grid Box Styling (matching TL login cards) */
.stat-card {
    background: white;
    border-radius: 8px;
    padding: 10px 15px;
    box-shadow: 0 2px 5px rgba(0, 0, 0, 0.05);
    border-left: 5px solid #007bff;
    display: flex;
    align-items: center;
    transition: transform 0.2s ease;
    height: 75px;
    margin-bottom: 5px;
}
.stat-icon {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    margin-right: 12px;
    font-size: 15px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    flex-shrink: 0;
}
.stat-info h3 {
    font-size: 1.25rem;
    margin: 0;
    font-weight: 700;
    color: #2c3e50;
}
.stat-info p {
    font-weight: 600;
    text-transform: uppercase;
    margin: 5px 0 0 0;
    color: #7f8c8d;
    font-size: 0.9rem;
}
.stat-info small {
    font-size: 0.8rem;
    font-weight: normal;
}

/* Grey Header Banner */
.page-title-container {
    background: var(--ash, #6c757d); color: white; padding: 10px 20px; border-radius: 12px; margin-bottom: 10px;
}
.page-title-container h1 { margin: 0; font-size: 2.2rem; font-weight: 700; }

.card {
    border: none;
    border-radius: 12px;
    box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
}

.card-header {
    background: white;
    border-bottom: 1px solid #e9ecef;
    padding: 20px;
    border-radius: 12px 12px 0 0 !important;
}

.card-header h5 {
    margin: 0;
    color: #2c3e50;
    font-weight: 600;
}

.card-body {
    padding: 25px;
}

.page-title-container {
    background: var(--ash, #6c757d);
    color: white;
    padding: 10px;
    border-radius: 12px;
    margin-bottom: 10px;
}

.page-title-container h1 {
    margin: 0;
    font-size: 2.5rem;
    font-weight: 700;
}

.page-description {
    color: #7f8c8d;
    font-size: 1.1rem;
    margin-bottom: 30px;
}

/* Scoped Senior UI Dashboard Styles */
.adm-dash-banner {
    background: linear-gradient(135deg, #6c757d 0%, #525960 100%);
    color: #ffffff;
    padding: 18px 24px;
    border-radius: 14px;
    margin-bottom: 22px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 14px;
    box-shadow: 0 4px 14px rgba(0, 0, 0, 0.08);
}
.adm-dash-title {
    margin: 0 0 4px 0;
    font-size: 1.45rem;
    font-weight: 700;
    color: #ffffff !important;
    display: flex;
    align-items: center;
}
.adm-dash-title i {
    color: #ffffff !important;
}
.adm-dash-subtitle {
    margin: 0;
    font-size: 0.9rem;
    color: rgba(255, 255, 255, 0.88) !important;
}
.adm-date-pill {
    background: #ffffff;
    color: #212529;
    padding: 7px 16px;
    border-radius: 999px;
    font-size: 0.85rem;
    font-weight: 600;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
    white-space: nowrap;
}
.adm-section-header {
    margin-bottom: 10px;
}
.adm-section-title {
    font-size: 0.76rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    color: #475569;
    display: inline-flex;
    align-items: center;
}
.adm-kpi-grid-3 {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 16px;
}
.adm-kpi-grid-4 {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 16px;
}
.adm-kpi-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-left: 4px solid var(--accent, #4361ee);
    border-radius: 12px;
    padding: 15px 18px;
    display: flex;
    align-items: center;
    gap: 14px;
    box-shadow: 0 2px 6px rgba(15, 23, 42, 0.04);
    transition: transform 0.18s ease, box-shadow 0.18s ease;
    min-width: 0;
}
.adm-kpi-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 18px rgba(15, 23, 42, 0.08);
}
.adm-kpi-icon {
    width: 44px;
    height: 44px;
    border-radius: 10px;
    background: var(--icon-bg, #eef2ff);
    color: var(--accent, #4361ee);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.1rem;
    flex-shrink: 0;
}
.adm-kpi-body {
    min-width: 0;
    flex: 1;
}
.adm-kpi-label {
    font-size: 0.73rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: #64748b;
    margin-bottom: 3px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.adm-kpi-value {
    font-size: 1.4rem;
    font-weight: 700;
    color: #1e293b;
    line-height: 1.15;
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
}
.adm-pct-pill {
    font-size: 0.72rem;
    font-weight: 700;
    padding: 2px 8px;
    border-radius: 999px;
}
@media (max-width: 992px) {
    .adm-kpi-grid-4 {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    .adm-kpi-grid-3 {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
@media (max-width: 576px) {
    .adm-kpi-grid-4,
    .adm-kpi-grid-3 {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 768px) {
    .stats-cards {
        grid-template-columns: 1fr;
    }
    
    .stat-card {
        padding: 20px;
    }
    
    .page-title-container h1 {
        font-size: 2rem;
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