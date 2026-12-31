<?php
require __DIR__ . '/wk_ts_layout.php';

if (!$wk_ts_can_invoice):
?>
    <div class="alert alert-warning shadow-sm d-flex align-items-center justify-content-between">
        <div>
            <i class="fas fa-lock me-2"></i>
            <strong>Restricted Section:</strong> TS Invoice is accessible only to the Team Lead (TL).
        </div>
        <a href="wk_ts.php" class="btn btn-sm btn-outline-dark">Back to WK-TS Dashboard</a>
    </div>
</div>
<?php
    return;
endif;

$invoice_rows = [
    ['sno' => 1, 'full_name' => 'Indian Journal of Urology',                    'pubcode' => 'IJOU', 'manuscript_id' => 'iju_86_26',    'particulars' => 'iju_AOP',  'code' => '0970-1591', 'pe' => 'Usha',     'rec_dt' => '2026-09-17', 'upl_dt' => '2026-10-22', 'pages' => '15', 'remarks' => ''],
    ['sno' => 2, 'full_name' => 'Cancer Research, Statistics, and Treatment',     'pubcode' => 'CRST', 'manuscript_id' => 'crst_64_26',   'particulars' => 'crst_AOP', 'code' => '2590-3233', 'pe' => 'Shobha',   'rec_dt' => '2026-10-14', 'upl_dt' => '2026-10-22', 'pages' => '15', 'remarks' => 'Re-pagination'],
    ['sno' => 3, 'full_name' => 'Journal of Integrated Health Sciences',          'pubcode' => 'JIHS', 'manuscript_id' => 'jihs_35_26',   'particulars' => 'jihs_AOP', 'code' => '2347-6486', 'pe' => 'Ravindra', 'rec_dt' => '2026-10-12', 'upl_dt' => '2026-10-22', 'pages' => '15', 'remarks' => ''],
    ['sno' => 4, 'full_name' => 'Annals of African Medicine',                   'pubcode' => 'AOAM', 'manuscript_id' => 'aam_1194_26',  'particulars' => 'aam_AOP',  'code' => '2315-7992', 'pe' => 'Wilson',   'rec_dt' => '2026-10-15', 'upl_dt' => '2026-10-22', 'pages' => '6',  'remarks' => ''],
    ['sno' => 5, 'full_name' => 'Annals of African Medicine',                   'pubcode' => 'AOAM', 'manuscript_id' => 'aam_1195_26',  'particulars' => 'aam_AOP',  'code' => '2315-7992', 'pe' => 'Wilson',   'rec_dt' => '2026-10-15', 'upl_dt' => '2026-10-22', 'pages' => '9',  'remarks' => ''],
    ['sno' => 6, 'full_name' => 'Journal of Clinical Ophthalmology and Research', 'pubcode' => 'JCOR', 'manuscript_id' => 'jcor_342_26',  'particulars' => 'jcor_AOP', 'code' => '2320-3897', 'pe' => 'Ravindra', 'rec_dt' => '2026-10-12', 'upl_dt' => '2026-10-22', 'pages' => '1',  'remarks' => ''],
];
?>
    <div class="wk-ts-header-bar">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <h4><i class="fas fa-file-invoice-dollar me-2"></i>TS Invoice (WK-TS)</h4>
            <span class="badge bg-primary">TL Only</span>
            <span class="badge bg-warning text-dark">UI Preview — Formula Rules Pending Client Confirmation</span>
        </div>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-success btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#addTsInvoiceModal">
                <i class="fas fa-plus me-1"></i> Add Entry
            </button>
            <button type="button" class="btn btn-light btn-sm fw-semibold" onclick="wkTsExportCsv('tsInvoiceTable', 'ts_invoice.csv')">
                <i class="fas fa-file-excel me-1 text-success"></i> Export Excel
            </button>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body py-2" id="tsInvoiceFilters">
            <form class="row g-2 align-items-end" onsubmit="return false;">
                <div class="col-md-4"><label class="form-label small fw-semibold mb-1">Search</label><input type="text" class="form-control form-control-sm" data-filter="search" placeholder="Journal, Manuscript ID, Pubcode, PE..." oninput="wkTsFilterTable('tsInvoiceTable', 'tsInvoiceFilters')"></div>
                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">Remarks</label><select class="form-select form-select-sm" data-filter="remarks" onchange="wkTsFilterTable('tsInvoiceTable', 'tsInvoiceFilters')"><option value="">All</option><option>Re-pagination</option><option>Uploaded</option></select></div>
                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">From Date</label><input type="date" class="form-control form-control-sm" data-filter="from" onchange="wkTsFilterTable('tsInvoiceTable', 'tsInvoiceFilters')"></div>
                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">To Date</label><input type="date" class="form-control form-control-sm" data-filter="to" onchange="wkTsFilterTable('tsInvoiceTable', 'tsInvoiceFilters')"></div>
                <div class="col-md-2 d-flex gap-1">
                    <button type="button" class="btn btn-primary btn-sm w-100" onclick="wkTsFilterTable('tsInvoiceTable', 'tsInvoiceFilters')"><i class="fas fa-filter me-1"></i> Filter</button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="wkTsResetFilter('tsInvoiceTable', 'tsInvoiceFilters')"><i class="fas fa-undo"></i></button>
                </div>
            </form>
        </div>
    </div>

    <div class="wk-table-card">
        <div class="table-responsive" style="max-height: 70vh;">
            <table id="tsInvoiceTable" class="table table-bordered table-hover align-middle mb-0 wk-table">
                <thead style="position: sticky; top: 0; z-index: 5;">
                    <tr>
                        <th>S.No</th>
                        <th style="min-width: 240px;">Journal full name</th>
                        <th>Journal Pubcode</th>
                        <th>Manuscript id</th>
                        <th>Journal particulars</th>
                        <th>Journal code</th>
                        <th>PE</th>
                        <th>Received date</th>
                        <th>Uploaded date</th>
                        <th>Pages</th>
                        <th>Remarks</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($invoice_rows as $ir): ?>
                    <tr data-date="<?= wk_ts_h($ir['upl_dt']) ?>" data-filter-remarks="<?= wk_ts_h($ir['remarks']) ?>">
                        <td><?= (int)$ir['sno'] ?></td>
                        <td class="text-start fw-semibold text-primary"><?= wk_ts_h($ir['full_name']) ?></td>
                        <td><span class="badge bg-secondary"><?= wk_ts_h($ir['pubcode']) ?></span></td>
                        <td class="fw-semibold"><?= wk_ts_h($ir['manuscript_id']) ?></td>
                        <td><?= wk_ts_h($ir['particulars']) ?></td>
                        <td><?= wk_ts_h($ir['code']) ?></td>
                        <td><?= wk_ts_h($ir['pe']) ?></td>
                        <td class="text-nowrap"><?= wk_ts_h($ir['rec_dt']) ?></td>
                        <td class="text-nowrap"><?= wk_ts_h($ir['upl_dt']) ?></td>
                        <td class="fw-bold"><?= wk_ts_h($ir['pages']) ?></td>
                        <td>
                            <?php if ($ir['remarks'] !== ''): ?>
                                <span class="badge bg-info text-dark"><?= wk_ts_h($ir['remarks']) ?></span>
                            <?php else: ?>
                                <span class="text-muted">—</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Add TS Invoice Entry Modal -->
