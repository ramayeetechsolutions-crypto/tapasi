<?php
require 'db.php';
session_start();

function h($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES);
}

$current_user = $_SESSION['username'] ?? '';
if (!$current_user) {
    echo "<div class='alert alert-danger'>Session expired. Please log in again.</div>";
    exit;
}

// Summary-style filter parameters
$start_date   = trim($_GET['start_date'] ?? '');
$end_date     = trim($_GET['end_date'] ?? '');
$filter_week  = trim($_GET['week'] ?? '');
$filter_month = trim($_GET['month'] ?? '');
$filter_year  = trim($_GET['year'] ?? '');

if ($start_date !== '' && $end_date !== '') {
    $range_start = $start_date;
    $range_end   = $end_date;
} elseif ($filter_week !== '' && preg_match('/^(\d{4})-W(\d{2})$/', $filter_week, $m)) {
    $dto = new DateTime();
    $dto->setISODate((int)$m[1], (int)$m[2]);
    $range_start = $dto->format('Y-m-d');
    $dto->modify('+6 days');
    $range_end   = $dto->format('Y-m-d');
} elseif ($filter_month !== '' && ctype_digit($filter_month)) {
    $yr = ($filter_year !== '' && ctype_digit($filter_year)) ? (int)$filter_year : (int)date('Y');
    $mo = max(1, min(12, (int)$filter_month));
    $range_start = sprintf('%04d-%02d-01', $yr, $mo);
    $range_end   = date('Y-m-t', strtotime($range_start));
} elseif ($filter_year !== '' && ctype_digit($filter_year)) {
    $yr = (int)$filter_year;
    $range_start = sprintf('%04d-01-01', $yr);
    $range_end   = sprintf('%04d-12-31', $yr);
} else {
    $filter_year = date('Y');
    $range_start = sprintf('%04d-01-01', (int)$filter_year);
    $range_end   = sprintf('%04d-12-31', (int)$filter_year);
}

if (strtotime($range_end) < strtotime($range_start)) {
    $tmp = $range_start;
    $range_start = $range_end;
    $range_end = $tmp;
}

$cur_yr = (int)date('Y');
$week_options = [];
for ($w = 1; $w <= 53; $w++) {
    $val = sprintf('%04d-W%02d', $cur_yr, $w);
    $dto = new DateTime();
    $dto->setISODate($cur_yr, $w);
    $week_options[$val] = "Week $w (" . $dto->format('d-m-Y') . ")";
}
$rs_esc = $mysqli->real_escape_string($range_start);
$re_esc = $mysqli->real_escape_string($range_end);

// 1. Load all active clients from Sales Client Master
$clients = [];
$client_name_map = [];
$c_res = $mysqli->query("SELECT client_id, client_name, team_client_name FROM client_master WHERE status = 'Active' ORDER BY client_name ASC");
if ($c_res) {
    while ($c = $c_res->fetch_assoc()) {
        $cid = (int)$c['client_id'];
        $display_name = trim((string)($c['team_client_name'] ?: $c['client_name']));
        $clients[$cid] = [
            'client_id' => $cid,
            'name' => $display_name,
            'raw_name' => trim((string)$c['client_name']),
            'completed' => 0,
            'in_ce' => 0,
            'in_le' => 0,
            'in_pag' => 0,
            'in_ap' => 0,
            'ts_articles' => 0,
            'ts_pages' => 0,
        ];
        $client_name_map[strtolower(trim((string)$c['client_name']))] = $cid;
        if (!empty($c['team_client_name'])) {
            $client_name_map[strtolower(trim((string)$c['team_client_name']))] = $cid;
        }
    }
    $c_res->free();
}

// 2. Completed count from Input Output Sheet logic (per client_id)
$comp_sql = "SELECT j.client_id, COUNT(*) AS cnt
    FROM jobs j
    JOIN job_master jm ON j.process_id = jm.job_id
    LEFT JOIN ce ON ce.job_id = j.job_id
    LEFT JOIN le ON le.job_id = j.job_id
    LEFT JOIN pag ON pag.job_id = j.job_id
    LEFT JOIN qc ON qc.job_id = j.job_id
    WHERE (
        (UPPER(REPLACE(jm.job_name, ' ', '')) IN ('CE', 'CE+XML')
         AND LOWER(TRIM(COALESCE(le.status,''))) LIKE '%completed%'
         AND le.status_button = 'Moved')
        OR (UPPER(REPLACE(jm.job_name, ' ', '')) NOT IN ('CE', 'CE+XML')
            AND (
                LOWER(TRIM(COALESCE(qc.status,''))) LIKE '%completed%'
                OR (qc.dispatch_date IS NOT NULL AND YEAR(qc.dispatch_date) > 0)
                OR (j.dispatch_date IS NOT NULL AND YEAR(j.dispatch_date) > 0)
            ))
    )
      AND DATE(COALESCE(
          CASE WHEN YEAR(qc.dispatch_date) > 0 THEN qc.dispatch_date END,
          CASE WHEN YEAR(j.dispatch_date) > 0 THEN j.dispatch_date END,
          le.last_updated,
          j.job_date
      )) BETWEEN '$rs_esc' AND '$re_esc'
    GROUP BY j.client_id";
