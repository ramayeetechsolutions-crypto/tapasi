<?php
/**
 * WK-AP pages calculated from wk_ap_jobs, as laid out in @RTS_AP.xlsx:
 * Dashboard, AP Summary, AP Team Summary, AP Production Report, AP TAT Report.
 */
require_once __DIR__ . '/wk_ap_layout.php';

/** Articles a job stands for; a blank count means one. */
function wk_ap_qty($job) {
    return trim((string)$job['article_count']) === '' ? 1 : max(0, (int)$job['article_count']);
}

/** Stages finished on a job: stage key => [user, name, date]. */
function wk_ap_done_stages($job) {
    $out = [];
    foreach (wk_ap_stage_data($job) as $key => $s) {
        if (($s['status'] ?? '') !== 'Completed' || empty($s['user'])) continue;
        $date = !empty($s['end_ts']) ? wk_ap_clock($s['end_ts'], 'Y-m-d') : (string)$job['upload_date'];
        if ($date !== '') $out[$key] = [(string)$s['user'], (string)($s['name'] ?? $s['user']), $date];
    }
    return $out;
}

function wk_ap_jobs(mysqli $db) {
    wk_ap_ensure_table($db);
    return wk_ap_all($db, "SELECT * FROM `wk_ap_jobs` ORDER BY `id`");
}

function wk_ap_date_param($key, $default = '') {
    $v = trim((string)($_GET[$key] ?? ''));
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : $default;
}

function wk_ap_export($name, array $head, array $rows) {
    require_once __DIR__ . '/../master_excel_helper.php';
    tapasi_output_excel_xls('wk_ap_' . $name . '_' . date('Ymd') . '.xls', $head, $rows);
}

function wk_ap_range_form($from, $to, $extra = '', $tab = '') {
    $self = basename($_SERVER['PHP_SELF']);
    if ($tab !== '') {
        $extra = '<input type="hidden" name="tab" value="' . wk_ap_h($tab) . '">' . $extra;
        $self .= '?tab=' . $tab;
    }
    echo '<div class="card border-0 shadow-sm mb-3"><div class="card-body py-2"><form method="GET" action="" class="row g-2 align-items-end">' . $extra
        . '<div class="col-md-2"><label class="form-label small fw-semibold mb-1">From Date</label><input type="date" name="from" class="form-control form-control-sm" value="' . wk_ap_h($from) . '"></div>'
        . '<div class="col-md-2"><label class="form-label small fw-semibold mb-1">To Date</label><input type="date" name="to" class="form-control form-control-sm" value="' . wk_ap_h($to) . '"></div>'
        . '<div class="col-md-2 d-flex gap-2"><button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-filter me-1"></i>Apply</button>'
        . '<a class="btn btn-outline-secondary btn-sm" href="' . wk_ap_h($self) . '">Reset</a></div></form></div></div>';
}

/* ---------- Dashboard ---------- */

function wk_ap_kpi(array $cards, $col = 'col-md-3 col-sm-6') {
    echo '<div class="row mb-3 g-3">';
    // A fifth value adds the percentage badge of the CE / TS job cards.
    $badges = ['cyan' => ['#ccfbf1', '#0f766e'], 'amber' => ['#fef3c7', '#b45309'], 'blue' => ['#dbeafe', '#1d4ed8'], 'emerald' => ['#d1fae5', '#047857']];
    foreach ($cards as $card) {
        [$label, $value, $color, $icon] = $card;
        $badge = '';
        if (isset($card[4])) {
            [$bg, $fg] = $badges[$color];
            $badge = ' <span style="font-size:0.72rem;font-weight:700;padding:2px 8px;border-radius:999px;background:' . $bg . ';color:' . $fg . ';">' . (int)$card[4] . '%</span>';
        }
        echo '<div class="' . $col . '"><div class="sys-kpi-card h-100 kpi-' . $color . '"><div class="sys-kpi-icon"><i class="fas ' . $icon . '"></i></div>'
            . '<div class="sys-kpi-body"><div class="sys-kpi-label">' . wk_ap_h($label) . '</div><div class="sys-kpi-value d-flex align-items-center gap-2">' . wk_ap_h($value) . $badge . '</div></div></div></div>';
    }
    echo '</div>';
}

