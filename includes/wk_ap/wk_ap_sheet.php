<?php
/**
 * WK-AP register sections of @RTS_AP.xlsx: Meeting, Client Report, Error Report, Invoice.
 * Values are typed or imported; Invoice can also take rows from uploaded jobs.
 * A page calls wk_ap_sheet('meeting'|'client_report'|'error_report'|'invoice').
 */
require_once __DIR__ . '/wk_ap_layout.php';

/**
 * fields: column => [label, type, Excel header if different]. Types: date, text, num, area.
 * key: required field. date: column used by the date filters. anchors: headers that identify the block in Excel.
 */
function wk_ap_sheet_config($code) {
    $num = fn($label) => [$label, 'num'];
    $all = [
        'meeting' => [
            'title' => 'AP Meeting Report', 'icon' => 'fa-handshake', 'table' => 'wk_ap_meeting',
            'key' => 'name', 'date' => 'meeting_date', 'sno' => true, 'anchors' => ['ID', 'Name', 'Target Articles'],
            'fields' => [
                'meeting_date' => ['Date', 'date'], 'emp_code' => ['ID', 'text'], 'name' => ['Name', 'text'],
                'exp' => ['Exp', 'text'], 'process' => ['Process', 'text'], 'target_articles' => $num('Target Articles'),
                'achieved_articles' => $num('Achieved Articles'), 'production_pct' => $num('Production %'),
                'internal_error' => $num('Internal Error'), 'internal_points' => $num('Error Points'),
                'external_error' => $num('External Error'), 'external_points' => $num('Error Points'),
                'net_prod_pct' => $num('NET Prod %'), 'accuracy_pct' => $num('Accuracy %'),
                'leave_days' => $num('Leave'), 'remarks' => ['Remarks', 'area'],
            ],
        ],
        'client_report' => [
            'title' => 'AP Client Report', 'icon' => 'fa-chart-line', 'table' => 'wk_ap_client_report',
            'key' => 'journal_name', 'date' => 'report_date', 'sno' => true, 'anchors' => ['Journal name', 'Manager', 'Type of concern'],
            'fields' => [
                'report_date' => ['Date', 'date'], 'journal_name' => ['Journal name', 'text'], 'pubcode' => ['Pubcode', 'text'],
                'manager' => ['Manager', 'text'], 'pe' => ['PE', 'text'], 'vendor' => ['Vendor', 'text'],
                'concern_type' => ['Type of concern', 'text'], 'description' => ['Short description of concern', 'area'],
                'is_repeated' => ['Is the quality error repeated?', 'text'], 'vendor_comments' => ['Vendor Comments', 'area'],
                'error_accepted' => ['Error accepted by Vendor', 'text'], 'root_cause' => ['Root Cause Analysis', 'area'],
                'corrective_action' => ['Corrective And Preventive Action', 'area', 'Corrective And Preventive'],
                'pe_response' => ['PE response on vendor comments', 'area'], 'done_by' => ['Done by', 'text'],
            ],
        ],
        'error_report' => [
            'title' => 'AP Error Log', 'icon' => 'fa-exclamation-triangle', 'table' => 'wk_ap_error',
            'key' => 'article', 'date' => 'error_date', 'sno' => false, 'anchors' => ['Week', 'Error Type', 'Error Subtype'],
            'fields' => [
                'serial_no' => ['S. No.', 'text'], 'week' => ['Week', 'text'], 'error_date' => ['Date', 'date'],
                'team' => ['Team', 'text'], 'department' => ['Department', 'text'], 'taken_by' => ['Error Taken By', 'text'],
                'int_ext' => ['Internal /External', 'text', 'Internal'], 'client_name' => ['Client Name', 'text'],
                'article' => ['Article', 'text'], 'error_type' => ['Error Type', 'text'], 'error_subtype' => ['Error Subtype', 'text'],
                'yes_no' => ['Y/N', 'text'], 'made_by' => ['Error Made by', 'text'], 'reason' => ['Reason', 'area'],
            ],
        ],
        'invoice' => [
            'title' => 'AP Invoice', 'icon' => 'fa-file-invoice-dollar', 'table' => 'wk_ap_invoice',
            'key' => 'manuscript_id', 'date' => 'received_date', 'sno' => true, 'anchors' => ['Journal full name', 'Manuscript id'],
            'fields' => [
                'journal_name' => ['Journal full name', 'text'], 'pubcode' => ['Journal Pubcode', 'text'],
                'manuscript_id' => ['Manuscript id', 'text'], 'particulars' => ['Journal particulars', 'text'],
                'issn_no' => ['ISSN No', 'text'], 'pe' => ['PE', 'text'], 'received_date' => ['Received date', 'date'],
                'uploaded_date' => ['Uploaded date', 'date'], 'pages' => $num('Pages'), 'remarks' => ['Remarks', 'area'],
            ],
        ],
    ];
    return $all[$code];
}

