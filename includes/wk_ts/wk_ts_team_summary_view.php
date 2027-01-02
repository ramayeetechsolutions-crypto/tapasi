<?php
require_once __DIR__ . '/wk_ts_layout.php';

$fSearch  = trim((string)($_GET['search'] ?? ''));
$fProcess = trim((string)($_GET['process'] ?? ''));
$fMonth   = trim((string)($_GET['month'] ?? date('Y-m')));
if (!preg_match('/^\d{4}-\d{2}$/', $fMonth)) {
    $fMonth = date('Y-m');
}
$fWeek = trim((string)($_GET['week'] ?? ''));

// 1. Load process_master map (process_id => process_name)
$procMap = [];
if (isset($mysqli) && $mysqli instanceof mysqli) {
    $pmRes = @$mysqli->query("SELECT process_id, process_name FROM process_master");
    if ($pmRes) {
        while ($pm = $pmRes->fetch_assoc()) {
            $procMap[(int)$pm['process_id']] = trim((string)$pm['process_name']);
        }
        $pmRes->free();
    }
}

// 2. Build month dates & week buckets
$mStart = $fMonth . '-01';
$mEnd   = date('Y-m-t', strtotime($mStart));
$allDates = [];
$curDt = new DateTime($mStart);
$endDt = new DateTime($mEnd);
$weekIdx = 1;
$weeksMap = [];
while ($curDt <= $endDt) {
    $dStr  = $curDt->format('Y-m-d');
    $isSun = ((int)$curDt->format('w') === 0);
    $wKey  = 'W' . $weekIdx;
    $allDates[$dStr] = [
        'date'   => $dStr,
        'label'  => $curDt->format('d-M'),
        'is_sun' => $isSun,
        'week'   => $wKey,
    ];
    $weeksMap[$wKey][] = $dStr;
    if ($isSun) {
        $weekIdx++;
    }
    $curDt->modify('+1 day');
}

// 3. Load TPS021-scoped team members with process & P1/P2 mapping
$procStageMap = [
    'DOWNLOAD'        => 'download',
    'WORD PROCESS'    => 'word_process', 'WORD PROCESS-TS' => 'word_process', 'PRE-PAG' => 'word_process',
    'IMAGES PROCESS'  => 'images_process', 'IMAGE-TS' => 'images_process',
    'TABLE PROCESS'   => 'table_process', 'TS-TABLE' => 'table_process', 'TAB/IMG' => 'table_process',
    'IDML'            => 'idml',
    'PAGINATOR'       => 'paginator', 'PAGINATOR-TS' => 'paginator', 'PAG' => 'paginator', 'TS' => 'paginator',
    'QC'              => 'qc', 'TS QC' => 'qc',
    'INTERNAL CRX. 1' => 'internal_crx_1', 'CRX 1' => 'internal_crx_1',
    'QC CRX. CHK'     => 'qc_crx_chk', 'QC CRX' => 'qc_crx_chk',
    'INTERNAL CRX. 2' => 'internal_crx_2', 'CRX 2' => 'internal_crx_2',
];
$stageKeysP1 = ['download', 'word_process', 'images_process', 'table_process', 'idml', 'paginator', 'internal_crx_1', 'internal_crx_2'];
$stageKeysP2 = ['qc', 'qc_crx_chk'];
$allStageCols = $wk_ts_all_stage_cols;

$membersData = [];
$processOptions = [];

// Pre-seed from $wk_ts_employees (already scoped to TPS021 team)
$empMeta = [];
if (isset($mysqli) && $mysqli instanceof mysqli) {
    $chkP1 = @$mysqli->query("SHOW COLUMNS FROM employee_master LIKE 'p1_process'");
    $hasP1Col = ($chkP1 && $chkP1->num_rows > 0);
    if ($chkP1) $chkP1->free();

    $selCols = $hasP1Col ? "employee_username, process, p1_process" : "employee_username, process";
    $emRes = @$mysqli->query("SELECT $selCols FROM employee_master WHERE status = 'Active'");
    if ($emRes) {
        while ($er = $emRes->fetch_assoc()) {
            $uk = strtoupper(trim((string)($er['employee_username'] ?? '')));
            if ($uk !== '') $empMeta[$uk] = $er;
        }
        $emRes->free();
    }
}

