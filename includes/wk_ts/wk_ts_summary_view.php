<?php
require_once __DIR__ . '/wk_ts_layout.php';

$selMonth = trim((string)($_GET['month'] ?? ''));
if ($selMonth !== '' && !preg_match('/^\d{4}-\d{2}$/', $selMonth)) {
    $selMonth = '';
}
$todayIso = date('Y-m-d');

$allJobs = [];
if (isset($mysqli) && $mysqli instanceof mysqli) {
    $res = $mysqli->query("SELECT * FROM `wk_ts_jobs` ORDER BY rec_date DESC, id DESC");
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $allJobs[] = $r;
        }
    }
}

$summarizeArticle = function (array $r, string $todayIso): array {
    $tat = wk_ts_calc_tat_days($todayIso, (string)$r['rec_date'], (string)$r['rev_date']);
    $bucket = !empty($r['is_uploaded']) ? 'Uploaded' : (!empty($r['is_query']) ? 'Query' : ($r['stage_status'] ?: 'In Process'));
    return [
        'id'         => (int)$r['id'],
        'wk'         => (string)($r['wk_label'] ?? ''),
        'journal'    => (string)($r['journal'] ?? ''),
        'article_id' => (string)($r['article_id'] ?? ''),
        'wk_pe'      => (string)($r['wk_pe'] ?? ''),
        'rec_date'   => (string)($r['rec_date'] ?? ''),
        'rev_date'   => (string)($r['rev_date'] ?? ''),
        'tat'        => $tat === '' ? '—' : $tat . 'd',
        'remarks'    => (string)($r['remarks'] ?? ''),
        'status'     => $bucket,
    ];
};

// Collect dates & build (a) Input & Output Summary
$dateBuckets = [];
foreach ($allJobs as $job) {
    $rec = trim((string)($job['rec_date'] ?? ''));
    $upD = (!empty($job['is_uploaded']) && trim((string)($job['uploaded_dt'] ?? '')) !== '') ? trim((string)$job['uploaded_dt']) : '';
    if ($rec !== '' && ($selMonth === '' || strpos($rec, $selMonth) === 0)) {
        $dateBuckets[$rec] = $dateBuckets[$rec] ?? ['ip' => [], 'op' => [], 'queries' => []];
        $dateBuckets[$rec]['ip'][] = $summarizeArticle($job, $todayIso);
        if (!empty($job['is_query'])) {
            $dateBuckets[$rec]['queries'][] = $summarizeArticle($job, $todayIso);
        }
    }
    if ($upD !== '' && ($selMonth === '' || strpos($upD, $selMonth) === 0)) {
        $dateBuckets[$upD] = $dateBuckets[$upD] ?? ['ip' => [], 'op' => [], 'queries' => []];
        $dateBuckets[$upD]['op'][] = $summarizeArticle($job, $todayIso);
    }
}

ksort($dateBuckets); // ascending for running in-hand calculation
$datesAsc = array_keys($dateBuckets);
$firstDate = $datesAsc[0] ?? '';

// Opening Balance: active jobs received strictly before the earliest shown date
$openingItems = [];
foreach ($allJobs as $job) {
    if (!empty($job['is_query']) || !empty($job['is_uploaded'])) continue;
    $rec = trim((string)($job['rec_date'] ?? ''));
    if ($firstDate !== '' && $rec !== '' && $rec < $firstDate) {
        $openingItems[] = $summarizeArticle($job, $todayIso);
    }
}

$runningHand = count($openingItems);
$ioRowsAsc = [];
foreach ($dateBuckets as $dt => $bk) {
    $runningHand = max(0, $runningHand + count($bk['ip']) - count($bk['op']) - count($bk['queries']));
    $ioRowsAsc[] = [
        'date'      => $dt,
        'ip'        => count($bk['ip']),
        'op'        => count($bk['op']),
        'queries'   => count($bk['queries']),
        'hand'      => $runningHand,
        'ip_list'   => $bk['ip'],
        'op_list'   => $bk['op'],
        'q_list'    => $bk['queries'],
    ];
}
$ioRows = array_reverse($ioRowsAsc);

// Build (b) TAT Summary & (c) TAT Breakup for current live backlog
$inHandList  = [];
$queryList   = [];
$withinList  = [];
$beyondList  = [];
$breakupKeys = ['>7', '7', '6', '5', '4', '3', '2', '1', '0'];
$breakupMap  = array_fill_keys($breakupKeys, []);

