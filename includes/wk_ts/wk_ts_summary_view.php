<?php
require __DIR__ . '/wk_ts_layout.php';

$io_rows = [
    ['date' => '2026-12-11', 'ip' => '',   'op' => '',   'queries' => '',  'hand' => '584'],
    ['date' => '2026-12-10', 'ip' => '',   'op' => '',   'queries' => '',  'hand' => ''],
    ['date' => '2026-12-09', 'ip' => '',   'op' => '',   'queries' => '',  'hand' => ''],
    ['date' => '2026-12-08', 'ip' => '',   'op' => '',   'queries' => '',  'hand' => ''],
    ['date' => '2026-12-07', 'ip' => '',   'op' => '',   'queries' => '',  'hand' => ''],
    ['date' => '2026-12-06', 'ip' => '',   'op' => '',   'queries' => '',  'hand' => ''],
    ['date' => '2026-12-05', 'ip' => '',   'op' => '',   'queries' => '',  'hand' => ''],
    ['date' => '2026-12-04', 'ip' => '',   'op' => '',   'queries' => '',  'hand' => ''],
    ['date' => '2026-12-03', 'ip' => '39', 'op' => '39', 'queries' => '2', 'hand' => '584'],
    ['date' => '2026-12-02', 'ip' => '50', 'op' => '52', 'queries' => '1', 'hand' => '586'],
    ['date' => '2026-12-01', 'ip' => '59', 'op' => '65', 'queries' => '',  'hand' => '589'],
    ['date' => 'Opening Bal', 'ip' => '',  'op' => '',   'queries' => '',  'hand' => '595'],
];

$tat_breakup = [
    ['days' => '>7', 'articles' => ''],
    ['days' => '7',  'articles' => ''],
    ['days' => '6',  'articles' => ''],
    ['days' => '5',  'articles' => ''],
    ['days' => '4',  'articles' => ''],
    ['days' => '3',  'articles' => ''],
    ['days' => '2',  'articles' => ''],
    ['days' => '1',  'articles' => ''],
    ['days' => '0',  'articles' => ''],
];
?>
    <div class="wk-ts-header-bar">
        <div class="d-flex align-items-center gap-2">
            <h4><i class="fas fa-chart-bar me-2"></i>TS Summary</h4>
            <span class="badge <?= $wk_ts_role_badge_cls ?>"><?= wk_ts_h($wk_ts_role_badge) ?> View</span>
        </div>
        <div class="d-flex align-items-center gap-2">
            <span class="small opacity-75">Click any count or row to view detailed breakdown modal</span>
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
                            <?php foreach ($io_rows as $r): ?>
                                <tr style="cursor: pointer;" onclick="openTsSummaryModal('Input & Output — <?= wk_ts_h($r['date']) ?>', 'Date: <?= wk_ts_h($r['date']) ?> | I/P: <?= wk_ts_h($r['ip'] !== '' ? $r['ip'] : '0') ?> | O/P: <?= wk_ts_h($r['op'] !== '' ? $r['op'] : '0') ?> | Queries: <?= wk_ts_h($r['queries'] !== '' ? $r['queries'] : '0') ?> | Articles in Hand: <?= wk_ts_h($r['hand'] !== '' ? $r['hand'] : '0') ?>')">
                                    <td class="fw-semibold"><?= wk_ts_h($r['date']) ?></td>
                                    <td><?= $r['ip'] !== '' ? '<span class="badge bg-primary">' . wk_ts_h($r['ip']) . '</span>' : '<span class="text-muted">—</span>' ?></td>
                                    <td><?= $r['op'] !== '' ? '<span class="badge bg-success">' . wk_ts_h($r['op']) . '</span>' : '<span class="text-muted">—</span>' ?></td>
                                    <td><?= $r['queries'] !== '' ? '<span class="badge bg-warning text-dark">' . wk_ts_h($r['queries']) . '</span>' : '<span class="text-muted">—</span>' ?></td>
                                    <td class="fw-bold"><?= $r['hand'] !== '' ? wk_ts_h($r['hand']) : '<span class="text-muted">—</span>' ?></td>
                                </tr>
                            <?php endforeach; ?>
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
                                <th>Within TAT</th>
                                <th>Beyond TAT</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr style="cursor: pointer;" onclick="openTsSummaryModal('TAT Summary', 'Articles in Hand: 584 | Queries: 3 | Within TAT: 0 | Beyond TAT: 0')">
                                <td class="fw-bold fs-6 text-primary">584</td>
                                <td class="fw-bold fs-6 text-warning">3</td>
                                <td class="fw-bold fs-6 text-success">—</td>
                                <td class="fw-bold fs-6 text-danger">—</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="wk-table-card">
                <div class="p-3 border-bottom bg-light fw-bold text-dark">
                    <span class="badge bg-info text-dark me-2">c</span>TAT Breakup
                </div>
                <div class="table-responsive">
                    <table class="table table-hover table-bordered align-middle mb-0 wk-table">
                        <thead>
                            <tr>
                                <th>Days</th>
                                <th>Articles</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($tat_breakup as $tb): ?>
                                <tr style="cursor: pointer;" onclick="openTsSummaryModal('TAT Breakup — <?= wk_ts_h($tb['days']) ?> Days', 'Articles in <?= wk_ts_h($tb['days']) ?> Days bucket: <?= wk_ts_h($tb['articles'] !== '' ? $tb['articles'] : '0') ?>')">
                                    <td class="fw-semibold"><?= wk_ts_h($tb['days']) ?></td>
                                    <td><?= $tb['articles'] !== '' ? '<span class="badge bg-secondary">' . wk_ts_h($tb['articles']) . '</span>' : '<span class="text-muted">—</span>' ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Summary Drilldown Modal -->
<div class="modal fade" id="wkTsSummaryModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title" id="wkTsSummaryModalTitle">Summary Details</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-info mb-3" id="wkTsSummaryModalInfo"></div>
                <div class="table-responsive">
                    <table class="table table-bordered table-sm wk-table mb-0">
                        <thead>
                            <tr>
                                <th>S.No</th>
                                <th>Journal</th>
                                <th>Article ID</th>
                                <th>Input Pages</th>
                                <th>WK PE</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td colspan="6" class="text-muted py-3">Live article drilldown will populate here once backend data is connected.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
function openTsSummaryModal(title, info) {
    document.getElementById('wkTsSummaryModalTitle').textContent = title;
    document.getElementById('wkTsSummaryModalInfo').textContent = info;
    var modal = new bootstrap.Modal(document.getElementById('wkTsSummaryModal'));
    modal.show();
}
</script>
