<?php
require __DIR__ . '/wk_ce_layout.php';

$fSearch  = trim($_GET['search'] ?? '');
$fProcess = trim($_GET['process'] ?? '');
$fMonth   = trim($_GET['month'] ?? date('Y-m'));
if (!preg_match('/^\d{4}-\d{2}$/', $fMonth)) {
    $fMonth = date('Y-m');
}
$fWeek    = trim($_GET['week'] ?? '');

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

// 2. Load WK-CE Employee Profile members (matching Team_Lead/employee_master.php for TPS001 / CE team)
$empProfiles = [];
$membersData = [];
$processOptions = [];
if (isset($mysqli) && $mysqli instanceof mysqli) {
    $tlName = 'R. Shanthi';
    $tlUser = 'TPS001';
    $tlRes = @$mysqli->query("SELECT employee_username, employee_name FROM employee_master WHERE employee_username = 'TPS001' LIMIT 1");
    if ($tlRes && ($tlRow = $tlRes->fetch_assoc())) {
        $tlUser = trim((string)$tlRow['employee_username']);
        $tlName = trim((string)$tlRow['employee_name']);
        $tlRes->free();
    }
    $tlNameEsc = $mysqli->real_escape_string($tlName);
    $tlUserEsc = $mysqli->real_escape_string($tlUser);

    $chkP1 = @$mysqli->query("SHOW COLUMNS FROM employee_master LIKE 'p1_process'");
    if ($chkP1 && $chkP1->num_rows === 0) {
        @$mysqli->query("ALTER TABLE employee_master ADD COLUMN p1_process VARCHAR(255) NULL DEFAULT NULL AFTER process");
    }

    $procStageMap = [
        'REFERENCE-CE' => 'ref_cnt', 'CE-REF' => 'ref_cnt', 'REF ASSIGNMENT' => 'ref_cnt',
        'TABLE-CE' => 'tbl_cnt', 'EQUATION-CE' => 'tbl_cnt', 'TABLE ASSIGNMENT' => 'tbl_cnt',
        'FRONT MATTER-CE' => 'fm_cnt', 'FM ASSIGNMENT' => 'fm_cnt',
        'CONTENT-CE' => 'content_wc', 'CONTENT ASSIGNMENT' => 'content_wc',
        'CE' => 'ce_wc', 'CE ASSIGNMENT' => 'ce_wc',
        'LE' => 'le_wc', 'LE ASSIGNMENT' => 'le_wc',
        'FQA-CE' => 'fqa_cnt', 'FQA ASSIGNMENT' => 'fqa_cnt',
        'LE-FQA' => 'le_fqa_wc', 'LE FQA' => 'le_fqa_wc',
    ];

    $emRes = @$mysqli->query("SELECT employee_username, employee_name, process, p1_process FROM employee_master WHERE status = 'Active' AND (reporting_manager = '$tlNameEsc' OR reporting_manager = '$tlUserEsc' OR team_id = 6) AND employee_username != '$tlUserEsc' ORDER BY employee_username ASC");
    if ($emRes) {
        while ($em = $emRes->fetch_assoc()) {
            $uname = strtoupper(trim((string)($em['employee_username'] ?? '')));
            if ($uname === '') continue;
            $procNames = [];
            $rawProc = trim((string)($em['process'] ?? ''));
            if ($rawProc !== '') {
                foreach (explode(',', $rawProc) as $pid) {
                    $pidInt = (int)trim($pid);
                    if ($pidInt > 0 && isset($procMap[$pidInt])) {
                        $procNames[] = $procMap[$pidInt];
                    }
                }
            }
            $p1StageKeys = [];
            $rawP1 = trim((string)($em['p1_process'] ?? ''));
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
            $procStr = !empty($procNames) ? implode(', ', $procNames) : '—';
            $empProfiles[$uname] = [
                'id'            => trim((string)$em['employee_username']),
                'name'          => trim((string)($em['employee_name'] ?: $em['employee_username'])),
                'process'       => $procStr,
                'p1_stage_keys' => $p1StageKeys,
            ];
            $membersData[$uname] = [
                'id'            => $empProfiles[$uname]['id'],
                'name'          => $empProfiles[$uname]['name'],
                'process'       => $procStr,
                'p1_stage_keys' => $p1StageKeys,
                'cl'            => 0,
                'sl'      => 0,
                'el'      => 0,
                'l'       => 0,
                'daily'   => [],
                'tot_ce'  => 0,
                'tot_qc'  => 0,
            ];
            if ($procStr !== '—') {
                foreach ($procNames as $pn) {
                    $processOptions[$pn] = $pn;
                }
            }
        }
        $emRes->free();
    }
}

