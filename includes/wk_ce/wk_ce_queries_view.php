<?php
require __DIR__ . '/wk_ce_layout.php';

$stage_cols = [
    ['label' => 'REF Assignment',     'count_label' => 'REF Count',         'emp_col' => 'emp', 'cnt_col' => 'ref_cnt'],
    ['label' => 'Table Assignment',   'count_label' => 'Table Count',       'emp_col' => 'emp', 'cnt_col' => 'tbl_cnt'],
    ['label' => 'FM Assignment',      'count_label' => 'FM Count',          'emp_col' => 'emp', 'cnt_col' => 'fm_cnt'],
    ['label' => 'Content Assignment', 'count_label' => 'Content Word Count','emp_col' => 'emp', 'cnt_col' => 'content_wc'],
    ['label' => 'CE Assignment',      'count_label' => 'CE Word Count',     'emp_col' => 'emp', 'cnt_col' => 'ce_wc'],
    ['label' => 'FQA Assignment',     'count_label' => 'FQA Count',         'emp_col' => 'emp', 'cnt_col' => 'fqa_cnt'],
    ['label' => 'LE Assignment',      'count_label' => 'LE Word Count',     'emp_col' => 'emp', 'cnt_col' => 'le_wc'],
    ['label' => 'LE FQA',             'count_label' => 'LE FQA Word Count', 'emp_col' => 'emp', 'cnt_col' => 'le_fqa_wc'],
];

$q_flash_msg  = '';
$q_flash_type = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($mysqli) && $mysqli instanceof mysqli) {
    $act = $_POST['wk_action'] ?? '';
    if ($act === 'move_to_process') {
        $jid     = (int)($_POST['job_id'] ?? 0);
        $remarks = trim($_POST['remarks'] ?? '');
        $notes   = trim($_POST['notes'] ?? '');

        if ($jid > 0) {
            $curStmt = $mysqli->prepare("SELECT notes_file FROM `wk_ce_jobs` WHERE `id` = ?");
            $existingFile = '';
            if ($curStmt) {
                $curStmt->bind_param("i", $jid);
                $curStmt->execute();
                $curRow = $curStmt->get_result()->fetch_assoc();
                $existingFile = trim((string)($curRow['notes_file'] ?? ''));
                $curStmt->close();
            }

            $newFile = !empty($_FILES['notes_file']) ? wk_handle_note_upload($_FILES['notes_file']) : '';
            $finalFile = $newFile !== '' ? $newFile : $existingFile;

            $allowedRemarks = ['Query Resolved', 'Hold Released'];
            if (!in_array($remarks, $allowedRemarks, true)) {
                $q_flash_msg  = 'Please select "Query Resolved" or "Hold Released" in Remarks before moving back to CE Process.';
                $q_flash_type = 'danger';
            } elseif ($finalFile === '') {
                $q_flash_msg  = 'Please attach the mail/resolution file before moving back to CE Process.';
                $q_flash_type = 'danger';
            } else {
                $upd = $mysqli->prepare("UPDATE `wk_ce_jobs` SET `is_query` = 0, `remarks` = ?, `notes` = ?, `notes_file` = ? WHERE `id` = ?");
                if ($upd) {
                    $upd->bind_param("sssi", $remarks, $notes, $finalFile, $jid);
                    if ($upd->execute()) {
                        $q_flash_msg = 'Job moved back to CE Process sheet.';
                    }
                    $upd->close();
                }
            }
        }
    }
}

// Filters
$fSearch   = trim($_GET['search'] ?? '');
$fRemarks  = trim($_GET['remarks'] ?? '');
$fFromDate = trim($_GET['from_date'] ?? '');
$fToDate   = trim($_GET['to_date'] ?? '');

$where = ['`is_query` = 1'];
$params = [];
$types  = '';
if ($fSearch !== '') {
    $like = '%' . $fSearch . '%';
    $where[] = "(`journal` LIKE ? OR `article_id` LIKE ? OR `wk_pe` LIKE ?)";
    $params[] = $like; $params[] = $like; $params[] = $like;
    $types .= 'sss';
}
if ($fRemarks !== '') {
    $where[] = "`remarks` = ?";
    $params[] = $fRemarks;
    $types .= 's';
}
if ($fFromDate !== '') {
    $where[] = "`rec_date` >= ?";
    $params[] = $fFromDate;
    $types .= 's';
}
if ($fToDate !== '') {
    $where[] = "`rec_date` <= ?";
    $params[] = $fToDate;
    $types .= 's';
}

