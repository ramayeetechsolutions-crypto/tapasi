<?php
// Shared UQ WK-CE Assign view (Team_Lead, SubTL, Executive)
if (!isset($mysqli) || !($mysqli instanceof mysqli)) {
    return;
}
require_once __DIR__ . '/../../uq_assign_cell_helper.php';
renderUqAssignAssets();

$uq_current_username = trim((string)($_SESSION['username'] ?? ''));
$uq_is_tl_or_subtl = !empty($wk_ce_uq_is_tl_or_subtl);

// Handle AJAX stage update (two-way sync with wk_ce_jobs.stage_data)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_uq_wk_ce_stage') {
    header('Content-Type: application/json');
    $jid = (int)($_POST['job_id'] ?? 0);
    $stage_key = trim((string)($_POST['stage_key'] ?? ''));
    $user = trim((string)($_POST['user'] ?? ''));
    $name = trim((string)($_POST['name'] ?? ''));
    $status = trim((string)($_POST['status'] ?? 'Need to Assign'));
    $start_ts = trim((string)($_POST['start_ts'] ?? ''));
    $end_ts = trim((string)($_POST['end_ts'] ?? ''));
    $paused_sec = (int)($_POST['paused_sec'] ?? 0);
    $pause_start_ts = trim((string)($_POST['pause_start_ts'] ?? ''));
    $is_paused = !empty($_POST['is_paused']);

    $allowed_stages = ['ref_cnt', 'tbl_cnt', 'fm_cnt', 'content_wc', 'ce_wc', 'fqa_cnt', 'le_wc', 'le_fqa_wc'];
    if ($jid <= 0 || !in_array($stage_key, $allowed_stages, true)) {
        echo json_encode(['success' => false, 'message' => 'Invalid request']);
        exit;
    }

    $st = $mysqli->prepare("SELECT stage_data FROM wk_ce_jobs WHERE id = ? LIMIT 1");
    if (!$st) {
        echo json_encode(['success' => false, 'message' => 'DB error']);
        exit;
    }
    $st->bind_param("i", $jid);
    $st->execute();
    $res = $st->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $st->close();
    if (!$row) {
        echo json_encode(['success' => false, 'message' => 'Job not found']);
        exit;
    }

    $stage_map = json_decode((string)($row['stage_data'] ?? ''), true);
    if (!is_array($stage_map)) $stage_map = [];

    // Permission check for Executive
    $existing_user = trim((string)($stage_map[$stage_key]['user'] ?? ''));
    if (!$uq_is_tl_or_subtl) {
        if ($user === '' && $existing_user !== '') {
            echo json_encode(['success' => false, 'message' => 'Only SubTL and Team Lead can unassign.']);
            exit;
        }
        if ($existing_user !== '' && strcasecmp($existing_user, $uq_current_username) !== 0) {
            echo json_encode(['success' => false, 'message' => 'Only the assigned member or TL/SubTL can update this stage.']);
            exit;
        }
        if ($user !== '' && strcasecmp($user, $uq_current_username) !== 0) {
            echo json_encode(['success' => false, 'message' => 'Executives can only self-assign.']);
            exit;
        }
    }

    $stage_map[$stage_key] = [
        'user'           => $user,
        'name'           => $name !== '' ? $name : $user,
        'status'         => $status,
        'start_ts'       => $start_ts,
        'end_ts'         => $end_ts,
        'paused_sec'     => $paused_sec,
        'pause_start_ts' => $pause_start_ts,
        'is_paused'      => $is_paused,
        'is_uq'          => true,
    ];

    $new_json = json_encode($stage_map);
    $upd = $mysqli->prepare("UPDATE wk_ce_jobs SET stage_data = ? WHERE id = ?");
    if (!$upd) {
        echo json_encode(['success' => false, 'message' => 'DB error']);
        exit;
    }
    $upd->bind_param("si", $new_json, $jid);
    $ok = $upd->execute();
    $upd->close();
    echo json_encode(['success' => (bool)$ok]);
    exit;
}

if (defined('WK_CE_UQ_AJAX_ONLY')) {
    return;
}

