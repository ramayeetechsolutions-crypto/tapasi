<?php
require 'db.php';
session_start();

if (!function_exists('h')) {
    function h($s) {
        return htmlspecialchars((string)$s, ENT_QUOTES);
    }
}

$current_user = $_SESSION['username'] ?? '';
if (!$current_user) {
    echo "<div class='alert alert-danger'>Session expired. Please log in again.</div>";
    exit;
}

function normalizePriorityLabel($val) {
    $v = strtolower(trim((string)$val));
    if ($v === 'urgent') return 'Urgent';
    if ($v === 'client priority') return 'Client Priority';
    return trim((string)$val);
}

function normalizePriorityJobStatus($raw_status, $dispatch_date = null) {
    if (!empty($dispatch_date) && $dispatch_date !== '0000-00-00') {
        return 'Completed';
    }
    $s = strtolower(trim((string)$raw_status));
    if ($s === '' || strpos($s, 'need') !== false || strpos($s, 'unassigned') !== false) {
        return 'Need Assign';
    }
    if (strpos($s, 'completed') !== false || $s === 'done' || $s === 'le & le-qc done') {
        return 'Completed';
    }
    return 'In progress';
}

function firstNonEmpty(...$vals) {
    foreach ($vals as $v) {
        $v = trim((string)$v);
        if ($v !== '') return $v;
    }
    return '-';
}

$filter_client   = trim((string)($_GET['client'] ?? ''));
$filter_dept     = trim((string)($_GET['dept'] ?? ''));
$filter_priority = trim((string)($_GET['priority'] ?? ''));
$filter_status   = trim((string)($_GET['status'] ?? ''));

$all_rows = [];

// 1. CE priority files
$ce_sql = "SELECT ce.id, ce.job_id, ce.client AS ce_client, ce.issue AS ce_issue, ce.articles AS ce_articles,
                  ce.status, ce.priority, ce.last_updated,
                  j.journal, j.issue AS job_issue, j.journal_issue, j.article AS job_article, j.mail_subject,
                  c.client_name, c.team_client_name
           FROM ce
           LEFT JOIN jobs j ON j.job_id = ce.job_id
           LEFT JOIN client_master c ON c.client_id = j.client_id
           WHERE LOWER(TRIM(COALESCE(ce.priority,''))) IN ('client priority', 'urgent')";
if ($res = $mysqli->query($ce_sql)) {
    while ($r = $res->fetch_assoc()) {
        $all_rows[] = [
            'client' => firstNonEmpty($r['team_client_name'], $r['client_name'], $r['ce_client'], 'N/A'),
            'issue' => firstNonEmpty($r['journal_issue'], $r['job_issue'], $r['journal'], $r['ce_issue'], $r['mail_subject']),
            'articles' => firstNonEmpty($r['job_article'], $r['ce_articles']),
            'department' => 'CE',
            'priority' => normalizePriorityLabel($r['priority']),
            'status' => normalizePriorityJobStatus($r['status']),
            'raw_status' => trim((string)$r['status']),
            'updated' => (string)($r['last_updated'] ?? ''),
        ];
    }
    $res->free();
}

// 2. LE priority files
$le_sql = "SELECT le.id, le.job_id, le.client AS le_client, le.issue AS le_issue, le.articles AS le_articles,
                  le.status, le.priority, le.last_updated,
                  j.journal, j.issue AS job_issue, j.journal_issue, j.article AS job_article, j.mail_subject,
                  c.client_name, c.team_client_name
           FROM le
           LEFT JOIN jobs j ON j.job_id = le.job_id
           LEFT JOIN client_master c ON c.client_id = j.client_id
           WHERE LOWER(TRIM(COALESCE(le.priority,''))) IN ('client priority', 'urgent')";
if ($res = $mysqli->query($le_sql)) {
    while ($r = $res->fetch_assoc()) {
        $all_rows[] = [
            'client' => firstNonEmpty($r['team_client_name'], $r['client_name'], $r['le_client'], 'N/A'),
            'issue' => firstNonEmpty($r['journal_issue'], $r['job_issue'], $r['journal'], $r['le_issue'], $r['mail_subject']),
            'articles' => firstNonEmpty($r['job_article'], $r['le_articles']),
            'department' => 'LE',
            'priority' => normalizePriorityLabel($r['priority']),
            'status' => normalizePriorityJobStatus($r['status']),
            'raw_status' => trim((string)$r['status']),
            'updated' => (string)($r['last_updated'] ?? ''),
        ];
    }
    $res->free();
}

