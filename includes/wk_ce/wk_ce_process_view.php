<?php
require __DIR__ . '/wk_ce_layout.php';
require_once __DIR__ . '/../../uq_assign_cell_helper.php';
renderUqAssignAssets();

$wk_tms = [];
if (isset($mysqli) && $mysqli instanceof mysqli) {
    $tlName = 'R. Shanthi';
    $tlUser = 'TPS001';
    $tlRes = @$mysqli->query("SELECT employee_username, employee_name FROM employee_master WHERE employee_username = 'TPS001' LIMIT 1");
    if ($tlRes && ($tlRow = $tlRes->fetch_assoc())) {
        $tlUser = trim((string)$tlRow['employee_username']);
        $tlName = trim((string)$tlRow['employee_name']);
        $tlRes->free();
    }
    $tlNameEsc = $mysqli->real_escape_string($tlName);
    $tlUserEsc = $mysqli->real_escape_string($tlUser);
    $wkRes = @$mysqli->query("SELECT employee_username, employee_name FROM employee_master WHERE status = 'Active' AND (reporting_manager = '$tlNameEsc' OR reporting_manager = '$tlUserEsc') AND UPPER(TRIM(employee_username)) != 'TPS001' ORDER BY employee_name ASC");
    if ($wkRes) {
        while ($wr = $wkRes->fetch_assoc()) {
            $wk_tms[] = [
                'employee_username' => trim((string)$wr['employee_username']),
                'employee_name'     => trim((string)$wr['employee_name']),
            ];
        }
        $wkRes->free();
    }
}
$uq_tms = [];
if (isset($mysqli) && $mysqli instanceof mysqli) {
    $uqRes = @$mysqli->query("SELECT employee_username, employee_name FROM employee_master WHERE status = 'Active' AND (team_id IS NULL OR team_id != 6) AND UPPER(TRIM(employee_username)) != 'TPS001' ORDER BY employee_name ASC");
    if ($uqRes) {
        while ($ur = $uqRes->fetch_assoc()) {
            $uq_tms[] = [
                'employee_username' => trim((string)$ur['employee_username']),
                'employee_name'     => trim((string)$ur['employee_name']),
            ];
        }
        $uqRes->free();
    }
}
$wk_current_username = $_SESSION['username'] ?? '';
$wk_is_tl_or_subtl   = !empty($wk_ce_is_tl);
$wk_flash_msg        = '';
$wk_flash_type       = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($mysqli) && $mysqli instanceof mysqli) {
    $act = $_POST['wk_action'] ?? '';
    if ($act === 'save_row' || $act === 'move_to_queries' || $act === 'move_to_upload') {
        $jid = (int)($_POST['job_id'] ?? 0);
        if ($jid > 0) {
            $isQuery    = ($act === 'move_to_queries') ? 1 : 0;
            $isUploaded = ($act === 'move_to_upload') ? 1 : 0;
            $rec_date   = trim($_POST['rec_date'] ?? '');
            $rev_date   = trim($_POST['rev_date'] ?? '');
            $jow_mail   = trim($_POST['jow_mail'] ?? 'Mail');
            $process    = trim($_POST['process'] ?? 'TE+CE');
            $us_uk      = trim($_POST['us_uk'] ?? 'US');
            $remarks    = ($act === 'move_to_queries') ? 'Query' : trim($_POST['remarks'] ?? '');
            $notes      = trim($_POST['notes'] ?? '');
            $priority   = trim($_POST['priority'] ?? '');
            $ref_cnt    = trim($_POST['ref_cnt'] ?? '');
            $tbl_cnt    = trim($_POST['tbl_cnt'] ?? '');
            $fm_cnt     = trim($_POST['fm_cnt'] ?? '');
            $content_wc = trim($_POST['content_wc'] ?? '');
            $ce_wc      = trim($_POST['ce_wc'] ?? '');
            $fqa_cnt    = trim($_POST['fqa_cnt'] ?? '');
            $le_wc      = trim($_POST['le_wc'] ?? '');
            $le_fqa_wc  = trim($_POST['le_fqa_wc'] ?? '');
            $final_wc   = trim($_POST['final_wc'] ?? '');
            $status     = trim($_POST['status'] ?? '');
            $uploaded_by= trim($_POST['uploaded_by'] ?? '');
            $uploaded_dt= trim($_POST['uploaded_dt'] ?? '');
            $stage_data = trim($_POST['stage_data'] ?? '');

            $newFile = !empty($_FILES['notes_file']) ? wk_handle_note_upload($_FILES['notes_file']) : '';
            if ($newFile !== '') {
                $stmt = $mysqli->prepare("UPDATE `wk_ce_jobs` SET `rec_date`=?, `rev_date`=?, `jow_mail`=?, `process`=?, `us_uk`=?, `remarks`=?, `notes`=?, `notes_file`=?, `priority`=?, `ref_cnt`=?, `tbl_cnt`=?, `fm_cnt`=?, `content_wc`=?, `ce_wc`=?, `fqa_cnt`=?, `le_wc`=?, `le_fqa_wc`=?, `final_wc`=?, `status`=?, `uploaded_by`=?, `uploaded_dt`=?, `stage_data`=?, `is_query`=?, `is_uploaded`=? WHERE `id`=?");
                if ($stmt) {
                    $stmt->bind_param("ssssssssssssssssssssssiii", $rec_date, $rev_date, $jow_mail, $process, $us_uk, $remarks, $notes, $newFile, $priority, $ref_cnt, $tbl_cnt, $fm_cnt, $content_wc, $ce_wc, $fqa_cnt, $le_wc, $le_fqa_wc, $final_wc, $status, $uploaded_by, $uploaded_dt, $stage_data, $isQuery, $isUploaded, $jid);
                    $stmt->execute();
                    $stmt->close();
                }
            } else {
                $stmt = $mysqli->prepare("UPDATE `wk_ce_jobs` SET `rec_date`=?, `rev_date`=?, `jow_mail`=?, `process`=?, `us_uk`=?, `remarks`=?, `notes`=?, `priority`=?, `ref_cnt`=?, `tbl_cnt`=?, `fm_cnt`=?, `content_wc`=?, `ce_wc`=?, `fqa_cnt`=?, `le_wc`=?, `le_fqa_wc`=?, `final_wc`=?, `status`=?, `uploaded_by`=?, `uploaded_dt`=?, `stage_data`=?, `is_query`=?, `is_uploaded`=? WHERE `id`=?");
                if ($stmt) {
                    $stmt->bind_param("sssssssssssssssssssssiii", $rec_date, $rev_date, $jow_mail, $process, $us_uk, $remarks, $notes, $priority, $ref_cnt, $tbl_cnt, $fm_cnt, $content_wc, $ce_wc, $fqa_cnt, $le_wc, $le_fqa_wc, $final_wc, $status, $uploaded_by, $uploaded_dt, $stage_data, $isQuery, $isUploaded, $jid);
                    $stmt->execute();
                    $stmt->close();
                }
            }
            if ($act === 'move_to_queries') {
                $wk_flash_msg = 'Job moved to CE Queries sheet.';
            } elseif ($act === 'move_to_upload') {
                $wk_flash_msg = 'Job moved to CE Upload sheet.';
            }
        }
    } elseif ($act === 'add_job') {
        $rec_date   = trim($_POST['rec_date'] ?? date('Y-m-d'));
        $rev_date   = trim($_POST['rev_date'] ?? '');
        $journal    = trim($_POST['journal'] ?? '');
        $article_id = trim($_POST['article_id'] ?? '');
        if ($journal === '' && $article_id !== '') {
            $journal = wk_extract_journal_from_article($article_id);
        }
        $jow_mail   = trim($_POST['jow_mail'] ?? 'Mail');
        $wk_pe      = trim($_POST['wk_pe'] ?? '');
        $process    = trim($_POST['process'] ?? 'TE+CE');
        $us_uk      = trim($_POST['us_uk'] ?? 'US');
        $priority   = trim($_POST['priority'] ?? '');
        $remarks    = trim($_POST['remarks'] ?? '');
        $notes      = trim($_POST['notes'] ?? '');
        $notes_file = !empty($_FILES['notes_file']) ? wk_handle_note_upload($_FILES['notes_file']) : '';

        $stmt = $mysqli->prepare("INSERT INTO `wk_ce_jobs` (`rec_date`, `rev_date`, `journal`, `article_id`, `jow_mail`, `wk_pe`, `process`, `us_uk`, `priority`, `remarks`, `notes`, `notes_file`, `is_query`) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0)");
        if ($stmt) {
            $stmt->bind_param("ssssssssssss", $rec_date, $rev_date, $journal, $article_id, $jow_mail, $wk_pe, $process, $us_uk, $priority, $remarks, $notes, $notes_file);
            if ($stmt->execute()) {
                $wk_flash_msg = 'Job added to CE Process.';
            }
            $stmt->close();
        }
    } elseif ($act === 'import_excel') {
        if (!empty($_FILES['excel_file']['tmp_name']) && is_uploaded_file($_FILES['excel_file']['tmp_name'])) {
            $tmpPath  = $_FILES['excel_file']['tmp_name'];
            $origName = $_FILES['excel_file']['name'] ?? '';
            $ext      = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
            $rows     = [];

            if ($ext === 'xlsx') {
                $xlsxLib = __DIR__ . '/../../simplexlsx-master/src/SimpleXLSX.php';
                if (file_exists($xlsxLib)) {
                    require_once $xlsxLib;
                    if ($xlsx = \Shuchkin\SimpleXLSX::parse($tmpPath)) {
                        $rows = $xlsx->rows();
                    } else {
                        $wk_flash_msg  = 'Excel parse error: ' . \Shuchkin\SimpleXLSX::parseError();
                        $wk_flash_type = 'danger';
                    }
                } else {
                    $wk_flash_msg  = 'SimpleXLSX library not found.';
                    $wk_flash_type = 'danger';
                }
            } elseif ($ext === 'csv') {
                if (($handle = fopen($tmpPath, 'r')) !== false) {
                    while (($data = fgetcsv($handle)) !== false) {
                        $rows[] = $data;
                    }
                    fclose($handle);
                }
            } else {
                $wk_flash_msg  = 'Please upload a valid .xlsx or .csv file.';
                $wk_flash_type = 'danger';
            }

            if (!empty($rows) && $wk_flash_type !== 'danger') {
                $headerRow = array_map(function ($v) {
                    $s = strtolower(trim((string)$v));
                    return preg_replace('/^\xEF\xBB\xBF/', '', $s);
                }, $rows[0]);

                $idxArticle = null;
                foreach ($headerRow as $idx => $col) {
                    if ($col === 'article id' || $col === 'article_id' || $col === 'articleid') {
                        $idxArticle = $idx;
                        break;
                    }
                }
                if ($idxArticle === null) {
                    foreach ($headerRow as $idx => $col) {
                        if (strpos($col, 'article id') !== false || strpos($col, 'article_id') !== false) {
                            $idxArticle = $idx;
                            break;
                        }
                    }
                }

                if ($idxArticle === null) {
                    $wk_flash_msg  = 'Could not find an "Article ID" column in the uploaded file.';
                    $wk_flash_type = 'danger';
                } else {
                    $todayStr = date('Y-m-d');
                    $ins = $mysqli->prepare("INSERT INTO `wk_ce_jobs` (`rec_date`, `journal`, `article_id`, `is_query`, `is_uploaded`) VALUES (?, ?, ?, 0, 0)");
                    $imported = 0;
                    if ($ins) {
                        for ($i = 1; $i < count($rows); $i++) {
                            $artId = isset($rows[$i][$idxArticle]) ? trim((string)$rows[$i][$idxArticle]) : '';
                            if ($artId === '') {
                                continue;
                            }
                            $artJournal = wk_extract_journal_from_article($artId);
                            $ins->bind_param("sss", $todayStr, $artJournal, $artId);
                            if ($ins->execute()) {
                                $imported++;
                            }
                        }
                        $ins->close();
                    }
                    $wk_flash_msg = "Imported $imported Article ID(s) into CE Process.";
                }
            } elseif ($wk_flash_type !== 'danger') {
                $wk_flash_msg  = 'The uploaded file is empty.';
                $wk_flash_type = 'danger';
            }
        } else {
            $wk_flash_msg  = 'Please choose an Excel (.xlsx or .csv) file to upload.';
            $wk_flash_type = 'danger';
        }
    }
}