// 3. Build dates & weeks for selected month
$mStart = $fMonth . '-01';
$mEnd   = date('Y-m-t', strtotime($mStart));
$allDates = [];
$curDt = new DateTime($mStart);
$endDt = new DateTime($mEnd);
$weekIdx = 1;
$weeksMap = []; // 'W1' => [dates...]
while ($curDt <= $endDt) {
    $dStr = $curDt->format('Y-m-d');
    $isSun = ((int)$curDt->format('w') === 0);
    $wKey = 'W' . $weekIdx;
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

// 4. Collect assigned members & daily production from wk_ce_jobs.stage_data
$stageKeysP1 = ['ref_cnt', 'tbl_cnt', 'fm_cnt', 'content_wc', 'ce_wc', 'le_wc'];
$stageKeysP2 = ['fqa_cnt', 'le_fqa_wc'];
$allStageKeys = array_merge($stageKeysP1, $stageKeysP2);

if (isset($mysqli) && $mysqli instanceof mysqli) {
    $jRes = $mysqli->query("SELECT `rec_date`, `uploaded_dt`, `updated_at`, `stage_data`, `ref_cnt`, `tbl_cnt`, `fm_cnt`, `content_wc`, `ce_wc`, `fqa_cnt`, `le_wc`, `le_fqa_wc` FROM `wk_ce_jobs` WHERE `stage_data` IS NOT NULL AND `stage_data` != ''");
    if ($jRes) {
        while ($jr = $jRes->fetch_assoc()) {
            $stageMap = json_decode((string)$jr['stage_data'], true);
            if (!is_array($stageMap)) continue;

            foreach ($allStageKeys as $sk) {
                $st = $stageMap[$sk] ?? null;
                if (!is_array($st) || empty($st['user'])) continue;

                $uRaw   = trim((string)$st['user']);
                $uKey   = strtoupper($uRaw);

                // Only include members who are in WK-CE Employee Profile
                if (!isset($membersData[$uKey])) continue;

                // Determine date for this stage's work
                $endTs   = (int)($st['end_ts'] ?? 0);
                $startTs = (int)($st['start_ts'] ?? 0);
                $stStat  = trim((string)($st['status'] ?? ''));
                $workDate = '';
                if ($endTs > 0) {
                    $workDate = date('Y-m-d', $endTs);
                } elseif ($startTs > 0) {
                    $workDate = date('Y-m-d', $startTs);
                } elseif ($stStat === 'Completed') {
                    $workDate = !empty($jr['uploaded_dt']) ? trim((string)$jr['uploaded_dt']) : (!empty($jr['rec_date']) ? trim((string)$jr['rec_date']) : '');
                }

                if ($workDate !== '' && isset($allDates[$workDate]) && ($stStat === 'Completed' || $endTs > 0 || $startTs > 0)) {
                    $val = is_numeric($jr[$sk] ?? '') ? (int)$jr[$sk] : 0;
                    if (!isset($membersData[$uKey]['daily'][$workDate])) {
                        $membersData[$uKey]['daily'][$workDate] = ['p1' => 0, 'p2' => 0];
                    }
                    $empP1Keys = !empty($membersData[$uKey]['p1_stage_keys']) ? $membersData[$uKey]['p1_stage_keys'] : $stageKeysP1;
                    if (in_array($sk, $empP1Keys, true)) {
                        $membersData[$uKey]['daily'][$workDate]['p1'] += $val;
                        $membersData[$uKey]['tot_ce'] += $val;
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

// Apply Search & Process filters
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

// Apply Week filter to displayed columns
$displayWeeks = ($fWeek !== '' && isset($weeksMap[$fWeek])) ? [$fWeek => $weeksMap[$fWeek]] : $weeksMap;
?>
    <div class="wk-ce-header-bar">
        <h4><i class="fas fa-users me-2"></i>Team Summary (WK-CE)</h4>
        <button type="button" class="btn btn-light btn-sm fw-semibold">
            <i class="fas fa-file-excel me-1 text-success"></i> Export Excel
        </button>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body py-2">
            <form method="GET" action="" class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label class="form-label small fw-semibold mb-1">Search</label>
                    <input type="text" name="search" value="<?= wk_h($fSearch) ?>" class="form-control form-control-sm" placeholder="ID or Employee Name...">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">Process</label>
                    <select name="process" class="form-select form-select-sm">
                        <option value="">All</option>
                        <?php foreach ($processOptions as $po): ?>
                            <option value="<?= wk_h($po) ?>" <?= $fProcess === $po ? 'selected' : '' ?>><?= wk_h($po) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">Month</label>
                    <input type="month" name="month" value="<?= wk_h($fMonth) ?>" class="form-control form-control-sm">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">Week</label>
                    <select name="week" class="form-select form-select-sm">
                        <option value="">All Weeks (W1–W<?= count($weeksMap) ?>)</option>
                        <?php foreach ($weeksMap as $wkKey => $_): ?>
                            <option value="<?= wk_h($wkKey) ?>" <?= $fWeek === $wkKey ? 'selected' : '' ?>><?= wk_h($wkKey) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2 d-flex gap-1">
                    <button type="submit" class="btn btn-primary btn-sm w-100"><i class="fas fa-filter me-1"></i>Apply</button>
                    <a href="<?= wk_h(basename($_SERVER['PHP_SELF'])) ?>" class="btn btn-outline-secondary btn-sm"><i class="fas fa-undo"></i></a>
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
                        <?php foreach ($displayWeeks as $wkKey => $wkDates): ?>
                            <?php foreach ($wkDates as $dStr):
                                $dInfo = $allDates[$dStr];
                                $sunStyle = $dInfo['is_sun'] ? 'background-color: #6b7280 !important;' : '';
                            ?>
                                <th colspan="2" style="<?= $sunStyle ?>"><?= wk_h($dInfo['label']) ?></th>
                            <?php endforeach; ?>
                            <th rowspan="2"><?= wk_h($wkKey) ?></th>
                        <?php endforeach; ?>
                        <th rowspan="2">Total CE</th>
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
                        <tr><td colspan="<?= $colCount ?>" class="text-center text-muted py-4">No assigned members found.</td></tr>
                    <?php else: ?>
                        <?php foreach ($filteredMembers as $m): ?>
                        <tr>
                            <td class="fw-semibold"><?= wk_h($m['process']) ?></td>
                            <td class="fw-semibold text-primary"><?= wk_h($m['id']) ?></td>
                            <td class="text-start fw-semibold"><?= wk_h($m['name']) ?></td>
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
                            <td class="fw-bold text-primary"><?= number_format((int)$m['tot_ce']) ?></td>
                            <td class="fw-bold text-success"><?= number_format((int)$m['tot_qc']) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
