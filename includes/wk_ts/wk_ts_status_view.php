<?php
require __DIR__ . '/wk_ts_layout.php';

$ts_stage_cols = [
    ['label' => 'Word Process',   'status' => 'Completed',  'emp' => 'XXX (TPSXXX)', 'val' => ''],
    ['label' => 'Images Process', 'status' => 'In Process', 'emp' => 'XXX (TPSXXX)', 'val' => ''],
    ['label' => 'Table Process',  'status' => 'In Process', 'emp' => 'XXX (TPSXXX)', 'val' => ''],
    ['label' => 'IDML',           'status' => 'Completed',  'emp' => 'XXX (TPSXXX)', 'val' => '1'],
    ['label' => 'Paginator',      'status' => 'In Process', 'emp' => 'XXX (TPSXXX)', 'val' => ''],
    ['label' => 'QC',             'status' => 'In Process', 'emp' => 'XXX (TPSXXX)', 'val' => ''],
    ['label' => 'Internal Crx. 1','status' => 'In Process', 'emp' => 'XXX (TPSXXX)', 'val' => ''],
    ['label' => 'QC Crx. Chk',    'status' => 'In Process', 'emp' => 'XXX (TPSXXX)', 'val' => ''],
    ['label' => 'Internal Crx. 2','status' => 'In Process', 'emp' => 'XXX (TPSXXX)', 'val' => ''],
];
?>
    <div class="wk-ts-header-bar">
        <div class="d-flex align-items-center gap-2">
            <h4><i class="fas fa-palette me-2"></i>TS Job Status</h4>
            <span class="badge <?= $wk_ts_role_badge_cls ?>"><?= wk_ts_h($wk_ts_role_badge) ?> View</span>
        </div>
        <div class="d-flex gap-2 align-items-center flex-wrap">
            <span class="badge bg-warning text-dark">In Process</span>
            <span class="badge bg-success">Completed</span>
            <span class="badge bg-primary">Need to Assign</span>
            <button type="button" class="btn btn-light btn-sm fw-semibold ms-2" onclick="wkTsExportCsv('tsStatusTable', 'ts_job_status.csv')">
                <i class="fas fa-file-excel me-1 text-success"></i> Export Excel
            </button>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body py-2" id="tsStatusFilters">
            <form class="row g-2 align-items-end" onsubmit="return false;">
                <div class="col-md-3"><label class="form-label small fw-semibold mb-1">Search</label><input type="text" class="form-control form-control-sm" data-filter="search" placeholder="Journal, Article ID, WK PE..." oninput="wkTsFilterTable('tsStatusTable', 'tsStatusFilters')"></div>
                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">Status</label><select class="form-select form-select-sm" data-filter="status" onchange="wkTsFilterTable('tsStatusTable', 'tsStatusFilters')"><option value="">All</option><option>In Process</option><option>Completed</option><option>Need to Assign</option></select></div>
                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">Employee</label><select class="form-select form-select-sm" data-filter="emp" onchange="wkTsFilterTable('tsStatusTable', 'tsStatusFilters')"><option value="">All Employees</option><?php foreach ($wk_ts_employees as $emp): ?><option><?= wk_ts_h($emp['name']) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">From Date</label><input type="date" class="form-control form-control-sm" data-filter="from" onchange="wkTsFilterTable('tsStatusTable', 'tsStatusFilters')"></div>
                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">To Date</label><input type="date" class="form-control form-control-sm" data-filter="to" onchange="wkTsFilterTable('tsStatusTable', 'tsStatusFilters')"></div>
                <div class="col-md-1 d-flex gap-1">
                    <button type="button" class="btn btn-primary btn-sm w-100" onclick="wkTsFilterTable('tsStatusTable', 'tsStatusFilters')"><i class="fas fa-filter"></i></button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="wkTsResetFilter('tsStatusTable', 'tsStatusFilters')"><i class="fas fa-undo"></i></button>
                </div>
            </form>
        </div>
    </div>

    <div class="wk-table-card">
        <div class="table-responsive" style="max-height: 70vh;">
            <table id="tsStatusTable" class="table table-bordered table-hover align-middle mb-0 wk-table">
                <thead style="position: sticky; top: 0; z-index: 5;">
                    <tr>
                        <th>WK</th>
                        <th>S.No</th>
                        <th>Rec. Date</th>
                        <th>Revised Date</th>
                        <th>TAT</th>
                        <th>Journal</th>
                        <th>Article ID</th>
                        <th>WK PE</th>
                        <th>Remarks</th>
                        <th>Notes</th>
                        <th>Download</th>
                        <th>Input Pages</th>
                        <?php foreach ($ts_stage_cols as $sc): ?>
                            <th><?= wk_ts_h($sc['label']) ?></th>
                        <?php endforeach; ?>
                        <th>Uploaded By</th>
                        <th>Uploaded Date</th>
                        <th>TAT</th>
                    </tr>
                </thead>
                <tbody>
                    <tr data-date="2026-12-12">
                        <td><span class="badge bg-light text-dark border">W36</span></td>
                        <td>1</td>
                        <td class="text-nowrap">2026-12-12</td>
                        <td class="text-nowrap">2026-12-14</td>
                        <td>7</td>
                        <td class="fw-semibold text-primary text-nowrap">IJMY_AOP</td>
                        <td class="fw-semibold text-nowrap">IJMY_68_25</td>
                        <td>Kavita</td>
                        <td>—</td>
                        <td>—</td>
                        <td class="wk-st-completed text-nowrap">Completed<br><small>XXX (TPSXXX)</small></td>
                        <td class="fw-bold">35</td>
                        <?php foreach ($ts_stage_cols as $sc):
                            $cls = $sc['status'] === 'Completed' ? 'wk-st-completed' : 'wk-st-inprocess';
                        ?>
                            <td class="<?= $cls ?> text-nowrap">
                                <?= wk_ts_h($sc['val'] !== '' ? $sc['val'] . ' (' . $sc['status'] . ')' : $sc['status']) ?>
                                <?php if ($sc['emp'] !== ''): ?><br><small><?= wk_ts_h($sc['emp']) ?></small><?php endif; ?>
                            </td>
                        <?php endforeach; ?>
                        <td>XXX (TPSXXX)</td>
                        <td class="text-nowrap">2026-12-15</td>
                        <td><span class="badge bg-info text-dark">1</span></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>
