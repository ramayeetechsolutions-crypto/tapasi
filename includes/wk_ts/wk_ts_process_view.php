<?php
require __DIR__ . '/wk_ts_layout.php';

$ts_stage_cols = [
    ['key' => 'word_process',   'label' => 'Word Process'],
    ['key' => 'images_process', 'label' => 'Images Process'],
    ['key' => 'table_process',  'label' => 'Table Process'],
    ['key' => 'idml',           'label' => 'IDML'],
    ['key' => 'paginator',      'label' => 'Paginator'],
    ['key' => 'qc',             'label' => 'QC'],
    ['key' => 'internal_crx_1', 'label' => 'Internal Crx. 1'],
    ['key' => 'qc_crx_chk',     'label' => 'QC Crx. Chk'],
    ['key' => 'internal_crx_2', 'label' => 'Internal Crx. 2'],
];

$sample_rows = [
    [
        'wk' => 'W36', 'sno' => 1, 'rec_date' => '2026-12-12', 'rev_date' => '2026-12-14', 'tat' => '7',
        'journal' => 'IJMY_AOP', 'article_id' => 'IJMY_68_25', 'wk_pe' => 'Kavita',
        'remarks' => 'New Source', 'notes' => '',
        'download_emp' => 'XXX (TPSXXX)', 'download_time' => '14/12/2026 St: 04:50 PM En: 5:15 PM',
        'input_pages' => '35',
        'stages' => [
            'word_process'   => ['status' => 'Completed',  'emp' => 'XXX (TPSXXX)', 'time' => '14/12/2026 St: 05:25 PM En: 6:15 PM'],
            'images_process' => ['status' => 'In Process', 'emp' => 'XXX (TPSXXX)', 'time' => '14/12/2026 St: 05:25 PM En: 6:15 PM'],
            'table_process'  => ['status' => 'In Process', 'emp' => 'XXX (TPSXXX)', 'time' => '14/12/2026 St: 05:25 PM En: 6:15 PM'],
            'idml'           => ['status' => 'In Process', 'emp' => 'XXX (TPSXXX)', 'time' => '14/12/2026 St: 05:25 PM En: 6:15 PM'],
            'paginator'      => ['status' => 'In Process', 'emp' => 'XXX (TPSXXX)', 'time' => '14/12/2026 St: 05:25 PM En: 6:15 PM'],
            'qc'             => ['status' => 'In Process', 'emp' => 'XXX (TPSXXX)', 'time' => '14/12/2026 St: 05:25 PM En: 6:15 PM'],
            'internal_crx_1' => ['status' => 'In Process', 'emp' => 'XXX (TPSXXX)', 'time' => '14/12/2026 St: 05:25 PM En: 6:15 PM'],
            'qc_crx_chk'     => ['status' => 'In Process', 'emp' => 'XXX (TPSXXX)', 'time' => '14/12/2026 St: 05:25 PM En: 6:15 PM'],
            'internal_crx_2' => ['status' => 'In Process', 'emp' => 'XXX (TPSXXX)', 'time' => '14/12/2026 St: 05:25 PM En: 6:15 PM'],
        ],
        'uploaded_by' => 'XXX (TPSXXX)', 'uploaded_dt' => '2026-12-15', 'end_tat' => '1'
    ],
    [
        'wk' => 'W36', 'sno' => 2, 'rec_date' => '2026-12-12', 'rev_date' => '2026-12-14', 'tat' => '7',
        'journal' => 'IJMY_AOP', 'article_id' => 'IJMY_69_25', 'wk_pe' => 'Kavita',
        'remarks' => 'Query', 'notes' => 'Mail (To move to TS Query Sheet)',
        'download_emp' => 'XXX (TPSXXX)', 'download_time' => '',
        'input_pages' => '35',
        'stages' => [
            'word_process'   => ['status' => 'Need to Assign', 'emp' => 'XXX (TPSXXX)', 'time' => ''],
            'images_process' => ['status' => 'Need to Assign', 'emp' => '', 'time' => ''],
            'table_process'  => ['status' => 'Need to Assign', 'emp' => '', 'time' => ''],
            'idml'           => ['status' => 'Need to Assign', 'emp' => '', 'time' => ''],
            'paginator'      => ['status' => 'Need to Assign', 'emp' => '', 'time' => ''],
            'qc'             => ['status' => 'Need to Assign', 'emp' => '', 'time' => ''],
            'internal_crx_1' => ['status' => 'Need to Assign', 'emp' => '', 'time' => ''],
            'qc_crx_chk'     => ['status' => 'Need to Assign', 'emp' => '', 'time' => ''],
            'internal_crx_2' => ['status' => 'Need to Assign', 'emp' => '', 'time' => ''],
        ],
        'uploaded_by' => '', 'uploaded_dt' => '', 'end_tat' => ''
    ],
];
?>
    <div class="wk-ts-header-bar">
        <div class="d-flex align-items-center gap-2">
            <h4><i class="fas fa-tasks me-2"></i>TS Process — Job Entry &amp; Assign</h4>
            <span class="badge <?= $wk_ts_role_badge_cls ?>"><?= wk_ts_h($wk_ts_role_badge) ?> View</span>
        </div>
        <div class="d-flex gap-2">
            <?php if ($wk_ts_is_lead): ?>
            <button type="button" class="btn btn-success btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#addWkTsJobModal">
                <i class="fas fa-plus me-1"></i> Add Job
            </button>
            <?php endif; ?>
            <button type="button" class="btn btn-light btn-sm fw-semibold" onclick="wkTsExportCsv('tsProcessTable', 'ts_process.csv')">
                <i class="fas fa-file-excel me-1 text-success"></i> Export Excel
            </button>
        </div>
    </div>

    <!-- Filters -->
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body py-2" id="tsProcessFilters">
            <form class="row g-2 align-items-end" onsubmit="return false;">
                <div class="col-md-3">
                    <label class="form-label small fw-semibold mb-1">Search</label>
                    <input type="text" class="form-control form-control-sm" data-filter="search" placeholder="Journal, Article ID, WK PE..." oninput="wkTsFilterTable('tsProcessTable', 'tsProcessFilters')">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">Remarks</label>
                    <select class="form-select form-select-sm" data-filter="remarks" onchange="wkTsFilterTable('tsProcessTable', 'tsProcessFilters')">
                        <option value="">All Remarks</option>
                        <option value="New Source">New Source</option>
                        <option value="Query">Query</option>
                        <option value="Hold">Hold</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">Employee</label>
                    <select class="form-select form-select-sm" data-filter="emp" onchange="wkTsFilterTable('tsProcessTable', 'tsProcessFilters')">
                        <option value="">All Employees</option>
                        <?php foreach ($wk_ts_employees as $emp): ?>
                            <option value="<?= wk_ts_h($emp['username']) ?>"><?= wk_ts_h($emp['name']) ?> (<?= wk_ts_h($emp['username']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">From Date</label>
                    <input type="date" class="form-control form-control-sm" data-filter="from" onchange="wkTsFilterTable('tsProcessTable', 'tsProcessFilters')">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">To Date</label>
                    <input type="date" class="form-control form-control-sm" data-filter="to" onchange="wkTsFilterTable('tsProcessTable', 'tsProcessFilters')">
                </div>
                <div class="col-md-1 d-flex gap-1">
                    <button type="button" class="btn btn-primary btn-sm w-100" onclick="wkTsFilterTable('tsProcessTable', 'tsProcessFilters')"><i class="fas fa-filter"></i></button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="wkTsResetFilter('tsProcessTable', 'tsProcessFilters')"><i class="fas fa-undo"></i></button>
                </div>
            </form>
        </div>
    </div>

    <!-- TS Process Table -->
    <div class="wk-table-card">
        <div class="table-responsive" style="max-height: 70vh;">
            <table id="tsProcessTable" class="table table-bordered table-hover align-middle mb-0 wk-table">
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
                        <th style="min-width: 170px;">Download</th>
                        <th>Input Pages</th>
                        <?php foreach ($ts_stage_cols as $sc): ?>
                            <th style="min-width: 185px;"><?= wk_ts_h($sc['label']) ?></th>
                        <?php endforeach; ?>
                        <th>Uploaded By</th>
                        <th>Uploaded Date</th>
                        <th>TAT</th>
                        <?php if ($wk_ts_can_delete): ?>
                            <th>Action</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($sample_rows as $row): ?>
                        <tr data-date="<?= wk_ts_h($row['rec_date']) ?>" data-filter-remarks="<?= wk_ts_h($row['remarks']) ?>">
                            <td><span class="badge bg-light text-dark border"><?= wk_ts_h($row['wk']) ?></span></td>
                            <td><?= (int)$row['sno'] ?></td>
                            <td class="text-nowrap"><?= wk_ts_h($row['rec_date']) ?></td>
                            <td class="text-nowrap"><?= wk_ts_h($row['rev_date']) ?></td>
                            <td><?= wk_ts_h($row['tat']) ?></td>
                            <td class="fw-semibold text-primary text-nowrap"><?= wk_ts_h($row['journal']) ?></td>
                            <td class="fw-semibold text-nowrap"><?= wk_ts_h($row['article_id']) ?></td>
                            <td><?= wk_ts_h($row['wk_pe']) ?></td>
                            <td>
                                <?php if ($wk_ts_is_lead): ?>
                                    <select class="form-select form-select-sm" style="min-width: 135px; font-size: 11px;">
                                        <option value="">Select</option>
                                        <option <?= $row['remarks'] === 'New Source' ? 'selected' : '' ?>>New Source</option>
                                        <option <?= $row['remarks'] === 'Query' ? 'selected' : '' ?>>Query (Move to TS Query Sheet)</option>
                                        <option>Hold</option>
                                    </select>
                                <?php else: ?>
                                    <span class="badge <?= $row['remarks'] === 'Query' ? 'bg-warning text-dark' : 'bg-secondary' ?>">
                                        <?= wk_ts_h($row['remarks'] ?: '—') ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td class="text-start" style="min-width: 140px;"><?= $row['notes'] !== '' ? wk_ts_h($row['notes']) : '<span class="text-muted">—</span>' ?></td>

                            <!-- Download stage -->
                            <td>
                                <?php if ($wk_ts_is_lead): ?>
                                    <select class="form-select form-select-sm mb-1" style="font-size: 11px;">
                                        <option value="">Assign Downloader</option>
                                        <?php if ($row['download_emp'] !== ''): ?>
                                            <option selected><?= wk_ts_h($row['download_emp']) ?></option>
                                        <?php endif; ?>
                                        <?php foreach ($wk_ts_employees as $emp): ?>
                                            <option value="<?= wk_ts_h($emp['username']) ?>"><?= wk_ts_h($emp['name']) ?> (<?= wk_ts_h($emp['username']) ?>)</option>
                                        <?php endforeach; ?>
                                    </select>
                                <?php else: ?>
                                    <div class="fw-semibold" style="font-size: 11px;"><?= wk_ts_h($row['download_emp'] ?: 'Unassigned') ?></div>
                                <?php endif; ?>
                                <?php if ($row['download_time'] !== ''): ?>
                                    <div class="text-muted" style="font-size: 10px; line-height: 1.2;"><?= wk_ts_h($row['download_time']) ?></div>
                                <?php endif; ?>
                            </td>

                            <!-- Input Pages -->
                            <td>
                                <?php if ($wk_ts_is_lead): ?>
                                    <input type="number" class="form-control form-control-sm text-center fw-bold" style="width: 68px; font-size: 11px;" value="<?= wk_ts_h($row['input_pages']) ?>">
                                <?php else: ?>
                                    <span class="fw-bold"><?= wk_ts_h($row['input_pages']) ?></span>
                                <?php endif; ?>
                            </td>

                            <!-- 9 TS Stages -->
                            <?php foreach ($ts_stage_cols as $sc):
                                $st = $row['stages'][$sc['key']] ?? ['status' => 'Need to Assign', 'emp' => '', 'time' => ''];
                                $stCls = '';
                                if ($st['status'] === 'In Process') $stCls = 'wk-st-inprocess';
                                elseif ($st['status'] === 'Completed') $stCls = 'wk-st-completed';
                                elseif ($st['status'] === 'Pending') $stCls = 'wk-st-pending';
                            ?>
                                <td class="<?= $stCls ?>">
                                    <?php if ($wk_ts_is_lead): ?>
                                        <select class="form-select form-select-sm mb-1" style="font-size: 11px;">
                                            <option value="">Assign Employee</option>
                                            <?php if ($st['emp'] !== ''): ?>
                                                <option selected><?= wk_ts_h($st['emp']) ?></option>
                                            <?php endif; ?>
                                            <?php foreach ($wk_ts_employees as $emp): ?>
                                                <option value="<?= wk_ts_h($emp['username']) ?>"><?= wk_ts_h($emp['name']) ?> (<?= wk_ts_h($emp['username']) ?>)</option>
                                            <?php endforeach; ?>
                                        </select>
                                        <select class="form-select form-select-sm mb-1" style="font-size: 10px;">
                                            <option <?= $st['status'] === 'Need to Assign' ? 'selected' : '' ?>>Need to Assign</option>
                                            <option <?= $st['status'] === 'In Process' ? 'selected' : '' ?>>In Process</option>
                                            <option <?= $st['status'] === 'Completed' ? 'selected' : '' ?>>Completed</option>
                                            <option <?= $st['status'] === 'Pending' ? 'selected' : '' ?>>Pending</option>
                                        </select>
                                    <?php else: ?>
                                        <div class="fw-semibold mb-1" style="font-size: 11px;"><?= wk_ts_h($st['emp'] ?: 'Unassigned') ?></div>
                                        <select class="form-select form-select-sm mb-1" style="font-size: 10px;" title="Update Stage Status">
                                            <option <?= $st['status'] === 'Need to Assign' ? 'selected' : '' ?>>Need to Assign</option>
                                            <option <?= $st['status'] === 'In Process' ? 'selected' : '' ?>>In Process</option>
                                            <option <?= $st['status'] === 'Completed' ? 'selected' : '' ?>>Completed</option>
                                            <option <?= $st['status'] === 'Pending' ? 'selected' : '' ?>>Pending</option>
                                        </select>
                                    <?php endif; ?>
                                    <?php if ($st['time'] !== ''): ?>
                                        <div style="font-size: 10px; line-height: 1.2;"><?= wk_ts_h($st['time']) ?></div>
                                    <?php endif; ?>
                                </td>
                            <?php endforeach; ?>

                            <td><?= $row['uploaded_by'] !== '' ? wk_ts_h($row['uploaded_by']) : '<span class="text-muted">—</span>' ?></td>
                            <td class="text-nowrap"><?= $row['uploaded_dt'] !== '' ? wk_ts_h($row['uploaded_dt']) : '<span class="text-muted">—</span>' ?></td>
                            <td><?= $row['end_tat'] !== '' ? '<span class="badge bg-info text-dark">' . wk_ts_h($row['end_tat']) . '</span>' : '<span class="text-muted">—</span>' ?></td>
                            <?php if ($wk_ts_can_delete): ?>
                            <td>
                                <button type="button" class="btn btn-outline-danger btn-sm" title="Delete Job (TL Only)" style="font-size: 11px;">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php if ($wk_ts_is_lead): ?>
<!-- Add Job Modal (TL & SubTL Only) -->
<div class="modal fade" id="addWkTsJobModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title"><i class="fas fa-plus-circle me-2"></i>Add WK-TS Job</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-2">
                    <div class="col-md-3"><label class="form-label small fw-semibold">WK</label><input type="text" class="form-control form-control-sm" placeholder="e.g. W36"></div>
                    <div class="col-md-3"><label class="form-label small fw-semibold">Rec. Date</label><input type="date" class="form-control form-control-sm"></div>
                    <div class="col-md-3"><label class="form-label small fw-semibold">Revised Date</label><input type="date" class="form-control form-control-sm"></div>
                    <div class="col-md-3"><label class="form-label small fw-semibold">TAT (Days)</label><input type="number" class="form-control form-control-sm" placeholder="e.g. 7"></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Journal</label><input type="text" class="form-control form-control-sm" placeholder="e.g. IJMY_AOP"></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Article ID</label><input type="text" class="form-control form-control-sm" placeholder="e.g. IJMY_68_25"></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">WK PE</label><input type="text" class="form-control form-control-sm" placeholder="e.g. Kavita"></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Input Pages</label><input type="number" class="form-control form-control-sm" placeholder="e.g. 35"></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Remarks</label><select class="form-select form-select-sm"><option value="">Select</option><option>New Source</option><option>Query</option><option>Hold</option></select></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Download By</label><select class="form-select form-select-sm"><option value="">Select Employee</option><?php foreach ($wk_ts_employees as $emp): ?><option value="<?= wk_ts_h($emp['username']) ?>"><?= wk_ts_h($emp['name']) ?></option><?php endforeach; ?></select></div>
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
<?php endif; ?>
