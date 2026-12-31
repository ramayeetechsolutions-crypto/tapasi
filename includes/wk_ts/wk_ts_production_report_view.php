<?php
require __DIR__ . '/wk_ts_layout.php';

$prod_rows = [
    [
        'wk' => 'W36', 'id' => 'TPSXXX', 'name' => 'X. XXXXXX', 'doj' => '2013-01-02', 'exp' => '13 y, 11 m, 19 d',
        'gross_pct' => '101.67', 'gross_pts' => '610', 'ext_err' => 1, 'int_err' => 2, 'err_pts' => 10,
        'net_pct' => '91.67', 'accuracy' => '98.36', 'leave' => 1, 'ot_hrs' => 3,
        'stages' => [
            ['sub' => 'Download',     'target' => '250', 'prod' => '280', 'pct' => '18.67', 'pts' => '112'],
            ['sub' => 'Word Process', 'target' => '250', 'prod' => '260', 'pct' => '17.33', 'pts' => '104'],
            ['sub' => 'Table PG',     'target' => '120', 'prod' => '70',  'pct' => '14.00', 'pts' => '84'],
            ['sub' => 'Table AP',     'target' => '100', 'prod' => '50',  'pct' => '8.33',  'pts' => '50'],
            ['sub' => 'IDML',         'target' => '250', 'prod' => '200', 'pct' => '13.33', 'pts' => '80'],
            ['sub' => 'Pagination',   'target' => '100', 'prod' => '100', 'pct' => '16.67', 'pts' => '100'],
            ['sub' => 'QC',           'target' => '100', 'prod' => '80',  'pct' => '13.33', 'pts' => '80'],
        ]
    ]
];
?>
    <div class="wk-ts-header-bar">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <h4><i class="fas fa-chart-bar me-2"></i>Production Report (WK-TS)</h4>
            <span class="badge <?= $wk_ts_role_badge_cls ?>"><?= wk_ts_h($wk_ts_role_badge) ?> View</span>
            <span class="badge bg-warning text-dark">UI Preview — Formula Rules Pending Client Confirmation</span>
        </div>
        <button type="button" class="btn btn-light btn-sm fw-semibold" onclick="wkTsExportCsv('tsProdReportTable', 'ts_production_report.csv')">
            <i class="fas fa-file-excel me-1 text-success"></i> Export Excel
        </button>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body py-2" id="tsProdFilters">
            <form class="row g-2 align-items-end" onsubmit="return false;">
                <div class="col-md-3">
                    <label class="form-label small fw-semibold mb-1">Search</label>
                    <input type="text" class="form-control form-control-sm" data-filter="search" placeholder="ID or Employee Name..." oninput="wkTsFilterTable('tsProdReportTable', 'tsProdFilters')">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">Process</label>
                    <select class="form-select form-select-sm" data-filter="process" onchange="wkTsFilterTable('tsProdReportTable', 'tsProdFilters')">
                        <option value="">All</option>
                        <option>Download</option>
                        <option>Word Process</option>
                        <option>Table PG</option>
                        <option>Table AP</option>
                        <option>IDML</option>
                        <option>Pagination</option>
                        <option>QC</option>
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
                <div class="col-md-1 d-flex gap-1">
                    <button type="button" class="btn btn-primary btn-sm w-100" onclick="wkTsFilterTable('tsProdReportTable', 'tsProdFilters')"><i class="fas fa-filter"></i></button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="wkTsResetFilter('tsProdReportTable', 'tsProdFilters')"><i class="fas fa-undo"></i></button>
                </div>
            </form>
        </div>
    </div>

    <div class="wk-table-card">
        <div class="p-2 bg-dark text-white text-center fw-bold small">
            WEEKLY REPORT (07-12-2026 to 12-12-2026)
        </div>
        <div class="table-responsive" style="max-height: 70vh;">
            <table id="tsProdReportTable" class="table table-bordered table-hover align-middle mb-0 wk-table">
                <thead style="position: sticky; top: 0; z-index: 5;">
                    <tr>
                        <th>WK</th>
                        <th>ID</th>
                        <th>Name</th>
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
                        <th>Extend/OT in Hrs.</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($prod_rows as $pr):
                        $rowspan = count($pr['stages']);
                        foreach ($pr['stages'] as $idx => $st):
                    ?>
                    <tr>
                        <?php if ($idx === 0): ?>
                        <td rowspan="<?= $rowspan ?>"><span class="badge bg-light text-dark border"><?= wk_ts_h($pr['wk']) ?></span></td>
                        <td rowspan="<?= $rowspan ?>" class="fw-semibold text-primary"><?= wk_ts_h($pr['id']) ?></td>
                        <td rowspan="<?= $rowspan ?>" class="text-start fw-semibold"><?= wk_ts_h($pr['name']) ?></td>
                        <td rowspan="<?= $rowspan ?>" class="text-nowrap"><?= wk_ts_h($pr['doj']) ?></td>
                        <td rowspan="<?= $rowspan ?>" class="text-nowrap"><?= wk_ts_h($pr['exp']) ?></td>
                        <?php endif; ?>
                        <td class="fw-semibold text-start"><?= wk_ts_h($st['sub']) ?></td>
                        <td><?= wk_ts_h($st['target']) ?></td>
                        <td><?= wk_ts_h($st['prod']) ?></td>
                        <td><?= wk_ts_h($st['pct']) ?></td>
                        <td><?= wk_ts_h($st['pts']) ?></td>
                        <?php if ($idx === 0): ?>
                        <td rowspan="<?= $rowspan ?>" class="fw-bold"><?= wk_ts_h($pr['gross_pct']) ?></td>
                        <td rowspan="<?= $rowspan ?>" class="fw-bold"><?= wk_ts_h($pr['gross_pts']) ?></td>
                        <td rowspan="<?= $rowspan ?>"><span class="badge bg-danger"><?= (int)$pr['ext_err'] ?></span></td>
                        <td rowspan="<?= $rowspan ?>"><span class="badge bg-warning text-dark"><?= (int)$pr['int_err'] ?></span></td>
                        <td rowspan="<?= $rowspan ?>"><?= (int)$pr['err_pts'] ?></td>
                        <td rowspan="<?= $rowspan ?>" class="fw-bold text-primary"><?= wk_ts_h($pr['net_pct']) ?></td>
                        <td rowspan="<?= $rowspan ?>" class="fw-bold text-success"><?= wk_ts_h($pr['accuracy']) ?></td>
                        <td rowspan="<?= $rowspan ?>"><?= (int)$pr['leave'] ?></td>
                        <td rowspan="<?= $rowspan ?>"><?= (int)$pr['ot_hrs'] ?></td>
                        <?php endif; ?>
                    </tr>
                    <?php endforeach; endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