// 3. TS (pag) priority files
$pag_sql = "SELECT p.id, p.job_id, p.client AS pag_client, p.issue AS pag_issue, p.articles AS pag_articles,
                   p.status, p.priority, p.last_updated,
                   j.journal, j.issue AS job_issue, j.journal_issue, j.article AS job_article, j.mail_subject,
                   c.client_name, c.team_client_name
            FROM pag p
            LEFT JOIN jobs j ON j.job_id = p.job_id
            LEFT JOIN client_master c ON c.client_id = j.client_id
            WHERE LOWER(TRIM(COALESCE(p.priority,''))) IN ('client priority', 'urgent')";
if ($res = $mysqli->query($pag_sql)) {
    while ($r = $res->fetch_assoc()) {
        $all_rows[] = [
            'client' => firstNonEmpty($r['team_client_name'], $r['client_name'], $r['pag_client'], 'N/A'),
            'issue' => firstNonEmpty($r['journal_issue'], $r['job_issue'], $r['journal'], $r['pag_issue'], $r['mail_subject']),
            'articles' => firstNonEmpty($r['job_article'], $r['pag_articles']),
            'department' => 'TS',
            'priority' => normalizePriorityLabel($r['priority']),
            'status' => normalizePriorityJobStatus($r['status']),
            'raw_status' => trim((string)$r['status']),
            'updated' => (string)($r['last_updated'] ?? ''),
        ];
    }
    $res->free();
}

// 4. QC priority files
$qc_sql = "SELECT q.id, q.job_id, q.client AS qc_client, q.journal_issue AS qc_issue, q.article AS qc_article,
                  q.status, q.priority, q.dispatch_date, q.last_updated,
                  j.journal, j.issue AS job_issue, j.journal_issue, j.article AS job_article, j.mail_subject,
                  c.client_name, c.team_client_name
           FROM qc q
           LEFT JOIN jobs j ON j.job_id = q.job_id
           LEFT JOIN client_master c ON c.client_id = j.client_id
           WHERE LOWER(TRIM(COALESCE(q.priority,''))) IN ('client priority', 'urgent')";
if ($res = $mysqli->query($qc_sql)) {
    while ($r = $res->fetch_assoc()) {
        $all_rows[] = [
            'client' => firstNonEmpty($r['team_client_name'], $r['client_name'], $r['qc_client'], 'N/A'),
            'issue' => firstNonEmpty($r['journal_issue'], $r['job_issue'], $r['journal'], $r['qc_issue'], $r['mail_subject']),
            'articles' => firstNonEmpty($r['job_article'], $r['qc_article']),
            'department' => 'QC',
            'priority' => normalizePriorityLabel($r['priority']),
            'status' => normalizePriorityJobStatus($r['status'], $r['dispatch_date']),
            'raw_status' => trim((string)$r['status']),
            'updated' => (string)($r['last_updated'] ?? ''),
        ];
    }
    $res->free();
}

// 5. QC CRX priority files
$qcrx_sql = "SELECT q.id, q.job_id, q.client AS qc_client, q.journal_issue AS qc_issue, q.article AS qc_article,
                    q.status, q.priority, q.dispatch_date, q.last_updated,
                    j.journal, j.issue AS job_issue, j.journal_issue, j.article AS job_article, j.mail_subject,
                    c.client_name, c.team_client_name
             FROM qc_crx q
             LEFT JOIN jobs j ON j.job_id = q.job_id
             LEFT JOIN client_master c ON c.client_id = j.client_id
             WHERE LOWER(TRIM(COALESCE(q.priority,''))) IN ('client priority', 'urgent')";
