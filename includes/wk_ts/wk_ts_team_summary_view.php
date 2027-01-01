<?php
require __DIR__ . '/wk_ts_layout.php';

// Column schema matching Excel Team Summary (Rows 97–99)
$members = [
    ['group' => 'QC',                  'name' => 'Raja Priya',  'cols' => ['A.Cnt', 'QC']],
    ['group' => 'QC',                  'name' => 'Asha',        'cols' => ['A.Cnt', 'QC']],
    ['group' => 'QC',                  'name' => "S'lakshmi",   'cols' => ['A.Cnt', 'QC']],
    ['group' => 'QC',                  'name' => 'Abirathna',   'cols' => ['A.Cnt', 'QC']],
    ['group' => 'QC',                  'name' => "K'Priya",     'cols' => ['A.Cnt', 'QC']],
    ['group' => 'Pagination',          'name' => 'Dharma',      'cols' => ['A.Cnt', 'Pagi']],
    ['group' => 'Pagination',          'name' => "A'Sheeli",    'cols' => ['A.Cnt', 'Pagi']],
    ['group' => 'Pagination',          'name' => 'Maraisha',    'cols' => ['A.Cnt', 'Pagi']],
    ['group' => 'Pagination',          'name' => 'P. Priya',    'cols' => ['A.Cnt', 'Pagi']],
    ['group' => 'Pagination',          'name' => 'Mounika',     'cols' => ['A.Cnt', 'Pagi']],
    ['group' => 'Pagination',          'name' => 'Elakiya',     'cols' => ['A.Cnt', 'Pagi']],
    ['group' => 'Pagination',          'name' => 'Keerthana',   'cols' => ['A.Cnt', 'Pagi']],
    ['group' => 'Pagination',          'name' => 'Desika',      'cols' => ['A.Cnt', 'Pagi']],
    ['group' => 'Pagination',          'name' => 'Abirami',     'cols' => ['A.Cnt', 'Pagi']],
    ['group' => 'Pagination',          'name' => 'Sarafin',     'cols' => ['A.Cnt', 'Pagi']],
    ['group' => 'Pagination',          'name' => 'Aarthika',    'cols' => ['A.Cnt', 'Pagi']],
    ['group' => 'Table',               'name' => 'Priyanka',    'cols' => ['A.Cnt', 'Tab/pg', 'A.Cnt', 'Tab/AP']],
    ['group' => 'Table',               'name' => 'Jeeva',       'cols' => ['A.Cnt', 'Tab/pg', 'A.Cnt', 'Tab/AP', 'A.Cnt', 'Pagi', 'Down', 'Word', 'IDML']],
    ['group' => 'Word & IDML / Table', 'name' => 'Hemalatha',   'cols' => ['Down', 'Word', 'IDML', 'A.Cnt', 'QC']],
    ['group' => 'Word & IDML / Table', 'name' => 'Gowshika',    'cols' => ['Down', 'Word', 'IDML', 'A.Cnt', 'Tab/pg']],
    ['group' => 'Word & IDML / Table', 'name' => 'Narmatha',    'cols' => ['Down', 'Word', 'IDML', 'A.Cnt', 'Tab/pg', 'A.Cnt', 'Tab/AP']],
    ['group' => 'Word & IDML / Table', 'name' => 'Sarguna',     'cols' => ['Down', 'Word', 'IDML', 'A.Cnt', 'QC']],
    ['group' => 'Word & IDML / Table', 'name' => 'Praveen',     'cols' => ['A.Cnt', 'Tab/pg']],
];

$group_spans = [];
foreach ($members as $m) {
    $group_spans[$m['group']] = ($group_spans[$m['group']] ?? 0) + count($m['cols']);
}

