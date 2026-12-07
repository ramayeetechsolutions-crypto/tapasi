<?php
require_once 'db.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['username'])) {
    header("Location: ../index.php");
    exit;
}

if (!function_exists('h')) {
    function h($s) {
        return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    }
}

$current_user = trim((string)($_SESSION['username'] ?? ''));

// Ensure tables exist
$mysqli->query("CREATE TABLE IF NOT EXISTS process_notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    process_type VARCHAR(20) NOT NULL,
    category VARCHAR(50) NOT NULL DEFAULT 'Process Update',
    client_name VARCHAR(255) NOT NULL DEFAULT 'All Clients',
    title VARCHAR(255) NOT NULL,
    description TEXT NOT NULL,
    priority VARCHAR(20) NOT NULL DEFAULT 'Normal',
    created_by VARCHAR(100) NOT NULL,
    created_by_name VARCHAR(150) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_process_created (process_type, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$mysqli->query("CREATE TABLE IF NOT EXISTS process_notification_reads (
    id INT AUTO_INCREMENT PRIMARY KEY,
    notification_id INT NOT NULL,
    employee_username VARCHAR(100) NOT NULL,
    read_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_notif_user (notification_id, employee_username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Allowed processes
$allowed_processes = ['CE', 'LE', 'TS', 'QC', 'AP', 'WK'];
$process_type = strtoupper(trim((string)($_GET['process'] ?? $_POST['process_type'] ?? 'CE')));
if (!in_array($process_type, $allowed_processes, true)) {
    $process_type = 'CE';
}

// Determine role: only TL (3), Sub TL (11), Super Admin (2), Admin (8) can add/edit/delete
$can_edit = false;
$current_user_name = $current_user;
$u_stmt = $mysqli->prepare("SELECT user_role_id, employee_name FROM employee_master WHERE employee_username = ? LIMIT 1");
if ($u_stmt) {
    $u_stmt->bind_param("s", $current_user);
    $u_stmt->execute();
    $u_row = $u_stmt->get_result()->fetch_assoc();
    $u_stmt->close();
    if ($u_row) {
        $role_id = (int)$u_row['user_role_id'];
        $current_user_name = trim((string)$u_row['employee_name']) ?: $current_user;
        if (in_array($role_id, [3, 11, 2, 8], true)) {
            $can_edit = true;
        }
    }
}

$msg = '';
$msg_type = 'success';

// Handle POST actions (TL & Sub TL only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!$can_edit) {
        $msg = "Access denied: Only TL / Sub TL can add, edit, or delete notifications.";
        $msg_type = "danger";
    } else {
        $action = $_POST['action'];

        if ($action === 'add_notification') {
            $category    = trim((string)($_POST['category'] ?? 'Process Update'));
            $client_name = trim((string)($_POST['client_name'] ?? 'All Clients')) ?: 'All Clients';
            $title       = trim((string)($_POST['title'] ?? ''));
            $description = trim((string)($_POST['description'] ?? ''));
            $priority    = trim((string)($_POST['priority'] ?? 'Normal'));

            if ($title === '' || $description === '') {
                $msg = "Title and Description are required.";
                $msg_type = "danger";
            } else {
                $stmt = $mysqli->prepare("INSERT INTO process_notifications (process_type, category, client_name, title, description, priority, created_by, created_by_name) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("ssssssss", $process_type, $category, $client_name, $title, $description, $priority, $current_user, $current_user_name);
                if ($stmt->execute()) {
                    $new_id = (int)$stmt->insert_id;
                    $stmt->close();
                    // Mark as read for the creator so creator doesn't get their own unread signal
                    $r_stmt = $mysqli->prepare("INSERT IGNORE INTO process_notification_reads (notification_id, employee_username) VALUES (?, ?)");
                    if ($r_stmt) {
                        $r_stmt->bind_param("is", $new_id, $current_user);
                        $r_stmt->execute();
                        $r_stmt->close();
                    }
                    header("Location: process_notifications.php?process=" . urlencode($process_type) . "&msg=added");
                    exit;
                } else {
                    $msg = "Error saving notification: " . $mysqli->error;
                    $msg_type = "danger";
                    $stmt->close();
                }
            }
        } elseif ($action === 'edit_notification') {
            $id          = (int)($_POST['id'] ?? 0);
            $category    = trim((string)($_POST['category'] ?? 'Process Update'));
            $client_name = trim((string)($_POST['client_name'] ?? 'All Clients')) ?: 'All Clients';
            $title       = trim((string)($_POST['title'] ?? ''));
            $description = trim((string)($_POST['description'] ?? ''));
            $priority    = trim((string)($_POST['priority'] ?? 'Normal'));

            if ($id <= 0 || $title === '' || $description === '') {
                $msg = "Invalid notification data.";
                $msg_type = "danger";
            } else {
                $stmt = $mysqli->prepare("UPDATE process_notifications SET category = ?, client_name = ?, title = ?, description = ?, priority = ? WHERE id = ? AND process_type = ?");
                $stmt->bind_param("sssssis", $category, $client_name, $title, $description, $priority, $id, $process_type);
                if ($stmt->execute()) {
                    $stmt->close();
                    header("Location: process_notifications.php?process=" . urlencode($process_type) . "&msg=updated");
                    exit;
                } else {
                    $msg = "Error updating notification: " . $mysqli->error;
                    $msg_type = "danger";
                    $stmt->close();
                }
            }
        } elseif ($action === 'delete_notification') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id > 0) {
                $d1 = $mysqli->prepare("DELETE FROM process_notification_reads WHERE notification_id = ?");
                if ($d1) {
                    $d1->bind_param("i", $id);
                    $d1->execute();
                    $d1->close();
                }
                $d2 = $mysqli->prepare("DELETE FROM process_notifications WHERE id = ? AND process_type = ?");
                if ($d2) {
                    $d2->bind_param("is", $id, $process_type);
                    $d2->execute();
                    $d2->close();
                }
                header("Location: process_notifications.php?process=" . urlencode($process_type) . "&msg=deleted");
                exit;
            }
        }
    }
}

if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'added') $msg = "$process_type notification posted successfully!";
    elseif ($_GET['msg'] === 'updated') $msg = "$process_type notification updated successfully!";
    elseif ($_GET['msg'] === 'deleted') $msg = "$process_type notification deleted successfully!";
}

