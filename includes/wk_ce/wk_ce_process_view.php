<?php
require __DIR__ . '/wk_ce_layout.php';

$sample_rows = [
    [
        'sno' => 1, 'rec_date' => '2026-12-12', 'rev_date' => '2026-12-14', 'tat' => '2',
        'journal' => 'IJMY', 'article_id' => 'IJMY_68_25', 'jow_mail' => 'JOW', 'wk_pe' => 'Kavita',
        'process' => 'TE+CE', 'us_uk' => 'US', 'remarks' => 'New Source', 'notes' => '',
        'priority' => 'Urgent: 15/12/2026', 'ref_cnt' => '70', 'tbl_cnt' => '5', 'fm_cnt' => '10',
        'content_wc' => '3500', 'ce_wc' => '3500', 'fqa_cnt' => '1', 'le_wc' => '3500',
        'le_fqa_wc' => '3500', 'final_wc' => '4000', 'status' => 'Uploaded',
        'uploaded_by' => 'Saranya', 'uploaded_dt' => '2026-12-15', 'end_tat' => '1',
        'emp' => 'V. Dharani (TPS058)', 'time' => '14/12/2026 St: 05:25 PM En: 6:15 PM', 'stage_status' => 'In Process'
    ],
    [
        'sno' => 2, 'rec_date' => '2026-12-12', 'rev_date' => '2026-12-14', 'tat' => '2',
        'journal' => 'IJMY', 'article_id' => 'IJMY_46_25', 'jow_mail' => 'JOW', 'wk_pe' => 'Kavita',
        'process' => 'TE+CE', 'us_uk' => 'US', 'remarks' => 'Query', 'notes' => 'Mail',
        'priority' => 'Urgent: 15/12/2026', 'ref_cnt' => '', 'tbl_cnt' => '', 'fm_cnt' => '',
        'content_wc' => '', 'ce_wc' => '', 'fqa_cnt' => '', 'le_wc' => '',
        'le_fqa_wc' => '', 'final_wc' => '', 'status' => '',
        'uploaded_by' => '', 'uploaded_dt' => '', 'end_tat' => '',
        'emp' => '', 'time' => '', 'stage_status' => 'Need to Assign'
    ]
];