// Filters
$fSearch   = trim($_GET['search'] ?? '');
$fProcess  = trim($_GET['process'] ?? '');
$fUsUk     = trim($_GET['us_uk'] ?? '');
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
if ($fUsUk !== '') {
    $where[] = "`us_uk` = ?";
    $params[] = $fUsUk;
    $types .= 's';
}
if ($fEmployee !== '') {
    $likeEmp = '%' . $fEmployee . '%';
    $empName = $wk_emp_map[$fEmployee] ?? $fEmployee;
    $likeEmpName = '%' . $empName . '%';
    $where[] = "(`emp` LIKE ? OR `emp` LIKE ? OR `stage_data` LIKE ? OR `stage_data` LIKE ? OR `uploaded_by` LIKE ? OR `uploaded_by` LIKE ?)";
    $params[] = $likeEmp; $params[] = $likeEmpName;
    $params[] = $likeEmp; $params[] = $likeEmpName;
    $params[] = $likeEmp; $params[] = $likeEmpName;
    $types .= 'ssssss';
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

$sample_rows = [];
if (isset($mysqli) && $mysqli instanceof mysqli) {
    $sql = "SELECT * FROM `wk_ce_jobs` WHERE " . implode(' AND ', $where) . " ORDER BY id DESC";
    $stmt = $mysqli->prepare($sql);
    if ($stmt) {
        if (!empty($params)) {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res) {
            $sn = 1;
            while ($r = $res->fetch_assoc()) {
                $r['sno']  = $sn++;
                $r['time'] = $r['time_info'] ?? '';
                $sample_rows[] = $r;
            }
        }
        $stmt->close();
    }
}

$stage_cols = [
    ['label' => 'REF Assignment',     'count_label' => 'REF Count',         'count_key' => 'ref_cnt'],
    ['label' => 'Table Assignment',   'count_label' => 'Table Count',       'count_key' => 'tbl_cnt'],
    ['label' => 'FM Assignment',      'count_label' => 'FM Count',          'count_key' => 'fm_cnt'],
    ['label' => 'Content Assignment', 'count_label' => 'Content Word Count','count_key' => 'content_wc'],
    ['label' => 'CE Assignment',      'count_label' => 'CE Word Count',     'count_key' => 'ce_wc'],
    ['label' => 'FQA Assignment',     'count_label' => 'FQA Count',         'count_key' => 'fqa_cnt'],
    ['label' => 'LE Assignment',      'count_label' => 'LE Word Count',     'count_key' => 'le_wc'],
    ['label' => 'LE FQA',             'count_label' => 'LE FQA Word Count', 'count_key' => 'le_fqa_wc'],
];
?>
    <div class="wk-ce-header-bar">
        <h4><i class="fas fa-tasks me-2"></i>CE Process — Job Entry &amp; Assign</h4>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-primary btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#importWkCeExcelModal">
                <i class="fas fa-file-import me-1"></i> Import Excel
            </button>
            <button type="button" class="btn btn-success btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#addWkCeJobModal">
                <i class="fas fa-plus me-1"></i> Add Job
            </button>
            <button type="button" class="btn btn-light btn-sm fw-semibold">
                <i class="fas fa-file-excel me-1 text-success"></i> Export Excel
            </button>
        </div>
    </div>

    <?php if ($wk_flash_msg !== ''): ?>
        <div class="alert alert-<?= wk_h($wk_flash_type) ?> alert-dismissible fade show py-2 small" role="alert">
            <?= wk_h($wk_flash_msg) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Filters -->
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body py-2">
            <form method="GET" action="" class="row g-2 align-items-end">
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">Search</label>
                    <input type="text" name="search" value="<?= wk_h($fSearch) ?>" class="form-control form-control-sm" placeholder="Journal, Article ID, WK PE...">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">Process</label>
                    <select name="process" class="form-select form-select-sm">
                        <option value="">All Processes</option>
                        <?php foreach ($wk_process_options as $po): ?>
                            <option value="<?= wk_h($po) ?>" <?= $fProcess === $po ? 'selected' : '' ?>><?= wk_h($po) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-1">
                    <label class="form-label small fw-semibold mb-1">US/UK</label>
                    <select name="us_uk" class="form-select form-select-sm">
                        <option value="">All</option>
                        <option value="US" <?= $fUsUk === 'US' ? 'selected' : '' ?>>US</option>
                        <option value="UK" <?= $fUsUk === 'UK' ? 'selected' : '' ?>>UK</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">Employee</label>
                    <select name="employee" class="form-select form-select-sm">
                        <option value="">All Employees</option>
                        <?php foreach ($wk_employees as $emp): ?>
                            <option value="<?= wk_h($emp['username']) ?>" <?= $fEmployee === $emp['username'] ? 'selected' : '' ?>><?= wk_h($emp['name']) ?> (<?= wk_h($emp['username']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">From Date</label>
                    <input type="date" name="from_date" value="<?= wk_h($fFromDate) ?>" class="form-control form-control-sm">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">To Date</label>
                    <input type="date" name="to_date" value="<?= wk_h($fToDate) ?>" class="form-control form-control-sm">
                </div>
                <div class="col-md-1 d-flex gap-1">
                    <button type="submit" class="btn btn-primary btn-sm w-100"><i class="fas fa-filter"></i></button>
                    <a href="<?= wk_h(basename($_SERVER['PHP_SELF'])) ?>" class="btn btn-outline-secondary btn-sm"><i class="fas fa-undo"></i></a>
                </div>
            </form>
        </div>
    </div>

    <!-- CE Process Table -->
    <style>
        html body table.wk-process-compact thead th {
            font-size: 10.5px !important;
            padding: 6px 5px !important;
            white-space: nowrap !important;
        }
        html body table.wk-process-compact tbody td {
            font-size: 11px !important;
            padding: 3px 5px !important;
            vertical-align: middle !important;
        }
        html body table.wk-process-compact tbody td.uq-assign-cell {
            padding: 0 !important;
            min-width: 135px !important;
        }
        html body table.wk-process-compact tbody td .form-control-sm,
        html body table.wk-process-compact tbody td .form-select-sm {
            height: 24px !important;
            min-height: 24px !important;
            font-size: 11px !important;
            padding: 1px 4px !important;
            line-height: 1.2 !important;
        }
        html body table.wk-process-compact tbody td input[type="date"] {
            width: 104px !important;
        }
        html body table.wk-process-compact tbody td input[type="datetime-local"] {
            width: 120px !important;
            min-width: 120px !important;
            font-size: 10.5px !important;
        }
        html body table.wk-process-compact tbody td input[type="number"] {
            width: 54px !important;
        }
        html body table.wk-process-compact tbody td input[type="file"] {
            height: 22px !important;
            min-height: 22px !important;
            font-size: 10px !important;
            padding: 1px 3px !important;
        }
    </style>
    <div class="wk-table-card">
        <div class="table-responsive" style="max-height: 70vh;">
            <table class="table table-bordered table-hover align-middle mb-0 wk-table wk-jobs-table wk-process-compact">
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
                            <th style="min-width: 135px;"><?= wk_h($sc['label']) ?></th>
                            <th><?= wk_h($sc['count_label']) ?></th>
                        <?php endforeach; ?>
                        <th>Final Word Count</th>
                        <th>Status</th>
                        <th>Uploaded By</th>
                        <th>Uploaded Date</th>
                        <th>TAT</th>
                        <th>Moved</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($sample_rows as $row):
                        $recDateVal = !empty($row['rec_date']) ? $row['rec_date'] : date('Y-m-d');
                        $revDateVal = trim((string)($row['rev_date'] ?? ''));
                        $firstTat   = wk_calc_tat_days(date('Y-m-d'), $recDateVal, $revDateVal);
                        $endTat     = wk_calc_tat_days($row['uploaded_dt'] ?? '', $recDateVal, $revDateVal);
                        $rowStageMap = !empty($row['stage_data']) ? json_decode($row['stage_data'], true) : [];
                        if (!is_array($rowStageMap)) $rowStageMap = [];
                    ?>
                        <tr data-job-id="<?= (int)$row['id'] ?>">
                            <td><?= $row['sno'] ?></td>
                            <td class="text-nowrap">
                                <input type="date" data-field="rec_date" class="form-control form-control-sm wk-rec-date wk-row-input" value="<?= wk_h($recDateVal) ?>" style="width: 122px; font-size: 11px;">
                            </td>
                            <td class="text-nowrap">
                                <input type="date" data-field="rev_date" class="form-control form-control-sm wk-rev-date wk-row-input" value="<?= wk_h($revDateVal) ?>" style="width: 122px; font-size: 11px;">
                            </td>
                            <td class="wk-first-tat fw-semibold text-center"><?= $firstTat !== '' ? (int)$firstTat : '—' ?></td>
                            <?php $dispJournal = trim((string)$row['journal']) !== '' ? $row['journal'] : wk_extract_journal_from_article($row['article_id']); ?>
                            <td class="fw-semibold text-primary"><?= wk_h($dispJournal) ?></td>
                            <td class="fw-semibold"><?= wk_h($row['article_id']) ?></td>
                            <td>
                                <select data-field="jow_mail" class="form-select form-select-sm wk-row-input" style="min-width: 95px; font-size: 11px;">
                                    <?php $curJow = $row['jow_mail'] ?: 'Mail'; ?>
                                    <?php foreach ($wk_jow_mail_options as $jo): ?>
                                        <option value="<?= wk_h($jo) ?>" <?= $curJow === $jo ? 'selected' : '' ?>><?= wk_h($jo) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td><?= wk_h($row['wk_pe']) ?></td>
                            <td>
                                <select data-field="process" class="form-select form-select-sm wk-row-input" style="min-width: 90px; font-size: 11px;">
                                    <?php $curProc = $row['process'] ?: 'TE+CE'; ?>
                                    <?php foreach ($wk_process_options as $po): ?>
                                        <option value="<?= wk_h($po) ?>" <?= $curProc === $po ? 'selected' : '' ?>><?= wk_h($po) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td>
                                <select data-field="us_uk" class="form-select form-select-sm wk-row-input" style="min-width: 68px; font-size: 11px;">
                                    <?php $curUsUk = $row['us_uk'] ?: 'US'; ?>
                                    <?php foreach ($wk_us_uk_options as $uo): ?>
                                        <option value="<?= wk_h($uo) ?>" <?= $curUsUk === $uo ? 'selected' : '' ?>><?= wk_h($uo) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td>
                                <select data-field="remarks" class="form-select form-select-sm wk-remarks-select wk-row-input" style="width: 115px; min-width: 115px; font-size: 11px;">
                                    <option value="">Select</option>
                                    <?php foreach ($wk_remarks_options as $ro): ?>
                                        <option value="<?= wk_h($ro) ?>" <?= strcasecmp((string)$row['remarks'], $ro) === 0 ? 'selected' : '' ?>><?= wk_h($ro) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td style="min-width: 145px;">
                                <input type="file" data-field="notes_file" accept=".pdf,.doc,.docx,.xls,.xlsx,.csv" class="form-control form-control-sm mb-1 wk-row-file">
                                <input type="text" data-field="notes" class="form-control form-control-sm wk-row-input" value="<?= wk_h($row['notes']) ?>" placeholder="Notes...">
                                <?php if (!empty($row['notes_file'])): ?>
                                    <a href="../uploads/wk_ce_notes/<?= wk_h($row['notes_file']) ?>" target="_blank" class="small text-decoration-none d-inline-block mt-1"><i class="fas fa-paperclip me-1"></i>Attachment</a>
                                <?php endif; ?>
                            </td>
                            <td class="text-nowrap">
                                <input type="datetime-local" data-field="priority" class="form-control form-control-sm wk-row-input" value="<?= wk_h($row['priority']) ?>">
                            </td>
                            <?php foreach ($stage_cols as $sc): ?>
                                <?php
                                $stageKey = $sc['count_key'];
                                $assignedUser = '';
                                $assignedName = '';
                                $cellStatus   = 'Need to Assign';
                                $sStartTs     = '';
                                $sEndTs       = '';
                                $sPausedSec   = 0;
                                $sPauseStart  = '';
                                $sIsPaused    = false;
                                $sIsUq        = false;
                                if (!empty($rowStageMap[$stageKey]) && is_array($rowStageMap[$stageKey])) {
                                    $assignedUser = trim((string)($rowStageMap[$stageKey]['user'] ?? ''));
                                    $assignedName = trim((string)($rowStageMap[$stageKey]['name'] ?? ''));
                                    $cellStatus   = trim((string)($rowStageMap[$stageKey]['status'] ?? 'Need to Assign'));
                                    $sStartTs     = (string)($rowStageMap[$stageKey]['start_ts'] ?? '');
                                    $sEndTs       = (string)($rowStageMap[$stageKey]['end_ts'] ?? '');
                                    $sPausedSec   = (int)($rowStageMap[$stageKey]['paused_sec'] ?? 0);
                                    $sPauseStart  = (string)($rowStageMap[$stageKey]['pause_start_ts'] ?? '');
                                    $sIsPaused    = !empty($rowStageMap[$stageKey]['is_paused']);
                                    $sIsUq        = !empty($rowStageMap[$stageKey]['is_uq']);
                                } else {
                                    $rawEmp = trim((string)($row['emp'] ?? ''));
                                    if ($rawEmp !== '') {
                                        if (preg_match('/^(.*?)\s*\(([^)]+)\)$/', $rawEmp, $em)) {
                                            $assignedName = trim($em[1]);
                                            $assignedUser = trim($em[2]);
                                        } else {
                                            $assignedUser = $rawEmp;
                                            $assignedName = $rawEmp;
                                        }
                                    }
                                    if ($assignedUser !== '') {
                                        if ($row['stage_status'] === 'Completed') {
                                            $cellStatus = 'Completed';
                                        } elseif ($row['stage_status'] === 'In Process' || $row['stage_status'] === 'In Progress') {
                                            $cellStatus = 'In Progress';
                                        }
                                    }
                                }
                                ?>
                                <td class="uq-assign-cell <?= getUqAssignCellStateClass($assignedUser, $cellStatus) ?>"
                                    data-stage-key="<?= wk_h($stageKey) ?>"
                                    data-start-ts="<?= wk_h($sStartTs) ?>"
                                    data-end-ts="<?= wk_h($sEndTs) ?>"
                                    data-paused-sec="<?= (int)$sPausedSec ?>"
                                    data-pause-start-ts="<?= wk_h($sPauseStart) ?>"
                                    style="<?= getUqAssignCellInlineStyle($assignedUser, $cellStatus) ?>">
                                    <?php
                                    echo renderUqAssignCellInner([
                                        'assigned_user'              => $assignedUser,
                                        'assigned_name'              => $assignedName,
                                        'status'                     => $cellStatus,
                                        'is_tl_or_subtl'             => $wk_is_tl_or_subtl,
                                        'allow_self_assign'          => true,
                                        'only_assigned_can_complete' => true,
                                        'completed_clean'            => true,
                                        'show_pause_btn'             => true,
                                        'is_paused'                  => $sIsPaused,
                                        'current_username'           => $wk_current_username,
                                        'tms'                        => $wk_tms,
                                        'show_uq_checkbox'           => true,
                                        'is_uq_checked'              => $sIsUq,
                                        'uq_onchange'                => 'wkToggleUqFlag(this)',
                                        'select_class'               => 'wk-assign-select',
                                        'assign_onchange'            => "wkAssignMember(this, '{$stageKey}')",
                                        'ip_onchange'                => "wkToggleStageStatus(this, 'In Progress')",
                                        'done_onchange'              => "wkToggleStageStatus(this, 'Completed')",
                                        'pause_onclick'              => "wkToggleStagePause(this)",
                                        'placeholder'                => 'Assign Employee',
                                    ]);
                                    ?>
                                </td>
                                <td>
                                    <input type="number" data-field="<?= wk_h($stageKey) ?>" class="form-control form-control-sm text-center mx-auto wk-row-input" style="width: 68px; font-size: 11px;" value="<?= wk_h($row[$stageKey]) ?>">
                                </td>
                            <?php endforeach; ?>
                            <td><input type="number" data-field="final_wc" class="form-control form-control-sm text-center fw-bold wk-row-input" style="width: 75px; font-size: 11px;" value="<?= wk_h($row['final_wc']) ?>"></td>
                            <td>
                                <select data-field="status" class="form-select form-select-sm wk-row-input" style="width: 100px; min-width: 100px; font-size: 11px;">
                                    <option value="">Select</option>
                                    <?php foreach ($wk_status_options as $so): ?>
                                        <option value="<?= wk_h($so) ?>" <?= strcasecmp((string)$row['status'], $so) === 0 ? 'selected' : '' ?>><?= wk_h($so) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td>
                                <select data-field="uploaded_by" class="form-select form-select-sm wk-row-input" style="width: 110px; min-width: 110px; font-size: 11px;">
                                    <option value="">Select Employee</option>
                                    <?php foreach ($wk_employees as $emp): ?>
                                        <option value="<?= wk_h($emp['name']) ?>" <?= strcasecmp((string)$row['uploaded_by'], $emp['name']) === 0 ? 'selected' : '' ?>><?= wk_h($emp['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td class="text-nowrap">
                                <input type="date" data-field="uploaded_dt" class="form-control form-control-sm wk-uploaded-date wk-row-input" value="<?= wk_h($row['uploaded_dt']) ?>" style="width: 125px; font-size: 11px;">
                            </td>
                            <td class="wk-end-tat fw-semibold text-center"><?= $endTat !== '' ? (int)$endTat : '—' ?></td>
                            <td class="text-center">
                                <?php
                                    $isQueryRem = (strcasecmp((string)$row['remarks'], 'Query') === 0);
                                    $hasUpload  = (trim((string)$row['uploaded_by']) !== '' || trim((string)$row['uploaded_dt']) !== '');
                                    $canMove    = ($isQueryRem || $hasUpload);
                                    $moveAct    = $isQueryRem ? 'move_to_queries' : ($hasUpload ? 'move_to_upload' : 'move_to_queries');
                                    $moveTitle  = $isQueryRem ? 'Move to CE Queries' : ($hasUpload ? 'Move to CE Upload' : 'Select Query in Remarks or fill Uploaded By / Uploaded Date to enable Move');
                                ?>
                                <form method="POST" action="" class="d-inline wk-move-form">
                                    <input type="hidden" name="wk_action" class="wk-move-action" value="<?= $moveAct ?>">
                                    <input type="hidden" name="job_id" value="<?= (int)$row['id'] ?>">
                                    <button type="submit"
                                        class="btn btn-success btn-sm wk-move-btn"
                                        style="font-size: 11px; padding: 2px 10px; white-space: nowrap;"
                                        <?= $canMove ? '' : 'disabled' ?>
                                        title="<?= wk_h($moveTitle) ?>">
                                        <i class="fas fa-paper-plane me-1"></i>Move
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

<!-- Import Excel Modal (Article ID only) -->
<div class="modal fade" id="importWkCeExcelModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="" enctype="multipart/form-data">
                <input type="hidden" name="wk_action" value="import_excel">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title"><i class="fas fa-file-import me-2"></i>Import Article IDs from Excel / CSV</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Select Excel / CSV File (.xlsx, .csv)</label>
                        <input type="file" name="excel_file" accept=".xlsx,.csv" class="form-control form-control-sm" required>
                    </div>
                    <div class="small text-muted">
                        Only the <strong>Article ID</strong> column will be extracted and added to CE Process. Any other columns in the file will be ignored.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-upload me-1"></i>Import</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Add Job Modal (UI) -->
<div class="modal fade" id="addWkCeJobModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="" enctype="multipart/form-data">
                <input type="hidden" name="wk_action" value="add_job">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title"><i class="fas fa-plus-circle me-2"></i>Add WK-CE Job</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-2">
                        <div class="col-md-4"><label class="form-label small fw-semibold">Rec. Date</label><input type="date" name="rec_date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>"></div>
                        <div class="col-md-4"><label class="form-label small fw-semibold">Revised Date</label><input type="date" name="rev_date" class="form-control form-control-sm"></div>
                        <div class="col-md-4"><label class="form-label small fw-semibold">Journal</label><input type="text" name="journal" id="addWkCeJournal" class="form-control form-control-sm" placeholder="Auto from Article ID (e.g. IJMY)"></div>
                        <div class="col-md-4"><label class="form-label small fw-semibold">Article ID</label><input type="text" name="article_id" id="addWkCeArticleId" class="form-control form-control-sm" placeholder="e.g. IJMY_68_25"></div>
                        <div class="col-md-4"><label class="form-label small fw-semibold">JOW/Mail</label><select name="jow_mail" class="form-select form-select-sm"><?php foreach ($wk_jow_mail_options as $jo): ?><option <?= $jo === 'Mail' ? 'selected' : '' ?>><?= wk_h($jo) ?></option><?php endforeach; ?></select></div>
                        <div class="col-md-4"><label class="form-label small fw-semibold">WK PE</label><input type="text" name="wk_pe" class="form-control form-control-sm"></div>
                        <div class="col-md-4"><label class="form-label small fw-semibold">Process</label><select name="process" class="form-select form-select-sm"><?php foreach ($wk_process_options as $po): ?><option><?= wk_h($po) ?></option><?php endforeach; ?></select></div>
                        <div class="col-md-4"><label class="form-label small fw-semibold">US/UK</label><select name="us_uk" class="form-select form-select-sm"><?php foreach ($wk_us_uk_options as $uo): ?><option <?= $uo === 'US' ? 'selected' : '' ?>><?= wk_h($uo) ?></option><?php endforeach; ?></select></div>
                        <div class="col-md-4"><label class="form-label small fw-semibold">Priority</label><input type="datetime-local" name="priority" class="form-control form-control-sm"></div>
                        <div class="col-md-6"><label class="form-label small fw-semibold">Remarks</label><select name="remarks" class="form-select form-select-sm"><option value="">Select</option><?php foreach ($wk_remarks_options as $ro): ?><option><?= wk_h($ro) ?></option><?php endforeach; ?></select></div>
                        <div class="col-md-6"><label class="form-label small fw-semibold">Notes Attachment (PDF/Word/Excel)</label><input type="file" name="notes_file" accept=".pdf,.doc,.docx,.xls,.xlsx,.csv" class="form-control form-control-sm"></div>
                        <div class="col-12"><label class="form-label small fw-semibold">Notes</label><textarea name="notes" class="form-control form-control-sm" rows="2"></textarea></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-success btn-sm">Save Job</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
var wkIsTlOrSubtl = <?= $wk_is_tl_or_subtl ? 'true' : 'false' ?>;
var wkCurrentUser = <?= json_encode($wk_current_username) ?>;
function wkToggleUqFlag(chk) {
    var cell = chk.closest('td.uq-assign-cell');
    if (!cell) return;
    var lbl = chk.closest('.wk-uq-label');
    var ddWrap = cell.querySelector('.uq-assign-dropdown-wrap');
    var btn = cell.querySelector('.uq-btn-assign');
    var sel = cell.querySelector('select.wk-assign-select');
    if (lbl) {
        lbl.className = 'd-inline-flex align-items-center justify-content-center gap-1 ' + (chk.checked ? 'mb-0' : 'mb-1') + ' px-2 py-0 rounded border wk-uq-label ' + (chk.checked ? 'bg-primary border-primary' : 'bg-light border-secondary-subtle');
        lbl.style.setProperty('color', chk.checked ? '#ffffff' : '#0f172a', 'important');
        var sp = lbl.querySelector('span');
        if (sp) sp.style.setProperty('color', chk.checked ? '#ffffff' : '#0f172a', 'important');
    }
    if (chk.checked) {
        if (btn) btn.style.display = 'none';
        if (ddWrap) ddWrap.style.display = 'block';
        if (sel) sel.style.display = 'none';
    } else {
        if (sel) sel.style.display = '';
        if (ddWrap) ddWrap.style.display = 'none';
        if (btn) btn.style.display = 'inline-flex';
    }
    wkSaveRow(cell.closest('tr'));
}

function wkCanUpdateCell(cell) {
    if (wkIsTlOrSubtl) return true;
    var sel = cell ? cell.querySelector('select.wk-assign-select') : null;
    var assigned = sel ? (sel.getAttribute('data-assigned') || sel.value || '') : '';
    return assigned.trim().toLowerCase() !== '' && assigned.trim().toLowerCase() === String(wkCurrentUser || '').trim().toLowerCase();
}

function wkCollectStageData(tr) {
    var map = {};
    tr.querySelectorAll('td.uq-assign-cell[data-stage-key]').forEach(function (td) {
        var sk = td.getAttribute('data-stage-key');
        var sel = td.querySelector('select.wk-assign-select');
        var user = sel ? (sel.getAttribute('data-assigned') || sel.value || '') : '';
        var nameEl = td.querySelector('.uq-tm-name, .uq-completed-badge');
        var name = nameEl ? nameEl.textContent.replace('✓', '').trim() : user;
        var st = 'Need to Assign';
        if (td.classList.contains('uq-state-completed')) st = 'Completed';
        else if (td.classList.contains('uq-state-inprogress')) st = 'In Progress';
        var pBtn = td.querySelector('.uq-btn-pause');
        var isPaused = pBtn ? pBtn.classList.contains('is-paused') : false;
        var uqChk = td.querySelector('.wk-uq-chk');
        var isUq = uqChk ? !!uqChk.checked : false;
        map[sk] = {
            user: user,
            name: name,
            status: st,
            start_ts: td.getAttribute('data-start-ts') || '',
            end_ts: td.getAttribute('data-end-ts') || '',
            paused_sec: parseInt(td.getAttribute('data-paused-sec') || '0', 10) || 0,
            pause_start_ts: td.getAttribute('data-pause-start-ts') || '',
            is_paused: isPaused,
            is_uq: isUq
        };
    });
    return JSON.stringify(map);
}

function wkSaveRow(tr) {
    if (!tr) return;
    var jid = tr.getAttribute('data-job-id');
    if (!jid) return;
    var fd = new FormData();
    fd.append('wk_action', 'save_row');
    fd.append('job_id', jid);
    tr.querySelectorAll('.wk-row-input[data-field]').forEach(function (el) {
        fd.append(el.getAttribute('data-field'), el.value);
    });
    var fileEl = tr.querySelector('.wk-row-file');
    if (fileEl && fileEl.files && fileEl.files.length > 0) {
        fd.append('notes_file', fileEl.files[0]);
    }
    fd.append('stage_data', wkCollectStageData(tr));
    fetch('', { method: 'POST', body: fd });
}

function wkAssignMember(sel, stageKey) {
    var cell = sel.closest('td.uq-assign-cell');
    if (!cell) return;
    var val = sel.value;
    if (!val) {
        if (typeof uqResetCellToUnassigned === 'function') {
            uqResetCellToUnassigned(cell);
        }
        return;
    }
    var opt = sel.options[sel.selectedIndex];
    var name = (opt && opt.getAttribute('data-name')) ? opt.getAttribute('data-name') : val;
    var canUpdate = wkIsTlOrSubtl || (val.trim().toLowerCase() === String(wkCurrentUser || '').trim().toLowerCase());
    if (typeof uqOnMemberAssigned === 'function') {
        uqOnMemberAssigned(
            cell,
            val,
            name,
            wkIsTlOrSubtl,
            'Need to Assign',
            "wkToggleStageStatus(this, 'In Progress')",
            "wkToggleStageStatus(this, 'Completed')",
            canUpdate,
            "wkToggleStagePause(this)"
        );
    }
    wkSaveRow(cell.closest('tr'));
}

function wkToggleStageStatus(chk, targetState) {
    var cell = chk.closest('td.uq-assign-cell');
    if (!cell) return;
    if (!wkCanUpdateCell(cell)) {
        chk.checked = !chk.checked;
        alert('Only the assigned member or Team Lead can update this stage status.');
        return;
    }
    var pauseBtn = cell.querySelector('.uq-btn-pause');
    if (targetState === 'Completed' && chk.checked) {
        if (pauseBtn && pauseBtn.classList.contains('is-paused')) {
            chk.checked = false;
            alert('Please resume the paused timer before marking as Completed.');
            return;
        }
        var nowSec = Math.floor(Date.now() / 1000);
        if (!cell.getAttribute('data-start-ts')) {
            cell.setAttribute('data-start-ts', String(nowSec));
        }
        cell.setAttribute('data-end-ts', String(nowSec));
        var sel = cell.querySelector('select.wk-assign-select');
        var assignedUser = sel ? (sel.getAttribute('data-assigned') || sel.value || '') : '';
        var nameEl = cell.querySelector('.uq-tm-name');
        var displayName = nameEl ? nameEl.textContent.trim() : assignedUser;
        if (typeof uqSetCompletedCleanView === 'function') {
            uqSetCompletedCleanView(cell, displayName, assignedUser, wkIsTlOrSubtl);
        }
        wkSaveRow(cell.closest('tr'));
        return;
    }
    var newState = 'Need to Assign';
    if (targetState === 'Completed') {
        newState = chk.checked ? 'Completed' : 'In Progress';
    } else if (targetState === 'In Progress') {
        newState = chk.checked ? 'In Progress' : 'Need to Assign';
        var nowSec2 = Math.floor(Date.now() / 1000);
        if (chk.checked) {
            if (!cell.getAttribute('data-start-ts')) {
                cell.setAttribute('data-start-ts', String(nowSec2));
            }
            cell.setAttribute('data-end-ts', '');
        } else {
            cell.setAttribute('data-start-ts', '');
            cell.setAttribute('data-end-ts', '');
            cell.setAttribute('data-paused-sec', '0');
            cell.setAttribute('data-pause-start-ts', '');
        }
    }
    if (typeof uqSetCellState === 'function') {
        uqSetCellState(cell, newState);
    }
    if (typeof uqSyncCheckboxesFromState === 'function') {
        uqSyncCheckboxesFromState(cell, newState);
    }
    if (pauseBtn) {
        var isIp = (newState === 'In Progress');
        pauseBtn.disabled = !isIp;
        if (!isIp) {
            pauseBtn.classList.remove('is-paused');
            pauseBtn.setAttribute('data-paused', '0');
            pauseBtn.innerHTML = '<i class="fas fa-pause"></i>';
            pauseBtn.title = 'Start In Progress first to Pause';
        } else {
            pauseBtn.title = 'Pause Timer';
        }
    }
    wkSaveRow(cell.closest('tr'));
}

function wkToggleStagePause(btn) {
    var cell = btn.closest('td.uq-assign-cell');
    if (!cell) return;
    if (!wkCanUpdateCell(cell)) {
        alert('Only the assigned member or Team Lead can pause or resume this stage.');
        return;
    }
    var isPaused = !btn.classList.contains('is-paused');
    var nowP = Math.floor(Date.now() / 1000);
    if (isPaused) {
        cell.setAttribute('data-pause-start-ts', String(nowP));
    } else {
        var ps = parseInt(cell.getAttribute('data-pause-start-ts') || '0', 10);
        var prevPaused = parseInt(cell.getAttribute('data-paused-sec') || '0', 10) || 0;
        if (ps > 0 && nowP > ps) {
            cell.setAttribute('data-paused-sec', String(prevPaused + (nowP - ps)));
        }
        cell.setAttribute('data-pause-start-ts', '');
    }
    btn.classList.toggle('is-paused', isPaused);
    btn.setAttribute('data-paused', isPaused ? '1' : '0');
    btn.title = isPaused ? 'Paused - Click to Resume' : 'Pause Timer';
    btn.innerHTML = '<i class="fas ' + (isPaused ? 'fa-play' : 'fa-pause') + '"></i>';
    var doneChk = cell.querySelector('.uq-chk-done');
    if (doneChk) {
        doneChk.disabled = isPaused;
        doneChk.style.cursor = isPaused ? 'not-allowed' : '';
        doneChk.style.opacity = isPaused ? '0.65' : '';
    }
    wkSaveRow(cell.closest('tr'));
}

function wkSortRowsByCompletionDesc() {
    var tbody = document.querySelector('table.wk-process-compact tbody');
    if (!tbody) return;
    var rows = Array.from(tbody.querySelectorAll('tr'));
    function rowScore(tr) {
        var completed = tr.querySelectorAll('td.uq-assign-cell.uq-state-completed').length;
        var inProg    = tr.querySelectorAll('td.uq-assign-cell.uq-state-inprogress').length;
        return completed * 100 + inProg;
    }
    rows.sort(function (a, b) {
        return rowScore(b) - rowScore(a);
    });
    rows.forEach(function (tr) { tbody.appendChild(tr); });
}

document.addEventListener('DOMContentLoaded', function () {
    function calcDaysDiff(targetStr, recStr, revStr) {
        var baseStr = (revStr && revStr.trim() !== '') ? revStr.trim() : (recStr ? recStr.trim() : '');
        if (!baseStr || !targetStr) return '—';
        var d1 = new Date(baseStr + 'T00:00:00');
        var d2 = new Date(targetStr + 'T00:00:00');
        if (isNaN(d1.getTime()) || isNaN(d2.getTime())) return '—';
        return String(Math.round((d2 - d1) / 86400000));
    }

    function updateRowTats(tr) {
        if (!tr) return;
        var recEl = tr.querySelector('.wk-rec-date');
        var revEl = tr.querySelector('.wk-rev-date');
        var upEl  = tr.querySelector('.wk-uploaded-date');
        var firstTatEl = tr.querySelector('.wk-first-tat');
        var endTatEl   = tr.querySelector('.wk-end-tat');
        var todayStr   = new Date().toISOString().slice(0, 10);
        var recVal = recEl ? recEl.value : '';
        var revVal = revEl ? revEl.value : '';
        var upVal  = upEl ? upEl.value : '';
        if (firstTatEl) firstTatEl.textContent = calcDaysDiff(todayStr, recVal, revVal);
        if (endTatEl)   endTatEl.textContent   = calcDaysDiff(upVal, recVal, revVal);
    }

    document.querySelectorAll('.wk-rec-date, .wk-rev-date, .wk-uploaded-date').forEach(function (inp) {
        inp.addEventListener('change', function () {
            updateRowTats(this.closest('tr'));
        });
    });

    function updateMoveButtonState(tr) {
        if (!tr) return;
        var moveBtn = tr.querySelector('.wk-move-btn');
        var actInp  = tr.querySelector('.wk-move-action');
        if (!moveBtn || !actInp) return;

        var remSel = tr.querySelector('.wk-remarks-select');
        var upBy   = tr.querySelector('[data-field="uploaded_by"]');
        var upDt   = tr.querySelector('[data-field="uploaded_dt"]');

        var isQuery   = remSel && remSel.value.trim().toLowerCase() === 'query';
        var hasUpload = (upBy && upBy.value.trim() !== '') || (upDt && upDt.value.trim() !== '');

        if (isQuery) {
            actInp.value = 'move_to_queries';
            moveBtn.disabled = false;
            moveBtn.title = 'Move to CE Queries';
        } else if (hasUpload) {
            actInp.value = 'move_to_upload';
            moveBtn.disabled = false;
            moveBtn.title = 'Move to CE Upload';
        } else {
            actInp.value = 'move_to_queries';
            moveBtn.disabled = true;
            moveBtn.title = 'Select Query in Remarks or fill Uploaded By / Uploaded Date to enable Move';
        }
    }

    document.querySelectorAll('.wk-remarks-select, [data-field="uploaded_by"], [data-field="uploaded_dt"]').forEach(function (el) {
        el.addEventListener('change', function () {
            updateMoveButtonState(this.closest('tr'));
        });
    });

    document.querySelectorAll('.wk-row-input, .wk-row-file').forEach(function (el) {
        el.addEventListener('change', function () {
            wkSaveRow(this.closest('tr'));
        });
    });

    document.querySelectorAll('.wk-move-form').forEach(function (frm) {
        frm.addEventListener('submit', function (e) {
            var tr = this.closest('tr');
            var remSel = tr ? tr.querySelector('.wk-remarks-select') : null;
            var upBy   = tr ? tr.querySelector('[data-field="uploaded_by"]') : null;
            var upDt   = tr ? tr.querySelector('[data-field="uploaded_dt"]') : null;
            var isQuery   = remSel && remSel.value.trim().toLowerCase() === 'query';
            var hasUpload = (upBy && upBy.value.trim() !== '') || (upDt && upDt.value.trim() !== '');

            if (!isQuery && !hasUpload) {
                e.preventDefault();
                alert('Select Query in Remarks or fill Uploaded By / Uploaded Date to Move.');
                return;
            }
            var actInp = frm.querySelector('.wk-move-action');
            if (actInp) {
                actInp.value = isQuery ? 'move_to_queries' : 'move_to_upload';
            }
            // Attach all current row values to the move form so they persist into CE Queries / CE Upload
            tr.querySelectorAll('.wk-row-input[data-field]').forEach(function (el) {
                var h = document.createElement('input');
                h.type = 'hidden';
                h.name = el.getAttribute('data-field');
                h.value = el.value;
                frm.appendChild(h);
            });
            var sd = document.createElement('input');
            sd.type = 'hidden';
            sd.name = 'stage_data';
            sd.value = wkCollectStageData(tr);
            frm.appendChild(sd);
        });
    });
    var addArtInp = document.getElementById('addWkCeArticleId');
    var addJrnInp = document.getElementById('addWkCeJournal');
    if (addArtInp && addJrnInp) {
        var jrnManuallyEdited = false;
        addJrnInp.addEventListener('input', function () {
            jrnManuallyEdited = (this.value.trim() !== '');
        });
        addArtInp.addEventListener('input', function () {
            if (jrnManuallyEdited) return;
            var val = this.value.trim();
            var jrn = '';
            if (val.indexOf('_') !== -1) {
                jrn = val.split('_')[0].trim();
            } else {
                var m = val.match(/^([A-Za-z]+)/);
                if (m) jrn = m[1];
            }
            addJrnInp.value = jrn;
        });
    }
});
</script>
