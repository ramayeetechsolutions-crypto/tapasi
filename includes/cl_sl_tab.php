<?php
// Shared CL/SL tab partial for Executive/production.php, SubTL/production.php, Team_Lead/production.php
if (!isset($mysqli) || !($mysqli instanceof mysqli)) {
    return;
}

$mysqli->query("CREATE TABLE IF NOT EXISTS `production_cl_sl_given` (
    `employee_username` VARCHAR(50) NOT NULL,
    `fy_start_year` INT NOT NULL,
    `cl_given` DECIMAL(6,2) NOT NULL DEFAULT 0,
    `sl_given` DECIMAL(6,2) NOT NULL DEFAULT 0,
    `el_given` DECIMAL(6,2) NOT NULL DEFAULT 0,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`employee_username`, `fy_start_year`)
)");

if (defined('CL_SL_AJAX_ONLY')) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_cl_sl_given') {
        header('Content-Type: application/json');
        $uname = trim((string)($_POST['username'] ?? ''));
        $fy_year = (int)($_POST['fy_start_year'] ?? 0);
        $field = trim((string)($_POST['field'] ?? ''));
        $val = (float)($_POST['value'] ?? 0);
        if ($val < 0) $val = 0;

        $allowed_fields = ['cl_given', 'sl_given', 'el_given'];
        if ($uname === '' || $fy_year < 2000 || $fy_year > 2100 || !in_array($field, $allowed_fields, true)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Invalid input']);
            exit;
        }

        $sql = "INSERT INTO `production_cl_sl_given` (`employee_username`, `fy_start_year`, `$field`)
                VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE `$field` = VALUES(`$field`)";
        $stmt = $mysqli->prepare($sql);
        if (!$stmt) {
            echo json_encode(['success' => false, 'message' => 'DB error']);
            exit;
        }
        $stmt->bind_param("sid", $uname, $fy_year, $val);
        $ok = $stmt->execute();
        $stmt->close();
        echo json_encode(['success' => (bool)$ok, 'value' => $val]);
        exit;
    }
    return;
}

if (!isset($members) || !is_array($members)) {
    return;
}

// Determine Financial Year (Apr to Mar) from active date range
$ref_ts = strtotime($range_start ?? date('Y-m-01'));
$ref_year = (int)date('Y', $ref_ts);
$ref_month = (int)date('n', $ref_ts);
$fy_start_year = ($ref_month >= 4) ? $ref_year : ($ref_year - 1);
$fy_start = sprintf('%04d-04-01', $fy_start_year);
$fy_end   = sprintf('%04d-03-31', $fy_start_year + 1);

$fy_months = [
    4 => 'Apr', 5 => 'May', 6 => 'Jun', 7 => 'Jul', 8 => 'Aug', 9 => 'Sep',
    10 => 'Oct', 11 => 'Nov', 12 => 'Dec', 1 => 'Jan', 2 => 'Feb', 3 => 'Mar'
];

// Load Given CL/SL/EL for this FY
$clsl_given = [];
$g_stmt = $mysqli->prepare("SELECT employee_username, cl_given, sl_given, el_given FROM production_cl_sl_given WHERE fy_start_year = ?");
if ($g_stmt) {
    $g_stmt->bind_param("i", $fy_start_year);
    $g_stmt->execute();
    $g_res = $g_stmt->get_result();
    while ($gr = $g_res->fetch_assoc()) {
        $clsl_given[trim((string)$gr['employee_username'])] = [
            'cl' => (float)$gr['cl_given'],
            'sl' => (float)$gr['sl_given'],
            'el' => (float)$gr['el_given'],
        ];
    }
    $g_stmt->close();
}