foreach ($wk_ts_employees as $emp) {
    $uRaw = trim((string)($emp['username'] ?? ''));
    $uKey = strtoupper($uRaw);
    if ($uKey === '') continue;

    $meta = $empMeta[$uKey] ?? [];
    $procNames = [];
    $rawProc = trim((string)($meta['process'] ?? ''));
    if ($rawProc !== '') {
        foreach (explode(',', $rawProc) as $pid) {
            $pidInt = (int)trim($pid);
            if ($pidInt > 0 && isset($procMap[$pidInt])) {
                $procNames[] = $procMap[$pidInt];
            }
        }
    }
    $p1StageKeys = [];
    $rawP1 = trim((string)($meta['p1_process'] ?? ''));
    if ($rawP1 !== '') {
        foreach (explode(',', $rawP1) as $p1id) {
            $p1Int = (int)trim($p1id);
            if ($p1Int > 0 && isset($procMap[$p1Int])) {
                $p1Upper = strtoupper(trim($procMap[$p1Int]));
                if (isset($procStageMap[$p1Upper])) {
                    $p1StageKeys[] = $procStageMap[$p1Upper];
                }
            }
        }
    }
    $p1StageKeys = array_values(array_unique($p1StageKeys));
    $procStr = !empty($procNames) ? implode(', ', $procNames) : 'WK-TS';

    $membersData[$uKey] = [
        'id'            => $uRaw,
        'name'          => trim((string)($emp['name'] ?: $uRaw)),
        'process'       => $procStr,
        'p1_stage_keys' => $p1StageKeys,
        'cl'            => 0,
        'sl'            => 0,
        'el'            => 0,
        'l'             => 0,
        'daily'         => [],
        'tot_ts'        => 0,
        'tot_qc'        => 0,
    ];
    foreach ($procNames as $pn) {
        $processOptions[$pn] = $pn;
    }
}

// 4. Load monthly leaves from production_daily_leaves if available
if (isset($mysqli) && $mysqli instanceof mysqli && !empty($membersData)) {
    $chkLv = @$mysqli->query("SHOW TABLES LIKE 'production_daily_leaves'");
    if ($chkLv && $chkLv->num_rows > 0) {
        $chkLv->free();
        $stLv = $mysqli->prepare("SELECT employee_username, leave_code FROM production_daily_leaves WHERE leave_date BETWEEN ? AND ?");
        if ($stLv) {
            $stLv->bind_param("ss", $mStart, $mEnd);
            $stLv->execute();
            $resLv = $stLv->get_result();
            while ($lr = $resLv->fetch_assoc()) {
                $uk = strtoupper(trim((string)($lr['employee_username'] ?? '')));
                $lc = strtoupper(trim((string)($lr['leave_code'] ?? '')));
                if (!isset($membersData[$uk]) || $lc === '') continue;
                if ($lc === 'CL') $membersData[$uk]['cl']++;
                elseif ($lc === 'SL') $membersData[$uk]['sl']++;
                elseif ($lc === 'EL') $membersData[$uk]['el']++;
                elseif ($lc === 'L' || $lc === 'LOP' || $lc === 'LEAVE') $membersData[$uk]['l']++;
            }
            $stLv->close();
        }
    }
}