$stage_cols = [
    ['label' => 'REF Assignment',     'count_label' => 'REF Count',         'count_key' => 'ref_cnt'],
    ['label' => 'Table Assignment',   'count_label' => 'Table Count',       'count_key' => 'tbl_cnt'],
    ['label' => 'FM Assignment',      'count_label' => 'FM Count',          'count_key' => 'fm_cnt'],
    ['label' => 'Content Assignment', 'count_label' => 'Content Word Count','count_key' => 'content_wc'],
    ['label' => 'CE Assignment',      'count_label' => 'CE Word Count',     'count_key' => 'ce_wc'],
    ['label' => 'FQA Assignment',     'count_label' => 'FQA Count',         'count_key' => 'fqa_cnt'],
    ['label' => 'LE Assignment',      'count_label' => 'LE Word Count',     'count_key' => 'le_wc'],
    ['label' => 'LE FQA',             'count_label' => 'LE FQA Word Count', 'count_key' => 'le_fqa_wc'],
];
?>
    <div class="wk-ce-header-bar">
        <h4><i class="fas fa-tasks me-2"></i>CE Process — Job Entry &amp; Assign</h4>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-success btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#addWkCeJobModal">
                <i class="fas fa-plus me-1"></i> Add Job
            </button>
            <button type="button" class="btn btn-light btn-sm fw-semibold">
                <i class="fas fa-file-excel me-1 text-success"></i> Export Excel
            </button>
        </div>
    </div>

    <!-- Filters -->
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body py-2">
            <form class="row g-2 align-items-end">
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">Search</label>
                    <input type="text" class="form-control form-control-sm" placeholder="Journal, Article ID, WK PE...">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">Process</label>
                    <select class="form-select form-select-sm">
                        <option value="">All Processes</option>
                        <option>TE+CE</option>
                        <option>CE</option>
                        <option>TE</option>
                    </select>
                </div>
                <div class="col-md-1">
                    <label class="form-label small fw-semibold mb-1">US/UK</label>
                    <select class="form-select form-select-sm">
                        <option value="">All</option>
                        <option>US</option>
                        <option>UK</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">Employee</label>
                    <select class="form-select form-select-sm">
                        <option value="">All Employees</option>
                        <?php foreach ($wk_employees as $emp): ?>
                            <option value="<?= wk_h($emp['username']) ?>"><?= wk_h($emp['name']) ?> (<?= wk_h($emp['username']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">From Date</label>
                    <input type="date" class="form-control form-control-sm">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">To Date</label>
                    <input type="date" class="form-control form-control-sm">
                </div>
                <div class="col-md-1 d-flex gap-1">
                    <button type="button" class="btn btn-primary btn-sm w-100"><i class="fas fa-filter"></i></button>
                    <button type="reset" class="btn btn-outline-secondary btn-sm"><i class="fas fa-undo"></i></button>
                </div>
            </form>
        </div>
    </div>

    <!-- CE Process Table -->
    <div class="wk-table-card">
        <div class="table-responsive" style="max-height: 70vh;">
            <table class="table table-bordered table-hover align-middle mb-0 wk-table">
                <thead style="position: sticky; top: 0; z-index: 5;">
                    <tr>
                        <th>S.No</th>
                        <th>Rec. Date</th>
                        <th>Revised Date</th>
                        <th>TAT</th>
                        <th>Journal</th>
                        <th>Article ID</th>
                        <th>JOW/Mail</th>
                        <th>WK PE</th>
                        <th>Process</th>
                        <th>US/UK</th>
                        <th>Remarks</th>
                        <th>Notes</th>
                        <th>Priority</th>
                        <?php foreach ($stage_cols as $sc): ?>
                            <th style="min-width: 175px;"><?= wk_h($sc['label']) ?></th>
                            <th><?= wk_h($sc['count_label']) ?></th>
                        <?php endforeach; ?>
                        <th>Final Word Count</th>
                        <th>Status</th>
                        <th>Uploaded By</th>
                        <th>Uploaded Date/TAT</th>
                        <th>TAT</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($sample_rows as $row): ?>
                        <tr>
                            <td><?= $row['sno'] ?></td>
                            <td class="text-nowrap"><?= wk_h($row['rec_date']) ?></td>
                            <td class="text-nowrap"><?= wk_h($row['rev_date']) ?></td>
                            <td><?= wk_h($row['tat']) ?></td>
                            <td class="fw-semibold text-primary"><?= wk_h($row['journal']) ?></td>
                            <td class="fw-semibold"><?= wk_h($row['article_id']) ?></td>
                            <td><?= wk_h($row['jow_mail']) ?></td>
                            <td><?= wk_h($row['wk_pe']) ?></td>
                            <td><span class="badge bg-secondary"><?= wk_h($row['process']) ?></span></td>
                            <td><?= wk_h($row['us_uk']) ?></td>
                            <td>
                                <select class="form-select form-select-sm" style="min-width: 120px; font-size: 11px;">
                                    <option value="">Select</option>
                                    <option <?= $row['remarks'] === 'New Source' ? 'selected' : '' ?>>New Source</option>
                                    <option <?= $row['remarks'] === 'Query' ? 'selected' : '' ?>>Query (Move to Query Sheet)</option>
                                    <option>Hold</option>
                                </select>
                            </td>
                            <td><?= $row['notes'] !== '' ? wk_h($row['notes']) : '<span class="text-muted">—</span>' ?></td>
                            <td class="text-nowrap"><span class="badge bg-danger"><?= wk_h($row['priority']) ?></span></td>
                            <?php foreach ($stage_cols as $sc): ?>
                                <?php $is_ip = ($row['stage_status'] === 'In Process'); ?>
                                <td class="<?= $is_ip ? 'wk-st-inprocess' : '' ?>" style="min-width: 175px;">
                                    <select class="form-select form-select-sm mb-1" style="font-size: 11px;">
                                        <option value="">Assign Employee</option>
                                        <?php if ($row['emp'] !== ''): ?>
                                            <option selected><?= wk_h($row['emp']) ?></option>
                                        <?php endif; ?>
                                        <?php foreach ($wk_employees as $emp): ?>
                                            <option value="<?= wk_h($emp['username']) ?>"><?= wk_h($emp['name']) ?> (<?= wk_h($emp['username']) ?>)</option>
                                        <?php endforeach; ?>
                                    </select>
                                    <?php if ($row['time'] !== ''): ?>
                                        <div style="font-size: 10px; line-height: 1.2;"><?= wk_h($row['time']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <input type="number" class="form-control form-control-sm text-center" style="width: 68px; font-size: 11px;" value="<?= wk_h($row[$sc['count_key']]) ?>">
                                </td>
                            <?php endforeach; ?>
                            <td><input type="number" class="form-control form-control-sm text-center fw-bold" style="width: 75px; font-size: 11px;" value="<?= wk_h($row['final_wc']) ?>"></td>
                            <td><?= $row['status'] !== '' ? '<span class="badge bg-success">' . wk_h($row['status']) . '</span>' : '<span class="text-muted">—</span>' ?></td>
                            <td><?= $row['uploaded_by'] !== '' ? wk_h($row['uploaded_by']) : '<span class="text-muted">—</span>' ?></td>
                            <td class="text-nowrap"><?= $row['uploaded_dt'] !== '' ? wk_h($row['uploaded_dt']) : '<span class="text-muted">—</span>' ?></td>
                            <td><?= $row['end_tat'] !== '' ? wk_h($row['end_tat']) : '<span class="text-muted">—</span>' ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Add Job Modal (UI) -->
<div class="modal fade" id="addWkCeJobModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title"><i class="fas fa-plus-circle me-2"></i>Add WK-CE Job</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-2">
                    <div class="col-md-4"><label class="form-label small fw-semibold">Rec. Date</label><input type="date" class="form-control form-control-sm"></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Revised Date</label><input type="date" class="form-control form-control-sm"></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Journal</label><input type="text" class="form-control form-control-sm" placeholder="e.g. IJMY"></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Article ID</label><input type="text" class="form-control form-control-sm" placeholder="e.g. IJMY_68_25"></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">JOW/Mail</label><select class="form-select form-select-sm"><option>JOW</option><option>Mail</option></select></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">WK PE</label><input type="text" class="form-control form-control-sm"></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Process</label><select class="form-select form-select-sm"><option>TE+CE</option><option>CE</option><option>TE</option></select></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">US/UK</label><select class="form-select form-select-sm"><option>US</option><option>UK</option></select></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Priority</label><input type="text" class="form-control form-control-sm" placeholder="Urgent: DD/MM/YYYY"></div>
                    <div class="col-12"><label class="form-label small fw-semibold">Notes</label><textarea class="form-control form-control-sm" rows="2"></textarea></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-success btn-sm" data-bs-dismiss="modal">Save Job</button>
            </div>
        </div>
    </div>
</div>