<div class="modal fade" id="addTsInvoiceModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-secondary text-white">
                <h5 class="modal-title"><i class="fas fa-plus-circle me-2"></i>Add TS Invoice Entry</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form class="row g-2">
                    <div class="col-md-8"><label class="form-label small fw-semibold">Journal full name</label><input type="text" class="form-control form-control-sm"></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Journal Pubcode</label><input type="text" class="form-control form-control-sm" placeholder="e.g. IJOU"></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Manuscript id</label><input type="text" class="form-control form-control-sm" placeholder="e.g. iju_86_26"></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Journal particulars</label><input type="text" class="form-control form-control-sm" placeholder="e.g. iju_AOP"></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Journal code (ISSN)</label><input type="text" class="form-control form-control-sm" placeholder="e.g. 0970-1591"></div>
                    <div class="col-md-3"><label class="form-label small fw-semibold">PE</label><input type="text" class="form-control form-control-sm"></div>
                    <div class="col-md-3"><label class="form-label small fw-semibold">Received date</label><input type="date" class="form-control form-control-sm"></div>
                    <div class="col-md-3"><label class="form-label small fw-semibold">Uploaded date</label><input type="date" class="form-control form-control-sm"></div>
                    <div class="col-md-3"><label class="form-label small fw-semibold">Pages</label><input type="number" class="form-control form-control-sm"></div>
                    <div class="col-md-12"><label class="form-label small fw-semibold">Remarks</label><input type="text" class="form-control form-control-sm" placeholder="e.g. Re-pagination"></div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-primary btn-sm" data-bs-dismiss="modal">Save Entry</button>
            </div>
        </div>
    </div>
</div>
