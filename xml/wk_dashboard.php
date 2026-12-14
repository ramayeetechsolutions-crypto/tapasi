<?php
require 'db.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$pageTitle = "WK Dashboard";
$currentPage = "wk_dashboard.php";
include 'header.php';

// Get current user
$current_user = $_SESSION['username'] ?? '';
$current_user_name = '';
if ($current_user !== '') {
    $stmt = $mysqli->prepare("SELECT employee_name FROM employee_master WHERE employee_username = ?");
    if ($stmt) {
        $stmt->bind_param("s", $current_user);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($row = $result->fetch_assoc()) {
            $current_user_name = $row['employee_name'];
        }
        $stmt->close();
    }
}
$ename = !empty($_SESSION["ename"]) ? $_SESSION["ename"] : $current_user_name;

// =========================================================================
// 1. JOURNAL OVERVIEW (Total, Active, Passive, Inactive Journals)
// =========================================================================
$total_journal_count = 0;
$active_journal_count = 0;
$passive_journal_count = 0;
$inactive_journal_count = 0;

$chk_jm = $mysqli->query("SHOW TABLES LIKE 'journal_master'");
if ($chk_jm && $chk_jm->num_rows > 0) {
    $j_status_res = $mysqli->query("SELECT status, COUNT(*) as cnt FROM journal_master GROUP BY status");
    if ($j_status_res) {
        while ($js = $j_status_res->fetch_assoc()) {
            $st_val = strtolower(trim((string)$js['status']));
            if ($st_val === 'active') {
                $active_journal_count += (int)$js['cnt'];
            } elseif ($st_val === 'passive') {
                $passive_journal_count += (int)$js['cnt'];
            } elseif ($st_val === 'inactive') {
                $inactive_journal_count += (int)$js['cnt'];
            }
        }
    }
    $total_journal_count = $active_journal_count + $passive_journal_count + $inactive_journal_count;
}

// =========================================================================
// 2. WK JATS PAGE STATS & JOB OVERVIEW
// =========================================================================
$current_month_year = $_GET['month'] ?? date('Y-m');
$today = $_GET['date'] ?? date('Y-m-d');

$ssr_jats_pages  = 0;
$pmc_jats_pages  = 0;
$doaj_jats_pages = 0;
$aop_jats_pages  = 0;
$ocr_jats_pages  = 0;

$total_jobs_month     = 0;
$need_to_assign_count = 0;
$in_progress_count    = 0;
$completed_count      = 0;

// Today's Overview
$today_received_pages = 0;
$today_uploaded_pages = 0;
$in_process_pages     = 0;

// Job In-Progress Distribution (Table & Image Tracking)
$today_jobs_assigned_tables = 0;
$today_table_completed      = 0;
$today_table_inprogress     = 0;
$today_table_pending        = 0;

$today_jobs_assigned_images = 0;
$today_image_completed      = 0;
$today_image_inprogress     = 0;
$today_image_pending        = 0;

// If WK jobs table exists in future/current DB, load metrics safely
$chk_wk = $mysqli->query("SHOW TABLES LIKE 'wk_jobs'");
if ($chk_wk && $chk_wk->num_rows > 0) {
    $wk_q = $mysqli->query("SELECT * FROM wk_jobs ORDER BY id DESC");
    if ($wk_q) {
        while ($j = $wk_q->fetch_assoc()) {
            $rec_date = !empty($j['rec_date']) && $j['rec_date'] !== '0000-00-00'
                ? substr($j['rec_date'], 0, 10)
                : substr($j['created_at'] ?? '', 0, 10);
            $job_month = substr($rec_date, 0, 7);

            $j_ssr  = (int)($j['ssr_jats'] ?? 0);
            $j_pmc  = (int)($j['pmc_jats'] ?? 0);
            $j_doaj = (int)($j['doaj_jats'] ?? 0);
            $j_aop  = (int)($j['aop_jats'] ?? 0);
            $j_ocr  = (int)($j['ocr_jats'] ?? 0);
            $job_total_pages = $j_ssr + $j_pmc + $j_doaj + $j_aop + $j_ocr;
            if ($job_total_pages === 0) {
                $job_total_pages = (int)($j['pages'] ?? $j['articles'] ?? 0);
            }

            if ($job_month === $current_month_year) {
                $total_jobs_month++;
                $ssr_jats_pages  += $j_ssr;
                $pmc_jats_pages  += $j_pmc;
                $doaj_jats_pages += $j_doaj;
                $aop_jats_pages  += $j_aop;
                $ocr_jats_pages  += $j_ocr;

                $st  = strtolower(trim((string)($j['status'] ?? '')));
                $jst = strtolower(trim((string)($j['job_status'] ?? '')));
                if ($st === 'completed' || $jst === 'despatched') {
                    $completed_count++;
                } elseif ($st === 'inprocess' || $st === 'in progress' || $jst === 'inprocess' || $jst === 'in progress') {
                    $in_progress_count++;
                } else {
                    $need_to_assign_count++;
                }
            }

            if ($rec_date === $today) {
                $today_received_pages += $job_total_pages;
                $st_today  = strtolower(trim((string)($j['status'] ?? '')));
                $jst_today = strtolower(trim((string)($j['job_status'] ?? '')));
                if ($st_today === 'inprocess' || $jst_today === 'inprocess') {
                    $in_process_pages += $job_total_pages;
                }
            }

            $disp_date = !empty($j['despatched_date']) && $j['despatched_date'] !== '0000-00-00' ? substr($j['despatched_date'], 0, 10) : '';
            if ($disp_date === $today && (strtolower($j['job_status'] ?? '') === 'despatched' || strtolower($j['status'] ?? '') === 'completed')) {
                $today_uploaded_pages += $job_total_pages;
            }
        }
    }
}
?>