// Collect all FY leaves per member (leave_applications merged with production_daily_leaves)
$fy_leaves_by_user = [];
$la_stmt = $mysqli->prepare("SELECT employee_username, request_type, from_date, to_date
    FROM leave_applications
    WHERE status = 'Approved' AND from_date <= ? AND to_date >= ?");
if ($la_stmt) {
    $la_stmt->bind_param("ss", $fy_end, $fy_start);
    $la_stmt->execute();
    $la_res = $la_stmt->get_result();
    while ($lrow = $la_res->fetch_assoc()) {
        $u = trim((string)$lrow['employee_username']);
        if (!isset($members[$u])) continue;
        $rtype = strtoupper(trim((string)($lrow['request_type'] ?? 'L')));
        if (strpos($rtype, 'MATERNITY') !== false || $rtype === 'MBL') $code = 'MBL';
        elseif (strpos($rtype, 'CASUAL') !== false || $rtype === 'CL') $code = 'CL';
        elseif (strpos($rtype, 'SICK') !== false || $rtype === 'SL') $code = 'SL';
        elseif (strpos($rtype, 'EARNED') !== false || $rtype === 'EL') $code = 'EL';
        else $code = substr($rtype, 0, 4) ?: 'L';

        $ld = new DateTime(max($fy_start, $lrow['from_date']));
        $le = new DateTime(min($fy_end, $lrow['to_date']));
        while ($ld <= $le) {
            if ((int)$ld->format('N') !== 7) {
                $fy_leaves_by_user[$u][$ld->format('Y-m-d')] = $code;
            }
            $ld->modify('+1 day');
        }
    }
    $la_stmt->close();
}

$dl_fy_stmt = $mysqli->prepare("SELECT employee_username, leave_date, leave_code FROM production_daily_leaves WHERE leave_date BETWEEN ? AND ?");
if ($dl_fy_stmt) {
    $dl_fy_stmt->bind_param("ss", $fy_start, $fy_end);
    $dl_fy_stmt->execute();
    $dl_fy_res = $dl_fy_stmt->get_result();
    while ($dlr = $dl_fy_res->fetch_assoc()) {
        $u = trim((string)$dlr['employee_username']);
        if (!isset($members[$u])) continue;
        $fy_leaves_by_user[$u][$dlr['leave_date']] = $dlr['leave_code'];
    }
    $dl_fy_stmt->close();
}

// Compute Taken totals & monthly breakdown per employee
$clsl_stats = [];
foreach ($members as $u => $m) {
    $stat = [
        'cl_taken' => 0.0, 'sl_taken' => 0.0, 'el_taken' => 0.0, 'lop_taken' => 0.0,
        'cl_m' => array_fill_keys(array_keys($fy_months), 0.0),
        'sl_m' => array_fill_keys(array_keys($fy_months), 0.0),
        'el_m' => array_fill_keys(array_keys($fy_months), 0.0),
        'lop_m' => array_fill_keys(array_keys($fy_months), 0.0),
    ];
    foreach (($fy_leaves_by_user[$u] ?? []) as $dstr => $code) {
        $uc = strtoupper(trim((string)$code));
        $w = (strpos($uc, '1/2-') === 0) ? 0.5 : 1.0;
        $mo = (int)date('n', strtotime($dstr));
        if ($uc === 'CL' || $uc === '1/2-CL') {
            $stat['cl_taken'] += $w;
            if (isset($stat['cl_m'][$mo])) $stat['cl_m'][$mo] += $w;
        } elseif ($uc === 'SL' || $uc === '1/2-SL') {
            $stat['sl_taken'] += $w;
            if (isset($stat['sl_m'][$mo])) $stat['sl_m'][$mo] += $w;
        } elseif ($uc === 'EL' || $uc === '1/2-EL') {
            $stat['el_taken'] += $w;
            if (isset($stat['el_m'][$mo])) $stat['el_m'][$mo] += $w;
        } elseif ($uc === 'L' || $uc === '1/2-L') {
            $stat['lop_taken'] += $w;
            if (isset($stat['lop_m'][$mo])) $stat['lop_m'][$mo] += $w;
        }
    }
    $clsl_stats[$u] = $stat;
}

if (!function_exists('clsl_fmt')) {
    function clsl_fmt($v) {
        $f = round((float)$v, 2);
        return (abs($f - round($f)) < 0.001) ? (string)(int)round($f) : rtrim(rtrim(number_format($f, 2, '.', ''), '0'), '.');
    }
}
?>
<style>
    #clslTable { border-collapse: separate !important; border-spacing: 0 !important; }
    #clslTable th, #clslTable td {
        font-size: 9.5px; padding: 2px 3px; vertical-align: middle; white-space: nowrap;
        border-right: 1px solid #cbd5e1; border-bottom: 1px solid #cbd5e1; text-align: center;
    }
    #clslTable thead tr:nth-child(2) th:nth-child(n+5),
    #clslTable tbody td:nth-child(n+5) {
        min-width: 22px;
        padding: 2px 2px;
    }
    #clslTable .badge { font-size: 9px; padding: 2px 4px; }
    #clslTable thead { position: static !important; z-index: auto !important; }
    #clslTable thead tr:first-child th {
        position: sticky !important; top: 0 !important; z-index: 12 !important;
        border-top: 1px solid #475569;
        border-right: 1px solid #475569 !important;
        border-bottom: 1px solid #475569 !important;
        font-weight: 700;
    }
    #clslTable .clsl-hdr-base,
    #clslTable .clsl-hdr-cl,
    #clslTable .clsl-hdr-sl,
    #clslTable .clsl-hdr-el,
    #clslTable .clsl-hdr-taken,
    #clslTable .clsl-hdr-lop { background-color: #6c757d !important; color: #ffffff !important; }
    #clslTable .clsl-subhdr {
        position: sticky !important; top: 24px; z-index: 12 !important;
        background-color: #6c757d !important;
        color: #ffffff !important;
        font-weight: 700 !important;
        border-right: 1px solid #8a939e;
        border-bottom: 1px solid #475569 !important;
    }
    /* Crisp 1px section separator borders */
    #clslTable thead tr:nth-child(2) th:nth-child(4),
    #clslTable thead tr:nth-child(2) th:nth-child(7),
    #clslTable thead tr:nth-child(2) th:nth-child(10),
    #clslTable thead tr:nth-child(2) th:nth-child(13),
    #clslTable thead tr:nth-child(2) th:nth-child(17),
    #clslTable thead tr:nth-child(2) th:nth-child(29),
    #clslTable thead tr:nth-child(2) th:nth-child(41),
    #clslTable thead tr:nth-child(2) th:nth-child(53),
    #clslTable tbody td:nth-child(4),
    #clslTable tbody td:nth-child(7),
    #clslTable tbody td:nth-child(10),
    #clslTable tbody td:nth-child(13),
    #clslTable tbody td:nth-child(17),
    #clslTable tbody td:nth-child(29),
    #clslTable tbody td:nth-child(41),
    #clslTable tbody td:nth-child(53) {
        border-right: 1px solid #475569 !important;
    }
    #clslTable .clsl-given-inp {
        width: 28px; padding: 0px 2px; font-size: 9.5px; text-align: center;
        border: 1px solid #94a3b8; border-radius: 3px; background: #fff;
    }
    #clslTable .clsl-given-inp:focus { outline: none; border-color: #2563eb; box-shadow: 0 0 0 2px rgba(37,99,235,0.2); }
    #clslTable td.clsl-name { text-align: left; font-weight: 600; max-width: 105px; overflow: hidden; text-overflow: ellipsis; }
    #clslTable .clsl-sticky { position: sticky !important; z-index: 4 !important; }
    #clslTable thead tr th.clsl-sticky { z-index: 30 !important; }
    #clslTable thead tr:first-child th.clsl-sticky:not(:nth-child(4)) { border-right-color: #6c757d !important; }
    #clslTable .clsl-bal-neg { color: #dc2626; font-weight: 700; }
    #clslTable .clsl-bal-pos { color: #15803d; font-weight: 700; }
