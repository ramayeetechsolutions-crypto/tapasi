<?php
require __DIR__ . '/wk_ce_layout.php';

// Ensure wk_client_reports table exists
if (isset($mysqli) && $mysqli instanceof mysqli) {
    $mysqli->query("CREATE TABLE IF NOT EXISTS `wk_client_reports` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `report_rcd` VARCHAR(100) NOT NULL DEFAULT '',
        `report_date` VARCHAR(50) NOT NULL DEFAULT '',
        `journal` VARCHAR(255) NOT NULL DEFAULT '',
        `pubcode` VARCHAR(100) NOT NULL DEFAULT '',
        `sr_pe` VARCHAR(100) NOT NULL DEFAULT '',
        `pe` VARCHAR(100) NOT NULL DEFAULT '',
        `vendor` VARCHAR(100) NOT NULL DEFAULT 'TAPASI',
        `concern_type` VARCHAR(150) NOT NULL DEFAULT '',
        `short_desc` TEXT,
        `vendor_comments` TEXT,
        `error_accepted` VARCHAR(20) NOT NULL DEFAULT '',
        `root_cause` TEXT,
        `corrective_action` TEXT,
        `error_done_by` VARCHAR(150) NOT NULL DEFAULT '',
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // Seed initial sample rows if table is empty
    $cntRes = $mysqli->query("SELECT COUNT(*) AS cnt FROM `wk_client_reports`");
    if ($cntRes && ($cntRow = $cntRes->fetch_assoc()) && (int)$cntRow['cnt'] === 0) {
        $seedSql = "INSERT INTO `wk_client_reports`
            (`report_rcd`, `report_date`, `journal`, `pubcode`, `sr_pe`, `pe`, `vendor`, `concern_type`, `short_desc`, `vendor_comments`, `error_accepted`, `root_cause`, `corrective_action`, `error_done_by`) VALUES
            ('08/10/2026 (For Sep 2026)', '2026-09-10', 'Journal of Minimal Access Surgery', 'JMAS', 'Azhar', 'Trupti', 'TAPASI', 'Quality: TECE', 'JMAS_450_25 : CRF query not raised for author Rebecca Fish', 'CRF query', 'Yes', 'We mistakenly copied the incorrect author name when inserting author query', 'We will be more vigilant and thorough in cross-checking CRF requirements moving forward to prevent this from happening again.', 'Nalini'),
            ('08/10/2026 (For Sep 2026)', '2026-09-14', 'Journal of Madras Medical College - Medicine', 'JMMC', 'Sanjiv', 'Laxmikant', 'TAPASI', 'Quality: TECE', 'JMMCMED_32_26 | Figures were renumbered but actual figures were kept as is due to which there was mismatch', 'Figures renumbered', 'No', 'We have renumbered in figure citations as well as the figure legends, and we have raised a reordering query in the text accordingly.', '', 'Saranya')";
        $mysqli->query($seedSql);
    }
}

$flashMsg  = '';
$flashType = 'success';

// Handle POST Actions: Add, Edit, Upload Excel
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($mysqli) && $mysqli instanceof mysqli) {
    $formAction = $_POST['wk_action'] ?? '';

    if ($formAction === 'add_entry') {
        $stmt = $mysqli->prepare("INSERT INTO `wk_client_reports`
            (`report_rcd`, `report_date`, `journal`, `pubcode`, `sr_pe`, `pe`, `vendor`, `concern_type`, `short_desc`, `vendor_comments`, `error_accepted`, `root_cause`, `corrective_action`, `error_done_by`)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        if ($stmt) {
            $report_rcd        = trim($_POST['report_rcd'] ?? '');
            $report_date       = trim($_POST['report_date'] ?? '');
            $journal           = trim($_POST['journal'] ?? '');
            $pubcode           = trim($_POST['pubcode'] ?? '');
            $sr_pe             = trim($_POST['sr_pe'] ?? '');
            $pe                = trim($_POST['pe'] ?? '');
            $vendor            = trim($_POST['vendor'] ?? 'TAPASI');
            $concern_type      = trim($_POST['concern_type'] ?? '');
            $short_desc        = trim($_POST['short_desc'] ?? '');
            $vendor_comments   = trim($_POST['vendor_comments'] ?? '');
            $error_accepted    = trim($_POST['error_accepted'] ?? '');
            $root_cause        = trim($_POST['root_cause'] ?? '');
            $corrective_action = trim($_POST['corrective_action'] ?? '');
            $error_done_by     = trim($_POST['error_done_by'] ?? '');

            $stmt->bind_param("ssssssssssssss", $report_rcd, $report_date, $journal, $pubcode, $sr_pe, $pe, $vendor, $concern_type, $short_desc, $vendor_comments, $error_accepted, $root_cause, $corrective_action, $error_done_by);
            if ($stmt->execute()) {
                $flashMsg = 'Client report entry added successfully.';
            } else {
                $flashMsg = 'Failed to add entry: ' . $stmt->error;
                $flashType = 'danger';
            }
            $stmt->close();
        }
    } elseif ($formAction === 'edit_entry') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $stmt = $mysqli->prepare("UPDATE `wk_client_reports` SET
                `report_rcd` = ?, `report_date` = ?, `journal` = ?, `pubcode` = ?, `sr_pe` = ?, `pe` = ?,
                `vendor` = ?, `concern_type` = ?, `short_desc` = ?, `vendor_comments` = ?,
                `error_accepted` = ?, `root_cause` = ?, `corrective_action` = ?, `error_done_by` = ?
                WHERE `id` = ?");
            if ($stmt) {
                $report_rcd        = trim($_POST['report_rcd'] ?? '');
                $report_date       = trim($_POST['report_date'] ?? '');
                $journal           = trim($_POST['journal'] ?? '');
                $pubcode           = trim($_POST['pubcode'] ?? '');
                $sr_pe             = trim($_POST['sr_pe'] ?? '');
                $pe                = trim($_POST['pe'] ?? '');
                $vendor            = trim($_POST['vendor'] ?? 'TAPASI');
                $concern_type      = trim($_POST['concern_type'] ?? '');
                $short_desc        = trim($_POST['short_desc'] ?? '');
                $vendor_comments   = trim($_POST['vendor_comments'] ?? '');
                $error_accepted    = trim($_POST['error_accepted'] ?? '');
                $root_cause        = trim($_POST['root_cause'] ?? '');
                $corrective_action = trim($_POST['corrective_action'] ?? '');
                $error_done_by     = trim($_POST['error_done_by'] ?? '');

                $stmt->bind_param("ssssssssssssssi", $report_rcd, $report_date, $journal, $pubcode, $sr_pe, $pe, $vendor, $concern_type, $short_desc, $vendor_comments, $error_accepted, $root_cause, $corrective_action, $error_done_by, $id);
                if ($stmt->execute()) {
                    $flashMsg = 'Client report entry updated successfully.';
                } else {
                    $flashMsg = 'Failed to update entry: ' . $stmt->error;
                    $flashType = 'danger';
                }
                $stmt->close();
            }
        }
    } elseif ($formAction === 'delete_entry') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $stmt = $mysqli->prepare("DELETE FROM `wk_client_reports` WHERE `id` = ?");
            if ($stmt) {
                $stmt->bind_param("i", $id);
                if ($stmt->execute()) {
                    $flashMsg = 'Client report entry deleted successfully.';
                } else {
                    $flashMsg = 'Failed to delete entry: ' . $stmt->error;
                    $flashType = 'danger';
                }
                $stmt->close();
            }
        }
    } elseif ($formAction === 'update_report_rcd') {
        $id = (int)($_POST['id'] ?? 0);
        $report_rcd = trim($_POST['report_rcd'] ?? '');
        if ($id > 0) {
            $stmt = $mysqli->prepare("UPDATE `wk_client_reports` SET `report_rcd` = ? WHERE `id` = ?");
            if ($stmt) {
                $stmt->bind_param("si", $report_rcd, $id);
                $stmt->execute();
                $stmt->close();
            }
        }
    } elseif ($formAction === 'upload_excel') {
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
                        $flashMsg = 'Excel parse error: ' . \Shuchkin\SimpleXLSX::parseError();
                        $flashType = 'danger';
                    }
                } else {
                    $flashMsg = 'SimpleXLSX library not found.';
                    $flashType = 'danger';
                }
            } elseif ($ext === 'csv') {
                if (($handle = fopen($tmpPath, 'r')) !== false) {
                    while (($data = fgetcsv($handle)) !== false) {
                        $rows[] = $data;
                    }
                    fclose($handle);
                }
            } else {
                $flashMsg = 'Please upload a valid .xlsx or .csv file.';
                $flashType = 'danger';
            }

            if (!empty($rows)) {
                // Detect header row & column indices
                $headerRow = array_map(function ($v) {
                    return strtolower(trim((string)$v));
                }, $rows[0]);

                $findCol = function (array $hdr, array $needles) {
                    foreach ($hdr as $idx => $col) {
                        foreach ($needles as $n) {
                            if (strpos($col, $n) !== false) {
                                return $idx;
                            }
                        }
                    }
                    return null;
                };

                $idxDate    = $findCol($headerRow, ['date']);
                $idxJournal = $findCol($headerRow, ['journal']);
                $idxPubcode = $findCol($headerRow, ['pubcode']);
                $idxSrPe    = $findCol($headerRow, ['sr. pe', 'sr pe', 'sr_pe']);
                $idxPe      = null;
                foreach ($headerRow as $idx => $col) {
                    if ($col === 'pe' || (strpos($col, 'pe') !== false && strpos($col, 'sr') === false && strpos($col, 'type') === false)) {
                        $idxPe = $idx;
                        break;
                    }
                }
                $idxVendor  = $findCol($headerRow, ['vendor']);
                $idxConcern = $findCol($headerRow, ['type of concern', 'concern']);
                $idxDesc    = $findCol($headerRow, ['short description', 'description']);

                // Fallback positional mapping if headers start directly with Date -> Short description of concern
                $hasHeader = ($idxDate !== null || $idxJournal !== null || $idxPubcode !== null || $idxDesc !== null);
                $startIdx  = $hasHeader ? 1 : 0;
                if (!$hasHeader) {
                    $idxDate = 0; $idxJournal = 1; $idxPubcode = 2; $idxSrPe = 3;
                    $idxPe = 4; $idxVendor = 5; $idxConcern = 6; $idxDesc = 7;
                }

                $ins = $mysqli->prepare("INSERT INTO `wk_client_reports`
                    (`report_rcd`, `report_date`, `journal`, `pubcode`, `sr_pe`, `pe`, `vendor`, `concern_type`, `short_desc`)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $imported = 0;
                if ($ins) {
                    for ($i = $startIdx; $i < count($rows); $i++) {
                        $r = $rows[$i];
                        $nonEmpty = array_filter($r, fn($v) => trim((string)$v) !== '');
                        if (empty($nonEmpty)) {
                            continue;
                        }
                        $rRcd     = '';
                        $rDate    = ($idxDate !== null && isset($r[$idxDate])) ? trim((string)$r[$idxDate]) : '';
                        if ($rDate !== '') {
                            $rDate = preg_replace('/\s+\d{2}:\d{2}(:\d{2})?$/', '', $rDate);
                        }
                        $rJournal = ($idxJournal !== null && isset($r[$idxJournal])) ? trim((string)$r[$idxJournal]) : '';
                        $rPubcode = ($idxPubcode !== null && isset($r[$idxPubcode])) ? trim((string)$r[$idxPubcode]) : '';
                        $rSrPe    = ($idxSrPe !== null && isset($r[$idxSrPe])) ? trim((string)$r[$idxSrPe]) : '';
                        $rPe      = ($idxPe !== null && isset($r[$idxPe])) ? trim((string)$r[$idxPe]) : '';
                        $rVendor  = ($idxVendor !== null && isset($r[$idxVendor])) ? trim((string)$r[$idxVendor]) : 'TAPASI';
                        $rConcern = ($idxConcern !== null && isset($r[$idxConcern])) ? trim((string)$r[$idxConcern]) : '';
                        $rDesc    = ($idxDesc !== null && isset($r[$idxDesc])) ? trim((string)$r[$idxDesc]) : '';

                        $ins->bind_param("sssssssss", $rRcd, $rDate, $rJournal, $rPubcode, $rSrPe, $rPe, $rVendor, $rConcern, $rDesc);
                        if ($ins->execute()) {
                            $imported++;
                        }
                    }
                    $ins->close();
                }
                if ($flashType !== 'danger') {
                    $flashMsg = "Imported $imported row(s) from Excel successfully. You can now edit Report Rcd and other columns.";
                }
            }
        } else {
            $flashMsg = 'Please choose an Excel (.xlsx or .csv) file to upload.';
            $flashType = 'danger';
        }
    }
}