$uq_tms = [];
$uqRes = @$mysqli->query("SELECT employee_username, employee_name FROM employee_master WHERE status = 'Active' AND (team_id IS NULL OR team_id != 6) AND UPPER(TRIM(employee_username)) != 'TPS001' ORDER BY employee_name ASC");
if ($uqRes) {
    while ($ur = $uqRes->fetch_assoc()) {
        $uq_tms[] = [
            'employee_username' => trim((string)$ur['employee_username']),
            'employee_name'     => trim((string)$ur['employee_name']),
        ];
    }
    $uqRes->free();
}

$stage_cols = [
    ['label' => 'REF',     'count_key' => 'ref_cnt'],
    ['label' => 'Table',   'count_key' => 'tbl_cnt'],
    ['label' => 'FM',      'count_key' => 'fm_cnt'],
    ['label' => 'Content', 'count_key' => 'content_wc'],
    ['label' => 'CE',      'count_key' => 'ce_wc'],
    ['label' => 'FQA',     'count_key' => 'fqa_cnt'],
    ['label' => 'LE',      'count_key' => 'le_wc'],
    ['label' => 'LE FQA',  'count_key' => 'le_fqa_wc'],
];

$search_q = trim((string)($_GET['q'] ?? ''));
$filter_status = trim((string)($_GET['status'] ?? ''));

$uq_rows = [];
$qRes = @$mysqli->query("SELECT * FROM `wk_ce_jobs` WHERE `stage_data` LIKE '%\"is_uq\":true%' ORDER BY `id` DESC");
if ($qRes) {
    while ($r = $qRes->fetch_assoc()) {
        $sm = json_decode((string)($r['stage_data'] ?? ''), true);
        if (!is_array($sm)) continue;
        $has_uq = false;
        $has_matching_status = ($filter_status === '');
        foreach ($sm as $sk => $sv) {
            if (!empty($sv['is_uq'])) {
                $has_uq = true;
                $st_val = trim((string)($sv['status'] ?? 'Need to Assign'));
                if ($filter_status !== '' && strcasecmp($st_val, $filter_status) === 0) {
                    $has_matching_status = true;
                }
            }
        }
        if (!$has_uq || !$has_matching_status) continue;
        if ($search_q !== '') {
            $hay = strtolower(($r['journal'] ?? '') . ' ' . ($r['article_id'] ?? '') . ' ' . ($r['wk_pe'] ?? ''));
            if (strpos($hay, strtolower($search_q)) === false) continue;
        }
        $r['_stage_map'] = $sm;
        $uq_rows[] = $r;
    }
    $qRes->free();
}

