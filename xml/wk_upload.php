<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/db.php';
if ($mysqli->connect_error) {
    die("Connection failed: " . $mysqli->connect_error);
}

function h($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

// Ensure wk_jats_jobs exists and has WK Upload columns (safe, additive only)
$chk_tbl = $mysqli->query("SHOW TABLES LIKE 'wk_jats_jobs'");
$wk_table_exists = ($chk_tbl && $chk_tbl->num_rows > 0);
if ($wk_table_exists) {
    $add_cols = [
        'remarks'             => 'TEXT DEFAULT NULL',
        'wk_upload_processes' => 'VARCHAR(255) DEFAULT NULL',
        'wk_upload_articles'  => 'LONGTEXT DEFAULT NULL',
    ];
    foreach ($add_cols as $col => $def) {
        $chk = $mysqli->query("SHOW COLUMNS FROM `wk_jats_jobs` LIKE '$col'");
        if ($chk && $chk->num_rows === 0) {
            @$mysqli->query("ALTER TABLE `wk_jats_jobs` ADD COLUMN `$col` $def");
        }
    }
}

function isWkStageCompleted($val) {
    $v = trim((string)$val);
    if (strcasecmp($v, 'N/A') === 0 || strcasecmp($v, 'NA') === 0) return 'na';
    if ($v === '' || $v === '-') return 'pending';
    $tokens = array_values(array_filter(array_map('trim', explode(',', $v)), fn($t) => $t !== '' && $t !== '-'));
    if (empty($tokens)) return 'pending';
    foreach ($tokens as $tok) {
        $low = strtolower($tok);
        if (strpos($tok, '✓') === false && strpos($low, 'done') === false && strpos($low, 'completed') === false) {
            return 'pending';
        }
    }
    return 'done';
}

function isWkJobReadyForUpload($row) {
    $ssrStages = [
        'image_user', 'xml_medium_user', 'xml_complex_user', 'xml_qc_user',
        'ocr_user', 'ocr_qc_user', 'doaj_user', 'doaj_qc_user'
    ];
    $checkGroup = function($stages) use ($row) {
        $hasDone = false;
        foreach ($stages as $st) {
            $res = isWkStageCompleted($row[$st] ?? '');
            if ($res === 'pending') return false;
            if ($res === 'done') $hasDone = true;
        }
        return $hasDone;
    };

    $stLow = strtolower(trim((string)($row['status'] ?? '')));
    $isStatusCompleted = in_array($stLow, ['completed', 'uploaded', 'despatched'], true);

    $ready = $checkGroup($ssrStages) || $isStatusCompleted;
    if (!$ready) {
        // Fallback for legacy completed SSR jobs
        $legacyStages = ['image_user', 'eq_permalink_user', 'reference_user', 'content_user', 'qc_user'];
        $ready = $checkGroup($legacyStages);
    }
    if (!$ready) return false;

    $des = trim((string)($row['des_date'] ?? ''));
    return ($des !== '' && $des !== '0000-00-00') || $isStatusCompleted;
}

// Handle AJAX requests
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json; charset=utf-8');
    $act = trim((string)$_POST['action']);

    if ($act === 'update_billed') {
        $job_id = (int)($_POST['job_id'] ?? 0);
        if ($job_id <= 0) {
            echo json_encode(['success' => false, 'error' => 'Invalid job ID.']);
            exit;
        }
        $billed = trim((string)($_POST['billed'] ?? 'Pending'));
        if ($billed === '') $billed = 'Pending';
        $st = $mysqli->prepare("UPDATE wk_jats_jobs SET billed = ? WHERE id = ? AND is_deleted = 0");
        if (!$st) {
            echo json_encode(['success' => false, 'error' => 'Prepare failed: ' . $mysqli->error]);
            exit;
        }
        $st->bind_param("si", $billed, $job_id);
        $ok = $st->execute();
        $st->close();

        echo json_encode($ok ? ['success' => true, 'message' => 'Billed status updated.'] : ['success' => false, 'error' => 'Failed to update billed status.']);
        exit;
    }

    if ($act === 'save_job_details') {
        $job_id = (int)($_POST['job_id'] ?? 0);
        if ($job_id <= 0) {
            echo json_encode(['success' => false, 'error' => 'Invalid job ID.']);
            exit;
        }
        $billed = trim((string)($_POST['billed'] ?? 'Pending'));
        $des_date = trim((string)($_POST['despatched_date'] ?? ''));
        $des_date_sql = ($des_date !== '' && $des_date !== '0000-00-00') ? $des_date : null;
        $procs = array_values(array_filter(array_map('trim', (array)($_POST['processes'] ?? [])), fn($v) => $v !== ''));
        $proc_str = implode(',', $procs);
        $articles_text = trim((string)($_POST['articles_text'] ?? ''));

        $st = $mysqli->prepare("UPDATE wk_jats_jobs SET billed = ?, des_date = ?, wk_upload_processes = ?, wk_upload_articles = ? WHERE id = ? AND is_deleted = 0");
        if (!$st) {
            echo json_encode(['success' => false, 'error' => 'Prepare failed: ' . $mysqli->error]);
            exit;
        }
        $st->bind_param("ssssi", $billed, $des_date_sql, $proc_str, $articles_text, $job_id);
        $ok = $st->execute();
        $st->close();

        echo json_encode($ok ? ['success' => true, 'message' => 'WK Upload details updated successfully.'] : ['success' => false, 'error' => 'Failed to update record.']);
        exit;
    }

    echo json_encode(['success' => false, 'error' => 'Unknown action.']);
    exit;
}

