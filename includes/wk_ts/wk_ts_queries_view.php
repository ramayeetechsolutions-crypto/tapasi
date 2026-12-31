<?php
require __DIR__ . '/wk_ts_layout.php';

$stage_labels = [
    'Download', 'Input Pages', 'Word Process', 'Images Process', 'Table Process',
    'IDML', 'Paginator', 'QC', 'Internal Crx. 1', 'QC Crx. Chk', 'Internal Crx. 2'
];
?>
    <div class="wk-ts-header-bar">
        <div class="d-flex align-items-center gap-2">
            <h4><i class="fas fa-question-circle me-2"></i>TS Queries</h4>
            <span class="badge <?= $wk_ts_role_badge_cls ?>"><?= wk_ts_h($wk_ts_role_badge) ?> View</span>
        </div>
        <span class="small opacity-75">
            <?= $wk_ts_is_lead ? 'If Resolved, move back to TS Process' : 'Track & reply to TS Article Queries' ?>
        </span>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body py-2" id="tsQueriesFilters">
            <form class="row g-2 align-items-end" onsubmit="return false;">
                <div class="col-md-3"><label class="form-label small fw-semibold mb-1">Search</label><input type="text" class="form-control form-control-sm" data-filter="search" placeholder="Journal, Article ID, WK PE..." oninput="wkTsFilterTable('tsQueriesTable', 'tsQueriesFilters')"></div>
                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">Remarks</label><select class="form-select form-select-sm" data-filter="remarks" onchange="wkTsFilterTable('tsQueriesTable', 'tsQueriesFilters')"><option value="">All</option><option>Query</option><option>Query Resolved</option></select></div>
                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">From Date</label><input type="date" class="form-control form-control-sm" data-filter="from" onchange="wkTsFilterTable('tsQueriesTable', 'tsQueriesFilters')"></div>
                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">To Date</label><input type="date" class="form-control form-control-sm" data-filter="to" onchange="wkTsFilterTable('tsQueriesTable', 'tsQueriesFilters')"></div>
                <div class="col-md-1 d-flex gap-1">
                    <button type="button" class="btn btn-primary btn-sm w-100" onclick="wkTsFilterTable('tsQueriesTable', 'tsQueriesFilters')"><i class="fas fa-filter"></i></button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="wkTsResetFilter('tsQueriesTable', 'tsQueriesFilters')"><i class="fas fa-undo"></i></button>
                </div>
            </form>
        </div>
    </div>

    <div class="wk-table-card">
        <div class="table-responsive" style="max-height: 70vh;">
            <table id="tsQueriesTable" class="table table-bordered table-hover align-middle mb-0 wk-table">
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
                        <?php foreach ($stage_labels as $sl): ?>
                            <th><?= wk_ts_h($sl) ?></th>
                        <?php endforeach; ?>
                        <th>Uploaded By</th>
                        <th>Uploaded Date</th>
                        <th>TAT</th>
                        <th>Action</th>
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
                        <td><span class="badge bg-warning text-dark">Query</span></td>
                        <td>Mail</td>
                        <td>XXX (TPSXXX)</td>
                        <td class="fw-bold">35</td>
                        <?php for ($i = 2; $i < count($stage_labels); $i++): ?>
                            <td class="text-muted">—</td>
                        <?php endfor; ?>
                        <td class="text-muted">—</td>
                        <td class="text-muted">—</td>
                        <td class="text-muted">—</td>
                        <td>
                            <?php if ($wk_ts_is_lead): ?>
                                <button type="button" class="btn btn-sm btn-primary text-nowrap" style="font-size: 11px;">
                                    <i class="fas fa-arrow-right me-1"></i> Move to TS Process
                                </button>
                            <?php else: ?>
                                <button type="button" class="btn btn-sm btn-outline-success text-nowrap" style="font-size: 11px;">
                                    <i class="fas fa-comment-dots me-1"></i> Reply / Resolve
                                </button>
                            <?php endif; ?>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>