function wk_ap_sheet_ensure_table(mysqli $db, array $cfg) {
    $columns = [];
    foreach ($cfg['fields'] as $k => $def) {
        $columns[$k] = $def[1] === 'date' ? "VARCHAR(20) NOT NULL DEFAULT ''" : 'TEXT NULL';
    }
    $db->query("CREATE TABLE IF NOT EXISTS `{$cfg['table']}` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `created_by` VARCHAR(100) NOT NULL DEFAULT '',
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    wk_ap_add_columns($db, $cfg['table'], $columns);
}

function wk_ap_sheet_insert(mysqli $db, array $cfg, array $data) {
    $cols = '`' . implode('`,`', array_keys($data)) . '`';
    $marks = implode(',', array_fill(0, count($data), '?'));
    wk_ap_run($db, "INSERT INTO `{$cfg['table']}` ($cols) VALUES ($marks)", array_values($data))->close();
}

/**
 * Reads one section's block: finds its header row, then takes rows up to the next blank one.
 * Returns the number of rows saved, or null when the header row is missing.
 */
function wk_ap_sheet_import(mysqli $db, $code, array $cfg, array $rows, $user, $defaultDate) {
    $clean = fn($s) => preg_replace('/[^a-z0-9]/', '', strtolower((string)$s));
    $start = null;
    foreach ($rows as $i => $row) {
        $cells = array_map($clean, $row);
        if (!array_diff(array_map($clean, $cfg['anchors']), $cells)) {
            $start = $i;
            break;
        }
    }
    if ($start === null) return null;

    $labels = [];
    foreach ($cfg['fields'] as $k => $def) {
        if ($code === 'meeting' && $k === 'meeting_date') continue;
        $labels[$k] = $def[2] ?? $def[0];
    }
    $map = wk_ap_map_header($rows[$start], $labels);

    $count = 0;
    for ($r = $start + 1; $r < count($rows); $r++) {
        $row = $rows[$r];
        if (trim(implode('', array_map('strval', $row))) === '') break;
        $data = ['created_by' => $user];
        foreach ($map as $i => $k) {
            $data[$k] = wk_ap_import_value($row[$i] ?? '', $cfg['fields'][$k][1]);
        }
        if (($data[$cfg['key']] ?? '') === '') continue;
        if ($code === 'meeting') $data['meeting_date'] = $defaultDate;
        wk_ap_sheet_insert($db, $cfg, $data);
        $count++;
    }
    return $count;
}

/** Adds an invoice line for every uploaded job that does not have one yet. */
function wk_ap_invoice_from_jobs(mysqli $db, array $cfg, $user) {
    wk_ap_ensure_table($db);
    $count = 0;
    foreach (wk_ap_all($db, "SELECT * FROM `wk_ap_jobs` WHERE `bucket` = 'upload' ORDER BY `id`") as $job) {
        $ref = $job['stream'] === 'CRX' ? $job['article_id'] : $job['journal_issue'];
        if ($ref === '') $ref = $job['pubcode'];
        if ($ref === '' || wk_ap_all($db, "SELECT 1 FROM `{$cfg['table']}` WHERE `manuscript_id`=? AND `pubcode`=? AND `received_date`=?", [$ref, $job['pubcode'], $job['received_date']])) continue;
        wk_ap_sheet_insert($db, $cfg, [
            'pubcode' => $job['pubcode'], 'manuscript_id' => $ref, 'particulars' => $job['journal_issue'],
            'issn_no' => (string)$job['issn_no'], 'pe' => $job['wk_pe'], 'received_date' => $job['received_date'],
            'uploaded_date' => $job['upload_date'], 'pages' => (string)$job['pages'], 'created_by' => $user,
        ]);
        $count++;
    }
    return $count;
}

function wk_ap_sheet_post(mysqli $db, $code, array $cfg, $user) {
    $act = $_POST['wk_action'] ?? '';
    $id = (string)(int)($_POST['row_id'] ?? 0);
    $msg = '';
    $err = false;

    if ($act === 'save_cell') {
        $k = (string)($_POST['field'] ?? '');
        $value = trim((string)($_POST['value'] ?? ''));
        $ok = false;
        if (isset($cfg['fields'][$k])) {
            $stmt = wk_ap_run($db, "SELECT * FROM `{$cfg['table']}` WHERE `id`=?", [$id]);
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($row) {
                wk_ap_run($db, "UPDATE `{$cfg['table']}` SET `$k`=? WHERE `id`=?", [$value, $id])->close();
                $ok = true;
            }
        }
        while (ob_get_level() > 0) ob_end_clean();
        header('Content-Type: application/json');
        echo json_encode(['ok' => $ok]);
        exit;
    }

    if ($act === 'add') {
        $data = ['created_by' => $user];
        foreach ($cfg['fields'] as $k => $def) {
            $data[$k] = trim((string)($_POST[$k] ?? ''));
        }
        if ($data[$cfg['key']] === '') {
            $msg = $cfg['fields'][$cfg['key']][0] . ' is required.';
            $err = true;
        } else {
            wk_ap_sheet_insert($db, $cfg, $data);
            $msg = 'Entry saved.';
        }
    } elseif ($act === 'delete') {
        wk_ap_run($db, "DELETE FROM `{$cfg['table']}` WHERE `id`=?", [$id])->close();
        $msg = 'Entry deleted.';
    } elseif ($act === 'from_jobs' && $code === 'invoice') {
        $msg = 'Added ' . wk_ap_invoice_from_jobs($db, $cfg, $user) . ' uploaded job(s).';
    } elseif ($act === 'import_excel') {
        $tmp = $_FILES['excel_file']['tmp_name'] ?? '';
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            $msg = 'Please choose an .xlsx or .csv file.';
            $err = true;
        } else {
            require_once __DIR__ . '/../master_excel_helper.php';
            $parsed = tapasi_parse_spreadsheet($tmp, (string)$_FILES['excel_file']['name']);
            $date = wk_ap_import_value($_POST['import_date'] ?? '', 'date') ?: date('Y-m-d');
            $n = empty($parsed['ok']) ? null : wk_ap_sheet_import($db, $code, $cfg, $parsed['rows'], $user, $date);
            $err = $n === null;
            if (!$err) wk_ap_keep_import($tmp, $_FILES['excel_file']['name'], $code);
            $msg = $err ? ($parsed['error'] ?? 'No ' . $cfg['title'] . ' header row found in the file.') : "Imported $n row(s).";
        }
    }

    while (ob_get_level() > 0) ob_end_clean();
    header('Location: ' . basename($_SERVER['PHP_SELF']) . '?' . http_build_query(['msg' => $msg, 'err' => (int)$err]));
    exit;
}