// Filters
$fSearch   = trim($_GET['search'] ?? '');
$fConcern  = trim($_GET['concern_type'] ?? '');
$fAccepted = trim($_GET['accepted'] ?? '');
$fFromDate = trim($_GET['from_date'] ?? '');
$fToDate   = trim($_GET['to_date'] ?? '');

$whereClauses = ['1=1'];
$params = [];
$types  = '';

if ($fSearch !== '') {
    $like = '%' . $fSearch . '%';
    $whereClauses[] = "(`report_rcd` LIKE ? OR `pubcode` LIKE ? OR `journal` LIKE ? OR `pe` LIKE ? OR `sr_pe` LIKE ? OR `error_done_by` LIKE ? OR `short_desc` LIKE ?)";
    for ($k = 0; $k < 7; $k++) {
        $params[] = $like;
        $types   .= 's';
    }
}
if ($fConcern !== '') {
    $whereClauses[] = "`concern_type` = ?";
    $params[] = $fConcern;
    $types   .= 's';
}
if ($fAccepted !== '') {
    $whereClauses[] = "`error_accepted` = ?";
    $params[] = $fAccepted;
    $types   .= 's';
}
if ($fFromDate !== '') {
    $whereClauses[] = "`report_date` >= ?";
    $params[] = $fFromDate;
    $types   .= 's';
}
if ($fToDate !== '') {
    $whereClauses[] = "`report_date` <= ?";
    $params[] = $fToDate;
    $types   .= 's';
}

