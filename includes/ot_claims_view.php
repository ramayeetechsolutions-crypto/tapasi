<?php
/**
 * Shared OT Claims Monthly Summary View
 * Expected variables from caller:
 *   $mysqli         - mysqli connection
 *   $ot_scope_sql   - SQL WHERE fragment restricting visible employees/claims
 *   $ot_back_url    - URL to return to the approvals page
 *   $ot_scope_label - Subtitle describing the current viewer scope
 */

if (!isset($mysqli)) {
    die('Database connection is required.');
}

$ot_scope_sql = $ot_scope_sql ?? '1=1';
$ot_back_url = $ot_back_url ?? 'teamleader_ot_approval.php';
$ot_scope_label = $ot_scope_label ?? 'Monthly OT claims summary by team member.';

if (!function_exists('formatOtHours')) {
    function formatOtHours($hours) {
        $formatted = number_format((float)$hours, 2, '.', '');
        $formatted = rtrim(rtrim($formatted, '0'), '.');
        return $formatted === '' ? '0' : $formatted;
    }
}

// Filters
$status_filter = $_GET['status'] ?? 'all'; // all, approved, pending
$month_filter  = $_GET['month'] ?? 'all';  // all or 1..12
$emp_filter    = $_GET['employee'] ?? 'all';

$filter_conditions = [];
if ($status_filter === 'approved') {
    $filter_conditions[] = "la.status = 'Approved'";
} elseif ($status_filter === 'pending') {
    $filter_conditions[] = "la.status = 'Pending'";
} else {
    $filter_conditions[] = "la.status IN ('Approved', 'Pending')";
}

if ($month_filter !== 'all' && is_numeric($month_filter) && (int)$month_filter >= 1 && (int)$month_filter <= 12) {
    $filter_conditions[] = "MONTH(la.from_date) = " . (int)$month_filter;
}

if ($emp_filter !== 'all' && $emp_filter !== '') {
    $safe_emp = $mysqli->real_escape_string($emp_filter);
    $filter_conditions[] = "COALESCE(em.employee_username, la.employee_username) = '$safe_emp'";
}

$extra_where = implode(' AND ', $filter_conditions);

// Employee dropdown options within scope
$emp_dropdown_sql = "SELECT DISTINCT
                        COALESCE(em.employee_username, la.employee_username) AS emp_username,
                        COALESCE(em.employee_name, la.employee_username) AS emp_name
                     FROM leave_applications la
                     LEFT JOIN employee_master em
                        ON (la.employee_username = em.employee_username OR la.employee_username = em.employee_name COLLATE utf8mb4_general_ci)
                     LEFT JOIN user_role_master urm ON em.user_role_id = urm.role_id
                     WHERE la.request_type = 'OT_Claim'
                       AND la.status IN ('Approved', 'Pending')
                       AND ($ot_scope_sql)
                     ORDER BY emp_name ASC";
$emp_dropdown_res = $mysqli->query($emp_dropdown_sql);
$emp_options = [];
if ($emp_dropdown_res) {
    while ($er = $emp_dropdown_res->fetch_assoc()) {
        $emp_options[] = $er;
    }
}

// Fetch individual OT claim rows for grouping & date-wise hover breakdown
$claims_sql = "SELECT
                    la.id,
                    la.from_date,
                    la.total_hours,
                    la.reason,
                    la.status,
                    la.admin_remarks,
                    la.start_time,
                    la.end_time,
                    COALESCE(em.employee_username, la.employee_username) AS emp_username,
                    COALESCE(em.employee_name, la.employee_username) AS emp_name,
                    COALESCE(tm.team_name, '-') AS team_name,
                    COALESCE(NULLIF(pm.process_name, ''), NULLIF(em.process, ''), '-') AS process_display
               FROM leave_applications la
               LEFT JOIN employee_master em
                    ON (la.employee_username = em.employee_username OR la.employee_username = em.employee_name COLLATE utf8mb4_general_ci)
               LEFT JOIN team_master tm ON em.team_id = tm.team_id
               LEFT JOIN process_master pm ON la.process = pm.process_id
               LEFT JOIN user_role_master urm ON em.user_role_id = urm.role_id
               WHERE la.request_type = 'OT_Claim'
                 AND ($ot_scope_sql)
                 AND $extra_where
               ORDER BY DATE_FORMAT(la.from_date, '%Y-%m') DESC, emp_name ASC, la.from_date ASC, la.id ASC";