// Capture unread IDs for this user & process before marking them as read (to show NEW badge)
$newly_read_ids = [];
if ($current_user !== '') {
    $ur_stmt = $mysqli->prepare("SELECT pn.id FROM process_notifications pn LEFT JOIN process_notification_reads pnr ON pnr.notification_id = pn.id AND pnr.employee_username = ? WHERE pn.process_type = ? AND pnr.id IS NULL");
    if ($ur_stmt) {
        $ur_stmt->bind_param("ss", $current_user, $process_type);
        $ur_stmt->execute();
        $ur_res = $ur_stmt->get_result();
        while ($ur_row = $ur_res->fetch_assoc()) {
            $newly_read_ids[(int)$ur_row['id']] = true;
        }
        $ur_stmt->close();
    }
    // Mark all notifications in this process as read for current user (clears header signal)
    if (!empty($newly_read_ids)) {
        $mk_stmt = $mysqli->prepare("INSERT IGNORE INTO process_notification_reads (notification_id, employee_username) SELECT id, ? FROM process_notifications WHERE process_type = ?");
        if ($mk_stmt) {
            $mk_stmt->bind_param("ss", $current_user, $process_type);
            $mk_stmt->execute();
            $mk_stmt->close();
        }
    }
}

// Filters
$search          = trim($_GET['search'] ?? '');
$filter_category = trim($_GET['category'] ?? '');
$filter_client   = trim($_GET['client'] ?? '');
$filter_month    = trim($_GET['month'] ?? '');

