<?php
require __DIR__ . '/wk_ce_layout.php';

$stage_cols = [
    ['label' => 'REF Assignment',     'count_label' => 'REF Count',         'cnt_col' => 'ref_cnt'],
    ['label' => 'Table Assignment',   'count_label' => 'Table Count',       'cnt_col' => 'tbl_cnt'],
    ['label' => 'FM Assignment',      'count_label' => 'FM Count',          'cnt_col' => 'fm_cnt'],
    ['label' => 'Content Assignment', 'count_label' => 'Content Word Count','cnt_col' => 'content_wc'],
    ['label' => 'CE Assignment',      'count_label' => 'CE Word Count',     'cnt_col' => 'ce_wc'],
    ['label' => 'FQA Assignment',     'count_label' => 'FQA Count',         'cnt_col' => 'fqa_cnt'],
    ['label' => 'LE Assignment',      'count_label' => 'LE Word Count',     'cnt_col' => 'le_wc'],
    ['label' => 'LE FQA',             'count_label' => 'LE FQA Word Count', 'cnt_col' => 'le_fqa_wc'],
];

if (!function_exists('wk_fmt_duration_hrs')) {
    function wk_fmt_duration_hrs(int $sec): string {
        if ($sec < 0) $sec = 0;
        $hrs  = floor($sec / 3600);
        $mins = floor(($sec % 3600) / 60);
        return sprintf('%dh %02dm', $hrs, $mins);
    }
}

// Filters
$fSearch   = trim($_GET['search'] ?? '');
$fProcess  = trim($_GET['process'] ?? '');
$fEmployee = trim($_GET['employee'] ?? '');
$fFromDate = trim($_GET['from_date'] ?? '');
$fToDate   = trim($_GET['to_date'] ?? '');

