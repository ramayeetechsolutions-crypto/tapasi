<?php
/**
 * Shared WK-CE Layout, Sub-Navbar, Styles & Employee Helper
 * Used by both Team_Lead/wk_ce*.php and wk_ce_executives/wk_ce*.php
 */
if (!function_exists('wk_h')) {
    function wk_h($s) {
        return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    }
}

$wk_ce_page = basename($_SERVER['PHP_SELF'] ?? 'wk_ce.php');
$wk_ce_is_tl = $wk_ce_is_tl ?? false;

// Load all active employees from employee_master
$wk_employees = [];
$wk_emp_map = [];
if (isset($mysqli) && $mysqli instanceof mysqli) {
    $emp_res = @$mysqli->query("SELECT employee_username, employee_name FROM employee_master WHERE status = 'Active' ORDER BY employee_name ASC");
    if ($emp_res) {
        while ($er = $emp_res->fetch_assoc()) {
            $u = trim((string)($er['employee_username'] ?? ''));
            $n = trim((string)($er['employee_name'] ?? ''));
            if ($u !== '') {
                $wk_employees[] = ['username' => $u, 'name' => $n ?: $u];
                $wk_emp_map[$u] = $n ?: $u;
            }
        }
    }
}

$ce_jobs_pages = [
    'wk_ce_summary.php',
    'wk_ce_process.php',
    'wk_ce_status.php',
    'wk_ce_queries.php',
    'wk_ce_upload.php',
    'wk_ce_notifications.php',
];
$is_ce_jobs_active = in_array($wk_ce_page, $ce_jobs_pages, true);
$is_reports_active = ($wk_ce_page === 'wk_client_report.php');
?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css"/>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"/>
<style>
.wk-ce-subnav {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 6px 14px;
    margin-bottom: 14px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 8px;
    box-shadow: 0 2px 6px rgba(15, 23, 42, 0.04);
}
.wk-ce-brand {
    font-weight: 700;
    font-size: 0.95rem;
    color: #334155;
    display: flex;
    align-items: center;
    gap: 8px;
}
.wk-ce-nav-links {
    display: flex;
    align-items: center;
    gap: 6px;
    flex-wrap: wrap;
}
.wk-ce-nav-btn {
    font-size: 0.82rem;
    font-weight: 600;
    padding: 6px 12px;
    border-radius: 7px;
    color: #475569;
    text-decoration: none;
    border: 1px solid transparent;
    transition: all 0.15s ease;
    background: transparent;
}
.wk-ce-nav-btn:hover {
    background: #f1f5f9;
    color: #0f172a;
}
.wk-ce-nav-btn.active {
    background: #475569;
    color: #ffffff !important;
}
.wk-ce-header-bar {
    background: #6c757d;
    color: #ffffff;
    padding: 12px 18px;
    border-radius: 10px;
    margin-bottom: 16px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 10px;
}
.wk-ce-header-bar h4 {
    margin: 0;
    font-size: 1.15rem;
    font-weight: 700;
    color: #ffffff;
}
.wk-kpi-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 14px 16px;
    box-shadow: 0 2px 6px rgba(15, 23, 42, 0.04);
    display: flex;
    align-items: center;
    gap: 12px;
    height: 100%;
}
.wk-kpi-icon {
    width: 42px;
    height: 42px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.1rem;
    flex-shrink: 0;
}
.wk-kpi-label {
    font-size: 0.75rem;
    font-weight: 600;
    color: #64748b;
    text-transform: uppercase;
    letter-spacing: 0.03em;
}
.wk-kpi-val {
    font-size: 1.45rem;
    font-weight: 700;
    color: #0f172a;
    line-height: 1.2;
}
.wk-table-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);
    overflow: hidden;
}
.wk-table thead th {
    background: #475569 !important;
    color: #ffffff !important;
    font-size: 0.74rem;
    font-weight: 600;
    text-transform: uppercase;
    white-space: nowrap;
    vertical-align: middle;
    text-align: center;
    padding: 8px 6px;
}
.wk-table tbody td {
    font-size: 0.78rem;
    vertical-align: middle;
    text-align: center;
    padding: 6px;
}
.wk-st-inprocess { background-color: #fd7e14 !important; color: #ffffff !important; font-weight: 600; }
.wk-st-completed { background-color: #198754 !important; color: #ffffff !important; font-weight: 600; }
.wk-st-pending   { background-color: #ffc107 !important; color: #212529 !important; font-weight: 600; }
.wk-st-need      { background-color: #0d6efd !important; color: #ffffff !important; font-weight: 600; }
</style>

<div class="container-fluid pt-2 pb-4">
    <?php if (!$wk_ce_is_tl): ?>
    <div class="wk-ce-subnav">
        <div class="wk-ce-brand">
            <span class="badge bg-dark">WK-CE</span>
            <span>Wolters Kluwer — Copyediting</span>
            <span class="badge <?= $wk_ce_is_tl ? 'bg-primary' : 'bg-secondary' ?>"><?= $wk_ce_is_tl ? 'Team Lead' : 'Executive' ?></span>
        </div>
        <div class="wk-ce-nav-links">
            <a href="wk_ce.php" class="wk-ce-nav-btn <?= $wk_ce_page === 'wk_ce.php' ? 'active' : '' ?>">
                <i class="fas fa-tachometer-alt me-1"></i> Dashboard
            </a>

            <div class="dropdown">
                <button class="wk-ce-nav-btn dropdown-toggle <?= $is_ce_jobs_active ? 'active' : '' ?>" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                    <i class="fas fa-briefcase me-1"></i> CE Jobs
                </button>
                <ul class="dropdown-menu shadow-sm">
                    <li><a class="dropdown-item <?= $wk_ce_page === 'wk_ce_summary.php' ? 'active' : '' ?>" href="wk_ce_summary.php"><i class="fas fa-chart-pie me-2"></i>CE Summary</a></li>
                    <li><a class="dropdown-item <?= $wk_ce_page === 'wk_ce_process.php' ? 'active' : '' ?>" href="wk_ce_process.php"><i class="fas fa-tasks me-2"></i>CE Process (Job Entry &amp; Assign)</a></li>
                    <li><a class="dropdown-item <?= $wk_ce_page === 'wk_ce_status.php' ? 'active' : '' ?>" href="wk_ce_status.php"><i class="fas fa-palette me-2"></i>CE Job Status</a></li>
                    <li><a class="dropdown-item <?= $wk_ce_page === 'wk_ce_queries.php' ? 'active' : '' ?>" href="wk_ce_queries.php"><i class="fas fa-question-circle me-2"></i>CE Queries</a></li>
                    <li><a class="dropdown-item <?= $wk_ce_page === 'wk_ce_upload.php' ? 'active' : '' ?>" href="wk_ce_upload.php"><i class="fas fa-cloud-upload-alt me-2"></i>CE Upload</a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item <?= $wk_ce_page === 'wk_ce_notifications.php' ? 'active' : '' ?>" href="wk_ce_notifications.php"><i class="fas fa-bell me-2"></i>CE Notification</a></li>
                </ul>
            </div>

            <div class="dropdown">
                <button class="wk-ce-nav-btn dropdown-toggle <?= $is_reports_active ? 'active' : '' ?>" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                    <i class="fas fa-file-alt me-1"></i> Reports
                </button>
                <ul class="dropdown-menu shadow-sm">
                    <li><a class="dropdown-item <?= $wk_ce_page === 'wk_client_report.php' ? 'active' : '' ?>" href="wk_client_report.php"><i class="fas fa-table me-2"></i>Client Report</a></li>
                </ul>
            </div>
        </div>
    </div>
    <?php endif; ?>