if (!function_exists('wk_uq_h')) {
    function wk_uq_h($s) {
        return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    }
}
?>
<div class="container-fluid py-3">
    <div style="background:#6c757d; color:#fff; padding:12px 20px; border-radius:10px; margin-bottom:14px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px;">
        <h5 class="mb-0 text-white fw-semibold"><i class="fas fa-tasks me-2"></i>WK CE Assign (UQ)</h5>
        <span class="badge bg-light text-dark">Jobs: <?= count($uq_rows) ?></span>
    </div>

    <div class="card shadow-sm mb-3">
        <div class="card-body py-2">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-md-4 col-sm-6">
                    <label class="form-label small fw-semibold mb-1">Search Journal / Article ID</label>
                    <input type="text" name="q" class="form-control form-control-sm" value="<?= wk_uq_h($search_q) ?>" placeholder="Search...">
                </div>
                <div class="col-md-3 col-sm-6">
                    <label class="form-label small fw-semibold mb-1">Stage Status</label>
                    <select name="status" class="form-select form-select-sm">
                        <option value="">All Status</option>
                        <?php foreach (['Need to Assign', 'In Progress', 'Completed'] as $stOpt): ?>
                            <option value="<?= wk_uq_h($stOpt) ?>" <?= $filter_status === $stOpt ? 'selected' : '' ?>><?= wk_uq_h($stOpt) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3 col-sm-12 d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-filter me-1"></i> Apply</button>
                    <a href="wk_ce_assign.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-undo me-1"></i> Reset</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive" style="max-height: 650px; overflow: auto;">
                <table class="table table-hover table-bordered align-middle mb-0 table-sticky-assign" style="font-size: 11.5px; white-space: nowrap;">
                    <thead class="sticky-top">
                        <tr>
                            <th style="background:#5e6b77;color:#fff;">Rec. Date</th>
                            <th style="background:#5e6b77;color:#fff;">Journal</th>
                            <th style="background:#5e6b77;color:#fff;">Article ID</th>
                            <th style="background:#5e6b77;color:#fff;">Process</th>
                            <th style="background:#5e6b77;color:#fff;">US/UK</th>
                            <th style="background:#5e6b77;color:#fff;">Remarks</th>
                            <?php foreach ($stage_cols as $sc): ?>
                                <th style="background:#5e6b77;color:#fff;"><?= wk_uq_h($sc['label']) ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($uq_rows)): ?>
                            <tr><td colspan="<?= 6 + count($stage_cols) ?>" class="text-center py-4 text-muted">No WK-CE jobs assigned to UQ.</td></tr>
                        <?php else: ?>
                            <?php foreach ($uq_rows as $row):
                                $sm = $row['_stage_map'];
                            ?>
                            <tr data-job-id="<?= (int)$row['id'] ?>">
                                <td><?= wk_uq_h($row['rec_date'] ?? '') ?></td>
                                <td class="fw-semibold text-primary"><?= wk_uq_h($row['journal'] ?? '') ?></td>
                                <td class="fw-semibold"><?= wk_uq_h($row['article_id'] ?? '') ?></td>
                                <td><span class="badge bg-secondary"><?= wk_uq_h($row['process'] ?? '') ?></span></td>
                                <td><?= wk_uq_h($row['us_uk'] ?? '') ?></td>
                                <td><?= wk_uq_h($row['remarks'] ?? '') ?></td>
                                <?php foreach ($stage_cols as $sc):
                                    $sk = $sc['count_key'];
                                    $sd = $sm[$sk] ?? null;
                                    $is_uq_stage = is_array($sd) && !empty($sd['is_uq']);
                                ?>
                                    <?php if (!$is_uq_stage): ?>
                                        <td class="text-center text-muted">—</td>
                                    <?php else:
                                        $assignedUser = trim((string)($sd['user'] ?? ''));
                                        $assignedName = trim((string)($sd['name'] ?? ''));
                                        $cellStatus   = trim((string)($sd['status'] ?? 'Need to Assign'));
                                        $sStartTs     = (string)($sd['start_ts'] ?? '');
                                        $sEndTs       = (string)($sd['end_ts'] ?? '');
                                        $sPausedSec   = (int)($sd['paused_sec'] ?? 0);
                                        $sPauseStart  = (string)($sd['pause_start_ts'] ?? '');
                                        $sIsPaused    = !empty($sd['is_paused']);
                                    ?>
                                        <td class="uq-assign-cell <?= getUqAssignCellStateClass($assignedUser, $cellStatus) ?>"
                                            data-stage-key="<?= wk_uq_h($sk) ?>"
                                            data-start-ts="<?= wk_uq_h($sStartTs) ?>"
                                            data-end-ts="<?= wk_uq_h($sEndTs) ?>"
                                            data-paused-sec="<?= (int)$sPausedSec ?>"
                                            data-pause-start-ts="<?= wk_uq_h($sPauseStart) ?>"
                                            style="<?= getUqAssignCellInlineStyle($assignedUser, $cellStatus) ?>">
                                            <?php
                                            echo renderUqAssignCellInner([
                                                'assigned_user'              => $assignedUser,
                                                'assigned_name'              => $assignedName,
                                                'status'                     => $cellStatus,
                                                'is_tl_or_subtl'             => $uq_is_tl_or_subtl,
                                                'allow_self_assign'          => true,
                                                'only_assigned_can_complete' => true,
                                                'completed_clean'            => true,
                                                'show_pause_btn'             => true,
                                                'is_paused'                  => $sIsPaused,
                                                'current_username'           => $uq_current_username,
                                                'tms'                        => $uq_tms,
                                                'select_class'               => 'wk-assign-select',
                                                'assign_onchange'            => "uqWkCeAssignMember(this, '{$sk}')",
                                                'ip_onchange'                => "uqWkCeToggleStatus(this, 'In Progress')",
                                                'done_onchange'              => "uqWkCeToggleStatus(this, 'Completed')",
                                                'pause_onclick'              => "uqWkCeTogglePause(this)",
                                                'placeholder'                => 'Assign UQ TM',
                                            ]);
                                            ?>
                                            <?php if (!empty($row[$sk])): ?>
                                                <div class="text-center mt-1"><span class="badge bg-light text-dark border" style="font-size:9px;">Cnt: <?= wk_uq_h($row[$sk]) ?></span></div>
                                            <?php endif; ?>
                                        </td>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
