<?php
require __DIR__ . '/wk_ce_layout.php';

$wk_notif_teams = ['WK CE', 'WK TS', 'WK AP'];
$wk_notif_flash_msg  = '';
$wk_notif_flash_type = 'success';

$postedByDefault = trim((string)($_SESSION['employee_name'] ?? ($_SESSION['username'] ?? 'Team Lead')));

if (isset($mysqli) && $mysqli instanceof mysqli) {
    $mysqli->query("CREATE TABLE IF NOT EXISTS `wk_ce_notifications` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `notif_date` VARCHAR(20) NOT NULL DEFAULT '',
        `category` VARCHAR(50) NOT NULL DEFAULT 'Instruction',
        `pe_name` VARCHAR(100) NOT NULL DEFAULT '',
        `journal` VARCHAR(150) NOT NULL DEFAULT '',
        `title` VARCHAR(255) NOT NULL DEFAULT '',
        `details` TEXT,
        `target_teams` VARCHAR(100) NOT NULL DEFAULT 'WK CE',
        `posted_by` VARCHAR(100) NOT NULL DEFAULT '',
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $cntRes = $mysqli->query("SELECT COUNT(*) AS cnt FROM `wk_ce_notifications`");
    if ($cntRes && ($cntRow = $cntRes->fetch_assoc()) && (int)$cntRow['cnt'] === 0) {
        $seed = $mysqli->prepare("INSERT INTO `wk_ce_notifications` (`notif_date`, `category`, `pe_name`, `journal`, `title`, `details`, `target_teams`, `posted_by`) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        if ($seed) {
            $d1 = '2026-12-12'; $c1 = 'Instruction'; $p1 = 'Mubeen'; $j1 = 'IJA'; $t1 = 'Fw: Content of the manuscripts';
            $det1 = "1) Square brackets should be outside followed by round brackets inside if two or more brackets are to be inserted in the same context.\n2) Ensure to write 'Author contributions' and not 'Authors contributions' or 'Author Contributions'\n3) ORCID and not ORCIDS\n4) large language models (LLMs)";
            $tm1 = 'WK CE'; $pb1 = 'Shanthi';
            $seed->bind_param("ssssssss", $d1, $c1, $p1, $j1, $t1, $det1, $tm1, $pb1);
            $seed->execute();

            $d2 = '2026-05-12'; $c2 = 'New Journal'; $p2 = 'Nikita'; $j2 = 'JCBS'; $t2 = 'JCBS: Journal of Clinical and Biomedical Sciences';
            $det2 = "Language Style: American English\nAffiliation Numbering: Start from 0\nPubcode: JCBS\nJournal Abbreviation (HTC Section): J Clin Biomed Sci\nAdditional Editing Instructions: Follow standard format instructions\nReference Style: ICMJE [Medknow Standard Style] – citations in text: superscript, square brackets, after punctuation marks. Medknow Standard Style is highly recommended.";
            $tm2 = 'WK CE'; $pb2 = 'Shanthi';
            $seed->bind_param("ssssssss", $d2, $c2, $p2, $j2, $t2, $det2, $tm2, $pb2);
            $seed->execute();
            $seed->close();
        }
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $act = $_POST['wk_action'] ?? '';
        if ($act === 'add_notification' || $act === 'edit_notification') {
            $notif_date = trim($_POST['notif_date'] ?? date('Y-m-d'));
            $category   = trim($_POST['category'] ?? 'Instruction');
            $pe_name    = trim($_POST['pe_name'] ?? '');
            $journal    = trim($_POST['journal'] ?? '');
            $title      = trim($_POST['title'] ?? '');
            $details    = trim($_POST['details'] ?? '');

            $rawTeams = $_POST['target_teams'] ?? [];
            if (!is_array($rawTeams)) $rawTeams = [$rawTeams];
            $cleanTeams = array_values(array_intersect($wk_notif_teams, array_map('trim', $rawTeams)));
            if (empty($cleanTeams)) {
                $cleanTeams = ['WK CE'];
            }
            $target_teams = implode(',', $cleanTeams);

            if ($act === 'add_notification') {
                $stmt = $mysqli->prepare("INSERT INTO `wk_ce_notifications` (`notif_date`, `category`, `pe_name`, `journal`, `title`, `details`, `target_teams`, `posted_by`) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                if ($stmt) {
                    $stmt->bind_param("ssssssss", $notif_date, $category, $pe_name, $journal, $title, $details, $target_teams, $postedByDefault);
                    if ($stmt->execute()) {
                        $wk_notif_flash_msg = 'Notification added successfully.';
                    }
                    $stmt->close();
                }
            } else {
                $nid = (int)($_POST['notif_id'] ?? 0);
                if ($nid > 0) {
                    $stmt = $mysqli->prepare("UPDATE `wk_ce_notifications` SET `notif_date`=?, `category`=?, `pe_name`=?, `journal`=?, `title`=?, `details`=?, `target_teams`=? WHERE `id`=?");
                    if ($stmt) {
                        $stmt->bind_param("sssssssi", $notif_date, $category, $pe_name, $journal, $title, $details, $target_teams, $nid);
                        if ($stmt->execute()) {
                            $wk_notif_flash_msg = 'Notification updated successfully.';
                        }
                        $stmt->close();
                    }
                }
            }
        } elseif ($act === 'delete_notification') {
            $nid = (int)($_POST['notif_id'] ?? 0);
            if ($nid > 0) {
                $stmt = $mysqli->prepare("DELETE FROM `wk_ce_notifications` WHERE `id` = ?");
                if ($stmt) {
                    $stmt->bind_param("i", $nid);
                    if ($stmt->execute()) {
                        $wk_notif_flash_msg = 'Notification deleted.';
                    }
                    $stmt->close();
                }
            }
        }
    }
}

$notifications = [];
if (isset($mysqli) && $mysqli instanceof mysqli) {
    // TL sees all CE notifications (including ones shared with WK TS / WK AP);
    // WK CE team members only see notifications targeted to WK CE.
    $whereSql = !empty($wk_ce_is_tl) ? '1=1' : "FIND_IN_SET('WK CE', `target_teams`) > 0";
    $res = $mysqli->query("SELECT * FROM `wk_ce_notifications` WHERE {$whereSql} ORDER BY `id` DESC");
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $notifications[] = $r;
        }
    }
}
?>
    <div class="wk-ce-header-bar">
        <h4><i class="fas fa-bell me-2"></i>CE Notification</h4>
        <button type="button" class="btn btn-success btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#addNotificationModal">
            <i class="fas fa-plus me-1"></i> Add Notification
        </button>
    </div>

    <?php if ($wk_notif_flash_msg !== ''): ?>
        <div class="alert alert-<?= wk_h($wk_notif_flash_type) ?> alert-dismissible fade show py-2 small" role="alert">
            <?= wk_h($wk_notif_flash_msg) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="wk-table-card">
        <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle mb-0 wk-table">
                <thead>
                    <tr>
                        <th>S.No</th>
                        <th>Date</th>
                        <th>Category</th>
                        <th>PE Name</th>
                        <th>Journal</th>
                        <th>Title / Subject</th>
                        <th style="min-width: 340px;">Description / Details</th>
                        <th>Target Teams</th>
                        <th>Posted By</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($notifications)): ?>
                        <tr><td colspan="10" class="text-center text-muted py-4">No notifications found.</td></tr>
                    <?php else: ?>
                        <?php $sno = 1; foreach ($notifications as $n):
                            $teamsList = array_filter(array_map('trim', explode(',', (string)($n['target_teams'] ?? 'WK CE'))));
                            if (empty($teamsList)) $teamsList = ['WK CE'];
                        ?>
                            <tr>
                                <td><?= $sno++ ?></td>
                                <td class="text-nowrap"><?= wk_h($n['notif_date']) ?></td>
                                <td>
                                    <span class="badge <?= $n['category'] === 'Instruction' ? 'bg-primary' : 'bg-info text-dark' ?>">
                                        <?= wk_h($n['category']) ?>
                                    </span>
                                </td>
                                <td><?= wk_h($n['pe_name']) ?></td>
                                <td class="fw-bold text-primary"><?= wk_h($n['journal']) ?></td>
                                <td class="text-start fw-semibold"><?= wk_h($n['title']) ?></td>
                                <td class="text-start" style="white-space: pre-line; font-size: 0.78rem;"><?= wk_h($n['details']) ?></td>
                                <td class="text-nowrap">
                                    <?php foreach ($teamsList as $tm):
                                        $tmBadge = ($tm === 'WK CE') ? 'bg-success' : (($tm === 'WK TS') ? 'bg-warning text-dark' : 'bg-secondary');
                                    ?>
                                        <span class="badge <?= $tmBadge ?> me-1"><?= wk_h($tm) ?></span>
                                    <?php endforeach; ?>
                                </td>
                                <td><?= wk_h($n['posted_by']) ?></td>
                                <td class="text-nowrap">
                                    <button type="button"
                                        class="btn btn-sm btn-warning wk-edit-notif-btn"
                                        title="Edit"
                                        data-id="<?= (int)$n['id'] ?>"
                                        data-date="<?= wk_h($n['notif_date']) ?>"
                                        data-category="<?= wk_h($n['category']) ?>"
                                        data-pe="<?= wk_h($n['pe_name']) ?>"
                                        data-journal="<?= wk_h($n['journal']) ?>"
                                        data-title="<?= wk_h($n['title']) ?>"
                                        data-details="<?= wk_h($n['details']) ?>"
                                        data-teams="<?= wk_h($n['target_teams']) ?>"
                                        data-bs-toggle="modal"
                                        data-bs-target="#editNotificationModal">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <form method="POST" action="" class="d-inline" onsubmit="return confirm('Delete this notification?');">
                                        <input type="hidden" name="wk_action" value="delete_notification">
                                        <input type="hidden" name="notif_id" value="<?= (int)$n['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-danger" title="Delete"><i class="fas fa-trash"></i></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Add Notification Modal -->
