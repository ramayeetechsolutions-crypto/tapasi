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

// 7. TS / Pagination Client Summary (Completed TS files & pages, yearly basis)
$cur_year = (int)date('Y');
$r_ts = $mysqli->query("SELECT j.client_id,
        COUNT(*) AS articles,
        COALESCE(SUM(COALESCE(NULLIF(p.pages, 0), j.page_count, 0)), 0) AS pages
    FROM pag p
    JOIN jobs j ON j.job_id = p.job_id
    WHERE LOWER(TRIM(COALESCE(p.status,''))) LIKE '%completed%'
      AND YEAR(COALESCE(CASE WHEN YEAR(p.pag_date) > 0 THEN p.pag_date END, p.last_updated, j.job_date)) = $cur_year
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
            <small class="opacity-75">Yearly Client Status &amp; Pagination Summary (<?= $cur_year ?>)</small>
        </div>
        <button type="button" class="btn btn-success btn-sm" onclick="exportClientDataExcel()">
            <i class="fas fa-file-excel me-1"></i> Export Excel
        </button>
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
