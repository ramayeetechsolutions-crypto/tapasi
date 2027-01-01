<?php
require __DIR__ . '/wk_ts_layout.php';

$meeting_rows = [
    ['id' => 'TPS016', 'name' => 'M. Ashadevi',   'doj' => '2024-04-01', 'process' => 'Sr. QC',    'target' => '100', 'gross_pct' => '84',    'errors' => '0',   'net_pct' => '84',    'leave' => '1', 'remarks' => ''],
    ['id' => 'TPS030', 'name' => 'K. Raja Priya', 'doj' => '2024-04-01', 'process' => 'Sr. QC',    'target' => '100', 'gross_pct' => '51.17', 'errors' => '0.5', 'net_pct' => '49.17', 'leave' => '',  'remarks' => '4 days AP process'],
    ['id' => 'TPS048', 'name' => 'P. Priya',      'doj' => '2024-04-01', 'process' => 'Paginator', 'target' => '100', 'gross_pct' => '83.96', 'errors' => '0',   'net_pct' => '83.96', 'leave' => '2', 'remarks' => ''],
];
?>
    <div class="wk-ts-header-bar">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <h4><i class="fas fa-handshake me-2"></i>Meeting Report (WK-TS)</h4>
            <span class="badge <?= $wk_ts_role_badge_cls ?>"><?= wk_ts_h($wk_ts_role_badge) ?> View</span>
            <span class="badge bg-warning text-dark">UI Preview — Formula Rules Pending Client Confirmation</span>
        </div>
        <button type="button" class="btn btn-light btn-sm fw-semibold" onclick="wkTsExportCsv('tsMeetingReportTable', 'ts_meeting_report.csv')">
            <i class="fas fa-file-excel me-1 text-success"></i> Export Excel
        </button>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body py-2" id="tsMeetingFilters">
            <form class="row g-2 align-items-end" onsubmit="return false;">
                <div class="col-md-3">
                    <label class="form-label small fw-semibold mb-1">Search</label>
                    <input type="text" class="form-control form-control-sm" data-filter="search" placeholder="Emp. ID or Name..." oninput="wkTsFilterTable('tsMeetingReportTable', 'tsMeetingFilters')">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">Process</label>
                    <select class="form-select form-select-sm" data-filter="process" onchange="wkTsFilterTable('tsMeetingReportTable', 'tsMeetingFilters')">
                        <option value="">All</option>
                        <option>Sr. QC</option>
                        <option>Paginator</option>
                        <option>Word Process</option>
                        <option>Table</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">From Date</label>
                    <input type="date" class="form-control form-control-sm" value="2026-11-22">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">To Date</label>
                    <input type="date" class="form-control form-control-sm" value="2026-11-28">
                </div>
                <div class="col-md-1 d-flex gap-1">
                    <button type="button" class="btn btn-primary btn-sm w-100" onclick="wkTsFilterTable('tsMeetingReportTable', 'tsMeetingFilters')"><i class="fas fa-filter"></i></button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="wkTsResetFilter('tsMeetingReportTable', 'tsMeetingFilters')"><i class="fas fa-undo"></i></button>
                </div>
            </form>
        </div>
    </div>

    <div class="wk-table-card">
        <div class="table-responsive" style="max-height: 70vh;">
            <table id="tsMeetingReportTable" class="table table-bordered table-hover align-middle mb-0 wk-table">
                <thead style="position: sticky; top: 0; z-index: 5;">
                    <tr>
                        <th rowspan="2">Emp. ID</th>
                        <th rowspan="2">Name</th>
                        <th rowspan="2">DOJ</th>
                        <th rowspan="2">Process</th>
                        <th rowspan="2">Target</th>
                        <th colspan="5">Week 35 (22.11.2026 to 28.11.2026)</th>
                    </tr>
                    <tr>
                        <th>Gross %</th>
                        <th>Errors</th>
                        <th>Net %</th>
                        <th>L</th>
                        <th>Remarks</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($meeting_rows as $mr): ?>
                    <tr data-filter-process="<?= wk_ts_h($mr['process']) ?>">
                        <td class="fw-semibold text-primary"><?= wk_ts_h($mr['id']) ?></td>
                        <td class="text-start fw-semibold"><?= wk_ts_h($mr['name']) ?></td>
                        <td class="text-nowrap"><?= wk_ts_h(wk_ts_fmt_date($mr['doj'])) ?></td>
                        <td><span class="badge bg-secondary"><?= wk_ts_h($mr['process']) ?></span></td>
                        <td><?= wk_ts_h($mr['target']) ?></td>
                        <td class="fw-bold"><?= wk_ts_h($mr['gross_pct']) ?></td>
                        <td><span class="badge <?= (float)$mr['errors'] > 0 ? 'bg-danger' : 'bg-success' ?>"><?= wk_ts_h($mr['errors']) ?></span></td>
                        <td class="fw-bold text-primary"><?= wk_ts_h($mr['net_pct']) ?></td>
                        <td><?= $mr['leave'] !== '' ? (int)$mr['leave'] : '<span class="text-muted">—</span>' ?></td>
                        <td class="text-start"><?= $mr['remarks'] !== '' ? wk_ts_h($mr['remarks']) : '<span class="text-muted">—</span>' ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
