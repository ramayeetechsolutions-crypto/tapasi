<?php
/**
 * Shared WK-TS Layout, Role Helper, Styles & Client-Side Filter/Export Helpers
 * Used by Team_Lead/wk_ts*.php, SubTL/wk_ts*.php, and Executive/wk_ts*.php
 */
if (!function_exists('wk_ts_h')) {
    function wk_ts_h($s) {
        return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    }
}

$wk_ts_page = basename($_SERVER['PHP_SELF'] ?? 'wk_ts.php');
$wk_ts_role = $wk_ts_role ?? ((!empty($wk_ts_is_tl)) ? 'tl' : 'exec');
$wk_ts_is_tl = ($wk_ts_role === 'tl');
$wk_ts_is_subtl = ($wk_ts_role === 'subtl');
$wk_ts_is_lead = in_array($wk_ts_role, ['tl', 'subtl'], true);
$wk_ts_can_delete = ($wk_ts_role === 'tl');
$wk_ts_can_invoice = ($wk_ts_role === 'tl');
$wk_ts_show_subnav = $wk_ts_show_subnav ?? false;

// Load active employees from employee_master for dropdowns
$wk_ts_employees = [];
$wk_ts_emp_map = [];
if (isset($mysqli) && $mysqli instanceof mysqli) {
    $emp_res = @$mysqli->query("SELECT employee_username, employee_name FROM employee_master WHERE status = 'Active' ORDER BY employee_name ASC");
    if ($emp_res) {
        while ($er = $emp_res->fetch_assoc()) {
            $u = trim((string)($er['employee_username'] ?? ''));
            $n = trim((string)($er['employee_name'] ?? ''));
            if ($u !== '') {
                $wk_ts_employees[] = ['username' => $u, 'name' => $n ?: $u];
                $wk_ts_emp_map[$u] = $n ?: $u;
            }
        }
    }
}

$wk_ts_role_badge = $wk_ts_is_tl ? 'Team Lead' : ($wk_ts_is_subtl ? 'Sub TL' : 'Executive');
$wk_ts_role_badge_cls = $wk_ts_is_tl ? 'bg-primary' : ($wk_ts_is_subtl ? 'bg-info text-dark' : 'bg-secondary');

