<?php
/**
 * WK-AP register sections of RTS_WK_AP_Input_20261215.xlsx:
 * Meeting, Report, Client Report, Error Report, Notification, Instruction.
 * Values are typed or imported; nothing is calculated (the workbook has no formulas).
 * A page calls wk_ap_sheet('meeting'|'report'|'client_report'|'error_report'|'notification'|'instruction').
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
            'title' => 'AP Meeting', 'icon' => 'fa-handshake', 'table' => 'wk_ap_meeting',
            'key' => 'name', 'date' => 'meeting_date', 'sno' => true, 'anchors' => ['Name', 'Total', 'Simple'],
            'fields' => [
                'meeting_date' => ['Date', 'date'], 'name' => ['Name', 'text'], 'total_articles' => $num('Total'),
                'simple' => $num('Simple'), 'medium' => $num('Medium'), 'complex_cnt' => $num('Complex'),
                'packages' => $num('Packages'), 'ots_pts' => $num('Ots Pts'), 'cms_pts' => $num('Cms Pts'),
                'doi' => $num('DOI'), 'w_htc' => $num('W+HTC'), 'ctp' => $num('CTP'), 'web' => $num('Web'),
                'combined' => $num('Combined'), 'full_qc' => $num('Full QC'), 'w_htc_qc' => $num('W+HTC QC'),
                'part_qc' => $num('Part QC'), 'pgn_qc' => $num('Pgn & QC'), 'upload_cnt' => $num('Upload'),
                'others_mins' => $num('Others (Mins)'), 'ext_cms' => $num('Ext Cms'), 'total_points' => $num('Total'),
                'leave_days' => $num('Leave'),
            ],
        ],
        'report' => [
            'title' => 'AP Report', 'icon' => 'fa-chart-bar', 'table' => 'wk_ap_report',
            'key' => 'emp_id', 'date' => null, 'sno' => false, 'anchors' => ['EMP ID', 'Name', 'DOJ', 'Target'],
            'fields' => [
                'year' => ['Year', 'num'], 'week' => ['Week', 'text'],
                'emp_id' => ['EMP ID', 'text'], 'name' => ['Name', 'text'], 'doj' => ['DOJ', 'date'],
                'process' => ['Process', 'text'], 'target' => $num('Target'), 'avg' => $num('AVG'),
                'g_pct' => ['G (%)', 'num'], 'er' => $num('Er'), 'n_pct' => ['N (%)', 'num'], 'l_cnt' => $num('L'),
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
            'title' => 'AP Error Report', 'icon' => 'fa-exclamation-triangle', 'table' => 'wk_ap_error',
            'key' => 'article', 'date' => 'error_date', 'sno' => false, 'anchors' => ['Week', 'Error Type', 'Error Subtype'],
            'fields' => [
                'serial_no' => ['S. No.', 'text'], 'week' => ['Week', 'text'], 'error_date' => ['Date', 'date'],
                'team' => ['Team', 'text'], 'department' => ['Department', 'text'], 'taken_by' => ['Error Taken By', 'text'],
                'int_ext' => ['Internal /External', 'text', 'Internal'], 'client_name' => ['Client Name', 'text'],
                'article' => ['Article', 'text'], 'error_type' => ['Error Type', 'text'], 'error_subtype' => ['Error Subtype', 'text'],
                'yes_no' => ['Y/N', 'text'], 'made_by' => ['Error Made by', 'text'], 'reason' => ['Reason', 'area'],
            ],
        ],
        'notification' => [
            'title' => 'AP Notification', 'icon' => 'fa-bell', 'table' => 'wk_ap_notification',
            'key' => 'journal_name', 'date' => 'notice_date', 'sno' => true, 'anchors' => ['Journal name', 'PubCode', 'Frequency'],
            'fields' => [
                'notice_date' => ['Date', 'date'], 'journal_name' => ['Journal name', 'text'], 'pubcode' => ['PubCode', 'text'],
                'frequency' => ['Frequency', 'text'], 'wk_pe' => ['WK PE', 'text'], 'remarks' => ['Remarks', 'area'],
            ],
        ],
        'instruction' => [
            'title' => 'AP Instruction', 'icon' => 'fa-clipboard-list', 'table' => 'wk_ap_instruction',
            'key' => 'pubcode', 'date' => 'received_date', 'sno' => true, 'anchors' => ['Pubcode', 'Journal Instruction'],
            'fields' => [
                'received_date' => ['Received Date', 'date'], 'wk_pe' => ['WK PE', 'text'], 'tps_pe' => ['TPS PE', 'text'],
                'pubcode' => ['Pubcode', 'text'], 'instruction' => ['Journal Instruction', 'area'],
            ],
        ],
    ];
    return $all[$code];
}

function wk_ap_sheet_ensure_table(mysqli $db, array $cfg) {
    $sql = '';
    foreach ($cfg['fields'] as $k => $def) {
        $sql .= $def[1] === 'date' ? "`$k` VARCHAR(20) NOT NULL DEFAULT ''," : "`$k` TEXT NULL,";
    }
    $db->query("CREATE TABLE IF NOT EXISTS `{$cfg['table']}` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        $sql
        `created_by` VARCHAR(100) NOT NULL DEFAULT '',
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function wk_ap_sheet_insert(mysqli $db, array $cfg, array $data) {
    $cols = '`' . implode('`,`', array_keys($data)) . '`';
    $marks = implode(',', array_fill(0, count($data), '?'));
    wk_ap_run($db, "INSERT INTO `{$cfg['table']}` ($cols) VALUES ($marks)", array_values($data))->close();
}

/** "Week 36 (01-06)" => 36 */
function wk_ap_week_no($week) {
    return preg_match('/\d+/', (string)$week, $m) ? (int)$m[0] : 0;
}

