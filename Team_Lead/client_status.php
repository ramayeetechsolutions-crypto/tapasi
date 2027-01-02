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

function normalizeClientJobStatus($raw_status, $dispatch_date = null) {
    if (!empty($dispatch_date) && $dispatch_date !== '0000-00-00') {
        return 'Completed';
    }
    $s = strtolower(trim((string)$raw_status));
    if ($s === '' || strpos($s, 'need') !== false || strpos($s, 'unassigned') !== false) {
        return 'Need to Assign';
    }
    if (strpos($s, 'completed') !== false || $s === 'done' || $s === 'le & le-qc done') {
        return 'Completed';
    }
    return 'In progress';
}

function firstNonEmptyStatus(...$vals) {
    foreach ($vals as $v) {
        $v = trim((string)$v);
        if ($v !== '') return $v;
    }
    return '-';
}

// Load active clients for dropdown
$clients = [];
$client_name_map = [];
$c_res = $mysqli->query("SELECT client_id, client_name, team_client_name FROM client_master WHERE status = 'Active' ORDER BY COALESCE(NULLIF(team_client_name,''), client_name) ASC");
if ($c_res) {
    while ($c = $c_res->fetch_assoc()) {
        $cid = (int)$c['client_id'];
        $display = trim((string)($c['team_client_name'] ?: $c['client_name']));
        $clients[$cid] = [
            'client_id' => $cid,
            'name' => $display,
            'raw_name' => trim((string)$c['client_name']),
            'team_name' => trim((string)($c['team_client_name'] ?? '')),
        ];
        if ($c['client_name'] !== '') {
            $client_name_map[strtolower(trim((string)$c['client_name']))] = $display;
        }
        if (!empty($c['team_client_name'])) {
            $client_name_map[strtolower(trim((string)$c['team_client_name']))] = $display;
        }
    }
    $c_res->free();
}

$selected_client = trim((string)($_GET['client'] ?? ''));
$filter_dept     = trim((string)($_GET['dept'] ?? ''));
$filter_status   = trim((string)($_GET['status'] ?? ''));

$all_rows = [];

// 1. CE department statuses
$ce_sql = "SELECT ce.id, ce.job_id, ce.client AS ce_client, ce.issue AS ce_issue, ce.articles AS ce_articles,
                  ce.status, ce.last_updated, ce.created_at,
                  j.journal, j.issue AS job_issue, j.journal_issue, j.article AS job_article, j.mail_subject,
                  jm.job_name AS process_name,
                  c.client_name, c.team_client_name
           FROM ce
           LEFT JOIN jobs j ON j.job_id = ce.job_id
           LEFT JOIN job_master jm ON jm.job_id = j.process_id
           LEFT JOIN client_master c ON c.client_id = j.client_id";
if ($res = $mysqli->query($ce_sql)) {
    while ($r = $res->fetch_assoc()) {
        $cname = firstNonEmptyStatus($r['team_client_name'], $r['client_name'], $r['ce_client'], 'N/A');
        $all_rows[] = [
            'client' => $cname,
            'issue' => firstNonEmptyStatus($r['journal_issue'], $r['job_issue'], $r['journal'], $r['ce_issue'], $r['mail_subject']),
            'articles' => firstNonEmptyStatus($r['job_article'], $r['ce_articles']),
            'department' => 'CE',
            'process' => trim((string)($r['process_name'] ?? '')),
            'status' => normalizeClientJobStatus($r['status']),
            'raw_status' => trim((string)$r['status']),
            'updated' => (string)($r['last_updated'] ?: $r['created_at'] ?: ''),
        ];
    }
    $res->free();
}

// 2. LE department statuses
$le_sql = "SELECT le.id, le.job_id, le.client AS le_client, le.issue AS le_issue, le.articles AS le_articles,
                  le.status, le.last_updated, le.created_at,
                  j.journal, j.issue AS job_issue, j.journal_issue, j.article AS job_article, j.mail_subject,
                  jm.job_name AS process_name,
                  c.client_name, c.team_client_name
           FROM le
           LEFT JOIN jobs j ON j.job_id = le.job_id
           LEFT JOIN job_master jm ON jm.job_id = j.process_id
           LEFT JOIN client_master c ON c.client_id = j.client_id";
