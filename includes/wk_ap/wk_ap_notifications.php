<?php
/**
 * AP Notification. Shares the CE/TS table wk_ce_notifications: a notice appears here when
 * its target teams include "WK AP". The TL and Sub TL can add, and change their own.
 */
require_once __DIR__ . '/wk_ap_layout.php';

function wk_ap_notifications() {
    global $mysqli;
    if (!($role = wk_ap_require())) return;
    $lead = $role !== 'exec';
    $user = (string)($_SESSION['username'] ?? '');
    $teams = ['WK AP', 'WK CE', 'WK TS'];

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

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!$lead) wk_ap_redirect(['msg' => 'Only the TL or Sub TL can do that.', 'err' => 1]);
        $act = $_POST['wk_action'] ?? '';
        $id = (int)($_POST['notif_id'] ?? 0);
        $msg = 'Nothing was changed.';
        $err = 1;
        if ($act === 'delete') {
            $stmt = wk_ap_run($mysqli, "DELETE FROM `wk_ce_notifications` WHERE `id`=? AND `posted_by`=?", [$id, $user]);
            if ($stmt->affected_rows > 0) [$msg, $err] = ['Notification deleted.', 0];
            $stmt->close();
        } elseif ($act === 'save') {
            $targets = array_intersect($teams, (array)($_POST['target_teams'] ?? []));
            $data = [];
            foreach (['notif_date', 'category', 'pe_name', 'journal', 'title', 'details'] as $k) {
                $data[$k] = trim((string)($_POST[$k] ?? ''));
            }
            $data['target_teams'] = implode(',', in_array('WK AP', $targets, true) ? $targets : array_merge(['WK AP'], $targets));
            if ($data['title'] === '') {
                $msg = 'Title is required.';
            } elseif ($id > 0) {
                if (wk_ap_all($mysqli, "SELECT 1 FROM `wk_ce_notifications` WHERE `id`=? AND `posted_by`=?", [$id, $user])) {
                    $set = implode(',', array_map(fn($k) => "`$k`=?", array_keys($data)));
                    wk_ap_run($mysqli, "UPDATE `wk_ce_notifications` SET $set WHERE `id`=?", array_merge(array_values($data), [$id]))->close();
                    [$msg, $err] = ['Notification updated.', 0];
                }
            } else {
                wk_ap_insert($mysqli, $data + ['posted_by' => $user], 'wk_ce_notifications');
                [$msg, $err] = ['Notification added.', 0];
            }
        }
        wk_ap_redirect(['msg' => $msg, 'err' => $err]);
    }

    $rows = wk_ap_all($mysqli, "SELECT * FROM `wk_ce_notifications` WHERE FIND_IN_SET('WK AP', `target_teams`) > 0 ORDER BY `id` DESC");

    $add = $lead ? '<button type="button" class="btn btn-success btn-sm fw-semibold wk-ap-notif" data-bs-toggle="modal" data-bs-target="#wkApNotif" data-row="{}"><i class="fas fa-plus me-1"></i> Add Notification</button>' : '';
    wk_ap_header('AP Notification', 'fa-bell', $add);
    ?>
    <div class="wk-ap-card"><div class="table-responsive" style="max-height:70vh;">
        <table class="table table-bordered table-hover align-middle mb-0 wk-ap-table">
            <thead><tr><th>S.No</th><th>Date</th><th>Category</th><th>PE Name</th><th>Journal</th><th>Title / Subject</th><th>Description / Details</th><th>Target Teams</th><th>Posted By</th><?php if ($lead): ?><th>Actions</th><?php endif; ?></tr></thead>
            <tbody>
            <?php if (!$rows): ?><tr><td colspan="10" class="text-muted py-3">No notifications found.</td></tr><?php endif; ?>
            <?php foreach ($rows as $i => $n): ?>
                <tr>
                    <td><?= $i + 1 ?></td>
                    <td><?= wk_ap_h(wk_ap_dmy($n['notif_date'])) ?></td>
                    <td><?= wk_ap_h($n['category']) ?></td>
                    <td><?= wk_ap_h($n['pe_name']) ?></td>
                    <td><?= wk_ap_h($n['journal']) ?></td>
                    <td style="white-space:normal;"><?= wk_ap_h($n['title']) ?></td>
                    <td style="white-space:pre-line;text-align:left;min-width:320px;"><?= wk_ap_h($n['details']) ?></td>
                    <td><?= wk_ap_h(str_replace(',', ', ', $n['target_teams'])) ?></td>
                    <td><?= wk_ap_h($n['posted_by']) ?></td>
                    <?php if ($lead): ?>
                        <td>
                            <?php if ($n['posted_by'] === $user): ?>
                                <button type="button" class="btn btn-outline-primary btn-sm py-0 px-2 wk-ap-notif" data-bs-toggle="modal" data-bs-target="#wkApNotif" data-row="<?= wk_ap_h(json_encode($n)) ?>" title="Edit"><i class="fas fa-pen"></i></button>
                                <form method="POST" action="" class="d-inline" onsubmit="return confirm('Delete this notification?');">
                                    <input type="hidden" name="wk_action" value="delete"><input type="hidden" name="notif_id" value="<?= (int)$n['id'] ?>">
                                    <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2" title="Delete"><i class="fas fa-trash"></i></button>
                                </form>
                            <?php endif; ?>
                        </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div></div>
