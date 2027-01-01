<?php
require_once __DIR__ . '/wk_ts_layout.php';

// Ensure dedicated WK-TS Client Reports table exists (auto-created, zero manual SQL needed)
if (isset($mysqli) && $mysqli instanceof mysqli) {
    $mysqli->query("CREATE TABLE IF NOT EXISTS `wk_ts_client_reports` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `report_rcd` VARCHAR(100) NOT NULL DEFAULT '',
        `report_date` VARCHAR(30) NOT NULL DEFAULT '',
        `journal` VARCHAR(255) NOT NULL DEFAULT '',
        `pubcode` VARCHAR(60) NOT NULL DEFAULT '',
        `sr_pe` VARCHAR(120) NOT NULL DEFAULT '',
        `pe` VARCHAR(120) NOT NULL DEFAULT '',
        `vendor` VARCHAR(100) NOT NULL DEFAULT 'TAPASI',
        `concern_type` VARCHAR(120) NOT NULL DEFAULT '',
        `short_desc` TEXT NULL,
        `vendor_comments` TEXT NULL,
        `error_accepted` VARCHAR(20) NOT NULL DEFAULT '',
        `root_cause` TEXT NULL,
        `corrective_action` TEXT NULL,
        `error_done_by` VARCHAR(120) NOT NULL DEFAULT '',
        `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $cntRes = $mysqli->query("SELECT COUNT(*) AS cnt FROM `wk_ts_client_reports`");
    if ($cntRes && ($cntRow = $cntRes->fetch_assoc()) && (int)$cntRow['cnt'] === 0) {
        $mysqli->query("INSERT INTO `wk_ts_client_reports`
            (`report_rcd`, `report_date`, `journal`, `pubcode`, `sr_pe`, `pe`, `vendor`, `concern_type`, `short_desc`, `vendor_comments`, `error_accepted`, `root_cause`, `corrective_action`, `error_done_by`)
            VALUES
            ('08/10/2026 (For Sep 2026)', '2026-09-10', 'Journal of Minimal Access Surgery', 'JMAS', 'Azhar', 'Trupti', 'TAPASI', 'Quality: Pagination', 'JMAS_450_25 : CRF query not raised for author Rebecca Fish', 'CRF query', 'Yes', 'We mistakenly copied the incorrect author name when inserting author query', 'We will be more vigilant and thorough in cross-checking CRF requirements moving forward to prevent this from happening again.', 'Nalini'),
            ('08/10/2026 (For Sep 2026)', '2026-09-14', 'Journal of Madras Medical College - Medicine', 'JMMC', 'Sanjiv', 'Laxmikant', 'TAPASI', 'Quality: Pagination', 'JMMCMED_32_26 | Figures were renumbered but actual figures were kept as is due to which there was mismatch', 'Figures renumbered', 'No', 'We have renumbered in figure citations as well as the figure legends, and we have raised a reordering query in the text accordingly.', '', 'Arivu')");
    }
}

// Load Pubcode -> Journal Name lookup from pubcode table
$wk_ts_pubcode_map = [];
if (isset($mysqli) && $mysqli instanceof mysqli) {
    $pcRes = @$mysqli->query("SELECT `pubcode`, `journal_name` FROM `pubcode` WHERE `pubcode` != '' ORDER BY `pubcode` ASC");
    if ($pcRes) {
        while ($pr = $pcRes->fetch_assoc()) {
            $pc = strtoupper(trim((string)($pr['pubcode'] ?? '')));
            $jn = trim((string)($pr['journal_name'] ?? ''));
            if ($pc !== '' && $jn !== '') {
                $wk_ts_pubcode_map[$pc] = $jn;
            }
        }
    }
}

$resolveJournalByPubcode = function (string $pubcode, string $journal) use ($wk_ts_pubcode_map): string {
    if (trim($journal) !== '') return trim($journal);
    $key = strtoupper(trim($pubcode));
    return $wk_ts_pubcode_map[$key] ?? '';
};

$normReportDate = function ($val): string {
    $v = trim((string)$val);
    if ($v === '') return '';
    $v = preg_replace('/\s+\d{2}:\d{2}(:\d{2})?$/', '', $v);
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) return $v;
    if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/', $v, $m)) {
        $a = (int)$m[1];
        $b = (int)$m[2];
        $y = (int)$m[3];
        if ($b > 12 && $a >= 1 && $a <= 12 && checkdate($a, $b, $y)) {
            return sprintf('%04d-%02d-%02d', $y, $a, $b);
        }
        if ($b >= 1 && $b <= 12 && checkdate($b, $a, $y)) {
            return sprintf('%04d-%02d-%02d', $y, $b, $a);
        }
    }
    $ts = strtotime($v);
    return $ts ? date('Y-m-d', $ts) : $v;
};

// POST Handlers
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($mysqli) && $mysqli instanceof mysqli) {
    $wkAction = trim((string)($_POST['wk_action'] ?? ''));
    $selfPage = basename($_SERVER['PHP_SELF'] ?? 'wk_ts_client_report.php');

    $sendJson = function (array $payload, int $code = 200) {
        if (!headers_sent()) {
            http_response_code($code);
            header('Content-Type: application/json; charset=UTF-8');
        }
        echo json_encode($payload);
        exit;
    };

    $redirectSelf = function (string $key, string $msg) use ($selfPage) {
        $url = $selfPage . '?' . $key . '=' . rawurlencode($msg);
        if (!headers_sent()) {
            header('Location: ' . $url);
            exit;
        }
        echo '<script>window.location.href=' . json_encode($url) . ';</script>';
        exit;
    };

    if ($wkAction === 'update_report_rcd') {
        if (!$wk_ts_is_lead) {
            $sendJson(['ok' => false, 'error' => 'Only Team Lead or Sub-TL can update Report Rcd.'], 403);
        }
        $id = (int)($_POST['id'] ?? 0);
        $reportRcd = trim((string)($_POST['report_rcd'] ?? ''));
        if ($id <= 0) $sendJson(['ok' => false, 'error' => 'Invalid ID.'], 400);
        $stmt = $mysqli->prepare("UPDATE `wk_ts_client_reports` SET `report_rcd`=? WHERE `id`=?");
        $stmt->bind_param('si', $reportRcd, $id);
        $stmt->execute();
        $stmt->close();
        $sendJson(['ok' => true, 'id' => $id, 'report_rcd' => $reportRcd]);
    }

    if ($wkAction === 'add_entry') {
        if (!$wk_ts_is_lead) $redirectSelf('err', 'Only Team Lead or Sub-TL can add Client Report entries.');
        $rRcd     = trim((string)($_POST['report_rcd'] ?? ''));
        $rDate    = $normReportDate($_POST['report_date'] ?? '');
        $rPubcode = strtoupper(trim((string)($_POST['pubcode'] ?? '')));
        $rJournal = $resolveJournalByPubcode($rPubcode, (string)($_POST['journal'] ?? ''));
        $rSrPe    = trim((string)($_POST['sr_pe'] ?? ''));
        $rPe      = trim((string)($_POST['pe'] ?? ''));
        $rVendor  = trim((string)($_POST['vendor'] ?? 'TAPASI')) ?: 'TAPASI';
        $rConcern = trim((string)($_POST['concern_type'] ?? ''));
        $rDesc    = trim((string)($_POST['short_desc'] ?? ''));
        $rComm    = trim((string)($_POST['vendor_comments'] ?? ''));
        $rAcc     = trim((string)($_POST['error_accepted'] ?? ''));
        $rRoot    = trim((string)($_POST['root_cause'] ?? ''));
        $rCorr    = trim((string)($_POST['corrective_action'] ?? ''));
        $rBy      = trim((string)($_POST['error_done_by'] ?? ''));

        $ins = $mysqli->prepare("INSERT INTO `wk_ts_client_reports`
            (`report_rcd`, `report_date`, `journal`, `pubcode`, `sr_pe`, `pe`, `vendor`, `concern_type`, `short_desc`, `vendor_comments`, `error_accepted`, `root_cause`, `corrective_action`, `error_done_by`)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $ins->bind_param('ssssssssssssss', $rRcd, $rDate, $rJournal, $rPubcode, $rSrPe, $rPe, $rVendor, $rConcern, $rDesc, $rComm, $rAcc, $rRoot, $rCorr, $rBy);
        $ins->execute();
        $ins->close();
        $redirectSelf('msg', 'Client Report entry added.');
    }

    if ($wkAction === 'edit_entry') {
        if (!$wk_ts_is_lead) $redirectSelf('err', 'Only Team Lead or Sub-TL can edit Client Report entries.');
        $id       = (int)($_POST['id'] ?? 0);
        if ($id <= 0) $redirectSelf('err', 'Invalid entry ID.');
        $rRcd     = trim((string)($_POST['report_rcd'] ?? ''));
        $rDate    = $normReportDate($_POST['report_date'] ?? '');
        $rPubcode = strtoupper(trim((string)($_POST['pubcode'] ?? '')));
        $rJournal = $resolveJournalByPubcode($rPubcode, (string)($_POST['journal'] ?? ''));
        $rSrPe    = trim((string)($_POST['sr_pe'] ?? ''));
        $rPe      = trim((string)($_POST['pe'] ?? ''));
        $rVendor  = trim((string)($_POST['vendor'] ?? 'TAPASI')) ?: 'TAPASI';
        $rConcern = trim((string)($_POST['concern_type'] ?? ''));
        $rDesc    = trim((string)($_POST['short_desc'] ?? ''));
        $rComm    = trim((string)($_POST['vendor_comments'] ?? ''));
        $rAcc     = trim((string)($_POST['error_accepted'] ?? ''));
        $rRoot    = trim((string)($_POST['root_cause'] ?? ''));
        $rCorr    = trim((string)($_POST['corrective_action'] ?? ''));
        $rBy      = trim((string)($_POST['error_done_by'] ?? ''));

        $upd = $mysqli->prepare("UPDATE `wk_ts_client_reports` SET
            `report_rcd`=?, `report_date`=?, `journal`=?, `pubcode`=?, `sr_pe`=?, `pe`=?, `vendor`=?, `concern_type`=?,
            `short_desc`=?, `vendor_comments`=?, `error_accepted`=?, `root_cause`=?, `corrective_action`=?, `error_done_by`=?
            WHERE `id`=?");
        $upd->bind_param('ssssssssssssssi', $rRcd, $rDate, $rJournal, $rPubcode, $rSrPe, $rPe, $rVendor, $rConcern, $rDesc, $rComm, $rAcc, $rRoot, $rCorr, $rBy, $id);
        $upd->execute();
        $upd->close();
        $redirectSelf('msg', 'Client Report entry updated.');
    }

    if ($wkAction === 'delete_entry') {
        if (!$wk_ts_can_delete) $redirectSelf('err', 'Only Team Lead can delete Client Report entries.');
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $del = $mysqli->prepare("DELETE FROM `wk_ts_client_reports` WHERE `id`=?");
            $del->bind_param('i', $id);
            $del->execute();
            $del->close();
        }
        $redirectSelf('msg', 'Client Report entry deleted.');
    }

    if ($wkAction === 'upload_excel') {
        if (!$wk_ts_is_lead) $redirectSelf('err', 'Only Team Lead or Sub-TL can import Client Report Excel.');
        if (empty($_FILES['excel_file']['tmp_name']) || ($_FILES['excel_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $redirectSelf('err', 'Please choose a valid .xlsx or .csv file to upload.');
        }
        $tmpPath  = $_FILES['excel_file']['tmp_name'];
        $origName = (string)($_FILES['excel_file']['name'] ?? '');
        $ext      = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        $rows     = [];

        if ($ext === 'xlsx') {
            $xlsxLib = __DIR__ . '/../../simplexlsx-master/src/SimpleXLSX.php';
            if (!is_file($xlsxLib)) $redirectSelf('err', 'SimpleXLSX library not found.');
            require_once $xlsxLib;
            $xlsx = \Shuchkin\SimpleXLSX::parse($tmpPath);
            if (!$xlsx) $redirectSelf('err', 'Excel parse error: ' . \Shuchkin\SimpleXLSX::parseError());
            $rows = $xlsx->rows();
        } elseif ($ext === 'csv') {
            if (($handle = fopen($tmpPath, 'r')) !== false) {
                while (($data = fgetcsv($handle)) !== false) $rows[] = $data;
                fclose($handle);
            }
        } else {
            $redirectSelf('err', 'Please upload a valid .xlsx or .csv file.');
        }

        if (empty($rows)) $redirectSelf('err', 'Uploaded file is empty.');

        $headerRow = array_map(fn($v) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string)$v))), $rows[0]);
        $findCol = function (array $hdr, array $needles) {
            foreach ($hdr as $idx => $col) {
                foreach ($needles as $n) {
                    if (strpos($col, $n) !== false) return $idx;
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

        $hasHeader = ($idxDate !== null || $idxJournal !== null || $idxPubcode !== null || $idxDesc !== null);
        $startIdx  = $hasHeader ? 1 : 0;
        if (!$hasHeader) {
            $idxDate = 0; $idxJournal = 1; $idxPubcode = 2; $idxSrPe = 3;
            $idxPe = 4; $idxVendor = 5; $idxConcern = 6; $idxDesc = 7;
        }

        $ins = $mysqli->prepare("INSERT INTO `wk_ts_client_reports`
            (`report_rcd`, `report_date`, `journal`, `pubcode`, `sr_pe`, `pe`, `vendor`, `concern_type`, `short_desc`)
            VALUES ('', ?, ?, ?, ?, ?, ?, ?, ?)");
        $imported = 0;
        for ($i = $startIdx; $i < count($rows); $i++) {
            $r = $rows[$i];
            if (empty(array_filter($r, fn($v) => trim((string)$v) !== ''))) continue;
            $rDate    = ($idxDate !== null && isset($r[$idxDate])) ? $normReportDate($r[$idxDate]) : '';
            $rPubcode = ($idxPubcode !== null && isset($r[$idxPubcode])) ? strtoupper(trim((string)$r[$idxPubcode])) : '';
            $rJournal = $resolveJournalByPubcode($rPubcode, ($idxJournal !== null && isset($r[$idxJournal])) ? (string)$r[$idxJournal] : '');
            $rSrPe    = ($idxSrPe !== null && isset($r[$idxSrPe])) ? trim((string)$r[$idxSrPe]) : '';
            $rPe      = ($idxPe !== null && isset($r[$idxPe])) ? trim((string)$r[$idxPe]) : '';
            $rVendor  = ($idxVendor !== null && isset($r[$idxVendor]) && trim((string)$r[$idxVendor]) !== '') ? trim((string)$r[$idxVendor]) : 'TAPASI';
            $rConcern = ($idxConcern !== null && isset($r[$idxConcern])) ? trim((string)$r[$idxConcern]) : '';
            $rDesc    = ($idxDesc !== null && isset($r[$idxDesc])) ? trim((string)$r[$idxDesc]) : '';

            $ins->bind_param('ssssssss', $rDate, $rJournal, $rPubcode, $rSrPe, $rPe, $rVendor, $rConcern, $rDesc);
            if ($ins->execute()) $imported++;
        }
        $ins->close();
        $redirectSelf('msg', "Imported {$imported} row(s) from Excel successfully.");
    }
}

if (!empty($wk_ts_api_only)) {
    return;
}

// Filters & Query
$fSearch   = trim((string)($_GET['search'] ?? ''));
$fConcern  = trim((string)($_GET['concern_type'] ?? ''));
$fAccepted = trim((string)($_GET['accepted'] ?? ''));
$fFromDate = trim((string)($_GET['from_date'] ?? ''));
$fToDate   = trim((string)($_GET['to_date'] ?? ''));

$whereClauses = ['1=1'];
$params = [];
$types  = '';
if ($fSearch !== '') {
    $like = '%' . $fSearch . '%';
    $whereClauses[] = "(`report_rcd` LIKE ? OR `pubcode` LIKE ? OR `journal` LIKE ? OR `pe` LIKE ? OR `sr_pe` LIKE ? OR `error_done_by` LIKE ? OR `short_desc` LIKE ?)";
    for ($k = 0; $k < 7; $k++) { $params[] = $like; $types .= 's'; }
}
if ($fConcern !== '') {
    $whereClauses[] = "`concern_type` = ?";
    $params[] = $fConcern;
    $types .= 's';
}
if ($fAccepted !== '') {
    $whereClauses[] = "`error_accepted` = ?";
    $params[] = $fAccepted;
    $types .= 's';
}
if ($fFromDate !== '') {
    $whereClauses[] = "`report_date` >= ?";
    $params[] = $fFromDate;
    $types .= 's';
}
if ($fToDate !== '') {
    $whereClauses[] = "`report_date` <= ?";
    $params[] = $fToDate;
    $types .= 's';
}

$client_reports = [];
if (isset($mysqli) && $mysqli instanceof mysqli) {
    $sql = "SELECT * FROM `wk_ts_client_reports` WHERE " . implode(' AND ', $whereClauses) . " ORDER BY id DESC";
    $stmt = $mysqli->prepare($sql);
    if ($stmt) {
        if (!empty($params)) $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) $client_reports[] = $row;
        $stmt->close();
    }
}

$flashMsg = trim((string)($_GET['msg'] ?? ''));
$flashErr = trim((string)($_GET['err'] ?? ''));
$selfPage = basename($_SERVER['PHP_SELF'] ?? 'wk_ts_client_report.php');
?>
<style>
    html body #tsClientReportTable td.wk-wrap-col,
    html body #tsClientReportTable th.wk-wrap-col {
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

<div class="wk-ts-header-bar">
    <div class="d-flex align-items-center gap-2">
        <h4><i class="fas fa-table me-2"></i>Client Report (WK-TS)</h4>
        <span class="badge <?= $wk_ts_role_badge_cls ?>"><?= wk_ts_h($wk_ts_role_badge) ?> View</span>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <?php if ($wk_ts_is_lead): ?>
        <button type="button" class="btn btn-primary btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#uploadTsClientReportModal">
            <i class="fas fa-file-upload me-1"></i> Upload Excel
        </button>
        <button type="button" class="btn btn-success btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#addTsClientReportModal">
            <i class="fas fa-plus me-1"></i> Add Entry
        </button>
        <?php endif; ?>
        <button type="button" class="btn btn-light btn-sm fw-semibold" onclick="wkTsExportCsv('tsClientReportTable', 'ts_client_report.csv')">
            <i class="fas fa-file-excel me-1 text-success"></i> Export Excel
        </button>
    </div>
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
            <div class="col-md-3">
                <label class="form-label small fw-semibold mb-1">Search</label>
                <input type="text" name="search" value="<?= wk_ts_h($fSearch) ?>" class="form-control form-control-sm" placeholder="Pubcode, Journal, PE, Error done by...">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">Type of Concern</label>
                <select name="concern_type" class="form-select form-select-sm">
                    <option value="">All</option>
                    <option value="Quality: Pagination" <?= $fConcern === 'Quality: Pagination' ? 'selected' : '' ?>>Quality: Pagination</option>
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
                <input type="date" name="from_date" value="<?= wk_ts_h($fFromDate) ?>" class="form-control form-control-sm">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">To Date</label>
                <input type="date" name="to_date" value="<?= wk_ts_h($fToDate) ?>" class="form-control form-control-sm">
            </div>
            <div class="col-md-1 d-flex gap-1">
                <button type="submit" class="btn btn-primary btn-sm flex-fill" title="Apply Filters"><i class="fas fa-filter"></i></button>
                <a href="<?= wk_ts_h($selfPage) ?>" class="btn btn-outline-secondary btn-sm flex-fill" title="Reset"><i class="fas fa-rotate-left"></i></a>
            </div>
        </form>
    </div>
</div>

<div class="wk-table-card">
    <div class="table-responsive" style="max-height: 70vh;">
        <table id="tsClientReportTable" class="table table-bordered table-hover align-middle mb-0 wk-table">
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
                    <?php if ($wk_ts_is_lead): ?><th class="no-export">Action</th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($client_reports)): ?>
                    <tr><td colspan="<?= $wk_ts_is_lead ? 15 : 14 ?>" class="text-center text-muted py-4">No WK-TS client report records found.</td></tr>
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
                            if ($ts !== false) $rcdMonthVal = date('Y-m', $ts);
                        }
                    ?>
                        <tr>
                            <td class="text-nowrap" style="width: 132px; min-width: 132px;">
                                <?php if ($wk_ts_is_lead): ?>
                                <div class="d-flex flex-column gap-1 wk-rcd-group" data-id="<?= (int)$cr['id'] ?>">
                                    <input type="date" class="form-control form-control-sm wk-rcd-date" value="<?= wk_ts_h($rcdDateVal) ?>" title="Report Rcd Date" style="width: 124px; height: 22px; min-height: 22px; font-size: 10.5px; padding: 1px 4px;">
                                    <input type="month" class="form-control form-control-sm wk-rcd-month" value="<?= wk_ts_h($rcdMonthVal) ?>" title="For Month (e.g. Sep 2026)" style="width: 124px; height: 22px; min-height: 22px; font-size: 10.5px; padding: 1px 4px;">
                                </div>
                                <?php else: ?>
                                    <span class="fw-semibold"><?= wk_ts_h($rawRcd ?: '—') ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-nowrap"><?= wk_ts_h(wk_ts_fmt_date($cr['report_date'])) ?></td>
                            <td class="text-start fw-semibold text-primary"><?= wk_ts_h($cr['journal']) ?></td>
                            <td class="fw-bold"><?= wk_ts_h($cr['pubcode']) ?></td>
                            <td><?= wk_ts_h($cr['sr_pe']) ?></td>
                            <td><?= wk_ts_h($cr['pe']) ?></td>
                            <td><span class="badge bg-dark"><?= wk_ts_h($cr['vendor']) ?></span></td>
                            <td class="text-nowrap"><span class="badge bg-info text-dark"><?= wk_ts_h($cr['concern_type']) ?></span></td>
                            <td class="text-start wk-wrap-col"><?= wk_ts_h($cr['short_desc']) ?></td>
                            <td><?= $cr['vendor_comments'] !== '' ? wk_ts_h($cr['vendor_comments']) : '<span class="text-muted">—</span>' ?></td>
                            <td>
                                <?php if ($cr['error_accepted'] !== ''): ?>
                                    <span class="badge <?= $cr['error_accepted'] === 'Yes' ? 'bg-danger' : 'bg-success' ?>"><?= wk_ts_h($cr['error_accepted']) ?></span>
                                <?php else: ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-start wk-wrap-col"><?= $cr['root_cause'] !== '' ? wk_ts_h($cr['root_cause']) : '<span class="text-muted">—</span>' ?></td>
                            <td class="text-start wk-wrap-col"><?= $cr['corrective_action'] !== '' ? wk_ts_h($cr['corrective_action']) : '<span class="text-muted">—</span>' ?></td>
                            <td class="fw-semibold"><?= $cr['error_done_by'] !== '' ? wk_ts_h($cr['error_done_by']) : '<span class="text-muted">—</span>' ?></td>
                            <?php if ($wk_ts_is_lead): ?>
                            <td class="text-center text-nowrap no-export">
                                <div class="d-inline-flex gap-1">
                                    <button type="button" class="btn btn-outline-primary btn-sm wk-ts-edit-btn"
                                            data-row='<?= htmlspecialchars(json_encode($cr, JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8') ?>'
                                            data-bs-toggle="modal" data-bs-target="#editTsClientReportModal">
                                        <i class="fas fa-edit"></i> Edit
                                    </button>
                                    <?php if ($wk_ts_can_delete): ?>
                                    <form method="POST" action="<?= wk_ts_h($selfPage) ?>" class="d-inline" onsubmit="return confirm('Delete this client report entry?');">
                                        <input type="hidden" name="wk_action" value="delete_entry">
                                        <input type="hidden" name="id" value="<?= (int)$cr['id'] ?>">
                                        <button type="submit" class="btn btn-outline-danger btn-sm">
                                            <i class="fas fa-trash-alt"></i> Delete
                                        </button>
                                    </form>
                                    <?php endif; ?>
                                </div>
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

<?php if ($wk_ts_is_lead): ?>
<!-- Upload Excel Modal -->
<div class="modal fade" id="uploadTsClientReportModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="<?= wk_ts_h($selfPage) ?>" enctype="multipart/form-data" class="modal-content">
            <input type="hidden" name="wk_action" value="upload_excel">
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title"><i class="fas fa-file-upload me-2"></i>Upload WK-TS Client Report Excel</h5>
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

<!-- Add Entry Modal -->
<div class="modal fade" id="addTsClientReportModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form method="POST" action="<?= wk_ts_h($selfPage) ?>" class="modal-content">
            <input type="hidden" name="wk_action" value="add_entry">
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title"><i class="fas fa-plus-circle me-2"></i>Add WK-TS Client Report Entry</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-2">
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Report Rcd (Date &amp; For Month)</label>
                        <input type="hidden" name="report_rcd" id="add_ts_report_rcd">
                        <div class="d-flex gap-1">
                            <input type="date" id="add_ts_rcd_date" class="form-control form-control-sm">
                            <input type="month" id="add_ts_rcd_month" class="form-control form-control-sm">
                        </div>
                    </div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Date</label><input type="date" name="report_date" class="form-control form-control-sm"></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Pubcode</label><input type="text" name="pubcode" id="add_ts_pubcode" class="form-control form-control-sm" placeholder="e.g. JMAS"></div>
                    <div class="col-md-6"><label class="form-label small fw-semibold">Journal (Auto generated)</label><input type="text" name="journal" id="add_ts_journal" class="form-control form-control-sm"></div>
                    <div class="col-md-3"><label class="form-label small fw-semibold">Sr. PE</label><input type="text" name="sr_pe" class="form-control form-control-sm"></div>
                    <div class="col-md-3"><label class="form-label small fw-semibold">PE</label><input type="text" name="pe" class="form-control form-control-sm"></div>
                    <div class="col-md-3"><label class="form-label small fw-semibold">Vendor</label><input type="text" name="vendor" class="form-control form-control-sm" value="TAPASI"></div>
                    <div class="col-md-3"><label class="form-label small fw-semibold">Type of concern</label><input type="text" name="concern_type" class="form-control form-control-sm" placeholder="Quality: Pagination"></div>
                    <div class="col-md-3"><label class="form-label small fw-semibold">Error accepted?</label><select name="error_accepted" class="form-select form-select-sm"><option value="">Select</option><option value="Yes">Yes</option><option value="No">No</option></select></div>
                    <div class="col-md-3"><label class="form-label small fw-semibold">Error done by</label><select name="error_done_by" class="form-select form-select-sm"><option value="">Select Employee</option><?php foreach ($wk_ts_employees as $emp): ?><option value="<?= wk_ts_h($emp['name']) ?>"><?= wk_ts_h($emp['name']) ?></option><?php endforeach; ?></select></div>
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

<!-- Edit Entry Modal -->
<div class="modal fade" id="editTsClientReportModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form method="POST" action="<?= wk_ts_h($selfPage) ?>" class="modal-content">
            <input type="hidden" name="wk_action" value="edit_entry">
            <input type="hidden" name="id" id="edit_ts_id">
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title"><i class="fas fa-edit me-2"></i>Edit WK-TS Client Report Entry</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-2">
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Report Rcd (Date &amp; For Month)</label>
                        <input type="hidden" name="report_rcd" id="edit_ts_report_rcd">
                        <div class="d-flex gap-1">
                            <input type="date" id="edit_ts_rcd_date" class="form-control form-control-sm">
                            <input type="month" id="edit_ts_rcd_month" class="form-control form-control-sm">
                        </div>
                    </div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Date</label><input type="text" name="report_date" id="edit_ts_report_date" class="form-control form-control-sm"></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Pubcode</label><input type="text" name="pubcode" id="edit_ts_pubcode" class="form-control form-control-sm"></div>
                    <div class="col-md-6"><label class="form-label small fw-semibold">Journal (Auto generated)</label><input type="text" name="journal" id="edit_ts_journal" class="form-control form-control-sm"></div>
                    <div class="col-md-3"><label class="form-label small fw-semibold">Sr. PE</label><input type="text" name="sr_pe" id="edit_ts_sr_pe" class="form-control form-control-sm"></div>
                    <div class="col-md-3"><label class="form-label small fw-semibold">PE</label><input type="text" name="pe" id="edit_ts_pe" class="form-control form-control-sm"></div>
                    <div class="col-md-3"><label class="form-label small fw-semibold">Vendor</label><input type="text" name="vendor" id="edit_ts_vendor" class="form-control form-control-sm"></div>
                    <div class="col-md-3"><label class="form-label small fw-semibold">Type of concern</label><input type="text" name="concern_type" id="edit_ts_concern_type" class="form-control form-control-sm"></div>
                    <div class="col-md-3"><label class="form-label small fw-semibold">Error accepted?</label><select name="error_accepted" id="edit_ts_error_accepted" class="form-select form-select-sm"><option value="">Select</option><option value="Yes">Yes</option><option value="No">No</option></select></div>
                    <div class="col-md-3"><label class="form-label small fw-semibold">Error done by</label><select name="error_done_by" id="edit_ts_error_done_by" class="form-select form-select-sm"><option value="">Select Employee</option><?php foreach ($wk_ts_employees as $emp): ?><option value="<?= wk_ts_h($emp['name']) ?>"><?= wk_ts_h($emp['name']) ?></option><?php endforeach; ?></select></div>
                    <div class="col-12"><label class="form-label small fw-semibold">Short description of concern</label><textarea name="short_desc" id="edit_ts_short_desc" class="form-control form-control-sm" rows="2"></textarea></div>
                    <div class="col-12"><label class="form-label small fw-semibold">Vendor Comments</label><input type="text" name="vendor_comments" id="edit_ts_vendor_comments" class="form-control form-control-sm"></div>
                    <div class="col-md-6"><label class="form-label small fw-semibold">Root cause</label><textarea name="root_cause" id="edit_ts_root_cause" class="form-control form-control-sm" rows="2"></textarea></div>
                    <div class="col-md-6"><label class="form-label small fw-semibold">Corrective action</label><textarea name="corrective_action" id="edit_ts_corrective_action" class="form-control form-control-sm" rows="2"></textarea></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                <button type="submit" class="btn btn-success btn-sm">Update Entry</button>
            </div>
        </form>
    </div>
</div>

<script>
const WK_TS_PUBCODE_MAP = <?= json_encode($wk_ts_pubcode_map) ?>;

document.addEventListener('DOMContentLoaded', function () {
    const monthNames = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];

    function formatReportRcd(dateVal, monthVal) {
        const parts = [];
        if (dateVal) {
            const dp = dateVal.split('-');
            if (dp.length === 3) parts.push(dp[2] + '/' + dp[1] + '/' + dp[0]);
        }
        if (monthVal) {
            const mp = monthVal.split('-');
            if (mp.length === 2) {
                const mIdx = parseInt(mp[1], 10) - 1;
                if (mIdx >= 0 && mIdx < 12) parts.push('(For ' + monthNames[mIdx] + ' ' + mp[0] + ')');
            }
        }
        return parts.join(' ');
    }

    function parseReportRcd(str) {
        let dVal = '', mVal = '';
        if (!str) return { date: dVal, month: mVal };
        const dm = str.match(/(\d{2})\/(\d{2})\/(\d{4})/);
        if (dm) dVal = dm[3] + '-' + dm[2] + '-' + dm[1];
        const mm = str.match(/For\s+([A-Za-z]{3})\s+(\d{4})/i);
        if (mm) {
            const idx = monthNames.findIndex(m => m.toLowerCase() === mm[1].toLowerCase());
            if (idx !== -1) mVal = mm[2] + '-' + String(idx + 1).padStart(2, '0');
        }
        return { date: dVal, month: mVal };
    }

    function bindRcdPair(dateEl, monthEl, targetHidden) {
        if (!dateEl || !monthEl || !targetHidden) return;
        const sync = () => { targetHidden.value = formatReportRcd(dateEl.value, monthEl.value); };
        dateEl.addEventListener('change', sync);
        monthEl.addEventListener('change', sync);
    }
    bindRcdPair(document.getElementById('add_ts_rcd_date'), document.getElementById('add_ts_rcd_month'), document.getElementById('add_ts_report_rcd'));
    bindRcdPair(document.getElementById('edit_ts_rcd_date'), document.getElementById('edit_ts_rcd_month'), document.getElementById('edit_ts_report_rcd'));

    const addPc = document.getElementById('add_ts_pubcode');
    const addJr = document.getElementById('add_ts_journal');
    if (addPc && addJr) {
        addJr.addEventListener('input', function () {
            addJr.dataset.manual = (this.value.trim() !== '') ? '1' : '';
        });
        addPc.addEventListener('input', function () {
            const j = WK_TS_PUBCODE_MAP[(this.value || '').trim().toUpperCase()];
            if (j && !addJr.dataset.manual) addJr.value = j;
        });
    }
    const editPc = document.getElementById('edit_ts_pubcode');
    const editJr = document.getElementById('edit_ts_journal');
    if (editPc && editJr) {
        editPc.addEventListener('input', function () {
            const j = WK_TS_PUBCODE_MAP[(this.value || '').trim().toUpperCase()];
            if (j) editJr.value = j;
        });
    }

    document.querySelectorAll('.wk-ts-edit-btn').forEach(btn => {
        btn.addEventListener('click', function () {
            const d = JSON.parse(this.getAttribute('data-row') || '{}');
            document.getElementById('edit_ts_id').value = d.id || '';
            document.getElementById('edit_ts_report_rcd').value = d.report_rcd || '';
            const parsed = parseReportRcd(d.report_rcd || '');
            document.getElementById('edit_ts_rcd_date').value = parsed.date;
            document.getElementById('edit_ts_rcd_month').value = parsed.month;
            document.getElementById('edit_ts_report_date').value = d.report_date || '';
            document.getElementById('edit_ts_pubcode').value = d.pubcode || '';
            document.getElementById('edit_ts_journal').value = d.journal || '';
            document.getElementById('edit_ts_sr_pe').value = d.sr_pe || '';
            document.getElementById('edit_ts_pe').value = d.pe || '';
            document.getElementById('edit_ts_vendor').value = d.vendor || 'TAPASI';
            document.getElementById('edit_ts_concern_type').value = d.concern_type || '';
            document.getElementById('edit_ts_error_accepted').value = d.error_accepted || '';
            document.getElementById('edit_ts_error_done_by').value = d.error_done_by || '';
            document.getElementById('edit_ts_short_desc').value = d.short_desc || '';
            document.getElementById('edit_ts_vendor_comments').value = d.vendor_comments || '';
            document.getElementById('edit_ts_root_cause').value = d.root_cause || '';
            document.getElementById('edit_ts_corrective_action').value = d.corrective_action || '';
        });
    });

    document.querySelectorAll('.wk-rcd-group').forEach(grp => {
        const dInp = grp.querySelector('.wk-rcd-date');
        const mInp = grp.querySelector('.wk-rcd-month');
        function saveInlineRcd() {
            const fd = new FormData();
            fd.append('wk_action', 'update_report_rcd');
            fd.append('id', grp.getAttribute('data-id'));
            fd.append('report_rcd', formatReportRcd(dInp.value, mInp.value));
            fetch(<?= json_encode($selfPage) ?>, { method: 'POST', body: fd })
                .then(r => r.json())
                .then(res => {
                    if (res && res.ok) {
                        dInp.classList.add('is-valid');
                        mInp.classList.add('is-valid');
                        setTimeout(() => { dInp.classList.remove('is-valid'); mInp.classList.remove('is-valid'); }, 1500);
                    }
                });
        }
        dInp.addEventListener('change', saveInlineRcd);
        mInp.addEventListener('change', saveInlineRcd);
    });
});
</script>
<?php endif; ?>