<div class="modal fade" id="addNotificationModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="">
                <input type="hidden" name="wk_action" value="add_notification">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title"><i class="fas fa-bell me-2"></i>Add CE Notification</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-2">
                        <div class="col-md-4"><label class="form-label small fw-semibold">Date</label><input type="date" name="notif_date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>" required></div>
                        <div class="col-md-4"><label class="form-label small fw-semibold">Category</label><select name="category" class="form-select form-select-sm"><option value="Instruction">Instruction</option><option value="New Journal">New Journal</option></select></div>
                        <div class="col-md-4"><label class="form-label small fw-semibold">PE Name</label><input type="text" name="pe_name" class="form-control form-control-sm"></div>
                        <div class="col-md-4"><label class="form-label small fw-semibold">Journal</label><input type="text" name="journal" class="form-control form-control-sm"></div>
                        <div class="col-md-8"><label class="form-label small fw-semibold">Title / Subject</label><input type="text" name="title" class="form-control form-control-sm" required></div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold d-block mb-1">Show Notification To (Target Teams)</label>
                            <div class="d-flex flex-wrap gap-3">
                                <?php foreach ($wk_notif_teams as $idx => $tm): ?>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="target_teams[]" value="<?= wk_h($tm) ?>" id="addTeam_<?= $idx ?>" <?= $tm === 'WK CE' ? 'checked' : '' ?>>
                                        <label class="form-check-label small fw-semibold" for="addTeam_<?= $idx ?>"><?= wk_h($tm) ?></label>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <div class="col-12"><label class="form-label small fw-semibold">Description / Details</label><textarea name="details" class="form-control form-control-sm" rows="4"></textarea></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-success btn-sm">Save Notification</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Notification Modal -->
