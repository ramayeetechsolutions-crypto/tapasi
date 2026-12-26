<?php
// For development
error_reporting(E_ALL);
ini_set('display_errors', 1);
require 'db.php';
if (session_status() === PHP_SESSION_NONE) { 
    session_start(); 
}
$logged_user = $_SESSION['username'] ?? '';
$role_name = $_SESSION['role_name'] ?? '';
$can_delete_mail = in_array(basename(__DIR__), ['Team_Lead', 'SubTL'], true)
    || strtoupper(trim((string)$logged_user)) === 'TPS032'
    || in_array(strtolower(trim((string)$role_name)), ['tl', 'team lead', 'team_lead', 'subtl', 'sub tl', 'sub_tl', 'sub-tl'], true);

// Auto-ensure ts_mail_subject_master table exists
$mysqli->query("CREATE TABLE IF NOT EXISTS `ts_mail_subject_master` (
  `mail_id` int NOT NULL AUTO_INCREMENT,
  `mail_subject` varchar(255) NOT NULL,
  `date` date DEFAULT NULL,
  `status` varchar(50) DEFAULT 'Need to Assign',
  `created_date` datetime DEFAULT NULL,
  `last_updated` datetime DEFAULT NULL,
  PRIMARY KEY (`mail_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
$allowed_statuses = ['Assigned', 'Need to Assign', 'Hold', 'Withdraw', 'To be Download'];

// Ensure ts_mail_subject_master.created_by exists
$cb_chk = $mysqli->query("SHOW COLUMNS FROM `ts_mail_subject_master` LIKE 'created_by'");
if ($cb_chk && $cb_chk->num_rows == 0) {
    $mysqli->query("ALTER TABLE `ts_mail_subject_master` ADD COLUMN `created_by` VARCHAR(100) NULL DEFAULT NULL AFTER `status`");
}

// Helper functions
function h($s) { 
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); 
}

function formatDate($d) {
    if (empty($d) || $d === '0000-00-00' || $d === '0000-00-00 00:00:00') return 'Ã¢â‚¬â€';
    return date('d-m-Y', strtotime($d));
}

function redirect_with($params = []) {
    $base = 'ts_mail_subject_master.php';
    if (!empty($params)) $base .= '?' . http_build_query($params);
    header("Location: $base");
    exit;
}

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'add' || $action === 'edit') {
        $mail_subject = trim($_POST['mail_subject'] ?? '');
        $date = $_POST['date'] ?? '';
        $errors = [];
        
        if ($mail_subject === '') $errors[] = 'Mail Subject is required';
        if ($date === '') $errors[] = 'Date is required';
        
        if (!empty($errors)) {
            redirect_with(['msg' => implode('<br>', $errors), 'type' => 'danger']);
        }
        
        if ($action === 'add') {
            $stmt = $mysqli->prepare("INSERT INTO ts_mail_subject_master (mail_subject, date, status, created_by, created_date, last_updated) VALUES (?, ?, 'Need to Assign', ?, NOW(), NOW())");
            $stmt->bind_param("sss", $mail_subject, $date, $logged_user);
            $stmt->execute();
            redirect_with(['msg' => "Added successfully", 'type' => 'success']);
        }
        
        if ($action === 'edit') {
            $mail_id = (int)($_POST['mail_id'] ?? 0);
            $old_stmt = $mysqli->prepare("SELECT mail_subject FROM ts_mail_subject_master WHERE mail_id = ?");
            $old_stmt->bind_param("i", $mail_id);
            $old_stmt->execute();
            $old_row = $old_stmt->get_result()->fetch_assoc();
            $old_subject = $old_row['mail_subject'] ?? '';
            $old_stmt->close();

            $stmt = $mysqli->prepare("UPDATE ts_mail_subject_master SET mail_subject = ?, date = ?, last_updated = NOW() WHERE mail_id = ?");
            $stmt->bind_param("ssi", $mail_subject, $date, $mail_id);
            $stmt->execute();
            $stmt->close();

            if ($old_subject !== '' && $old_subject !== $mail_subject) {
                $upd_jobs = $mysqli->prepare("UPDATE jobs SET mail_subject = ? WHERE mail_subject COLLATE utf8mb4_general_ci = ?");
                if ($upd_jobs) {
                    $upd_jobs->bind_param("ss", $mail_subject, $old_subject);
                    $upd_jobs->execute();
                    $upd_jobs->close();
                }
            }
            redirect_with(['msg' => "Updated successfully", 'type' => 'success']);
        }
    }
    
    if ($action === 'update_status') {
        $mail_id = (int)($_POST['mail_id'] ?? 0);
        $new_status = trim($_POST['status'] ?? '');
        if ($new_status === 'Available') $new_status = 'Need to Assign';
        if ($new_status === 'In Use') $new_status = 'Assigned';
        if ($mail_id > 0 && in_array($new_status, $allowed_statuses, true)) {
            $chk_j = $mysqli->prepare("SELECT status FROM ts_mail_subject_master WHERE mail_id = ?");
            $chk_j->bind_param("i", $mail_id);
            $chk_j->execute();
            $j_cur_st = trim((string)($chk_j->get_result()->fetch_row()[0] ?? ''));
            $chk_j->close();
            if (in_array($j_cur_st, ['Assigned', 'In Use'], true) && $new_status === 'Need to Assign') {
                if (($_POST['ajax'] ?? '') === '1') {
                    header('Content-Type: application/json', true, 400);
                    echo json_encode(['ok' => false, 'error' => 'Cannot change back to Need to Assign once assigned to a job']);
                    exit;
                }
                redirect_with(['msg' => 'Cannot change back to Need to Assign once assigned to a job', 'type' => 'danger']);
            }
            $stmt = $mysqli->prepare("UPDATE ts_mail_subject_master SET status = ?, last_updated = NOW() WHERE mail_id = ?");
            $stmt->bind_param("si", $new_status, $mail_id);
            $ok = $stmt->execute();
            $stmt->close();
            if (($_POST['ajax'] ?? '') === '1') {
                header('Content-Type: application/json');
                echo json_encode(['ok' => (bool)$ok, 'status' => $new_status]);
                exit;
            }
            redirect_with(['msg' => 'Status updated', 'type' => 'success']);
        }
        if (($_POST['ajax'] ?? '') === '1') {
            header('Content-Type: application/json', true, 400);
            echo json_encode(['ok' => false, 'error' => 'Invalid status or mail_id']);
            exit;
        }
        redirect_with(['msg' => 'Invalid status update', 'type' => 'danger']);
    }

    if ($action === 'bulk_delete') {
        if (!$can_delete_mail) {
            redirect_with(['msg' => 'Delete is not permitted for your login', 'type' => 'danger']);
        }
        $ids = array_values(array_filter(array_map('intval', $_POST['mail_ids'] ?? []), function($id) { return $id > 0; }));
        $deleted = 0;
        if (!empty($ids)) {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $types_del = str_repeat('i', count($ids));
            $del_stmt = $mysqli->prepare("DELETE FROM ts_mail_subject_master WHERE mail_id IN ($placeholders)");
            if ($del_stmt) {
                $del_stmt->bind_param($types_del, ...$ids);
                $del_stmt->execute();
                $deleted = $del_stmt->affected_rows;
                $del_stmt->close();
            }
        }
        redirect_with(['msg' => $deleted . ' entry(s) deleted', 'type' => $deleted > 0 ? 'success' : 'warning']);
    }

    if ($action === 'delete') {
        if (!$can_delete_mail) {
            redirect_with(['msg' => 'Delete is not permitted for your login', 'type' => 'danger']);
        }
        $mail_id = (int)($_POST['mail_id'] ?? 0);
        if ($mail_id > 0) {
            $stmt = $mysqli->prepare("DELETE FROM ts_mail_subject_master WHERE mail_id = ?");
            $stmt->bind_param("i", $mail_id);
            $stmt->execute();
            $stmt->close();
            redirect_with(['msg' => 'Deleted successfully', 'type' => 'success']);
        } else {
            redirect_with(['msg' => 'Invalid mail subject.', 'type' => 'danger']);
        }
    }
}

// Get mode
$mode = $_GET['mode'] ?? 'view';
$editMailSubject = null;

if ($mode === 'edit') {
    $id = (int)($_GET['id'] ?? 0);
    $stmt = $mysqli->prepare("SELECT * FROM ts_mail_subject_master WHERE mail_id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $editMailSubject = $stmt->get_result()->fetch_assoc();
}

// Query Parameters
$q = trim($_GET['q'] ?? '');
$sort = $_GET['sort'] ?? 'mail_id';
$allowed_sorts = ['mail_id', 'mail_subject', 'date'];
if (!in_array($sort, $allowed_sorts, true)) $sort = 'mail_id';
$dir = strtolower($_GET['dir'] ?? 'desc');
if (!in_array($dir, ['asc', 'desc'], true)) $dir = 'desc';

// Uses LEFT JOIN to count occurrences in 'jobs' table
$sql = "SELECT m.*, COUNT(j.mail_subject) as job_count 
        FROM ts_mail_subject_master m 
        LEFT JOIN jobs j ON m.mail_subject COLLATE utf8mb4_general_ci = j.mail_subject COLLATE utf8mb4_general_ci";

$cond = [];
$params = [];
$types = '';

if ($q !== '') {
    $cond[] = "m.mail_subject LIKE ?";
    $params[] = "%$q%";
    $types .= 's';
}

if (!empty($cond)) {
    $sql .= " WHERE " . implode(" AND ", $cond);
}

$sql .= " GROUP BY m.mail_id ORDER BY CASE WHEN m.status IN ('Assigned', 'In Use') THEN 1 ELSE 0 END ASC, m.mail_id DESC";

// Execute
if (!empty($types)) {
    $stmt = $mysqli->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $mail_subjects = $stmt->get_result();
} else {
    $mail_subjects = $mysqli->query($sql);
}

$emp_map = [];
$emp_res = $mysqli->query("SELECT employee_username, employee_name FROM employee_master");
if ($emp_res) {
    while ($e = $emp_res->fetch_assoc()) {
        $emp_map[$e['employee_username']] = $e['employee_name'];
    }
}
?>

<?php require 'header.php'; ?>
<style>
    body { background-color: #f8f9fa; }
    .main-content { padding: 20px; max-width: 1400px; margin: 0 auto; }
    .mail-id { font-family: inherit; }
    .disabled-btn { cursor: not-allowed !important; opacity: 0.6; }
    
    .table {
        font-family: inherit !important;
        font-size: 0.875rem !important;
        border-collapse: separate;
        border-spacing: 0;
        width: 100%;
    }
    .table thead th {
        font-family: inherit !important;
        font-weight: 700 !important;
        font-size: 0.78rem !important;
        text-transform: uppercase !important;
        letter-spacing: 0.4px !important;
        background-color: #5c636a !important;
        color: #ffffff !important;
        border: 1px solid #4d5359 !important;
        padding: 12px 10px !important;
        white-space: nowrap !important;
        vertical-align: middle !important;
    }
    .table tbody td {
        font-family: inherit !important;
        font-size: 0.85rem !important;
        padding: 10px 10px !important;
        border: 1px solid #dee2e6 !important;
        vertical-align: middle !important;
        color: #212529 !important;
    }
    .table> :not(caption)>*>*,
    .table-striped>tbody>tr:nth-of-type(odd)>*,
    .table-striped>tbody>tr:nth-of-type(even)>* {
        --bs-table-accent-bg: transparent !important;
        box-shadow: none !important;
    }
    .table tbody tr:nth-child(even) td {
        background-color: #f2f4f6 !important;
    }
    .table tbody tr:nth-child(odd) td {
        background-color: #ffffff !important;
    }
    .table tbody tr:hover td {
        background-color: #c4cbd3 !important;
        cursor: pointer;
        transition: background-color 0.1s ease;
    }
    .btn-action {
        width: 32px;
        height: 32px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border-radius: 8px;
        transition: all 0.2s ease;
        text-decoration: none;
        border: none;
        background: transparent;
    }
    .btn-action:not(:disabled):not(.disabled-btn):hover {
        transform: scale(1.1);
    }
</style>
    
    <div class="main-content">
        <?php if (!empty($_GET['msg'])): ?>
            <div class="alert alert-<?= h($_GET['type'] ?? 'info') ?> alert-dismissible fade show">
                <?= h($_GET['msg']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if($mode === 'add' || $mode === 'edit'): ?>
            <div class="page-title-container" style="background-color: #6c757d !important; background: #6c757d !important; color: #ffffff !important; padding: 12px 20px !important; border-radius: 12px !important; margin-top: 0 !important; margin-bottom: 20px !important; display: flex !important; justify-content: space-between !important; align-items: center !important;">
                <div>
                    <h4 class="fw-bold mb-0 text-white" style="color: #ffffff !important; font-size: 1.25rem !important;"><i class="fas <?= $mode === 'edit' ? 'fa-edit' : 'fa-plus-circle' ?> me-2" style="color: #ffffff !important;"></i><?= $mode === 'edit' ? 'Edit' : 'Add' ?> Mail Subject</h4>
                    <p class="mb-0 text-white opacity-75" style="color: rgba(255,255,255,0.85) !important;"><?= $mode === 'edit' ? 'Update mail subject details' : 'Create new mail subject entry' ?></p>
                </div>
                <div>
                    <a href="ts_mail_subject_master.php" class="btn btn-outline-light text-white btn-sm shadow-sm">
                        <i class="fas fa-arrow-left me-1"></i> Back to List
                    </a>
                </div>
            </div>

            <div class="card shadow-sm border-0 mb-4">
                <div class="card-body p-4">
                    <form method="post">
                        <input type="hidden" name="action" value="<?= $mode ?>">
                        <?php if($mode === 'edit'): ?>
                            <input type="hidden" name="mail_id" value="<?= $editMailSubject['mail_id'] ?>">
                        <?php endif; ?>
                        <div class="mb-3">
                            <label class="form-label fw-bold">Mail Subject</label>
                            <input type="text" name="mail_subject" class="form-control" value="<?= h($editMailSubject['mail_subject'] ?? '') ?>" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold">Date</label>
                            <input type="date" name="date" class="form-control" value="<?= h($editMailSubject['date'] ?? date('Y-m-d')) ?>" required>
                        </div>
                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-primary px-4 fw-bold shadow-sm">Save Changes</button>
                            <a href="ts_mail_subject_master.php" class="btn btn-secondary px-4 fw-bold">Cancel</a>
                        </div>
                    </form>
                </div>
            </div>

        <?php else: ?>

            <div class="page-title-container" style="background-color: #6c757d !important; background: #6c757d !important; color: #ffffff !important; padding: 12px 20px !important; border-radius: 12px !important; margin-top: 0 !important; margin-bottom: 20px !important; display: flex !important; justify-content: space-between !important; align-items: center !important;">
                <div>
                    <h4 class="fw-bold mb-0 text-white" style="color: #ffffff !important; font-size: 1.25rem !important;"><i class="fas fa-envelope me-2" style="color: #ffffff !important;"></i>Mail Subject</h4>
                    <p class="mb-0 text-white opacity-75" style="color: rgba(255,255,255,0.85) !important;">Manage mail subject entries and job references</p>
                </div>
                <div class="d-flex gap-2 align-items-center">
                    <button type="button" id="bulkDeleteBtn" class="btn btn-danger text-white fw-bold btn-sm shadow-sm <?= !$can_delete_mail ? 'disabled-btn' : '' ?>" style="background-color: #dc3545 !important; border-color: #dc3545 !important; color: #ffffff !important; <?= !$can_delete_mail ? 'opacity: 0.55; cursor: not-allowed;' : '' ?>" <?= !$can_delete_mail ? 'disabled title="Delete disabled for your login"' : 'onclick="submitBulkDelete()"' ?>>
                        <i class="fas fa-trash-alt me-1"></i> Delete Selected (<span id="bulkDeleteCount">0</span>)
                    </button>
                    <a href="ts_mail_subject_master.php?mode=add" class="btn btn-success text-white fw-bold btn-sm shadow-sm">
                        <i class="fas fa-plus me-1"></i> Add New
                    </a>
                </div>
            </div>

            <form id="bulkDeleteForm" method="post" class="d-none">
                <input type="hidden" name="action" value="bulk_delete">
            </form>

            <!-- Quick Filter -->
            <div class="card shadow-sm border-0 mb-3">
                <div class="card-body py-2 px-3">
                    <div class="row g-2 align-items-center">
                        <div class="col-md-10">
                            <div class="input-group input-group-sm">
                                <span class="input-group-text bg-light"><i class="fas fa-search text-muted"></i></span>
                                <input type="text" id="quickFilterSearch" class="form-control" placeholder="Quick Filter: Search Mail Subject...">
                            </div>
                        </div>
                        <div class="col-md-2 d-flex align-items-center justify-content-end gap-2">
                            <button type="button" id="quickFilterReset" class="btn btn-outline-secondary btn-sm">
                                <i class="fas fa-undo me-1"></i> Reset
                            </button>
                            <span class="badge bg-secondary" id="quickFilterCount"></span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card shadow-sm border-0">
                <div class="table-responsive">
                    <table class="table table-hover table-striped table-bordered align-middle mb-0">
                        <thead>
                           <tr>
                                <th class="text-center" style="width: 38px;">
                                    <input type="checkbox" id="selectAllWithdraw" style="width: 16px; height: 16px; accent-color: #dc3545; cursor: pointer;" title="Select all Withdraw rows">
                                </th>
                                <th>S.No</th>
                                <th>Mail Subject</th>
                                <th>Date</th>
                                <th>Status</th>
                                <th class="text-center">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if($mail_subjects && $mail_subjects->num_rows > 0): $i=0;?>
                                <?php while($row = $mail_subjects->fetch_assoc()): $i=$i+1;
                                    $raw_status = trim($row['status'] ?? '');
                                    if ($raw_status === 'Available') $raw_status = 'Need to Assign';
                                    if ($raw_status === 'In Use') $raw_status = 'Assigned';
                                    if ($raw_status === '') {
                                        $cur_status = ($row['job_count'] > 0) ? 'Assigned' : 'Need to Assign';
                                    } else {
                                        $cur_status = in_array($raw_status, $allowed_statuses, true) ? $raw_status : 'Need to Assign';
                                    }
                                    $is_locked = ($cur_status === 'Assigned');
                                    $can_delete = $can_delete_mail;
                                    $badge_class = match ($cur_status) {
                                        'Need to Assign' => 'bg-primary',
                                        'Assigned'       => 'bg-success',
                                        'Hold'           => 'bg-warning text-dark',
                                        'Withdraw'       => 'bg-danger',
                                        'To be Download' => 'bg-dark',
                                        default          => 'bg-secondary',
                                    };
                                    $created_by_id = trim((string)($row['created_by'] ?? ''));
                                    $created_by_name = $created_by_id !== '' ? trim((string)($emp_map[$created_by_id] ?? '')) : '';
                                    $created_by_label = $created_by_id !== ''
                                        ? ($created_by_name !== '' ? $created_by_name : $created_by_id)
                                        : '';
                                ?>
                                <tr class="mail-subject-row" data-subject="<?= h(strtolower($row['mail_subject'] ?? '')) ?>">
                                    <td class="text-center">
                                        <input type="checkbox" class="withdraw-row-chk" value="<?= (int)$row['mail_id'] ?>" style="width: 16px; height: 16px; accent-color: #dc3545; <?= $can_delete_mail ? 'cursor: pointer;' : 'opacity: 0.55; cursor: not-allowed;' ?>" <?= $can_delete_mail ? 'title="Select for bulk delete"' : 'disabled title="Delete disabled for your login"' ?>>
                                    </td>
                                    <td class="row-sno"><?= $i ?></td>
                                    <td>
                                        <?php if ($created_by_label !== ''): ?>
                                            <span class="mail-subject-hover" data-created-by="<?= h($created_by_label) ?>" style="cursor: pointer;"><?= h($row['mail_subject']) ?></span>
                                        <?php else: ?>
                                            <?= h($row['mail_subject']) ?>
                                        <?php endif; ?>
                                    </td>
                                    <td><span class="badge bg-info"><?= formatDate($row['date']) ?></span></td>
                                    <td>
                                        <span class="badge <?= $badge_class ?> status-badge" role="button" title="Click to change status" style="cursor:pointer;">
                                            <?= h($cur_status) ?> <i class="fas fa-caret-down ms-1"></i>
                                        </span>
                                        <select class="form-select form-select-sm status-select d-none" data-mail-id="<?= (int)$row['mail_id'] ?>" data-locked="<?= $is_locked ? '1' : '0' ?>" style="min-width: 135px;">
                                            <?php foreach ($allowed_statuses as $st_opt): ?>
                                                <?php if ($is_locked && $st_opt === 'Need to Assign') continue; ?>
                                                <option value="<?= h($st_opt) ?>" <?= $cur_status === $st_opt ? 'selected' : '' ?>><?= h($st_opt) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                    <td class="text-center">
                                        <div class="d-inline-flex align-items-center justify-content-center gap-1">
                                            <!-- Edit Mail Subject Link -->
                                            <a href="ts_mail_subject_master.php?mode=edit&id=<?= $row['mail_id'] ?>" class="btn-action btn-edit" title="Edit Mail Subject">
                                                <i class="fa-solid fa-pen-to-square"></i>
                                            </a>

                                            <!-- Create/Open TS Job Link -->
                                            <a href="ts_jobs.php?mode=add&mail_id=<?= (int)$row['mail_id'] ?>" class="btn-action btn-job" title="Create TS Job">
                                                <i class="fas fa-briefcase"></i>
                                            </a>

                                            <form method="post" onsubmit="return confirm('Delete this subject?')" class="d-inline" style="margin:0;">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="mail_id" value="<?= $row['mail_id'] ?>">
                                                <button type="submit" class="btn-action btn-delete <?= !$can_delete ? 'disabled-btn' : '' ?>" <?= !$can_delete ? 'disabled title="Cannot delete: switch status to Withdraw to delete"' : 'title="Delete"' ?>>
                                                    <i class="fa-solid fa-trash-can"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr><td colspan="6" class="text-center p-4">No records found.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    </div>
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        const badgeClasses = {
            'Need to Assign': 'bg-primary',
            'Assigned': 'bg-success',
            'Hold': 'bg-warning text-dark',
            'Withdraw': 'bg-danger',
            'To be Download': 'bg-dark'
        };

        function updateBulkDeleteUI() {
            const checked = document.querySelectorAll('.withdraw-row-chk:checked');
            const cnt = document.getElementById('bulkDeleteCount');
            if (cnt) cnt.textContent = checked.length;
        }

        const selectAll = document.getElementById('selectAllWithdraw');
        if (selectAll) {
            selectAll.addEventListener('change', function () {
                document.querySelectorAll('.withdraw-row-chk:not(:disabled)').forEach(function (chk) {
                    chk.checked = selectAll.checked;
                });
                updateBulkDeleteUI();
            });
        }

        document.querySelectorAll('.withdraw-row-chk').forEach(function (chk) {
            chk.addEventListener('change', updateBulkDeleteUI);
        });

        window.submitBulkDelete = function () {
            const checked = document.querySelectorAll('.withdraw-row-chk:checked');
            if (!checked.length) return;
            if (!confirm('Delete ' + checked.length + ' selected Withdraw subject(s)? Linked job records will NOT be deleted.')) return;
            const form = document.getElementById('bulkDeleteForm');
            form.querySelectorAll('input[name="mail_ids[]"]').forEach(el => el.remove());
            checked.forEach(function (chk) {
                const inp = document.createElement('input');
                inp.type = 'hidden';
                inp.name = 'mail_ids[]';
                inp.value = chk.value;
                form.appendChild(inp);
            });
            form.submit();
        };

        document.querySelectorAll('.status-badge').forEach(function (badge) {
            badge.addEventListener('click', function (e) {
                e.stopPropagation();
                const td = badge.closest('td');
                const select = td.querySelector('.status-select');
                badge.classList.add('d-none');
                select.classList.remove('d-none');
                select.focus();
            });
        });

        document.querySelectorAll('.status-select').forEach(function (select) {
            select.addEventListener('click', function (e) {
                e.stopPropagation();
            });

            select.addEventListener('blur', function () {
                const td = select.closest('td');
                const badge = td.querySelector('.status-badge');
                select.classList.add('d-none');
                badge.classList.remove('d-none');
            });

            select.addEventListener('change', function () {
                const td = select.closest('td');
                const badge = td.querySelector('.status-badge');
                const mailId = select.getAttribute('data-mail-id');
                const newStatus = select.value;

                const formData = new FormData();
                formData.append('action', 'update_status');
                formData.append('mail_id', mailId);
                formData.append('status', newStatus);
                formData.append('ajax', '1');

                fetch('ts_mail_subject_master.php', {
                    method: 'POST',
                    body: formData
                })
                .then(res => res.json())
                .then(data => {
                    if (data && data.ok) {
                        badge.className = 'badge ' + (badgeClasses[data.status] || 'bg-secondary') + ' status-badge';
                        badge.innerHTML = data.status + ' <i class="fas fa-caret-down ms-1"></i>';
                        const tr = select.closest('tr');
                        const delBtn = tr ? tr.querySelector('.btn-delete') : null;
                        const rowChk = tr ? tr.querySelector('.withdraw-row-chk') : null;
                        const isLocked = select.getAttribute('data-locked') === '1';
                        if (rowChk) {
                            if (data.status === 'Withdraw') {
                                rowChk.disabled = false;
                                rowChk.style.opacity = '1';
                                rowChk.style.cursor = 'pointer';
                                rowChk.title = 'Select for bulk delete';
                            } else {
                                rowChk.checked = false;
                                rowChk.disabled = true;
                                rowChk.style.opacity = '0.6';
                                rowChk.style.cursor = 'not-allowed';
                                rowChk.title = 'Only Withdraw entries can be bulk deleted';
                            }
                            updateBulkDeleteUI();
                        }
                        if (delBtn) {
                            if (!isLocked || data.status === 'Withdraw') {
                                delBtn.disabled = false;
                                delBtn.classList.remove('disabled-btn');
                                delBtn.title = 'Delete';
                            } else {
                                delBtn.disabled = true;
                                delBtn.classList.add('disabled-btn');
                                delBtn.title = 'Cannot delete: switch status to Withdraw to delete';
                            }
                        }
                    } else {
                        alert((data && data.error) ? data.error : 'Failed to update status');
                    }
                })
                .catch(() => {
                    alert('Failed to update status');
                })
                .finally(() => {
                    select.classList.add('d-none');
                    badge.classList.remove('d-none');
                });
            });
        });

        // Quick Filter logic
        const qfSearch = document.getElementById('quickFilterSearch');
        const qfReset = document.getElementById('quickFilterReset');
        const qfCount = document.getElementById('quickFilterCount');

        function applyQuickFilter() {
            const term = (qfSearch ? qfSearch.value.trim().toLowerCase() : '');
            const rows = document.querySelectorAll('tr.mail-subject-row');
            let visible = 0;
            rows.forEach(function (tr) {
                const subj = tr.getAttribute('data-subject') || '';
                const match = (!term || subj.includes(term));
                tr.style.display = match ? '' : 'none';
                if (match) {
                    visible++;
                    const sno = tr.querySelector('.row-sno');
                    if (sno) sno.textContent = visible;
                }
            });
            if (qfCount) qfCount.textContent = visible + ' / ' + rows.length;
        }

        if (qfSearch) qfSearch.addEventListener('input', applyQuickFilter);
        if (qfReset) {
            qfReset.addEventListener('click', function () {
                if (qfSearch) qfSearch.value = '';
                applyQuickFilter();
            });
        }
        applyQuickFilter();

        // Creator hover tooltip on Mail Subject (Excel comment style)
        const tipStyle = document.createElement('style');
        tipStyle.textContent = '#mailCreatorPopup{position:fixed;z-index:99999;display:none;background:#fffbeb;color:#1e293b;border:1px solid #d97706;border-radius:4px;padding:5px 10px;font-size:0.78rem;font-weight:500;box-shadow:2px 4px 10px rgba(0,0,0,0.18);pointer-events:none;white-space:nowrap;}#mailCreatorPopup::after{content:"";position:absolute;top:0;right:0;border-style:solid;border-width:0 7px 7px 0;border-color:transparent #dc2626 transparent transparent;}';
        document.head.appendChild(tipStyle);

        const hoverTip = document.createElement('div');
        hoverTip.id = 'mailCreatorPopup';
        document.body.appendChild(hoverTip);

        document.addEventListener('mouseover', function (e) {
            const el = e.target.closest('.mail-subject-hover');
            if (!el) return;
            const info = (el.getAttribute('data-created-by') || '').trim();
            if (!info) return;
            hoverTip.textContent = info;
            hoverTip.style.display = 'block';
        });
        document.addEventListener('mousemove', function (e) {
            if (hoverTip.style.display === 'block') {
                hoverTip.style.left = Math.min(window.innerWidth - hoverTip.offsetWidth - 10, e.clientX + 12) + 'px';
                hoverTip.style.top = Math.max(8, e.clientY - hoverTip.offsetHeight - 8) + 'px';
            }
        });
        document.addEventListener('mouseout', function (e) {
            if (e.target.closest('.mail-subject-hover')) {
                hoverTip.style.display = 'none';
            }
        });
    });
    </script>
</body>
</html>
