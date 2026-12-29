<?php
require __DIR__ . '/wk_ce_layout.php';

$prod_rows = [
    [
        'id' => 'TPS009', 'name' => 'N. Rekha', 'main_process' => 'CE', 'doj' => '2013-01-02', 'exp' => '13 Y, 11 M',
        'gross_pct' => '29.51', 'gross_pts' => '177.08', 'ext_err' => 2, 'int_err' => 1, 'err_pts' => 10,
        'net_pct' => '19.51', 'accuracy' => '94.35', 'leave' => 2,
        'stages' => [
            ['sub' => 'P1', 'target' => '16,000', 'prod' => '15,000', 'pct' => '15.63', 'pts' => '93.75'],
            ['sub' => 'P2', 'target' => '30,000', 'prod' => '25,000', 'pct' => '13.89', 'pts' => '83.33'],
            ['sub' => 'P3', 'target' => '',       'prod' => '',       'pct' => '',      'pts' => ''],
        ]
    ]
];
?>
    <div class="wk-ce-header-bar">
        <h4><i class="fas fa-chart-bar me-2"></i>Production Report (WK-CE)</h4>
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
                    <input type="date" class="form-control form-control-sm" value="2026-12-07">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">To Date</label>
                    <input type="date" class="form-control form-control-sm" value="2026-12-12">
                </div>
                <div class="col-md-1">
                    <button type="button" class="btn btn-primary btn-sm w-100"><i class="fas fa-filter"></i></button>
                </div>
            </form>
        </div>
    </div>

    <div class="wk-table-card">
        <div class="p-2 bg-dark text-white text-center fw-bold small">
            WEEKLY REPORT (07-12-2026 to 12-12-2026)
        </div>
        <div class="table-responsive" style="max-height: 70vh;">
            <table class="table table-bordered table-hover align-middle mb-0 wk-table">
                <thead style="position: sticky; top: 0; z-index: 5;">
                    <tr>
                        <th>ID</th>
                        <th>Name</th>
                        <th>Process</th>
                        <th>DOJ</th>
                        <th>Experience</th>
                        <th>Process</th>
                        <th>Target</th>
                        <th>Production</th>
                        <th>%</th>
                        <th>Points</th>
                        <th>Gross Prod (%)</th>
                        <th>Gross Prod (pts)</th>
                        <th>External Error</th>
                        <th>Internal Error</th>
                        <th>Error Points</th>
                        <th>NET Prod (%)</th>
                        <th>Accuracy (%)</th>
                        <th>Leave</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($prod_rows as $pr):
                        $rowspan = count($pr['stages']);
                        foreach ($pr['stages'] as $idx => $st):
                    ?>
                    <tr>
                        <?php if ($idx === 0): ?>
                        <td rowspan="<?= $rowspan ?>" class="fw-semibold text-primary"><?= wk_h($pr['id']) ?></td>
                        <td rowspan="<?= $rowspan ?>" class="text-start fw-semibold"><?= wk_h($pr['name']) ?></td>
                        <td rowspan="<?= $rowspan ?>"><?= wk_h($pr['main_process']) ?></td>
                        <td rowspan="<?= $rowspan ?>" class="text-nowrap"><?= wk_h($pr['doj']) ?></td>
                        <td rowspan="<?= $rowspan ?>" class="text-nowrap"><?= wk_h($pr['exp']) ?></td>
                        <?php endif; ?>
                        <td class="fw-semibold"><?= wk_h($st['sub']) ?></td>
                        <td><?= wk_h($st['target']) ?></td>
                        <td><?= wk_h($st['prod']) ?></td>
                        <td><?= wk_h($st['pct']) ?></td>
                        <td><?= wk_h($st['pts']) ?></td>
                        <?php if ($idx === 0): ?>
                        <td rowspan="<?= $rowspan ?>" class="fw-bold"><?= wk_h($pr['gross_pct']) ?></td>
                        <td rowspan="<?= $rowspan ?>" class="fw-bold"><?= wk_h($pr['gross_pts']) ?></td>
                        <td rowspan="<?= $rowspan ?>"><span class="badge bg-danger"><?= (int)$pr['ext_err'] ?></span></td>
                        <td rowspan="<?= $rowspan ?>"><span class="badge bg-warning text-dark"><?= (int)$pr['int_err'] ?></span></td>
                        <td rowspan="<?= $rowspan ?>"><?= (int)$pr['err_pts'] ?></td>
                        <td rowspan="<?= $rowspan ?>" class="fw-bold text-primary"><?= wk_h($pr['net_pct']) ?></td>
                        <td rowspan="<?= $rowspan ?>" class="fw-bold text-success"><?= wk_h($pr['accuracy']) ?></td>
                        <td rowspan="<?= $rowspan ?>"><?= (int)$pr['leave'] ?></td>
                        <?php endif; ?>
                    </tr>
                    <?php endforeach; endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
