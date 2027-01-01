<?php
require_once __DIR__ . '/wk_ts_layout.php';

if (isset($mysqli) && $mysqli instanceof mysqli) {
    $mysqli->query("CREATE TABLE IF NOT EXISTS `wk_ce_notifications` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `notif_date` DATE NOT NULL,
        `category` VARCHAR(60) NOT NULL DEFAULT 'Instruction',
        `pe_name` VARCHAR(100) NOT NULL DEFAULT '',
        `journal` VARCHAR(120) NOT NULL DEFAULT '',
        `title` VARCHAR(255) NOT NULL DEFAULT '',
        `details` TEXT NULL,
        `target_teams` VARCHAR(120) NOT NULL DEFAULT 'WK TS',
        `posted_by` VARCHAR(120) NOT NULL DEFAULT '',
        `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $chkTs = $mysqli->query("SELECT COUNT(*) AS cnt FROM `wk_ce_notifications` WHERE `target_teams` LIKE '%WK TS%'");
    $hasTsNotif = $chkTs && ($r = $chkTs->fetch_assoc()) && ((int)$r['cnt'] > 0);
    if (!$hasTsNotif) {
        $today = date('Y-m-d');
        $mysqli->query("INSERT INTO `wk_ce_notifications` (`notif_date`, `category`, `pe_name`, `journal`, `title`, `details`, `target_teams`, `posted_by`) VALUES
            ('{$today}', 'Guideline', 'Kavita', 'IJMY_AOP', 'WK-TS Typesetting Pagination Checklist', 'Verify Word Process, Image/Table placement, IDML styles, and Internal Crx checks before final upload.', 'WK TS', 'Team Lead')");
    }
}

$notifCategories = ['Client Instruction', 'Query Alert', 'Hold Notice', 'Urgent Deadline', 'Guideline', 'Process Update', 'Quality Feedback'];
$allTeams = ['WK CE', 'WK TS', 'WK AP'];
$postedByDefault = trim((string)($_SESSION['ename'] ?? ($_SESSION['employee_name'] ?? ($_SESSION['username'] ?? 'Team Lead'))));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($mysqli) && $mysqli instanceof mysqli) {
    $action = trim((string)($_POST['action'] ?? ''));
    $selfPage = basename($_SERVER['PHP_SELF'] ?? 'wk_ts_notifications.php');
    $redirectSelf = function (string $key, string $msg) use ($selfPage) {
        $url = $selfPage . '?' . $key . '=' . rawurlencode($msg);
        if (!headers_sent()) {
            header('Location: ' . $url);
            exit;
        }
        echo '<script>window.location.href=' . json_encode($url) . ';</script>';
        exit;
    };

    $collectTeams = function (): string {
        $sel = $_POST['target_teams'] ?? ['WK TS'];
        if (!is_array($sel)) $sel = [$sel];
        $clean = [];
        foreach ($sel as $t) {
            $t = trim((string)$t);
            if ($t !== '' && !in_array($t, $clean, true)) {
                $clean[] = $t;
            }
        }
        return !empty($clean) ? implode(', ', $clean) : 'WK TS';
    };

    if ($action === 'add_notification') {
        if (!$wk_ts_is_lead) $redirectSelf('err', 'Only Team Lead or Sub-TL can post notifications.');
        $nDate   = trim((string)($_POST['notif_date'] ?? date('Y-m-d'))) ?: date('Y-m-d');
        $cat     = trim((string)($_POST['category'] ?? 'Instruction'));
        $pe      = trim((string)($_POST['pe_name'] ?? ''));
        $journal = trim((string)($_POST['journal'] ?? ''));
        $title   = trim((string)($_POST['title'] ?? ''));
        $details = trim((string)($_POST['details'] ?? ''));
        $teams   = $collectTeams();

        if ($title === '') $redirectSelf('err', 'Notification title is required.');

        $stmt = $mysqli->prepare("INSERT INTO `wk_ce_notifications` (notif_date, category, pe_name, journal, title, details, target_teams, posted_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param('ssssssss', $nDate, $cat, $pe, $journal, $title, $details, $teams, $postedByDefault);
        $stmt->execute();
        $stmt->close();
        $redirectSelf('msg', 'Notification posted successfully.');
    }

    if ($action === 'edit_notification') {
        if (!$wk_ts_is_lead) $redirectSelf('err', 'Only Team Lead or Sub-TL can edit notifications.');
        $id      = (int)($_POST['id'] ?? 0);
        $nDate   = trim((string)($_POST['notif_date'] ?? date('Y-m-d'))) ?: date('Y-m-d');
        $cat     = trim((string)($_POST['category'] ?? 'Instruction'));
        $pe      = trim((string)($_POST['pe_name'] ?? ''));
        $journal = trim((string)($_POST['journal'] ?? ''));
        $title   = trim((string)($_POST['title'] ?? ''));
        $details = trim((string)($_POST['details'] ?? ''));
        $teams   = $collectTeams();

        if ($id <= 0 || $title === '') $redirectSelf('err', 'Valid ID and Title are required.');

        $stmt = $mysqli->prepare("UPDATE `wk_ce_notifications` SET notif_date=?, category=?, pe_name=?, journal=?, title=?, details=?, target_teams=? WHERE id=?");
        $stmt->bind_param('sssssssi', $nDate, $cat, $pe, $journal, $title, $details, $teams, $id);
        $stmt->execute();
        $stmt->close();
        $redirectSelf('msg', 'Notification updated.');
    }

    if ($action === 'delete_notification') {
        if (!$wk_ts_can_delete) $redirectSelf('err', 'Only Team Lead can delete notifications.');
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $stmt = $mysqli->prepare("DELETE FROM `wk_ce_notifications` WHERE id=?");
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $stmt->close();
        }
        $redirectSelf('msg', 'Notification deleted.');
    }
}

if (!empty($wk_ts_api_only)) {
    return;
}

$notifications = [];
$searchQ = trim((string)($_GET['search'] ?? ''));
$catFilter = trim((string)($_GET['category'] ?? ''));
if (isset($mysqli) && $mysqli instanceof mysqli) {
    $where = ["(`target_teams` LIKE '%WK TS%' OR `target_teams` = '' OR `target_teams` IS NULL)"];
    $params = [];
    $types = '';
    if ($searchQ !== '') {
        $where[] = "(`title` LIKE ? OR `details` LIKE ? OR `journal` LIKE ? OR `pe_name` LIKE ?)";
        $lk = '%' . $searchQ . '%';
        $params[] = $lk; $params[] = $lk; $params[] = $lk; $params[] = $lk;
        $types .= 'ssss';
    }
    if ($catFilter !== '') {
        $where[] = "`category` = ?";
        $params[] = $catFilter;
        $types .= 's';
    }
    $sql = "SELECT * FROM `wk_ce_notifications` WHERE " . implode(' AND ', $where) . " ORDER BY notif_date DESC, id DESC";
    $stmt = $mysqli->prepare($sql);
    if ($stmt) {
        if (!empty($params)) $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) $notifications[] = $r;
        $stmt->close();
    }
}

$selfPage = basename($_SERVER['PHP_SELF'] ?? 'wk_ts_notifications.php');
$flashMsg = trim((string)($_GET['msg'] ?? ''));
$flashErr = trim((string)($_GET['err'] ?? ''));
?>
<div class="wk-ts-header-bar">
    <div class="d-flex align-items-center gap-2">
        <h4><i class="fas fa-bell me-2"></i>TS Notification</h4>
        <span class="badge <?= $wk_ts_role_badge_cls ?>"><?= wk_ts_h($wk_ts_role_badge) ?> View</span>
    </div>
    <?php if ($wk_ts_is_lead): ?>
        <button type="button" class="btn btn-light btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#addTsNotifModal">
            <i class="fas fa-plus me-1 text-primary"></i> Add Notification
        </button>
    <?php endif; ?>
</div>

<?php if ($flashMsg !== ''): ?>
    <div class="alert alert-success alert-dismissible fade show py-2 small" role="alert">
        <i class="fas fa-check-circle me-1"></i><?= wk_ts_h($flashMsg) ?>
        <button type="button" class="btn-close py-2" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>
<?php if ($flashErr !== ''): ?>
    <div class="alert alert-danger alert-dismissible fade show py-2 small" role="alert">
        <i class="fas fa-exclamation-triangle me-1"></i><?= wk_ts_h($flashErr) ?>
        <button type="button" class="btn-close py-2" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<div class="card border-0 shadow-sm mb-3">
    <div class="card-body py-2">
        <form method="GET" action="<?= wk_ts_h($selfPage) ?>" class="row g-2 align-items-end">
            <div class="col-md-5">
                <label class="form-label small fw-semibold mb-1">Search</label>
                <input type="text" name="search" class="form-control form-control-sm" value="<?= wk_ts_h($searchQ) ?>" placeholder="Title, details, journal, PE name...">
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold mb-1">Category</label>
                <select name="category" class="form-select form-select-sm">
                    <option value="">All Categories</option>
                    <?php foreach ($notifCategories as $c): ?>
                        <option value="<?= wk_ts_h($c) ?>" <?= ($catFilter === $c) ? 'selected' : '' ?>><?= wk_ts_h($c) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm flex-fill"><i class="fas fa-filter me-1"></i> Filter</button>
                <a href="<?= wk_ts_h($selfPage) ?>" class="btn btn-outline-secondary btn-sm flex-fill"><i class="fas fa-undo me-1"></i> Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="wk-table-card">
    <div class="table-responsive">
        <table class="table table-bordered table-hover wk-table mb-0" style="font-size: 12px;">
            <thead>
                <tr>
                    <th>S.No</th>
                    <th>Date</th>
                    <th>Category</th>
                    <th>WK PE</th>
                    <th>Journal</th>
                    <th>Title</th>
                    <th>Details</th>
                    <th>Target Teams</th>
                    <th>Posted By</th>
                    <?php if ($wk_ts_is_lead): ?><th>Actions</th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($notifications)): ?>
                    <tr><td colspan="<?= $wk_ts_is_lead ? 10 : 9 ?>" class="text-center text-muted py-4">No WK-TS notifications found.</td></tr>
                <?php endif; ?>
                <?php foreach ($notifications as $idx => $n):
                    $catCls = ($n['category'] === 'Urgent Deadline' || $n['category'] === 'Query Alert') ? 'bg-danger' : (($n['category'] === 'Hold Notice') ? 'bg-warning text-dark' : 'bg-info text-dark');
                ?>
                    <tr>
                        <td class="fw-bold"><?= $idx + 1 ?></td>
                        <td class="text-nowrap"><?= wk_ts_h(wk_ts_fmt_date($n['notif_date'])) ?></td>
                        <td><span class="badge <?= $catCls ?>"><?= wk_ts_h($n['category']) ?></span></td>
                        <td><?= wk_ts_h($n['pe_name'] ?: '—') ?></td>
                        <td class="fw-semibold"><?= wk_ts_h($n['journal'] ?: '—') ?></td>
                        <td class="text-start fw-bold"><?= wk_ts_h($n['title']) ?></td>
                        <td class="text-start" style="min-width:240px;white-space:normal;"><?= nl2br(wk_ts_h($n['details'] ?? '')) ?></td>
                        <td>
                            <?php foreach (array_filter(array_map('trim', explode(',', (string)$n['target_teams']))) as $tm): ?>
                                <span class="badge bg-secondary me-1"><?= wk_ts_h($tm) ?></span>
                            <?php endforeach; ?>
                        </td>
                        <td><?= wk_ts_h($n['posted_by'] ?: '—') ?></td>
                        <?php if ($wk_ts_is_lead): ?>
                        <td class="text-nowrap">
                            <button type="button" class="btn btn-outline-primary btn-sm py-0 px-2"
                                    onclick='openEditTsNotifModal(<?= json_encode($n) ?>)' title="Edit">
                                <i class="fas fa-edit"></i>
                            </button>
                            <?php if ($wk_ts_can_delete): ?>
                            <form method="POST" action="<?= wk_ts_h($selfPage) ?>" class="d-inline" onsubmit="return confirm('Delete this notification?');">
                                <input type="hidden" name="action" value="delete_notification">
                                <input type="hidden" name="id" value="<?= (int)$n['id'] ?>">
                                <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2" title="Delete (TL Only)">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </form>
                            <?php endif; ?>
                        </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
</div>

<?php if ($wk_ts_is_lead): ?>
<!-- Add Notification Modal -->
<div class="modal fade" id="addTsNotifModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form method="POST" action="<?= wk_ts_h($selfPage) ?>" class="modal-content">
            <input type="hidden" name="action" value="add_notification">
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title"><i class="fas fa-bell me-2"></i>Add WK-TS Notification</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-2">
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Date</label>
                        <input type="date" name="notif_date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Category</label>
                        <select name="category" class="form-select form-select-sm">
                            <?php foreach ($notifCategories as $c): ?>
                                <option value="<?= wk_ts_h($c) ?>"><?= wk_ts_h($c) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">WK PE</label>
                        <input type="text" name="pe_name" class="form-control form-control-sm" placeholder="e.g. Kavita">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Journal</label>
                        <input type="text" name="journal" class="form-control form-control-sm" placeholder="e.g. IJMY_AOP">
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Title <span class="text-danger">*</span></label>
                        <input type="text" name="title" class="form-control form-control-sm" required placeholder="Notification subject...">
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Details / Instructions</label>
                        <textarea name="details" rows="3" class="form-control form-control-sm" placeholder="Full instruction details..."></textarea>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold d-block">Target Teams</label>
                        <div class="d-flex gap-3">
                            <?php foreach ($allTeams as $tm): ?>
                                <label class="form-check-label small">
                                    <input type="checkbox" class="form-check-input me-1" name="target_teams[]" value="<?= wk_ts_h($tm) ?>" <?= ($tm === 'WK TS') ? 'checked' : '' ?>>
                                    <?= wk_ts_h($tm) ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-paper-plane me-1"></i> Post Notification</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Notification Modal -->
<div class="modal fade" id="editTsNotifModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form method="POST" action="<?= wk_ts_h($selfPage) ?>" class="modal-content">
            <input type="hidden" name="action" value="edit_notification">
            <input type="hidden" name="id" id="editTsNotifId">
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title"><i class="fas fa-edit me-2"></i>Edit Notification</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-2">
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Date</label>
                        <input type="date" name="notif_date" id="editTsNotifDate" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Category</label>
                        <select name="category" id="editTsNotifCat" class="form-select form-select-sm">
                            <?php foreach ($notifCategories as $c): ?>
                                <option value="<?= wk_ts_h($c) ?>"><?= wk_ts_h($c) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">WK PE</label>
                        <input type="text" name="pe_name" id="editTsNotifPe" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Journal</label>
                        <input type="text" name="journal" id="editTsNotifJr" class="form-control form-control-sm">
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Title <span class="text-danger">*</span></label>
                        <input type="text" name="title" id="editTsNotifTitle" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Details / Instructions</label>
                        <textarea name="details" id="editTsNotifDetails" rows="3" class="form-control form-control-sm"></textarea>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold d-block">Target Teams</label>
                        <div class="d-flex gap-3" id="editTsNotifTeams">
                            <?php foreach ($allTeams as $tm): ?>
                                <label class="form-check-label small">
                                    <input type="checkbox" class="form-check-input me-1" name="target_teams[]" value="<?= wk_ts_h($tm) ?>">
                                    <?= wk_ts_h($tm) ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                <button type="submit" class="btn btn-success btn-sm"><i class="fas fa-save me-1"></i> Save Changes</button>
            </div>
        </form>
    </div>
</div>

<script>
function openEditTsNotifModal(n) {
    document.getElementById('editTsNotifId').value = n.id || '';
    document.getElementById('editTsNotifDate').value = n.notif_date || '';
    document.getElementById('editTsNotifCat').value = n.category || '';
    document.getElementById('editTsNotifPe').value = n.pe_name || '';
    document.getElementById('editTsNotifJr').value = n.journal || '';
    document.getElementById('editTsNotifTitle').value = n.title || '';
    document.getElementById('editTsNotifDetails').value = n.details || '';
    const teams = String(n.target_teams || '').split(',').map(s => s.trim());
    document.querySelectorAll('#editTsNotifTeams input[type="checkbox"]').forEach(cb => {
        cb.checked = teams.includes(cb.value);
    });
    if (window.bootstrap && bootstrap.Modal) {
        new bootstrap.Modal(document.getElementById('editTsNotifModal')).show();
    }
}
</script>
<?php endif; ?>
