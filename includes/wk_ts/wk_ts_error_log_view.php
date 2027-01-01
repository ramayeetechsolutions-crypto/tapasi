<?php
require __DIR__ . '/wk_ts_layout.php';

$error_rows = [
    ['sno' => 'W35_9',  'week' => 'Week-35', 'date' => '2026-11-26', 'team' => 'WK', 'dept' => 'TS', 'taken_by' => 'Sales', 'int_ext' => 'External', 'client' => 'WK', 'article' => 'Re: WKMJ_102_26 | Figure legend not included in proof', 'type' => 'Technical Issue', 'subtype' => '',                        'yn' => 'Yes', 'made_by' => 'Nalini', 'reason' => 'We accidentally deleted the figure legend note', 'action' => ''],
    ['sno' => 'W35_15', 'week' => 'Week-35', 'date' => '2026-11-27', 'team' => 'WK', 'dept' => 'TS', 'taken_by' => 'Sales', 'int_ext' => 'External', 'client' => 'WK', 'article' => 'APCR Dec issue articles running behind schedule',       'type' => 'Missed TAT',      'subtype' => '',                        'yn' => 'No',  'made_by' => '',       'reason' => 'Notification mail not received',              'action' => ''],
    ['sno' => 'W35_44', 'week' => 'Week-35', 'date' => '2026-11-26', 'team' => 'WK', 'dept' => 'TS', 'taken_by' => 'TS',    'int_ext' => 'Internal', 'client' => 'WK', 'article' => 'ijph_496_26',                                           'type' => 'Technical Issue', 'subtype' => 'dr or prof query missing', 'yn' => 'Yes', 'made_by' => 'Arivu', 'reason' => 'I missed to raise query for dr. or prof.',     'action' => ''],
];
?>
    <div class="wk-ts-header-bar">
        <div class="d-flex align-items-center gap-2">
            <h4><i class="fas fa-exclamation-triangle me-2"></i>Error Log (WK-TS)</h4>
            <span class="badge <?= $wk_ts_role_badge_cls ?>"><?= wk_ts_h($wk_ts_role_badge) ?> View</span>
        </div>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-success btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#addWkTsErrorLogModal">
                <i class="fas fa-plus me-1"></i> Add Entry
            </button>
            <button type="button" class="btn btn-light btn-sm fw-semibold" onclick="wkTsExportCsv('tsErrorLogTable', 'ts_error_log.csv')">
                <i class="fas fa-file-excel me-1 text-success"></i> Export Excel
            </button>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body py-2" id="tsErrorFilters">
            <form class="row g-2 align-items-end" onsubmit="return false;">
                <div class="col-md-3"><label class="form-label small fw-semibold mb-1">Search</label><input type="text" class="form-control form-control-sm" data-filter="search" placeholder="Article, Error Made by, Reason..." oninput="wkTsFilterTable('tsErrorLogTable', 'tsErrorFilters')"></div>
                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">Internal / External</label><select class="form-select form-select-sm" data-filter="intext" onchange="wkTsFilterTable('tsErrorLogTable', 'tsErrorFilters')"><option value="">All</option><option>External</option><option>Internal</option></select></div>
                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">Error Taken By</label><select class="form-select form-select-sm" data-filter="taken" onchange="wkTsFilterTable('tsErrorLogTable', 'tsErrorFilters')"><option value="">All</option><option>Sales</option><option>TS</option></select></div>
                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">From Date</label><input type="date" class="form-control form-control-sm" data-filter="from" onchange="wkTsFilterTable('tsErrorLogTable', 'tsErrorFilters')"></div>
                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">To Date</label><input type="date" class="form-control form-control-sm" data-filter="to" onchange="wkTsFilterTable('tsErrorLogTable', 'tsErrorFilters')"></div>
                <div class="col-md-1 d-flex gap-1">
                    <button type="button" class="btn btn-primary btn-sm w-100" onclick="wkTsFilterTable('tsErrorLogTable', 'tsErrorFilters')"><i class="fas fa-filter"></i></button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="wkTsResetFilter('tsErrorLogTable', 'tsErrorFilters')"><i class="fas fa-undo"></i></button>
                </div>
            </form>
        </div>
    </div>

    <div class="wk-table-card">
        <div class="table-responsive" style="max-height: 70vh;">
            <table id="tsErrorLogTable" class="table table-bordered table-hover align-middle mb-0 wk-table">
                <thead style="position: sticky; top: 0; z-index: 5;">
                    <tr>
                        <th>S. No.</th>
                        <th>Week</th>
                        <th>Date</th>
                        <th>Team</th>
                        <th>Department</th>
                        <th>Error Taken By</th>
                        <th>Internal / External</th>
                        <th>Client Name</th>
                        <th style="min-width: 220px;">Article</th>
                        <th>Error Type</th>
                        <th>Error Subtype</th>
                        <th>Y/N</th>
                        <th>Error Made by</th>
                        <th style="min-width: 200px;">Reason</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($error_rows as $er): ?>
                    <tr data-date="<?= wk_ts_h($er['date']) ?>" data-filter-intext="<?= wk_ts_h($er['int_ext']) ?>" data-filter-taken="<?= wk_ts_h($er['taken_by']) ?>">
                        <td class="fw-semibold"><?= wk_ts_h($er['sno']) ?></td>
                        <td class="text-nowrap"><?= wk_ts_h($er['week']) ?></td>
                        <td class="text-nowrap"><?= wk_ts_h(wk_ts_fmt_date($er['date'])) ?></td>
                        <td><?= wk_ts_h($er['team']) ?></td>
                        <td><?= wk_ts_h($er['dept']) ?></td>
                        <td><?= wk_ts_h($er['taken_by']) ?></td>
                        <td><span class="badge <?= $er['int_ext'] === 'External' ? 'bg-danger' : 'bg-warning text-dark' ?>"><?= wk_ts_h($er['int_ext']) ?></span></td>
                        <td><?= wk_ts_h($er['client']) ?></td>
                        <td class="text-start fw-semibold text-primary"><?= wk_ts_h($er['article']) ?></td>
                        <td><?= wk_ts_h($er['type']) ?></td>
                        <td><?= wk_ts_h($er['subtype'] ?: '—') ?></td>
                        <td><span class="badge <?= $er['yn'] === 'Yes' ? 'bg-success' : 'bg-secondary' ?>"><?= wk_ts_h($er['yn']) ?></span></td>
                        <td class="fw-semibold"><?= wk_ts_h($er['made_by'] ?: '—') ?></td>
                        <td class="text-start"><?= wk_ts_h($er['reason']) ?></td>
                        <td><?= wk_ts_h($er['action'] ?: '—') ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Add Error Log Modal -->
