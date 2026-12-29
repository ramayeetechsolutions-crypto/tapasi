<?php
require __DIR__ . '/wk_ce_layout.php';

$team_summary_rows = [
    ['process' => 'Auditors', 'id' => 'TPS014', 'name' => 'R. Nalini',      'cl' => 0, 'sl' => 1, 'el' => 0, 'l' => 0, 'd1_p1' => '35,179', 'd1_p2' => '3', 'd2_p1' => '', 'd3_p1' => '30,760', 'd3_p2' => '', 'd4_p1' => '', 'w1' => '65,939', 'd5_p1' => '32,511', 'd5_p2' => '1', 'd6_p1' => '38,986', 'd6_p2' => '1', 'd7_p1' => '45,910', 'd7_p2' => '1', 'd8_p1' => 'SL-Aug', 'd8_p2' => '', 'tot_ce' => '362,269', 'tot_qc' => '10'],
    ['process' => 'Auditors', 'id' => 'TPS062', 'name' => 'P. Saranya',     'cl' => 0, 'sl' => 0, 'el' => 0, 'l' => 0, 'd1_p1' => '31,904', 'd1_p2' => '3', 'd2_p1' => '', 'd3_p1' => '34,575', 'd3_p2' => '', 'd4_p1' => '', 'w1' => '66,479', 'd5_p1' => '34,165', 'd5_p2' => '',  'd6_p1' => '36,565', 'd6_p2' => '1', 'd7_p1' => '34,192', 'd7_p2' => '1', 'd8_p1' => '33,165', 'd8_p2' => '1', 'tot_ce' => '395,493', 'tot_qc' => '10'],
    ['process' => 'Auditors', 'id' => 'TPSN01', 'name' => 'S. Gayathri',    'cl' => 0, 'sl' => 0, 'el' => 0, 'l' => 0, 'd1_p1' => '20,666', 'd1_p2' => '1', 'd2_p1' => '', 'd3_p1' => '23,621', 'd3_p2' => '1', 'd4_p1' => '', 'w1' => '44,287', 'd5_p1' => '22,363', 'd5_p2' => '1', 'd6_p1' => '22,321', 'd6_p2' => '1', 'd7_p1' => '30,042', 'd7_p2' => '1', 'd8_p1' => '19,656', 'd8_p2' => '1', 'tot_ce' => '253,588', 'tot_qc' => '7'],
    ['process' => 'Auditors', 'id' => 'TPSN03', 'name' => 'K. Nisha',       'cl' => 0, 'sl' => 0, 'el' => 0, 'l' => 0, 'd1_p1' => '12,586', 'd1_p2' => '3', 'd2_p1' => '', 'd3_p1' => '26,473', 'd3_p2' => '1', 'd4_p1' => '', 'w1' => '39,059', 'd5_p1' => '25,906', 'd5_p2' => '',  'd6_p1' => '25,969', 'd6_p2' => '1', 'd7_p1' => '17,460', 'd7_p2' => '1', 'd8_p1' => '22,758', 'd8_p2' => '1', 'tot_ce' => '251,772', 'tot_qc' => '10'],
    ['process' => 'Auditors', 'id' => 'TPS028', 'name' => 'S. Soundharya',  'cl' => 0, 'sl' => 0, 'el' => 0, 'l' => 0, 'd1_p1' => '20,316', 'd1_p2' => '',  'd2_p1' => '', 'd3_p1' => '20,631', 'd3_p2' => '',  'd4_p1' => '', 'w1' => '40,947', 'd5_p1' => '26,031', 'd5_p2' => '',  'd6_p1' => '19,098', 'd6_p2' => '',  'd7_p1' => '18,107', 'd7_p2' => '',  'd8_p1' => '21,215', 'd8_p2' => '',  'tot_ce' => '223,441', 'tot_qc' => '0'],
    ['process' => 'Auditors', 'id' => 'TPSN06', 'name' => 'K. Sivaranjani', 'cl' => 0, 'sl' => 0, 'el' => 1, 'l' => 1, 'd1_p1' => '23,088', 'd1_p2' => '',  'd2_p1' => '', 'd3_p1' => '19,953', 'd3_p2' => '',  'd4_p1' => '', 'w1' => '43,041', 'd5_p1' => '44,079', 'd5_p2' => '',  'd6_p1' => '19,571', 'd6_p2' => '',  'd7_p1' => '18,503', 'd7_p2' => '',  'd8_p1' => '17,790', 'd8_p2' => '',  'tot_ce' => '253,279', 'tot_qc' => '0'],
    ['process' => 'CE',       'id' => 'TPS009', 'name' => 'N. Rekha',       'cl' => 1, 'sl' => 0, 'el' => 0, 'l' => 0, 'd1_p1' => '11,185', 'd1_p2' => '',  'd2_p1' => '', 'd3_p1' => '18,991', 'd3_p2' => '',  'd4_p1' => '', 'w1' => '30,176', 'd5_p1' => '16,700', 'd5_p2' => '',  'd6_p1' => '23,359', 'd6_p2' => '',  'd7_p1' => 'CL-Aug', 'd7_p2' => '',  'd8_p1' => '21,678', 'd8_p2' => '',  'tot_ce' => '185,774', 'tot_qc' => '0'],
    ['process' => 'CE',       'id' => 'TPS018', 'name' => 'S. Karthik',     'cl' => 0, 'sl' => 1, 'el' => 0, 'l' => 0, 'd1_p1' => '22,218', 'd1_p2' => '',  'd2_p1' => '', 'd3_p1' => '27,522', 'd3_p2' => '',  'd4_p1' => '', 'w1' => '49,740', 'd5_p1' => '18,101', 'd5_p2' => '',  'd6_p1' => 'SL-Jun', 'd6_p2' => '',  'd7_p1' => '26,229', 'd7_p2' => '',  'd8_p1' => '23,432', 'd8_p2' => '',  'tot_ce' => '197,580', 'tot_qc' => '0'],
    ['process' => 'CE',       'id' => 'TPS029', 'name' => 'J. Arivukkarasi','cl' => 0, 'sl' => 0, 'el' => 0, 'l' => 0, 'd1_p1' => '17,357', 'd1_p2' => '',  'd2_p1' => '', 'd3_p1' => '17,596', 'd3_p2' => '',  'd4_p1' => '', 'w1' => '34,953', 'd5_p1' => '15,103', 'd5_p2' => '',  'd6_p1' => '17,089', 'd6_p2' => '',  'd7_p1' => '20,735', 'd7_p2' => '',  'd8_p1' => '19,397', 'd8_p2' => '',  'tot_ce' => '200,408', 'tot_qc' => '0'],
    ['process' => 'CE',       'id' => 'TPSN04', 'name' => 'J. Swetha',      'cl' => 0, 'sl' => 0, 'el' => 0, 'l' => 0, 'd1_p1' => '22,018', 'd1_p2' => '5,878', 'd2_p1' => '', 'd3_p1' => '14,331', 'd3_p2' => '', 'd4_p1' => '', 'w1' => '36,349', 'd5_p1' => '2,770', 'd5_p2' => '20,285', 'd6_p1' => '25,741', 'd6_p2' => '', 'd7_p1' => '15,133', 'd7_p2' => '', 'd8_p1' => '18,423', 'd8_p2' => '', 'tot_ce' => '187,435', 'tot_qc' => '26,163'],
];
?>
    <div class="wk-ce-header-bar">
        <h4><i class="fas fa-users me-2"></i>Team Summary (WK-CE)</h4>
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
                        <option>Auditors</option>
                        <option>CE</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">Month</label>
                    <input type="month" class="form-control form-control-sm" value="2026-10">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">Week</label>
                    <select class="form-select form-select-sm">
                        <option value="">All Weeks (W1–W5)</option>
                        <option>W1</option>
                        <option>W2</option>
                        <option>W3</option>
                        <option>W4</option>
                        <option>W5</option>
                    </select>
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
                        <th rowspan="2">Process</th>
                        <th rowspan="2">ID</th>
                        <th rowspan="2" style="min-width: 140px;">Name</th>
                        <th rowspan="2">CL</th>
                        <th rowspan="2">SL</th>
                        <th rowspan="2">EL</th>
                        <th rowspan="2">L</th>
                        <th colspan="2">01-Oct</th>
                        <th>02-Oct</th>
                        <th colspan="2">03-Oct</th>
                        <th>04-Oct</th>
                        <th rowspan="2">W1</th>
                        <th colspan="2">05-Oct</th>
                        <th colspan="2">06-Oct</th>
                        <th colspan="2">07-Oct</th>
                        <th colspan="2">08-Oct</th>
                        <th rowspan="2">Total CE</th>
                        <th rowspan="2">Total QC</th>
                    </tr>
                    <tr>
                        <th>P1</th><th>P2</th>
                        <th>P1</th>
                        <th>P1</th><th>P2</th>
                        <th>P1</th>
                        <th>P1</th><th>P2</th>
                        <th>P1</th><th>P2</th>
                        <th>P1</th><th>P2</th>
                        <th>P1</th><th>P2</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $leaveBadge = function ($val) {
                        $v = trim((string)$val);
                        if ($v !== '' && preg_match('/^(CL|SL|EL|L)/i', $v)) {
                            return '<span class="badge bg-warning text-dark">' . wk_h($v) . '</span>';
                        }
                        return wk_h($v);
                    };
                    foreach ($team_summary_rows as $r):
                    ?>
                    <tr>
                        <td class="fw-semibold"><?= wk_h($r['process']) ?></td>
                        <td class="fw-semibold text-primary"><?= wk_h($r['id']) ?></td>
                        <td class="text-start fw-semibold"><?= wk_h($r['name']) ?></td>
                        <td><?= (int)$r['cl'] ?></td>
                        <td><?= (int)$r['sl'] ?></td>
                        <td><?= (int)$r['el'] ?></td>
                        <td><?= (int)$r['l'] ?></td>
                        <td><?= $leaveBadge($r['d1_p1']) ?></td>
                        <td><?= wk_h($r['d1_p2']) ?></td>
                        <td><?= wk_h($r['d2_p1']) ?></td>
                        <td><?= wk_h($r['d3_p1']) ?></td>
                        <td><?= wk_h($r['d3_p2']) ?></td>
                        <td><?= wk_h($r['d4_p1']) ?></td>
                        <td class="fw-bold bg-light"><?= wk_h($r['w1']) ?></td>
                        <td><?= $leaveBadge($r['d5_p1']) ?></td>
                        <td><?= wk_h($r['d5_p2']) ?></td>
                        <td><?= $leaveBadge($r['d6_p1']) ?></td>
                        <td><?= wk_h($r['d6_p2']) ?></td>
                        <td><?= $leaveBadge($r['d7_p1']) ?></td>
                        <td><?= wk_h($r['d7_p2']) ?></td>
                        <td><?= $leaveBadge($r['d8_p1']) ?></td>
                        <td><?= wk_h($r['d8_p2']) ?></td>
                        <td class="fw-bold text-primary"><?= wk_h($r['tot_ce']) ?></td>
                        <td class="fw-bold text-success"><?= wk_h($r['tot_qc']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