$claims_res = $mysqli->query($claims_sql);

$grouped_rows = [];
$grand_total_hours = 0.0;
$grand_approved_hours = 0.0;
$grand_pending_hours = 0.0;

if ($claims_res) {
    while ($row = $claims_res->fetch_assoc()) {
        $ts = strtotime($row['from_date']);
        $month_key = $ts ? date('Y-m', $ts) : 'unknown';
        $month_label = $ts ? date("M 'y", $ts) : '-';
        $emp_username = $row['emp_username'] ?? '-';
        $group_key = $month_key . '|' . $emp_username;

        if (!isset($grouped_rows[$group_key])) {
            $grouped_rows[$group_key] = [
                'month_label'    => $month_label,
                'team_name'      => $row['team_name'] ?: '-',
                'emp_username'   => $emp_username,
                'emp_name'       => $row['emp_name'] ?: $emp_username,
                'total_hours'    => 0.0,
                'approved_hours' => 0.0,
                'pending_hours'  => 0.0,
                'reasons'        => [],
                'remarks'        => [],
                'details'        => [],
            ];
        }

        $hrs = (float)($row['total_hours'] ?? 0);
        $grouped_rows[$group_key]['total_hours'] += $hrs;
        $grand_total_hours += $hrs;

        if ($row['status'] === 'Approved') {
            $grouped_rows[$group_key]['approved_hours'] += $hrs;
            $grand_approved_hours += $hrs;
        } elseif ($row['status'] === 'Pending') {
            $grouped_rows[$group_key]['pending_hours'] += $hrs;
            $grand_pending_hours += $hrs;
        }

        $reason = trim((string)($row['reason'] ?? ''));
        if ($reason !== '' && !in_array($reason, $grouped_rows[$group_key]['reasons'], true)) {
            $grouped_rows[$group_key]['reasons'][] = $reason;
        }

        $remark = trim((string)($row['admin_remarks'] ?? ''));
        if ($remark !== '' && !in_array($remark, $grouped_rows[$group_key]['remarks'], true)) {
            $grouped_rows[$group_key]['remarks'][] = $remark;
        }

        $grouped_rows[$group_key]['details'][] = [
            'date'    => $ts ? date('d-M-Y', $ts) : '-',
            'process' => $row['process_display'] ?: '-',
            'hours'   => $hrs,
            'status'  => $row['status'],
        ];
    }
}
?>