$client_reports = [];
if (isset($mysqli) && $mysqli instanceof mysqli) {
    $sql = "SELECT * FROM `wk_client_reports` WHERE " . implode(' AND ', $whereClauses) . " ORDER BY id DESC";
    $stmt = $mysqli->prepare($sql);
    if ($stmt) {
        if (!empty($params)) {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $client_reports[] = $row;
        }
        $stmt->close();
    }
}
?>
    <style>
        html body #wkClientReportTable td.wk-wrap-col,
        html body #wkClientReportTable th.wk-wrap-col {
            min-width: 240px !important;
            max-width: 280px !important;
            width: 260px !important;
            white-space: normal !important;
            word-wrap: break-word !important;
            word-break: break-word !important;
            overflow-wrap: break-word !important;
            line-height: 1.35 !important;
        }
    </style>
    <div class="wk-ce-header-bar">
        <h4 class="text-white mb-0" style="color: #ffffff !important;"><i class="fas fa-table me-2"></i>Client Report (WK-CE)</h4>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-primary btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#uploadClientReportModal">
                <i class="fas fa-file-upload me-1"></i> Upload Excel
            </button>
            <button type="button" class="btn btn-success btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#addClientReportModal">
                <i class="fas fa-plus me-1"></i> Add Entry
            </button>
        </div>
    </div>

    <?php if ($flashMsg !== ''): ?>
        <div class="alert alert-<?= wk_h($flashType) ?> alert-dismissible fade show py-2 small" role="alert">
            <?= wk_h($flashMsg) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body py-2">
            <form method="GET" action="" class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label class="form-label small fw-semibold mb-1">Search</label>
                    <input type="text" name="search" value="<?= wk_h($fSearch) ?>" class="form-control form-control-sm" placeholder="Pubcode, Journal, PE, Error done by...">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">Type of Concern</label>
                    <select name="concern_type" class="form-select form-select-sm">
                        <option value="">All</option>
                        <option value="Quality: TECE" <?= $fConcern === 'Quality: TECE' ? 'selected' : '' ?>>Quality: TECE</option>
                        <option value="TAT" <?= $fConcern === 'TAT' ? 'selected' : '' ?>>TAT</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">Accepted?</label>
                    <select name="accepted" class="form-select form-select-sm">
                        <option value="">All</option>
                        <option value="Yes" <?= $fAccepted === 'Yes' ? 'selected' : '' ?>>Yes</option>
                        <option value="No" <?= $fAccepted === 'No' ? 'selected' : '' ?>>No</option>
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
                <div class="col-md-12 d-flex justify-content-end gap-2 mt-2">
                    <a href="<?= wk_h(basename($_SERVER['PHP_SELF'])) ?>" class="btn btn-outline-secondary btn-sm px-3">
                        <i class="fas fa-rotate-left me-1"></i> Reset
                    </a>
                    <button type="submit" class="btn btn-primary btn-sm px-3">
                        <i class="fas fa-filter me-1"></i> Apply Filters
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div class="wk-table-card">
        <div class="table-responsive" style="max-height: 70vh;">
            <table id="wkClientReportTable" class="table table-bordered table-hover align-middle mb-0 wk-table">
                <thead style="position: sticky; top: 0; z-index: 5;">
                    <tr>
                        <th>Report Rcd</th>
                        <th>Date</th>
                        <th>Journal (Auto generated)</th>
                        <th>Pubcode (First enter here)</th>
                        <th>Sr. PE</th>
                        <th>PE</th>
                        <th>Vendor</th>
                        <th>Type of concern</th>
                        <th class="wk-wrap-col">Short description of concern</th>
                        <th>Vendor Comments</th>
                        <th>Error accepted by Vendor? (Yes/No)</th>
                        <th class="wk-wrap-col">Root cause</th>
                        <th class="wk-wrap-col">Corrective action</th>
                        <th>Error done by</th>
                        <th class="no-export">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($client_reports)): ?>
                        <tr><td colspan="15" class="text-center text-muted py-4">No client report records found.</td></tr>
                    <?php else: ?>
                        <?php foreach ($client_reports as $cr):
                            $rcdDateVal  = '';
                            $rcdMonthVal = '';
                            $rawRcd      = trim((string)$cr['report_rcd']);
                            if (preg_match('/(\d{2})\/(\d{2})\/(\d{4})/', $rawRcd, $dm)) {
                                $rcdDateVal = $dm[3] . '-' . $dm[2] . '-' . $dm[1];
                            }
                            if (preg_match('/For\s+([A-Za-z]{3})\s+(\d{4})/i', $rawRcd, $mm)) {
                                $ts = strtotime('1 ' . $mm[1] . ' ' . $mm[2]);
                                if ($ts !== false) {
                                    $rcdMonthVal = date('Y-m', $ts);
                                }
                            }
                        ?>
                            <tr>
                                <td class="text-nowrap" style="width: 132px; min-width: 132px;">
                                    <div class="d-flex flex-column gap-1 wk-rcd-group" data-id="<?= (int)$cr['id'] ?>">
                                        <input type="date" class="form-control form-control-sm wk-rcd-date" value="<?= wk_h($rcdDateVal) ?>" title="Report Rcd Date" style="width: 124px; height: 22px; min-height: 22px; font-size: 10.5px; padding: 1px 4px;">
                                        <input type="month" class="form-control form-control-sm wk-rcd-month" value="<?= wk_h($rcdMonthVal) ?>" title="For Month (e.g. Sep 2026)" style="width: 124px; height: 22px; min-height: 22px; font-size: 10.5px; padding: 1px 4px;">
                                    </div>
                                </td>
                                <?php
                                    $dispDate = preg_replace('/\s+\d{2}:\d{2}(:\d{2})?$/', '', trim((string)$cr['report_date']));
                                ?>
                                <td class="text-nowrap"><?= wk_h($dispDate) ?></td>
                                <td class="text-start fw-semibold text-primary"><?= wk_h($cr['journal']) ?></td>
                                <td class="fw-bold"><?= wk_h($cr['pubcode']) ?></td>
                                <td><?= wk_h($cr['sr_pe']) ?></td>
                                <td><?= wk_h($cr['pe']) ?></td>
                                <td><span class="badge bg-dark"><?= wk_h($cr['vendor']) ?></span></td>
                                <td class="text-nowrap"><span class="badge bg-info text-dark"><?= wk_h($cr['concern_type']) ?></span></td>
                                <td class="text-start wk-wrap-col"><?= wk_h($cr['short_desc']) ?></td>
                                <td><?= $cr['vendor_comments'] !== '' ? wk_h($cr['vendor_comments']) : '<span class="text-muted">—</span>' ?></td>
                                <td>
                                    <?php if ($cr['error_accepted'] !== ''): ?>
                                        <span class="badge <?= $cr['error_accepted'] === 'Yes' ? 'bg-danger' : 'bg-success' ?>">
                                            <?= wk_h($cr['error_accepted']) ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted">—</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-start wk-wrap-col"><?= $cr['root_cause'] !== '' ? wk_h($cr['root_cause']) : '<span class="text-muted">—</span>' ?></td>
                                <td class="text-start wk-wrap-col"><?= $cr['corrective_action'] !== '' ? wk_h($cr['corrective_action']) : '<span class="text-muted">—</span>' ?></td>
                                <td class="fw-semibold"><?= $cr['error_done_by'] !== '' ? wk_h($cr['error_done_by']) : '<span class="text-muted">—</span>' ?></td>
                                <td class="text-center text-nowrap">
                                    <div class="d-inline-flex gap-1">
                                        <button type="button" class="btn btn-outline-primary btn-sm wk-edit-btn"
                                            data-row='<?= htmlspecialchars(json_encode($cr, JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8') ?>'
                                            data-bs-toggle="modal" data-bs-target="#editClientReportModal">
                                            <i class="fas fa-edit"></i> Edit
                                        </button>
                                        <form method="POST" action="" class="d-inline" onsubmit="return confirm('Are you sure you want to delete this entry?');">
                                            <input type="hidden" name="wk_action" value="delete_entry">
                                            <input type="hidden" name="id" value="<?= (int)$cr['id'] ?>">
                                            <button type="submit" class="btn btn-outline-danger btn-sm">
                                                <i class="fas fa-trash-alt"></i> Delete
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Upload Excel Modal (Date to Short description of concern) -->
<div class="modal fade" id="uploadClientReportModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="" enctype="multipart/form-data">
                <input type="hidden" name="wk_action" value="upload_excel">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title"><i class="fas fa-file-upload me-2"></i>Upload Client Report Excel</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted mb-2">
                        Upload an <strong>.xlsx</strong> or <strong>.csv</strong> file containing columns from <strong>Date</strong> to <strong>Short description of concern</strong>:
                        <br><code>Date | Journal (Auto generated) | Pubcode (First enter here) | Sr. PE | PE | Vendor | Type of concern | Short description of concern</code>
                    </p>
                    <input type="file" name="excel_file" accept=".xlsx,.csv" class="form-control form-control-sm" required>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-upload me-1"></i> Upload &amp; Import</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Add Client Report Entry Modal -->