$r_comp = $mysqli->query($comp_sql);
if ($r_comp) {
    while ($r = $r_comp->fetch_assoc()) {
        $cid = (int)$r['client_id'];
        if (isset($clients[$cid])) {
            $clients[$cid]['completed'] = (int)$r['cnt'];
        }
    }
    $r_comp->free();
}

// 3. In CE (not completed / in progress)
$r_ce = $mysqli->query("SELECT j.client_id, COUNT(*) AS cnt
    FROM ce c
    JOIN jobs j ON j.job_id = c.job_id
    WHERE LOWER(TRIM(COALESCE(c.status,''))) NOT LIKE '%completed%'
      AND LOWER(TRIM(COALESCE(c.status,''))) NOT LIKE '%done%'
      AND DATE(j.job_date) BETWEEN '$rs_esc' AND '$re_esc'
    GROUP BY j.client_id");
if ($r_ce) {
    while ($r = $r_ce->fetch_assoc()) {
        $cid = (int)$r['client_id'];
        if (isset($clients[$cid])) {
            $clients[$cid]['in_ce'] = (int)$r['cnt'];
        }
    }
    $r_ce->free();
}

// 4. In LE (not completed / in progress)
$r_le = $mysqli->query("SELECT j.client_id, COUNT(*) AS cnt
    FROM le l
    JOIN jobs j ON j.job_id = l.job_id
    WHERE LOWER(TRIM(COALESCE(l.status,''))) NOT LIKE '%completed%'
      AND LOWER(TRIM(COALESCE(l.status,''))) NOT LIKE '%done%'
      AND DATE(COALESCE(CASE WHEN YEAR(l.date) > 0 THEN l.date END, l.created_at, j.job_date)) BETWEEN '$rs_esc' AND '$re_esc'
    GROUP BY j.client_id");
if ($r_le) {
    while ($r = $r_le->fetch_assoc()) {
        $cid = (int)$r['client_id'];
        if (isset($clients[$cid])) {
            $clients[$cid]['in_le'] = (int)$r['cnt'];
        }
    }
    $r_le->free();
}

// 5. In PAG (not completed / in progress)
$r_pag = $mysqli->query("SELECT j.client_id, COUNT(*) AS cnt
    FROM pag p
    JOIN jobs j ON j.job_id = p.job_id
    WHERE LOWER(TRIM(COALESCE(p.status,''))) NOT LIKE '%completed%'
      AND LOWER(TRIM(COALESCE(p.status,''))) NOT LIKE '%done%'
      AND DATE(COALESCE(CASE WHEN YEAR(p.date) > 0 THEN p.date END, p.created_at, j.job_date)) BETWEEN '$rs_esc' AND '$re_esc'
    GROUP BY j.client_id");
if ($r_pag) {
    while ($r = $r_pag->fetch_assoc()) {
        $cid = (int)$r['client_id'];
        if (isset($clients[$cid])) {
            $clients[$cid]['in_pag'] = (int)$r['cnt'];
        }
    }
    $r_pag->free();
}

// 6. In AP (not completed / in progress)
$r_ap = $mysqli->query("SELECT COALESCE(NULLIF(j.client_id, 0), 0) AS cid, a.client AS ap_client, COUNT(*) AS cnt
    FROM ap_assign a
    LEFT JOIN jobs j ON j.job_id = a.job_id
    WHERE LOWER(TRIM(COALESCE(a.status,''))) NOT LIKE '%completed%'
      AND LOWER(TRIM(COALESCE(a.status,''))) NOT LIKE '%done%'
      AND DATE(COALESCE(CASE WHEN YEAR(a.date) > 0 THEN a.date END, a.created_at)) BETWEEN '$rs_esc' AND '$re_esc'
    GROUP BY cid, ap_client");
if ($r_ap) {
    while ($r = $r_ap->fetch_assoc()) {
        $cid = (int)$r['cid'];
        if ($cid === 0 && !empty($r['ap_client'])) {
            $key = strtolower(trim((string)$r['ap_client']));
            $cid = $client_name_map[$key] ?? 0;
        }
        if ($cid > 0 && isset($clients[$cid])) {
            $clients[$cid]['in_ap'] += (int)$r['cnt'];
        }
    }
    $r_ap->free();
}

// 7. TS / Pagination Client Summary (Completed TS files & pages)
$cur_year = (int)date('Y');
$r_ts = $mysqli->query("SELECT j.client_id,
        COUNT(*) AS articles,
        COALESCE(SUM(COALESCE(NULLIF(p.pages, 0), j.page_count, 0)), 0) AS pages
    FROM pag p
    JOIN jobs j ON j.job_id = p.job_id
    WHERE LOWER(TRIM(COALESCE(p.status,''))) LIKE '%completed%'
      AND DATE(COALESCE(CASE WHEN YEAR(p.pag_date) > 0 THEN p.pag_date END, p.last_updated, j.job_date)) BETWEEN '$rs_esc' AND '$re_esc'
    GROUP BY j.client_id");
if ($r_ts) {
    while ($r = $r_ts->fetch_assoc()) {
        $cid = (int)$r['client_id'];
        if (isset($clients[$cid])) {
            $clients[$cid]['ts_articles'] = (int)$r['articles'];
            $clients[$cid]['ts_pages']    = (int)$r['pages'];
        }
    }
    $r_ts->free();
}

// Compute Totals
$totals = [
    'completed' => 0, 'in_ce' => 0, 'in_le' => 0, 'in_pag' => 0, 'in_ap' => 0,
    'ts_articles' => 0, 'ts_pages' => 0,
];
foreach ($clients as $c) {
    foreach ($totals as $k => $v) {
        $totals[$k] += $c[$k];
    }
}
?>
<?php require 'header.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Client Data</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background-color: #f8fafc; font-size: 13px; }
        .page-title-container {
            background-color: #6c757d; color: #fff; padding: 12px 20px; border-radius: 10px;
            margin-bottom: 16px; display: flex; align-items: center; justify-content: space-between;
        }
        .client-table th, .client-table td { font-size: 12px; padding: 6px 10px; vertical-align: middle; }
        .row-total { background-color: #eef2ff !important; font-weight: 700; }
    </style>
</head>
<body>
<div class="container-fluid px-3 py-3">
    <div class="page-title-container">
        <div>
            <h5 class="mb-0"><i class="fas fa-users me-2"></i>Client Data</h5>
            <small class="opacity-75">Range: <?= h(date('d-m-Y', strtotime($range_start))) ?> to <?= h(date('d-m-Y', strtotime($range_end))) ?></small>
        </div>
        <button type="button" class="btn btn-success btn-sm" onclick="exportClientDataExcel()">
            <i class="fas fa-file-excel me-1"></i> Export Excel
        </button>
    </div>

    <!-- Summary-Style Filter Bar -->
    <div class="card mb-3 shadow-sm">
        <div class="card-body py-3">
            <form method="get" class="row g-2 align-items-end">
                <div class="col-md-2">
                    <label class="form-label small mb-1 fw-semibold">Start Date</label>
                    <input type="date" name="start_date" value="<?= h($start_date) ?>" class="form-control form-control-sm">
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1 fw-semibold">End Date</label>
                    <input type="date" name="end_date" value="<?= h($end_date) ?>" class="form-control form-control-sm">
                </div>
                <div class="col-md-3">
                    <label class="form-label small mb-1 fw-semibold">Select Week</label>
                    <select name="week" class="form-select form-select-sm">
                        <option value="">Select Week</option>
                        <?php foreach ($week_options as $wk_val => $wk_lbl): ?>
                            <option value="<?= h($wk_val) ?>" <?= $filter_week === $wk_val ? 'selected' : '' ?>><?= h($wk_lbl) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1 fw-semibold">Select Month</label>
                    <select name="month" class="form-select form-select-sm">
                        <option value="">Select Month</option>
                        <?php for ($m = 1; $m <= 12; $m++): ?>
                            <option value="<?= $m ?>" <?= ((string)$filter_month === (string)$m) ? 'selected' : '' ?>><?= date('F', mktime(0, 0, 0, $m, 1)) ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
                <div class="col-md-1">
                    <label class="form-label small mb-1 fw-semibold">Select Year</label>
                    <select name="year" class="form-select form-select-sm">
                        <option value="">Year</option>
                        <?php for ($y = $cur_yr - 2; $y <= $cur_yr + 1; $y++): ?>
                            <option value="<?= $y ?>" <?= ((string)$filter_year === (string)$y) ? 'selected' : '' ?>><?= $y ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
                <div class="col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm flex-grow-1"><i class="fas fa-filter me-1"></i> Apply Filters</button>
                    <a href="client_data.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-undo me-1"></i> Reset</a>
                </div>
            </form>
        </div>
    </div>

    <div class="row g-3">
        <!-- Left: Client Status Summary -->
        <div class="col-lg-8">
            <div class="card shadow-sm">
                <div class="card-header bg-white fw-bold py-2 d-flex justify-content-between align-items-center">
                    <span><i class="fas fa-building me-1 text-primary"></i> Client Status Summary (<?= date('d-M-Y') ?>)</span>
                    <span class="badge bg-secondary">Clients: <?= count($clients) ?></span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive" style="max-height: 650px;">
                        <table id="clientStatusTable" class="table table-bordered table-hover client-table mb-0">
                            <thead class="table-dark sticky-top">
                                <tr>
                                    <th>Clients</th>
                                    <th class="text-center">Completed</th>
                                    <th class="text-center">In CE</th>
                                    <th class="text-center">In LE</th>
                                    <th class="text-center">In PAG</th>
                                    <th class="text-center">In AP</th>
                                </tr>
                                <tr class="row-total text-dark">
                                    <td>Total</td>
                                    <td class="text-center"><?= number_format($totals['completed']) ?></td>
                                    <td class="text-center"><?= number_format($totals['in_ce']) ?></td>
                                    <td class="text-center"><?= number_format($totals['in_le']) ?></td>
                                    <td class="text-center"><?= number_format($totals['in_pag']) ?></td>
                                    <td class="text-center"><?= number_format($totals['in_ap']) ?></td>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($clients as $c): ?>
                                <tr>
                                    <td class="fw-semibold"><?= h($c['name']) ?></td>
                                    <td class="text-center"><?= $c['completed'] ?></td>
                                    <td class="text-center"><?= $c['in_ce'] ?></td>
                                    <td class="text-center"><?= $c['in_le'] ?></td>
                                    <td class="text-center"><?= $c['in_pag'] ?></td>
                                    <td class="text-center"><?= $c['in_ap'] ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Right: TS / Pagination Client Summary -->
        <div class="col-lg-4">
            <div class="card shadow-sm">
                <div class="card-header bg-white fw-bold py-2">
                    <i class="fas fa-file-alt me-1 text-success"></i> TS / Pagination Client Summary
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive" style="max-height: 650px;">
                        <table id="clientPagTable" class="table table-bordered table-hover client-table mb-0">
                            <thead class="table-dark sticky-top">
                                <tr>
                                    <th>Client</th>
                                    <th class="text-center">Articles</th>
                                    <th class="text-center">Pages</th>
                                </tr>
                                <tr class="row-total text-dark">
                                    <td>Total</td>
                                    <td class="text-center"><?= number_format($totals['ts_articles']) ?></td>
                                    <td class="text-center"><?= number_format($totals['ts_pages']) ?></td>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($clients as $c): ?>
                                <tr>
                                    <td class="fw-semibold"><?= h($c['name']) ?></td>
                                    <td class="text-center"><?= $c['ts_articles'] ?></td>
                                    <td class="text-center"><?= number_format($c['ts_pages']) ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function exportClientDataExcel() {
    const t1 = document.getElementById('clientStatusTable');
    const t2 = document.getElementById('clientPagTable');
    const tdStyle = 'border:1px solid #94a3b8;padding:4px 8px;font-family:Calibri,Arial,sans-serif;font-size:11pt;';
    const maxRows = Math.max(t1.rows.length, t2.rows.length);

    let html = '<html xmlns:x="urn:schemas-microsoft-com:office:excel"><head><meta charset="UTF-8"></head><body><table>';
    html += `<tr><td colspan="6" style="${tdStyle}background:#334155;color:#fff;font-weight:bold;text-align:center;">Client Status Summary (${<?= json_encode(date('d-M-Y')) ?>})</td><td></td><td colspan="3" style="${tdStyle}background:#334155;color:#fff;font-weight:bold;text-align:center;">TS / Pagination Client Summary (<?= $cur_year ?>)</td></tr>`;

    const renderRow = (row, colCount) => {
        if (!row) return `<td colspan="${colCount}"></td>`;
        const isHdr = row.parentElement.tagName === 'THEAD' && row.rowIndex === 0;
        const isTot = row.classList.contains('row-total');
        return Array.from(row.cells).map((c, idx) => {
            const bg = isHdr ? 'background:#475569;color:#fff;font-weight:bold;' : (isTot ? 'background:#eef2ff;color:#0f172a;font-weight:bold;' : '');
            const align = idx === 0 ? 'text-align:left;' : 'text-align:center;';
            return `<td style="${tdStyle}${bg}${align}">${c.textContent.trim()}</td>`;
        }).join('');
    };

    for (let i = 0; i < maxRows; i++) {
        html += `<tr>${renderRow(t1.rows[i], 6)}<td></td>${renderRow(t2.rows[i], 3)}</tr>`;
    }
    html += '</table></body></html>';

    const blob = new Blob([html], { type: 'application/vnd.ms-excel' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = 'Client_Data_<?= $cur_year ?>.xls';
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
}
</script>
</body>
</html>
