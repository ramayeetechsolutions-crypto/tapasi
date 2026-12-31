<?php
require __DIR__ . '/wk_ts_layout.php';

$client_reports = [
    [
        'month' => '08/10/2026 (For Sep 2026)',
        'date' => '2026-09-10',
        'journal' => 'Journal of Minimal Access Surgery',
        'pubcode' => 'JMAS',
        'sr_pe' => 'Azhar',
        'pe' => 'Trupti',
        'vendor' => 'TAPASI',
        'concern_type' => 'Quality: Pagination',
        'short_desc' => 'JMAS_450_25 : CRF query not raised for author Rebecca Fish',
        'vendor_comments' => 'CRF query',
        'error_accepted' => 'Yes',
        'root_cause' => 'We mistakenly copied the incorrect author name when inserting author query',
        'corrective_action' => 'We will be more vigilant and thorough in cross-checking CRF requirements moving forward to prevent this from happening again.',
        'error_done_by' => 'XXX (TPSXXX)'
    ],
    [
        'month' => '08/10/2026 (For Sep 2026)',
        'date' => '2026-09-14',
        'journal' => 'Journal of Madras Medical College - Medicine',
        'pubcode' => 'JMMC',
        'sr_pe' => 'Sanjiv',
        'pe' => 'Laxmikant',
        'vendor' => 'TAPASI',
        'concern_type' => 'Quality: Pagination',
        'short_desc' => 'JMMCMED_32_26 | Figures were renumbered but actual figures were kept as is due to which there was mismatch',
        'vendor_comments' => 'Figures renumbered',
        'error_accepted' => 'No',
        'root_cause' => 'We have renumbered in figure citations as well as the figure legends, and we have raised a reordering query in the text accordingly.',
        'corrective_action' => '',
        'error_done_by' => 'XXX (TPSXXX)'
    ]
];
?>
    <div class="wk-ts-header-bar">
        <div class="d-flex align-items-center gap-2">
            <h4><i class="fas fa-table me-2"></i>Client Report (WK-TS)</h4>
            <span class="badge <?= $wk_ts_role_badge_cls ?>"><?= wk_ts_h($wk_ts_role_badge) ?> View</span>
        </div>
        <div class="d-flex gap-2">
            <?php if ($wk_ts_is_lead): ?>
            <button type="button" class="btn btn-success btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#addTsClientReportModal">
                <i class="fas fa-plus me-1"></i> Add Entry
            </button>
            <?php endif; ?>
            <button type="button" class="btn btn-light btn-sm fw-semibold" onclick="wkTsExportCsv('tsClientReportTable', 'ts_client_report.csv')">
                <i class="fas fa-file-excel me-1 text-success"></i> Export Excel
            </button>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body py-2" id="tsClientReportFilters">
            <form class="row g-2 align-items-end" onsubmit="return false;">
                <div class="col-md-3"><label class="form-label small fw-semibold mb-1">Search</label><input type="text" class="form-control form-control-sm" data-filter="search" placeholder="Pubcode, Journal, PE, Error done by..." oninput="wkTsFilterTable('tsClientReportTable', 'tsClientReportFilters')"></div>
                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">Type of Concern</label><select class="form-select form-select-sm" data-filter="concern" onchange="wkTsFilterTable('tsClientReportTable', 'tsClientReportFilters')"><option value="">All</option><option>Quality: Pagination</option><option>TAT</option></select></div>
                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">Accepted?</label><select class="form-select form-select-sm" data-filter="accepted" onchange="wkTsFilterTable('tsClientReportTable', 'tsClientReportFilters')"><option value="">All</option><option>Yes</option><option>No</option></select></div>
                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">From Date</label><input type="date" class="form-control form-control-sm" data-filter="from" onchange="wkTsFilterTable('tsClientReportTable', 'tsClientReportFilters')"></div>
                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">To Date</label><input type="date" class="form-control form-control-sm" data-filter="to" onchange="wkTsFilterTable('tsClientReportTable', 'tsClientReportFilters')"></div>
                <div class="col-md-1 d-flex gap-1">
                    <button type="button" class="btn btn-primary btn-sm w-100" onclick="wkTsFilterTable('tsClientReportTable', 'tsClientReportFilters')"><i class="fas fa-filter"></i></button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="wkTsResetFilter('tsClientReportTable', 'tsClientReportFilters')"><i class="fas fa-undo"></i></button>
                </div>
            </form>
        </div>
    </div>

    <div class="wk-table-card">
        <div class="table-responsive" style="max-height: 70vh;">
            <table id="tsClientReportTable" class="table table-bordered table-hover align-middle mb-0 wk-table">
                <thead style="position: sticky; top: 0; z-index: 5;">
                    <tr>
                        <th>Month</th>
                        <th>Date</th>
                        <th>Journal (Auto generated)</th>
                        <th>Pubcode (First enter here)</th>
                        <th>Sr. PE</th>
                        <th>PE</th>
                        <th>Vendor</th>
                        <th>Type of concern</th>
                        <th style="min-width: 240px;">Short description of concern</th>
                        <th>Vendor Comments</th>
                        <th>Error accepted by Vendor? (Yes/No)</th>
                        <th style="min-width: 220px;">Root cause</th>
                        <th style="min-width: 220px;">Corrective action</th>
                        <th>Error done by</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($client_reports as $cr): ?>
                        <tr data-date="<?= wk_ts_h($cr['date']) ?>" data-filter-concern="<?= wk_ts_h($cr['concern_type']) ?>" data-filter-accepted="<?= wk_ts_h($cr['error_accepted']) ?>">
                            <td class="text-nowrap fw-semibold"><?= wk_ts_h($cr['month']) ?></td>
                            <td class="text-nowrap"><?= wk_ts_h($cr['date']) ?></td>
                            <td class="text-start fw-semibold text-primary"><?= wk_ts_h($cr['journal']) ?></td>
                            <td class="fw-bold"><?= wk_ts_h($cr['pubcode']) ?></td>
                            <td><?= wk_ts_h($cr['sr_pe']) ?></td>
                            <td><?= wk_ts_h($cr['pe']) ?></td>
                            <td><span class="badge bg-dark"><?= wk_ts_h($cr['vendor']) ?></span></td>
                            <td class="text-nowrap"><span class="badge bg-info text-dark"><?= wk_ts_h($cr['concern_type']) ?></span></td>
                            <td class="text-start" style="white-space: normal;"><?= wk_ts_h($cr['short_desc']) ?></td>
                            <td><?= wk_ts_h($cr['vendor_comments']) ?></td>
                            <td>
                                <span class="badge <?= $cr['error_accepted'] === 'Yes' ? 'bg-danger' : 'bg-success' ?>">
                                    <?= wk_ts_h($cr['error_accepted']) ?>
                                </span>
                            </td>
                            <td class="text-start" style="white-space: normal;"><?= wk_ts_h($cr['root_cause']) ?></td>
                            <td class="text-start" style="white-space: normal;"><?= $cr['corrective_action'] !== '' ? wk_ts_h($cr['corrective_action']) : '<span class="text-muted">—</span>' ?></td>
                            <td class="fw-semibold"><?= wk_ts_h($cr['error_done_by']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php if ($wk_ts_is_lead): ?>
<!-- Add Client Report Entry Modal -->
<div class="modal fade" id="addTsClientReportModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title"><i class="fas fa-plus-circle me-2"></i>Add Client Report Entry (WK-TS)</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-2">
                    <div class="col-md-4"><label class="form-label small fw-semibold">Date</label><input type="date" class="form-control form-control-sm"></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Pubcode</label><input type="text" class="form-control form-control-sm" placeholder="e.g. JMAS"></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Journal (Auto generated)</label><input type="text" class="form-control form-control-sm"></div>
                    <div class="col-md-3"><label class="form-label small fw-semibold">Sr. PE</label><input type="text" class="form-control form-control-sm"></div>
                    <div class="col-md-3"><label class="form-label small fw-semibold">PE</label><input type="text" class="form-control form-control-sm"></div>
                    <div class="col-md-3"><label class="form-label small fw-semibold">Vendor</label><input type="text" class="form-control form-control-sm" value="TAPASI"></div>
                    <div class="col-md-3"><label class="form-label small fw-semibold">Type of concern</label><input type="text" class="form-control form-control-sm" placeholder="Quality: Pagination"></div>
                    <div class="col-md-6"><label class="form-label small fw-semibold">Vendor Comments</label><input type="text" class="form-control form-control-sm"></div>
                    <div class="col-md-3"><label class="form-label small fw-semibold">Error accepted?</label><select class="form-select form-select-sm"><option>Yes</option><option>No</option></select></div>
                    <div class="col-md-3"><label class="form-label small fw-semibold">Error done by</label><select class="form-select form-select-sm"><option value="">Select Employee</option><?php foreach ($wk_ts_employees as $emp): ?><option><?= wk_ts_h($emp['name']) ?></option><?php endforeach; ?></select></div>
                    <div class="col-12"><label class="form-label small fw-semibold">Short description of concern</label><textarea class="form-control form-control-sm" rows="2"></textarea></div>
                    <div class="col-md-6"><label class="form-label small fw-semibold">Root cause</label><textarea class="form-control form-control-sm" rows="2"></textarea></div>
                    <div class="col-md-6"><label class="form-label small fw-semibold">Corrective action</label><textarea class="form-control form-control-sm" rows="2"></textarea></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-success btn-sm" data-bs-dismiss="modal">Save Entry</button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>