<div class="modal fade" id="addClientReportModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="">
                <input type="hidden" name="wk_action" value="add_entry">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title"><i class="fas fa-plus-circle me-2"></i>Add Client Report Entry</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-2">
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Report Rcd (Date &amp; For Month)</label>
                            <input type="hidden" name="report_rcd" id="add_report_rcd">
                            <div class="d-flex gap-1">
                                <input type="date" id="add_rcd_date" class="form-control form-control-sm" title="Report Rcd Date">
                                <input type="month" id="add_rcd_month" class="form-control form-control-sm" title="For Month">
                            </div>
                        </div>
                        <div class="col-md-4"><label class="form-label small fw-semibold">Date</label><input type="date" name="report_date" class="form-control form-control-sm"></div>
                        <div class="col-md-4"><label class="form-label small fw-semibold">Pubcode</label><input type="text" name="pubcode" class="form-control form-control-sm" placeholder="e.g. JMAS"></div>
                        <div class="col-md-6"><label class="form-label small fw-semibold">Journal (Auto generated)</label><input type="text" name="journal" class="form-control form-control-sm"></div>
                        <div class="col-md-3"><label class="form-label small fw-semibold">Sr. PE</label><input type="text" name="sr_pe" class="form-control form-control-sm"></div>
                        <div class="col-md-3"><label class="form-label small fw-semibold">PE</label><input type="text" name="pe" class="form-control form-control-sm"></div>
                        <div class="col-md-3"><label class="form-label small fw-semibold">Vendor</label><input type="text" name="vendor" class="form-control form-control-sm" value="TAPASI"></div>
                        <div class="col-md-3"><label class="form-label small fw-semibold">Type of concern</label><input type="text" name="concern_type" class="form-control form-control-sm" placeholder="Quality: TECE"></div>
                        <div class="col-md-3"><label class="form-label small fw-semibold">Error accepted?</label><select name="error_accepted" class="form-select form-select-sm"><option value="">Select</option><option value="Yes">Yes</option><option value="No">No</option></select></div>
                        <div class="col-md-3"><label class="form-label small fw-semibold">Error done by</label><select name="error_done_by" class="form-select form-select-sm"><option value="">Select Employee</option><?php foreach ($wk_employees as $emp): ?><option value="<?= wk_h($emp['name']) ?>"><?= wk_h($emp['name']) ?></option><?php endforeach; ?></select></div>
                        <div class="col-12"><label class="form-label small fw-semibold">Short description of concern</label><textarea name="short_desc" class="form-control form-control-sm" rows="2"></textarea></div>
                        <div class="col-12"><label class="form-label small fw-semibold">Vendor Comments</label><input type="text" name="vendor_comments" class="form-control form-control-sm"></div>
                        <div class="col-md-6"><label class="form-label small fw-semibold">Root cause</label><textarea name="root_cause" class="form-control form-control-sm" rows="2"></textarea></div>
                        <div class="col-md-6"><label class="form-label small fw-semibold">Corrective action</label><textarea name="corrective_action" class="form-control form-control-sm" rows="2"></textarea></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-success btn-sm">Save Entry</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Client Report Entry Modal -->
