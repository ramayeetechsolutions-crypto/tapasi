<?php
require_once __DIR__ . '/wk_ts_layout.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($mysqli) && $mysqli instanceof mysqli) {
    $action = trim((string)($_POST['action'] ?? ''));
    $selfPage = basename($_SERVER['PHP_SELF'] ?? 'wk_ts_queries.php');
    $redirectSelf = function (string $key, string $msg) use ($selfPage) {
        $url = $selfPage . '?' . $key . '=' . rawurlencode($msg);
        if (!headers_sent()) {
            header('Location: ' . $url);
            exit;
        }
        echo '<script>window.location.href=' . json_encode($url) . ';</script>';
        exit;
    };

    if ($action === 'move_to_process') {
        $id      = (int)($_POST['id'] ?? 0);
        $remarks = trim((string)($_POST['remarks'] ?? ''));
        $notes   = trim((string)($_POST['notes'] ?? ''));
        if ($id <= 0) {
            $redirectSelf('err', 'Invalid query job ID.');
        }
        if (!in_array($remarks, ['Query Resolved', 'Hold Released'], true)) {
            $redirectSelf('err', 'Remarks must be "Query Resolved" or "Hold Released" to move back to TS Process.');
        }

        $chk = $mysqli->prepare("SELECT notes_file FROM `wk_ts_jobs` WHERE id=? LIMIT 1");
        $chk->bind_param('i', $id);
        $chk->execute();
        $existing = $chk->get_result()->fetch_assoc();
        $chk->close();
        if (!$existing) {
            $redirectSelf('err', 'Query record not found.');
        }

        $notesFile = trim((string)($existing['notes_file'] ?? ''));
        if (!empty($_FILES['notes_file']['tmp_name']) && ($_FILES['notes_file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $uploaded = wk_ts_handle_note_upload($_FILES['notes_file']);
            if ($uploaded !== '') {
                $notesFile = $uploaded;
            }
        }
        if ($notesFile === '') {
            $redirectSelf('err', 'Please upload the query resolution mail attachment before moving back to TS Process.');
        }

        $upd = $mysqli->prepare("UPDATE `wk_ts_jobs` SET remarks=?, notes=?, notes_file=?, is_query=0, is_uploaded=0 WHERE id=?");
        $upd->bind_param('sssi', $remarks, $notes, $notesFile, $id);
        $upd->execute();
        $upd->close();

        $redirectSelf('msg', 'Article moved back to TS Process (' . $remarks . ').');
    }
}

if (!empty($wk_ts_api_only)) {
    return;
}

$rows = [];
if (isset($mysqli) && $mysqli instanceof mysqli) {
    $rows = wk_ts_query_jobs($mysqli, ['`is_query` = 1'], $_GET, $wk_ts_emp_map);
}

$todayIso = date('Y-m-d');
$selfPage = basename($_SERVER['PHP_SELF'] ?? 'wk_ts_queries.php');
$flashMsg = trim((string)($_GET['msg'] ?? ''));
$flashErr = trim((string)($_GET['err'] ?? ''));
?>
<div class="wk-ts-header-bar">
    <div class="d-flex align-items-center gap-2">
        <h4><i class="fas fa-question-circle me-2"></i>TS Queries</h4>
        <span class="badge <?= $wk_ts_role_badge_cls ?>"><?= wk_ts_h($wk_ts_role_badge) ?> View</span>
    </div>
    <button type="button" class="btn btn-light btn-sm fw-semibold" onclick="wkTsExportCsv('tsQueriesTable', 'ts_queries.csv')">
        <i class="fas fa-file-excel me-1 text-success"></i> Export Excel
    </button>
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

<div class="card border-0 shadow-sm mb-2">
    <div class="card-body py-2">
        <form method="GET" action="<?= wk_ts_h($selfPage) ?>" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small fw-semibold mb-1">Search</label>
                <input type="text" name="search" class="form-control form-control-sm" value="<?= wk_ts_h($_GET['search'] ?? '') ?>" placeholder="Journal, Article ID, WK PE, Notes...">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">Remarks</label>
                <select name="remarks" class="form-select form-select-sm">
                    <option value="">All Remarks</option>
                    <?php foreach ($wk_ts_remarks_options as $rmOpt): ?>
                        <option value="<?= wk_ts_h($rmOpt) ?>" <?= (($_GET['remarks'] ?? '') === $rmOpt) ? 'selected' : '' ?>><?= wk_ts_h($rmOpt) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">Employee</label>
                <select name="emp" class="form-select form-select-sm">
                    <option value="">All Employees</option>
                    <?php foreach ($wk_ts_employees as $emp): ?>
                        <option value="<?= wk_ts_h($emp['username']) ?>" <?= (($_GET['emp'] ?? '') === $emp['username']) ? 'selected' : '' ?>>
                            <?= wk_ts_h($emp['name']) ?> (<?= wk_ts_h($emp['username']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">From Rec. Date</label>
                <input type="date" name="from_date" class="form-control form-control-sm" value="<?= wk_ts_h($_GET['from_date'] ?? '') ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">To Rec. Date</label>
                <input type="date" name="to_date" class="form-control form-control-sm" value="<?= wk_ts_h($_GET['to_date'] ?? '') ?>">
            </div>
            <div class="col-md-1 d-flex gap-1">
                <button type="submit" class="btn btn-primary btn-sm flex-fill" title="Apply Filter"><i class="fas fa-filter"></i></button>
                <a href="<?= wk_ts_h($selfPage) ?>" class="btn btn-outline-secondary btn-sm flex-fill" title="Reset"><i class="fas fa-undo"></i></a>
            </div>
        </form>
    </div>
</div>

<div class="alert alert-warning py-2 small mb-2">
    <i class="fas fa-info-circle me-1"></i>
    To return an article from <strong>TS Queries</strong> to <strong>TS Process</strong>, set Remarks to <strong>Query Resolved</strong> or <strong>Hold Released</strong> and attach the resolution mail file.
</div>

<div class="wk-table-card">
    <div class="table-responsive">
        <table class="table table-bordered table-hover wk-table mb-0" id="tsQueriesTable" style="font-size: 11.5px;">
            <thead>
                <tr>
                    <th>WK</th>
                    <th>S.No</th>
                    <th>Rec. Date</th>
                    <th>Revised Date</th>
                    <th>TAT</th>
                    <th>Journal</th>
                    <th>Article ID</th>
                    <th>WK PE</th>
                    <th>Current Stage</th>
                    <th>Remarks</th>
                    <th>Notes</th>
                    <th>Resolution Attachment</th>
                    <th class="no-export">Move Back</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr><td colspan="13" class="text-center text-muted py-4">No articles currently in TS Queries.</td></tr>
                <?php endif; ?>
                <?php foreach ($rows as $idx => $row):
                    $rowId = (int)$row['id'];
                    $tatVal = wk_ts_calc_tat_days($todayIso, (string)$row['rec_date'], (string)$row['rev_date']);
                    $hasExistingFile = !empty($row['notes_file']);
                    $formId = 'tsQueryMoveForm_' . $rowId;
                ?>
                    <tr>
                        <td class="fw-semibold"><?= wk_ts_h($row['wk_label']) ?></td>
                        <td class="fw-bold"><?= $idx + 1 ?></td>
                        <td class="text-nowrap"><?= wk_ts_h(wk_ts_fmt_date($row['rec_date'])) ?></td>
                        <td class="text-nowrap"><?= wk_ts_h(wk_ts_fmt_date($row['rev_date']) ?: '—') ?></td>
                        <td><span class="badge bg-info text-dark"><?= $tatVal !== '' ? wk_ts_h($tatVal) : '—' ?></span></td>
                        <td class="fw-semibold"><?= wk_ts_h($row['journal']) ?></td>
                        <td class="fw-bold"><?= wk_ts_h($row['article_id']) ?></td>
                        <td><?= wk_ts_h($row['wk_pe'] ?: '—') ?></td>
                        <td>
                            <div class="fw-semibold"><?= wk_ts_h($row['emp'] ?: 'Unassigned') ?></div>
                            <span class="badge bg-secondary" style="font-size:10px;"><?= wk_ts_h($row['stage_status'] ?: 'Need to Assign') ?></span>
                        </td>
                        <td>
                            <select form="<?= wk_ts_h($formId) ?>" name="remarks" class="form-select form-select-sm js-query-remarks" style="min-width:155px;" required>
                                <?php foreach ($wk_ts_remarks_options as $rmOpt): ?>
                                    <option value="<?= wk_ts_h($rmOpt) ?>" <?= (strcasecmp((string)$row['remarks'], $rmOpt) === 0) ? 'selected' : '' ?>>
                                        <?= wk_ts_h($rmOpt) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                        <td>
                            <input type="text" form="<?= wk_ts_h($formId) ?>" name="notes" class="form-control form-control-sm" style="min-width:180px;"
                                   value="<?= wk_ts_h($row['notes']) ?>" placeholder="Enter resolution notes...">
                        </td>
                        <td>
                            <div class="d-flex align-items-center gap-1" style="min-width:210px;">
                                <input type="file" form="<?= wk_ts_h($formId) ?>" name="notes_file" class="form-control form-control-sm js-query-file" data-has-existing="<?= $hasExistingFile ? '1' : '0' ?>">
                                <?php if ($hasExistingFile): ?>
                                    <a href="<?= wk_ts_h(wk_ts_note_href((string)$row['notes_file'])) ?>" target="_blank" class="btn btn-outline-primary btn-sm px-2 py-0" title="View existing attachment">
                                        <i class="fas fa-file-alt"></i>
                                    </a>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td class="no-export">
                            <form id="<?= wk_ts_h($formId) ?>" method="POST" action="<?= wk_ts_h($selfPage) ?>" enctype="multipart/form-data"
                                  onsubmit="return wkTsValidateQueryMove(this)">
                                <input type="hidden" name="action" value="move_to_process">
                                <input type="hidden" name="id" value="<?= $rowId ?>">
                                <button type="submit" class="btn btn-primary btn-sm text-nowrap fw-semibold">
                                    <i class="fas fa-reply me-1"></i> Move to TS Process
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
</div>

<script>
function wkTsValidateQueryMove(form) {
    const tr = form.closest('tr');
    const rem = (tr?.querySelector('.js-query-remarks')?.value || '').trim();
    const fileInp = tr?.querySelector('.js-query-file');
    const hasFile = (fileInp && fileInp.files && fileInp.files.length > 0) || (fileInp?.dataset.hasExisting === '1');
    if (rem !== 'Query Resolved' && rem !== 'Hold Released') {
        alert('Please change Remarks to "Query Resolved" or "Hold Released" before moving back to TS Process.');
        return false;
    }
    if (!hasFile) {
        alert('Please attach the query resolution mail file before moving back to TS Process.');
        return false;
    }
    return true;
}
</script>