</div>
<?php if ($lead): ?>
<div class="modal fade" id="wkApNotif" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-centered"><div class="modal-content">
    <form method="POST" action="">
        <input type="hidden" name="wk_action" value="save"><input type="hidden" name="notif_id" value="">
        <div class="modal-header bg-dark text-white"><h5 class="modal-title"><i class="fas fa-bell me-2"></i>AP Notification</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
        <div class="modal-body"><div class="row g-2">
            <div class="col-md-3"><label class="form-label small fw-semibold mb-1">Date</label><input type="date" name="notif_date" class="form-control form-control-sm"></div>
            <div class="col-md-3"><label class="form-label small fw-semibold mb-1">Category</label><input type="text" name="category" class="form-control form-control-sm"></div>
            <div class="col-md-3"><label class="form-label small fw-semibold mb-1">PE Name</label><input type="text" name="pe_name" class="form-control form-control-sm"></div>
            <div class="col-md-3"><label class="form-label small fw-semibold mb-1">Journal</label><input type="text" name="journal" class="form-control form-control-sm"></div>
            <div class="col-12"><label class="form-label small fw-semibold mb-1">Title / Subject</label><input type="text" name="title" class="form-control form-control-sm" required></div>
            <div class="col-12"><label class="form-label small fw-semibold mb-1">Description / Details</label><textarea name="details" rows="5" class="form-control form-control-sm"></textarea></div>
            <div class="col-12">
                <?php foreach ($teams as $t): ?>
                    <label class="form-check form-check-inline small"><input type="checkbox" class="form-check-input" name="target_teams[]" value="<?= $t ?>" <?= $t === 'WK AP' ? 'checked disabled' : '' ?>> <?= $t ?></label>
                <?php endforeach; ?>
            </div>
        </div></div>
        <div class="modal-footer"><button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button><button type="submit" class="btn btn-primary btn-sm">Save</button></div>
    </form>
</div></div></div>
<script>
document.querySelectorAll('.wk-ap-notif').forEach(function (btn) {
    btn.addEventListener('click', function () {
        var row = JSON.parse(this.getAttribute('data-row'));
        var form = document.querySelector('#wkApNotif form');
        var teams = (row.target_teams || 'WK AP').split(',');
        form.notif_id.value = row.id || '';
        form.notif_date.value = row.notif_date || <?= json_encode(wk_ap_today()) ?>;
        form.category.value = row.category || 'Instruction';
        ['pe_name', 'journal', 'title', 'details'].forEach(function (k) { form.elements[k].value = row[k] || ''; });
        form.querySelectorAll('input[name="target_teams[]"]').forEach(function (c) { c.checked = teams.indexOf(c.value) !== -1; });
    });
});
</script>
<?php endif;
}
