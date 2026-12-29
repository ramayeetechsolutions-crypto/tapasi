<?php
require __DIR__ . '/wk_ce_layout.php';

$error_rows = [
    ['sno' => 'W35_9',  'week' => 'Week-35', 'date' => '2026-11-26', 'team' => 'WK', 'dept' => 'CE', 'taken_by' => 'Sales', 'int_ext' => 'External', 'client' => 'WK', 'article' => 'Re: WKMJ_102_26 | Figure legend not included in proof', 'type' => 'Technical Issue', 'subtype' => '', 'yn' => 'Yes', 'made_by' => 'Nalini', 'reason' => 'We accidentally deleted the figure legend note', 'action' => ''],
    ['sno' => 'W35_15', 'week' => 'Week-35', 'date' => '2026-11-27', 'team' => 'WK', 'dept' => 'CE', 'taken_by' => 'Sales', 'int_ext' => 'External', 'client' => 'WK', 'article' => 'APCR Dec issue articles running behind schedule',       'type' => 'Missed TAT',      'subtype' => '', 'yn' => 'No',  'made_by' => '',       'reason' => 'Notification mail not received',              'action' => ''],
    ['sno' => 'W35_44', 'week' => 'Week-35', 'date' => '2026-11-26', 'team' => 'WK', 'dept' => 'CE', 'taken_by' => 'TS',    'int_ext' => 'Internal', 'client' => 'WK', 'article' => 'ijph_496_26',                                           'type' => 'Technical Issue', 'subtype' => 'dr or prof query missing', 'yn' => 'Yes', 'made_by' => 'Arivu', 'reason' => 'I missed to raise query for dr. or prof.', 'action' => ''],
];
?>
    <div class="wk-ce-header-bar">
        <h4><i class="fas fa-exclamation-triangle me-2"></i>Error Log (WK-CE)</h4>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-success btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#addWkErrorLogModal">
                <i class="fas fa-plus me-1"></i> Add Entry
            </button>
            <button type="button" class="btn btn-light btn-sm fw-semibold">
                <i class="fas fa-file-excel me-1 text-success"></i> Export Excel
            </button>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body py-2">
            <form class="row g-2 align-items-end">
                <div class="col-md-3"><label class="form-label small fw-semibold mb-1">Search</label><input type="text" class="form-control form-control-sm" placeholder="Article, Error Made by, Reason..."></div>
                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">Internal / External</label><select class="form-select form-select-sm"><option value="">All</option><option>External</option><option>Internal</option></select></div>
                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">Error Taken By</label><select class="form-select form-select-sm"><option value="">All</option><option>Sales</option><option>TS</option></select></div>
                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">From Date</label><input type="date" class="form-control form-control-sm"></div>
                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">To Date</label><input type="date" class="form-control form-control-sm"></div>
                <div class="col-md-1"><button type="button" class="btn btn-primary btn-sm w-100"><i class="fas fa-filter"></i></button></div>
            </form>
        </div>
    </div>

    <div class="wk-table-card">
        <div class="table-responsive" style="max-height: 70vh;">
            <table class="table table-bordered table-hover align-middle mb-0 wk-table">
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
                    <tr>
                        <td class="fw-semibold"><?= wk_h($er['sno']) ?></td>
                        <td class="text-nowrap"><?= wk_h($er['week']) ?></td>
                        <td class="text-nowrap"><?= wk_h($er['date']) ?></td>
                        <td><?= wk_h($er['team']) ?></td>
                        <td><?= wk_h($er['dept']) ?></td>
                        <td><?= wk_h($er['taken_by']) ?></td>
                        <td><span class="badge <?= $er['int_ext'] === 'External' ? 'bg-danger' : 'bg-warning text-dark' ?>"><?= wk_h($er['int_ext']) ?></span></td>
                        <td><?= wk_h($er['client']) ?></td>
                        <td class="text-start fw-semibold text-primary"><?= wk_h($er['article']) ?></td>
                        <td><?= wk_h($er['type']) ?></td>
                        <td><?= wk_h($er['subtype'] ?: '—') ?></td>
                        <td><span class="badge <?= $er['yn'] === 'Yes' ? 'bg-success' : 'bg-secondary' ?>"><?= wk_h($er['yn']) ?></span></td>
                        <td class="fw-semibold"><?= wk_h($er['made_by'] ?: '—') ?></td>
                        <td class="text-start"><?= wk_h($er['reason']) ?></td>
                        <td><?= wk_h($er['action'] ?: '—') ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Add Error Log Modal -->
<div class="modal fade" id="addWkErrorLogModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-secondary text-white">
                <h5 class="modal-title"><i class="fas fa-plus-circle me-2"></i>Add Error Log Entry</h5>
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
                    <div class="col-md-3"><label class="form-label small fw-semibold">Error Made by</label><input type="text" class="form-control form-control-sm"></div>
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