var uqWkIsTlOrSubtl = <?= $uq_is_tl_or_subtl ? 'true' : 'false' ?>;
var uqWkCurrentUser = <?= json_encode($uq_current_username) ?>;

function uqWkCanUpdateCell(cell) {
    if (uqWkIsTlOrSubtl) return true;
    var sel = cell ? cell.querySelector('select.wk-assign-select') : null;
    var assigned = sel ? (sel.getAttribute('data-assigned') || sel.value || '') : '';
    return assigned.trim().toLowerCase() !== '' && assigned.trim().toLowerCase() === String(uqWkCurrentUser || '').trim().toLowerCase();
}

function uqWkSaveStage(cell) {
    var tr = cell.closest('tr');
    if (!tr) return;
    var jid = tr.getAttribute('data-job-id');
    var sk = cell.getAttribute('data-stage-key');
    var sel = cell.querySelector('select.wk-assign-select');
    var user = sel ? (sel.getAttribute('data-assigned') || sel.value || '') : '';
    var nameEl = cell.querySelector('.uq-tm-name, .uq-completed-badge');
    var name = nameEl ? nameEl.textContent.replace('✓', '').trim() : user;
    var st = 'Need to Assign';
    if (cell.classList.contains('uq-state-completed')) st = 'Completed';
    else if (cell.classList.contains('uq-state-inprogress')) st = 'In Progress';
    var pBtn = cell.querySelector('.uq-btn-pause');
    var isPaused = pBtn ? pBtn.classList.contains('is-paused') : false;

    var fd = new FormData();
    fd.append('action', 'save_uq_wk_ce_stage');
    fd.append('job_id', jid);
    fd.append('stage_key', sk);
    fd.append('user', user);
    fd.append('name', name);
    fd.append('status', st);
    fd.append('start_ts', cell.getAttribute('data-start-ts') || '');
    fd.append('end_ts', cell.getAttribute('data-end-ts') || '');
    fd.append('paused_sec', cell.getAttribute('data-paused-sec') || '0');
    fd.append('pause_start_ts', cell.getAttribute('data-pause-start-ts') || '');
    fd.append('is_paused', isPaused ? '1' : '0');

    fetch('wk_ce_assign.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d && !d.success && d.message) alert(d.message);
        });
}

function uqWkCeAssignMember(sel, stageKey) {
    var cell = sel.closest('td.uq-assign-cell');
    if (!cell) return;
    var val = sel.value;
    if (!val) {
        if (typeof uqResetCellToUnassigned === 'function') uqResetCellToUnassigned(cell);
        uqWkSaveStage(cell);
        return;
    }
    var opt = sel.options[sel.selectedIndex];
    var name = (opt && opt.getAttribute('data-name')) ? opt.getAttribute('data-name') : val;
    var canUpdate = uqWkIsTlOrSubtl || (val.trim().toLowerCase() === String(uqWkCurrentUser || '').trim().toLowerCase());
    if (typeof uqOnMemberAssigned === 'function') {
        uqOnMemberAssigned(
            cell, val, name, uqWkIsTlOrSubtl, 'Need to Assign',
            "uqWkCeToggleStatus(this, 'In Progress')",
            "uqWkCeToggleStatus(this, 'Completed')",
            canUpdate,
            "uqWkCeTogglePause(this)"
        );
    }
    uqWkSaveStage(cell);
}

