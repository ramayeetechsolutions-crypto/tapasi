<?php
require __DIR__ . '/wk_ce_layout.php';

$stage_cols = [
    ['label' => 'REF Assignment',     'count_label' => 'REF Count',         'val' => '70'],
    ['label' => 'Table Assignment',   'count_label' => 'Table Count',       'val' => '5'],
    ['label' => 'FM Assignment',      'count_label' => 'FM Count',          'val' => '10'],
    ['label' => 'Content Assignment', 'count_label' => 'Content Word Count','val' => '3500'],
    ['label' => 'CE Assignment',      'count_label' => 'CE Word Count',     'val' => '3500'],
    ['label' => 'FQA Assignment',     'count_label' => 'FQA Count',         'val' => '1'],
    ['label' => 'LE Assignment',      'count_label' => 'LE Word Count',     'val' => '3500'],
    ['label' => 'LE FQA',             'count_label' => 'LE FQA Word Count', 'val' => '3500'],
];
?>
    <div class="wk-ce-header-bar">
        <h4><i class="fas fa-palette me-2"></i>CE Job Status</h4>
        <div class="d-flex gap-2 align-items-center">
            <span class="badge bg-warning text-dark">In Process</span>
            <span class="badge bg-success">Completed</span>
            <span class="badge bg-primary">Need to Assign</span>
            <button type="button" class="btn btn-light btn-sm fw-semibold ms-2"><i class="fas fa-file-excel me-1 text-success"></i> Export Excel</button>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body py-2">
            <form class="row g-2 align-items-end">
                <div class="col-md-3"><label class="form-label small fw-semibold mb-1">Search</label><input type="text" class="form-control form-control-sm" placeholder="Journal, Article ID, WK PE..."></div>
                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">Process</label><select class="form-select form-select-sm"><option value="">All</option><option>TE+CE</option><option>CE</option></select></div>
                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">Employee</label><select class="form-select form-select-sm"><option value="">All Employees</option><?php foreach ($wk_employees as $emp): ?><option><?= wk_h($emp['name']) ?></option><?php endforeach; ?></select></div>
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
                        <?php foreach ($stage_cols as $sc): ?>
                            <th><?= wk_h($sc['label']) ?></th>
                            <th><?= wk_h($sc['count_label']) ?></th>
                        <?php endforeach; ?>
                        <th>Final Word Count</th>
                        <th>Status</th>
                        <th>Uploaded By</th>
                        <th>Uploaded Date</th>
                        <th>TAT</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>1</td>
                        <td class="text-nowrap">2026-12-12</td>
                        <td class="text-nowrap">2026-12-14</td>
                        <td>2</td>
                        <td class="fw-semibold text-primary">IJMY</td>
                        <td class="fw-semibold">IJMY_68_25</td>
                        <td>JOW</td>
                        <td>Kavita</td>
                        <td><span class="badge bg-secondary">TE+CE</span></td>
                        <td>US</td>
                        <td>New Source</td>
                        <td>—</td>
                        <td class="text-nowrap"><span class="badge bg-danger">Urgent: 15/12/2026</span></td>
                        <?php foreach ($stage_cols as $sc): ?>
                            <td class="wk-st-inprocess text-nowrap">In Process<br><small>V. Dharani (TPS058)</small></td>
                            <td><?= wk_h($sc['val']) ?></td>
                        <?php endforeach; ?>
                        <td class="fw-bold">4000</td>
                        <td><span class="badge bg-success">Uploaded</span></td>
                        <td>Saranya</td>
                        <td class="text-nowrap">2026-12-14</td>
                        <td>0</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>