if ($res = $mysqli->query($qcrx_sql)) {
    while ($r = $res->fetch_assoc()) {
        $all_rows[] = [
            'client' => firstNonEmpty($r['team_client_name'], $r['client_name'], $r['qc_client'], 'N/A'),
            'issue' => firstNonEmpty($r['journal_issue'], $r['job_issue'], $r['journal'], $r['qc_issue'], $r['mail_subject']),
            'articles' => firstNonEmpty($r['job_article'], $r['qc_article']),
            'department' => 'QC',
            'priority' => normalizePriorityLabel($r['priority']),
            'status' => normalizePriorityJobStatus($r['status'], $r['dispatch_date']),
            'raw_status' => trim((string)$r['status']),
            'updated' => (string)($r['last_updated'] ?? ''),
        ];
    }
    $res->free();
}

// 6. AP priority files (from ap_assign.remarks)
$ap_sql = "SELECT a.id, a.job_id, a.client AS ap_client, a.mail_subject, a.articles,
                  a.status, a.remarks, a.dispatch_date, a.last_updated,
                  c.client_name, c.team_client_name
           FROM ap_assign a
           LEFT JOIN jobs j ON j.job_id = a.job_id
           LEFT JOIN client_master c ON c.client_id = j.client_id
           WHERE LOWER(TRIM(COALESCE(a.remarks,''))) IN ('client priority', 'urgent')";
if ($res = $mysqli->query($ap_sql)) {
    while ($r = $res->fetch_assoc()) {
        $all_rows[] = [
            'client' => firstNonEmpty($r['team_client_name'], $r['client_name'], $r['ap_client'], 'N/A'),
            'issue' => firstNonEmpty($r['mail_subject']),
            'articles' => firstNonEmpty($r['articles']),
            'department' => 'AP',
            'priority' => normalizePriorityLabel($r['remarks']),
            'status' => normalizePriorityJobStatus($r['status'], $r['dispatch_date']),
            'raw_status' => trim((string)$r['status']),
            'updated' => (string)($r['last_updated'] ?? ''),
        ];
    }
    $res->free();
}

// Sort: Need Assign -> In progress -> Completed; Urgent -> Client Priority; latest updated first
$status_order = ['Need Assign' => 1, 'In progress' => 2, 'Completed' => 3];
$pri_order = ['Urgent' => 1, 'Client Priority' => 2];
usort($all_rows, function ($a, $b) use ($status_order, $pri_order) {
    $sa = $status_order[$a['status']] ?? 9;
    $sb = $status_order[$b['status']] ?? 9;
    if ($sa !== $sb) return $sa <=> $sb;
    $pa = $pri_order[$a['priority']] ?? 9;
    $pb = $pri_order[$b['priority']] ?? 9;
    if ($pa !== $pb) return $pa <=> $pb;
    return strcmp($b['updated'], $a['updated']);
});

// Build client filter list & compute counts
$client_options = [];
$counts = ['total' => 0, 'Need Assign' => 0, 'In progress' => 0, 'Completed' => 0, 'Urgent' => 0, 'Client Priority' => 0];
$rows = [];