if ($res = $mysqli->query($le_sql)) {
    while ($r = $res->fetch_assoc()) {
        $cname = firstNonEmptyStatus($r['team_client_name'], $r['client_name'], $r['le_client'], 'N/A');
        $all_rows[] = [
            'client' => $cname,
            'issue' => firstNonEmptyStatus($r['journal_issue'], $r['job_issue'], $r['journal'], $r['le_issue'], $r['mail_subject']),
            'articles' => firstNonEmptyStatus($r['job_article'], $r['le_articles']),
            'department' => 'LE',
            'process' => trim((string)($r['process_name'] ?? '')),
            'status' => normalizeClientJobStatus($r['status']),
            'raw_status' => trim((string)$r['status']),
            'updated' => (string)($r['last_updated'] ?: $r['created_at'] ?: ''),
        ];
    }
    $res->free();
}

// 3. TS (pag) department statuses
$pag_sql = "SELECT p.id, p.job_id, p.client AS pag_client, p.issue AS pag_issue, p.articles AS pag_articles,
                   p.status, p.last_updated, p.created_at,
                   j.journal, j.issue AS job_issue, j.journal_issue, j.article AS job_article, j.mail_subject,
                   jm.job_name AS process_name,
                   c.client_name, c.team_client_name
            FROM pag p
            LEFT JOIN jobs j ON j.job_id = p.job_id
            LEFT JOIN job_master jm ON jm.job_id = j.process_id
            LEFT JOIN client_master c ON c.client_id = j.client_id";
if ($res = $mysqli->query($pag_sql)) {
    while ($r = $res->fetch_assoc()) {
        $cname = firstNonEmptyStatus($r['team_client_name'], $r['client_name'], $r['pag_client'], 'N/A');
        $all_rows[] = [
            'client' => $cname,
            'issue' => firstNonEmptyStatus($r['journal_issue'], $r['job_issue'], $r['journal'], $r['pag_issue'], $r['mail_subject']),
            'articles' => firstNonEmptyStatus($r['job_article'], $r['pag_articles']),
            'department' => 'TS',
            'process' => trim((string)($r['process_name'] ?? '')),
            'status' => normalizeClientJobStatus($r['status']),
            'raw_status' => trim((string)$r['status']),
            'updated' => (string)($r['last_updated'] ?: $r['created_at'] ?: ''),
        ];
    }
    $res->free();
}

// 4. QC department statuses
$qc_sql = "SELECT q.id, q.job_id, q.client AS qc_client, q.journal_issue AS qc_issue, q.article AS qc_article,
                  q.status, q.dispatch_date, q.last_updated, q.created_at,
                  j.journal, j.issue AS job_issue, j.journal_issue, j.article AS job_article, j.mail_subject,
                  jm.job_name AS process_name,
                  c.client_name, c.team_client_name
           FROM qc q
           LEFT JOIN jobs j ON j.job_id = q.job_id
           LEFT JOIN job_master jm ON jm.job_id = j.process_id
           LEFT JOIN client_master c ON c.client_id = j.client_id";
if ($res = $mysqli->query($qc_sql)) {
    while ($r = $res->fetch_assoc()) {
        $cname = firstNonEmptyStatus($r['team_client_name'], $r['client_name'], $r['qc_client'], 'N/A');
        $all_rows[] = [
            'client' => $cname,
            'issue' => firstNonEmptyStatus($r['journal_issue'], $r['job_issue'], $r['journal'], $r['qc_issue'], $r['mail_subject']),
            'articles' => firstNonEmptyStatus($r['job_article'], $r['qc_article']),
            'department' => 'QC',
            'process' => trim((string)($r['process_name'] ?? '')),
            'status' => normalizeClientJobStatus($r['status'], $r['dispatch_date']),
            'raw_status' => trim((string)$r['status']),
            'updated' => (string)($r['last_updated'] ?: $r['created_at'] ?: ''),
        ];
    }
    $res->free();
}