</style>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white py-2 px-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span class="fw-bold text-dark">
            <i class="fas fa-calendar-check me-1 text-primary"></i>
            CL / SL / EL &amp; LOP Summary (FY <?= $fy_start_year ?>–<?= $fy_start_year + 1 ?>: Apr <?= $fy_start_year ?> – Mar <?= $fy_start_year + 1 ?>)
        </span>
        <span class="text-muted small">Taken values sync automatically from Production daily leaves &amp; approved leave applications.</span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive" style="max-height: 620px; overflow: auto;">
            <table id="clslTable" class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th class="clsl-hdr-base clsl-sticky" data-clsl-col="0"></th>
                        <th class="clsl-hdr-base clsl-sticky" data-clsl-col="1"></th>
                        <th class="clsl-hdr-base clsl-sticky" data-clsl-col="2"></th>
                        <th class="clsl-hdr-base clsl-sticky" data-clsl-col="3"></th>
                        <th colspan="3" class="clsl-hdr-cl">CL</th>
                        <th colspan="3" class="clsl-hdr-sl">SL</th>
                        <th colspan="3" class="clsl-hdr-el">EL</th>
                        <th colspan="4" class="clsl-hdr-taken">TAKEN</th>
                        <th colspan="12" class="clsl-hdr-cl">Casual Leave</th>
                        <th colspan="12" class="clsl-hdr-sl">Sick Leave</th>
                        <th colspan="12" class="clsl-hdr-el">Earned Leave</th>
                        <th colspan="12" class="clsl-hdr-lop">LOP</th>
                    </tr>
                    <tr>
                        <th class="clsl-subhdr clsl-sticky" data-clsl-col="0">ID No.</th>
                        <th class="clsl-subhdr clsl-sticky" data-clsl-col="1">Name</th>
                        <th class="clsl-subhdr clsl-sticky" data-clsl-col="2">Team</th>
                        <th class="clsl-subhdr clsl-sticky" data-clsl-col="3">DOJ</th>

                        <th class="clsl-subhdr">Given</th>
                        <th class="clsl-subhdr">Taken</th>
                        <th class="clsl-subhdr">Balance</th>

                        <th class="clsl-subhdr">Given</th>
                        <th class="clsl-subhdr">Taken</th>
                        <th class="clsl-subhdr">Balance</th>

                        <th class="clsl-subhdr">Given</th>
                        <th class="clsl-subhdr">Taken</th>
                        <th class="clsl-subhdr">Balance</th>

                        <th class="clsl-subhdr">CL</th>
                        <th class="clsl-subhdr">SL</th>
                        <th class="clsl-subhdr">EL</th>
                        <th class="clsl-subhdr">LOP</th>

                        <?php for ($rep = 0; $rep < 4; $rep++): ?>
                            <?php foreach ($fy_months as $m_lbl): ?>
                                <th class="clsl-subhdr"><?= $m_lbl ?></th>
                            <?php endforeach; ?>
                        <?php endfor; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($members)): ?>
                        <tr><td colspan="65" class="text-center py-4 text-muted">No employees found.</td></tr>
                    <?php else: ?>
                        <?php foreach ($members as $u => $m):
                            $gv = $clsl_given[$u] ?? ['cl' => 0.0, 'sl' => 0.0, 'el' => 0.0];
                            $st = $clsl_stats[$u];
                            $cl_bal = $gv['cl'] - $st['cl_taken'];
                            $sl_bal = $gv['sl'] - $st['sl_taken'];
                            $el_bal = $gv['el'] - $st['el_taken'];
                            $team_row_bg = '#f1f5f9';
                            if ($m['team'] === 'CE') { $team_row_bg = '#dcfce7'; }
                            elseif ($m['team'] === 'LE') { $team_row_bg = '#fef9c3'; }
                            elseif ($m['team'] === 'TS') { $team_row_bg = '#cffafe'; }
                            elseif ($m['team'] === 'QC') { $team_row_bg = '#dbeafe'; }
                            elseif ($m['team'] === 'AP') { $team_row_bg = '#f3e8ff'; }
                            $team_cell_style = "background-color: {$team_row_bg} !important; --bs-table-bg: {$team_row_bg} !important;";
                        ?>
                        <tr data-clsl-user="<?= h($u) ?>">
                            <td class="fw-bold clsl-sticky" data-clsl-col="0" style="<?= $team_cell_style ?>"><?= h($u) ?></td>
                            <td class="clsl-name clsl-sticky" data-clsl-col="1" style="<?= $team_cell_style ?>"><?= h($m['name']) ?></td>
                            <td class="clsl-sticky" data-clsl-col="2" style="<?= $team_cell_style ?>"><span class="badge bg-light text-dark border"><?= h($m['team']) ?></span></td>
                            <td class="clsl-sticky" data-clsl-col="3" style="<?= $team_cell_style ?>"><?= h($m['doj'] ?? '-') ?></td>

                            <!-- CL: Given, Taken, Balance -->
                            <?php $cl_bal_dash = ($gv['cl'] <= 0 && $st['cl_taken'] > 0); ?>
                            <td>
                                <input type="number" step="0.5" min="0" class="clsl-given-inp clsl-given-cl"
                                       value="<?= clsl_fmt($gv['cl']) ?>"
                                       data-taken="<?= $st['cl_taken'] ?>"
                                       onchange="saveClSlGiven(<?= h(json_encode($u)) ?>, <?= $fy_start_year ?>, 'cl_given', this, 'cl-bal-<?= h($u) ?>')">
                            </td>
                            <td class="fw-semibold clsl-taken-cl"><?= clsl_fmt($st['cl_taken']) ?></td>
                            <td id="cl-bal-<?= h($u) ?>" class="clsl-bal-cl <?= $cl_bal_dash ? 'text-muted' : ($cl_bal < 0 ? 'clsl-bal-neg' : ($cl_bal > 0 ? 'clsl-bal-pos' : '')) ?>"><?= $cl_bal_dash ? '-' : clsl_fmt($cl_bal) ?></td>

                            <!-- SL: Given, Taken, Balance -->
                            <?php $sl_bal_dash = ($gv['sl'] <= 0 && $st['sl_taken'] > 0); ?>
                            <td>
                                <input type="number" step="0.5" min="0" class="clsl-given-inp clsl-given-sl"
                                       value="<?= clsl_fmt($gv['sl']) ?>"
                                       data-taken="<?= $st['sl_taken'] ?>"
                                       onchange="saveClSlGiven(<?= h(json_encode($u)) ?>, <?= $fy_start_year ?>, 'sl_given', this, 'sl-bal-<?= h($u) ?>')">
                            </td>
                            <td class="fw-semibold clsl-taken-sl"><?= clsl_fmt($st['sl_taken']) ?></td>
                            <td id="sl-bal-<?= h($u) ?>" class="clsl-bal-sl <?= $sl_bal_dash ? 'text-muted' : ($sl_bal < 0 ? 'clsl-bal-neg' : ($sl_bal > 0 ? 'clsl-bal-pos' : '')) ?>"><?= $sl_bal_dash ? '-' : clsl_fmt($sl_bal) ?></td>

                            <!-- EL: Given, Taken, Balance -->
                            <?php $el_bal_dash = ($gv['el'] <= 0 && $st['el_taken'] > 0); ?>
                            <td>
                                <input type="number" step="0.5" min="0" class="clsl-given-inp clsl-given-el"
                                       value="<?= clsl_fmt($gv['el']) ?>"
                                       data-taken="<?= $st['el_taken'] ?>"
                                       onchange="saveClSlGiven(<?= h(json_encode($u)) ?>, <?= $fy_start_year ?>, 'el_given', this, 'el-bal-<?= h($u) ?>')">
                            </td>
                            <td class="fw-semibold clsl-taken-el"><?= clsl_fmt($st['el_taken']) ?></td>
                            <td id="el-bal-<?= h($u) ?>" class="clsl-bal-el <?= $el_bal_dash ? 'text-muted' : ($el_bal < 0 ? 'clsl-bal-neg' : ($el_bal > 0 ? 'clsl-bal-pos' : '')) ?>"><?= $el_bal_dash ? '-' : clsl_fmt($el_bal) ?></td>

                            <!-- TAKEN Summary: CL, SL, EL, LOP -->
                            <td class="fw-bold clsl-sum-cl"><?= clsl_fmt($st['cl_taken']) ?></td>
                            <td class="fw-bold clsl-sum-sl"><?= clsl_fmt($st['sl_taken']) ?></td>
                            <td class="fw-bold clsl-sum-el"><?= clsl_fmt($st['el_taken']) ?></td>
                            <td class="fw-bold text-danger clsl-sum-lop"><?= clsl_fmt($st['lop_taken']) ?></td>

                            <!-- Casual Leave Apr..Mar -->
                            <?php foreach ($fy_months as $mo_num => $m_lbl): ?>
                                <td class="clsl-m-cl-<?= $mo_num ?>"><?= $st['cl_m'][$mo_num] > 0 ? clsl_fmt($st['cl_m'][$mo_num]) : '0' ?></td>
                            <?php endforeach; ?>

                            <!-- Sick Leave Apr..Mar -->
                            <?php foreach ($fy_months as $mo_num => $m_lbl): ?>
                                <td class="clsl-m-sl-<?= $mo_num ?>"><?= $st['sl_m'][$mo_num] > 0 ? clsl_fmt($st['sl_m'][$mo_num]) : '0' ?></td>
                            <?php endforeach; ?>

                            <!-- Earned Leave Apr..Mar -->
                            <?php foreach ($fy_months as $mo_num => $m_lbl): ?>
                                <td class="clsl-m-el-<?= $mo_num ?>"><?= $st['el_m'][$mo_num] > 0 ? clsl_fmt($st['el_m'][$mo_num]) : '0' ?></td>
                            <?php endforeach; ?>

                            <!-- LOP Apr..Mar -->
                            <?php foreach ($fy_months as $mo_num => $m_lbl): ?>
                                <td class="clsl-m-lop-<?= $mo_num ?> <?= $st['lop_m'][$mo_num] > 0 ? 'text-danger fw-semibold' : '' ?>"><?= $st['lop_m'][$mo_num] > 0 ? clsl_fmt($st['lop_m'][$mo_num]) : '0' ?></td>
                            <?php endforeach; ?>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
