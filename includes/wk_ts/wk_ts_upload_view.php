<?php
require __DIR__ . '/wk_ts_layout.php';

$ts_stage_cols = [
    ['label' => 'Word Process',    'status' => 'Completed', 'emp' => 'XXX (TPSXXX)'],
    ['label' => 'Images Process',  'status' => 'Completed', 'emp' => 'XXX (TPSXXX)'],
    ['label' => 'Table Process',   'status' => 'Completed', 'emp' => 'XXX (TPSXXX)'],
    ['label' => 'IDML',            'status' => 'Completed', 'emp' => 'XXX (TPSXXX)'],
    ['label' => 'Paginator',       'status' => 'Completed', 'emp' => 'XXX (TPSXXX)'],
    ['label' => 'QC',              'status' => 'Completed', 'emp' => 'XXX (TPSXXX)'],
    ['label' => 'Internal Crx. 1', 'status' => 'Completed', 'emp' => 'XXX (TPSXXX)'],
    ['label' => 'QC Crx. Chk',     'status' => 'Completed', 'emp' => 'XXX (TPSXXX)'],
    ['label' => 'Internal Crx. 2', 'status' => 'Completed', 'emp' => 'XXX (TPSXXX)'],
];
?>
    <div class="wk-ts-header-bar">
        <div class="d-flex align-items-center gap-2">
            <h4><i class="fas fa-cloud-upload-alt me-2"></i>TS Upload</h4>
            <span class="badge <?= $wk_ts_role_badge_cls ?>"><?= wk_ts_h($wk_ts_role_badge) ?> View</span>
        </div>
        <button type="button" class="btn btn-light btn-sm fw-semibold" onclick="wkTsExportCsv('tsUploadTable', 'ts_upload.csv')">
            <i class="fas fa-file-excel me-1 text-success"></i> Export Excel
        </button>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body py-2" id="tsUploadFilters">
            <form class="row g-2 align-items-end" onsubmit="return false;">
                <div class="col-md-3"><label class="form-label small fw-semibold mb-1">Search</label><input type="text" class="form-control form-control-sm" data-filter="search" placeholder="Journal, Article ID, WK PE..." oninput="wkTsFilterTable('tsUploadTable', 'tsUploadFilters')"></div>
                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">Uploaded By</label><select class="form-select form-select-sm" data-filter="emp" onchange="wkTsFilterTable('tsUploadTable', 'tsUploadFilters')"><option value="">All Employees</option><?php foreach ($wk_ts_employees as $emp): ?><option><?= wk_ts_h($emp['name']) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">From Date</label><input type="date" class="form-control form-control-sm" data-filter="from" onchange="wkTsFilterTable('tsUploadTable', 'tsUploadFilters')"></div>
                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">To Date</label><input type="date" class="form-control form-control-sm" data-filter="to" onchange="wkTsFilterTable('tsUploadTable', 'tsUploadFilters')"></div>
                <div class="col-md-1 d-flex gap-1">
                    <button type="button" class="btn btn-primary btn-sm w-100" onclick="wkTsFilterTable('tsUploadTable', 'tsUploadFilters')"><i class="fas fa-filter"></i></button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="wkTsResetFilter('tsUploadTable', 'tsUploadFilters')"><i class="fas fa-undo"></i></button>
                </div>
            </form>
        </div>
    </div>

    <div class="wk-table-card">
        <div class="table-responsive" style="max-height: 70vh;">
            <table id="tsUploadTable" class="table table-bordered table-hover align-middle mb-0 wk-table">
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
                    <tr data-date="2026-12-15">
                        <td><span class="badge bg-light text-dark border">W36</span></td>
                        <td>1</td>
                        <td class="text-nowrap">2026-12-12</td>
                        <td class="text-nowrap">2026-12-14</td>
                        <td>7</td>
                        <td class="fw-semibold text-primary text-nowrap">IJMY_AOP</td>
                        <td class="fw-semibold text-nowrap">IJMY_68_25</td>
                        <td>Kavita</td>
                        <td><span class="badge bg-success">Uploaded</span></td>
                        <td>—</td>
                        <td class="wk-st-completed text-nowrap">Completed<br><small>XXX (TPSXXX)</small></td>
                        <td class="fw-bold">35</td>
                        <?php foreach ($ts_stage_cols as $sc): ?>
                            <td class="wk-st-completed text-nowrap"><?= wk_ts_h($sc['status']) ?><br><small><?= wk_ts_h($sc['emp']) ?></small></td>
                        <?php endforeach; ?>
                        <td class="fw-semibold">XXX (TPSXXX)</td>
                        <td class="text-nowrap">2026-12-15</td>
                        <td><span class="badge bg-info text-dark">1</span></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>
