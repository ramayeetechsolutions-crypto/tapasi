<?php
require __DIR__ . '/wk_ce_layout.php';

$stage_labels = [
    'REF Assignment', 'REF Count', 'Table Assignment', 'Table Count',
    'FM Assignment', 'FM Count', 'Content Assignment', 'Content Word Count',
    'CE Assignment', 'CE Word Count', 'FQA Assignment', 'FQA Count',
    'LE Assignment', 'LE Word Count', 'LE FQA', 'LE FQA Word Count'
];
?>
    <div class="wk-ce-header-bar">
        <h4><i class="fas fa-question-circle me-2"></i>CE Queries</h4>
        <span class="small opacity-75">If Resolved, move back to CE Process</span>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body py-2">
            <form class="row g-2 align-items-end">
                <div class="col-md-3"><label class="form-label small fw-semibold mb-1">Search</label><input type="text" class="form-control form-control-sm" placeholder="Journal, Article ID, WK PE..."></div>
                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">Remarks</label><select class="form-select form-select-sm"><option value="">All</option><option>Query</option><option>Query Resolved</option></select></div>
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
                        <?php foreach ($stage_labels as $sl): ?>
                            <th><?= wk_h($sl) ?></th>
                        <?php endforeach; ?>
                        <th>Final Word Count</th>
                        <th>Status</th>
                        <th>Uploaded By</th>
                        <th>Uploaded Date</th>
                        <th>TAT</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>1</td>
                        <td class="text-nowrap">2026-12-12</td>
                        <td class="text-nowrap">2026-12-14</td>
                        <td>2</td>
                        <td class="fw-semibold text-primary">IJMY</td>
                        <td class="fw-semibold">IJMY_46_25</td>
                        <td>JOW</td>
                        <td>Kavita</td>
                        <td><span class="badge bg-secondary">TE+CE</span></td>
                        <td>US</td>
                        <td><span class="badge bg-success">Query Resolved</span></td>
                        <td>Mail</td>
                        <td class="text-nowrap"><span class="badge bg-danger">Urgent: 15/12/2026</span></td>
                        <?php foreach ($stage_labels as $sl): ?>
                            <td class="text-muted">—</td>
                        <?php endforeach; ?>
                        <td class="text-muted">—</td>
                        <td class="text-muted">—</td>
                        <td class="text-muted">—</td>
                        <td class="text-muted">—</td>
                        <td class="text-muted">—</td>
                        <td>
                            <button type="button" class="btn btn-sm btn-primary text-nowrap" style="font-size: 11px;">
                                <i class="fas fa-arrow-right me-1"></i> Move to CE Process
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>