$where  = ['`is_query` = 0', '`is_uploaded` = 0'];
$params = [];
$types  = '';
if ($fSearch !== '') {
    $like = '%' . $fSearch . '%';
    $where[] = "(`journal` LIKE ? OR `article_id` LIKE ? OR `wk_pe` LIKE ?)";
    $params[] = $like; $params[] = $like; $params[] = $like;
    $types .= 'sss';
}
if ($fProcess !== '') {
    $where[] = "`process` = ?";
    $params[] = $fProcess;
    $types .= 's';
}
if ($fEmployee !== '') {
    $likeEmp = '%' . $fEmployee . '%';
    $where[] = "(`emp` LIKE ? OR `stage_data` LIKE ? OR `uploaded_by` LIKE ?)";
    $params[] = $likeEmp; $params[] = $likeEmp; $params[] = $likeEmp;
    $types .= 'sss';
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

$status_rows = [];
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
            $status_rows[] = $r;
        }
        $stmt->close();
    }
}
?>
    <div class="wk-ce-header-bar">
        <h4><i class="fas fa-palette me-2"></i>CE Job Status</h4>
        <div class="d-flex gap-2 align-items-center">
            <span class="badge bg-warning text-dark">In Progress</span>
            <span class="badge bg-success">Completed</span>
            <span class="badge bg-primary">Need to Assign</span>
            <button type="button" class="btn btn-light btn-sm fw-semibold ms-2"><i class="fas fa-file-excel me-1 text-success"></i> Export Excel</button>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body py-2">
            <form method="GET" action="" class="row g-2 align-items-end">
                <div class="col-md-3"><label class="form-label small fw-semibold mb-1">Search</label><input type="text" name="search" value="<?= wk_h($fSearch) ?>" class="form-control form-control-sm" placeholder="Journal, Article ID, WK PE..."></div>
                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">Process</label><select name="process" class="form-select form-select-sm"><option value="">All</option><?php foreach ($wk_process_options as $po): ?><option value="<?= wk_h($po) ?>" <?= $fProcess === $po ? 'selected' : '' ?>><?= wk_h($po) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">Employee</label><select name="employee" class="form-select form-select-sm"><option value="">All Employees</option><?php foreach ($wk_employees as $emp): ?><option value="<?= wk_h($emp['name']) ?>" <?= $fEmployee === $emp['name'] ? 'selected' : '' ?>><?= wk_h($emp['name']) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">From Date</label><input type="date" name="from_date" value="<?= wk_h($fFromDate) ?>" class="form-control form-control-sm"></div>
                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">To Date</label><input type="date" name="to_date" value="<?= wk_h($fToDate) ?>" class="form-control form-control-sm"></div>
                <div class="col-md-1 d-flex gap-1">
                    <button type="submit" class="btn btn-primary btn-sm w-100"><i class="fas fa-filter"></i></button>
                    <a href="<?= wk_h(basename($_SERVER['PHP_SELF'])) ?>" class="btn btn-outline-secondary btn-sm"><i class="fas fa-undo"></i></a>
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
                        <th>Notes</th>
                        <th>Priority</th>
                        <?php foreach ($stage_cols as $sc): ?>
                            <th style="min-width: 170px;"><?= wk_h($sc['label']) ?></th>
                            <th><?= wk_h($sc['count_label']) ?></th>
                        <?php endforeach; ?>
                        <th>Final Word Count</th>
                        <th>Status</th>
                        <th>Uploaded By</th>
                        <th>Uploaded Date</th>
                        <th>TAT</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($status_rows)): ?>
                        <tr><td colspan="34" class="text-center text-muted py-4">No jobs found.</td></tr>
                    <?php else: ?>
                        <?php $sno = 1; foreach ($status_rows as $row):
                            $tat      = wk_calc_tat_days(date('Y-m-d'), $row['rec_date'], $row['rev_date']);
                            $endTat   = wk_calc_tat_days($row['uploaded_dt'], $row['rec_date'], $row['rev_date']);
                            $stageMap = !empty($row['stage_data']) ? json_decode($row['stage_data'], true) : [];
                            if (!is_array($stageMap)) $stageMap = [];
                        ?>
                            <tr>
                                <td><?= $sno++ ?></td>
                                <td class="text-nowrap"><?= wk_h($row['rec_date']) ?></td>
                                <td class="text-nowrap"><?= $row['rev_date'] !== '' ? wk_h($row['rev_date']) : '—' ?></td>
                                <td><?= $tat !== '' ? (int)$tat : '—' ?></td>
                                <?php $dispJournal = trim((string)$row['journal']) !== '' ? $row['journal'] : wk_extract_journal_from_article($row['article_id']); ?>
                                <td class="fw-semibold text-primary"><?= wk_h($dispJournal) ?></td>
                                <td class="fw-semibold"><?= wk_h($row['article_id']) ?></td>
                                <td><?= wk_h($row['jow_mail']) ?></td>
                                <td><?= wk_h($row['wk_pe']) ?></td>
                                <td><span class="badge bg-secondary"><?= wk_h($row['process']) ?></span></td>
                                <td><?= wk_h($row['us_uk']) ?></td>
                                <td><?= $row['remarks'] !== '' ? wk_h($row['remarks']) : '—' ?></td>
                                <td>
                                    <?= $row['notes'] !== '' ? wk_h($row['notes']) : '—' ?>
                                    <?php if (!empty($row['notes_file'])): ?>
                                        <br><a href="../uploads/wk_ce_notes/<?= wk_h($row['notes_file']) ?>" target="_blank" class="small text-decoration-none"><i class="fas fa-paperclip me-1"></i>File</a>
                                    <?php endif; ?>
                                </td>
                                <td class="text-nowrap"><?= $row['priority'] !== '' ? wk_h($row['priority']) : '—' ?></td>
                                <?php foreach ($stage_cols as $sc):
                                    $sk = $sc['cnt_col'];
                                    $stInfo = $stageMap[$sk] ?? null;
                                    $empName = '';
                                    $stLabel = 'Need to Assign';
                                    $startTs = 0;
                                    $endTs   = 0;
                                    $pausedSec = 0;
                                    $isPaused  = false;

                                    if (is_array($stInfo) && !empty($stInfo['user'])) {
                                        $empName   = trim((string)($stInfo['name'] ?: $stInfo['user']));
                                        $stLabel   = trim((string)($stInfo['status'] ?? 'Need to Assign'));
                                        $startTs   = (int)($stInfo['start_ts'] ?? 0);
                                        $endTs     = (int)($stInfo['end_ts'] ?? 0);
                                        $pausedSec = (int)($stInfo['paused_sec'] ?? 0);
                                        $isPaused  = !empty($stInfo['is_paused']);
                                    } elseif (!empty($row['emp'])) {
                                        $empName = trim((string)$row['emp']);
                                        $stLabel = trim((string)($row['stage_status'] ?? 'Need to Assign'));
                                    }

                                    $isDone = ($stLabel === 'Completed');
                                    $isIp   = ($stLabel === 'In Progress' || $stLabel === 'In Process');
                                    $tdStyle = $isDone
                                        ? 'background-color:#198754 !important;color:#ffffff !important;'
                                        : ($isIp
                                            ? 'background-color:#fd7e14 !important;color:#000000 !important;'
                                            : ($empName !== '' ? 'background-color:#e7f1ff !important;color:#000000 !important;' : 'background-color:#0d6efd !important;color:#ffffff !important;'));
                                ?>
                                    <td class="text-nowrap" style="<?= $tdStyle ?> font-size: 11px; line-height: 1.3;">
                                        <?php
                                        $fallbackDate = '';
                                        if (!empty($row['time_info']) && preg_match('/(\d{2})\/(\d{2})\/(\d{4})/', $row['time_info'], $dm)) {
                                            $fallbackDate = $dm[1] . '-' . $dm[2] . '-' . $dm[3];
                                        } elseif (!empty($row['updated_at'])) {
                                            $fallbackDate = date('d-m-Y', strtotime($row['updated_at']));
                                        } elseif (!empty($row['rec_date'])) {
                                            $fallbackDate = date('d-m-Y', strtotime($row['rec_date']));
                                        }
                                        ?>
                                        <?php if ($isDone):
                                            $doneDate = ($endTs > 0) ? date('d-m-Y', $endTs) : $fallbackDate;
                                        ?>
                                            <div class="fw-bold"><?= wk_h($empName) ?></div>
                                            <?php if ($doneDate !== ''): ?>
                                                <div style="font-size: 10px;"><?= wk_h($doneDate) ?></div>
                                            <?php endif; ?>
                                            <?php if ($startTs > 0 && $endTs > 0):
                                                $workedSec = max(0, $endTs - $startTs - $pausedSec);
                                            ?>
                                                <div style="font-size: 10.5px;">Total: <?= wk_h(wk_fmt_duration_hrs($workedSec)) ?></div>
                                            <?php elseif (!empty($row['time_info']) && preg_match('/St:\s*([0-9:]+\s*[AP]M)\s*En:\s*([0-9:]+\s*[AP]M)/i', $row['time_info'], $tm)):
                                                $sParsed = strtotime($tm[1]);
                                                $eParsed = strtotime($tm[2]);
                                                if ($sParsed && $eParsed && $eParsed >= $sParsed):
                                            ?>
                                                <div style="font-size: 10.5px;">Total: <?= wk_h(wk_fmt_duration_hrs($eParsed - $sParsed)) ?></div>
                                            <?php endif; endif; ?>
                                        <?php elseif ($isIp):
                                            $ipDate = ($startTs > 0) ? date('d-m-Y', $startTs) : $fallbackDate;
                                        ?>
                                            <div class="fw-bold"><?= wk_h($empName) ?></div>
                                            <?php if ($ipDate !== ''): ?>
                                                <div style="font-size: 10px;"><?= wk_h($ipDate) ?></div>
                                            <?php endif; ?>
                                        <?php elseif ($empName !== ''): ?>
                                            <div class="fw-bold"><?= wk_h($empName) ?></div>
                                        <?php else: ?>
                                            <div class="fw-semibold">Need to Assign</div>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= $row[$sk] !== '' ? wk_h($row[$sk]) : '<span class="text-muted">—</span>' ?></td>
                                <?php endforeach; ?>
                                <td class="fw-bold"><?= $row['final_wc'] !== '' ? wk_h($row['final_wc']) : '—' ?></td>
                                <td><?= $row['status'] !== '' ? '<span class="badge bg-success">' . wk_h($row['status']) . '</span>' : '—' ?></td>
                                <td><?= $row['uploaded_by'] !== '' ? wk_h($row['uploaded_by']) : '—' ?></td>
                                <td class="text-nowrap"><?= $row['uploaded_dt'] !== '' ? wk_h($row['uploaded_dt']) : '—' ?></td>
                                <td><?= $endTat !== '' ? (int)$endTat : '—' ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