function wk_ap_dashboard() {
    if (!wk_ap_require()) return;
    wk_ap_header('WK-AP Dashboard', 'fa-tachometer-alt',
        '<a href="wk_ap_summary.php" class="btn btn-light btn-sm fw-semibold"><i class="fas fa-chart-bar me-1"></i> AP Summary</a>'
        . '<a href="wk_ap_process.php" class="btn btn-primary btn-sm fw-semibold"><i class="fas fa-plus me-1"></i> AP Process</a>');
    ['journals' => $j, 'sum' => $sum, 'dist' => $dist] = wk_ap_dashboard_data();

    // Same cards and tables as the WK-CE and WK-TS dashboards.
    $cards = function (array $list, $class) {
        echo '<div class="row g-3 ' . $class . '">';
        foreach ($list as [$label, $value, $color, $icon]) {
            echo '<div class="col-md-3 col-sm-6"><div class="wk-ap-kpi"><div class="wk-ap-kpi-icon bg-' . $color . ' bg-opacity-10 text-' . $color . '"><i class="fas ' . $icon . '"></i></div>'
                . '<div><div class="wk-ap-kpi-label">' . wk_ap_h($label) . '</div><div class="wk-ap-kpi-val">' . (int)$value . '</div></div></div></div>';
        }
        echo '</div>';
    };
    ?>
    <style>
    .wk-ap-kpi { background:#fff; border:1px solid #e2e8f0; border-radius:10px; padding:14px 16px; box-shadow:0 2px 6px rgba(15,23,42,.04); display:flex; align-items:center; gap:12px; height:100%; }
    .wk-ap-kpi-icon { width:42px; height:42px; border-radius:10px; display:flex; align-items:center; justify-content:center; font-size:1.1rem; flex-shrink:0; }
    .wk-ap-kpi-label { font-size:.75rem; font-weight:600; color:#64748b; text-transform:uppercase; letter-spacing:.03em; }
    .wk-ap-kpi-val { font-size:1.45rem; font-weight:700; color:#0f172a; line-height:1.2; }
    html body table.wk-ap-table.wk-ap-dash thead th { padding:10px 8px !important; background:#5e6b77 !important; }
    html body table.wk-ap-table.wk-ap-dash tbody td { padding:9px 8px !important; }
    </style>
    <?php
    $cards([
        ['Total Journals', $j['total'], 'primary', 'fa-book'], ['Active Journals', $j['active'], 'success', 'fa-check-circle'],
        ['Passive Journals', $j['passive'], 'warning', 'fa-pause-circle'], ['Inactive Journals', $j['inactive'], 'danger', 'fa-times-circle'],
    ], 'mb-3');
    foreach (['CRX' => 'Correction Articles', 'CWDC' => 'Combined/Web/DOI/CTP Articles'] as $k => $title) {
        echo '<div class="fw-bold text-dark mb-2">' . wk_ap_h($title) . '</div>';
        $cards([
            ['Total Jobs', $sum[$k]['total'], 'info', 'fa-layer-group'], ['Need to Assign', $sum[$k]['assign'], 'warning', 'fa-hourglass-half'],
            ['In Progress', $sum[$k]['progress'], 'primary', 'fa-spinner'], ['Completed', $sum[$k]['done'], 'success', 'fa-check-double'],
        ], $k === 'CRX' ? 'mb-3' : 'mb-4');
    }
    ?>
    <div class="row g-3">
        <div class="col-md-5">
            <div class="wk-ap-card h-100">
                <div class="p-3 border-bottom bg-light fw-bold text-dark"><i class="fas fa-calendar-day me-2 text-primary"></i>Today's Overview</div>
                <div class="table-responsive">
                    <table class="table table-bordered align-middle mb-0 wk-ap-table wk-ap-dash">
                        <thead><tr><th class="text-start ps-3">Metric</th><th>Crx</th><th>CWDC</th></tr></thead>
                        <tbody>
                            <?php foreach (['Input Articles' => ['in', 'bg-primary'], 'Output Articles' => ['out', 'bg-success'], 'In Progress Articles' => ['open', 'bg-warning text-dark']] as $label => [$key, $badge]): ?>
                                <tr><td class="text-start ps-3 fw-semibold"><?= wk_ap_h($label) ?></td>
                                    <td><span class="badge <?= $badge ?>"><?= (int)$sum['CRX'][$key] ?></span></td>
                                    <td><span class="badge <?= $badge ?>"><?= (int)$sum['CWDC'][$key] ?></span></td></tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-md-7">
            <div class="wk-ap-card h-100">
                <div class="p-3 border-bottom bg-light fw-bold text-dark"><i class="fas fa-chart-pie me-2 text-success"></i>Job In-Progress Distribution (Correction)</div>
                <div class="table-responsive">
                    <table class="table table-bordered align-middle mb-0 wk-ap-table wk-ap-dash">
                        <thead><tr><th class="text-start ps-3">Process</th><th>In-Progress</th><th>Completed</th><th>Pending</th></tr></thead>
                        <tbody>
                            <?php foreach ($dist as $src => $v): ?>
                                <tr><td class="text-start ps-3 fw-semibold"><?= wk_ap_h("$src Articles") ?></td><td><?= (int)$v[0] ?></td><td><?= (int)$v[1] ?></td><td><?= (int)$v[2] ?></td></tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
    <?php
}

/** The workbook's DASHBOARD block. Also shown on the landing dashboard of WK_AP members. */
function wk_ap_dashboard_data() {
    global $mysqli;

    // Journal counts, worked out as on the TL dashboard.
    $master = [];
    $res = $mysqli->query("SELECT status, COUNT(*) AS c FROM client_master GROUP BY status");
    while ($r = $res->fetch_assoc()) $master[$r['status']] = (int)$r['c'];
    $active = (int)$mysqli->query("SELECT COUNT(DISTINCT client_id) FROM jobs WHERE client_id IN (SELECT client_id FROM client_master WHERE status = 'Active')")->fetch_row()[0];
    $passive = max(0, ($master['Active'] ?? 0) - $active);
    $inactive = $master['Inactive'] ?? 0;

    $jobs = wk_ap_jobs($mysqli);
    $today = wk_ap_today();
    $blank = ['total' => 0, 'assign' => 0, 'progress' => 0, 'done' => 0, 'in' => 0, 'out' => 0, 'open' => 0];
    $sum = ['CRX' => $blank, 'CWDC' => $blank];
    $dist = [];
    foreach (['JOW', 'Mail', 'JOW & Mail'] as $src) $dist[$src] = [0, 0, 0];

    foreach ($jobs as $job) {
        $s = &$sum[$job['stream']];
        $n = wk_ap_qty($job);
        $stages = wk_ap_stage_data($job);
        $done = wk_ap_done($job);
        $s['total'] += $n;
        if ($done) $s['done'] += $n;
        elseif (!$stages) $s['assign'] += $n;
        else $s['progress'] += $n;
        if ($job['received_date'] === $today) $s['in'] += $n;
        if ($done && $job['upload_date'] === $today) $s['out'] += $n;
        if (!$done && $job['bucket'] === 'process') $s['open'] += $n;
        unset($s);

        $src = (string)($job['received_from'] ?? '');
        if ($job['stream'] === 'CRX' && isset($dist[$src])) {
            $started = array_filter($stages, fn($x) => in_array($x['status'] ?? '', ['In Progress', 'Completed'], true));
            $col = $done ? 1 : ($job['bucket'] === 'process' && $started ? 0 : 2);
            $dist[$src][$col] += $n;
        }
    }

    return [
        'journals' => ['total' => $active + $passive + $inactive, 'active' => $active, 'passive' => $passive, 'inactive' => $inactive],
        'sum' => $sum, 'dist' => $dist,
    ];
}

/** The block on the landing dashboard of WK_AP members, styled like the CE / TS landing dashboard. */
function wk_ap_dashboard_cards() {
    wk_ap_styles();
    ['journals' => $j, 'sum' => $sum, 'dist' => $dist] = wk_ap_dashboard_data();
    ['total' => $total, 'active' => $active, 'passive' => $passive, 'inactive' => $inactive] = $j;

    wk_ap_kpi([
        ['Total Journals', $active + $passive + $inactive, 'blue', 'fa-book'], ['Active Journals', $active, 'cyan', 'fa-check-circle'],
        ['Passive Journals', $passive, 'amber', 'fa-pause-circle'], ['Inactive Journals', $inactive, 'rose', 'fa-ban'],
    ]);
    foreach (['CRX' => 'Correction Articles', 'CWDC' => 'Combined/Web/DOI/CTP Articles'] as $k => $title) {
        $x = $sum[$k];
        $pct = fn($n) => $x['total'] > 0 ? round($n / $x['total'] * 100) : 0;
        echo '<h6 class="fw-bold mb-2">' . wk_ap_h($title) . '</h6>';
        wk_ap_kpi([
            ['Total Jobs', $x['total'], 'cyan', 'fa-tasks', 100],
            ['Need to Assign', $x['assign'], 'amber', 'fa-clock', $pct($x['assign'])],
            ['In Progress', $x['progress'], 'blue', 'fa-spinner', $pct($x['progress'])],
            ['Completed', $x['done'], 'emerald', 'fa-check-circle', $pct($x['done'])],
        ]);
    }

    $overview = [
        ['Input Articles', 'in', '#0d6efd', 'bg-primary', 'fa-file-import'],
        ['Output Articles', 'out', '#198754', 'bg-success', 'fa-file-export'],
        ['In Progress Articles', 'open', '#f59e0b', 'bg-warning text-white', 'fa-spinner fa-spin'],
    ];
    ?>
    <style>
    .wk-ap-today { display:flex; flex-direction:column; gap:14px; }
    .wk-ap-today > div { display:flex; align-items:center; gap:14px; padding:16px 18px; background:#f8f9fa; border-radius:10px; border-left:4px solid; transition:transform .2s ease, box-shadow .25s ease; }
    .wk-ap-today > div:hover { transform:translateY(-2px); box-shadow:0 4px 12px rgba(0,0,0,.06); }
    .wk-ap-today .wk-ap-ico { width:46px; height:46px; border-radius:10px; display:flex; align-items:center; justify-content:center; color:#fff; font-size:18px; flex-shrink:0; box-shadow:0 3px 8px rgba(0,0,0,.12); }
    .wk-ap-today .wk-ap-num { min-width:56px; text-align:center; }
    .wk-ap-today h4 { margin:0; font-size:1.45rem; font-weight:700; color:#1e293b !important; }
    .wk-ap-today p { margin:2px 0 0; color:#64748b; font-size:.85rem; font-weight:500; }
    </style>
    <div class="row mt-4 g-3 mb-3">
        <div class="col-md-6">
            <div class="card h-100">
                <div class="card-header bg-white py-3">
                    <h5 class="mb-0" style="font-weight:700;color:#2c3e50 !important;"><i class="fas fa-calendar-check me-2"></i>Today's Overview</h5>
                </div>
                <div class="card-body">
                    <div class="wk-ap-today">
                        <?php foreach ($overview as [$label, $key, $line, $bg, $icon]): ?>
                            <div style="border-left-color: <?= $line ?>;">
                                <div class="wk-ap-ico <?= $bg ?>"><i class="fas <?= $icon ?>"></i></div>
                                <div class="flex-grow-1 fw-semibold" style="color:#64748b !important;"><?= wk_ap_h($label) ?></div>
                                <div class="wk-ap-num"><h4 style="color:#1e293b !important;"><?= (int)$sum['CRX'][$key] ?></h4><p style="color:#64748b !important;">Crx</p></div>
                                <div class="wk-ap-num"><h4 style="color:#1e293b !important;"><?= (int)$sum['CWDC'][$key] ?></h4><p style="color:#64748b !important;">CWDC</p></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="card h-100">
                <div class="card-header bg-white py-3">
                    <h5 class="mb-0" style="font-weight:700;color:#2c3e50 !important;"><i class="fas fa-chart-pie me-2"></i>Job In-Progress Distribution (Correction)</h5>
                </div>
                <div class="card-body d-flex flex-column">
                    <div class="table-responsive flex-grow-1 d-flex">
                        <table class="table table-hover table-bordered align-middle mb-0 text-center w-100" style="height:100%;">
                            <thead class="table-light"><tr><th class="text-start">Process</th><th>In-Progress</th><th>Completed</th><th>Pending</th></tr></thead>
                            <tbody>
                                <?php foreach ($dist as $src => $v): ?>
                                    <tr><td class="text-start fw-semibold"><?= wk_ap_h("$src Articles") ?></td><td><?= (int)$v[0] ?></td><td><?= (int)$v[1] ?></td><td><?= (int)$v[2] ?></td></tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php
}

/* ---------- AP Summary ---------- */

/**
 * One stream's figures: a row per date (newest first) plus the current position.
 * Articles in Hand = previous + input + resolved queries - output - queries, from the opening balance.
 */
function wk_ap_stream_summary(array $jobs, $stream, $opening, $asOf, array $dates = []) {
    $jobs = array_values(array_filter($jobs, fn($j) => $j['stream'] === $stream));
    $events = [];
    $add = function ($date, $k, $n) use (&$events, $asOf) {
        if ($date === '' || ($asOf !== '' && $date < $asOf)) return;
        $events[$date] ??= ['ip' => 0, 'op' => 0, 'q' => 0, 'back' => 0, 'ids' => []];
        $events[$date][$k] += $n;
    };
    $note = function ($date, $id) use (&$events) {
        if (isset($events[$date])) $events[$date]['ids'][$id] = (int)$id;
    };
    $resolved = fn($j) => $j['bucket'] !== 'query' && $j['query_date'] !== '' && $j['resolved_date'] !== '';
    foreach ($jobs as $j) {
        $n = wk_ap_qty($j);
        $add($j['received_date'], 'ip', $n);
        if (wk_ap_done($j)) $add($j['upload_date'], 'op', $n);
        $add($j['query_date'], 'q', $n);
        if ($resolved($j)) $add($j['resolved_date'], 'back', $n);
        $note($j['received_date'], $j['id']);
        if (wk_ap_done($j)) $note($j['upload_date'], $j['id']);
        $note($j['query_date'], $j['id']);
    }
    // Dates with activity in the other stream only still show this stream's position.
    foreach ($dates as $date) $add($date, 'ip', 0);
    ksort($events);

    // Split of the jobs open on a date by how long they had been waiting.
    $openOn = function ($date) use ($jobs, $resolved) {
        $split = ['within' => 0, 'beyond' => 0, 'ages' => [], 'open' => [], 'ageIds' => []];
        foreach ($jobs as $j) {
            if ($j['received_date'] === '' || $j['received_date'] > $date) continue;
            if (wk_ap_done($j) && $j['upload_date'] <= $date) continue;
            if ($j['query_date'] !== '' && $j['query_date'] <= $date && !($resolved($j) && $j['resolved_date'] <= $date)) continue;
            $age = max(0, (int)wk_ap_workdays($j['received_date'], $date));
            $n = wk_ap_qty($j);
            $split[$age <= WK_AP_TAT_LIMIT ? 'within' : 'beyond'] += $n;
            $slot = $age > 7 ? '>7' : (string)$age;
            $split['ages'][$slot] = ($split['ages'][$slot] ?? 0) + $n;
            $split['open'][] = (int)$j['id'];
            $split['ageIds'][$slot][] = (int)$j['id'];
        }
        return $split;
    };

    $hand = $opening;
    $days = [];
    foreach ($events as $date => $e) {
        $hand += $e['ip'] + $e['back'] - $e['op'] - $e['q'];
        $days[$date] = $e + ['hand' => $hand] + $openOn($date);
    }
    krsort($days);

    $queries = 0;
    $queryIds = [];
    foreach ($jobs as $j) {
        if ($j['bucket'] !== 'query') continue;
        $queries += wk_ap_qty($j);
        $queryIds[] = (int)$j['id'];
    }
    return ['days' => $days, 'hand' => $hand, 'queries' => $queries, 'queryIds' => $queryIds, 'now' => $openOn(wk_ap_today())];
}

function wk_ap_summary() {
    global $mysqli;
    if (!($role = wk_ap_require())) return;

    $mysqli->query("CREATE TABLE IF NOT EXISTS `wk_ap_opening` (
        `stream` VARCHAR(10) NOT NULL PRIMARY KEY,
        `as_of` VARCHAR(20) NOT NULL DEFAULT '',
        `articles` INT NOT NULL DEFAULT 0
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['wk_action'] ?? '') === 'opening') {
        $stream = (string)($_POST['stream'] ?? '');
        $asOf = trim((string)($_POST['as_of'] ?? ''));
        if ($role !== 'exec' && isset(wk_ap_streams()[$stream]) && ($asOf === '' || preg_match('/^\d{4}-\d{2}-\d{2}$/', $asOf))) {
            wk_ap_run($mysqli, "REPLACE INTO `wk_ap_opening` (`stream`, `as_of`, `articles`) VALUES (?, ?, ?)", [$stream, $asOf, (int)($_POST['articles'] ?? 0)])->close();
            wk_ap_redirect(['msg' => 'Opening balance saved.']);
        }
        wk_ap_redirect(['msg' => 'Opening balance was not saved.', 'err' => 1]);
    }

    $opening = ['CRX' => ['as_of' => '', 'articles' => 0], 'CWDC' => ['as_of' => '', 'articles' => 0]];
    foreach (wk_ap_all($mysqli, "SELECT * FROM `wk_ap_opening`") as $o) $opening[$o['stream']] = $o;

    $jobs = wk_ap_jobs($mysqli);
    $data = [];
    $active = [];
    foreach (array_keys(wk_ap_streams()) as $s) {
        $first = wk_ap_stream_summary($jobs, $s, (int)$opening[$s]['articles'], $opening[$s]['as_of']);
        $active = array_merge($active, array_keys($first['days']));
    }
    foreach (array_keys(wk_ap_streams()) as $s) {
        $data[$s] = wk_ap_stream_summary($jobs, $s, (int)$opening[$s]['articles'], $opening[$s]['as_of'], $active);
    }
    $stream = wk_ap_stream();
    $d = $data[$stream];

    // The selected stream by date, as in the workbook's AP Summary block.
    $label = $stream === 'CRX' ? 'Crx' : 'CWDC';
    $head = ['Date', 'Input', 'Output', 'Articles in Hand', 'Queries', 'Within TAT', 'Beyond TAT'];
    $all = [];
    foreach ($d['days'] as $date => $x) {
        $all[] = [wk_ap_dmy($date), $x['ip'], $x['op'], $x['hand'], $x['q'], $x['within'], $x['beyond']];
    }
    if (isset($_GET['export'])) wk_ap_export('summary_' . strtolower($stream), $head, $all);

    // Job details for the drilldown popup.
    $list = [];
    foreach ($jobs as $job) {
        if ($job['stream'] !== $stream) continue;
        $list[(int)$job['id']] = [
            (string)$job['journal_issue'],
            (string)($stream === 'CRX' ? $job['article_id'] : $job['pubcode']),
            (string)($stream === 'CRX' ? $job['correction_type'] : $job['process']),
            (string)$job['wk_pe'],
            wk_ap_done($job) ? 'Completed' : ($job['bucket'] === 'query' ? 'In Query' : (string)$job['status']),
        ];
    }

    $dash = '<span class="text-muted">—</span>';
    $badge = fn($v, $class) => $v ? '<span class="badge ' . $class . '">' . (int)$v . '</span>' : $dash;
    $click = fn($title, $info, array $ids) => 'class="wk-ap-drill" style="cursor:pointer;" data-title="' . wk_ap_h($title) . '" data-info="' . wk_ap_h($info)
        . '" data-ids="' . wk_ap_h(implode(',', $ids)) . '"';

    wk_ap_header('AP Summary (' . wk_ap_streams()[$stream] . ')', 'fa-chart-bar',
        '<span class="small opacity-75 align-self-center">Click any count or row to view detailed breakdown modal</span>' . wk_ap_export_button(['tab' => $stream]), [$stream]);
    ?>
    <div class="row g-3 mb-3">
        <div class="col-lg-7">
            <div class="wk-ap-card h-100">
                <div class="p-3 border-bottom bg-light d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <span class="fw-bold text-dark"><span class="badge bg-primary me-2">a</span>Input &amp; Output Summary</span>
                    <?php if ($role !== 'exec'): ?>
                        <form method="POST" action="?tab=<?= $stream ?>" class="d-flex gap-2 align-items-center">
                            <input type="hidden" name="wk_action" value="opening"><input type="hidden" name="stream" value="<?= $stream ?>">
                            <span class="small fw-semibold text-nowrap">Opening balance</span>
                            <input type="number" name="articles" class="form-control form-control-sm" style="width:90px;" value="<?= (int)$opening[$stream]['articles'] ?>">
                            <input type="date" name="as_of" class="form-control form-control-sm" title="As of" value="<?= wk_ap_h($opening[$stream]['as_of']) ?>">
                            <button type="submit" class="btn btn-outline-primary btn-sm">Save</button>
                        </form>
                    <?php endif; ?>
                </div>
                <div class="table-responsive" style="max-height:70vh;">
                    <table class="table table-hover table-bordered align-middle mb-0 wk-ap-table wk-ap-summary">
                        <thead style="position:sticky;top:0;z-index:5;"><tr><th>Date</th><th>I/P</th><th>O/P</th><th>Queries</th><th>Articles in Hand</th></tr></thead>
                        <tbody>
                            <?php foreach ($d['days'] as $date => $x): ?>
                                <tr <?= $click("Input & Output — " . wk_ap_dmy($date), "Date: " . wk_ap_dmy($date) . " | I/P: {$x['ip']} | O/P: {$x['op']} | Queries: {$x['q']} | Articles in Hand: {$x['hand']}", array_values($x['ids'])) ?>>
                                    <td class="fw-semibold"><?= wk_ap_h(wk_ap_dmy($date)) ?></td>
                                    <td><?= $badge($x['ip'], 'bg-primary') ?></td>
                                    <td><?= $badge($x['op'], 'bg-success') ?></td>
                                    <td><?= $badge($x['q'], 'bg-warning text-dark') ?></td>
                                    <td class="fw-bold"><?= (int)$x['hand'] ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <tr><td class="fw-semibold">Opening Bal</td><td><?= $dash ?></td><td><?= $dash ?></td><td><?= $dash ?></td><td class="fw-bold"><?= (int)$opening[$stream]['articles'] ?></td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="wk-ap-card mb-3">
                <div class="p-3 border-bottom bg-light fw-bold text-dark"><span class="badge bg-success me-2">b</span>TAT Summary</div>
                <div class="table-responsive">
                    <table class="table table-hover table-bordered align-middle mb-0 wk-ap-table wk-ap-summary">
                        <thead><tr><th>Articles in Hand</th><th>Queries</th><th>Within TAT</th><th>Beyond TAT</th></tr></thead>
                        <tbody>
                            <tr <?= $click('TAT Summary', "Articles in Hand: {$d['hand']} | Queries: {$d['queries']} | Within TAT: {$d['now']['within']} | Beyond TAT: {$d['now']['beyond']}", array_merge($d['now']['open'], $d['queryIds'])) ?>>
                                <td class="fw-bold fs-6 text-primary"><?= (int)$d['hand'] ?></td>
                                <td class="fw-bold fs-6 text-warning"><?= $d['queries'] ? (int)$d['queries'] : '—' ?></td>
                                <td class="fw-bold fs-6 text-success"><?= $d['now']['within'] ? (int)$d['now']['within'] : '—' ?></td>
                                <td class="fw-bold fs-6 text-danger"><?= $d['now']['beyond'] ? (int)$d['now']['beyond'] : '—' ?></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="wk-ap-card">
                <div class="p-3 border-bottom bg-light fw-bold text-dark"><span class="badge bg-info text-dark me-2">c</span>TAT Breakup</div>
                <div class="table-responsive">
                    <table class="table table-hover table-bordered align-middle mb-0 wk-ap-table wk-ap-summary">
                        <thead><tr><th>Days</th><th>Articles</th></tr></thead>
                        <tbody>
                            <?php foreach (['>7', '7', '6', '5', '4', '3', '2', '1', '0'] as $slot):
                                $n = $d['now']['ages'][$slot] ?? 0; ?>
                                <tr <?= $click("TAT Breakup — $slot Days", "Articles in $slot Days bucket: $n", $d['now']['ageIds'][$slot] ?? []) ?>>
                                    <td class="fw-semibold"><?= wk_ap_h($slot) ?></td>
                                    <td><?= $badge($n, 'bg-secondary') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    <?php wk_ap_table("AP Summary ($label)", $head, $all, 'No jobs yet.'); ?>
    <div class="small text-muted">Within TAT: <?= WK_AP_TAT_LIMIT ?> working day or less. Resolved queries are added back to Articles in Hand on the resolved date.</div>
</div>

<div class="modal fade" id="wkApDrill" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title"></h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-info mb-3"></div>
                <div class="table-responsive">
                    <table class="table table-bordered table-sm wk-ap-table mb-0">
                        <thead><tr><th>S.No</th><th>Journal</th><th><?= $stream === 'CRX' ? 'Article ID' : 'Pubcode' ?></th><th>Process</th><th>WK PE</th><th>Status</th></tr></thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button></div>
        </div>
    </div>
</div>
<script>
var wkApJobs = <?= json_encode((object)$list, JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
document.querySelectorAll('.wk-ap-drill').forEach(function (row) {
    row.addEventListener('click', function () {
        var modal = document.getElementById('wkApDrill');
        var body = modal.querySelector('tbody');
        modal.querySelector('.modal-title').textContent = this.getAttribute('data-title');
        modal.querySelector('.alert').textContent = this.getAttribute('data-info');
        body.textContent = '';
        var ids = this.getAttribute('data-ids').split(',').filter(function (id) { return wkApJobs[id]; });
        ids.forEach(function (id, i) {
            var tr = body.insertRow();
            [i + 1].concat(wkApJobs[id]).forEach(function (v) { tr.insertCell().textContent = v; });
        });
        if (!ids.length) {
            var cell = body.insertRow().insertCell();
            cell.colSpan = 6;
            cell.textContent = 'No jobs.';
        }
        new bootstrap.Modal(modal).show();
    });
});
</script>
<?php
}

/* ---------- AP Team Summary ---------- */

/** Active WK_AP members: lower-case username => [username, name, employee id]. */
function wk_ap_team(mysqli $db) {
    $out = [];
    foreach (wk_ap_all($db, "SELECT em.employee_username, em.employee_name, em.employee_id, em.user_role_id FROM employee_master em
        JOIN team_master tm ON em.team_id = tm.team_id WHERE tm.team_name = 'WK_AP' AND em.status = 'Active' ORDER BY em.employee_name") as $e) {
        if ((int)$e['user_role_id'] === 3) continue;
        $out[strtolower($e['employee_username'])] = [$e['employee_username'], $e['employee_name'], $e['employee_id']];
    }
    return $out;
}

function wk_ap_team_summary() {
    global $mysqli;
    if (!wk_ap_require(true)) return;

    $from = wk_ap_date_param('from');
    $to = wk_ap_date_param('to');
    $stream = wk_ap_stream();
    $people = array_map(fn($m) => $m[1], wk_ap_team($mysqli));
    $grid = [];
    foreach (wk_ap_jobs($mysqli) as $job) {
        if ($job['stream'] !== $stream) continue;
        foreach (wk_ap_done_stages($job) as [$user, $name, $date]) {
            if (($from !== '' && $date < $from) || ($to !== '' && $date > $to)) continue;
            $key = strtolower($user);
            $people[$key] ??= $name;
            $grid[$date][$key] = ($grid[$date][$key] ?? 0) + wk_ap_qty($job);
        }
    }
    ksort($grid);
    $head = array_merge(['Date'], array_values($people), ['Total']);
    $rows = [];
    foreach ($grid as $date => $counts) {
        $rows[] = array_merge([wk_ap_dmy($date)], array_map(fn($k) => $counts[$k] ?? 0, array_keys($people)), [array_sum($counts)]);
    }
    if (isset($_GET['export'])) wk_ap_export('team_summary', $head, $rows);

    wk_ap_header('AP Team Summary', 'fa-users', wk_ap_export_button(['tab' => $stream, 'from' => $from, 'to' => $to]), [$stream, ['from' => $from, 'to' => $to]]);
    wk_ap_range_form($from, $to, '', $stream);
    wk_ap_table('Articles completed per day', $head, $rows, 'No completed work yet.');
    echo '</div>';
}

/* ---------- AP Production Report ---------- */

function wk_ap_production() {
    global $mysqli;
    if (!wk_ap_require(true)) return;

    $mysqli->query("CREATE TABLE IF NOT EXISTS `wk_ap_production_note` (
        `work_date` VARCHAR(20) NOT NULL,
        `username` VARCHAR(100) NOT NULL,
        `other_minutes` INT NOT NULL DEFAULT 0,
        `remarks` TEXT NULL,
        PRIMARY KEY (`work_date`, `username`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $stream = wk_ap_stream();
    $today = wk_ap_today();
    $from = wk_ap_date_param('from', $today);
    $to = wk_ap_date_param('to', $from);

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['wk_action'] ?? '') === 'note') {
        $user = trim((string)($_POST['username'] ?? ''));
        if ($user !== '' && $from === $to) {
            wk_ap_run($mysqli, "REPLACE INTO `wk_ap_production_note` (`work_date`, `username`, `other_minutes`, `remarks`) VALUES (?, ?, ?, ?)",
                [$from, $user, (int)($_POST['other_minutes'] ?? 0), trim((string)($_POST['remarks'] ?? ''))])->close();
            wk_ap_redirect(['tab' => $stream, 'from' => $from, 'to' => $to, 'msg' => 'Saved.']);
        }
        wk_ap_redirect(['tab' => $stream, 'from' => $from, 'to' => $to, 'msg' => 'Pick a single date to enter remarks.', 'err' => 1]);
    }

    $types = ['Simple', 'Medium', 'Complex', 'DOI', 'W+HTC', 'CTP', 'Web', 'Combined'];
    $qcs = ['Full QC', 'W+HTC QC', 'Part QC', 'Pgn & QC'];
    $processType = [
        'htc/doi' => 'DOI', 're_htc/doi' => 'DOI', 'htc' => 'DOI', 'doi' => 'DOI', 'web+htc' => 'W+HTC', 're_web/re_htc' => 'W+HTC',
        'ctp' => 'CTP', 're_ctp' => 'CTP', 'web' => 'Web', 're_web' => 'Web', 'combined' => 'Combined', 're_combined' => 'Combined',
    ];
    $blank = fn($name, $user) => ['name' => $name, 'user' => $user, 'n' => array_fill_keys(array_merge($types, $qcs), 0), 'oths' => 0, 'cms' => 0, 'articles' => [], 'remarks' => []];
    $people = [];
    foreach (wk_ap_team($mysqli) as $key => $m) $people[$key] = $blank($m[1], $m[0]);

    foreach (wk_ap_jobs($mysqli) as $job) {
        if ($job['stream'] !== $stream) continue;
        foreach (wk_ap_done_stages($job) as $stage => [$user, $name, $date]) {
            if ($date < $from || $date > $to) continue;
            $key = strtolower($user);
            $people[$key] ??= $blank($name, $user);
            $p = &$people[$key];
            $n = wk_ap_qty($job);
            $process = strtolower((string)($job['process'] ?? ''));
            if ($stage === 'qc_by') {
                $col = $job['qc_points'] === '2nd QC' ? 'Part QC' : (($processType[$process] ?? '') === 'W+HTC' ? 'W+HTC QC' : 'Full QC');
                $p['n'][$col] += $n;
            } else {
                $col = $stage === 'crx_by' ? (string)$job['correction_type'] : ($processType[$process] ?? '');
                if (isset($p['n'][$col])) $p['n'][$col] += $n;
                if ($stage === 'crx_by') {
                    if ($job['pagination'] === 'QC') $p['n']['Pgn & QC'] += $n;
                    $p['oths'] += (int)$job['other_minutes'];
                    $p['cms'] += (int)$job['comment_count'];
                }
            }
            $ref = $job['stream'] === 'CRX' ? $job['article_id'] : $job['journal_issue'];
            if ($ref !== '') $p['articles'][$ref] = true;
            unset($p);
        }
    }

    $notes = [];
    foreach (wk_ap_all($mysqli, "SELECT * FROM `wk_ap_production_note` WHERE `work_date` BETWEEN ? AND ?", [$from, $to]) as $note) {
        $key = strtolower($note['username']);
        $people[$key] ??= $blank($note['username'], $note['username']);
        $people[$key]['oths'] += (int)$note['other_minutes'];
        if (trim((string)$note['remarks']) !== '') $people[$key]['remarks'][] = $note['remarks'];
        $notes[$key] = $note;
    }

    $head = array_merge(['Name', 'Total'], $types, $qcs, ['Oths (Mins)', 'Remarks', 'Ext Cms', 'Articles', 'Total']);
    $rows = [];
    foreach ($people as $p) {
        $work = array_sum(array_intersect_key($p['n'], array_flip($types)));
        $rows[] = array_merge([$p['name'], $work], array_values($p['n']), [
            $p['oths'], implode('; ', $p['remarks']), $p['cms'], implode('; ', array_keys($p['articles'])), array_sum($p['n']),
        ]);
    }
    if (isset($_GET['export'])) wk_ap_export('production', $head, $rows);

    wk_ap_header('AP Production Report', 'fa-industry', wk_ap_export_button(['tab' => $stream, 'from' => $from, 'to' => $to]), [$stream, ['from' => $from, 'to' => $to]]);
    wk_ap_range_form($from, $to, '', $stream);
    wk_ap_table(wk_ap_dmy($from) . ($to !== $from ? ' to ' . wk_ap_dmy($to) : ''), $head, $rows, 'No completed work in this period.');

    if ($from === $to && $people) {
        echo '<div class="wk-ap-card p-3"><div class="fw-bold mb-2">Other timings and remarks for ' . wk_ap_h(wk_ap_dmy($from)) . '</div>'
            . '<form method="POST" action="" class="row g-2 align-items-end"><input type="hidden" name="wk_action" value="note">'
            . '<div class="col-md-3"><label class="form-label small fw-semibold mb-1">Name</label><select name="username" id="wkApNoteUser" class="form-select form-select-sm" required><option value="">Select</option>';
        foreach ($people as $key => $p) {
            echo '<option value="' . wk_ap_h($p['user']) . '" data-min="' . (int)($notes[$key]['other_minutes'] ?? 0) . '" data-remarks="' . wk_ap_h($notes[$key]['remarks'] ?? '') . '">' . wk_ap_h($p['name']) . '</option>';
        }
        echo '</select></div><div class="col-md-2"><label class="form-label small fw-semibold mb-1">Other (Mins)</label><input type="number" min="0" name="other_minutes" id="wkApNoteMin" class="form-control form-control-sm"></div>'
            . '<div class="col-md-5"><label class="form-label small fw-semibold mb-1">Remarks</label><input type="text" name="remarks" id="wkApNoteRemarks" class="form-control form-control-sm"></div>'
            . '<div class="col-md-2"><button type="submit" class="btn btn-primary btn-sm">Save</button></div></form></div>'
            . "<script>document.getElementById('wkApNoteUser').addEventListener('change', function () { var o = this.options[this.selectedIndex];"
            . "document.getElementById('wkApNoteMin').value = o.getAttribute('data-min') || ''; document.getElementById('wkApNoteRemarks').value = o.getAttribute('data-remarks') || ''; });</script>";
    }
    echo '</div>';
}

/* ---------- AP TAT Report ---------- */

/** The date a job falls due: WK_AP_TAT_LIMIT working days after it was received, Sundays excluded. */
function wk_ap_due($received) {
    if ($received === '') return '';
    $d = new DateTime($received);
    for ($left = WK_AP_TAT_LIMIT; $left > 0;) {
        $d->modify('+1 day');
        if ($d->format('w') !== '0') $left--;
    }
    return $d->format('Y-m-d');
}

function wk_ap_tat_report() {
    global $mysqli;
    if (!wk_ap_require(true)) return;

    $from = wk_ap_date_param('from');
    $to = wk_ap_date_param('to');
    $search = trim((string)($_GET['search'] ?? ''));
    $status = trim((string)($_GET['status'] ?? ''));
    $stream = wk_ap_stream();

    $head = ['S.no', 'Journal', 'Pubcode', 'Article ID', 'Status', 'Received', 'Due', 'Delivered', 'TAT', 'Comment'];
    $rows = [];
    foreach (wk_ap_jobs($mysqli) as $job) {
        if ($job['stream'] !== $stream) continue;
        $state = wk_ap_done($job) ? 'Uploaded' : ($job['bucket'] === 'query' ? 'In Query' : 'Pending');
        $text = implode(' ', [$job['journal_issue'], $job['pubcode'], $job['article_id']]);
        if (($search !== '' && stripos($text, $search) === false) || ($status !== '' && $status !== $state)) continue;
        if (($from !== '' && $job['received_date'] < $from) || ($to !== '' && $job['received_date'] > $to)) continue;
        $delivered = $state === 'Uploaded' ? $job['upload_date'] : '';
        $rows[] = [
            count($rows) + 1, $job['journal_issue'], $job['pubcode'], $job['article_id'], $state,
            wk_ap_dmy($job['received_date']), wk_ap_dmy(wk_ap_due($job['received_date'])), wk_ap_dmy($delivered),
            $delivered === '' ? '' : wk_ap_workdays($job['received_date'], $delivered), (string)$job['remarks'],
        ];
    }
    if (isset($_GET['export'])) wk_ap_export('tat_report', $head, $rows);

    wk_ap_header('AP TAT Report', 'fa-clock', wk_ap_export_button(['tab' => $stream, 'from' => $from, 'to' => $to, 'search' => $search, 'status' => $status]), [$stream, ['from' => $from, 'to' => $to, 'search' => $search, 'status' => $status]]);
    $options = '';
    foreach (['' => 'All', 'Uploaded' => 'Uploaded', 'In Query' => 'In Query', 'Pending' => 'Pending'] as $v => $label) {
        $options .= '<option value="' . $v . '"' . ($status === $v ? ' selected' : '') . '>' . $label . '</option>';
    }
    wk_ap_range_form($from, $to,
        '<div class="col-md-3"><label class="form-label small fw-semibold mb-1">Search</label><input type="text" name="search" class="form-control form-control-sm" value="' . wk_ap_h($search) . '" placeholder="Journal, Pubcode, Article ID..."></div>'
        . '<div class="col-md-2"><label class="form-label small fw-semibold mb-1">Status</label><select name="status" class="form-select form-select-sm">' . $options . '</select></div>', $stream);
    wk_ap_table('', $head, $rows);
    echo '</div>';
}