<div class="modal fade" id="editNotificationModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="">
                <input type="hidden" name="wk_action" value="edit_notification">
                <input type="hidden" name="notif_id" id="editNotifId" value="">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title"><i class="fas fa-edit me-2"></i>Edit CE Notification</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-2">
                        <div class="col-md-4"><label class="form-label small fw-semibold">Date</label><input type="date" name="notif_date" id="editNotifDate" class="form-control form-control-sm" required></div>
                        <div class="col-md-4"><label class="form-label small fw-semibold">Category</label><select name="category" id="editNotifCategory" class="form-select form-select-sm"><option value="Instruction">Instruction</option><option value="New Journal">New Journal</option></select></div>
                        <div class="col-md-4"><label class="form-label small fw-semibold">PE Name</label><input type="text" name="pe_name" id="editNotifPe" class="form-control form-control-sm"></div>
                        <div class="col-md-4"><label class="form-label small fw-semibold">Journal</label><input type="text" name="journal" id="editNotifJournal" class="form-control form-control-sm"></div>
                        <div class="col-md-8"><label class="form-label small fw-semibold">Title / Subject</label><input type="text" name="title" id="editNotifTitle" class="form-control form-control-sm" required></div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold d-block mb-1">Show Notification To (Target Teams)</label>
                            <div class="d-flex flex-wrap gap-3">
                                <?php foreach ($wk_notif_teams as $idx => $tm): ?>
                                    <div class="form-check">
                                        <input class="form-check-input wk-edit-team-chk" type="checkbox" name="target_teams[]" value="<?= wk_h($tm) ?>" id="editTeam_<?= $idx ?>">
                                        <label class="form-check-label small fw-semibold" for="editTeam_<?= $idx ?>"><?= wk_h($tm) ?></label>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <div class="col-12"><label class="form-label small fw-semibold">Description / Details</label><textarea name="details" id="editNotifDetails" class="form-control form-control-sm" rows="4"></textarea></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-primary btn-sm">Update Notification</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.wk-edit-notif-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('editNotifId').value       = this.dataset.id || '';
            document.getElementById('editNotifDate').value     = this.dataset.date || '';
            document.getElementById('editNotifCategory').value = this.dataset.category || 'Instruction';
            document.getElementById('editNotifPe').value       = this.dataset.pe || '';
            document.getElementById('editNotifJournal').value  = this.dataset.journal || '';
            document.getElementById('editNotifTitle').value    = this.dataset.title || '';
            document.getElementById('editNotifDetails').value  = this.dataset.details || '';

            var teams = (this.dataset.teams || 'WK CE').split(',').map(function (t) { return t.trim(); });
            document.querySelectorAll('.wk-edit-team-chk').forEach(function (chk) {
                chk.checked = teams.indexOf(chk.value) !== -1;
            });
        });
    });
});
</script>
</body>
</html>