<div class="modal fade" id="addWkTsErrorLogModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-secondary text-white">
                <h5 class="modal-title"><i class="fas fa-plus-circle me-2"></i>Add Error Log Entry (WK-TS)</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form class="row g-2">
                    <div class="col-md-3"><label class="form-label small fw-semibold">Week</label><input type="text" class="form-control form-control-sm" placeholder="Week-35"></div>
                    <div class="col-md-3"><label class="form-label small fw-semibold">Date</label><input type="date" class="form-control form-control-sm"></div>
                    <div class="col-md-3"><label class="form-label small fw-semibold">Error Taken By</label><input type="text" class="form-control form-control-sm" placeholder="Sales / TS"></div>
                    <div class="col-md-3"><label class="form-label small fw-semibold">Internal / External</label><select class="form-select form-select-sm"><option>External</option><option>Internal</option></select></div>
                    <div class="col-md-6"><label class="form-label small fw-semibold">Article</label><input type="text" class="form-control form-control-sm"></div>
                    <div class="col-md-3"><label class="form-label small fw-semibold">Error Type</label><input type="text" class="form-control form-control-sm"></div>
                    <div class="col-md-3"><label class="form-label small fw-semibold">Error Subtype</label><input type="text" class="form-control form-control-sm"></div>
                    <div class="col-md-3"><label class="form-label small fw-semibold">Y/N</label><select class="form-select form-select-sm"><option>Yes</option><option>No</option></select></div>
                    <div class="col-md-3"><label class="form-label small fw-semibold">Error Made by</label><select class="form-select form-select-sm"><option value="">Select Employee</option><?php foreach ($wk_ts_employees as $emp): ?><option><?= wk_ts_h($emp['name']) ?></option><?php endforeach; ?></select></div>
                    <div class="col-md-6"><label class="form-label small fw-semibold">Reason</label><input type="text" class="form-control form-control-sm"></div>
                    <div class="col-12"><label class="form-label small fw-semibold">Action</label><textarea class="form-control form-control-sm" rows="2"></textarea></div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-primary btn-sm" data-bs-dismiss="modal">Save Entry</button>
            </div>
        </div>
    </div>
</div>