/** Input for one value; with $rowId it saves inline, without it it belongs to the Add form. */
function wk_ap_sheet_input($k, array $def, $value, $rowId = null) {
    $attr = $rowId === null
        ? 'name="' . wk_ap_h($k) . '"'
        : 'data-id="' . (int)$rowId . '" data-field="' . wk_ap_h($k) . '" aria-label="' . wk_ap_h($def[0]) . '"';
    $cls = $rowId === null ? '' : 'wk-cell';
    if ($def[1] === 'area') {
        return "<textarea $attr rows=\"2\" class=\"form-control form-control-sm wk-ap-area $cls\">" . wk_ap_h($value) . '</textarea>';
    }
    // A number box would blank imported text such as "95%", so those stay as text boxes.
    if ($def[1] === 'num' && $value !== '' && !is_numeric($value)) $def[1] = 'text';
    $type = ['date' => 'date', 'num' => 'number'][$def[1]] ?? 'text';
    $step = $type === 'number' ? ' step="any"' : '';
    return "<input type=\"$type\"$step $attr class=\"form-control form-control-sm $cls\" value=\"" . wk_ap_h($value) . '">';
}

function wk_ap_sheet($code) {
    global $mysqli;

    if (!wk_ap_require(true)) return;
    $cfg = wk_ap_sheet_config($code);
    wk_ap_view_file();
    $user = (string)($_SESSION['username'] ?? '');
    wk_ap_sheet_ensure_table($mysqli, $cfg);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        wk_ap_sheet_post($mysqli, $code, $cfg, $user);
    }

    $self = basename($_SERVER['PHP_SELF']);
    $fields = $cfg['fields'];
    $search = trim((string)($_GET['search'] ?? ''));
    $from = trim((string)($_GET['from'] ?? ''));
    $to = trim((string)($_GET['to'] ?? ''));

    $where = ['1=1'];
    $params = [];
    if ($search !== '') {
        $where[] = "CONCAT_WS(' ', `" . implode('`, `', array_keys($fields)) . '`) LIKE ?';
        $params[] = '%' . $search . '%';
    }
    if ($cfg['date'] && $from !== '') {
        $where[] = "`{$cfg['date']}` >= ?";
        $params[] = $from;
    }
    if ($cfg['date'] && $to !== '') {
        $where[] = "`{$cfg['date']}` <= ?";
        $params[] = $to;
    }
    $stmt = wk_ap_run($mysqli, "SELECT * FROM `{$cfg['table']}` WHERE " . implode(' AND ', $where) . ' ORDER BY `id`', $params);
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $shown = array_keys($fields);

    if (isset($_GET['export'])) {
        require_once __DIR__ . '/../master_excel_helper.php';
        $text = fn($k, $v) => $fields[$k][1] === 'date' ? wk_ap_dmy($v) : (string)$v;
        $head = array_map(fn($k) => $fields[$k][0], $shown);
        $out = [];
        if ($cfg['sno']) array_unshift($head, 'S. No');
        foreach ($rows as $n => $row) {
            $line = array_map(fn($k) => $text($k, $row[$k]), $shown);
            if ($cfg['sno']) array_unshift($line, $n + 1);
            $out[] = $line;
        }
        tapasi_output_excel_xls("wk_ap_{$code}_" . date('Ymd') . '.xls', $head, $out);
    }

    $exportUrl = $self . '?' . http_build_query(['export' => 1, 'search' => $search, 'from' => $from, 'to' => $to]);
    wk_ap_styles();
    ?>