// 5. Collect daily production from wk_ts_jobs.stage_data
if (isset($mysqli) && $mysqli instanceof mysqli) {
    $jRes = @$mysqli->query("SELECT `rec_date`, `uploaded_dt`, `updated_at`, `stage_data`, `input_pages`, `word_cnt`, `img_cnt`, `tbl_cnt`, `idml_cnt`, `pag_cnt`, `qc_cnt`, `crx1_cnt`, `qc_crx_cnt`, `crx2_cnt` FROM `wk_ts_jobs` WHERE `stage_data` IS NOT NULL AND `stage_data` != ''");
    if ($jRes) {
        while ($jr = $jRes->fetch_assoc()) {
            $stageMap = json_decode((string)$jr['stage_data'], true);
            if (!is_array($stageMap)) continue;

            foreach ($allStageCols as $sc) {
                $sk = $sc['key'];
                $st = $stageMap[$sk] ?? null;
                if (!is_array($st) || empty($st['user'])) continue;

                $uKey = strtoupper(trim((string)$st['user']));
                if (!isset($membersData[$uKey])) continue;

                $endTs   = (int)($st['end_ts'] ?? 0);
                $startTs = (int)($st['start_ts'] ?? 0);
                $stStat  = trim((string)($st['status'] ?? ''));
                $workDate = '';
                if ($endTs > 0) {
                    $workDate = date('Y-m-d', $endTs);
                } elseif ($startTs > 0) {
                    $workDate = date('Y-m-d', $startTs);
                } elseif ($stStat === 'Completed') {
                    $workDate = !empty($jr['uploaded_dt'])
                        ? trim((string)$jr['uploaded_dt'])
                        : (!empty($jr['rec_date']) ? trim((string)$jr['rec_date']) : '');
                }

                if ($workDate !== '' && isset($allDates[$workDate]) && ($stStat === 'Completed' || $endTs > 0 || $startTs > 0)) {
                    $cntCol = $sc['count_col'] !== '' ? $sc['count_col'] : 'input_pages';
                    $val = is_numeric($jr[$cntCol] ?? '') ? (int)$jr[$cntCol] : 0;
                    if (!isset($membersData[$uKey]['daily'][$workDate])) {
                        $membersData[$uKey]['daily'][$workDate] = ['p1' => 0, 'p2' => 0];
                    }
                    $empP1Keys = !empty($membersData[$uKey]['p1_stage_keys']) ? $membersData[$uKey]['p1_stage_keys'] : $stageKeysP1;
                    if (in_array($sk, $empP1Keys, true)) {
                        $membersData[$uKey]['daily'][$workDate]['p1'] += $val;
                        $membersData[$uKey]['tot_ts'] += $val;
                    } else {
                        $membersData[$uKey]['daily'][$workDate]['p2'] += $val;
                        $membersData[$uKey]['tot_qc'] += $val;
                    }
                }
            }
        }
        $jRes->free();
    }
}

ksort($processOptions, SORT_NATURAL | SORT_FLAG_CASE);
uasort($membersData, function ($a, $b) {
    $cmp = strcasecmp($a['process'], $b['process']);
    return $cmp !== 0 ? $cmp : strcasecmp($a['id'], $b['id']);
});

$filteredMembers = array_filter($membersData, function ($m) use ($fSearch, $fProcess) {
    if ($fSearch !== '') {
        if (stripos($m['id'], $fSearch) === false && stripos($m['name'], $fSearch) === false) {
            return false;
        }
    }
    if ($fProcess !== '') {
        $procs = array_map('trim', explode(',', $m['process']));
        if (!in_array($fProcess, $procs, true)) {
            return false;
        }
    }
    return true;
});

$displayWeeks = ($fWeek !== '' && isset($weeksMap[$fWeek])) ? [$fWeek => $weeksMap[$fWeek]] : $weeksMap;
$selfPage = basename($_SERVER['PHP_SELF'] ?? 'wk_ts_team_summary.php');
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
    <div class="card-body py-2">
        <form method="GET" action="<?= wk_ts_h($selfPage) ?>" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small fw-semibold mb-1">Search</label>
                <input type="text" name="search" value="<?= wk_ts_h($fSearch) ?>" class="form-control form-control-sm" placeholder="ID or Employee Name...">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">Process</label>
                <select name="process" class="form-select form-select-sm">
                    <option value="">All</option>
                    <?php foreach ($processOptions as $po): ?>
                        <option value="<?= wk_ts_h($po) ?>" <?= $fProcess === $po ? 'selected' : '' ?>><?= wk_ts_h($po) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">Month</label>
                <input type="month" name="month" value="<?= wk_ts_h($fMonth) ?>" class="form-control form-control-sm">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">Week</label>
                <select name="week" class="form-select form-select-sm">
                    <option value="">All Weeks (W1–W<?= count($weeksMap) ?>)</option>
                    <?php foreach ($weeksMap as $wkKey => $_): ?>
                        <option value="<?= wk_ts_h($wkKey) ?>" <?= $fWeek === $wkKey ? 'selected' : '' ?>><?= wk_ts_h($wkKey) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-primary btn-sm w-100"><i class="fas fa-filter me-1"></i>Apply</button>
                <a href="<?= wk_ts_h($selfPage) ?>" class="btn btn-outline-secondary btn-sm"><i class="fas fa-undo"></i></a>
            </div>
        </form>
    </div>