const clslFyStart = <?= json_encode($fy_start) ?>;
const clslFyEnd = <?= json_encode($fy_end) ?>;
const clslLeavesByUser = <?= json_encode($fy_leaves_by_user, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

function clslFmt(v) {
    const f = Math.round((parseFloat(v) || 0) * 100) / 100;
    return Number.isInteger(f) ? String(f) : String(f);
}

function syncClSlFromProduction() {
    const prodTable = document.getElementById('productionTable');
    if (!prodTable) return;
    const touchedUsers = new Set();
    prodTable.querySelectorAll('.prod-day-cell[data-user][data-date]').forEach(dc => {
        const u = (dc.getAttribute('data-user') || '').trim();
        const dt = (dc.getAttribute('data-date') || '').trim();
        if (!u || !dt || dt < clslFyStart || dt > clslFyEnd) return;
        const lv = (dc.getAttribute('data-leave') || '').trim();
        if (!clslLeavesByUser[u]) clslLeavesByUser[u] = {};
        if (lv === '') {
            delete clslLeavesByUser[u][dt];
        } else {
            clslLeavesByUser[u][dt] = lv;
        }
        touchedUsers.add(u);
    });

    touchedUsers.forEach(u => {
        const row = document.querySelector('#clslTable tr[data-clsl-user="' + CSS.escape(u) + '"]');
        if (!row) return;
        const stat = {
            cl_taken: 0, sl_taken: 0, el_taken: 0, lop_taken: 0,
            cl_m: {}, sl_m: {}, el_m: {}, lop_m: {}
        };
        const map = clslLeavesByUser[u] || {};
        Object.keys(map).forEach(dt => {
            if (dt < clslFyStart || dt > clslFyEnd) return;
            const uc = String(map[dt] || '').trim().toUpperCase();
            if (!uc) return;
            const w = uc.startsWith('1/2-') ? 0.5 : 1;
            const mo = parseInt(dt.split('-')[1], 10);
            if (uc === 'CL' || uc === '1/2-CL') {
                stat.cl_taken += w;
                stat.cl_m[mo] = (stat.cl_m[mo] || 0) + w;
            } else if (uc === 'SL' || uc === '1/2-SL') {
                stat.sl_taken += w;
                stat.sl_m[mo] = (stat.sl_m[mo] || 0) + w;
            } else if (uc === 'EL' || uc === '1/2-EL') {
                stat.el_taken += w;
                stat.el_m[mo] = (stat.el_m[mo] || 0) + w;
            } else if (uc === 'L' || uc === '1/2-L') {
                stat.lop_taken += w;
                stat.lop_m[mo] = (stat.lop_m[mo] || 0) + w;
            }
        });

        ['cl', 'sl', 'el'].forEach(k => {
            const taken = stat[k + '_taken'];
            const takenEl = row.querySelector('.clsl-taken-' + k);
            if (takenEl) takenEl.textContent = clslFmt(taken);
            const sumEl = row.querySelector('.clsl-sum-' + k);
            if (sumEl) sumEl.textContent = clslFmt(taken);

            const inp = row.querySelector('.clsl-given-' + k);
            const balEl = row.querySelector('.clsl-bal-' + k);
            if (inp) {
                inp.setAttribute('data-taken', String(taken));
                const given = parseFloat(inp.value || '0') || 0;
                const bal = Math.round((given - taken) * 100) / 100;
                if (balEl) {
                    balEl.classList.remove('clsl-bal-neg', 'clsl-bal-pos', 'text-muted');
                    if (given <= 0 && taken > 0) {
                        balEl.textContent = '-';
                        balEl.classList.add('text-muted');
                    } else {
                        balEl.textContent = clslFmt(bal);
                        if (bal < 0) balEl.classList.add('clsl-bal-neg');
                        else if (bal > 0) balEl.classList.add('clsl-bal-pos');
                    }
                }
            }
        });

        const sumLop = row.querySelector('.clsl-sum-lop');
        if (sumLop) sumLop.textContent = clslFmt(stat.lop_taken);

        [4, 5, 6, 7, 8, 9, 10, 11, 12, 1, 2, 3].forEach(mo => {
            const cEl = row.querySelector('.clsl-m-cl-' + mo);
            if (cEl) cEl.textContent = clslFmt(stat.cl_m[mo] || 0);
            const sEl = row.querySelector('.clsl-m-sl-' + mo);
            if (sEl) sEl.textContent = clslFmt(stat.sl_m[mo] || 0);
            const eEl = row.querySelector('.clsl-m-el-' + mo);
            if (eEl) eEl.textContent = clslFmt(stat.el_m[mo] || 0);
            const lEl = row.querySelector('.clsl-m-lop-' + mo);
            if (lEl) {
                const lv = stat.lop_m[mo] || 0;
                lEl.textContent = clslFmt(lv);
                lEl.classList.toggle('text-danger', lv > 0);
                lEl.classList.toggle('fw-semibold', lv > 0);
            }
        });
    });
}

document.addEventListener('DOMContentLoaded', function() {
    function applyClSlStickyOffsets() {
        const tbl = document.getElementById('clslTable');
        if (!tbl || !tbl.offsetParent) return;
        const row1 = tbl.querySelector('thead tr:first-child');
        const row1H = row1 ? row1.getBoundingClientRect().height : 24;
        tbl.querySelectorAll('thead tr:nth-child(2) th').forEach(th => {
            th.style.top = row1H + 'px';
        });
        const subHdrs = tbl.querySelectorAll('thead tr:nth-child(2) th[data-clsl-col]');
        if (subHdrs.length < 4) return;
        const lefts = [];
        let acc = 0;
        for (let i = 0; i < 4; i++) {
            lefts[i] = acc;
            acc += subHdrs[i].getBoundingClientRect().width;
        }
        for (let i = 0; i < 4; i++) {
            tbl.querySelectorAll('[data-clsl-col="' + i + '"]').forEach(el => {
                el.style.left = lefts[i] + 'px';
            });
        }
    }

    const clslBtn = document.getElementById('tab-clsl-btn');
    if (clslBtn) {
        clslBtn.addEventListener('shown.bs.tab', function() {
            syncClSlFromProduction();
            setTimeout(applyClSlStickyOffsets, 30);
        });
        clslBtn.addEventListener('click', function() {
            syncClSlFromProduction();
            setTimeout(applyClSlStickyOffsets, 60);
        });
    }
    window.addEventListener('resize', applyClSlStickyOffsets);
    setTimeout(applyClSlStickyOffsets, 100);
    const prodTable = document.getElementById('productionTable');
    if (prodTable && typeof MutationObserver !== 'undefined') {
        let t = null;
        const obs = new MutationObserver(function() {
            clearTimeout(t);
            t = setTimeout(syncClSlFromProduction, 60);
        });
        obs.observe(prodTable, { attributes: true, subtree: true, attributeFilter: ['data-leave'] });
    }
});

function saveClSlGiven(username, fyStartYear, field, inputEl, balCellId) {
    const val = parseFloat(inputEl.value || '0') || 0;
    const taken = parseFloat(inputEl.getAttribute('data-taken') || '0') || 0;
    const bal = Math.round((val - taken) * 100) / 100;
    const balEl = document.getElementById(balCellId);
    if (balEl) {
        balEl.classList.remove('clsl-bal-neg', 'clsl-bal-pos', 'text-muted');
        if (val <= 0 && taken > 0) {
            balEl.textContent = '-';
            balEl.classList.add('text-muted');
        } else {
            balEl.textContent = Number.isInteger(bal) ? String(bal) : String(bal);
            if (bal < 0) balEl.classList.add('clsl-bal-neg');
            else if (bal > 0) balEl.classList.add('clsl-bal-pos');
        }
    }

    const fd = new FormData();
    fd.append('action', 'save_cl_sl_given');
    fd.append('username', username);
    fd.append('fy_start_year', fyStartYear);
    fd.append('field', field);
    fd.append('value', val);

    inputEl.style.borderColor = '#f59e0b';
    fetch('production.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            if (res && res.success) {
                inputEl.style.borderColor = '#16a34a';
                setTimeout(() => { inputEl.style.borderColor = '#94a3b8'; }, 1000);
            } else {
                inputEl.style.borderColor = '#dc2626';
            }
        })
        .catch(() => {
            inputEl.style.borderColor = '#dc2626';
        });
}
</script>