function uqWkCeToggleStatus(chk, targetState) {
    var cell = chk.closest('td.uq-assign-cell');
    if (!cell) return;
    if (!uqWkCanUpdateCell(cell)) {
        chk.checked = !chk.checked;
        alert('Only the assigned member or Team Lead can update this stage status.');
        return;
    }
    var pauseBtn = cell.querySelector('.uq-btn-pause');
    if (targetState === 'Completed' && chk.checked) {
        if (pauseBtn && pauseBtn.classList.contains('is-paused')) {
            chk.checked = false;
            alert('Please resume the paused timer before marking as Completed.');
            return;
        }
        var nowSec = Math.floor(Date.now() / 1000);
        if (!cell.getAttribute('data-start-ts')) cell.setAttribute('data-start-ts', String(nowSec));
        cell.setAttribute('data-end-ts', String(nowSec));
        var sel = cell.querySelector('select.wk-assign-select');
        var assignedUser = sel ? (sel.getAttribute('data-assigned') || sel.value || '') : '';
        var nameEl = cell.querySelector('.uq-tm-name');
        var displayName = nameEl ? nameEl.textContent.trim() : assignedUser;
        if (typeof uqSetCompletedCleanView === 'function') {
            uqSetCompletedCleanView(cell, displayName, assignedUser, uqWkIsTlOrSubtl);
        }
        uqWkSaveStage(cell);
        return;
    }
    var newState = 'Need to Assign';
    if (targetState === 'Completed') {
        newState = chk.checked ? 'Completed' : 'In Progress';
    } else if (targetState === 'In Progress') {
        newState = chk.checked ? 'In Progress' : 'Need to Assign';
        var nowSec2 = Math.floor(Date.now() / 1000);
        if (chk.checked) {
            if (!cell.getAttribute('data-start-ts')) cell.setAttribute('data-start-ts', String(nowSec2));
            cell.setAttribute('data-end-ts', '');
        } else {
            cell.setAttribute('data-start-ts', '');
            cell.setAttribute('data-end-ts', '');
            cell.setAttribute('data-paused-sec', '0');
            cell.setAttribute('data-pause-start-ts', '');
        }
    }
    if (typeof uqSetCellState === 'function') uqSetCellState(cell, newState);
    if (typeof uqSyncCheckboxesFromState === 'function') uqSyncCheckboxesFromState(cell, newState);
    if (pauseBtn) {
        var isIp = (newState === 'In Progress');
        pauseBtn.disabled = !isIp;
        if (!isIp) {
            pauseBtn.classList.remove('is-paused');
            pauseBtn.setAttribute('data-paused', '0');
            pauseBtn.innerHTML = '<i class="fas fa-pause"></i>';
        }
    }
    uqWkSaveStage(cell);
}

function uqWkCeTogglePause(btn) {
    var cell = btn.closest('td.uq-assign-cell');
    if (!cell || !uqWkCanUpdateCell(cell)) {
        alert('Only the assigned member or Team Lead can pause or resume this stage.');
        return;
    }
    var isPaused = btn.classList.contains('is-paused');
    var nowSec = Math.floor(Date.now() / 1000);
    if (!isPaused) {
        cell.setAttribute('data-pause-start-ts', String(nowSec));
        btn.classList.add('is-paused');
        btn.setAttribute('data-paused', '1');
        btn.innerHTML = '<i class="fas fa-play"></i>';
    } else {
        var pStart = parseInt(cell.getAttribute('data-pause-start-ts') || '0', 10) || 0;
        var prevPaused = parseInt(cell.getAttribute('data-paused-sec') || '0', 10) || 0;
        if (pStart > 0 && nowSec > pStart) {
            cell.setAttribute('data-paused-sec', String(prevPaused + (nowSec - pStart)));
        }
        cell.setAttribute('data-pause-start-ts', '');
        btn.classList.remove('is-paused');
        btn.setAttribute('data-paused', '0');
        btn.innerHTML = '<i class="fas fa-pause"></i>';
    }
    uqWkSaveStage(cell);
}
</script>
