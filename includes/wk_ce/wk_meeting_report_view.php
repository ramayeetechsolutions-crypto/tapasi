<?php
require __DIR__ . '/wk_ce_layout.php';

$meeting_rows = [
    [
        'id' => 'TPS009', 'name' => 'N. Rekha', 'process' => 'CE', 'doj' => '2013-01-02', 'exp' => '13 Y, 11 M',
        'target' => '16,000', 'gross_pct' => '29.51', 'ext_err' => 2, 'int_err' => 1, 'err_pts' => 10,
        'net_pct' => '19.51', 'accuracy' => '94.35', 'leave' => 2, 'remarks' => '-'
    ]
];
?>
    <div class="wk-ce-header-bar">
        <h4><i class="fas fa-file-alt me-2"></i>Meeting Report (WK-CE)</h4>
        <button type="button" class="btn btn-light btn-sm fw-semibold">
            <i class="fas fa-file-excel me-1 text-success"></i> Export Excel
        </button>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body py-2">
            <form class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label class="form-label small fw-semibold mb-1">Search</label>
                    <input type="text" class="form-control form-control-sm" placeholder="ID or Employee Name...">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">Process</label>
                    <select class="form-select form-select-sm">
                        <option value="">All</option>
                        <option>CE</option>
                        <option>Auditors</option>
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
                <div class="col-md-1">
                    <button type="button" class="btn btn-primary btn-sm w-100"><i class="fas fa-filter"></i></button>
                </div>
            </form>
        </div>
    </div>

    <div class="wk-table-card">
        <div class="table-responsive" style="max-height: 70vh;">
            <table class="table table-bordered table-hover align-middle mb-0 wk-table">
                <thead style="position: sticky; top: 0; z-index: 5;">
                    <tr>
                        <th>ID</th>
                        <th>Name</th>
                        <th>Process</th>
                        <th>DOJ</th>
                        <th>Experience</th>
                        <th>Target</th>
                        <th>Gross (%)</th>
                        <th>External Error</th>
                        <th>Internal Error</th>
                        <th>Error Points</th>
                        <th>Net (%)</th>
                        <th>Accuracy (%)</th>
                        <th>L</th>
                        <th>Remarks</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($meeting_rows as $mr): ?>
                    <tr>
                        <td class="fw-semibold text-primary"><?= wk_h($mr['id']) ?></td>
                        <td class="text-start fw-semibold"><?= wk_h($mr['name']) ?></td>
                        <td><?= wk_h($mr['process']) ?></td>
                        <td class="text-nowrap"><?= wk_h($mr['doj']) ?></td>
                        <td class="text-nowrap"><?= wk_h($mr['exp']) ?></td>
                        <td><?= wk_h($mr['target']) ?></td>
                        <td class="fw-bold"><?= wk_h($mr['gross_pct']) ?></td>
                        <td><span class="badge bg-danger"><?= (int)$mr['ext_err'] ?></span></td>
                        <td><span class="badge bg-warning text-dark"><?= (int)$mr['int_err'] ?></span></td>
                        <td><?= (int)$mr['err_pts'] ?></td>
                        <td class="fw-bold text-primary"><?= wk_h($mr['net_pct']) ?></td>
                        <td class="fw-bold text-success"><?= wk_h($mr['accuracy']) ?></td>
                        <td><?= (int)$mr['leave'] ?></td>
                        <td><?= wk_h($mr['remarks']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