<main class="main-content">

    <div class="page-title-container">
        <h1><i class="fas fa-chart-line me-2"></i>WK Dashboard</h1>
    </div>
    <p class="page-description">Welcome back! <?php echo htmlspecialchars($current_user_name ?: $ename); ?></p>

    <!-- ROW 1: JOURNAL OVERVIEW -->
    <div class="row mb-3 g-2">
        <div class="col-md-3">
            <div class="stat-card compact-card" style="border-left-color: #3b82f6;">
                <div class="stat-icon" style="background:#3b82f6"><i class="fas fa-book"></i></div>
                <div class="stat-info"><h3><?= number_format($total_journal_count) ?></h3><p>Total Journals</p></div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card compact-card" style="border-left-color: #10b981;">
                <div class="stat-icon" style="background:#10b981"><i class="fas fa-check-double"></i></div>
                <div class="stat-info"><h3><?= number_format($active_journal_count) ?></h3><p>Active Journals</p></div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card compact-card" style="border-left-color: #f59e0b;">
                <div class="stat-icon" style="background:#f59e0b"><i class="fas fa-pause-circle"></i></div>
                <div class="stat-info"><h3><?= number_format($passive_journal_count) ?></h3><p>Passive Journals</p></div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card compact-card" style="border-left-color: #ef4444;">
                <div class="stat-icon" style="background:#ef4444"><i class="fas fa-ban"></i></div>
                <div class="stat-info"><h3><?= number_format($inactive_journal_count) ?></h3><p>Inactive Journals</p></div>
            </div>
        </div>
    </div>

    <!-- ROW 2: WK JATS PROCESS STATISTICS (5 CARDS) -->
    <div class="row row-cols-1 row-cols-md-5 mb-3 g-2">
        <div class="col">
            <div class="stat-card compact-card" style="border-left-color: #8b5cf6;">
                <div class="stat-icon" style="background:#8b5cf6"><i class="fas fa-code"></i></div>
                <div class="stat-info"><h3><?= number_format($ssr_jats_pages) ?></h3><p>SSR JATS</p></div>
            </div>
        </div>
        <div class="col">
            <div class="stat-card compact-card" style="border-left-color: #ec4899;">
                <div class="stat-icon" style="background:#ec4899"><i class="fas fa-book-open"></i></div>
                <div class="stat-info"><h3><?= number_format($doaj_jats_pages) ?></h3><p>DOAJ JATS</p></div>
            </div>
        </div>
        <div class="col">
            <div class="stat-card compact-card" style="border-left-color: #14b8a6;">
                <div class="stat-icon" style="background:#14b8a6"><i class="fas fa-file-invoice"></i></div>
                <div class="stat-info"><h3><?= number_format($ocr_jats_pages) ?></h3><p>OCR JATS</p></div>
            </div>
        </div>
        <div class="col">
            <div class="stat-card compact-card" style="border-left-color: #f97316;">
                <div class="stat-icon" style="background:#f97316"><i class="fas fa-file-alt"></i></div>
                <div class="stat-info"><h3><?= number_format($aop_jats_pages) ?></h3><p>AOP JATS</p></div>
            </div>
        </div>
        <div class="col">
            <div class="stat-card compact-card" style="border-left-color: #6366f1;">
                <div class="stat-icon" style="background:#6366f1"><i class="fas fa-file-code"></i></div>
                <div class="stat-info"><h3><?= number_format($pmc_jats_pages) ?></h3><p>PMC JATS</p></div>
            </div>
        </div>
    </div>

    <!-- ROW 3: JOB OVERVIEW -->
    <div class="row mb-4 g-2">
        <div class="col-md-3">
            <div class="stat-card compact-card" style="border-left-color: #06b6d4;">
                <div class="stat-icon" style="background:#06b6d4"><i class="fas fa-tasks"></i></div>
                <div class="stat-info"><h3><?= number_format($total_jobs_month) ?></h3><p>Total Jobs</p></div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card compact-card" style="border-left-color: #eab308;">
                <div class="stat-icon" style="background:#eab308"><i class="fas fa-clock"></i></div>
                <div class="stat-info"><h3><?= number_format($need_to_assign_count) ?></h3><p>Need to Assign</p></div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card compact-card" style="border-left-color: #0284c7;">
                <div class="stat-icon" style="background:#0284c7"><i class="fas fa-spinner"></i></div>
                <div class="stat-info"><h3><?= number_format($in_progress_count) ?></h3><p>In Progress</p></div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card compact-card" style="border-left-color: #16a34a;">
                <div class="stat-icon" style="background:#16a34a"><i class="fas fa-check-circle"></i></div>
                <div class="stat-info"><h3><?= number_format($completed_count) ?></h3><p>Completed</p></div>
            </div>
        </div>
    </div>

    <!-- ROW 4: TODAY'S OVERVIEW & JOB IN-PROGRESS DISTRIBUTION (Same as UQ) -->
    <div class="row mt-3">

        <!-- LEFT: Today's Overview -->
        <div class="col-md-6 mb-3">
            <div class="card h-100 shadow-sm border-0 dashboard-card">
                <div class="card-header bg-white border-bottom py-3">
                    <h5 style="color: #000000; margin: 0; font-weight: 600;">
                        <i class="fas fa-calendar-check text-primary me-2"></i>Today's Overview
                    </h5>
                </div>
                <div class="card-body p-3">
                    <div class="today-stats d-flex flex-column gap-3">

                        <!-- Today Received -->
                        <div class="today-stat-item d-flex align-items-center p-3 rounded-3">
                            <div class="today-stat-icon-box text-primary me-3">
                                <i class="fas fa-file-import"></i>
                            </div>
                            <div class="today-stat-info">
                                <h4 class="fw-bold mb-0 text-dark"><?= number_format($today_received_pages) ?></h4>
                                <p class="mb-0 text-muted" style="font-size: 0.85rem;">Today's Received Pages</p>
                            </div>
                        </div>

                        <!-- Today Uploaded -->
                        <div class="today-stat-item d-flex align-items-center p-3 rounded-3">
                            <div class="today-stat-icon-box text-success me-3">
                                <i class="fas fa-file-export"></i>
                            </div>
                            <div class="today-stat-info">
                                <h4 class="fw-bold mb-0 text-dark"><?= number_format($today_uploaded_pages) ?></h4>
                                <p class="mb-0 text-muted" style="font-size: 0.85rem;">Today's Uploaded Pages</p>
                            </div>
                        </div>

                        <!-- In-Process Pages -->
                        <div class="today-stat-item d-flex align-items-center p-3 rounded-3">
                            <div class="today-stat-icon-box text-warning me-3">
                                <i class="fas fa-spinner fa-spin"></i>
                            </div>
                            <div class="today-stat-info">
                                <h4 class="fw-bold mb-0 text-dark"><?= number_format($in_process_pages) ?></h4>
                                <p class="mb-0 text-muted" style="font-size: 0.85rem;">In-Process Pages</p>
                            </div>
                        </div>

                    </div>
                </div>
            </div>
        </div>

        <!-- RIGHT: Job In-Progress Distribution -->
        <div class="col-md-6 mb-3">
            <div class="card h-100 shadow-sm border-0 dashboard-card">
                <div class="card-header bg-white border-bottom py-3">
                    <h5 style="color: #2c3e50; margin: 0; font-weight: 700; font-size: 1.05rem;">
                        <i class="fas fa-list-alt text-primary me-2"></i>Job In-Progress Distribution
                    </h5>
                </div>
                <div class="card-body p-3">

                    <!-- TABLE JOBS TRACKING -->
                    <div class="tracking-section mb-3">
                        <div class="tracking-title text-uppercase mb-2" style="font-size: 0.78rem; font-weight: 700; color: #636e72; letter-spacing: 0.5px;">
                            TABLE JOBS TRACKING
                        </div>
                        <div class="d-flex flex-column gap-2">
                            <div class="d-flex justify-content-between align-items-center px-3 py-2 rounded bg-light border-start border-4 border-info tracking-row">
                                <span class="fw-bold" style="font-size: 0.92rem; color: #2d3436;">Number of Jobs Assigned to Tables</span>
                                <span class="badge bg-info rounded-pill px-3 py-1 fw-bold" style="font-size: 0.85rem;"><?= $today_jobs_assigned_tables ?></span>
                            </div>
                            <div class="d-flex justify-content-between align-items-center px-3 py-2 rounded bg-light border-start border-4 border-success tracking-row">
                                <span class="fw-bold" style="font-size: 0.92rem; color: #2d3436;">Completed</span>
                                <span class="badge bg-success rounded-pill px-3 py-1 fw-bold" style="font-size: 0.85rem;"><?= $today_table_completed ?></span>
                            </div>
                            <div class="d-flex justify-content-between align-items-center px-3 py-2 rounded bg-light border-start border-4 border-primary tracking-row">
                                <span class="fw-bold" style="font-size: 0.92rem; color: #2d3436;">In-Process</span>
                                <span class="badge bg-primary rounded-pill px-3 py-1 fw-bold" style="font-size: 0.85rem;"><?= $today_table_inprogress ?></span>
                            </div>
                            <div class="d-flex justify-content-between align-items-center px-3 py-2 rounded bg-light border-start border-4 border-warning tracking-row">
                                <span class="fw-bold" style="font-size: 0.92rem; color: #2d3436;">Pending</span>
                                <span class="badge bg-warning text-dark rounded-pill px-3 py-1 fw-bold" style="background-color: #f1c40f !important; color: #2d3436 !important; font-size: 0.85rem;"><?= $today_table_pending ?></span>
                            </div>
                        </div>
                    </div>

                    <hr style="margin: 16px 0; border: 0; border-top: 1px solid #dfe6e9;">

                    <!-- IMAGE JOBS TRACKING -->
                    <div class="tracking-section">
                        <div class="tracking-title text-uppercase mb-2" style="font-size: 0.78rem; font-weight: 700; color: #636e72; letter-spacing: 0.5px;">
                            IMAGE JOBS TRACKING
                        </div>
                        <div class="d-flex flex-column gap-2">
                            <div class="d-flex justify-content-between align-items-center px-3 py-2 rounded bg-light border-start border-4 border-danger tracking-row">
                                <span class="fw-bold" style="font-size: 0.92rem; color: #2d3436;">Number of Jobs Assigned to Images</span>
                                <span class="badge bg-danger rounded-pill px-3 py-1 fw-bold" style="font-size: 0.85rem;"><?= $today_jobs_assigned_images ?></span>
                            </div>
                            <div class="d-flex justify-content-between align-items-center px-3 py-2 rounded bg-light border-start border-4 border-success tracking-row">
                                <span class="fw-bold" style="font-size: 0.92rem; color: #2d3436;">Completed</span>
                                <span class="badge bg-success rounded-pill px-3 py-1 fw-bold" style="font-size: 0.85rem;"><?= $today_image_completed ?></span>
                            </div>
                            <div class="d-flex justify-content-between align-items-center px-3 py-2 rounded bg-light border-start border-4 border-primary tracking-row">
                                <span class="fw-bold" style="font-size: 0.92rem; color: #2d3436;">In-Process</span>
                                <span class="badge bg-primary rounded-pill px-3 py-1 fw-bold" style="font-size: 0.85rem;"><?= $today_image_inprogress ?></span>
                            </div>
                            <div class="d-flex justify-content-between align-items-center px-3 py-2 rounded bg-light border-start border-4 border-warning tracking-row">
                                <span class="fw-bold" style="font-size: 0.92rem; color: #2d3436;">Pending</span>
                                <span class="badge bg-warning text-dark rounded-pill px-3 py-1 fw-bold" style="background-color: #f1c40f !important; color: #2d3436 !important; font-size: 0.85rem;"><?= $today_image_pending ?></span>
                            </div>
                        </div>
                    </div>

                </div>
            </div>
        </div>

    </div>