</div>

<div class="wk-table-card">
    <div class="table-responsive" style="max-height: 70vh;">
        <table id="tsTeamSummaryTable" class="table table-bordered table-hover align-middle mb-0 wk-table">
            <thead style="position: sticky; top: 0; z-index: 5;">
                <tr>
                    <th rowspan="2">Process</th>
                    <th rowspan="2">ID</th>
                    <th rowspan="2" style="min-width: 140px;">Name</th>
                    <th rowspan="2">CL</th>
                    <th rowspan="2">SL</th>
                    <th rowspan="2">EL</th>
                    <th rowspan="2">L</th>
                    <?php foreach ($displayWeeks as $wkKey => $wkDates): ?>
                        <?php foreach ($wkDates as $dStr):
                            $dInfo = $allDates[$dStr];
                            $sunStyle = $dInfo['is_sun'] ? 'background-color: #6b7280 !important;' : '';
                        ?>
                            <th colspan="2" style="<?= $sunStyle ?>"><?= wk_ts_h($dInfo['label']) ?></th>
                        <?php endforeach; ?>
                        <th rowspan="2"><?= wk_ts_h($wkKey) ?></th>
                    <?php endforeach; ?>
                    <th rowspan="2">Total TS</th>
                    <th rowspan="2">Total QC</th>
                </tr>
                <tr>
                    <?php foreach ($displayWeeks as $wkKey => $wkDates): ?>
                        <?php foreach ($wkDates as $dStr):
                            $dInfo = $allDates[$dStr];
                            $sunStyle = $dInfo['is_sun'] ? 'background-color: #6b7280 !important;' : '';
                        ?>
                            <th style="<?= $sunStyle ?>">P1</th>
                            <th style="<?= $sunStyle ?>">P2</th>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($filteredMembers)): ?>
                    <?php
                        $colCount = 9;
                        foreach ($displayWeeks as $wkDates) {
                            $colCount += (count($wkDates) * 2) + 1;
                        }
                    ?>
                    <tr><td colspan="<?= $colCount ?>" class="text-center text-muted py-4">No WK-TS team members found.</td></tr>
                <?php else: ?>
                    <?php foreach ($filteredMembers as $m): ?>
                    <tr>
                        <td class="fw-semibold"><?= wk_ts_h($m['process']) ?></td>
                        <td class="fw-semibold text-primary"><?= wk_ts_h($m['id']) ?></td>
                        <td class="text-start fw-semibold"><?= wk_ts_h($m['name']) ?></td>
                        <td><?= (int)$m['cl'] ?></td>
                        <td><?= (int)$m['sl'] ?></td>
                        <td><?= (int)$m['el'] ?></td>
                        <td><?= (int)$m['l'] ?></td>
                        <?php foreach ($displayWeeks as $wkKey => $wkDates):
                            $wkTotal = 0;
                        ?>
                            <?php foreach ($wkDates as $dStr):
                                $dInfo = $allDates[$dStr];
                                $dayData = $m['daily'][$dStr] ?? ['p1' => 0, 'p2' => 0];
                                $p1 = (int)$dayData['p1'];
                                $p2 = (int)$dayData['p2'];
                                $wkTotal += $p1;
                                $sunBg = $dInfo['is_sun'] ? 'background-color: #d1d5db !important;' : '';
                            ?>
                                <td style="<?= $sunBg ?>"><?= $p1 > 0 ? number_format($p1) : '' ?></td>
                                <td style="<?= $sunBg ?>"><?= $p2 > 0 ? number_format($p2) : '' ?></td>
                            <?php endforeach; ?>
                            <td class="fw-bold bg-light"><?= $wkTotal > 0 ? number_format($wkTotal) : '0' ?></td>
                        <?php endforeach; ?>
                        <td class="fw-bold text-primary"><?= number_format((int)$m['tot_ts']) ?></td>
                        <td class="fw-bold text-success"><?= number_format((int)$m['tot_qc']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
</div>