// Fetch all team_client_name values from client_master
$clients_list = [];
$cl_res = $mysqli->query("SELECT DISTINCT TRIM(team_client_name) AS team_client_name FROM client_master WHERE team_client_name IS NOT NULL AND TRIM(team_client_name) != '' ORDER BY team_client_name ASC");
if ($cl_res) {
    while ($cl_row = $cl_res->fetch_assoc()) {
        $clients_list[] = $cl_row['team_client_name'];
    }
}

$where = ["process_type = ?"];
$params = [$process_type];
$types = "s";

if ($search !== '') {
    $where[] = "(title LIKE ? OR description LIKE ? OR client_name LIKE ? OR created_by_name LIKE ?)";
    $like = "%$search%";
    $params = array_merge($params, [$like, $like, $like, $like]);
    $types .= "ssss";
}
if ($filter_category !== '') {
    $where[] = "category = ?";
    $params[] = $filter_category;
    $types .= "s";
}
if ($filter_client !== '') {
    $where[] = "client_name = ?";
    $params[] = $filter_client;
    $types .= "s";
}
if ($filter_month !== '') {
    $where[] = "DATE_FORMAT(created_at, '%Y-%m') = ?";
    $params[] = $filter_month;
    $types .= "s";
}

$where_sql = "WHERE " . implode(" AND ", $where);
$sql = "SELECT * FROM process_notifications $where_sql ORDER BY (priority = 'Important') DESC, created_at DESC, id DESC";
$stmt = $mysqli->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$res = $stmt->get_result();

$rows = [];
$stat_total = 0;
$stat_corrections = 0;
$stat_today = 0;
$today_str = date('Y-m-d');

while ($r = $res->fetch_assoc()) {
    $rows[] = $r;
    $stat_total++;
    if (in_array($r['category'], ['Correction', 'Client Rule'], true)) {
        $stat_corrections++;
    }
    if (substr((string)$r['created_at'], 0, 10) === $today_str) {
        $stat_today++;
    }
}
$stmt->close();

$categories = ['Correction', 'Process Update', 'Client Rule', 'Meeting Note'];