// 5. QC CRX department statuses
$qcrx_sql = "SELECT q.id, q.job_id, q.client AS qc_client, q.journal_issue AS qc_issue, q.article AS qc_article,
                    q.status, q.dispatch_date, q.last_updated, q.created_at,
                    j.journal, j.issue AS job_issue, j.journal_issue, j.article AS job_article, j.mail_subject,
                    jm.job_name AS process_name,
                    c.client_name, c.team_client_name
             FROM qc_crx q
             LEFT JOIN jobs j ON j.job_id = q.job_id
             LEFT JOIN job_master jm ON jm.job_id = j.process_id
             LEFT JOIN client_master c ON c.client_id = j.client_id";
if ($res = $mysqli->query($qcrx_sql)) {
    while ($r = $res->fetch_assoc()) {
        $cname = firstNonEmptyStatus($r['team_client_name'], $r['client_name'], $r['qc_client'], 'N/A');
        $all_rows[] = [
            'client' => $cname,
            'issue' => firstNonEmptyStatus($r['journal_issue'], $r['job_issue'], $r['journal'], $r['qc_issue'], $r['mail_subject']),
            'articles' => firstNonEmptyStatus($r['job_article'], $r['qc_article']),
            'department' => 'QC',
            'process' => trim((string)($r['process_name'] ?? '')),
            'status' => normalizeClientJobStatus($r['status'], $r['dispatch_date']),
            'raw_status' => trim((string)$r['status']),
            'updated' => (string)($r['last_updated'] ?: $r['created_at'] ?: ''),
        ];
    }
    $res->free();
}

// 6. AP department statuses
$ap_sql = "SELECT a.id, a.job_id, a.client AS ap_client, a.mail_subject, a.articles,
                  a.status, a.dispatch_date, a.last_updated, a.created_at,
                  c.client_name, c.team_client_name
           FROM ap_assign a
           LEFT JOIN jobs j ON j.job_id = a.job_id
           LEFT JOIN client_master c ON c.client_id = j.client_id";
if ($res = $mysqli->query($ap_sql)) {
    while ($r = $res->fetch_assoc()) {
        $raw_ap_client = trim((string)($r['ap_client'] ?? ''));
        $mapped_ap = $raw_ap_client !== '' ? ($client_name_map[strtolower($raw_ap_client)] ?? $raw_ap_client) : '';
        $cname = firstNonEmptyStatus($r['team_client_name'], $r['client_name'], $mapped_ap, 'N/A');
        $all_rows[] = [
            'client' => $cname,
            'issue' => firstNonEmptyStatus($r['mail_subject']),
            'articles' => firstNonEmptyStatus($r['articles']),
            'department' => 'AP',
            'process' => 'AP',
            'status' => normalizeClientJobStatus($r['status'], $r['dispatch_date']),
            'raw_status' => trim((string)$r['status']),
            'updated' => (string)($r['last_updated'] ?: $r['created_at'] ?: ''),
        ];
    }
    $res->free();
}

// 7. Jobs not yet entered into CE/LE/TS/QC
$unstarted_sql = "SELECT j.job_id, j.job_date, j.journal, j.issue AS job_issue, j.journal_issue, j.article, j.mail_subject, j.dispatch_date,
                         jm.job_name AS process_name,
                         c.client_name, c.team_client_name
                  FROM jobs j
                  LEFT JOIN job_master jm ON jm.job_id = j.process_id
                  LEFT JOIN client_master c ON c.client_id = j.client_id
                  LEFT JOIN ce ON ce.job_id = j.job_id
                  LEFT JOIN le ON le.job_id = j.job_id
                  LEFT JOIN pag ON pag.job_id = j.job_id
                  LEFT JOIN qc ON qc.job_id = j.job_id
                  WHERE ce.id IS NULL AND le.id IS NULL AND pag.id IS NULL AND qc.id IS NULL";
if ($res = $mysqli->query($unstarted_sql)) {
    while ($r = $res->fetch_assoc()) {
        $cname = firstNonEmptyStatus($r['team_client_name'], $r['client_name'], 'N/A');
        $all_rows[] = [
            'client' => $cname,
            'issue' => firstNonEmptyStatus($r['journal_issue'], $r['job_issue'], $r['journal'], $r['mail_subject']),
            'articles' => firstNonEmptyStatus($r['article']),
            'department' => 'Jobs',
            'process' => trim((string)($r['process_name'] ?? '')),
            'status' => normalizeClientJobStatus('Need to Assign', $r['dispatch_date']),
            'raw_status' => (!empty($r['dispatch_date']) && $r['dispatch_date'] !== '0000-00-00') ? 'Dispatched' : 'Need to Assign',
            'updated' => (string)($r['job_date'] ?? ''),
        ];
    }
    $res->free();
}