<style>
html body table.wk-ap-table td textarea.wk-ap-area { height:auto; min-height:40px; min-width:220px; font-size:11px; }
html body table.wk-ap-table td input.form-control-sm[type="number"] { min-width:56px; width:64px; }
</style>
<div class="container-fluid pt-2 pb-4">
    <div class="wk-ap-header-bar">
        <h4><i class="fas <?= $cfg['icon'] ?> me-2"></i><?= wk_ap_h($cfg['title']) ?></h4>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-primary btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#wkApImport"><i class="fas fa-file-import me-1"></i> Import Excel</button>
            <button type="button" class="btn btn-success btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#wkApAdd"><i class="fas fa-plus me-1"></i> Add</button>
            <?php if ($code === 'invoice'): ?>
                <form method="POST" action="" class="d-inline"><input type="hidden" name="wk_action" value="from_jobs"><button type="submit" class="btn btn-warning btn-sm fw-semibold"><i class="fas fa-sync me-1"></i> Add uploaded jobs</button></form>
            <?php endif; ?>
            <a class="btn btn-light btn-sm fw-semibold" href="<?= wk_ap_h($exportUrl) ?>"><i class="fas fa-file-excel me-1 text-success"></i> Export Excel</a>
        </div>
    </div>

    <?php if (($_GET['msg'] ?? '') !== ''): ?>
        <div class="alert alert-<?= empty($_GET['err']) ? 'success' : 'danger' ?> alert-dismissible fade show py-2 small" role="alert">
            <?= wk_ap_h($_GET['msg']) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="card border-0 shadow-sm mb-3"><div class="card-body py-2">
        <form method="GET" action="" class="row g-2 align-items-end">
            <div class="col-md-4"><label class="form-label small fw-semibold mb-1">Search</label><input type="text" name="search" class="form-control form-control-sm" value="<?= wk_ap_h($search) ?>" placeholder="Search..."></div>
            <?php if ($cfg['date']): ?>
                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">From Date</label><input type="date" name="from" class="form-control form-control-sm" value="<?= wk_ap_h($from) ?>"></div>
                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">To Date</label><input type="date" name="to" class="form-control form-control-sm" value="<?= wk_ap_h($to) ?>"></div>
            <?php endif; ?>
            <div class="col-md-1 d-flex gap-1">
                <button type="submit" class="btn btn-primary btn-sm w-100"><i class="fas fa-filter"></i></button>
                <a href="<?= wk_ap_h($self) ?>" class="btn btn-outline-secondary btn-sm"><i class="fas fa-undo"></i></a>
            </div>
        </form>
    </div></div>

    <div class="wk-ap-card"><div class="table-responsive" style="max-height:70vh;">
        <table class="table table-bordered table-hover align-middle mb-0 wk-ap-table">
            <thead style="position:sticky;top:0;z-index:5;"><tr>
                <?php if ($cfg['sno']): ?><th>S. No</th><?php endif; ?>
                <?php foreach ($shown as $k): ?><th><?= wk_ap_h($fields[$k][0]) ?></th><?php endforeach; ?>
                <th>Delete</th>
            </tr></thead>
            <tbody>
            <?php if (!$rows): ?>
                <tr><td colspan="40" class="text-muted py-3" style="text-align:left;">No entries found.</td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $n => $row): ?>
                <tr>
                    <?php if ($cfg['sno']): ?><td><?= $n + 1 ?></td><?php endif; ?>
                    <?php foreach ($shown as $k): ?><td><?= wk_ap_sheet_input($k, $fields[$k], (string)$row[$k], $row['id']) ?></td><?php endforeach; ?>
                    <td><form method="POST" action="" onsubmit="return confirm('Delete this entry?');">
                        <input type="hidden" name="wk_action" value="delete"><input type="hidden" name="row_id" value="<?= (int)$row['id'] ?>">
                        <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2" title="Delete"><i class="fas fa-trash"></i></button>
                    </form></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div></div>