foreach ($allJobs as $job) {
    $item = $summarizeArticle($job, $todayIso);
    if (!empty($job['is_query'])) {
        $queryList[] = $item;
        continue;
    }
    if (!empty($job['is_uploaded'])) {
        continue;
    }
    $inHandList[] = $item;
    $tatNum = wk_ts_calc_tat_days($todayIso, (string)$job['rec_date'], (string)$job['rev_date']);
    $days = ($tatNum === '') ? 0 : (int)$tatNum;

    if ($days > 7) {
        $beyondList[] = $item;
        $breakupMap['>7'][] = $item;
    } else {
        $withinList[] = $item;
        $bKey = ($days <= 0) ? '0' : (string)$days;
        if (isset($breakupMap[$bKey])) {
            $breakupMap[$bKey][] = $item;
        }
    }
}

$selfPage = basename($_SERVER['PHP_SELF'] ?? 'wk_ts_summary.php');
?>
<div class="wk-ts-header-bar">
    <div class="d-flex align-items-center gap-2">
        <h4><i class="fas fa-chart-bar me-2"></i>TS Summary</h4>
        <span class="badge <?= $wk_ts_role_badge_cls ?>"><?= wk_ts_h($wk_ts_role_badge) ?> View</span>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2">
        <form method="GET" action="<?= wk_ts_h($selfPage) ?>" class="d-flex align-items-center gap-1">
            <input type="month" name="month" class="form-control form-control-sm" value="<?= wk_ts_h($selMonth) ?>" onchange="this.form.submit()" title="Filter by Month">
            <?php if ($selMonth !== ''): ?>
                <a href="<?= wk_ts_h($selfPage) ?>" class="btn btn-outline-light btn-sm">All</a>
            <?php endif; ?>
        </form>
        <button type="button" class="btn btn-light btn-sm fw-semibold" onclick="wkTsExportCsv('tsSummaryIoTable', 'ts_summary_io.csv')">
            <i class="fas fa-file-excel me-1 text-success"></i> Export Excel
        </button>
    </div>
</div>

<div class="row g-3">
    <!-- (a) Input & Output Summary -->
    <div class="col-lg-7">
        <div class="wk-table-card h-100">
            <div class="p-3 border-bottom bg-light d-flex justify-content-between align-items-center">
                <span class="fw-bold text-dark"><span class="badge bg-primary me-2">a</span>Input &amp; Output Summary</span>
                <small class="text-muted">Click any count badge to inspect matching articles</small>
            </div>
            <div class="table-responsive">
                <table id="tsSummaryIoTable" class="table table-hover table-bordered align-middle mb-0 wk-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>I/P</th>
                            <th>O/P</th>
                            <th>Queries</th>
                            <th>Articles in Hand</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($ioRows)): ?>
                            <tr><td colspan="5" class="text-center text-muted py-4">No TS job activity recorded yet.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($ioRows as $r): ?>
                            <tr>
                                <td class="fw-semibold"><?= wk_ts_h(date('d-m-Y', strtotime($r['date']))) ?></td>
                                <td>
                                    <?php if ($r['ip'] > 0): ?>
                                        <button type="button" class="btn btn-sm badge bg-primary border-0"
                                                onclick='openTsSummaryModal(<?= json_encode("I/P Articles — " . date("d-m-Y", strtotime($r["date"]))) ?>, <?= json_encode($r["ip_list"]) ?>)'>
                                            <?= (int)$r['ip'] ?>
                                        </button>
                                    <?php else: ?><span class="text-muted">0</span><?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($r['op'] > 0): ?>
                                        <button type="button" class="btn btn-sm badge bg-success border-0"
                                                onclick='openTsSummaryModal(<?= json_encode("O/P Uploaded — " . date("d-m-Y", strtotime($r["date"]))) ?>, <?= json_encode($r["op_list"]) ?>)'>
                                            <?= (int)$r['op'] ?>
                                        </button>
                                    <?php else: ?><span class="text-muted">0</span><?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($r['queries'] > 0): ?>
                                        <button type="button" class="btn btn-sm badge bg-warning text-dark border-0"
                                                onclick='openTsSummaryModal(<?= json_encode("Queries — " . date("d-m-Y", strtotime($r["date"]))) ?>, <?= json_encode($r["q_list"]) ?>)'>
                                            <?= (int)$r['queries'] ?>
                                        </button>
                                    <?php else: ?><span class="text-muted">0</span><?php endif; ?>
                                </td>
                                <td class="fw-bold"><?= (int)$r['hand'] ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <tr class="table-light" data-summary-row="1">
                            <td class="fw-bold">Opening Bal</td>
                            <td class="text-muted">—</td>
                            <td class="text-muted">—</td>
                            <td class="text-muted">—</td>
                            <td>
                                <?php if (count($openingItems) > 0): ?>
                                    <button type="button" class="btn btn-sm badge bg-secondary border-0"
                                            onclick='openTsSummaryModal("Opening Balance Articles", <?= json_encode($openingItems) ?>)'>
                                        <?= count($openingItems) ?>
                                    </button>
                                <?php else: ?>
                                    <span class="fw-bold">0</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- (b) TAT Summary & (c) TAT Breakup -->
    <div class="col-lg-5">
        <div class="wk-table-card mb-3">
            <div class="p-3 border-bottom bg-light fw-bold text-dark">
                <span class="badge bg-success me-2">b</span>TAT Summary
            </div>
            <div class="table-responsive">
                <table class="table table-hover table-bordered align-middle mb-0 wk-table">
                    <thead>
                        <tr>
                            <th>Articles in Hand</th>
                            <th>Queries</th>
                            <th>Within TAT (&le;7d)</th>
                            <th>Beyond TAT (&gt;7d)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>
                                <button type="button" class="btn btn-link fw-bold fs-6 text-primary p-0 text-decoration-none"
                                        onclick='openTsSummaryModal("Articles in Hand", <?= json_encode($inHandList) ?>)'>
                                    <?= count($inHandList) ?>
                                </button>
                            </td>
                            <td>
                                <button type="button" class="btn btn-link fw-bold fs-6 text-warning p-0 text-decoration-none"
                                        onclick='openTsSummaryModal("Pending TS Queries", <?= json_encode($queryList) ?>)'>
                                    <?= count($queryList) ?>
                                </button>
                            </td>
                            <td>
                                <button type="button" class="btn btn-link fw-bold fs-6 text-success p-0 text-decoration-none"
                                        onclick='openTsSummaryModal("Within TAT (<= 7 Days)", <?= json_encode($withinList) ?>)'>
                                    <?= count($withinList) ?>
                                </button>
                            </td>
                            <td>
                                <button type="button" class="btn btn-link fw-bold fs-6 text-danger p-0 text-decoration-none"
                                        onclick='openTsSummaryModal("Beyond TAT (> 7 Days)", <?= json_encode($beyondList) ?>)'>
                                    <?= count($beyondList) ?>
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="wk-table-card">
            <div class="p-3 border-bottom bg-light fw-bold text-dark">
                <span class="badge bg-warning text-dark me-2">c</span>TAT Breakup
            </div>
            <div class="table-responsive">
                <table class="table table-hover table-bordered align-middle mb-0 wk-table">
                    <thead>
                        <tr>
                            <th>TAT Days</th>
                            <th>Articles Count</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($breakupKeys as $bKey):
                            $items = $breakupMap[$bKey] ?? [];
                            $cnt = count($items);
                            $bCls = ($bKey === '>7') ? 'bg-danger' : ($cnt > 0 ? 'bg-primary' : 'bg-light text-muted border');
                        ?>
                            <tr style="cursor: pointer;" onclick='openTsSummaryModal(<?= json_encode("TAT Breakup: {$bKey} Day(s)") ?>, <?= json_encode($items) ?>)'>
                                <td class="fw-semibold"><?= wk_ts_h($bKey) ?></td>
                                <td><span class="badge <?= $bCls ?>"><?= $cnt ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
