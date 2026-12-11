<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require 'db.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['uid'])) {
    header("Location: ../index.php");
    exit;
}

function h($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

$current_user = $_SESSION['username'] ?? '';
$current_user_id = (int)($_SESSION['uid'] ?? 0);
$current_user_name = '';
$current_user_role = 0;

$st_u = $mysqli->prepare("SELECT employee_id, employee_name, user_role_id FROM employee_master WHERE employee_username = ? LIMIT 1");
if ($st_u) {
    $st_u->bind_param("s", $current_user);
    $st_u->execute();
    if ($r_u = $st_u->get_result()->fetch_assoc()) {
        $current_user_id = (int)$r_u['employee_id'];
        $current_user_name = $r_u['employee_name'];
        $current_user_role = (int)$r_u['user_role_id'];
    }
    $st_u->close();
}

$user_role_name = $_SESSION['role_name'] ?? '';
$is_tl_access = in_array($user_role_name, ['TL', 'Sub TL']) || in_array($current_user_role, [2, 3, 4]);
if (!$is_tl_access) {
    header("Location: target_executive.php");
    exit;
}

// Ensure remarks & lock table exists
$mysqli->query("CREATE TABLE IF NOT EXISTS `daily_production_remarks_xml` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `tm_id` INT(11) NOT NULL,
    `target_date` DATE NOT NULL,
    `remarks` TEXT DEFAULT NULL,
    `is_locked` TINYINT(1) NOT NULL DEFAULT 1,
    `submitted_by` VARCHAR(50) DEFAULT NULL,
    `submitted_at` DATETIME DEFAULT NULL,
    `unlocked_by` VARCHAR(50) DEFAULT NULL,
    `unlocked_at` DATETIME DEFAULT NULL,
    `updated_by` VARCHAR(50) DEFAULT NULL,
    `updated_at` DATETIME DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_tm_date` (`tm_id`, `target_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Ensure unlock request columns exist on existing table
$chk_ur = $mysqli->query("SHOW COLUMNS FROM `daily_production_remarks_xml` LIKE 'unlock_requested'");
if ($chk_ur && $chk_ur->num_rows === 0) {
    $mysqli->query("ALTER TABLE `daily_production_remarks_xml`
        ADD COLUMN `unlock_requested` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_locked`,
        ADD COLUMN `unlock_reason` VARCHAR(500) DEFAULT NULL AFTER `unlock_requested`,
        ADD COLUMN `unlock_requested_at` DATETIME DEFAULT NULL AFTER `unlock_reason`");
}

$processes = [
    ['process_id' => 1, 'process_name' => 'MK JATS'],
    ['process_id' => 2, 'process_name' => 'JATS QC'],
    ['process_id' => 11, 'process_name' => 'PMC JATS'],
    ['process_id' => 3, 'process_name' => 'PMC JATS QC'],
    ['process_id' => 4, 'process_name' => 'AOP'],
    ['process_id' => 5, 'process_name' => 'AOP QC'],
    ['process_id' => 6, 'process_name' => 'UQ JATS'],
    ['process_id' => 12, 'process_name' => 'DOAJ /Biblat /PubMed'],
    ['process_id' => 7, 'process_name' => 'M2'],
    ['process_id' => 13, 'process_name' => 'HTML'],
    ['process_id' => 8, 'process_name' => 'Table'],
    ['process_id' => 9, 'process_name' => 'Table QC'],
    ['process_id' => 10, 'process_name' => 'Word']
];

// Fetch Team Members reporting to this TL
$tms = [];
$tm_ids = [];
$tm_map = [];
$st_tm = $mysqli->prepare("SELECT employee_id, employee_name, employee_username FROM employee_master WHERE reporting_manager = ? AND status = 'Active' ORDER BY employee_name");
if ($st_tm) {
    $st_tm->bind_param("s", $current_user_name);
    $st_tm->execute();
    $res_tm = $st_tm->get_result();
    while ($row = $res_tm->fetch_assoc()) {
        $tms[] = $row;
        $tm_ids[] = (int)$row['employee_id'];
        $tm_map[(int)$row['employee_id']] = $row;
    }
    $st_tm->close();
}

$success_message = $_SESSION['tl_prod_success'] ?? '';
$error_message = $_SESSION['tl_prod_error'] ?? '';
unset($_SESSION['tl_prod_success'], $_SESSION['tl_prod_error']);

// Handle POST Actions (Unlock, Lock, TL Edit)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $tm_id = (int)($_POST['tm_id'] ?? 0);
    $t_date = trim($_POST['target_date'] ?? '');

    if ($tm_id > 0 && $t_date !== '') {
        if ($action === 'unlock_entry') {
            $st = $mysqli->prepare("INSERT INTO daily_production_remarks_xml (tm_id, target_date, is_locked, unlock_requested, unlocked_by, unlocked_at)
                                    VALUES (?, ?, 0, 0, ?, NOW())
                                    ON DUPLICATE KEY UPDATE is_locked = 0, unlock_requested = 0, unlocked_by = VALUES(unlocked_by), unlocked_at = NOW()");
            if ($st) {
                $st->bind_param("iss", $tm_id, $t_date, $current_user);
                $st->execute();
                $st->close();
                $success_message = "Entry unlocked for editing.";
            }
        } elseif ($action === 'lock_entry') {
            $st = $mysqli->prepare("INSERT INTO daily_production_remarks_xml (tm_id, target_date, is_locked, unlock_requested)
                                    VALUES (?, ?, 1, 0)
                                    ON DUPLICATE KEY UPDATE is_locked = 1, unlock_requested = 0");
            if ($st) {
                $st->bind_param("is", $tm_id, $t_date);
                $st->execute();
                $st->close();
                $success_message = "Entry locked successfully.";
            }
        } elseif ($action === 'tl_edit_entry') {
            $completed_counts = $_POST['completed_counts'] ?? [];
            $post_remarks = trim($_POST['remarks'] ?? '');
            $mysqli->begin_transaction();
            try {
                foreach ($completed_counts as $proc_id => $achieved) {
                    $proc_id = (int)$proc_id;
                    $achieved = trim($achieved);
                    $achieved_val = ($achieved === '') ? 0 : (int)$achieved;

                    $chk = $mysqli->prepare("SELECT id FROM daily_achieved_xml WHERE tm_id = ? AND process_id = ? AND target_date = ?");
                    $chk->bind_param("iis", $tm_id, $proc_id, $t_date);
                    $chk->execute();
                    $r_chk = $chk->get_result();
                    if ($r_chk->num_rows > 0) {
                        $row_c = $r_chk->fetch_assoc();
                        $upd = $mysqli->prepare("UPDATE daily_achieved_xml SET achieved_target = ? WHERE id = ?");
                        $upd->bind_param("ii", $achieved_val, $row_c['id']);
                        $upd->execute();
                        $upd->close();
                    } elseif ($achieved_val > 0) {
                        $ins = $mysqli->prepare("INSERT INTO daily_achieved_xml (tm_id, process_id, achieved_target, target_date, entry_date, status) VALUES (?, ?, ?, ?, NOW(), 'Active')");
                        $ins->bind_param("iiis", $tm_id, $proc_id, $achieved_val, $t_date);
                        $ins->execute();
                        $ins->close();
                    }
                    $chk->close();
                }

                $emp_uname = $tm_map[$tm_id]['employee_username'] ?? $current_user;
                $st_rem = $mysqli->prepare("INSERT INTO daily_production_remarks_xml (tm_id, target_date, remarks, is_locked, submitted_by, submitted_at, updated_by, updated_at)
                                            VALUES (?, ?, ?, 1, ?, NOW(), ?, NOW())
                                            ON DUPLICATE KEY UPDATE remarks = VALUES(remarks), is_locked = 1, updated_by = VALUES(updated_by), updated_at = NOW()");
                if ($st_rem) {
                    $st_rem->bind_param("issss", $tm_id, $t_date, $post_remarks, $emp_uname, $current_user);
                    $st_rem->execute();
                    $st_rem->close();
                }
                $mysqli->commit();
                $success_message = "Production entry updated by TL.";
            } catch (Exception $e) {
                $mysqli->rollback();
                $error_message = "Update failed: " . $e->getMessage();
            }
        }
    }

    if ($success_message !== '') $_SESSION['tl_prod_success'] = $success_message;
    if ($error_message !== '') $_SESSION['tl_prod_error'] = $error_message;
    header("Location: " . ($_SERVER['REQUEST_URI'] ?? 'tl_production_entries.php'));
    exit;
}

// Filters
$from_date = $_GET['from_date'] ?? date('Y-m-d', strtotime('-6 days'));
$to_date   = $_GET['to_date'] ?? date('Y-m-d');
$filter_emp = (int)($_GET['employee_id'] ?? 0);
$filter_status = trim($_GET['status'] ?? '');

// Build entries list
$entries = [];
if (!empty($tm_ids)) {
    $target_tm_ids = ($filter_emp > 0 && in_array($filter_emp, $tm_ids)) ? [$filter_emp] : $tm_ids;
    $id_list = implode(',', array_map('intval', $target_tm_ids));
    $fd_esc = $mysqli->real_escape_string($from_date);
    $td_esc = $mysqli->real_escape_string($to_date);

    // Aggregate achieved counts per (tm_id, target_date)
    $achieved_by_day = [];
    $proc_counts_by_day = [];
    $q_ach = $mysqli->query("SELECT tm_id, target_date, process_id, achieved_target FROM daily_achieved_xml WHERE tm_id IN ($id_list) AND target_date BETWEEN '$fd_esc' AND '$td_esc'");
    if ($q_ach) {
        while ($r = $q_ach->fetch_assoc()) {
            $k = $r['tm_id'] . '|' . $r['target_date'];
            $achieved_by_day[$k] = ($achieved_by_day[$k] ?? 0) + (int)$r['achieved_target'];
            $proc_counts_by_day[$k][(int)$r['process_id']] = (int)$r['achieved_target'];
        }
    }

    // Fetch remarks & lock status
    $remarks_by_day = [];
    $q_rem = $mysqli->query("SELECT tm_id, target_date, remarks, is_locked, unlock_requested, unlock_reason, unlock_requested_at, submitted_by, submitted_at, unlocked_by, updated_by FROM daily_production_remarks_xml WHERE tm_id IN ($id_list) AND target_date BETWEEN '$fd_esc' AND '$td_esc'");
    if ($q_rem) {
        while ($r = $q_rem->fetch_assoc()) {
            $k = $r['tm_id'] . '|' . $r['target_date'];
            $remarks_by_day[$k] = $r;
        }
    }

    $all_keys = array_unique(array_merge(array_keys($achieved_by_day), array_keys($remarks_by_day)));
    foreach ($all_keys as $k) {
        list($eid, $dt) = explode('|', $k);
        $eid = (int)$eid;
        $rem_info = $remarks_by_day[$k] ?? null;
        $is_locked = $rem_info ? ((int)$rem_info['is_locked'] === 1 || ($dt < date('Y-m-d') && empty($rem_info['unlocked_by']))) : true;
        $unlock_req = $rem_info ? ((int)($rem_info['unlock_requested'] ?? 0) === 1) : false;

        if ($filter_status === 'Locked' && !$is_locked) continue;
        if ($filter_status === 'Unlocked' && $is_locked) continue;
        if ($filter_status === 'Unlock Requested' && !($is_locked && $unlock_req)) continue;

        $entries[] = [
            'tm_id'               => $eid,
            'target_date'         => $dt,
            'employee'            => $tm_map[$eid] ?? ['employee_name' => 'Unknown', 'employee_username' => ''],
            'total'               => $achieved_by_day[$k] ?? 0,
            'proc_counts'         => $proc_counts_by_day[$k] ?? [],
            'remarks'             => $rem_info['remarks'] ?? '',
            'is_locked'           => $is_locked,
            'unlock_requested'    => $unlock_req,
            'unlock_reason'       => $rem_info['unlock_reason'] ?? '',
            'unlock_requested_at' => $rem_info['unlock_requested_at'] ?? '',
            'updated_by'          => $rem_info['updated_by'] ?? ''
        ];
    }

    usort($entries, function($a, $b) {
        $cmp = strcmp($b['target_date'], $a['target_date']);
        if ($cmp !== 0) return $cmp;
        return strcmp($a['employee']['employee_name'], $b['employee']['employee_name']);
    });
}

$pageTitle = "Production Request";
require 'header.php';
?>

<style>
@keyframes bellSwing {
    0%, 100% { transform: rotate(0deg); }
    15% { transform: rotate(15deg); }
    30% { transform: rotate(-13deg); }
    45% { transform: rotate(10deg); }
    60% { transform: rotate(-8deg); }
    75% { transform: rotate(4deg); }
}
.notif-bell-anim {
    display: inline-block;
    transform-origin: top center;
    animation: bellSwing 1.8s ease-in-out infinite;
}
</style>

<div class="container-fluid px-4 py-4">
    <div class="d-flex align-items-center justify-content-between bg-secondary text-white px-4 py-3 rounded-3 mb-3 shadow-sm">
        <div>
            <h5 class="mb-0 fw-bold"><i class="fas fa-clipboard-check me-2"></i>Production Request</h5>
            <small class="opacity-75">Review, edit, or unlock daily production entries submitted by your team.</small>
        </div>
    </div>

    <?php if (!empty($success_message)): ?>
        <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
            <i class="fas fa-check-circle me-2"></i><?= h($success_message) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    <?php if (!empty($error_message)): ?>
        <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
            <i class="fas fa-exclamation-triangle me-2"></i><?= h($error_message) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Filters -->
    <div class="bg-white p-3 rounded-3 border mb-3 shadow-sm">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-md-2">
                <label class="form-label small fw-semibold text-muted mb-1">From Date</label>
                <input type="date" name="from_date" class="form-control form-control-sm" value="<?= h($from_date) ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold text-muted mb-1">To Date</label>
                <input type="date" name="to_date" class="form-control form-control-sm" value="<?= h($to_date) ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold text-muted mb-1">Employee</label>
                <select name="employee_id" class="form-select form-select-sm">
                    <option value="0">All Employees</option>
                    <?php foreach ($tms as $tm): ?>
                        <option value="<?= (int)$tm['employee_id'] ?>" <?= ($filter_emp === (int)$tm['employee_id']) ? 'selected' : '' ?>>
                            <?= h($tm['employee_name']) ?> (<?= h($tm['employee_username']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold text-muted mb-1">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">All</option>
                    <option value="Unlock Requested" <?= ($filter_status === 'Unlock Requested') ? 'selected' : '' ?>>Unlock Requested</option>
                    <option value="Locked" <?= ($filter_status === 'Locked') ? 'selected' : '' ?>>Locked</option>
                    <option value="Unlocked" <?= ($filter_status === 'Unlocked') ? 'selected' : '' ?>>Unlocked</option>
                </select>
            </div>
            <div class="col-md-auto d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-filter me-1"></i> Apply</button>
                <a href="tl_production_entries.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-undo me-1"></i> Reset</a>
            </div>
        </form>
    </div>

    <!-- Entries Table -->
    <div class="bg-white rounded-3 border shadow-sm overflow-hidden">
        <div class="table-responsive">
            <table class="table table-hover table-bordered mb-0 align-middle">
                <thead class="table-secondary">
                    <tr>
                        <th style="width: 120px;">Date</th>
                        <th>Employee</th>
                        <th class="text-center" style="width: 140px;">Total Achieved</th>
                        <th>Reason for Unlock</th>
                        <th class="text-center" style="width: 120px;">Status</th>
                        <th class="text-center" style="width: 190px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($entries)): ?>
                        <?php foreach ($entries as $idx => $ent): ?>
                            <tr>
                                <td class="fw-semibold"><?= date('d-m-Y', strtotime($ent['target_date'])) ?></td>
                                <td>
                                    <div class="fw-semibold text-dark"><?= h($ent['employee']['employee_name']) ?></div>
                                    <small class="text-muted"><?= h($ent['employee']['employee_username']) ?></small>
                                </td>
                                <td class="text-center fw-bold text-primary"><?= (int)$ent['total'] ?></td>
                                <td>
                                    <?php if (trim((string)$ent['unlock_reason']) !== ''): ?>
                                        <span><?= h($ent['unlock_reason']) ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">—</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <?php if ($ent['is_locked'] && !empty($ent['unlock_requested'])): ?>
                                        <span class="badge bg-danger"><i class="fas fa-bell notif-bell-anim me-1"></i>Unlock Requested</span>
                                    <?php elseif ($ent['is_locked']): ?>
                                        <span class="badge bg-success"><i class="fas fa-lock me-1"></i>Locked</span>
                                    <?php else: ?>
                                        <span class="badge bg-warning text-dark"><i class="fas fa-unlock me-1"></i>Unlocked</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <div class="d-flex justify-content-center gap-1">
                                        <button type="button" class="btn btn-primary btn-sm"
                                                onclick='openEditModal(<?= (int)$ent["tm_id"] ?>, <?= json_encode($ent["target_date"]) ?>, <?= json_encode($ent["employee"]["employee_name"] . " (" . $ent["employee"]["employee_username"] . ")") ?>, <?= json_encode($ent["proc_counts"]) ?>, <?= json_encode($ent["remarks"]) ?>)'>
                                            <i class="fas fa-edit me-1"></i>Edit
                                        </button>
                                        <form method="post" class="d-inline">
                                            <input type="hidden" name="tm_id" value="<?= (int)$ent['tm_id'] ?>">
                                            <input type="hidden" name="target_date" value="<?= h($ent['target_date']) ?>">
                                            <?php if ($ent['is_locked']): ?>
                                                <input type="hidden" name="action" value="unlock_entry">
                                                <button type="submit" class="btn btn-warning btn-sm" title="Allow employee to edit">
                                                    <i class="fas fa-unlock me-1"></i>Unlock
                                                </button>
                                            <?php else: ?>
                                                <input type="hidden" name="action" value="lock_entry">
                                                <button type="submit" class="btn btn-secondary btn-sm" title="Lock entry">
                                                    <i class="fas fa-lock me-1"></i>Lock
                                                </button>
                                            <?php endif; ?>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" class="text-center py-4 text-muted">No production entries found for the selected filters.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- TL Edit Production Modal -->
<div class="modal fade" id="editProductionModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <form method="post" class="modal-content">
            <input type="hidden" name="action" value="tl_edit_entry">
            <input type="hidden" name="tm_id" id="modal_tm_id">
            <input type="hidden" name="target_date" id="modal_target_date">
            <div class="modal-header bg-secondary text-white">
                <h6 class="modal-title fw-bold mb-0"><i class="fas fa-edit me-2"></i>Edit Production Entry — <span id="modal_emp_label"></span> (<span id="modal_date_label"></span>)</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <table class="table table-sm table-bordered align-middle mb-3">
                    <thead class="table-light">
                        <tr>
                            <th>Process Name</th>
                            <th class="text-center" style="width: 160px;">Completed Count</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($processes as $p): ?>
                            <tr>
                                <td class="fw-semibold"><?= h($p['process_name']) ?></td>
                                <td class="text-center">
                                    <input type="number" min="0" class="form-control form-control-sm text-center modal-proc-input"
                                           name="completed_counts[<?= (int)$p['process_id'] ?>]"
                                           id="modal_proc_<?= (int)$p['process_id'] ?>" placeholder="0">
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <div>
                    <label class="form-label fw-bold small text-uppercase">Remarks</label>
                    <input type="text" name="remarks" id="modal_remarks" class="form-control" maxlength="500" placeholder="Enter remarks...">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-save me-1"></i>Save Changes</button>
            </div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function openEditModal(tmId, targetDate, empLabel, procCounts, remarks) {
    document.getElementById('modal_tm_id').value = tmId;
    document.getElementById('modal_target_date').value = targetDate;
    document.getElementById('modal_emp_label').textContent = empLabel;
    document.getElementById('modal_date_label').textContent = targetDate;
    document.getElementById('modal_remarks').value = remarks || '';

    document.querySelectorAll('.modal-proc-input').forEach(inp => inp.value = '');
    if (procCounts) {
        Object.keys(procCounts).forEach(pid => {
            const el = document.getElementById('modal_proc_' + pid);
            if (el) el.value = procCounts[pid];
        });
    }
    const modal = new bootstrap.Modal(document.getElementById('editProductionModal'));
    modal.show();
}
</script>
</body>
</html>