/** Saves one AP Report week; an existing row for the same employee, year and week is replaced. */
function wk_ap_report_put(mysqli $db, array $cfg, array $data) {
    wk_ap_run($db, "DELETE FROM `{$cfg['table']}` WHERE `emp_id`=? AND `year`=? AND `week`=?", [$data['emp_id'], $data['year'], $data['week']])->close();
    wk_ap_sheet_insert($db, $cfg, $data);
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

    // Match columns left to right: exact header first, then prefix. Each header cell is used once.
    $header = array_map($clean, $rows[$start]);
    $map = [];
    foreach ($cfg['fields'] as $k => $def) {
        if ($code === 'report' && in_array($k, ['year', 'week', 'g_pct', 'er', 'n_pct', 'l_cnt'], true)) continue;
        if ($code === 'meeting' && $k === 'meeting_date') continue;
        $want = $clean($def[2] ?? $def[0]);
        foreach ([true, false] as $exact) {
            foreach ($header as $i => $cell) {
                if (!isset($map[$i]) && ($exact ? $cell === $want : str_starts_with($cell, $want))) {
                    $map[$i] = $k;
                    continue 3;
                }
            }
        }
    }

    $count = 0;
    for ($r = $start + 1; $r < count($rows); $r++) {
        $row = $rows[$r];
        if (trim(implode('', array_map('strval', $row))) === '') break;
        $data = ['created_by' => $user];
        foreach ($map as $i => $k) {
            $data[$k] = wk_ap_import_value($row[$i] ?? '', $cfg['fields'][$k][1]);
        }
        if (($data[$cfg['key']] ?? '') === '') continue;

        if ($code === 'report') {
            // Weeks sit side by side: the week name is above each "G (%)" header, followed by Er, N, L.
            foreach ($header as $i => $cell) {
                if ($cell !== 'g') continue;
                $week = trim((string)($rows[$start - 1][$i] ?? ''));
                $vals = array_map(fn($o) => trim((string)($row[$i + $o] ?? '')), [0, 1, 2, 3]);
                if ($week === '' || implode('', $vals) === '') continue;
                wk_ap_report_put($db, $cfg, $data + [
                    'year' => date('Y', strtotime($defaultDate)), 'week' => $week,
                    'g_pct' => $vals[0], 'er' => $vals[1], 'n_pct' => $vals[2], 'l_cnt' => $vals[3],
                ]);
            }
        } else {
            if ($code === 'meeting') $data['meeting_date'] = $defaultDate;
            wk_ap_sheet_insert($db, $cfg, $data);
        }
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
        if (isset($cfg['fields'][$k]) && !($code === 'report' && in_array($k, ['emp_id', 'year', 'week'], true))) {
            $stmt = wk_ap_run($db, "SELECT * FROM `{$cfg['table']}` WHERE `id`=?", [$id]);
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($row) {
                // Employee details on AP Report repeat on every week row, so update them together.
                if ($code === 'report' && in_array($k, ['name', 'doj', 'process', 'target', 'avg'], true)) {
                    wk_ap_run($db, "UPDATE `{$cfg['table']}` SET `$k`=? WHERE `emp_id`=?", [$value, $row['emp_id']])->close();
                } else {
                    wk_ap_run($db, "UPDATE `{$cfg['table']}` SET `$k`=? WHERE `id`=?", [$value, $id])->close();
                }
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
        if ($data[$cfg['key']] === '' || ($code === 'report' && ($data['week'] === '' || $data['year'] === ''))) {
            $msg = $code === 'report' ? 'EMP ID, Week and Year are required.' : $cfg['fields'][$cfg['key']][0] . ' is required.';
            $err = true;
        } else {
            $code === 'report' ? wk_ap_report_put($db, $cfg, $data) : wk_ap_sheet_insert($db, $cfg, $data);
            $msg = 'Entry saved.';
        }
    } elseif ($act === 'delete') {
        if ($code === 'report') {
            wk_ap_run($db, "DELETE FROM `{$cfg['table']}` WHERE `emp_id`=?", [(string)($_POST['emp_id'] ?? '')])->close();
        } else {
            wk_ap_run($db, "DELETE FROM `{$cfg['table']}` WHERE `id`=?", [$id])->close();
        }
        $msg = 'Entry deleted.';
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
    global $mysqli, $is_wk_ap_tl;

    $cfg = wk_ap_sheet_config($code);
    if (empty($is_wk_ap_tl)) {
        echo '<div class="container py-4"><div class="alert alert-warning">This page is for the WK_AP team.</div></div></body></html>';
        return;
    }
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

    // AP Report: one line per employee with the selected week and the two before it side by side.
    $weeks = $allWeeks = $people = [];
    $endWeek = (string)($_GET['week'] ?? '');
    if ($code === 'report') {
        $res = $mysqli->query("SELECT DISTINCT `year`, `week` FROM `{$cfg['table']}`");
        while ($w = $res->fetch_assoc()) {
            $allWeeks[sprintf('%04d-%03d-%s', $w['year'], wk_ap_week_no($w['week']), $w['week'])] = $w;
        }
        krsort($allWeeks);
        $offset = array_search($endWeek, array_keys($allWeeks), true);
        $weeks = array_slice($allWeeks, (int)$offset, 3, true);
        foreach ($rows as $row) {
            $key = sprintf('%04d-%03d-%s', $row['year'], wk_ap_week_no($row['week']), $row['week']);
            if (!isset($weeks[$key])) continue;
            $people[$row['emp_id']]['info'] = $row;
            $people[$row['emp_id']]['weeks'][$key] = $row;
        }
    }
    $base = ['emp_id', 'name', 'doj', 'process', 'target', 'avg'];
    $weekCols = ['g_pct', 'er', 'n_pct', 'l_cnt'];
    $shown = $code === 'report' ? $base : array_keys($fields);

    if (isset($_GET['export'])) {
        require_once __DIR__ . '/../master_excel_helper.php';
        $text = fn($k, $v) => ($fields[$k][1] === 'date' && $v) ? date('d-M-y', strtotime($v)) : (string)$v;
        $head = array_map(fn($k) => $fields[$k][0], $shown);
        $out = [];
        if ($code === 'report') {
            foreach ($weeks as $w) {
                foreach ($weekCols as $k) $head[] = $w['week'] . ' ' . $fields[$k][0];
            }
            foreach ($people as $p) {
                $line = array_map(fn($k) => $text($k, $p['info'][$k]), $base);
                foreach (array_keys($weeks) as $wk) {
                    foreach ($weekCols as $k) $line[] = (string)($p['weeks'][$wk][$k] ?? '');
                }
                $out[] = $line;
            }
        } else {
            if ($cfg['sno']) array_unshift($head, 'S. No');
            foreach ($rows as $n => $row) {
                $line = array_map(fn($k) => $text($k, $row[$k]), $shown);
                if ($cfg['sno']) array_unshift($line, $n + 1);
                $out[] = $line;
            }
        }
        tapasi_output_excel_xls("wk_ap_{$code}_" . date('Ymd') . '.xls', $head, $out);
    }

    $hasRows = $code === 'report' ? !empty($people) : !empty($rows);
    $exportUrl = $self . '?' . http_build_query(['export' => 1, 'search' => $search, 'from' => $from, 'to' => $to, 'week' => $endWeek]);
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
            <?php elseif ($code === 'report'): ?>
                <div class="col-md-3"><label class="form-label small fw-semibold mb-1">Latest week shown</label>
                    <select name="week" class="form-select form-select-sm">
                        <?php foreach ($allWeeks as $key => $w): ?>
                            <option value="<?= wk_ap_h($key) ?>" <?= $key === $endWeek ? 'selected' : '' ?>><?= wk_ap_h($w['week'] . ' - ' . $w['year']) ?></option>
                        <?php endforeach; ?>
                    </select></div>
            <?php endif; ?>
            <div class="col-md-1 d-flex gap-1">
                <button type="submit" class="btn btn-primary btn-sm w-100"><i class="fas fa-filter"></i></button>
                <a href="<?= wk_ap_h($self) ?>" class="btn btn-outline-secondary btn-sm"><i class="fas fa-undo"></i></a>
            </div>
        </form>
    </div></div>

    <div class="wk-ap-card"><div class="table-responsive" style="max-height:70vh;">
        <table class="table table-bordered table-hover align-middle mb-0 wk-ap-table">
            <thead style="position:sticky;top:0;z-index:5;">
                <tr>
                    <?php $span = $code === 'report' && $weeks ? ' rowspan="2"' : ''; ?>
                    <?php if ($cfg['sno']): ?><th>S. No</th><?php endif; ?>
                    <?php foreach ($shown as $k): ?><th<?= $span ?>><?= wk_ap_h($fields[$k][0]) ?></th><?php endforeach; ?>
                    <?php foreach ($weeks as $w): ?><th colspan="4"><?= wk_ap_h($w['week']) ?></th><?php endforeach; ?>
                    <th<?= $span ?>>Delete</th>
                </tr>
                <?php if ($weeks): ?>
                    <tr><?php foreach ($weeks as $w): foreach ($weekCols as $k): ?><th><?= wk_ap_h($fields[$k][0]) ?></th><?php endforeach; endforeach; ?></tr>
                <?php endif; ?>
            </thead>
            <tbody>
            <?php if (!$hasRows): ?>
                <tr><td colspan="40" class="text-muted py-3" style="text-align:left;">No entries found.</td></tr>
            <?php endif; ?>
            <?php if ($code === 'report'): foreach ($people as $empId => $p): ?>
                <tr>
                    <?php foreach ($base as $k): ?>
                        <td><?= $k === 'emp_id' ? wk_ap_h($empId) : wk_ap_sheet_input($k, $fields[$k], (string)$p['info'][$k], $p['info']['id']) ?></td>
                    <?php endforeach; ?>
                    <?php foreach (array_keys($weeks) as $wk): $w = $p['weeks'][$wk] ?? null; ?>
                        <?php foreach ($weekCols as $k): ?>
                            <td><?= $w ? wk_ap_sheet_input($k, $fields[$k], (string)$w[$k], $w['id']) : '—' ?></td>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                    <td><form method="POST" action="" onsubmit="return confirm('Delete every week for this employee?');">
                        <input type="hidden" name="wk_action" value="delete"><input type="hidden" name="emp_id" value="<?= wk_ap_h($empId) ?>">
                        <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2" title="Delete"><i class="fas fa-trash"></i></button>
                    </form></td>
                </tr>
            <?php endforeach; else: foreach ($rows as $n => $row): ?>
                <tr>
                    <?php if ($cfg['sno']): ?><td><?= $n + 1 ?></td><?php endif; ?>
                    <?php foreach ($shown as $k): ?><td><?= wk_ap_sheet_input($k, $fields[$k], (string)$row[$k], $row['id']) ?></td><?php endforeach; ?>
                    <td><form method="POST" action="" onsubmit="return confirm('Delete this entry?');">
                        <input type="hidden" name="wk_action" value="delete"><input type="hidden" name="row_id" value="<?= (int)$row['id'] ?>">
                        <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2" title="Delete"><i class="fas fa-trash"></i></button>
                    </form></td>
                </tr>
            <?php endforeach; endif; ?>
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
            <?php if ($code === 'meeting' || $code === 'report'): ?>
                <label class="form-label small fw-semibold mb-1"><?= $code === 'meeting' ? 'Meeting date' : 'Any date in the year of these weeks' ?></label>
                <input type="date" name="import_date" class="form-control form-control-sm mb-2" value="<?= date('Y-m-d') ?>">
            <?php endif; ?>
            <div class="small text-muted">The <?= wk_ap_h($cfg['title']) ?> block is found by its column names, so the full workbook can be used.</div>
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
                $default = $def[1] === 'date' && $k === $cfg['date'] ? date('Y-m-d') : ($k === 'year' ? date('Y') : '');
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
