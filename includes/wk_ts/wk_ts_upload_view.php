<?php
require_once __DIR__ . '/wk_ts_layout.php';

$rows = [];
if (isset($mysqli) && $mysqli instanceof mysqli) {
    $rows = wk_ts_query_jobs($mysqli, ['`is_uploaded` = 1'], $_GET, $wk_ts_emp_map);
}

$selfPage = basename($_SERVER['PHP_SELF'] ?? 'wk_ts_upload.php');
?>
<div class="wk-ts-header-bar">
    <div class="d-flex align-items-center gap-2">
        <h4><i class="fas fa-cloud-upload-alt me-2"></i>TS Upload — Completed &amp; Uploaded Jobs</h4>
        <span class="badge <?= $wk_ts_role_badge_cls ?>"><?= wk_ts_h($wk_ts_role_badge) ?> View</span>
    </div>
    <button type="button" class="btn btn-light btn-sm fw-semibold" onclick="wkTsExportCsv('tsUploadTable', 'ts_upload.csv')">
        <i class="fas fa-file-excel me-1 text-success"></i> Export Excel
    </button>
</div>

<!-- Server-Side GET Filter Bar -->
<div class="card border-0 shadow-sm mb-2">
    <div class="card-body py-2">
        <form method="GET" action="<?= wk_ts_h($selfPage) ?>" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small fw-semibold mb-1">Search</label>
                <input type="text" name="search" class="form-control form-control-sm" value="<?= wk_ts_h($_GET['search'] ?? '') ?>" placeholder="Journal, Article ID, WK PE, Uploaded By...">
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

<div class="wk-table-card">
    <div class="table-responsive" style="max-height: 70vh;">
        <table class="table table-bordered table-hover wk-table mb-0" id="tsUploadTable" style="font-size: 11px;">
            <thead>
                <tr>
                    <th>WK</th>
                    <th>S.No</th>
                    <th>Rec. Date</th>
                    <th>Revised Date</th>
                    <th>Journal</th>
                    <th>Article ID</th>
                    <th>WK PE</th>
                    <th>Remarks</th>
                    <th>Notes</th>
                    <th>Download</th>
                    <th>Input Pages</th>
                    <?php foreach ($wk_ts_all_stage_cols as $sc):
                        if ($sc['key'] === 'download') continue;
                    ?>
                        <th><?= wk_ts_h($sc['label']) ?></th>
                        <th>Count</th>
                    <?php endforeach; ?>
                    <th>Status</th>
                    <th>Uploaded By</th>
                    <th>Uploaded Date</th>
                    <th>Final TAT</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr><td colspan="33" class="text-center text-muted py-4">No uploaded TS articles match your filter.</td></tr>
                <?php endif; ?>
                <?php foreach ($rows as $idx => $row):
                    $endTat = wk_ts_calc_tat_days((string)$row['uploaded_dt'], (string)$row['rec_date'], (string)$row['rev_date']);
                    $endCls = ($endTat !== '' && (int)$endTat > 7) ? 'bg-danger text-white' : 'bg-success text-white';
                    $upUser = trim((string)($row['uploaded_by'] ?? ''));
                    $upDisp = $wk_ts_emp_map[$upUser] ?? $upUser;
                ?>
                    <tr>
                        <td class="fw-semibold"><?= wk_ts_h($row['wk_label']) ?></td>
                        <td class="fw-bold"><?= $idx + 1 ?></td>
                        <td class="text-nowrap"><?= wk_ts_h(wk_ts_fmt_date($row['rec_date'])) ?></td>
                        <td class="text-nowrap"><?= wk_ts_h(wk_ts_fmt_date($row['rev_date']) ?: '—') ?></td>
                        <td class="fw-semibold"><?= wk_ts_h($row['journal']) ?></td>
                        <td class="fw-bold"><?= wk_ts_h($row['article_id']) ?></td>
                        <td><?= wk_ts_h($row['wk_pe'] ?: '—') ?></td>
                        <td><?= $row['remarks'] !== '' ? '<span class="badge bg-secondary">' . wk_ts_h($row['remarks']) . '</span>' : '<span class="text-muted">—</span>' ?></td>
                        <td class="text-start" style="min-width:130px;white-space:normal;">
                            <?= wk_ts_h($row['notes'] ?: '—') ?>
                            <?php if (!empty($row['notes_file'])): ?>
                                <a href="<?= wk_ts_h(wk_ts_note_href((string)$row['notes_file'])) ?>" target="_blank" class="ms-1 text-primary" title="View Attachment"><i class="fas fa-paperclip"></i></a>
                            <?php endif; ?>
                        </td>
                        <?= wk_ts_render_stage_badge_cell($row, 'download', true) ?>
                        <td class="fw-semibold"><?= (int)$row['input_pages'] ?></td>
                        <?php foreach ($wk_ts_all_stage_cols as $sc):
                            if ($sc['key'] === 'download') continue;
                            $cCol = $sc['count_col'];
                            echo wk_ts_render_stage_badge_cell($row, $sc['key'], true);
                        ?>
                            <td class="fw-semibold"><?= (int)($row[$cCol] ?? 0) ?></td>
                        <?php endforeach; ?>
                        <td><span class="badge bg-success"><?= wk_ts_h($row['status'] ?: 'Uploaded') ?></span></td>
                        <td class="fw-semibold"><?= wk_ts_h($upDisp ?: '—') ?></td>
                        <td class="text-nowrap fw-semibold"><?= wk_ts_h(wk_ts_fmt_date($row['uploaded_dt']) ?: '—') ?></td>
                        <td><span class="badge <?= $endCls ?>"><?= $endTat !== '' ? wk_ts_h($endTat) : '—' ?></span></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
</div>