require 'header.php';
?>
<style>
    body { background-color: #f5f7fa; }
    .pn-page { margin-top: 70px; }
    .pn-banner {
        background: #6c757d;
        color: #fff;
        padding: 12px 20px;
        border-radius: 12px;
        margin-bottom: 18px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 10px;
    }
    .pn-banner h4 { margin: 0; font-size: 1.1rem; font-weight: 600; display: flex; align-items: center; gap: 10px; color: #ffffff !important; }
    .pn-banner h4 i { color: #ffffff !important; }
    .pn-kpi-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 14px; margin-bottom: 18px; }
    .pn-kpi-card {
        background: #fff;
        border-radius: 10px;
        padding: 14px 18px;
        display: flex;
        align-items: center;
        gap: 14px;
        box-shadow: 0 2px 6px rgba(0,0,0,0.06);
        border: 1px solid #e9ecef;
    }
    .pn-kpi-icon {
        width: 44px; height: 44px; border-radius: 10px;
        display: flex; align-items: center; justify-content: center;
        font-size: 1.2rem; color: #fff; flex-shrink: 0;
    }
    .pn-kpi-value { font-size: 1.45rem; font-weight: 700; color: #212529; line-height: 1.1; }
    .pn-kpi-label { font-size: 0.72rem; font-weight: 700; text-transform: uppercase; color: #6c757d; letter-spacing: 0.4px; }
    .pn-kpi-sub { font-size: 0.75rem; color: #6c757d; }
    .pn-filter-form { display: flex; flex-wrap: wrap; gap: 10px; align-items: flex-end; }
    .pn-filter-field { display: flex; flex-direction: column; min-width: 150px; flex: 1; }
    .pn-filter-label { font-size: 0.72rem; font-weight: 700; text-transform: uppercase; color: #495057; margin-bottom: 3px; }
    .pn-table th { background: #5c6670; color: #fff; font-size: 0.76rem; text-transform: uppercase; letter-spacing: 0.3px; white-space: nowrap; }
    .pn-table td { font-size: 0.84rem; vertical-align: middle; }
    .pn-cat-badge { font-size: 0.74rem; padding: 4px 9px; border-radius: 6px; font-weight: 600; display: inline-block; white-space: nowrap; }
    .cat-Correction { background: #fde8e8; color: #b91c1c; border: 1px solid #f8b4b4; }
    .cat-ProcessUpdate { background: #e0f2fe; color: #0369a1; border: 1px solid #bae6fd; }
    .cat-ClientRule { background: #f3e8ff; color: #6b21a8; border: 1px solid #d8b4fe; }
    .cat-MeetingNote { background: #dcfce7; color: #15803d; border: 1px solid #bbf7d0; }
    .pn-row-important { background-color: #fffbeb; }
    html body .sys-kpi-card.kpi-blue {
        background: linear-gradient(135deg, #eef2ff 0%, #e0e7ff 100%) !important;
        background-color: #eef2ff !important;
    }
    html body .sys-kpi-card.kpi-rose {
        background: linear-gradient(135deg, #fef2f2 0%, #fee2e2 100%) !important;
        background-color: #fef2f2 !important;
    }
    html body .sys-kpi-card.kpi-emerald {
        background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%) !important;
        background-color: #ecfdf5 !important;
    }
</style>

<div class="container-fluid px-4 py-3 pn-page">
    <div class="pn-banner">
        <h4>
            <i class="fas fa-bell"></i>
            <?= h($process_type) ?> Notifications &amp; Updates
            <?php if (!$can_edit): ?>
                <span class="badge bg-light text-dark ms-2" style="font-size:0.72rem;">View Only</span>
            <?php endif; ?>
        </h4>
        <div class="d-flex align-items-center gap-2">
            <?php if ($can_edit): ?>
                <button type="button" class="btn btn-success btn-sm" onclick="openAddModal()">
                    <i class="fas fa-plus me-1"></i> Add Notification / Update
                </button>
            <?php endif; ?>
            <a href="process_notifications.php?process=<?= urlencode($process_type) ?>" class="btn btn-light btn-sm">
                <i class="fas fa-sync-alt me-1"></i> Refresh
            </a>
        </div>
    </div>

    <?php if ($msg !== ''): ?>
        <div class="alert alert-<?= h($msg_type) ?> alert-dismissible fade show py-2" role="alert">
            <?= h($msg) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- KPI Cards -->
    <div class="sys-kpi-grid">
        <div class="sys-kpi-card kpi-blue">
            <div class="sys-kpi-icon"><i class="fas fa-bullhorn"></i></div>
            <div class="sys-kpi-body">
                <div class="sys-kpi-label">Total Updates</div>
                <div class="sys-kpi-value"><?= number_format($stat_total) ?></div>
                <div class="sys-kpi-sub"><?= h($process_type) ?> notifications</div>
            </div>
        </div>
        <div class="sys-kpi-card kpi-rose">
            <div class="sys-kpi-icon"><i class="fas fa-exclamation-circle"></i></div>
            <div class="sys-kpi-body">
                <div class="sys-kpi-label">Corrections / Rules</div>
                <div class="sys-kpi-value"><?= number_format($stat_corrections) ?></div>
                <div class="sys-kpi-sub">Process corrections &amp; rules</div>
            </div>
        </div>
        <div class="sys-kpi-card kpi-emerald">
            <div class="sys-kpi-icon"><i class="fas fa-calendar-day"></i></div>
            <div class="sys-kpi-body">
                <div class="sys-kpi-label">Today's Updates</div>
                <div class="sys-kpi-value"><?= number_format($stat_today) ?></div>
                <div class="sys-kpi-sub">Posted on <?= date('d-M-Y') ?></div>
            </div>
        </div>
    </div>

    <!-- Filters -->
    <div class="card mb-3 shadow-sm border-0">
        <div class="card-body py-2 px-3">
            <form method="GET" class="pn-filter-form">
                <input type="hidden" name="process" value="<?= h($process_type) ?>">
                <div class="pn-filter-field" style="flex:2;">
                    <label class="pn-filter-label">Search</label>
                    <input type="text" name="search" class="form-control form-control-sm" placeholder="Search Title / Description / Client..." value="<?= h($search) ?>">
                </div>
                <div class="pn-filter-field">
                    <label class="pn-filter-label">Category</label>
                    <select name="category" class="form-select form-select-sm">
                        <option value="">All Categories</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= h($cat) ?>" <?= $filter_category === $cat ? 'selected' : '' ?>><?= h($cat) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="pn-filter-field">
                    <label class="pn-filter-label">Client</label>
                    <select name="client" class="form-select form-select-sm">
                        <option value="">All Clients</option>
                        <option value="All Clients" <?= $filter_client === 'All Clients' ? 'selected' : '' ?>>All Clients (General)</option>
                        <?php foreach ($clients_list as $cl): ?>
                            <option value="<?= h($cl) ?>" <?= $filter_client === $cl ? 'selected' : '' ?>><?= h($cl) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="pn-filter-field" style="max-width:170px;">
                    <label class="pn-filter-label">Month</label>
                    <input type="month" name="month" class="form-control form-control-sm" value="<?= h($filter_month) ?>">
                </div>
                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm text-nowrap"><i class="fas fa-filter me-1"></i>Apply Filters</button>
                    <a href="process_notifications.php?process=<?= urlencode($process_type) ?>" class="btn btn-outline-secondary btn-sm text-nowrap"><i class="fas fa-undo me-1"></i>Reset</a>
                </div>
            </form>
        </div>
    </div>

    <!-- Table -->
    <div class="card shadow-sm border-0">
        <div class="card-body p-0">
            <div class="table-responsive" style="max-height: 68vh; overflow: auto;">
                <table class="table table-hover mb-0 pn-table">
                    <thead style="position: sticky; top: 0; z-index: 5;">
                        <tr>
                            <th>S.NO</th>
                            <th>DATE</th>
                            <th>CATEGORY</th>
                            <th>CLIENT NAME</th>
                            <th>TITLE / SUBJECT</th>
                            <th>DESCRIPTION / DETAILS</th>
                            <th>POSTED BY</th>
                            <?php if ($can_edit): ?>
                                <th class="text-center">ACTIONS</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($rows)): ?>
                            <tr>
                                <td colspan="<?= $can_edit ? 8 : 7 ?>" class="text-center text-muted py-4">
                                    No <?= h($process_type) ?> notifications or updates found.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php $sno = 1; foreach ($rows as $r):
                                $cat_cls = 'cat-' . str_replace(' ', '', $r['category']);
                                $is_imp = ($r['priority'] === 'Important');
                                $is_new = isset($newly_read_ids[(int)$r['id']]);
                            ?>
                                <tr class="<?= $is_imp ? 'pn-row-important' : '' ?>">
                                    <td class="fw-bold"><?= $sno++ ?></td>
                                    <td class="text-nowrap"><?= date('d-M-Y h:i A', strtotime($r['created_at'])) ?></td>
                                    <td><span class="pn-cat-badge <?= h($cat_cls) ?>"><?= h($r['category']) ?></span></td>
                                    <td class="fw-semibold"><?= h($r['client_name']) ?></td>
                                    <td>
                                        <span class="fw-semibold"><?= h($r['title']) ?></span>
                                        <?php if ($is_imp): ?>
                                            <span class="badge bg-warning text-dark ms-1">Important</span>
                                        <?php endif; ?>
                                        <?php if ($is_new): ?>
                                            <span class="badge bg-danger ms-1">NEW</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="white-space: pre-wrap; max-width: 420px;"><?= h($r['description']) ?></td>
                                    <td class="text-nowrap"><?= h($r['created_by_name']) ?></td>
                                    <?php if ($can_edit): ?>
                                        <td class="text-center text-nowrap">
                                            <button type="button" class="btn btn-sm btn-outline-primary me-1" title="Edit"
                                                    onclick="openEditModal(this)"
                                                    data-id="<?= (int)$r['id'] ?>"
                                                    data-category="<?= h($r['category']) ?>"
                                                    data-client="<?= h($r['client_name']) ?>"
                                                    data-title="<?= h($r['title']) ?>"
                                                    data-desc="<?= h($r['description']) ?>"
                                                    data-priority="<?= h($r['priority']) ?>">
                                                <i class="far fa-edit"></i>
                                            </button>
                                            <form method="POST" class="d-inline m-0" onsubmit="return confirm('Delete this notification?');">
                                                <input type="hidden" name="action" value="delete_notification">
                                                <input type="hidden" name="process_type" value="<?= h($process_type) ?>">
                                                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete">
                                                    <i class="fas fa-trash-alt"></i>
                                                </button>
                                            </form>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php if ($can_edit): ?>
<!-- Add / Edit Modal (TL & Sub TL Only) -->
<div class="modal fade" id="notifModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="action" id="notif_action" value="add_notification">
                <input type="hidden" name="process_type" value="<?= h($process_type) ?>">
                <input type="hidden" name="id" id="notif_id" value="">
                <div class="modal-header bg-dark text-white py-2">
                    <h6 class="modal-title mb-0" id="notifModalTitle"><i class="fas fa-bell me-2"></i>Add <?= h($process_type) ?> Notification / Update</h6>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small">Category <span class="text-danger">*</span></label>
                            <select name="category" id="notif_category" class="form-select form-select-sm" required>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= h($cat) ?>"><?= h($cat) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label fw-semibold small">Client Name</label>
                            <select name="client_name" id="notif_client" class="form-select form-select-sm">
                                <option value="All Clients">All Clients (General)</option>
                                <?php foreach ($clients_list as $cl): ?>
                                    <option value="<?= h($cl) ?>"><?= h($cl) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-semibold small">Priority</label>
                            <select name="priority" id="notif_priority" class="form-select form-select-sm">
                                <option value="Normal">Normal</option>
                                <option value="Important">Important (Pin Top)</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold small">Title / Subject <span class="text-danger">*</span></label>
                            <input type="text" name="title" id="notif_title" class="form-control form-control-sm" placeholder="Enter short title for correction or update..." required>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold small">Description / Details <span class="text-danger">*</span></label>
                            <textarea name="description" id="notif_desc" class="form-control form-control-sm" rows="4" placeholder="Enter full details, correction instructions, or meeting updates..." required></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm" id="notifSubmitBtn">Post Notification</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function openAddModal() {
    document.getElementById('notif_action').value = 'add_notification';
    document.getElementById('notif_id').value = '';
    document.getElementById('notifModalTitle').innerHTML = '<i class="fas fa-bell me-2"></i>Add <?= h($process_type) ?> Notification / Update';
    document.getElementById('notifSubmitBtn').textContent = 'Post Notification';
    document.getElementById('notif_category').value = 'Correction';
    document.getElementById('notif_client').value = 'All Clients';
    document.getElementById('notif_priority').value = 'Normal';
    document.getElementById('notif_title').value = '';
    document.getElementById('notif_desc').value = '';
    new bootstrap.Modal(document.getElementById('notifModal')).show();
}

function openEditModal(btn) {
    document.getElementById('notif_action').value = 'edit_notification';
    document.getElementById('notif_id').value = btn.getAttribute('data-id');
    document.getElementById('notifModalTitle').innerHTML = '<i class="fas fa-edit me-2"></i>Edit <?= h($process_type) ?> Notification / Update';
    document.getElementById('notifSubmitBtn').textContent = 'Update Notification';
    document.getElementById('notif_category').value = btn.getAttribute('data-category');
    document.getElementById('notif_client').value = btn.getAttribute('data-client');
    document.getElementById('notif_priority').value = btn.getAttribute('data-priority');
    document.getElementById('notif_title').value = btn.getAttribute('data-title');
    document.getElementById('notif_desc').value = btn.getAttribute('data-desc');
    new bootstrap.Modal(document.getElementById('notifModal')).show();
}
</script>
<?php endif; ?>

</body>
</html>