// Sort: Need to Assign -> In progress -> Completed, then newest updated first
$status_order = ['Need to Assign' => 1, 'In progress' => 2, 'Completed' => 3];
usort($all_rows, function ($a, $b) use ($status_order) {
    $sa = $status_order[$a['status']] ?? 9;
    $sb = $status_order[$b['status']] ?? 9;
    if ($sa !== $sb) return $sa <=> $sb;
    return strcmp($b['updated'], $a['updated']);
});

// Build client dropdown options from active clients + actual rows
$client_options = [];
foreach ($clients as $c) {
    $client_options[$c['name']] = $c['name'];
}
foreach ($all_rows as $r) {
    if ($r['client'] !== '' && $r['client'] !== 'N/A') {
        $client_options[$r['client']] = $r['client'];
    }
}
natcasesort($client_options);

// Apply filters and compute counts
$rows = [];
$counts = ['total' => 0, 'Need to Assign' => 0, 'In progress' => 0, 'Completed' => 0];
foreach ($all_rows as $row) {
    if ($selected_client !== '' && strcasecmp($row['client'], $selected_client) !== 0) continue;
    if ($filter_dept !== '' && $row['department'] !== $filter_dept) continue;

    $counts['total']++;
    if (isset($counts[$row['status']])) {
        $counts[$row['status']]++;
    }

    if ($filter_status !== '' && $row['status'] !== $filter_status) continue;
    $rows[] = $row;
}
?>
<?php require 'header.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Client Status</title>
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
        .status-table { border-collapse: separate !important; border-spacing: 0 !important; table-layout: fixed; width: 100%; }
        .status-table th, .status-table td { font-size: 12.5px; padding: 6px 10px; vertical-align: middle; border-color: #dee2e6 !important; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .status-table thead th { background-color: #5e6b77 !important; color: #fff !important; border-color: #dee2e6 !important; text-transform: uppercase; font-weight: 600; letter-spacing: 0.025em; padding: 8px 10px; box-shadow: none !important; }
        .badge-need-assign { background-color: #fef3c7; color: #92400e; border: 1px solid #fcd34d; font-weight: 600; }
        .badge-in-progress { background-color: #dbeafe; color: #1e40af; border: 1px solid #93c5fd; font-weight: 600; }
        .badge-completed { background-color: #dcfce7; color: #166534; border: 1px solid #86efac; font-weight: 600; }
        .stat-pill {
            background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; padding: 10px 16px;
            display: flex; align-items: center; justify-content: space-between; box-shadow: 0 1px 2px rgba(0,0,0,0.04);
        }
    </style>
</head>
<body>
<div class="client-main-wrap">
    <div class="page-title-container">
        <div>
            <h5 class="mb-0"><i class="fas fa-tasks me-2"></i>Jobs &rarr; Client Status</h5>
            <small class="opacity-75">Department-wise status tracker across CE, LE, TS, QC, and AP. Filter by client, department, or status.</small>
        </div>
        <div class="d-flex gap-2 align-items-center">
            <a href="client_data.php" class="btn btn-light btn-sm"><i class="fas fa-users me-1"></i> Client Data</a>
            <a href="client_priority.php" class="btn btn-warning btn-sm"><i class="fas fa-exclamation-circle me-1"></i> Client Priority</a>
            <?php if (count($rows) > 0): ?>
            <button type="button" class="btn btn-success btn-sm" onclick="exportClientStatusExcel()">
                <i class="fas fa-file-excel me-1"></i> Download Excel
            </button>
            <?php endif; ?>
        </div>
    </div>

    <!-- Filter Card -->
    <div class="card mb-3 shadow-sm">
        <div class="card-body py-3">
            <form method="get" id="clientStatusForm" class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label class="form-label small mb-1 fw-semibold text-danger">Filter: Client</label>
                    <select name="client" id="clientSelect" class="form-select form-select-sm">
                        <option value="">All Clients</option>
                        <?php foreach ($client_options as $cname): ?>
                            <option value="<?= h($cname) ?>" <?= strcasecmp($selected_client, $cname) === 0 ? 'selected' : '' ?>><?= h($cname) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1 fw-semibold">Department</label>
                    <select name="dept" class="form-select form-select-sm">
                        <option value="">All Departments</option>
                        <?php foreach (['CE', 'LE', 'TS', 'QC', 'AP', 'Jobs'] as $d): ?>
                            <option value="<?= $d ?>" <?= $filter_dept === $d ? 'selected' : '' ?>><?= $d ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1 fw-semibold">Status</label>
                    <select name="status" class="form-select form-select-sm">
                        <option value="">All Status</option>
                        <?php foreach (['Need to Assign', 'In progress', 'Completed'] as $st): ?>
                            <option value="<?= $st ?>" <?= $filter_status === $st ? 'selected' : '' ?>><?= $st ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small mb-1 fw-semibold">Quick Search (Client / Issue / Article)</label>
                    <input type="text" id="quickSearch" class="form-control form-control-sm" placeholder="Type to filter rows..." oninput="filterRowsLive()">
                </div>
                <div class="col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm flex-grow-1"><i class="fas fa-filter me-1"></i> Apply Filters</button>
                    <a href="client_status.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-undo me-1"></i> Reset</a>
                </div>
            </form>
        </div>
    </div>

    <!-- Results Table -->
    <div class="card shadow-sm">
        <div class="card-header bg-white fw-bold py-2 d-flex justify-content-between align-items-center">
            <span>
                <i class="fas fa-list-alt me-1 text-primary"></i>
                <?= $selected_client !== '' ? 'Client Status: ' . h($selected_client) : 'All Clients — Department-wise Status' ?>
            </span>
            <span class="badge bg-secondary">Showing: <?= count($rows) ?></span>
        </div>
        <div class="card-body p-0">
            <div style="max-height: 620px; overflow-y: auto; overflow-x: hidden;">
                <table id="clientStatusDetailTable" class="table table-bordered table-hover status-table mb-0">
                    <thead class="sticky-top">
                        <tr>
                            <th style="width: 48px;" class="text-center">#</th>
                            <th style="width: 190px;">Client</th>
                            <th style="width: 220px;">Issue</th>
                            <th style="width: 220px;">Articles</th>
                            <th style="width: 110px;" class="text-center">Department</th>
                            <th style="width: 115px;" class="text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($rows)): ?>
                        <tr>
                            <td colspan="6" class="text-center py-4 text-muted">
                                No jobs found for the selected filters.
                            </td>
                        </tr>
                        <?php else: ?>
                            <?php foreach ($rows as $idx => $row):
                                $badgeClass = $row['status'] === 'Completed' ? 'badge-completed' : ($row['status'] === 'Need to Assign' ? 'badge-need-assign' : 'badge-in-progress');
                            ?>
                            <tr class="data-row">
                                <td class="text-center text-muted"><?= $idx + 1 ?></td>
                                <td class="fw-semibold" style="color: #0d6efd !important;"><?= h($row['client']) ?></td>
                                <td><?= h($row['issue']) ?></td>
                                <td><?= h($row['articles']) ?></td>
                                <td class="text-center">
                                    <span class="badge bg-secondary"><?= h($row['department']) ?></span>
                                    <?php if ($row['process'] !== '' && $row['process'] !== $row['department']): ?>
                                        <small class="text-muted d-block" style="font-size: 10px;"><?= h($row['process']) ?></small>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <span class="badge <?= $badgeClass ?>" title="<?= h($row['raw_status']) ?>"><?= h($row['status']) ?></span>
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
    document.querySelectorAll('#clientStatusDetailTable tbody tr.data-row').forEach(tr => {
        const txt = tr.textContent.toLowerCase();
        tr.style.display = (!q || txt.includes(q)) ? '' : 'none';
    });
}

function exportClientStatusExcel() {
    const tbl = document.getElementById('clientStatusDetailTable');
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
    a.download = 'Client_Status_<?= date('Y-m-d') ?>.xls';
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
}
</script>
</body>
</html>
