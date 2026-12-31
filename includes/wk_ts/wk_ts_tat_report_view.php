<?php
require __DIR__ . '/wk_ts_layout.php';

$tat_rows = [
    ['sno' => 1, 'journal' => 'IJOU', 'pubcode' => 'iju_AOP',  'article_id' => 'iju_86_26',   'pages' => '15', 'status' => 'Uploaded',      'received' => '2026-09-17', 'due' => '2026-10-20', 'delivered' => '2026-10-22', 'tat' => '35', 'comment' => ''],
    ['sno' => 2, 'journal' => 'CRST', 'pubcode' => 'crst_AOP', 'article_id' => 'crst_64_26',  'pages' => '15', 'status' => 'Re-pagination', 'received' => '2026-10-14', 'due' => '2026-10-21', 'delivered' => '2026-10-22', 'tat' => '8',  'comment' => 'Re-pagination'],
];
?>
    <div class="wk-ts-header-bar">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <h4><i class="fas fa-clock me-2"></i>TS TAT Report (WK-TS)</h4>
            <span class="badge <?= $wk_ts_role_badge_cls ?>"><?= wk_ts_h($wk_ts_role_badge) ?> View</span>
            <span class="badge bg-warning text-dark">UI Preview — Formula Rules Pending Client Confirmation</span>
        </div>
        <button type="button" class="btn btn-light btn-sm fw-semibold" onclick="wkTsExportCsv('tsTatReportTable', 'ts_tat_report.csv')">
            <i class="fas fa-file-excel me-1 text-success"></i> Export Excel
        </button>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body py-2" id="tsTatFilters">
            <form class="row g-2 align-items-end" onsubmit="return false;">
                <div class="col-md-4"><label class="form-label small fw-semibold mb-1">Search</label><input type="text" class="form-control form-control-sm" data-filter="search" placeholder="Journal, Pubcode, Article ID..." oninput="wkTsFilterTable('tsTatReportTable', 'tsTatFilters')"></div>
                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">Status</label><select class="form-select form-select-sm" data-filter="status" onchange="wkTsFilterTable('tsTatReportTable', 'tsTatFilters')"><option value="">All</option><option>Uploaded</option><option>Re-pagination</option></select></div>
                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">From Date</label><input type="date" class="form-control form-control-sm" data-filter="from" onchange="wkTsFilterTable('tsTatReportTable', 'tsTatFilters')"></div>
                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">To Date</label><input type="date" class="form-control form-control-sm" data-filter="to" onchange="wkTsFilterTable('tsTatReportTable', 'tsTatFilters')"></div>
                <div class="col-md-2 d-flex gap-1">
                    <button type="button" class="btn btn-primary btn-sm w-100" onclick="wkTsFilterTable('tsTatReportTable', 'tsTatFilters')"><i class="fas fa-filter me-1"></i> Filter</button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="wkTsResetFilter('tsTatReportTable', 'tsTatFilters')"><i class="fas fa-undo"></i></button>
                </div>
            </form>
        </div>
    </div>

    <div class="wk-table-card">
        <div class="table-responsive" style="max-height: 70vh;">
            <table id="tsTatReportTable" class="table table-bordered table-hover align-middle mb-0 wk-table">
                <thead style="position: sticky; top: 0; z-index: 5;">
                    <tr>
                        <th>S.No</th>
                        <th>Journal</th>
                        <th>Particulars</th>
                        <th>Article ID</th>
                        <th>Pages</th>
                        <th>Status</th>
                        <th>Received</th>
                        <th>Due</th>
                        <th>Delivered</th>
                        <th>TAT</th>
                        <th style="min-width: 220px;">Comment</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($tat_rows as $tr): ?>
                    <tr data-date="<?= wk_ts_h($tr['delivered']) ?>" data-filter-status="<?= wk_ts_h($tr['status']) ?>">
                        <td><?= (int)$tr['sno'] ?></td>
                        <td class="fw-semibold"><?= wk_ts_h($tr['journal']) ?></td>
                        <td><span class="badge bg-secondary"><?= wk_ts_h($tr['pubcode']) ?></span></td>
                        <td class="fw-semibold text-primary"><?= wk_ts_h($tr['article_id']) ?></td>
                        <td class="fw-bold"><?= wk_ts_h($tr['pages']) ?></td>
                        <td><span class="badge <?= $tr['status'] === 'Uploaded' ? 'bg-success' : 'bg-info text-dark' ?>"><?= wk_ts_h($tr['status']) ?></span></td>
                        <td class="text-nowrap"><?= wk_ts_h($tr['received']) ?></td>
                        <td class="text-nowrap"><?= wk_ts_h($tr['due']) ?></td>
                        <td class="text-nowrap"><?= wk_ts_h($tr['delivered']) ?></td>
                        <td><span class="badge bg-light text-dark border"><?= wk_ts_h($tr['tat']) ?></span></td>
                        <td class="text-start"><?= wk_ts_h($tr['comment'] ?: '—') ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