</main>

<style>
@keyframes fadeInUp {
    from { opacity: 0; transform: translateY(10px); }
    to { opacity: 1; transform: translateY(0); }
}
.main-content {
    animation: fadeInUp 0.4s ease-out;
}
@keyframes xmlCardBounce {
    0% { transform: translateY(0); }
    30% { transform: translateY(-8px); }
    55% { transform: translateY(-2px); }
    80% { transform: translateY(-5px); }
    100% { transform: translateY(-4px); }
}
.stat-card {
    background: white; border-radius: 8px; padding: 10px 15px;
    box-shadow: 0 2px 5px rgba(0, 0, 0, 0.05); border-left: 5px solid #007bff;
    display: flex; align-items: center; height: 75px; margin-bottom: 5px;
    position: relative;
    will-change: transform, box-shadow;
    transition: transform 0.25s ease-out, box-shadow 0.25s ease-out;
    cursor: pointer;
}
.stat-card::after {
    content: "";
    position: absolute;
    top: 0; left: 0; right: 0; bottom: -10px;
    pointer-events: none;
    z-index: -1;
}
.stat-card:hover {
    animation: xmlCardBounce 0.45s ease-in-out forwards !important;
    box-shadow: 0 10px 24px rgba(0, 0, 0, 0.16) !important;
    z-index: 2 !important;
}
.stat-card:hover::after {
    pointer-events: auto;
}
.stat-icon {
    width: 40px; height: 40px; border-radius: 50%; margin-right: 12px;
    font-size: 15px; display: flex; align-items: center; justify-content: center; color: white;
    transition: transform 0.28s cubic-bezier(0.22, 1, 0.36, 1), box-shadow 0.28s ease !important;
}
.stat-card:hover .stat-icon {
    transform: scale(1.14) !important;
    box-shadow: 0 6px 14px rgba(0, 0, 0, 0.16) !important;
}
.stat-info h3 { font-size: 1.25rem; margin: 0; font-weight: 700; color: #2d3436; line-height: 1.1; }
.stat-info p { font-size: 0.7rem; font-weight: 700; text-transform: uppercase; color: #636e72; margin: 2px 0 0 0; }
.stat-info small { font-size: 0.8rem; }
.page-title-container {
    background: var(--ash, #6c757d); color: white; padding: 12px 20px; border-radius: 12px; margin-bottom: 10px;
}
.page-title-container h1 { margin: 0; font-size: 2.2rem; font-weight: 700; }
.page-description { color: #7f8c8d; font-size: 1rem; margin-bottom: 15px; }
.dashboard-card { transition: all 0.25s ease; }
.dashboard-card:hover { box-shadow: 0 8px 20px rgba(0, 0, 0, 0.07) !important; }
.today-stat-item {
    background: #f8f9fa;
    border-radius: 10px;
    transition: all 0.25s ease;
}
.today-stat-item:hover {
    background: #eef2f7;
    transform: translateX(4px);
}
.today-stat-icon-box {
    font-size: 1.85rem;
    width: 42px;
    text-align: center;
    display: flex;
    align-items: center;
    justify-content: center;
}
.tracking-row { transition: all 0.25s ease; }
.tracking-row:hover {
    transform: translateX(4px);
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
}
</style>

<script>
    const menuToggle = document.createElement('div');
    menuToggle.className = 'menu-toggle';
    menuToggle.innerHTML = '<span></span><span></span><span></span>';

    const headerContainer = document.querySelector('.header-container');
    if (headerContainer) {
        headerContainer.insertBefore(menuToggle, headerContainer.firstChild);
    }

    const mainNav = document.querySelector('.main-nav');
    menuToggle.addEventListener('click', () => {
        menuToggle.classList.toggle('active');
        if (mainNav) mainNav.classList.toggle('active');
    });

    const navLinks = document.querySelectorAll('.nav-menu a');
    navLinks.forEach(link => {
        link.addEventListener('click', () => {
            if (window.innerWidth <= 992) {
                menuToggle.classList.remove('active');
                if (mainNav) mainNav.classList.remove('active');
            }
        });
    });
</script>

</body>
</html>