</div>

<div class="modal fade" id="wkApImport" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
    <form method="POST" action="" enctype="multipart/form-data">
        <input type="hidden" name="wk_action" value="import_excel">
        <div class="modal-header bg-dark text-white"><h5 class="modal-title"><i class="fas fa-file-import me-2"></i>Import <?= wk_ap_h($cfg['title']) ?></h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
            <input type="file" name="excel_file" accept=".xlsx,.csv" class="form-control form-control-sm mb-2" required>
            <?php if ($code === 'meeting'): ?>
                <label class="form-label small fw-semibold mb-1">Meeting date</label>
                <input type="date" name="import_date" class="form-control form-control-sm mb-2" value="<?= date('Y-m-d') ?>">
            <?php endif; ?>
            <div class="small text-muted">The <?= wk_ap_h($cfg['title']) ?> block is found by its column names, so the full workbook can be used.</div>
            <?php wk_ap_import_list($code); ?>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button><button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-upload me-1"></i>Import</button></div>
    </form>
</div></div></div>

<div class="modal fade" id="wkApAdd" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
    <form method="POST" action="" style="display:contents;">
        <input type="hidden" name="wk_action" value="add">
        <div class="modal-header bg-dark text-white"><h5 class="modal-title"><i class="fas fa-plus-circle me-2"></i>Add <?= wk_ap_h($cfg['title']) ?></h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
        <div class="modal-body"><div class="row g-2">
            <?php foreach ($fields as $k => $def):
                $default = $def[1] === 'date' && $k === $cfg['date'] ? date('Y-m-d') : '';
            ?>
                <div class="<?= $def[1] === 'area' ? 'col-12' : 'col-md-4' ?>"><label class="form-label small fw-semibold mb-1"><?= wk_ap_h($def[0]) ?></label><?= wk_ap_sheet_input($k, $def, $default) ?></div>
            <?php endforeach; ?>
        </div></div>
        <div class="modal-footer"><button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button><button type="submit" class="btn btn-success btn-sm">Save</button></div>
    </form>
</div></div></div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('table.wk-ap-table .wk-cell').forEach(function (el) {
        el.addEventListener('change', function () {
            var fd = new FormData();
            fd.append('wk_action', 'save_cell');
            fd.append('row_id', el.getAttribute('data-id'));
            fd.append('field', el.getAttribute('data-field'));
            fd.append('value', el.value);
            fetch('', { method: 'POST', body: fd })
                .then(function (r) { return r.json(); })
                .then(function (d) { if (!d.ok) throw new Error('not saved'); el.classList.remove('wk-save-error'); })
                .catch(function () {
                    el.classList.add('wk-save-error');
                    alert('Could not save this value. Check your connection or sign in again.');
                });
        });
    });
});
</script>
<?php
}