// Sample Week 1 rows matching Excel Rows 102–113
$team_rows = [
    ['type' => 'day',     'date' => '2026-11-02', 'week' => 'Week 1', 'vals' => [2 => '16', 3 => '101', 4 => '13', 5 => '96', 8 => '4', 9 => '31', 10 => '12', 11 => '92', 12 => 'L', 13 => 'L', 14 => '5', 15 => '41', 16 => '11', 17 => '72', 18 => '11', 19 => '85', 22 => 'AP', 23 => 'AP', 28 => '11', 29 => '95', 30 => 'L', 31 => 'L', 32 => '15', 33 => '100', 34 => 'MBL', 35 => 'MBL', 36 => 'MBL', 37 => 'MBL', 38 => '30', 39 => '104', 44 => '3', 45 => '21', 49 => '15', 50 => '64', 54 => '27', 55 => '81', 58 => '59', 59 => '29', 60 => '26', 63 => '20', 64 => '90']],
    ['type' => 'day',     'date' => '2026-11-03', 'week' => 'Week 1', 'vals' => [2 => '11', 3 => '92',  4 => '15', 5 => '92', 8 => '4', 9 => '24', 10 => '8',  11 => '68', 12 => '7', 13 => '45', 14 => '8', 15 => '66', 16 => '13', 17 => '83', 18 => 'AP', 19 => 'AP', 22 => '3', 23 => '18', 28 => '17', 29 => '100', 30 => '15', 31 => '105', 32 => '12', 33 => '85', 34 => 'MBL', 35 => 'MBL', 36 => 'MBL', 37 => 'MBL', 42 => '3', 43 => '26', 44 => '3', 45 => '19', 49 => '18', 50 => '56', 54 => '20', 55 => '81', 59 => '43', 60 => '16', 63 => '18', 64 => '70']],
    ['type' => 'day',     'date' => '2026-11-04', 'week' => 'Week 1', 'vals' => [2 => 'L',  3 => 'L',   4 => '5',  5 => '48', 8 => '3', 9 => '18', 10 => '10', 11 => '82', 12 => '9', 13 => '45', 14 => '9', 15 => '91', 16 => '10', 17 => '79', 18 => 'AP', 19 => 'AP', 22 => 'AP', 23 => 'AP', 28 => '12', 29 => '106', 30 => '11', 31 => '102', 32 => 'L', 33 => 'L', 34 => 'MBL', 35 => 'MBL', 36 => 'MBL', 37 => 'MBL', 42 => '10', 43 => '77', 44 => '4', 45 => '20', 49 => '15', 50 => '55', 54 => '29', 55 => '80', 58 => '71', 59 => '43', 60 => '63']],
    ['type' => 'day',     'date' => '2026-11-05', 'week' => 'Week 1', 'vals' => [2 => '14', 3 => '102', 4 => 'L',  5 => 'L',  8 => '4', 9 => '27', 10 => '10', 11 => '81', 12 => '6', 13 => '50', 14 => '13', 15 => '82', 16 => '6', 17 => '50', 18 => 'AP', 19 => 'AP', 22 => '2', 23 => '21', 28 => '16', 29 => '107', 30 => '15', 31 => '108', 32 => '22', 33 => '117', 34 => 'MBL', 35 => 'MBL', 36 => 'MBL', 37 => 'MBL', 42 => '18', 43 => '104', 44 => '5', 45 => '31', 49 => '14', 50 => '60', 54 => '24', 55 => '81', 56 => '1', 57 => '2', 58 => '57', 59 => '55', 60 => '72', 63 => '9', 64 => '75']],
    ['type' => 'day',     'date' => '2026-11-06', 'week' => 'Week 1', 'vals' => [2 => '15', 3 => '102', 4 => 'L',  5 => 'L',  8 => '5', 9 => '30', 10 => '14', 11 => '88', 12 => '7', 13 => '48', 14 => '12', 15 => '84', 16 => '12', 17 => '78', 18 => 'AP', 19 => 'AP', 22 => 'AP', 23 => 'AP', 28 => '16', 29 => '108', 30 => '14', 31 => '113', 32 => '14', 33 => '103', 34 => 'MBL', 35 => 'MBL', 36 => 'MBL', 37 => 'MBL', 42 => '10', 43 => '77', 44 => '5', 45 => '21', 49 => '22', 50 => '72', 54 => '24', 55 => '80', 56 => '2', 57 => '3', 58 => '75', 59 => '59', 60 => '22', 63 => '7', 64 => '68']],
    ['type' => 'summary', 'date' => 'Target',     'week' => 'Week 1', 'vals' => [3 => '600', 5 => '600', 9 => '180', 11 => '480', 13 => '600', 15 => '600', 17 => '600', 19 => '600', 23 => '600', 29 => '600', 31 => '300', 33 => '300', 35 => '720', 43 => '480']],
    ['type' => 'summary', 'date' => 'Missed',     'week' => 'Week 1', 'vals' => [3 => '203', 5 => '364', 9 => '470', 11 => '189', 13 => '412', 15 => '236', 17 => '238', 19 => '515', 23 => '561', 29 => '84', 31 => '-128', 33 => '-105', 35 => '720', 43 => '196']],
    ['type' => 'summary', 'date' => 'Week 1',     'week' => 'Week 1', 'vals' => [2 => '56',  3 => '397', 4 => '33', 5 => '236', 8 => '20', 9 => '130', 10 => '54', 11 => '411', 12 => '29', 13 => '188', 14 => '47', 15 => '364', 16 => '52', 17 => '362', 18 => '11', 19 => '85', 22 => '5', 23 => '39', 28 => '72', 29 => '516', 30 => '55', 31 => '428', 32 => '63', 33 => '405', 38 => '30', 39 => '104', 42 => '41', 43 => '284', 44 => '20', 45 => '112', 49 => '84', 50 => '307', 54 => '124', 55 => '403', 56 => '3', 57 => '5', 58 => '262', 59 => '229', 60 => '199', 63 => '54', 64 => '303']],
];

