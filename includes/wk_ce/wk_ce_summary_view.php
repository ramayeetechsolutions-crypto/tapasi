<?php
require __DIR__ . '/wk_ce_layout.php';

$curYm    = date('Y-m');
$todayStr = date('Y-m-d');

if (isset($mysqli) && $mysqli instanceof mysqli) {
    $mysqli->query("CREATE TABLE IF NOT EXISTS `wk_ce_summary_opening` (
        `month_ym` VARCHAR(7) PRIMARY KEY,
        `opening_bal` INT NOT NULL DEFAULT 0,
        `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['wk_action'] ?? '') === 'save_opening_bal') {
        $postYm  = trim($_POST['month_ym'] ?? $curYm);
        $postBal = (int)($_POST['opening_bal'] ?? 0);
        if (preg_match('/^\d{4}-\d{2}$/', $postYm)) {
            $stmt = $mysqli->prepare("INSERT INTO `wk_ce_summary_opening` (`month_ym`, `opening_bal`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `opening_bal` = VALUES(`opening_bal`)");
            if ($stmt) {
                $stmt->bind_param("si", $postYm, $postBal);
                $stmt->execute();
                $stmt->close();
            }
        }
    }
}

if (!function_exists('wk_ce_compute_month_io')) {
    function wk_ce_compute_month_io(mysqli $mysqli, string $ym, int $openingBal): array {
        $mStart = $ym . '-01';
        $mEnd   = date('Y-m-t', strtotime($mStart));
        $msEsc  = $mysqli->real_escape_string($mStart);
        $meEsc  = $mysqli->real_escape_string($mEnd);

        $ipMap    = [];
        $opMap    = [];
        $queryMap = [];

        // I/P = received files (rec_date)
        $rIp = $mysqli->query("SELECT `rec_date` AS d, COUNT(*) AS cnt FROM `wk_ce_jobs` WHERE `rec_date` BETWEEN '$msEsc' AND '$meEsc' GROUP BY `rec_date`");
        if ($rIp) {
            while ($r = $rIp->fetch_assoc()) {
                $ipMap[$r['d']] = (int)$r['cnt'];
            }
            $rIp->free();
        }

        // O/P = uploaded files (is_uploaded = 1)
        $rOp = $mysqli->query("SELECT COALESCE(NULLIF(`uploaded_dt`, ''), DATE_FORMAT(`updated_at`, '%Y-%m-%d')) AS d, COUNT(*) AS cnt FROM `wk_ce_jobs` WHERE `is_uploaded` = 1 AND COALESCE(NULLIF(`uploaded_dt`, ''), DATE_FORMAT(`updated_at`, '%Y-%m-%d')) BETWEEN '$msEsc' AND '$meEsc' GROUP BY d");
        if ($rOp) {
            while ($r = $rOp->fetch_assoc()) {
                $opMap[$r['d']] = (int)$r['cnt'];
            }
            $rOp->free();
        }

        // Queries = files currently in Query (is_query = 1)
        $rQ = $mysqli->query("SELECT COALESCE(NULLIF(DATE_FORMAT(`updated_at`, '%Y-%m-%d'), ''), NULLIF(`rec_date`, '')) AS d, COUNT(*) AS cnt FROM `wk_ce_jobs` WHERE `is_query` = 1 AND COALESCE(NULLIF(DATE_FORMAT(`updated_at`, '%Y-%m-%d'), ''), NULLIF(`rec_date`, '')) BETWEEN '$msEsc' AND '$meEsc' GROUP BY d");
        if ($rQ) {
            while ($r = $rQ->fetch_assoc()) {
                $queryMap[$r['d']] = (int)$r['cnt'];
            }
            $rQ->free();
        }

        $days         = [];
        $hand         = $openingBal;
        $totalQueries = 0;
        $cur          = new DateTime($mStart);
        $end          = new DateTime($mEnd);

        while ($cur <= $end) {
            $d  = $cur->format('Y-m-d');
            $ip = $ipMap[$d] ?? 0;
            $op = $opMap[$d] ?? 0;
            $q  = $queryMap[$d] ?? 0;
            $hand = $hand + $ip - $op - $q;
            $totalQueries += $q;
            $days[$d] = [
                'date'    => $d,
                'ip'      => $ip,
                'op'      => $op,
                'queries' => $q,
                'hand'    => $hand,
            ];
            $cur->modify('+1 day');
        }

        return [
            'days'          => $days,
            'ending_hand'   => $hand,
            'total_queries' => $totalQueries,
        ];
    }
}

$openingBal = 0;
$ioDays     = [];
$totalMonthQueries = 0;
$latestHand = 0;

$withinTatCount = 0;
$beyondTatCount = 0;
$tatBuckets = [
    '>7' => 0,
    '7'  => 0,
    '6'  => 0,
    '5'  => 0,
    '4'  => 0,
    '3'  => 0,
    '2'  => 0,
    '1'  => 0,
    '0'  => 0,
];

if (isset($mysqli) && $mysqli instanceof mysqli) {
    // Determine Opening Balance for current month:
    // 1. Saved value for current month if present
    // 2. Otherwise carry forward previous month's ending (30th/31st) Articles in Hand
    $curYmEsc = $mysqli->real_escape_string($curYm);
    $obRes = $mysqli->query("SELECT `opening_bal` FROM `wk_ce_summary_opening` WHERE `month_ym` = '$curYmEsc' LIMIT 1");
    if ($obRes && ($obRow = $obRes->fetch_assoc())) {
        $openingBal = (int)$obRow['opening_bal'];
    } else {
        $prevYm    = date('Y-m', strtotime($curYm . '-01 -1 month'));
        $prevYmEsc = $mysqli->real_escape_string($prevYm);
        $prevOb    = 0;
        $hasPrev   = false;
        $pRes = $mysqli->query("SELECT `opening_bal` FROM `wk_ce_summary_opening` WHERE `month_ym` = '$prevYmEsc' LIMIT 1");
        if ($pRes && ($pRow = $pRes->fetch_assoc())) {
            $prevOb  = (int)$pRow['opening_bal'];
            $hasPrev = true;
        }
        $prevData = wk_ce_compute_month_io($mysqli, $prevYm, $prevOb);
        $prevHasJobs = false;
        foreach ($prevData['days'] as $pd) {
            if ($pd['ip'] > 0 || $pd['op'] > 0 || $pd['queries'] > 0) {
                $prevHasJobs = true;
                break;
            }
        }
        if ($hasPrev || $prevHasJobs) {
            $openingBal = (int)$prevData['ending_hand'];
        }
    }

    $monthIo = wk_ce_compute_month_io($mysqli, $curYm, $openingBal);
    $ioDays  = array_reverse($monthIo['days'], true);
    $totalMonthQueries = (int)$monthIo['total_queries'];

    // Latest Articles in Hand up to today (or latest active day)
    $latestHand = $openingBal;
    foreach ($monthIo['days'] as $d => $info) {
        if ($d <= $todayStr) {
            $latestHand = (int)$info['hand'];
        }
    }

    // TAT Summary & TAT Breakup from active jobs in CE Process (is_query = 0 AND is_uploaded = 0)
    $tRes = $mysqli->query("SELECT `rec_date`, `rev_date` FROM `wk_ce_jobs` WHERE `is_query` = 0 AND `is_uploaded` = 0");
    if ($tRes) {
        while ($tr = $tRes->fetch_assoc()) {
            $tat = wk_calc_tat_days($todayStr, $tr['rec_date'], $tr['rev_date']);
            if ($tat === '') {
                continue;
            }
            $tatInt = (int)$tat;
            if ($tatInt > 7) {
                $beyondTatCount++;
                $tatBuckets['>7']++;
            } elseif ($tatInt >= 0 && $tatInt <= 7) {
                $withinTatCount++;
                $tatBuckets[(string)$tatInt]++;
            }
        }
        $tRes->free();
    }
}
?>
    <style>
        .wk-sum-card-hdr {
            background: linear-gradient(90deg, #f8fafc 0%, #f1f5f9 100%) !important;
            border-bottom: 1px solid #e2e8f0 !important;
        }
        .wk-sec-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 24px;
            height: 24px;
            border-radius: 6px;
            font-weight: 700;
            font-size: 0.8rem;
            color: #ffffff !important;
            margin-right: 8px;
        }
        .wk-sec-a { background: #2563eb !important; }
        .wk-sec-b { background: #16a34a !important; }
        .wk-sec-c { background: #7c3aed !important; }
        .wk-pill-ip  { background: #eff6ff !important; color: #1d4ed8 !important; border: 1px solid #bfdbfe; font-weight: 700; padding: 3px 9px; border-radius: 999px; font-size: 0.78rem; }
        .wk-pill-op  { background: #f0fdf4 !important; color: #15803d !important; border: 1px solid #bbf7d0; font-weight: 700; padding: 3px 9px; border-radius: 999px; font-size: 0.78rem; }
        .wk-pill-q   { background: #f1f5f9 !important; color: #334155 !important; border: 1px solid #cbd5e1; font-weight: 700; padding: 3px 9px; border-radius: 999px; font-size: 0.78rem; }
        .wk-kpi-pill { display: inline-block; min-width: 44px; padding: 4px 12px; border-radius: 8px; font-weight: 700; font-size: 1rem; }
        .wk-kpi-hand   { background: #eff6ff; color: #1d4ed8; }
        .wk-kpi-query  { background: #f1f5f9; color: #0f172a; }
        .wk-kpi-within { background: #f0fdf4; color: #15803d; }
        .wk-kpi-beyond { background: #fef2f2; color: #dc2626; }
        .wk-tat-cnt-zero { color: #94a3b8; font-weight: 600; }
        .wk-tat-cnt-pos  { background: #ede9fe; color: #6d28d9; padding: 2px 10px; border-radius: 999px; font-weight: 700; font-size: 0.8rem; display: inline-block; min-width: 32px; }
        .wk-tat-cnt-over { background: #fee2e2; color: #dc2626; padding: 2px 10px; border-radius: 999px; font-weight: 700; font-size: 0.8rem; display: inline-block; min-width: 32px; }
    </style>

    <div class="wk-ce-header-bar">
        <h4><i class="fas fa-chart-bar me-2"></i>CE Summary</h4>
        <span class="small opacity-75"><?= wk_h(date('F Y')) ?></span>
    </div>

    <div class="row g-3">
        <!-- (a) Input & Output Summary -->
        <div class="col-lg-7">
            <div class="wk-table-card h-100">
                <div class="p-3 wk-sum-card-hdr d-flex justify-content-between align-items-center">
                    <span class="fw-bold text-dark"><span class="wk-sec-badge wk-sec-a">a</span>Input &amp; Output Summary</span>
                </div>
                <div class="table-responsive" style="max-height: 620px;">
                    <table class="table table-hover table-bordered align-middle mb-0 wk-table">
                        <thead style="position: sticky; top: 0; z-index: 5;">
                            <tr>
                                <th>Date</th>
                                <th>I/P</th>
                                <th>O/P</th>
                                <th>Queries</th>
                                <th>Articles in Hand</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($ioDays as $d => $r):
                                $hasActivity = ($r['ip'] > 0 || $r['op'] > 0 || $r['queries'] > 0);
                                $showHand    = ($d <= $todayStr);
                            ?>
                                <tr>
                                    <td class="fw-semibold text-nowrap"><?= wk_h($r['date']) ?></td>
                                    <td><?= $r['ip'] > 0 ? '<span class="wk-pill-ip">' . (int)$r['ip'] . '</span>' : '<span class="text-muted">—</span>' ?></td>
                                    <td><?= $r['op'] > 0 ? '<span class="wk-pill-op">' . (int)$r['op'] . '</span>' : '<span class="text-muted">—</span>' ?></td>
                                    <td><?= $r['queries'] > 0 ? '<span class="wk-pill-q">' . (int)$r['queries'] . '</span>' : '<span class="text-muted">—</span>' ?></td>
                                    <td class="fw-bold text-dark"><?= $showHand ? (int)$r['hand'] : '<span class="text-muted">—</span>' ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <tr style="background: #f8fafc;">
                                <td class="fw-bold text-primary">Opening Bal</td>
                                <td><span class="text-muted">—</span></td>
                                <td><span class="text-muted">—</span></td>
                                <td><span class="text-muted">—</span></td>
                                <td>
                                    <form method="POST" action="" class="d-inline-flex align-items-center justify-content-center gap-1">
                                        <input type="hidden" name="wk_action" value="save_opening_bal">
                                        <input type="hidden" name="month_ym" value="<?= wk_h($curYm) ?>">
                                        <input type="number" name="opening_bal" value="<?= (int)$openingBal ?>" class="form-control form-control-sm text-center fw-bold border-primary" style="width: 90px;" onchange="this.form.submit()">
                                    </form>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- (b) TAT Summary & (c) TAT Breakup -->
        <div class="col-lg-5">
            <div class="wk-table-card mb-3">
                <div class="p-3 wk-sum-card-hdr fw-bold text-dark">
                    <span class="wk-sec-badge wk-sec-b">b</span>TAT Summary
                </div>
                <div class="table-responsive">
                    <table class="table table-hover table-bordered align-middle mb-0 wk-table">
                        <thead>
                            <tr>
                                <th>Articles in Hand</th>
                                <th>Queries</th>
                                <th>Within TAT</th>
                                <th>Beyond TAT</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td><span class="wk-kpi-pill wk-kpi-hand"><?= (int)$latestHand ?></span></td>
                                <td><span class="wk-kpi-pill wk-kpi-query"><?= (int)$totalMonthQueries ?></span></td>
                                <td><span class="wk-kpi-pill wk-kpi-within"><?= (int)$withinTatCount ?></span></td>
                                <td><span class="wk-kpi-pill wk-kpi-beyond"><?= (int)$beyondTatCount ?></span></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="wk-table-card">
                <div class="p-3 wk-sum-card-hdr fw-bold text-dark">
                    <span class="wk-sec-badge wk-sec-c">c</span>TAT Breakup
                </div>
                <div class="table-responsive">
                    <table class="table table-hover table-bordered align-middle mb-0 wk-table">
                        <thead>
                            <tr>
                                <th>Days</th>
                                <th>Articles</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($tatBuckets as $bucket => $cnt):
                                $isOver = ($bucket === '>7');
                            ?>
                                <tr style="<?= $isOver ? 'background: #fff5f5;' : '' ?>">
                                    <td class="fw-semibold <?= $isOver ? 'text-danger' : '' ?>"><?= wk_h($bucket) ?></td>
                                    <td>
                                        <?php if ((int)$cnt > 0): ?>
                                            <span class="<?= $isOver ? 'wk-tat-cnt-over' : 'wk-tat-cnt-pos' ?>"><?= (int)$cnt ?></span>
                                        <?php else: ?>
                                            <span class="wk-tat-cnt-zero">0</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>