$query_rows = [];
if (isset($mysqli) && $mysqli instanceof mysqli) {
    $sql = "SELECT * FROM `wk_ce_jobs` WHERE " . implode(' AND ', $where) . " ORDER BY id DESC";
    $stmt = $mysqli->prepare($sql);
    if ($stmt) {
        if (!empty($params)) {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) {
            $query_rows[] = $r;
        }
        $stmt->close();
    }
}
?>
    <div class="wk-ce-header-bar">
        <h4><i class="fas fa-question-circle me-2"></i>CE Queries</h4>
        <span class="small opacity-75">If Query Resolved / Hold Released with mail attachment, move back to CE Process</span>
    </div>

    <?php if ($q_flash_msg !== ''): ?>
        <div class="alert alert-<?= wk_h($q_flash_type) ?> alert-dismissible fade show py-2 small" role="alert">
            <?= wk_h($q_flash_msg) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body py-2">
            <form method="GET" action="" class="row g-2 align-items-end">
                <div class="col-md-3"><label class="form-label small fw-semibold mb-1">Search</label><input type="text" name="search" value="<?= wk_h($fSearch) ?>" class="form-control form-control-sm" placeholder="Journal, Article ID, WK PE..."></div>
                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">Remarks</label><select name="remarks" class="form-select form-select-sm"><option value="">All</option><?php foreach ($wk_remarks_options as $ro): ?><option value="<?= wk_h($ro) ?>" <?= $fRemarks === $ro ? 'selected' : '' ?>><?= wk_h($ro) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">From Date</label><input type="date" name="from_date" value="<?= wk_h($fFromDate) ?>" class="form-control form-control-sm"></div>
                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">To Date</label><input type="date" name="to_date" value="<?= wk_h($fToDate) ?>" class="form-control form-control-sm"></div>
                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm px-3"><i class="fas fa-filter me-1"></i>Apply</button>
                    <a href="<?= wk_h(basename($_SERVER['PHP_SELF'])) ?>" class="btn btn-outline-secondary btn-sm px-3">Reset</a>
                </div>
            </form>
        </div>
    </div>

    <div class="wk-table-card">
        <div class="table-responsive" style="max-height: 70vh;">
            <table class="table table-bordered table-hover align-middle mb-0 wk-table wk-jobs-table">
                <thead style="position: sticky; top: 0; z-index: 5;">
                    <tr>
                        <th>S.No</th>
                        <th>Rec. Date</th>
                        <th>Revised Date</th>
                        <th>TAT</th>
                        <th>Journal</th>
                        <th>Article ID</th>
                        <th>JOW/Mail</th>
                        <th>WK PE</th>
                        <th>Process</th>
                        <th>US/UK</th>
                        <th>Remarks</th>
                        <th>Notes &amp; Mail Attachment</th>
                        <th>Priority</th>
                        <?php foreach ($stage_cols as $sc): ?>
                            <th><?= wk_h($sc['label']) ?></th>
                            <th><?= wk_h($sc['count_label']) ?></th>
                        <?php endforeach; ?>
                        <th>Final Word Count</th>
                        <th>Status</th>
                        <th>Uploaded By</th>
                        <th>Uploaded Date</th>
                        <th>TAT</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($query_rows)): ?>
                        <tr><td colspan="35" class="text-center text-muted py-4">No jobs currently in CE Queries.</td></tr>
                    <?php else: ?>
                        <?php $sno = 1; foreach ($query_rows as $qr):
                            $tat = wk_calc_tat_days(date('Y-m-d'), $qr['rec_date'], $qr['rev_date']);
                            $endTat = wk_calc_tat_days($qr['uploaded_dt'], $qr['rec_date'], $qr['rev_date']);
                            $formId = 'wkQueryMoveForm_' . (int)$qr['id'];
                            $hasExistingFile = !empty($qr['notes_file']);
                            $qStageMap = !empty($qr['stage_data']) ? json_decode($qr['stage_data'], true) : [];
                            if (!is_array($qStageMap)) $qStageMap = [];
                        ?>
                            <tr data-has-file="<?= $hasExistingFile ? '1' : '0' ?>">
                                <td><?= $sno++ ?></td>
                                <td class="text-nowrap"><?= wk_h($qr['rec_date']) ?></td>
                                <td class="text-nowrap"><?= $qr['rev_date'] !== '' ? wk_h($qr['rev_date']) : '—' ?></td>
                                <td><?= $tat !== '' ? (int)$tat : '—' ?></td>
                                <?php $dispJournal = trim((string)$qr['journal']) !== '' ? $qr['journal'] : wk_extract_journal_from_article($qr['article_id']); ?>
                                <td class="fw-semibold text-primary"><?= wk_h($dispJournal) ?></td>
                                <td class="fw-semibold"><?= wk_h($qr['article_id']) ?></td>
                                <td><?= wk_h($qr['jow_mail']) ?></td>
                                <td><?= wk_h($qr['wk_pe']) ?></td>
                                <td><span class="badge bg-secondary"><?= wk_h($qr['process']) ?></span></td>
                                <td><?= wk_h($qr['us_uk']) ?></td>
                                <td>
                                    <select name="remarks" form="<?= $formId ?>" class="form-select form-select-sm wk-q-remarks" style="min-width: 155px; font-size: 11px;">
                                        <option value="">Select</option>
                                        <?php foreach ($wk_remarks_options as $ro): ?>
                                            <option value="<?= wk_h($ro) ?>" <?= strcasecmp((string)$qr['remarks'], $ro) === 0 ? 'selected' : '' ?>><?= wk_h($ro) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td style="min-width: 195px;">
                                    <input type="file" name="notes_file" form="<?= $formId ?>" accept=".pdf,.doc,.docx,.xls,.xlsx,.csv,.eml,.msg" class="form-control form-control-sm mb-1 wk-q-file" style="font-size: 10.5px;">
                                    <input type="text" name="notes" form="<?= $formId ?>" value="<?= wk_h($qr['notes']) ?>" placeholder="Notes..." class="form-control form-control-sm" style="font-size: 11px;">
                                    <?php if ($hasExistingFile): ?>
                                        <a href="../uploads/wk_ce_notes/<?= wk_h($qr['notes_file']) ?>" target="_blank" class="small text-decoration-none d-inline-block mt-1"><i class="fas fa-paperclip me-1"></i>Mail Attached</a>
                                    <?php endif; ?>
                                </td>
                                <td class="text-nowrap"><?= $qr['priority'] !== '' ? wk_h($qr['priority']) : '—' ?></td>
                                <?php foreach ($stage_cols as $sc):
                                    $sk = $sc['cnt_col'];
                                    $stInfo = $qStageMap[$sk] ?? null;
                                    $empName = '';
                                    $empSt   = '';
                                    if (is_array($stInfo) && !empty($stInfo['user'])) {
                                        $empName = trim((string)($stInfo['name'] ?: $stInfo['user']));
                                        $empSt   = trim((string)($stInfo['status'] ?? ''));
                                    } elseif (!empty($qr[$sc['emp_col']])) {
                                        $empName = trim((string)$qr[$sc['emp_col']]);
                                        $empSt   = trim((string)($qr['stage_status'] ?? ''));
                                    }
                                ?>
                                    <td>
                                        <?php if ($empName !== ''):
                                            $cls = ($empSt === 'Completed') ? 'bg-success' : (($empSt === 'In Progress' || $empSt === 'In Process') ? 'bg-warning text-dark' : 'bg-primary');
                                        ?>
                                            <span class="badge <?= $cls ?>"><?= wk_h($empName) ?><?= $empSt === 'Completed' ? ' ✓' : '' ?></span>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= $qr[$sk] !== '' ? wk_h($qr[$sk]) : '<span class="text-muted">—</span>' ?></td>
                                <?php endforeach; ?>
                                <td><?= $qr['final_wc'] !== '' ? wk_h($qr['final_wc']) : '—' ?></td>
                                <td><?= $qr['status'] !== '' ? '<span class="badge bg-success">' . wk_h($qr['status']) . '</span>' : '—' ?></td>
                                <td><?= $qr['uploaded_by'] !== '' ? wk_h($qr['uploaded_by']) : '—' ?></td>
                                <td class="text-nowrap"><?= $qr['uploaded_dt'] !== '' ? wk_h($qr['uploaded_dt']) : '—' ?></td>
                                <td><?= $endTat !== '' ? (int)$endTat : '—' ?></td>
                                <td>
                                    <form id="<?= $formId ?>" method="POST" action="" enctype="multipart/form-data" class="wk-q-move-form">
                                        <input type="hidden" name="wk_action" value="move_to_process">
                                        <input type="hidden" name="job_id" value="<?= (int)$qr['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-primary text-nowrap wk-q-move-btn" style="font-size: 11px;">
                                            <i class="fas fa-arrow-right me-1"></i> Move to CE Process
                                        </button>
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

<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.wk-q-move-form').forEach(function (frm) {
        frm.addEventListener('submit', function (e) {
            var tr = this.closest('tr');
            if (!tr) return;
            var remSel = tr.querySelector('.wk-q-remarks');
            var fileInp = tr.querySelector('.wk-q-file');
            var hasExisting = (tr.getAttribute('data-has-file') === '1');
            var remVal = remSel ? remSel.value.trim() : '';
            var hasNewFile = (fileInp && fileInp.files && fileInp.files.length > 0);

            if (remVal !== 'Query Resolved' && remVal !== 'Hold Released') {
                e.preventDefault();
                alert('Please select "Query Resolved" or "Hold Released" in Remarks before moving back to CE Process.');
                return;
            }
            if (!hasNewFile && !hasExisting) {
                e.preventDefault();
                alert('Please attach the mail/resolution file before moving back to CE Process.');
            }
        });
    });
});
</script>