<style>
    .page-title-container {
        background: var(--ash, #6c757d);
        color: white;
        padding: 12px 20px;
        border-radius: 12px;
        margin-bottom: 20px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
    }
    .page-title-container h1 {
        margin: 0;
        font-size: 1.15rem;
        font-weight: 600;
        color: white;
        display: flex;
        align-items: center;
        gap: 8px;
    }
    .ot-table-wrap {
        max-height: 68vh;
        overflow: auto;
    }
    .ot-table thead th {
        position: sticky;
        top: 0;
        z-index: 10;
        background-color: #5e6b77 !important;
        color: #ffffff !important;
        font-weight: 700;
        font-size: 0.85rem;
        border: 1px solid #dee2e6 !important;
        white-space: nowrap;
        padding: 0.7rem 0.75rem;
    }
    .ot-table tbody td {
        border: 1px solid #dee2e6 !important;
        padding: 0.6rem 0.75rem;
        vertical-align: middle;
    }
    .ot-table tbody tr:nth-child(even) td {
        background-color: #f8f9fa;
    }
    .ot-table tbody tr:hover td {
        background-color: #eef4fb;
    }
    .ot-hours-trigger {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        cursor: pointer;
        font-weight: 700;
        font-size: 0.92rem;
        color: #1d4ed8;
        background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%);
        border: 1px solid #bfdbfe;
        padding: 4px 11px;
        border-radius: 8px;
        box-shadow: 0 1px 2px rgba(37, 99, 235, 0.08);
        transition: all 0.2s ease;
    }
    .ot-hours-trigger i {
        font-size: 0.8rem;
        opacity: 0.85;
    }
    .ot-hours-trigger:hover,
    .ot-hours-trigger:focus {
        background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%);
        color: #ffffff;
        border-color: #1d4ed8;
        transform: translateY(-1px);
        box-shadow: 0 4px 10px rgba(37, 99, 235, 0.25);
        outline: none;
    }
    .ot-hours-cell {
        display: flex;
        flex-direction: column;
        align-items: flex-start;
        gap: 5px;
    }
    .ot-status-pills {
        display: flex;
        flex-wrap: wrap;
        gap: 4px;
    }
    .ot-pill-approved,
    .ot-pill-pending,
    .ot-summary-pill {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        font-size: 0.72rem;
        padding: 2px 8px;
        border-radius: 999px;
        font-weight: 600;
        transition: transform 0.22s ease, box-shadow 0.22s ease;
    }
    .ot-pill-approved {
        background-color: #d1fae5;
        color: #065f46;
        border: 1px solid #a7f3d0;
    }
    .ot-pill-pending {
        background-color: #fef3c7;
        color: #92400e;
        border: 1px solid #fde68a;
    }
    .ot-summary-bar .ot-summary-pill {
        font-size: 0.78rem;
        padding: 5px 12px;
        animation: otPillFadeSlide 0.45s cubic-bezier(0.16, 1, 0.3, 1) both;
        cursor: default;
    }
    .ot-summary-bar .ot-summary-pill:nth-child(1) { animation-delay: 0.05s; }
    .ot-summary-bar .ot-summary-pill:nth-child(2) { animation-delay: 0.14s; }
    .ot-summary-bar .ot-summary-pill:nth-child(3) { animation-delay: 0.23s; }
    .ot-summary-bar .ot-summary-pill:hover {
        transform: translateY(-2px) scale(1.03);
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
    }
    .ot-summary-total {
        background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%);
        color: #1e40af;
        border: 1px solid #bfdbfe;
    }
    .ot-pulse-dot {
        width: 7px;
        height: 7px;
        border-radius: 50%;
        display: inline-block;
        animation: otPulseDot 1.8s infinite ease-in-out;
    }
    .ot-dot-blue { background-color: #2563eb; }
    .ot-dot-green { background-color: #059669; }
    .ot-dot-amber { background-color: #d97706; }

    @keyframes otPillFadeSlide {
        from {
            opacity: 0;
            transform: translateY(6px) scale(0.96);
        }
        to {
            opacity: 1;
            transform: translateY(0) scale(1);
        }
    }
    @keyframes otPulseDot {
        0%, 100% { transform: scale(1); opacity: 1; }
        50% { transform: scale(1.45); opacity: 0.55; }
    }

    .ot-floating-popover {
        position: fixed;
        top: 0;
        left: 0;
        z-index: 9999;
        display: none;
        width: max-content;
        max-width: 480px;
        background-color: #ffffff;
        border: 1px solid rgba(15, 23, 42, 0.14);
        border-radius: 10px;
        overflow: hidden;
        box-shadow: 0 12px 28px rgba(15, 23, 42, 0.22);
        opacity: 0;
        transition: opacity 0.15s ease;
        pointer-events: auto;
    }
    .ot-floating-popover.show {
        opacity: 1;
    }
    .ot-floating-popover-header {
        background: linear-gradient(135deg, #475569 0%, #334155 100%);
        color: #ffffff;
        font-weight: 600;
        font-size: 0.85rem;
        padding: 9px 14px;
        letter-spacing: 0.2px;
    }
    .ot-floating-popover-body {
        padding: 10px;
        background-color: #ffffff;
        max-height: 290px;
        overflow-y: auto;
    }
    .ot-popover-table {
        width: 100%;
        border-collapse: separate;
        border-spacing: 0;
        font-size: 0.8rem;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        overflow: hidden;
    }
    .ot-popover-table thead th {
        position: static !important;
        background-color: #f1f5f9 !important;
        color: #334155 !important;
        font-weight: 700 !important;
        font-size: 0.74rem !important;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        border-bottom: 1px solid #cbd5e1 !important;
        border-right: 1px solid #e2e8f0 !important;
        padding: 7px 10px !important;
        white-space: nowrap;
        box-shadow: none !important;
    }
    .ot-popover-table thead th:last-child {
        border-right: none !important;
    }
    .ot-popover-table tbody td {
        padding: 6px 10px !important;
        border-bottom: 1px solid #f1f5f9 !important;
        border-right: 1px solid #f1f5f9 !important;
        color: #1e293b;
        white-space: nowrap;
        background-color: #ffffff !important;
    }
    .ot-popover-table tbody tr:last-child td {
        border-bottom: none !important;
    }
    .ot-popover-table tbody td:last-child {
        border-right: none !important;
    }
    .ot-popover-table tbody tr:hover td {
        background-color: #f8fafc !important;
    }
</style>

<div class="container-fluid main-content py-4" style="margin-top: 70px;">

    <!-- Header Banner -->
    <div class="page-title-container">
        <div>
            <h1 class="mb-0">
                <i class="fas fa-clock"></i> OT Claims
            </h1>
            <p class="mb-0 small opacity-75"><?= htmlspecialchars($ot_scope_label) ?></p>
        </div>
        <div class="d-flex gap-2">
            <a href="<?= htmlspecialchars($ot_back_url) ?>" class="btn btn-light btn-sm fw-semibold shadow-sm px-3 py-2">
                <i class="fas fa-arrow-left me-1"></i> Back to Approvals
            </a>
        </div>
    </div>

    <!-- Filters & Summary Bar -->
    <div class="card mb-3 border-0 shadow-sm">
        <div class="card-body py-2">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                <form method="GET" action="" class="d-flex flex-wrap align-items-center gap-2 m-0">
                    <div class="d-flex align-items-center gap-1">
                        <label class="small text-muted fw-bold mb-0"><i class="fas fa-filter me-1"></i>Status:</label>
                        <select name="status" class="form-select form-select-sm" style="width: auto;" onchange="this.form.submit()">
                            <option value="all" <?= $status_filter === 'all' ? 'selected' : '' ?>>Approved &amp; Pending</option>
                            <option value="approved" <?= $status_filter === 'approved' ? 'selected' : '' ?>>Approved Only</option>
                            <option value="pending" <?= $status_filter === 'pending' ? 'selected' : '' ?>>Pending Only</option>
                        </select>
                    </div>

                    <div class="d-flex align-items-center gap-1">
                        <label class="small text-muted fw-bold mb-0">Month:</label>
                        <select name="month" class="form-select form-select-sm" style="width: auto;" onchange="this.form.submit()">
                            <option value="all" <?= $month_filter === 'all' ? 'selected' : '' ?>>All Months</option>
                            <?php
                            $months_list = ['1'=>'January','2'=>'February','3'=>'March','4'=>'April','5'=>'May','6'=>'June','7'=>'July','8'=>'August','9'=>'September','10'=>'October','11'=>'November','12'=>'December'];
                            foreach ($months_list as $m_num => $m_name):
                            ?>
                                <option value="<?= $m_num ?>" <?= (string)$month_filter === (string)$m_num ? 'selected' : '' ?>><?= $m_name ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="d-flex align-items-center gap-1">
                        <label class="small text-muted fw-bold mb-0">Employee:</label>
                        <select name="employee" class="form-select form-select-sm" style="width: auto; max-width: 200px;" onchange="this.form.submit()">
                            <option value="all">All Employees</option>
                            <?php foreach ($emp_options as $emp): ?>
                                <option value="<?= htmlspecialchars($emp['emp_username']) ?>" <?= $emp_filter === $emp['emp_username'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($emp['emp_name']) ?> (<?= htmlspecialchars($emp['emp_username']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <?php if ($status_filter !== 'all' || $month_filter !== 'all' || $emp_filter !== 'all'): ?>
                        <a href="<?= basename($_SERVER['PHP_SELF']) ?>" class="btn btn-outline-secondary btn-sm py-1 px-2">
                            <i class="fas fa-undo me-1"></i>Reset
                        </a>
                    <?php endif; ?>
                </form>

                <div class="d-flex flex-wrap align-items-center gap-2 small ot-summary-bar">
                    <span class="ot-summary-pill ot-summary-total">
                        <span class="ot-pulse-dot ot-dot-blue"></span>
                        Total: <span class="ot-countup" data-target="<?= (float)$grand_total_hours ?>"><?= formatOtHours($grand_total_hours) ?></span> hrs
                    </span>
                    <span class="ot-summary-pill ot-pill-approved">
                        <span class="ot-pulse-dot ot-dot-green"></span>
                        Approved: <span class="ot-countup" data-target="<?= (float)$grand_approved_hours ?>"><?= formatOtHours($grand_approved_hours) ?></span> hrs
                    </span>
                    <span class="ot-summary-pill ot-pill-pending">
                        <span class="ot-pulse-dot ot-dot-amber"></span>
                        Pending: <span class="ot-countup" data-target="<?= (float)$grand_pending_hours ?>"><?= formatOtHours($grand_pending_hours) ?></span> hrs
                    </span>
                </div>
            </div>
        </div>
    </div>

    <!-- OT Claims Table -->
    <div class="card border-0 shadow-sm rounded-3">
        <div class="card-body p-0">
            <div class="table-responsive ot-table-wrap">
                <table class="table ot-table mb-0">
                    <thead>
                        <tr>
                            <th>Month</th>
                            <th>Team</th>
                            <th>ID No.</th>
                            <th>Name</th>
                            <th>Hours</th>
                            <th>Reason</th>
                            <th>Remarks</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($grouped_rows)): ?>
                            <?php foreach ($grouped_rows as $item): ?>
                                <?php
                                $popover_rows_html = '';
                                foreach ($item['details'] as $det) {
                                    $status_badge = ($det['status'] === 'Approved')
                                        ? '<span class="ot-pill-approved">Approved</span>'
                                        : '<span class="ot-pill-pending">Pending</span>';
                                    $popover_rows_html .= '<tr>'
                                        . '<td>' . htmlspecialchars($det['date']) . '</td>'
                                        . '<td>' . htmlspecialchars($det['process']) . '</td>'
                                        . '<td class="fw-bold">' . formatOtHours($det['hours']) . ' hrs</td>'
                                        . '<td>' . $status_badge . '</td>'
                                        . '</tr>';
                                }
                                $popover_content = '<table class="ot-popover-table">'
                                    . '<thead><tr><th>Date</th><th>Process</th><th>Hours</th><th>Status</th></tr></thead>'
                                    . '<tbody>' . $popover_rows_html . '</tbody>'
                                    . '</table>';
                                $popover_title = htmlspecialchars($item['emp_name']) . ' (' . htmlspecialchars($item['month_label']) . ') - Date-wise OT';
                                ?>
                                <tr>
                                    <td class="fw-semibold text-nowrap"><?= htmlspecialchars($item['month_label']) ?></td>
                                    <td class="text-nowrap"><?= htmlspecialchars($item['team_name']) ?></td>
                                    <td class="fw-semibold text-nowrap"><?= htmlspecialchars($item['emp_username']) ?></td>
                                    <td class="text-nowrap"><?= htmlspecialchars($item['emp_name']) ?></td>
                                    <td>
                                        <div class="ot-hours-cell">
                                            <span class="ot-hours-trigger"
                                                  tabindex="0"
                                                  data-ot-title="<?= $popover_title ?>"
                                                  data-ot-content="<?= htmlspecialchars($popover_content, ENT_QUOTES, 'UTF-8') ?>">
                                                <i class="far fa-clock"></i>
                                                <?= formatOtHours($item['total_hours']) ?> hrs
                                            </span>
                                            <div class="ot-status-pills">
                                                <?php if ($item['approved_hours'] > 0): ?>
                                                    <span class="ot-pill-approved"><i class="fas fa-check-circle"></i> App: <?= formatOtHours($item['approved_hours']) ?></span>
                                                <?php endif; ?>
                                                <?php if ($item['pending_hours'] > 0): ?>
                                                    <span class="ot-pill-pending"><i class="fas fa-hourglass-half"></i> Pen: <?= formatOtHours($item['pending_hours']) ?></span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </td>
                                    <td><?= !empty($item['reasons']) ? htmlspecialchars(implode(', ', $item['reasons'])) : '-' ?></td>
                                    <td><?= !empty($item['remarks']) ? htmlspecialchars(implode(', ', $item['remarks'])) : '' ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" class="text-center py-5 text-muted">
                                    <i class="fas fa-clock fa-2x mb-2 d-block"></i>
                                    No OT claims found for the selected filters.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div id="otFloatingPopover" class="ot-floating-popover" role="tooltip">
    <div id="otFloatingPopoverHeader" class="ot-floating-popover-header"></div>
    <div id="otFloatingPopoverBody" class="ot-floating-popover-body"></div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const popoverEl = document.getElementById('otFloatingPopover');
    const headerEl = document.getElementById('otFloatingPopoverHeader');
    const bodyEl = document.getElementById('otFloatingPopoverBody');
    let hideTimer = null;

    function showPopover(trigger) {
        if (hideTimer) {
            clearTimeout(hideTimer);
            hideTimer = null;
        }
        const title = trigger.getAttribute('data-ot-title') || '';
        const content = trigger.getAttribute('data-ot-content') || '';
        headerEl.textContent = title;
        bodyEl.innerHTML = content;

        popoverEl.style.display = 'block';
        popoverEl.classList.remove('show');

        const rect = trigger.getBoundingClientRect();
        const popRect = popoverEl.getBoundingClientRect();
        const gap = 10;

        let left = rect.right + gap;
        if (left + popRect.width > window.innerWidth - 12) {
            left = rect.left - popRect.width - gap;
        }
        if (left < 12) {
            left = Math.max(12, (window.innerWidth - popRect.width) / 2);
        }

        let top = rect.top + (rect.height / 2) - (popRect.height / 2);
        if (top + popRect.height > window.innerHeight - 12) {
            top = window.innerHeight - popRect.height - 12;
        }
        if (top < 12) {
            top = 12;
        }

        popoverEl.style.left = Math.round(left) + 'px';
        popoverEl.style.top = Math.round(top) + 'px';

        requestAnimationFrame(function () {
            popoverEl.classList.add('show');
        });
    }

    function scheduleHide() {
        hideTimer = setTimeout(function () {
            popoverEl.classList.remove('show');
            setTimeout(function () {
                if (!popoverEl.classList.contains('show')) {
                    popoverEl.style.display = 'none';
                }
            }, 150);
        }, 120);
    }

    document.querySelectorAll('.ot-hours-trigger').forEach(function (trigger) {
        trigger.addEventListener('mouseenter', function () { showPopover(trigger); });
        trigger.addEventListener('focus', function () { showPopover(trigger); });
        trigger.addEventListener('mouseleave', scheduleHide);
        trigger.addEventListener('blur', scheduleHide);
    });

    popoverEl.addEventListener('mouseenter', function () {
        if (hideTimer) {
            clearTimeout(hideTimer);
            hideTimer = null;
        }
    });
    popoverEl.addEventListener('mouseleave', scheduleHide);

    // Smooth count-up animation for summary hours pills
    document.querySelectorAll('.ot-countup').forEach(function (el) {
        const target = parseFloat(el.getAttribute('data-target') || '0');
        if (isNaN(target) || target <= 0) return;
        const duration = 550;
        const startTime = performance.now();
        function step(now) {
            const progress = Math.min((now - startTime) / duration, 1);
            const eased = 1 - Math.pow(1 - progress, 3);
            const current = target * eased;
            el.textContent = parseFloat(current.toFixed(2)).toString();
            if (progress < 1) {
                requestAnimationFrame(step);
            } else {
                el.textContent = parseFloat(target.toFixed(2)).toString();
            }
        }
        requestAnimationFrame(step);
    });
});
</script>
