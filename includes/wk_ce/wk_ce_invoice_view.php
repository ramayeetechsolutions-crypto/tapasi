<?php
require __DIR__ . '/wk_ce_layout.php';

$invoice_rows = [
    ['sno' => 1, 'full_name' => 'Saudi Journal of Medicine & Medical Sciences', 'journal' => 'SJMMS', 'manuscript_id' => 'sjmms_134_26', 'pubcode' => 'SJMM', 'code' => '1658-631X', 'pe' => 'Neelam', 'wc' => '23,287', 'rec_dt' => '2026-10-19', 'upl_dt' => '2026-10-26', 'remarks' => 'Via Mail'],
    ['sno' => 2, 'full_name' => 'Annals of African Medicine',                  'journal' => 'AAM',   'manuscript_id' => 'aam_1048_26',  'pubcode' => 'AOAM', 'code' => '1596-3519', 'pe' => 'Wilson', 'wc' => '7,882',  'rec_dt' => '2026-11-09', 'upl_dt' => '2026-11-16', 'remarks' => 'Uploaded'],
    ['sno' => 3, 'full_name' => 'Urology Annals',                              'journal' => 'UA',    'manuscript_id' => 'ua_104_25',    'pubcode' => 'UROL', 'code' => '0974-7796', 'pe' => 'Mahesh', 'wc' => '4,218',  'rec_dt' => '2026-11-06', 'upl_dt' => '2026-11-10', 'remarks' => 'Uploaded'],
];
?>
    <div class="wk-ce-header-bar">
        <h4><i class="fas fa-file-invoice-dollar me-2"></i>CE Invoice (WK-CE)</h4>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-success btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#addCeInvoiceModal">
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
                <div class="col-md-4"><label class="form-label small fw-semibold mb-1">Search</label><input type="text" class="form-control form-control-sm" placeholder="Journal, Manuscript ID, Pubcode, PE..."></div>
                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">Remarks</label><select class="form-select form-select-sm"><option value="">All</option><option>Uploaded</option><option>Via Mail</option></select></div>
                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">From Date</label><input type="date" class="form-control form-control-sm"></div>
                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">To Date</label><input type="date" class="form-control form-control-sm"></div>
                <div class="col-md-2"><button type="button" class="btn btn-primary btn-sm w-100"><i class="fas fa-filter me-1"></i> Filter</button></div>
            </form>
        </div>
    </div>

    <div class="wk-table-card">
        <div class="table-responsive" style="max-height: 70vh;">
            <table class="table table-bordered table-hover align-middle mb-0 wk-table">
                <thead style="position: sticky; top: 0; z-index: 5;">
                    <tr>
                        <th>S.No</th>
                        <th style="min-width: 240px;">Journal full name</th>
                        <th>Journal</th>
                        <th>Manuscript id</th>
                        <th>Journal Pubcode</th>
                        <th>Journal code</th>
                        <th>PE</th>
                        <th>Word count</th>
                        <th>Received date</th>
                        <th>Uploaded date</th>
                        <th>Remarks</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($invoice_rows as $ir): ?>
                    <tr>
                        <td><?= (int)$ir['sno'] ?></td>
                        <td class="text-start fw-semibold text-primary"><?= wk_h($ir['full_name']) ?></td>
                        <td class="fw-semibold"><?= wk_h($ir['journal']) ?></td>
                        <td><?= wk_h($ir['manuscript_id']) ?></td>
                        <td><span class="badge bg-secondary"><?= wk_h($ir['pubcode']) ?></span></td>
                        <td><?= wk_h($ir['code']) ?></td>
                        <td><?= wk_h($ir['pe']) ?></td>
                        <td class="fw-bold"><?= wk_h($ir['wc']) ?></td>
                        <td class="text-nowrap"><?= wk_h($ir['rec_dt']) ?></td>
                        <td class="text-nowrap"><?= wk_h($ir['upl_dt']) ?></td>
                        <td><span class="badge <?= $ir['remarks'] === 'Uploaded' ? 'bg-success' : 'bg-info text-dark' ?>"><?= wk_h($ir['remarks']) ?></span></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Add CE Invoice Modal -->
<div class="modal fade" id="addCeInvoiceModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-secondary text-white">
                <h5 class="modal-title"><i class="fas fa-plus-circle me-2"></i>Add CE Invoice Entry</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form class="row g-2">
                    <div class="col-md-6"><label class="form-label small fw-semibold">Journal full name</label><input type="text" class="form-control form-control-sm"></div>
                    <div class="col-md-3"><label class="form-label small fw-semibold">Journal</label><input type="text" class="form-control form-control-sm"></div>
                    <div class="col-md-3"><label class="form-label small fw-semibold">Manuscript id</label><input type="text" class="form-control form-control-sm"></div>
                    <div class="col-md-3"><label class="form-label small fw-semibold">Journal Pubcode</label><input type="text" class="form-control form-control-sm"></div>
                    <div class="col-md-3"><label class="form-label small fw-semibold">Journal code</label><input type="text" class="form-control form-control-sm"></div>
                    <div class="col-md-3"><label class="form-label small fw-semibold">PE</label><input type="text" class="form-control form-control-sm"></div>
                    <div class="col-md-3"><label class="form-label small fw-semibold">Word count</label><input type="number" class="form-control form-control-sm"></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Received date</label><input type="date" class="form-control form-control-sm"></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Uploaded date</label><input type="date" class="form-control form-control-sm"></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Remarks</label><select class="form-select form-select-sm"><option>Uploaded</option><option>Via Mail</option></select></div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-primary btn-sm" data-bs-dismiss="modal">Save Entry</button>
            </div>
        </div>
    </div>
</div>