if (isset($_GET['fetch']) && $_GET['fetch'] === 'data') {
    header('Content-Type: application/json; charset=utf-8');
    $rows = [];
    if ($wk_table_exists) {
        $res = $mysqli->query("SELECT id, rec_date, journal_name, year_volume_issue, pubcode, issn, pages, des_date, remarks, billed, status, process_type, image_user, xml_medium_user, xml_complex_user, xml_qc_user, ocr_user, ocr_qc_user, doaj_user, doaj_qc_user, eq_permalink_user, reference_user, content_user, qc_user, wk_upload_processes, wk_upload_articles FROM wk_jats_jobs WHERE is_deleted = 0 ORDER BY des_date DESC, id DESC");
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                if (!isWkJobReadyForUpload($r)) continue;
                $des_raw = trim((string)($r['des_date'] ?? ''));
                $des_fmt = ($des_raw !== '' && $des_raw !== '0000-00-00') ? date('d-M-Y', strtotime($des_raw)) : '—';
                $des_month = ($des_raw !== '' && $des_raw !== '0000-00-00') ? date('M', strtotime($des_raw)) : '';
                $des_year = ($des_raw !== '' && $des_raw !== '0000-00-00') ? date('Y', strtotime($des_raw)) : '';
                $rec_raw = trim((string)($r['rec_date'] ?? ''));
                $rec_fmt = ($rec_raw !== '' && $rec_raw !== '0000-00-00') ? date('d-M-Y', strtotime($rec_raw)) : '—';

                $billed_val = trim((string)($r['billed'] ?? ''));
                if ($billed_val === '' || strtolower($billed_val) === 'no') $billed_val = 'Pending';

                $rows[] = [
                    'id'                  => (int)$r['id'],
                    'rec_date'            => $rec_raw,
                    'rec_date_fmt'        => $rec_fmt,
                    'journal_name'        => (string)($r['journal_name'] ?? ''),
                    'year_volume_issue'   => (string)($r['year_volume_issue'] ?? ''),
                    'pubcode'             => (string)($r['pubcode'] ?? ''),
                    'issn'                => (string)($r['issn'] ?? ''),
                    'pages'               => (int)($r['pages'] ?? 0),
                    'des_date'            => $des_raw,
                    'des_date_fmt'        => $des_fmt,
                    'des_month'           => $des_month,
                    'des_year'            => $des_year,
                    'remarks'             => (string)($r['remarks'] ?? ''),
                    'billed'              => $billed_val,
                    'process_type'        => (string)($r['process_type'] ?? ''),
                    'wk_upload_processes' => (string)($r['wk_upload_processes'] ?? ''),
                    'wk_upload_articles'  => (string)($r['wk_upload_articles'] ?? ''),
                ];
            }
        }
    }
    echo json_encode(['success' => true, 'data' => $rows]);
    exit;
}

$pageTitle = "WK Upload";
$currentPage = "wk_upload.php";
require 'header.php';