$total_metric_cols = 0;
foreach ($members as $m) $total_metric_cols += count($m['cols']);
?>
    <div class="wk-ts-header-bar">
        <div class="d-flex align-items-center gap-2">
            <h4><i class="fas fa-users me-2"></i>Team Summary (WK-TS)</h4>
            <span class="badge <?= $wk_ts_role_badge_cls ?>"><?= wk_ts_h($wk_ts_role_badge) ?> View</span>
        </div>
        <button type="button" class="btn btn-light btn-sm fw-semibold" onclick="wkTsExportCsv('tsTeamSummaryTable', 'ts_team_summary.csv')">
            <i class="fas fa-file-excel me-1 text-success"></i> Export Excel
        </button>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body py-2" id="tsTeamSummaryFilters">
            <form class="row g-2 align-items-end" onsubmit="return false;">
                <div class="col-md-3">
                    <label class="form-label small fw-semibold mb-1">Search</label>
                    <input type="text" class="form-control form-control-sm" data-filter="search" placeholder="Date or Week..." oninput="wkTsFilterTable('tsTeamSummaryTable', 'tsTeamSummaryFilters')">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">Month</label>
                    <input type="month" class="form-control form-control-sm" value="2026-11">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">Week</label>
                    <select class="form-select form-select-sm" data-filter="week" onchange="wkTsFilterTable('tsTeamSummaryTable', 'tsTeamSummaryFilters')">
                        <option value="">All Weeks (Week 1–4)</option>
                        <option>Week 1</option>
                        <option>Week 2</option>
                        <option>Week 3</option>
                        <option>Week 4</option>
                    </select>
                </div>
                <div class="col-md-1 d-flex gap-1">
                    <button type="button" class="btn btn-primary btn-sm w-100" onclick="wkTsFilterTable('tsTeamSummaryTable', 'tsTeamSummaryFilters')"><i class="fas fa-filter"></i></button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="wkTsResetFilter('tsTeamSummaryTable', 'tsTeamSummaryFilters')"><i class="fas fa-undo"></i></button>
                </div>
            </form>
        </div>
    </div>

    <div class="wk-table-card">
        <div class="table-responsive" style="max-height: 70vh;">
            <table id="tsTeamSummaryTable" class="table table-bordered table-hover align-middle mb-0 wk-table">
                <thead style="position: sticky; top: 0; z-index: 5;">
                    <tr>
                        <th rowspan="3" style="min-width: 105px;">Date / Row</th>
                        <?php foreach ($group_spans as $gname => $span): ?>
                            <th colspan="<?= (int)$span ?>"><?= wk_ts_h($gname) ?></th>
                        <?php endforeach; ?>
                    </tr>
                    <tr>
                        <?php foreach ($members as $m): ?>
                            <th colspan="<?= count($m['cols']) ?>"><?= wk_ts_h($m['name']) ?></th>
                        <?php endforeach; ?>
                    </tr>
                    <tr>
                        <?php foreach ($members as $m): ?>
                            <?php foreach ($m['cols'] as $col): ?>
                                <th><?= wk_ts_h($col) ?></th>
                            <?php endforeach; ?>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $badgeVal = function ($val) {
                        $v = trim((string)$val);
                        if ($v === '') return '';
                        if ($v === 'L') return '<span class="badge bg-warning text-dark">L</span>';
                        if ($v === 'AP') return '<span class="badge bg-info text-dark">AP</span>';
                        if ($v === 'MBL') return '<span class="badge bg-secondary">MBL</span>';
                        return wk_ts_h($v);
                    };
                    foreach ($team_rows as $tr):
                        $isSum = ($tr['type'] === 'summary');
                    ?>
                    <tr class="<?= $isSum ? 'table-secondary fw-bold' : '' ?>" data-filter-week="<?= wk_ts_h($tr['week']) ?>">
                        <td class="text-nowrap fw-semibold"><?= wk_ts_h(wk_ts_fmt_date($tr['date'])) ?></td>
                        <?php for ($i = 0; $i < $total_metric_cols; $i++): ?>
                            <td><?= $badgeVal($tr['vals'][$i] ?? '') ?></td>
                        <?php endfor; ?>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