<div class="modal fade" id="editClientReportModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="">
                <input type="hidden" name="wk_action" value="edit_entry">
                <input type="hidden" name="id" id="edit_id">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title"><i class="fas fa-edit me-2"></i>Edit Client Report Entry</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-2">
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Report Rcd (Date &amp; For Month)</label>
                            <input type="hidden" name="report_rcd" id="edit_report_rcd">
                            <div class="d-flex gap-1">
                                <input type="date" id="edit_rcd_date" class="form-control form-control-sm" title="Report Rcd Date">
                                <input type="month" id="edit_rcd_month" class="form-control form-control-sm" title="For Month">
                            </div>
                        </div>
                        <div class="col-md-4"><label class="form-label small fw-semibold">Date</label><input type="text" name="report_date" id="edit_report_date" class="form-control form-control-sm"></div>
                        <div class="col-md-4"><label class="form-label small fw-semibold">Pubcode</label><input type="text" name="pubcode" id="edit_pubcode" class="form-control form-control-sm"></div>
                        <div class="col-md-6"><label class="form-label small fw-semibold">Journal (Auto generated)</label><input type="text" name="journal" id="edit_journal" class="form-control form-control-sm"></div>
                        <div class="col-md-3"><label class="form-label small fw-semibold">Sr. PE</label><input type="text" name="sr_pe" id="edit_sr_pe" class="form-control form-control-sm"></div>
                        <div class="col-md-3"><label class="form-label small fw-semibold">PE</label><input type="text" name="pe" id="edit_pe" class="form-control form-control-sm"></div>
                        <div class="col-md-3"><label class="form-label small fw-semibold">Vendor</label><input type="text" name="vendor" id="edit_vendor" class="form-control form-control-sm"></div>
                        <div class="col-md-3"><label class="form-label small fw-semibold">Type of concern</label><input type="text" name="concern_type" id="edit_concern_type" class="form-control form-control-sm"></div>
                        <div class="col-md-3"><label class="form-label small fw-semibold">Error accepted?</label><select name="error_accepted" id="edit_error_accepted" class="form-select form-select-sm"><option value="">Select</option><option value="Yes">Yes</option><option value="No">No</option></select></div>
                        <div class="col-md-3"><label class="form-label small fw-semibold">Error done by</label><select name="error_done_by" id="edit_error_done_by" class="form-select form-select-sm"><option value="">Select Employee</option><?php foreach ($wk_employees as $emp): ?><option value="<?= wk_h($emp['name']) ?>"><?= wk_h($emp['name']) ?></option><?php endforeach; ?></select></div>
                        <div class="col-12"><label class="form-label small fw-semibold">Short description of concern</label><textarea name="short_desc" id="edit_short_desc" class="form-control form-control-sm" rows="2"></textarea></div>
                        <div class="col-12"><label class="form-label small fw-semibold">Vendor Comments</label><input type="text" name="vendor_comments" id="edit_vendor_comments" class="form-control form-control-sm"></div>
                        <div class="col-md-6"><label class="form-label small fw-semibold">Root cause</label><textarea name="root_cause" id="edit_root_cause" class="form-control form-control-sm" rows="2"></textarea></div>
                        <div class="col-md-6"><label class="form-label small fw-semibold">Corrective action</label><textarea name="corrective_action" id="edit_corrective_action" class="form-control form-control-sm" rows="2"></textarea></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-success btn-sm">Update Entry</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var monthNames = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];

    function formatReportRcd(dateVal, monthVal) {
        var parts = [];
        if (dateVal) {
            var dp = dateVal.split('-');
            if (dp.length === 3) parts.push(dp[2] + '/' + dp[1] + '/' + dp[0]);
        }
        if (monthVal) {
            var mp = monthVal.split('-');
            if (mp.length === 2) {
                var mIdx = parseInt(mp[1], 10) - 1;
                if (mIdx >= 0 && mIdx < 12) parts.push('(For ' + monthNames[mIdx] + ' ' + mp[0] + ')');
            }
        }
        return parts.join(' ');
    }

    function parseReportRcd(str) {
        var dVal = '', mVal = '';
        if (!str) return { date: dVal, month: mVal };
        var dm = str.match(/(\d{2})\/(\d{2})\/(\d{4})/);
        if (dm) dVal = dm[3] + '-' + dm[2] + '-' + dm[1];
        var mm = str.match(/For\s+([A-Za-z]{3})\s+(\d{4})/i);
        if (mm) {
            var idx = monthNames.findIndex(function (m) { return m.toLowerCase() === mm[1].toLowerCase(); });
            if (idx !== -1) mVal = mm[2] + '-' + String(idx + 1).padStart(2, '0');
        }
        return { date: dVal, month: mVal };
    }

    function bindRcdPair(dateEl, monthEl, targetHidden) {
        if (!dateEl || !monthEl || !targetHidden) return;
        function sync() { targetHidden.value = formatReportRcd(dateEl.value, monthEl.value); }
        dateEl.addEventListener('change', sync);
        monthEl.addEventListener('change', sync);
    }
    bindRcdPair(document.getElementById('add_rcd_date'), document.getElementById('add_rcd_month'), document.getElementById('add_report_rcd'));
    bindRcdPair(document.getElementById('edit_rcd_date'), document.getElementById('edit_rcd_month'), document.getElementById('edit_report_rcd'));

    document.querySelectorAll('.wk-edit-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var d = JSON.parse(this.getAttribute('data-row') || '{}');
            document.getElementById('edit_id').value = d.id || '';
            document.getElementById('edit_report_rcd').value = d.report_rcd || '';
            var parsed = parseReportRcd(d.report_rcd || '');
            document.getElementById('edit_rcd_date').value = parsed.date;
            document.getElementById('edit_rcd_month').value = parsed.month;
            document.getElementById('edit_report_date').value = d.report_date || '';
            document.getElementById('edit_pubcode').value = d.pubcode || '';
            document.getElementById('edit_journal').value = d.journal || '';
            document.getElementById('edit_sr_pe').value = d.sr_pe || '';
            document.getElementById('edit_pe').value = d.pe || '';
            document.getElementById('edit_vendor').value = d.vendor || 'TAPASI';
            document.getElementById('edit_concern_type').value = d.concern_type || '';
            document.getElementById('edit_error_accepted').value = d.error_accepted || '';
            document.getElementById('edit_error_done_by').value = d.error_done_by || '';
            document.getElementById('edit_short_desc').value = d.short_desc || '';
            document.getElementById('edit_vendor_comments').value = d.vendor_comments || '';
            document.getElementById('edit_root_cause').value = d.root_cause || '';
            document.getElementById('edit_corrective_action').value = d.corrective_action || '';
        });
    });

    document.querySelectorAll('.wk-rcd-group').forEach(function (grp) {
        var dInp = grp.querySelector('.wk-rcd-date');
        var mInp = grp.querySelector('.wk-rcd-month');
        function saveInlineRcd() {
            var combined = formatReportRcd(dInp.value, mInp.value);
            var fd = new FormData();
            fd.append('wk_action', 'update_report_rcd');
            fd.append('id', grp.getAttribute('data-id'));
            fd.append('report_rcd', combined);
            fetch('', { method: 'POST', body: fd }).then(function (res) {
                if (res.ok) {
                    dInp.classList.add('is-valid');
                    mInp.classList.add('is-valid');
                    setTimeout(function () {
                        dInp.classList.remove('is-valid');
                        mInp.classList.remove('is-valid');
                    }, 1500);
                }
            });
        }
        dInp.addEventListener('change', saveInlineRcd);
        mInp.addEventListener('change', saveInlineRcd);
    });
});
</script>