$billed_month_options = [];
$bm_start = new DateTime('2026-09-01');
$bm_end   = new DateTime('2027-12-01');
while ($bm_start <= $bm_end) {
    $billed_month_options[] = "By " . $bm_start->format("M'y");
    $bm_start->modify('+1 month');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>WK Upload</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background-color: #f4f6f9; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; font-size: 13px; }
        .main-wrapper { margin-top: 72px; }
        .card { border: none; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.06); }
        #wkUploadTable { font-size: 12px; border-collapse: separate; border-spacing: 0; width: 100%; }
        #wkUploadTable thead th {
            background-color: #5a6268; color: #ffffff; text-align: center; vertical-align: middle;
            font-weight: 700; padding: 9px 8px; border: 1px solid #495057; white-space: nowrap; font-size: 11px;
        }
        #wkUploadTable tbody td {
            vertical-align: middle; text-align: center; padding: 8px 8px;
            border: 1px solid #dee2e6; white-space: nowrap;
        }
        .table-scroll-wk { overflow-x: auto; max-height: 620px; }
        div.table-scroll-wk::-webkit-scrollbar { width: 5px !important; height: 5px !important; }
        div.table-scroll-wk::-webkit-scrollbar-track { background: #f1f5f9 !important; border-radius: 4px !important; }
        div.table-scroll-wk::-webkit-scrollbar-thumb { background: #94a3b8 !important; border-radius: 4px !important; }
        .billed-pill-done {
            background-color: #d1fae5; color: #065f46; border: 1px solid #6ee7b7;
            border-radius: 999px; padding: 3px 10px; font-weight: 700; font-size: 11px; display: inline-block;
        }
        .billed-pill-pending {
            background-color: #fef3c7; color: #92400e; border: 1px solid #fcd34d;
            border-radius: 999px; padding: 3px 10px; font-weight: 700; font-size: 11px; display: inline-block;
        }
        .excel-paste { font-family: monospace; font-size: 12px; }
        #notificationContainer { position: fixed; top: 75px; right: 20px; z-index: 9999; }
    </style>
</head>
<body>
<div id="notificationContainer"></div>

<div class="container-fluid main-wrapper px-4 pb-5">
    <div class="card mb-4">
        <div class="card-header py-3" style="background-color: #5e6b77; border-bottom: 2px solid #475569;">
            <h5 class="mb-0 fw-bold" style="color: #ffffff !important;">
                <i class="bi bi-send-check-fill me-2" style="color: #ffffff !important;"></i> WK Upload
            </h5>
        </div>

        <div class="card-body p-4">
            <!-- FILTER BAR (Search + Multi-Select Filters) -->
            <div class="row g-2 mb-4 bg-light p-3 rounded border shadow-sm align-items-end">
                <div class="col-md-2">
                    <label class="form-label text-muted small fw-bold mb-1">Search</label>
                    <input type="text" id="wkUpSearch" class="form-control form-control-sm" placeholder="Search Journal, Pubcode, ISSN...">
                </div>
                <div class="col-md-2">
                    <label class="form-label text-muted small fw-bold mb-1">Journal</label>
                    <div class="dropdown wku-multi-wrap" id="wku_journal_wrap" style="position:relative;">
                        <button type="button" class="btn btn-white border form-select form-select-sm text-start text-truncate wku-multi-btn" data-placeholder="All Journals" id="wku_journal_btn" style="background:#fff; padding-right:24px;">
                            <span id="wku_journal_text">All Journals</span>
                        </button>
                        <ul class="dropdown-menu p-2 shadow-sm wku-multi-menu" id="wku_journal_menu" style="top:100%; left:0; margin-top:2px; min-width:220px; width:max-content; max-height:none; overflow-y:visible; font-size:11.5px; z-index:1060;"></ul>
                    </div>
                </div>
                <div class="col-md-2">
                    <label class="form-label text-muted small fw-bold mb-1">Pubcode</label>
                    <div class="dropdown wku-multi-wrap" id="wku_pubcode_wrap" style="position:relative;">
                        <button type="button" class="btn btn-white border form-select form-select-sm text-start text-truncate wku-multi-btn" data-placeholder="All Pubcodes" id="wku_pubcode_btn" style="background:#fff; padding-right:24px;">
                            <span id="wku_pubcode_text">All Pubcodes</span>
                        </button>
                        <ul class="dropdown-menu p-2 shadow-sm wku-multi-menu" id="wku_pubcode_menu" style="top:100%; left:0; margin-top:2px; min-width:190px; width:max-content; max-height:none; overflow-y:visible; font-size:11.5px; z-index:1060;"></ul>
                    </div>
                </div>
                <div class="col-md-1">
                    <label class="form-label text-muted small fw-bold mb-1">Process</label>
                    <div class="dropdown wku-multi-wrap" id="wku_process_wrap" style="position:relative;">
                        <button type="button" class="btn btn-white border form-select form-select-sm text-start text-truncate wku-multi-btn" data-placeholder="All Processes" id="wku_process_btn" style="background:#fff; padding-right:24px;">
                            <span id="wku_process_text">All Processes</span>
                        </button>
                        <ul class="dropdown-menu p-2 shadow-sm wku-multi-menu" id="wku_process_menu" style="top:100%; left:0; margin-top:2px; min-width:160px; width:max-content; max-height:none; overflow-y:visible; font-size:11.5px; z-index:1060;"></ul>
                    </div>
                </div>
                <div class="col-md-2">
                    <label class="form-label text-muted small fw-bold mb-1">Billed Status</label>
                    <div class="dropdown wku-multi-wrap" id="wku_billed_wrap" style="position:relative;">
                        <button type="button" class="btn btn-white border form-select form-select-sm text-start text-truncate wku-multi-btn" data-placeholder="All Data" id="wku_billed_btn" style="background:#fff; padding-right:24px;">
                            <span id="wku_billed_text">All Data</span>
                        </button>
                        <ul class="dropdown-menu p-2 shadow-sm wku-multi-menu" id="wku_billed_menu" style="top:100%; left:0; margin-top:2px; min-width:190px; width:max-content; max-height:none; overflow-y:visible; font-size:11.5px; z-index:1060;"></ul>
                    </div>
                </div>
                <div class="col-md-2">
                    <label class="form-label text-muted small fw-bold mb-1">Month (Dispatch)</label>
                    <div class="dropdown wku-multi-wrap" id="wku_month_wrap" style="position:relative;">
                        <button type="button" class="btn btn-white border form-select form-select-sm text-start text-truncate wku-multi-btn" data-placeholder="All Months" id="wku_month_btn" style="background:#fff; padding-right:24px;">
                            <span id="wku_month_text">All Months</span>
                        </button>
                        <ul class="dropdown-menu p-2 shadow-sm wku-multi-menu" id="wku_month_menu" style="top:100%; left:0; margin-top:2px; min-width:170px; width:max-content; max-height:none; overflow-y:visible; font-size:11.5px; z-index:1060;"></ul>
                    </div>
                </div>
                <div class="col-md-1">
                    <label class="form-label text-muted small fw-bold mb-1">Year</label>
                    <div class="dropdown wku-multi-wrap" id="wku_year_wrap" style="position:relative;">
                        <button type="button" class="btn btn-white border form-select form-select-sm text-start text-truncate wku-multi-btn" data-placeholder="All Years" id="wku_year_btn" style="background:#fff; padding-right:24px;">
                            <span id="wku_year_text">All Years</span>
                        </button>
                        <ul class="dropdown-menu p-2 shadow-sm wku-multi-menu" id="wku_year_menu" style="top:100%; right:0; left:auto; margin-top:2px; min-width:150px; width:max-content; max-height:none; overflow-y:visible; font-size:11.5px; z-index:1060;"></ul>
                    </div>
                </div>

                <div class="col-md-12 d-flex justify-content-end gap-2 mt-3 border-top pt-3">
                    <button type="button" id="clearFilterBtn" class="btn btn-outline-secondary btn-sm px-4 fw-bold shadow-sm">
                        <i class="fas fa-undo me-1"></i> Reset
                    </button>
                    <button type="button" id="applyFilterBtn" class="btn btn-primary btn-sm px-4 fw-bold shadow-sm">
                        <i class="fas fa-filter me-1"></i> Apply Filters
                    </button>
                    <button type="button" id="downloadMonthlyExcelBtn" class="btn btn-success btn-sm px-4 fw-bold shadow-sm text-white">
                        <i class="bi bi-file-earmark-excel me-1"></i> Download Client Excel
                    </button>
                </div>
            </div>

            <!-- TABLE (Exact Requested Columns) -->
            <div class="table-scroll-wk">
                <table id="wkUploadTable" class="table table-hover mb-0 border-top">
                    <thead>
                        <tr>
                            <th>REC. DATE</th>
                            <th>JOURNAL</th>
                            <th>YEAR_VOLUME_ISSUE</th>
                            <th>PUBCODE</th>
                            <th>ISSN</th>
                            <th>PAGES</th>
                            <th>DISPATCH DATE</th>
                            <th>REMARKS</th>
                            <th>BILLED</th>
                            <th>ACTION</th>
                        </tr>
                    </thead>
                    <tbody id="wkUploadBody">
                        <tr>
                            <td colspan="10" class="text-center text-muted py-4">Loading completed WK JATS jobs...</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Update Delivery & Articles Modal (Matching UQ Upload) -->
<div class="modal fade" id="wkUploadModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form id="wkUploadForm">
                <div class="modal-header bg-light">
                    <h5 class="modal-title fw-bold">Update Delivery &amp; Articles <span id="modalJobTitle" class="badge bg-primary ms-2"></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>

                <div class="modal-body p-4">
                    <input type="hidden" name="action" value="save_job_details">
                    <input type="hidden" name="job_id" id="modal_job_id" value="">

                    <div class="row mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-bold text-dark">Billed Status</label>
                            <select name="billed" id="modal_billed" class="form-select border-secondary">
                                <option value="Pending">Pending</option>
                                <?php foreach ($billed_month_options as $bm_opt): ?>
                                    <option value="<?= h($bm_opt) ?>"><?= h($bm_opt) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold text-dark">Dispatch Date</label>
                            <input type="date" name="despatched_date" id="modal_despatched_date" class="form-control border-secondary">
                        </div>
                    </div>

                    <!-- Process Checkboxes: SSO, DOAJ, AOP, OCR, PMC -->
                    <div class="mb-4 p-3 border rounded bg-light">
                        <label class="form-label fw-bold text-dark mb-2">
                            <i class="bi bi-ui-checks-grid text-primary me-1"></i> Apply Processes to pasted Articles:
                        </label>
                        <p class="text-muted small mb-2">Each checked process creates a separate row. Rows will be grouped by process.</p>
                        <div class="row g-2">
                            <?php foreach (['SSO', 'DOAJ', 'AOP', 'OCR', 'PMC'] as $pr): ?>
                                <div class="col-md-4">
                                    <div class="form-check">
                                        <input class="form-check-input proc-checkbox" type="checkbox" name="processes[]" value="<?= $pr ?>" id="p_<?= strtolower($pr) ?>">
                                        <label class="form-check-label" for="p_<?= strtolower($pr) ?>"><?= $pr ?></label>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="mb-2">
                        <label class="form-label fw-bold text-dark mb-1"><i class="bi bi-file-earmark-spreadsheet text-success me-1"></i> Paste Articles &amp; Base Counts</label>
                        <textarea name="articles_text" id="modal_articles_text" class="form-control excel-paste" rows="7" placeholder="Paste article lines here..."></textarea>
                    </div>
                </div>

                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success px-4 fw-bold">
                        <i class="bi bi-save me-1"></i> Save Updates
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.sheetjs.com/xlsx-0.20.3/package/dist/xlsx.full.min.js"></script>
<script>
let allRows = [];
let filteredRows = [];
let filtersPopulated = false;

function esc(s) {
    return String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function showNotification(msg, type = 'success') {
    const bg = type === 'success' ? 'bg-success' : 'bg-danger';
    const el = document.createElement('div');
    el.className = `toast show align-items-center text-white ${bg} border-0 mb-2 shadow`;
    el.innerHTML = `<div class="d-flex"><div class="toast-body fw-medium">${esc(msg)}</div><button type="button" class="btn-close btn-close-white me-2 m-auto" onclick="this.closest('.toast').remove()"></button></div>`;
    document.getElementById('notificationContainer').appendChild(el);
    setTimeout(() => el.remove(), 3500);
}

const BILLED_OPTIONS = <?= json_encode(array_merge(['Pending'], $billed_month_options)) ?>;
const MONTH_OPTIONS = [
    {value:'Jan', label:'January'}, {value:'Feb', label:'February'}, {value:'Mar', label:'March'},
    {value:'Apr', label:'April'}, {value:'May', label:'May'}, {value:'Jun', label:'June'},
    {value:'Jul', label:'July'}, {value:'Aug', label:'August'}, {value:'Sep', label:'September'},
    {value:'Oct', label:'October'}, {value:'Nov', label:'November'}, {value:'Dec', label:'December'}
];
const YEAR_OPTIONS = ['2024', '2025', '2026', '2027'].map(y => ({value: y, label: y}));
const PROCESS_OPTIONS = ['SSO', 'DOAJ', 'AOP', 'OCR', 'PMC'].map(p => ({value: p, label: p}));

function populateWkuMenu(targetId, title, items) {
    const menu = document.getElementById(targetId + '_menu');
    if (!menu) return;
    let html = `<li class="d-flex justify-content-between align-items-center px-2 pb-1 mb-1 border-bottom">
        <span class="text-muted fw-bold" style="font-size:10.5px;">${esc(title)}</span>
        <a href="javascript:void(0)" class="text-danger small text-decoration-none wku-multi-clear" data-target="${targetId}" style="font-size:10.5px;">Clear</a>
    </li>`;
    items.forEach((it, idx) => {
        const chkId = `${targetId}_opt_${idx}`;
        html += `<li class="px-2 py-0" style="line-height:1.35;">
            <div class="form-check mb-0">
                <input class="form-check-input wku-multi-chk" type="checkbox" value="${esc(it.value)}" data-label="${esc(it.label)}" data-target="${targetId}" id="${chkId}">
                <label class="form-check-label w-100 text-nowrap" for="${chkId}" style="cursor:pointer;">${esc(it.label)}</label>
            </div>
        </li>`;
    });
    menu.innerHTML = html;
}

function updateWkuMultiText(targetId) {
    const btn = document.getElementById(targetId + '_btn');
    const textEl = document.getElementById(targetId + '_text');
    if (!btn || !textEl) return;
    const ph = btn.dataset.placeholder || 'Select';
    const checked = Array.from(document.querySelectorAll('.wku-multi-chk[data-target="' + targetId + '"]:checked'));
    if (checked.length === 0) textEl.textContent = ph;
    else if (checked.length === 1) textEl.textContent = checked[0].dataset.label || checked[0].value;
    else textEl.textContent = checked.length + ' Selected';
}

function getWkuChecked(targetId) {
    return Array.from(document.querySelectorAll('.wku-multi-chk[data-target="' + targetId + '"]:checked')).map(c => c.value);
}

document.addEventListener('click', function(e) {
    const fBtn = e.target.closest('.wku-multi-btn');
    if (fBtn) {
        const wrap = fBtn.closest('.wku-multi-wrap');
        const menu = wrap ? wrap.querySelector('.wku-multi-menu') : null;
        document.querySelectorAll('.wku-multi-menu').forEach(m => { if (m !== menu) m.classList.remove('show'); });
        if (menu) menu.classList.toggle('show');
        return;
    }
    if (e.target.closest('.wku-multi-menu')) {
        const clr = e.target.closest('.wku-multi-clear');
        if (clr) {
            const tid = clr.dataset.target;
            document.querySelectorAll('.wku-multi-chk[data-target="' + tid + '"]').forEach(c => c.checked = false);
            updateWkuMultiText(tid);
        }
        return;
    }
    document.querySelectorAll('.wku-multi-menu').forEach(m => m.classList.remove('show'));
});

document.addEventListener('change', function(e) {
    if (e.target.classList.contains('wku-multi-chk')) {
        updateWkuMultiText(e.target.dataset.target);
    }
});

function populateDropdowns() {
    if (filtersPopulated) return;
    filtersPopulated = true;
    const journals = [...new Set(allRows.map(r => r.journal_name).filter(Boolean))].sort().map(j => ({value: j, label: j}));
    const pubcodes = [...new Set(allRows.map(r => r.pubcode).filter(Boolean))].sort().map(p => ({value: p, label: p}));
    populateWkuMenu('wku_journal', 'ALL JOURNALS', journals);
    populateWkuMenu('wku_pubcode', 'ALL PUBCODES', pubcodes);
    populateWkuMenu('wku_process', 'ALL PROCESSES', PROCESS_OPTIONS);
    populateWkuMenu('wku_billed', 'BILLED STATUS', BILLED_OPTIONS.map(b => ({value: b, label: b})));
    populateWkuMenu('wku_month', 'MONTH (DISPATCH)', MONTH_OPTIONS);
    populateWkuMenu('wku_year', 'YEAR (DISPATCH)', YEAR_OPTIONS);
}

function applyFiltersAndRender() {
    const qVal = (document.getElementById('wkUpSearch').value || '').trim().toLowerCase();
    const jVals = getWkuChecked('wku_journal');
    const pcVals = getWkuChecked('wku_pubcode');
    const prVals = getWkuChecked('wku_process');
    const bVals = getWkuChecked('wku_billed');
    const mVals = getWkuChecked('wku_month');
    const yVals = getWkuChecked('wku_year');

    filteredRows = allRows.filter(r => {
        if (qVal) {
            const hay = [r.journal_name, r.pubcode, r.issn, r.year_volume_issue, r.remarks, r.billed].join(' ').toLowerCase();
            if (!hay.includes(qVal)) return false;
        }
        if (jVals.length && !jVals.includes(r.journal_name)) return false;
        if (pcVals.length && !pcVals.includes(r.pubcode)) return false;
        if (prVals.length) {
            const combined = ((r.wk_upload_processes || '') + ',' + (r.process_type || '')).toUpperCase();
            const matchProc = prVals.some(pr => pr === 'SSO' ? (combined.includes('SSO') || combined.includes('SSR')) : combined.includes(pr));
            if (!matchProc) return false;
        }
        if (bVals.length) {
            const rTokens = (r.billed || 'Pending').split(',').map(s => s.trim()).filter(Boolean);
            if (!rTokens.some(t => bVals.includes(t))) return false;
        }
        if (mVals.length && !mVals.includes(r.des_month)) return false;
        if (yVals.length && !yVals.includes(r.des_year)) return false;
        return true;
    });

    const tbody = document.getElementById('wkUploadBody');
    if (filteredRows.length === 0) {
        tbody.innerHTML = `<tr><td colspan="10" class="text-center text-muted py-4">No completed WK JATS jobs ready for upload.</td></tr>`;
        return;
    }

    tbody.innerHTML = filteredRows.map(r => {
        const curTokens = (r.billed || 'Pending').split(',').map(s => s.trim()).filter(Boolean);
        const displayBilled = curTokens.length ? curTokens.join(', ') : 'Pending';
        const opts = [...new Set([...BILLED_OPTIONS, ...curTokens])];
        const menuItemsHtml = opts.map((opt, idx) => {
            const chkId = `row_billed_${r.id}_${idx}`;
            const isChk = curTokens.includes(opt) ? 'checked' : '';
            return `<li class="px-2 py-0" style="line-height:1.4;">
                <div class="form-check mb-0 text-start">
                    <input class="form-check-input row-billed-chk" type="checkbox" value="${esc(opt)}" data-job-id="${r.id}" id="${chkId}" ${isChk}>
                    <label class="form-check-label w-100 text-nowrap" for="${chkId}" style="cursor:pointer;">${esc(opt)}</label>
                </div>
            </li>`;
        }).join('');
        const billedHtml = `<div class="dropdown row-billed-wrap d-inline-block" data-job-id="${r.id}" style="position:relative;">
            <button type="button" id="row_billed_btn_${r.id}" class="btn btn-white border form-select form-select-sm text-start text-truncate row-billed-btn" data-job-id="${r.id}" style="min-width:135px; max-width:200px; background-color:#ffffff; color:#212529; border:1px solid #cbd5e1 !important; font-size:11.5px; font-weight:500; border-radius:6px; padding:2px 24px 2px 10px;">
                <span id="row_billed_text_${r.id}">${esc(displayBilled)}</span>
            </button>
            <ul class="dropdown-menu p-2 shadow row-billed-menu" id="row_billed_menu_${r.id}" data-job-id="${r.id}" style="position:fixed; min-width:185px; max-height:none; overflow-y:visible; font-size:11.5px; z-index:2000;">
                <li class="d-flex justify-content-between align-items-center px-2 pb-1 mb-1 border-bottom">
                    <span class="text-muted fw-bold" style="font-size:10.5px;">BILLED STATUS</span>
                    <a href="javascript:void(0)" class="text-danger small text-decoration-none row-billed-clear" data-job-id="${r.id}" style="font-size:10.5px;">Clear</a>
                </li>
                ${menuItemsHtml}
            </ul>
        </div>`;
        return `<tr>
            <td>${esc(r.rec_date_fmt)}</td>
            <td class="text-start fw-semibold">${esc(r.journal_name || '—')}</td>
            <td>${esc(r.year_volume_issue || '—')}</td>
            <td><span class="badge bg-light text-dark border">${esc(r.pubcode || '—')}</span></td>
            <td>${esc(r.issn || '—')}</td>
            <td class="fw-bold">${r.pages}</td>
            <td><i class="bi bi-calendar-event text-muted me-1"></i>${esc(r.des_date_fmt)}</td>
            <td>${esc(r.remarks || '—')}</td>
            <td>${billedHtml}</td>
            <td>
                <div class="d-inline-flex align-items-center gap-2">
                    <button type="button" class="btn btn-success btn-sm px-2 py-0 fw-semibold" style="height:26px;" onclick="downloadRowExcel(${r.id})">
                        <i class="bi bi-file-earmark-excel me-1"></i>Excel
                    </button>
                </div>
            </td>
        </tr>`;
    }).join('');
}

function loadWkUploadData() {
    fetch('wk_upload.php?fetch=data')
        .then(r => r.json())
        .then(res => {
            if (!res || !res.success) return;
            allRows = res.data || [];
            populateDropdowns();
            applyFiltersAndRender();
        });
}

function updateInlineBilled(jobId, billedVal) {
    const fd = new FormData();
    fd.append('action', 'update_billed');
    fd.append('job_id', jobId);
    fd.append('billed', billedVal);
    fetch('wk_upload.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            if (res && res.success) {
                const row = allRows.find(r => r.id === jobId);
                if (row) row.billed = billedVal;
                if (typeof showNotification === 'function') showNotification(res.message, 'success');
            } else {
                alert((res && res.error) ? res.error : 'Failed to update billed status.');
                loadWkUploadData();
            }
        })
        .catch(() => {
            alert('Error updating billed status.');
        });
}

document.addEventListener('click', function(e) {
    const rbBtn = e.target.closest('.row-billed-btn');
    if (rbBtn) {
        e.stopPropagation();
        const jid = rbBtn.dataset.jobId;
        const menu = document.getElementById('row_billed_menu_' + jid);
        document.querySelectorAll('.wku-multi-menu').forEach(m => m.classList.remove('show'));
        document.querySelectorAll('.row-billed-menu').forEach(m => { if (m !== menu) m.classList.remove('show'); });
        if (menu) {
            const willShow = !menu.classList.contains('show');
            if (willShow) {
                const rect = rbBtn.getBoundingClientRect();
                menu.style.left = Math.min(rect.left, window.innerWidth - 200) + 'px';
                menu.style.visibility = 'hidden';
                menu.classList.add('show');
                const menuH = menu.offsetHeight || 360;
                menu.classList.remove('show');
                menu.style.visibility = '';
                const spaceBelow = window.innerHeight - rect.bottom;
                if (spaceBelow < menuH + 10 && rect.top > menuH + 10) {
                    menu.style.top = 'auto';
                    menu.style.bottom = (window.innerHeight - rect.top + 2) + 'px';
                } else {
                    menu.style.bottom = 'auto';
                    menu.style.top = Math.max(8, Math.min(rect.bottom + 2, window.innerHeight - menuH - 8)) + 'px';
                }
            }
            menu.classList.toggle('show', willShow);
        }
        return;
    }
    if (e.target.closest('.row-billed-menu')) {
        const clr = e.target.closest('.row-billed-clear');
        if (clr) {
            const jid = parseInt(clr.dataset.jobId, 10);
            document.querySelectorAll(`.row-billed-chk[data-job-id="${jid}"]`).forEach(c => {
                c.checked = (c.value === 'Pending');
            });
            const txtEl = document.getElementById('row_billed_text_' + jid);
            if (txtEl) txtEl.textContent = 'Pending';
            updateInlineBilled(jid, 'Pending');
        }
        return;
    }
    document.querySelectorAll('.row-billed-menu').forEach(m => m.classList.remove('show'));
});

document.addEventListener('change', function(e) {
    if (!e.target.classList.contains('row-billed-chk')) return;
    const jid = parseInt(e.target.dataset.jobId, 10);
    const chks = Array.from(document.querySelectorAll(`.row-billed-chk[data-job-id="${jid}"]`));
    if (e.target.value === 'Pending' && e.target.checked) {
        chks.forEach(c => { if (c.value !== 'Pending') c.checked = false; });
    } else if (e.target.value !== 'Pending' && e.target.checked) {
        chks.forEach(c => { if (c.value === 'Pending') c.checked = false; });
    }
    const selected = chks.filter(c => c.checked).map(c => c.value);
    const newVal = selected.length ? selected.join(', ') : 'Pending';
    if (!selected.length) {
        const pendChk = chks.find(c => c.value === 'Pending');
        if (pendChk) pendChk.checked = true;
    }
    const txtEl = document.getElementById('row_billed_text_' + jid);
    if (txtEl) txtEl.textContent = newVal;
    updateInlineBilled(jid, newVal);
});

function openWkUploadModal(id) {
    const row = allRows.find(r => r.id === id);
    if (!row) return;
    document.getElementById('modal_job_id').value = row.id;
    document.getElementById('modalJobTitle').textContent = row.pubcode || row.journal_name || ('#' + row.id);
    document.getElementById('modal_billed').value = row.billed || 'Pending';
    document.getElementById('modal_despatched_date').value = (row.des_date && row.des_date !== '0000-00-00') ? row.des_date : '';
    document.getElementById('modal_articles_text').value = row.wk_upload_articles || '';

    const savedProcs = (row.wk_upload_processes || '').split(',').map(s => s.trim().toUpperCase()).filter(Boolean);
    document.querySelectorAll('.proc-checkbox').forEach(cb => {
        cb.checked = savedProcs.includes(cb.value.toUpperCase());
    });

    new bootstrap.Modal(document.getElementById('wkUploadModal')).show();
}

function downloadRowExcel(id) {
    const r = allRows.find(x => x.id === id);
    if (!r || typeof XLSX === 'undefined') return;
    const procs = (r.wk_upload_processes || r.process_type || 'JATS').split(',').map(s => s.trim()).filter(Boolean);
    const articles = (r.wk_upload_articles || '').split(/\r?\n/).map(s => s.trim()).filter(Boolean);
    const sheetRows = [['Rec. Date', 'Journal', 'Year_Volume_Issue', 'Pubcode', 'ISSN', 'Pages', 'Process', 'Article', 'Dispatch Date', 'Billed']];
    if (articles.length > 0) {
        procs.forEach(pr => {
            articles.forEach(art => {
                sheetRows.push([r.rec_date_fmt, r.journal_name, r.year_volume_issue, r.pubcode, r.issn, r.pages, pr, art, r.des_date_fmt, r.billed]);
            });
        });
    } else {
        sheetRows.push([r.rec_date_fmt, r.journal_name, r.year_volume_issue, r.pubcode, r.issn, r.pages, procs.join(', '), '', r.des_date_fmt, r.billed]);
    }
    const wb = XLSX.utils.book_new();
    const ws = XLSX.utils.aoa_to_sheet(sheetRows);
    XLSX.utils.book_append_sheet(wb, ws, 'WK_Upload');
    XLSX.writeFile(wb, `${(r.pubcode || r.journal_name || 'WK_Job').replace(/[^a-zA-Z0-9_-]/g, '_')}.xlsx`);
}

document.getElementById('downloadMonthlyExcelBtn').addEventListener('click', function() {
    if (typeof XLSX === 'undefined' || filteredRows.length === 0) {
        showNotification('No records to export.', 'danger');
        return;
    }
    const sheetRows = [['Rec. Date', 'Journal', 'Year_Volume_Issue', 'Pubcode', 'ISSN', 'Pages', 'Dispatch Date', 'Remarks', 'Billed']];
    filteredRows.forEach(r => {
        sheetRows.push([r.rec_date_fmt, r.journal_name, r.year_volume_issue, r.pubcode, r.issn, r.pages, r.des_date_fmt, r.remarks, r.billed]);
    });
    const wb = XLSX.utils.book_new();
    const ws = XLSX.utils.aoa_to_sheet(sheetRows);
    XLSX.utils.book_append_sheet(wb, ws, 'WK_Upload');
    XLSX.writeFile(wb, 'WK_Upload_Report.xlsx');
});

document.getElementById('applyFilterBtn').addEventListener('click', applyFiltersAndRender);
document.getElementById('wkUpSearch').addEventListener('keydown', function(e) {
    if (e.key === 'Enter') { e.preventDefault(); applyFiltersAndRender(); }
});
document.getElementById('clearFilterBtn').addEventListener('click', function() {
    document.getElementById('wkUpSearch').value = '';
    ['wku_journal','wku_pubcode','wku_process','wku_billed','wku_month','wku_year'].forEach(tid => {
        document.querySelectorAll('.wku-multi-chk[data-target="' + tid + '"]').forEach(c => c.checked = false);
        updateWkuMultiText(tid);
    });
    applyFiltersAndRender();
});

document.getElementById('wkUploadForm').addEventListener('submit', function(e) {
    e.preventDefault();
    fetch('wk_upload.php', { method: 'POST', body: new FormData(this) })
        .then(r => r.json())
        .then(res => {
            if (res.success) {
                bootstrap.Modal.getInstance(document.getElementById('wkUploadModal')).hide();
                showNotification(res.message, 'success');
                loadWkUploadData();
            } else {
                showNotification(res.error || 'Failed to save.', 'danger');
            }
        });
});

document.addEventListener('DOMContentLoaded', loadWkUploadData);
</script>
</body>
</html>