foreach ($all_rows as $r) {
    $client_options[$r['client']] = $r['client'];
    $counts['total']++;
    if (isset($counts[$r['status']])) $counts[$r['status']]++;
    if (isset($counts[$r['priority']])) $counts[$r['priority']]++;

    if ($filter_client !== '' && $r['client'] !== $filter_client) continue;
    if ($filter_dept !== '' && $r['department'] !== $filter_dept) continue;
    if ($filter_priority !== '' && $r['priority'] !== $filter_priority) continue;
    if ($filter_status !== '' && $r['status'] !== $filter_status) continue;
    $rows[] = $r;
}
natcasesort($client_options);
?>
<?php require 'header.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Client Priority</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background-color: #f8f9fa; font-size: 13px; }
        .client-main-wrap { padding: 20px; max-width: 1200px; margin: 0 auto; }
        .page-title-container {
            background-color: #6c757d; color: #fff; padding: 12px 20px; border-radius: 10px;
            margin-bottom: 16px; display: flex; align-items: center; justify-content: space-between;
            flex-wrap: wrap; gap: 10px;
        }
        .priority-table { border-collapse: separate !important; border-spacing: 0 !important; }
        .priority-table th, .priority-table td { font-size: 12.5px; padding: 6px 10px; vertical-align: middle; border-color: #dee2e6 !important; }
        .priority-table .col-articles { width: 240px; min-width: 240px; max-width: 240px; white-space: normal; word-break: break-word; overflow-wrap: anywhere; }
        .priority-table thead th { background-color: #5e6b77 !important; color: #fff !important; border-color: #dee2e6 !important; text-transform: uppercase; font-weight: 600; letter-spacing: 0.025em; padding: 8px 10px; box-shadow: none !important; }
        .badge-need-assign { background-color: #fef3c7; color: #92400e; border: 1px solid #fcd34d; font-weight: 600; }
        .badge-in-progress { background-color: #dbeafe; color: #1e40af; border: 1px solid #93c5fd; font-weight: 600; }
        .badge-completed { background-color: #dcfce7; color: #166534; border: 1px solid #86efac; font-weight: 600; }
        .badge-urgent { background-color: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; font-weight: 700; }
        .badge-client-priority { background-color: #ffedd5; color: #9a3412; border: 1px solid #fdba74; font-weight: 600; }
        .stat-pill {
            background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; padding: 10px 14px;
            display: flex; align-items: center; justify-content: space-between; box-shadow: 0 1px 2px rgba(0,0,0,0.04);
        }
    </style>
</head>
<body>
<div class="client-main-wrap">
    <div class="page-title-container">
        <div>
            <h5 class="mb-0"><i class="fas fa-exclamation-circle me-2"></i>Jobs &rarr; Priority Files (Client Priority)</h5>
            <small class="opacity-75">All teams' high-priority (Client Priority) and Urgent files from CE, LE, TS, QC, and AP are displayed here automatically.</small>
        </div>
        <div class="d-flex gap-2 align-items-center">
            <a href="client_data.php" class="btn btn-light btn-sm"><i class="fas fa-users me-1"></i> Client Data</a>
            <a href="client_status.php" class="btn btn-info btn-sm text-white"><i class="fas fa-tasks me-1"></i> Client Status</a>
            <?php if (count($rows) > 0): ?>
            <button type="button" class="btn btn-success btn-sm" onclick="exportPriorityExcel()">
                <i class="fas fa-file-excel me-1"></i> Export Excel
            </button>
            <?php endif; ?>
        </div>
    </div>

    <!-- Filters -->
    <div class="card mb-3 shadow-sm">
        <div class="card-body py-3">
            <form method="get" class="row g-2 align-items-end">
                <div class="col-md-2">
                    <label class="form-label small mb-1 fw-semibold">Client</label>
                    <select name="client" class="form-select form-select-sm">
                        <option value="">All Clients</option>
                        <?php foreach ($client_options as $cname): ?>
                            <option value="<?= h($cname) ?>" <?= $filter_client === $cname ? 'selected' : '' ?>><?= h($cname) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1 fw-semibold">Department</label>
                    <select name="dept" class="form-select form-select-sm">
                        <option value="">All Departments</option>
                        <?php foreach (['CE', 'LE', 'TS', 'QC', 'AP'] as $d): ?>
                            <option value="<?= $d ?>" <?= $filter_dept === $d ? 'selected' : '' ?>><?= $d ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1 fw-semibold">Priority</label>
                    <select name="priority" class="form-select form-select-sm">
                        <option value="">All Priorities</option>
                        <option value="Urgent" <?= $filter_priority === 'Urgent' ? 'selected' : '' ?>>Urgent</option>
                        <option value="Client Priority" <?= $filter_priority === 'Client Priority' ? 'selected' : '' ?>>Client Priority</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1 fw-semibold">Status</label>
                    <select name="status" class="form-select form-select-sm">
                        <option value="">All Status</option>
                        <?php foreach (['Need Assign', 'In progress', 'Completed'] as $st): ?>
                            <option value="<?= $st ?>" <?= $filter_status === $st ? 'selected' : '' ?>><?= $st ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1 fw-semibold">Quick Search</label>
                    <input type="text" id="quickSearch" class="form-control form-control-sm" placeholder="Filter table..." oninput="filterRowsLive()">
                </div>
                <div class="col-md-2 d-flex gap-1">
                    <button type="submit" class="btn btn-primary btn-sm flex-grow-1 text-nowrap"><i class="fas fa-filter me-1"></i> Apply Filters</button>
                    <a href="client_priority.php" class="btn btn-outline-secondary btn-sm text-nowrap" title="Reset"><i class="fas fa-undo"></i></a>
                </div>
            </form>
        </div>
    </div>

    <!-- Priority Files Table -->
    <div class="card shadow-sm">
        <div class="card-header bg-white fw-bold py-2 d-flex justify-content-between align-items-center">
            <span><i class="fas fa-flag text-danger me-1"></i> Priority Files</span>
            <span class="badge bg-secondary">Showing: <?= count($rows) ?></span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive" style="max-height: 620px;">
                <table id="clientPriorityTable" class="table table-bordered table-hover priority-table mb-0">
                    <thead class="sticky-top">
                        <tr>
                            <th style="width: 55px;" class="text-center">#</th>
                            <th>Client</th>
                            <th>Issue</th>
                            <th class="col-articles">Articles</th>
                            <th class="text-center">Department</th>
                            <th class="text-center">Priority</th>
                            <th class="text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($rows)): ?>
                        <tr>
                            <td colspan="7" class="text-center py-5 text-muted">
                                <i class="fas fa-check-circle fa-2x mb-2 d-block text-success opacity-50"></i>
                                No files currently marked as <strong>Client Priority</strong> or <strong>Urgent</strong> across CE, LE, TS, QC, or AP.
                            </td>
                        </tr>
                        <?php else: ?>
                            <?php foreach ($rows as $idx => $row):
                                $stBadge = $row['status'] === 'Completed' ? 'badge-completed' : ($row['status'] === 'Need Assign' ? 'badge-need-assign' : 'badge-in-progress');
                                $prBadge = $row['priority'] === 'Urgent' ? 'badge-urgent' : 'badge-client-priority';
                            ?>
                            <tr class="data-row">
                                <td class="text-center text-muted"><?= $idx + 1 ?></td>
                                <td class="fw-semibold" style="color: #0d6efd !important;"><?= h($row['client']) ?></td>
                                <td><?= h($row['issue']) ?></td>
                                <td class="col-articles"><?= h($row['articles']) ?></td>
                                <td class="text-center"><span class="badge bg-secondary"><?= h($row['department']) ?></span></td>
                                <td class="text-center"><span class="badge <?= $prBadge ?>"><?= h($row['priority']) ?></span></td>
                                <td class="text-center">
                                    <span class="badge <?= $stBadge ?>" title="<?= h($row['raw_status']) ?>"><?= h($row['status']) ?></span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
function filterRowsLive() {
    const q = (document.getElementById('quickSearch')?.value || '').toLowerCase().trim();
    document.querySelectorAll('#clientPriorityTable tbody tr.data-row').forEach(tr => {
        const txt = tr.textContent.toLowerCase();
        tr.style.display = (!q || txt.includes(q)) ? '' : 'none';
    });
}

function exportPriorityExcel() {
    const tbl = document.getElementById('clientPriorityTable');
    if (!tbl) return;
    const tdStyle = 'border:1px solid #94a3b8;padding:4px 8px;font-family:Calibri,Arial,sans-serif;font-size:11pt;';
    let html = '<html xmlns:x="urn:schemas-microsoft-com:office:excel"><head><meta charset="UTF-8"></head><body><table>';
    Array.from(tbl.rows).forEach((row, rIdx) => {
        if (row.style.display === 'none') return;
        html += '<tr>';
        Array.from(row.cells).forEach(cell => {
            const bg = rIdx === 0 ? 'background:#0f4c81;color:#fff;font-weight:bold;' : '';
            html += `<td style="${tdStyle}${bg}">${cell.textContent.trim()}</td>`;
        });
        html += '</tr>';
    });
    html += '</table></body></html>';
    const blob = new Blob([html], { type: 'application/vnd.ms-excel' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = 'Client_Priority_<?= date('Y-m-d') ?>.xls';
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
}
</script>
</body>
</html>