</div>

<!-- Drilldown Modal -->
<div class="modal fade" id="wkTsSummaryModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title" id="wkTsSummaryModalTitle">TS Summary Details</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="wkTsSummaryModalBody"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
function openTsSummaryModal(title, items) {
    document.getElementById('wkTsSummaryModalTitle').textContent = title || 'TS Summary Details';
    const body = document.getElementById('wkTsSummaryModalBody');
    const list = Array.isArray(items) ? items : [];
    if (!list.length) {
        body.innerHTML = '<div class="text-center text-muted py-4">No articles in this bucket.</div>';
    } else {
        const esc = s => String(s || '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
        const fmtDmy = s => String(s || '').replace(/^(\d{4})-(\d{2})-(\d{2})$/, '$3-$2-$1');
        let html = '<div class="table-responsive"><table class="table table-sm table-bordered table-striped mb-0" style="font-size:12px;">' +
                   '<thead class="table-dark"><tr><th>#</th><th>WK</th><th>Journal</th><th>Article ID</th><th>WK PE</th><th>Rec. Date</th><th>TAT</th><th>Remarks</th><th>Status</th></tr></thead><tbody>';
        list.forEach((it, i) => {
            html += `<tr>
                <td>${i + 1}</td>
                <td>${esc(it.wk)}</td>
                <td>${esc(it.journal)}</td>
                <td class="fw-semibold">${esc(it.article_id)}</td>
                <td>${esc(it.wk_pe)}</td>
                <td>${esc(fmtDmy(it.rec_date))}</td>
                <td><span class="badge bg-info text-dark">${esc(it.tat)}</span></td>
                <td>${esc(it.remarks || '—')}</td>
                <td>${esc(it.status)}</td>
            </tr>`;
        });
        html += '</tbody></table></div>';
        body.innerHTML = html;
    }
    if (window.bootstrap && bootstrap.Modal) {
        new bootstrap.Modal(document.getElementById('wkTsSummaryModal')).show();
    }
}
</script>