$ts_jobs_pages = [
    'wk_ts_summary.php',
    'wk_ts_process.php',
    'wk_ts_status.php',
    'wk_ts_queries.php',
    'wk_ts_upload.php',
    'wk_ts_notifications.php',
];
$ts_report_pages = [
    'wk_ts_client_report.php',
    'wk_ts_team_summary.php',
    'wk_ts_production_report.php',
    'wk_ts_meeting_report.php',
    'wk_ts_error_log.php',
    'wk_ts_invoice.php',
    'wk_ts_tat_report.php',
];
$is_ts_jobs_active = in_array($wk_ts_page, $ts_jobs_pages, true);
$is_ts_reports_active = in_array($wk_ts_page, $ts_report_pages, true);
?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css"/>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"/>
<style>
.wk-ts-subnav {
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
.wk-ts-brand {
    font-weight: 700;
    font-size: 0.95rem;
    color: #334155;
    display: flex;
    align-items: center;
    gap: 8px;
}
.wk-ts-nav-links {
    display: flex;
    align-items: center;
    gap: 6px;
    flex-wrap: wrap;
}
.wk-ts-nav-btn {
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
.wk-ts-nav-btn:hover {
    background: #f1f5f9;
    color: #0f172a;
}
.wk-ts-nav-btn.active {
    background: #475569;
    color: #ffffff !important;
}
.wk-ts-header-bar {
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
.wk-ts-header-bar h4 {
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

<script>
function wkTsFilterTable(tableId, filterContainerId) {
    var table = document.getElementById(tableId);
    var box = document.getElementById(filterContainerId);
    if (!table || !box) return;
    var q = (box.querySelector('[data-filter="search"]')?.value || '').trim().toLowerCase();
    var selects = box.querySelectorAll('select[data-filter]');
    var fromDt = box.querySelector('[data-filter="from"]')?.value || '';
    var toDt = box.querySelector('[data-filter="to"]')?.value || '';

    var rows = table.querySelectorAll('tbody tr');
    rows.forEach(function (tr) {
        if (tr.dataset.summaryRow === '1') return;
        var text = (tr.textContent || '').toLowerCase();
        var ok = (!q || text.indexOf(q) !== -1);

        selects.forEach(function (sel) {
            var val = (sel.value || '').trim().toLowerCase();
            if (!val) return;
            var attrName = 'filter' + sel.dataset.filter.charAt(0).toUpperCase() + sel.dataset.filter.slice(1);
            var rowVal = (tr.dataset[attrName] || text).toLowerCase();
            if (rowVal.indexOf(val) === -1) ok = false;
        });

        if (ok && (fromDt || toDt)) {
            var rDate = tr.dataset.date || '';
            if (rDate) {
                if (fromDt && rDate < fromDt) ok = false;
                if (toDt && rDate > toDt) ok = false;
            }
        }
        tr.style.display = ok ? '' : 'none';
    });
}

function wkTsResetFilter(tableId, filterContainerId) {
    var box = document.getElementById(filterContainerId);
    if (box) {
        box.querySelectorAll('input, select').forEach(function (el) {
            if (el.tagName === 'SELECT') el.selectedIndex = 0;
            else if (el.type !== 'month') el.value = '';
        });
    }
    wkTsFilterTable(tableId, filterContainerId);
}

function wkTsExportCsv(tableId, filename) {
    var table = document.getElementById(tableId);
    if (!table) return;
    var rows = Array.from(table.querySelectorAll('tr')).filter(function (tr) {
        return tr.style.display !== 'none';
    });
    var csv = rows.map(function (tr) {
        return Array.from(tr.querySelectorAll('th, td')).map(function (cell) {
            var txt = (cell.innerText || cell.textContent || '').replace(/\s+/g, ' ').trim();
            return '"' + txt.replace(/"/g, '""') + '"';
        }).join(',');
    }).join('\r\n');
    var blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    var a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = filename || 'wk_ts_export.csv';
    a.click();
}
</script>

<div class="container-fluid pt-2 pb-4">
    <?php if ($wk_ts_show_subnav): ?>
    <div class="wk-ts-subnav">
        <div class="wk-ts-brand">
            <span class="badge bg-dark">WK-TS</span>
            <span>Wolters Kluwer — Typesetting</span>
            <span class="badge <?= $wk_ts_role_badge_cls ?>"><?= wk_ts_h($wk_ts_role_badge) ?></span>
        </div>
        <div class="wk-ts-nav-links">
            <a href="wk_ts.php" class="wk-ts-nav-btn <?= $wk_ts_page === 'wk_ts.php' ? 'active' : '' ?>">
                <i class="fas fa-tachometer-alt me-1"></i> Dashboard
            </a>

            <div class="dropdown">
                <button class="wk-ts-nav-btn dropdown-toggle <?= $is_ts_jobs_active ? 'active' : '' ?>" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                    <i class="fas fa-briefcase me-1"></i> TS
                </button>
                <ul class="dropdown-menu shadow-sm">
                    <li><a class="dropdown-item <?= $wk_ts_page === 'wk_ts_summary.php' ? 'active' : '' ?>" href="wk_ts_summary.php"><i class="fas fa-chart-pie me-2"></i>TS Summary</a></li>
                    <li><a class="dropdown-item <?= $wk_ts_page === 'wk_ts_process.php' ? 'active' : '' ?>" href="wk_ts_process.php"><i class="fas fa-tasks me-2"></i>TS Process (Job Entry &amp; Assign)</a></li>
                    <li><a class="dropdown-item <?= $wk_ts_page === 'wk_ts_status.php' ? 'active' : '' ?>" href="wk_ts_status.php"><i class="fas fa-palette me-2"></i>TS Job Status</a></li>
                    <li><a class="dropdown-item <?= $wk_ts_page === 'wk_ts_queries.php' ? 'active' : '' ?>" href="wk_ts_queries.php"><i class="fas fa-question-circle me-2"></i>TS Queries</a></li>
                    <li><a class="dropdown-item <?= $wk_ts_page === 'wk_ts_upload.php' ? 'active' : '' ?>" href="wk_ts_upload.php"><i class="fas fa-cloud-upload-alt me-2"></i>TS Upload</a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item <?= $wk_ts_page === 'wk_ts_notifications.php' ? 'active' : '' ?>" href="wk_ts_notifications.php"><i class="fas fa-bell me-2"></i>TS Notification</a></li>
                </ul>
            </div>

            <div class="dropdown">
                <button class="wk-ts-nav-btn dropdown-toggle <?= $is_ts_reports_active ? 'active' : '' ?>" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                    <i class="fas fa-file-alt me-1"></i> Reports
                </button>
                <ul class="dropdown-menu shadow-sm">
                    <li><a class="dropdown-item <?= $wk_ts_page === 'wk_ts_client_report.php' ? 'active' : '' ?>" href="wk_ts_client_report.php"><i class="fas fa-chart-line me-2"></i>Client Report</a></li>
                    <li><a class="dropdown-item <?= $wk_ts_page === 'wk_ts_team_summary.php' ? 'active' : '' ?>" href="wk_ts_team_summary.php"><i class="fas fa-users me-2"></i>Team Summary</a></li>
                    <li><a class="dropdown-item <?= $wk_ts_page === 'wk_ts_production_report.php' ? 'active' : '' ?>" href="wk_ts_production_report.php"><i class="fas fa-chart-bar me-2"></i>Production Report</a></li>
                    <li><a class="dropdown-item <?= $wk_ts_page === 'wk_ts_meeting_report.php' ? 'active' : '' ?>" href="wk_ts_meeting_report.php"><i class="fas fa-handshake me-2"></i>Meeting Report</a></li>
                    <li><a class="dropdown-item <?= $wk_ts_page === 'wk_ts_error_log.php' ? 'active' : '' ?>" href="wk_ts_error_log.php"><i class="fas fa-exclamation-triangle me-2"></i>Error Log</a></li>
                    <?php if ($wk_ts_can_invoice): ?>
                    <li><a class="dropdown-item <?= $wk_ts_page === 'wk_ts_invoice.php' ? 'active' : '' ?>" href="wk_ts_invoice.php"><i class="fas fa-file-invoice-dollar me-2"></i>TS Invoice</a></li>
                    <?php endif; ?>
                    <li><a class="dropdown-item <?= $wk_ts_page === 'wk_ts_tat_report.php' ? 'active' : '' ?>" href="wk_ts_tat_report.php"><i class="fas fa-clock me-2"></i>TS TAT Report</a></li>
                </ul>
            </div>
        </div>
    </div>
    <?php endif; ?>
