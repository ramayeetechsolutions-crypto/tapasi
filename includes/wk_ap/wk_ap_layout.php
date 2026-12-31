<?php
/**
 * Shared WK-AP engine for AP Process, Job Status, Query and Upload.
 * Columns follow RTS_WK_AP_Input_20261215.xlsx (WK_Crx and WK_CWDC blocks).
 * A view file calls wk_ap_page('process'|'status'|'query'|'upload').
 */
require_once __DIR__ . '/../../uq_assign_cell_helper.php';

function wk_ap_h($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function wk_ap_streams() {
    return ['CRX' => 'WK_Crx', 'CWDC' => 'WK_CWDC'];
}

/** Every field: key => [label, type, options]. Types: date, text, num, time, select, assign, auto, tat, sno. */
function wk_ap_fields($stream) {
    $status = ['', 'In Process', 'Hold', 'In Query', 'Completed', 'Uploaded'];
    $f = [
        'sno'           => ['S. No', 'sno'],
        'received_date' => ['Received Date', 'date'],
        'tat'           => ['TAT (Within/Missed)', 'tat'],
        'wk_pe'         => ['WK PE', 'text'],
        'tps_pe'        => ['TPS PE', 'text'],
        'journal_issue' => ['Journal & Issue', 'text'],
        'article_id'    => ['Article ID', 'text'],
        'pubcode'       => ['Pubcode', 'text'],
        'mail_subject'  => ['Mail Subject', 'text'],
        'article_count' => ['Article Count', 'num'],
        'status'        => ['Status', 'select', $status],
        'upload_date'   => ['Upload Date', 'date'],
        'remarks'       => ['Remarks', 'text'],
        'query_mail'    => ['Query Mail', 'text'],
        'comments'      => ['Comments', 'text'],
        'resolved_mail' => ['Resolved Mail', 'text'],
        'resolved_date' => ['Resolved Date', 'date'],
    ];
    if ($stream === 'CRX') {
        $f += [
            'received_from'   => ['Received from', 'select', ['', 'JOW', 'Mail', 'JOW & Mail']],
            'image_process'   => ['Image Process', 'select', ['', 'Image Process', 'Image Crx']],
            'img_comments'    => ['Img Comments', 'text'],
            'table_info'      => ['Table', 'select', ['', 'Table Process', 'Table Crx']],
            'comment_count'   => ['No of Comments', 'num'],
            'correction_type' => ['Correction Type', 'select', ['', 'Simple', 'Medium', 'Complex']],
            'crx_by'          => ['Crx done by', 'assign'],
            'pagination'      => ['Pagination', 'num'],
            'other_minutes'   => ['Other Work Timings (Minutes)', 'num'],
            'work_comments'   => ['Work Comments', 'text'],
            'package_count'   => ['Packages Articles Count', 'num'],
            'start_time'      => ['Start Time', 'auto'],
            'end_time'        => ['End Time', 'auto'],
        ];
    } else {
        $f += [
            'impact_factor'     => ['Impact Factor', 'text'],
            'process'           => ['Process', 'select', ['', 'HTC', 'WEB', 'CTP', 'DOI', 'Combined']],
            'issn_no'           => ['ISSN No', 'text'],
            'toc_pages'         => ['TOC Page Count', 'num'],
            'entry_time'        => ['Entry Time', 'time'],
            'processed_by'      => ['Processed by', 'assign'],
            'completed_time'    => ['Completed Time', 'auto'],
            'qc_points'         => ['QC check points', 'select', ['', 'Access box & How to cite & ZE', 'Color pages, Covr & Advt & ZE', 'EB page, TOC page & ZE']],
            'qc_by'             => ['QC by', 'assign'],
            'qc_completed_time' => ['QC Completed Time', 'auto'],
            'crx_flag'          => ['Crx/No Crx', 'select', ['', 'Crx', 'No Crx']],
            'crx_time'          => ['Crx Completed Time', 'time'],
        ];
    }
    return $f;
}

/** Column order per page and stream, as in the Excel sheet. */
function wk_ap_columns($view, $stream) {
    $cols = [
        'process' => [
            'CRX'  => 'received_date tat wk_pe tps_pe journal_issue article_id pubcode received_from mail_subject image_process img_comments table_info article_count comment_count correction_type crx_by pagination other_minutes work_comments package_count start_time end_time status upload_date remarks',
            'CWDC' => 'received_date tat wk_pe tps_pe journal_issue pubcode impact_factor mail_subject process article_count issn_no toc_pages entry_time processed_by completed_time qc_points qc_by qc_completed_time crx_flag crx_time status upload_date remarks',
        ],
        'status' => [
            'CRX'  => 'sno tat received_date wk_pe tps_pe journal_issue pubcode article_id article_count status upload_date remarks',
            'CWDC' => 'sno tat received_date wk_pe tps_pe pubcode journal_issue process article_count status upload_date remarks',
        ],
        'query' => [
            'CRX'  => 'sno received_date wk_pe tps_pe journal_issue pubcode article_id article_count status query_mail comments resolved_mail resolved_date remarks',
            'CWDC' => 'sno received_date wk_pe tps_pe pubcode journal_issue process article_count status query_mail comments resolved_mail resolved_date remarks',
        ],
        'upload' => [
            'CRX'  => 'received_date tat wk_pe tps_pe journal_issue article_id pubcode received_from mail_subject crx_by status upload_date remarks',
            'CWDC' => 'received_date tat wk_pe tps_pe journal_issue pubcode impact_factor mail_subject process article_count issn_no upload_date remarks',
        ],
    ];
    return explode(' ', $cols[$view][$stream]);
}

/** Fields that can be changed inline on each page. */
function wk_ap_editable($view, $stream) {
    $fields = wk_ap_fields($stream);
    if ($view === 'process') {
        return array_values(array_filter(wk_ap_columns($view, $stream), function ($k) use ($fields) {
            return !in_array($fields[$k][1], ['sno', 'tat', 'auto', 'assign'], true);
        }));
    }
    return $view === 'query' ? ['query_mail', 'comments', 'resolved_mail', 'resolved_date', 'remarks'] : [];
}

function wk_ap_ensure_table(mysqli $db) {
    $long = ['mail_subject', 'img_comments', 'work_comments', 'comments', 'remarks', 'stage_data'];
    $keys = array_keys(wk_ap_fields('CRX') + wk_ap_fields('CWDC'));
    $sql = '';
    foreach (array_diff($keys, ['sno', 'tat', 'crx_by', 'processed_by', 'qc_by']) as $k) {
        $sql .= in_array($k, $long, true) ? "`$k` TEXT NULL," : "`$k` VARCHAR(150) NOT NULL DEFAULT '',";
    }
    $db->query("CREATE TABLE IF NOT EXISTS `wk_ap_jobs` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `stream` VARCHAR(10) NOT NULL,
        `bucket` VARCHAR(10) NOT NULL DEFAULT 'process',
        $sql
        `stage_data` TEXT NULL,
        `created_by` VARCHAR(100) NOT NULL DEFAULT '',
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        KEY `idx_stream_bucket` (`stream`, `bucket`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

/** Run a prepared statement with all values bound as strings. */
function wk_ap_run(mysqli $db, $sql, array $params = []) {
    $stmt = $db->prepare($sql);
    if ($params) {
        $stmt->bind_param(str_repeat('s', count($params)), ...$params);
    }
    $stmt->execute();
    return $stmt;
}

function wk_ap_insert(mysqli $db, array $data) {
    $cols = '`' . implode('`,`', array_keys($data)) . '`';
    $marks = implode(',', array_fill(0, count($data), '?'));
    wk_ap_run($db, "INSERT INTO `wk_ap_jobs` ($cols) VALUES ($marks)", array_values($data))->close();
}

function wk_ap_update(mysqli $db, $id, $stream, array $data) {
    if (!$data) return;
    $set = implode(',', array_map(fn($k) => "`$k`=?", array_keys($data)));
    wk_ap_run($db, "UPDATE `wk_ap_jobs` SET $set WHERE `id`=? AND `stream`=?", array_merge(array_values($data), [$id, $stream]))->close();
}

function wk_ap_find(mysqli $db, $id, $stream) {
    $stmt = wk_ap_run($db, "SELECT * FROM `wk_ap_jobs` WHERE `id`=? AND `stream`=?", [$id, $stream]);
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row;
}

/** TAT in days (upload - received); blank until uploaded. */
function wk_ap_tat($row) {
    $a = strtotime((string)$row['received_date']);
    $b = strtotime((string)$row['upload_date']);
    return ($a && $b) ? (string)(int)round(($b - $a) / 86400) : '';
}

function wk_ap_clock($ts) {
    return (new DateTime('@' . (int)$ts))->setTimezone(new DateTimeZone('Asia/Kolkata'))->format('h:i:s A');
}

/** Fill Start/End/Completed time columns from the Assign cell timers. */
function wk_ap_stage_times($stream, array $new, array $old) {
    $map = $stream === 'CRX'
        ? ['crx_by' => ['start_time', 'end_time']]
        : ['processed_by' => [null, 'completed_time'], 'qc_by' => [null, 'qc_completed_time']];
    $out = [];
    foreach ($map as $stage => $cols) {
        foreach (['start_ts', 'end_ts'] as $i => $tsKey) {
            if (!$cols[$i]) continue;
            if (!empty($new[$stage][$tsKey])) {
                $out[$cols[$i]] = wk_ap_clock($new[$stage][$tsKey]);
            } elseif (!empty($old[$stage][$tsKey])) {
                $out[$cols[$i]] = '';
            }
        }
    }
    return $out;
}

/** Normalise an imported cell for its field type. */
function wk_ap_import_value($value, $type) {
    $v = trim((string)$value);
    if ($v === '') return '';
    if ($type === 'date') {
        $t = strtotime($v);
        return $t ? date('Y-m-d', $t) : '';
    }
    if (($type === 'time' || $type === 'auto') && ($t = strtotime($v))) {
        return date($type === 'time' ? 'H:i' : 'h:i:s A', $t);
    }
    return $v;
}

/**
 * Import one stream's rows. Accepts a plain header+rows file, or the source workbook,
 * where the first "WK_Crx"/"WK_CWDC" block (AP Process) is read up to the next blank row.
 */
function wk_ap_import(mysqli $db, $stream, array $rows, $user) {
    $fields = wk_ap_fields($stream);
    $clean = fn($s) => preg_replace('/[^a-z0-9]/', '', strtolower((string)$s));
    $labels = [];
    foreach (wk_ap_columns('process', $stream) as $k) {
        if ($fields[$k][1] !== 'tat') $labels[$clean($fields[$k][0])] = $k;
    }
    $key = $stream === 'CRX' ? 'article_id' : 'pubcode';
    $tag = $clean(wk_ap_streams()[$stream]);
    $otherTag = $clean(wk_ap_streams()[$stream === 'CRX' ? 'CWDC' : 'CRX']);

    $header = null;
    $map = [];
    $count = 0;
    foreach ($rows as $row) {
        $first = $clean($row[0] ?? '');
        if ($header === null) {
            if ($first === $otherTag) continue;
            $found = [];
            foreach ($row as $i => $cell) {
                if (isset($labels[$clean($cell)])) $found[$i] = $labels[$clean($cell)];
            }
            if (in_array($key, $found, true) && ($first === $tag || in_array('received_date', $found, true) || count($found) > 1)) {
                $header = true;
                $map = $found;
            }
            continue;
        }
        if (trim(implode('', array_map('strval', $row))) === '') break;
        $data = ['stream' => $stream, 'created_by' => $user];
        $stages = [];
        foreach ($map as $i => $k) {
            $raw = trim((string)($row[$i] ?? ''));
            if ($fields[$k][1] === 'assign') {
                if ($raw !== '') $stages[$k] = ['user' => $raw, 'name' => $raw, 'status' => 'Assigned'];
                continue;
            }
            $data[$k] = wk_ap_import_value($raw, $fields[$k][1]);
        }
        if (($data[$key] ?? '') === '') continue;
        if (($data['received_date'] ?? '') === '') $data['received_date'] = date('Y-m-d');
        if ($stages) $data['stage_data'] = json_encode($stages);
        wk_ap_insert($db, $data);
        $count++;
    }
    return $header === null ? null : $count;
}

/** Handles POSTs. Row saves answer with JSON; everything else redirects back with a message. */
function wk_ap_handle_post(mysqli $db, $view, $stream, $user) {
    $act = $_POST['wk_action'] ?? '';
    $id = (int)($_POST['job_id'] ?? 0);
    $fields = wk_ap_fields($stream);
    $msg = '';
    $err = false;

    $posted = [];
    foreach (wk_ap_editable($view, $stream) as $k) {
        if (isset($_POST[$k])) $posted[$k] = trim((string)$_POST[$k]);
    }

    $row = $id ? wk_ap_find($db, $id, $stream) : null;
    if ($row && ($view === 'process' || $view === 'query')) {
        if ($view === 'process' && isset($_POST['stage_data'])) {
            $new = json_decode((string)$_POST['stage_data'], true) ?: [];
            $old = json_decode((string)$row['stage_data'], true) ?: [];
            $posted['stage_data'] = json_encode($new);
            $posted = array_merge($posted, wk_ap_stage_times($stream, $new, $old));
        }
        wk_ap_update($db, $id, $stream, $posted);
        $row = wk_ap_find($db, $id, $stream);
    }

    if ($act === 'save_row') {
        while (ob_get_level() > 0) ob_end_clean();
        header('Content-Type: application/json');
        echo json_encode($row ? [
            'ok' => true,
            'tat' => wk_ap_tat($row),
            'start_time' => $row['start_time'],
            'end_time' => $row['end_time'],
            'completed_time' => $row['completed_time'],
            'qc_completed_time' => $row['qc_completed_time'],
        ] : ['ok' => false]);
        exit;
    }

    if ($act === 'add_job' && $view === 'process') {
        $key = $stream === 'CRX' ? 'article_id' : 'pubcode';
        if (($posted[$key] ?? '') === '') {
            $msg = $fields[$key][0] . ' is required.';
            $err = true;
        } else {
            wk_ap_insert($db, ['stream' => $stream, 'created_by' => $user] + $posted);
            $msg = 'Job added.';
        }
    } elseif ($act === 'import_excel' && $view === 'process') {
        $tmp = $_FILES['excel_file']['tmp_name'] ?? '';
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            $msg = 'Please choose an .xlsx or .csv file.';
            $err = true;
        } else {
            require_once __DIR__ . '/../master_excel_helper.php';
            $parsed = tapasi_parse_spreadsheet($tmp, (string)$_FILES['excel_file']['name']);
            if (empty($parsed['ok'])) {
                $msg = $parsed['error'] ?? 'Could not read the file.';
                $err = true;
            } else {
                $n = wk_ap_import($db, $stream, $parsed['rows'], $user);
                $err = $n === null;
                $msg = $err ? 'No ' . wk_ap_streams()[$stream] . ' header row found in the file.' : "Imported $n job(s).";
            }
        }
    } elseif ($act === 'move' && $row) {
        if ($view === 'process' && $row['status'] === 'In Query') {
            wk_ap_update($db, $id, $stream, ['bucket' => 'query']);
            $msg = 'Job moved to AP Query.';
        } elseif ($view === 'process' && $row['status'] === 'Uploaded') {
            wk_ap_update($db, $id, $stream, ['bucket' => 'upload', 'upload_date' => $row['upload_date'] ?: date('Y-m-d')]);
            $msg = 'Job moved to AP Upload.';
        } elseif ($view === 'query') {
            if (trim((string)$row['resolved_mail']) === '' || $row['resolved_date'] === '') {
                $msg = 'Fill Resolved Mail and Resolved Date before moving back to AP Process.';
                $err = true;
            } else {
                wk_ap_update($db, $id, $stream, ['bucket' => 'process', 'status' => 'In Process']);
                $msg = 'Job moved back to AP Process.';
            }
        }
    }

    while (ob_get_level() > 0) ob_end_clean();
    header('Location: ' . basename($_SERVER['PHP_SELF']) . '?' . http_build_query(['tab' => $stream, 'msg' => $msg, 'err' => (int)$err]));
    exit;
}

/** Rows for a page. S. No is the job's position within its stream, so it matches across pages. */
function wk_ap_rows(mysqli $db, $view, $stream, array $filters) {
    $where = ['j.`stream` = ?'];
    $params = [$stream];
    if ($view !== 'status') {
        $where[] = 'j.`bucket` = ?';
        $params[] = $view;
    }
    if ($filters['search'] !== '') {
        $where[] = "CONCAT_WS(' ', j.`journal_issue`, j.`article_id`, j.`pubcode`, j.`wk_pe`, j.`tps_pe`) LIKE ?";
        $params[] = '%' . $filters['search'] . '%';
    }
    if ($filters['status'] !== '') {
        $where[] = 'j.`status` = ?';
        $params[] = $filters['status'];
    }
    if ($filters['employee'] !== '') {
        $where[] = 'j.`stage_data` LIKE ?';
        $params[] = '%"user":"' . $filters['employee'] . '"%';
    }
    if ($filters['from'] !== '') {
        $where[] = 'j.`received_date` >= ?';
        $params[] = $filters['from'];
    }
    if ($filters['to'] !== '') {
        $where[] = 'j.`received_date` <= ?';
        $params[] = $filters['to'];
    }
    $sql = "SELECT j.*, (SELECT COUNT(*) FROM `wk_ap_jobs` x WHERE x.`stream` = j.`stream` AND x.`id` <= j.`id`) AS sno
            FROM `wk_ap_jobs` j WHERE " . implode(' AND ', $where) . ' ORDER BY j.`id` ASC';
    $stmt = wk_ap_run($db, $sql, $params);
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

/** Plain-text value of a cell, used by read-only cells and export. */
function wk_ap_text($row, $k, $type) {
    if ($type === 'tat') return wk_ap_tat($row);
    if ($type === 'assign') {
        $s = json_decode((string)$row['stage_data'], true) ?: [];
        return (string)($s[$k]['name'] ?? '');
    }
    if ($k === 'status' && $row['bucket'] === 'upload') return 'Completed';
    $v = (string)($row[$k] ?? '');
    if ($type === 'date' && $v !== '') return date('d-M-y', strtotime($v));
    return $v;
}

function wk_ap_input($k, array $def, $value, $class = 'wk-row-input', $attr = 'data-field') {
    $a = $attr . '="' . wk_ap_h($k) . '"';
    if ($def[1] === 'select') {
        $opts = $def[2];
        if ($value !== '' && !in_array($value, $opts, true)) $opts[] = $value;
        $html = "<select $a class=\"form-select form-select-sm $class\">";
        foreach ($opts as $o) {
            $html .= '<option value="' . wk_ap_h($o) . '"' . ($o === $value ? ' selected' : '') . '>' . wk_ap_h($o === '' ? 'Select' : $o) . '</option>';
        }
        return $html . '</select>';
    }
    $type = ['date' => 'date', 'num' => 'number', 'time' => 'time'][$def[1]] ?? 'text';
    return "<input type=\"$type\" $a class=\"form-control form-control-sm $class\" value=\"" . wk_ap_h($value) . '">';
}

function wk_ap_styles() {
    ?>
<style>
.wk-ap-header-bar { background:#6c757d; color:#fff; padding:12px 18px; border-radius:10px; margin-bottom:12px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px; }
html body .wk-ap-header-bar h4, html body .wk-ap-header-bar h4 i { margin:0; font-size:1.15rem; font-weight:700; color:#fff !important; }
.wk-ap-card { background:#fff; border:1px solid #e2e8f0; border-radius:10px; box-shadow:0 2px 8px rgba(15,23,42,.04); overflow:hidden; }
html body table.wk-ap-table thead th { background:#475569 !important; color:#fff !important; font-size:10.5px !important; text-transform:uppercase; white-space:nowrap; text-align:center; vertical-align:middle; padding:6px 5px !important; }
html body table.wk-ap-table tbody td { font-size:11px !important; vertical-align:middle !important; text-align:center; padding:3px 5px !important; white-space:nowrap; }
html body table.wk-ap-table tbody td.uq-assign-cell { padding:0 !important; min-width:135px !important; }
html body table.wk-ap-table td .form-control-sm, html body table.wk-ap-table td .form-select-sm { height:24px; min-height:24px; font-size:11px; padding:1px 4px; min-width:110px; }
html body table.wk-ap-table td input[type="number"] { min-width:60px; width:68px; margin:0 auto; }
.wk-save-error { outline:2px solid #dc3545; outline-offset:-2px; }
</style>
<?php
}

function wk_ap_page($view) {
    global $mysqli, $is_wk_ap_tl;

    $titles = [
        'process' => ['AP Process — Job Entry & Assign', 'fa-tasks'],
        'status'  => ['AP Job Status', 'fa-palette'],
        'query'   => ['AP Query', 'fa-question-circle'],
        'upload'  => ['AP Upload', 'fa-cloud-upload-alt'],
    ];
    if (empty($is_wk_ap_tl)) {
        echo '<div class="container py-4"><div class="alert alert-warning">This page is for the WK_AP team.</div></div></body></html>';
        return;
    }

    $stream = strtoupper((string)($_GET['tab'] ?? $_POST['tab'] ?? 'CRX'));
    if (!isset(wk_ap_streams()[$stream])) $stream = 'CRX';
    $user = (string)($_SESSION['username'] ?? '');

    wk_ap_ensure_table($mysqli);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        wk_ap_handle_post($mysqli, $view, $stream, $user);
    }

    $filters = [];
    foreach (['search', 'status', 'employee', 'from', 'to'] as $f) {
        $filters[$f] = trim((string)($_GET[$f] ?? ''));
    }
    $fields = wk_ap_fields($stream);
    $cols = wk_ap_columns($view, $stream);
    $editable = wk_ap_editable($view, $stream);
    $rows = wk_ap_rows($mysqli, $view, $stream, $filters);
    $self = basename($_SERVER['PHP_SELF']);

    if (isset($_GET['export'])) {
        require_once __DIR__ . '/../master_excel_helper.php';
        $out = [];
        foreach ($rows as $row) {
            $out[] = array_map(fn($k) => wk_ap_text($row, $k, $fields[$k][1]), $cols);
        }
        tapasi_output_excel_xls(
            "wk_ap_{$view}_" . strtolower($stream) . '_' . date('Ymd') . '.xls',
            array_map(fn($k) => $fields[$k][0], $cols),
            $out
        );
    }

    $employees = [];
    $res = $mysqli->query("SELECT employee_username, employee_name FROM employee_master WHERE status = 'Active' ORDER BY employee_name");
    while ($e = $res->fetch_assoc()) {
        if (trim((string)$e['employee_username']) !== '') $employees[] = $e;
    }
    renderUqAssignAssets();
    $hasMove = $view === 'process' || $view === 'query';
    $exportUrl = $self . '?' . http_build_query(['tab' => $stream, 'export' => 1] + $filters);
    ?>
<?php wk_ap_styles(); ?>
<div class="container-fluid pt-2 pb-4">
    <div class="wk-ap-header-bar">
        <h4><i class="fas <?= $titles[$view][1] ?> me-2"></i><?= wk_ap_h($titles[$view][0]) ?> (<?= wk_ap_h(wk_ap_streams()[$stream]) ?>)</h4>
        <div class="d-flex gap-2">
            <?php if ($view === 'process'): ?>
                <button type="button" class="btn btn-primary btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#wkApImport"><i class="fas fa-file-import me-1"></i> Import Excel</button>
                <button type="button" class="btn btn-success btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#wkApAdd"><i class="fas fa-plus me-1"></i> Add Job</button>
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
            <input type="hidden" name="tab" value="<?= $stream ?>">
            <div class="col-md-3"><label class="form-label small fw-semibold mb-1">Search</label><input type="text" name="search" class="form-control form-control-sm" value="<?= wk_ap_h($filters['search']) ?>" placeholder="Journal, Article ID, Pubcode, PE..."></div>
            <div class="col-md-2"><label class="form-label small fw-semibold mb-1">Status</label><?= wk_ap_input('status', $fields['status'], $filters['status'], '', 'name') ?></div>
            <div class="col-md-2"><label class="form-label small fw-semibold mb-1">Employee</label>
                <select name="employee" class="form-select form-select-sm"><option value="">All Employees</option>
                    <?php foreach ($employees as $e): ?>
                        <option value="<?= wk_ap_h($e['employee_username']) ?>" <?= $filters['employee'] === $e['employee_username'] ? 'selected' : '' ?>><?= wk_ap_h($e['employee_name']) ?> (<?= wk_ap_h($e['employee_username']) ?>)</option>
                    <?php endforeach; ?>
                </select></div>
            <div class="col-md-2"><label class="form-label small fw-semibold mb-1">From Date</label><input type="date" name="from" class="form-control form-control-sm" value="<?= wk_ap_h($filters['from']) ?>"></div>
            <div class="col-md-2"><label class="form-label small fw-semibold mb-1">To Date</label><input type="date" name="to" class="form-control form-control-sm" value="<?= wk_ap_h($filters['to']) ?>"></div>
            <div class="col-md-1 d-flex gap-1">
                <button type="submit" class="btn btn-primary btn-sm w-100"><i class="fas fa-filter"></i></button>
                <a href="<?= wk_ap_h($self) ?>?tab=<?= $stream ?>" class="btn btn-outline-secondary btn-sm"><i class="fas fa-undo"></i></a>
            </div>
        </form>
    </div></div>

    <div class="wk-ap-card"><div class="table-responsive" style="max-height:70vh;">
        <table class="table table-bordered table-hover align-middle mb-0 wk-ap-table">
            <thead style="position:sticky;top:0;z-index:5;"><tr>
                <?php if ($cols[0] !== 'sno'): ?><th>S. No</th><?php endif; ?>
                <?php foreach ($cols as $k): ?><th><?= wk_ap_h($fields[$k][0]) ?></th><?php endforeach; ?>
                <?php if ($hasMove): ?><th>Moved</th><?php endif; ?>
            </tr></thead>
            <tbody>
            <?php if (!$rows): ?>
                <tr><td colspan="<?= count($cols) + 2 ?>" class="text-muted py-3" style="text-align:left;">No jobs found.</td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $row):
                $stages = json_decode((string)$row['stage_data'], true) ?: [];
            ?>
                <tr data-job-id="<?= (int)$row['id'] ?>">
                    <?php if ($cols[0] !== 'sno'): ?><td><?= (int)$row['sno'] ?></td><?php endif; ?>
                    <?php foreach ($cols as $k):
                        $type = $fields[$k][1];
                        if (in_array($k, $editable, true)): ?>
                            <td><?= wk_ap_input($k, $fields[$k], (string)($row[$k] ?? '')) ?></td>
                        <?php elseif ($type === 'assign' && $view === 'process'):
                            $s = $stages[$k] ?? [];
                            $u = (string)($s['user'] ?? '');
                            $st = (string)($s['status'] ?? 'Need to Assign');
                        ?>
                            <td class="uq-assign-cell <?= getUqAssignCellStateClass($u, $st) ?>" data-stage-key="<?= $k ?>"
                                data-start-ts="<?= wk_ap_h($s['start_ts'] ?? '') ?>" data-end-ts="<?= wk_ap_h($s['end_ts'] ?? '') ?>"
                                data-paused-sec="<?= (int)($s['paused_sec'] ?? 0) ?>" data-pause-start-ts="<?= wk_ap_h($s['pause_start_ts'] ?? '') ?>"
                                style="<?= getUqAssignCellInlineStyle($u, $st) ?>">
                                <?= renderUqAssignCellInner([
                                    'assigned_user'     => $u,
                                    'assigned_name'     => (string)($s['name'] ?? ''),
                                    'status'            => $st,
                                    'is_tl_or_subtl'    => true,
                                    'completed_clean'   => true,
                                    'show_pause_btn'    => true,
                                    'is_paused'         => !empty($s['is_paused']),
                                    'current_username'  => $user,
                                    'tms'               => $employees,
                                    'select_class'      => 'wk-assign-select',
                                    'assign_onchange'   => 'wkApAssign(this)',
                                    'ip_onchange'       => "wkApStage(this, 'In Progress')",
                                    'done_onchange'     => "wkApStage(this, 'Completed')",
                                    'pause_onclick'     => 'wkApPause(this)',
                                    'placeholder'       => 'Assign Employee',
                                ]) ?>
                            </td>
                        <?php else: ?>
                            <td class="<?= in_array($type, ['tat', 'auto'], true) ? 'fw-semibold' : '' ?>" data-auto="<?= $k ?>"><?= wk_ap_h(wk_ap_text($row, $k, $type)) ?></td>
                        <?php endif;
                    endforeach; ?>
                    <?php if ($hasMove): ?>
                        <td>
                            <form method="POST" action="" class="wk-move-form">
                                <input type="hidden" name="wk_action" value="move">
                                <input type="hidden" name="tab" value="<?= $stream ?>">
                                <input type="hidden" name="job_id" value="<?= (int)$row['id'] ?>">
                                <button type="submit" class="btn btn-success btn-sm py-0 px-2" style="font-size:11px;"
                                    title="<?= $view === 'process' ? 'Set Status to In Query or Uploaded to move' : 'Fill Resolved Mail and Date to move back' ?>"
                                    <?= $view === 'process' && !in_array($row['status'], ['In Query', 'Uploaded'], true) ? 'disabled' : '' ?>>
                                    <i class="fas fa-paper-plane me-1"></i>Move</button>
                            </form>
                        </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div></div>
</div>

<?php if ($view === 'process'): ?>
<div class="modal fade" id="wkApImport" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
    <form method="POST" action="" enctype="multipart/form-data">
        <input type="hidden" name="wk_action" value="import_excel">
        <input type="hidden" name="tab" value="<?= $stream ?>">
        <div class="modal-header bg-dark text-white"><h5 class="modal-title"><i class="fas fa-file-import me-2"></i>Import <?= wk_ap_h(wk_ap_streams()[$stream]) ?> jobs</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
            <input type="file" name="excel_file" accept=".xlsx,.csv" class="form-control form-control-sm mb-2" required>
            <div class="small text-muted">The header row must use the column names shown on this tab. <?= $stream === 'CRX' ? 'Article ID' : 'Pubcode' ?> is required.</div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button><button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-upload me-1"></i>Import</button></div>
    </form>
</div></div></div>

<div class="modal fade" id="wkApAdd" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
    <form method="POST" action="" style="display:contents;">
        <input type="hidden" name="wk_action" value="add_job">
        <input type="hidden" name="tab" value="<?= $stream ?>">
        <div class="modal-header bg-dark text-white"><h5 class="modal-title"><i class="fas fa-plus-circle me-2"></i>Add <?= wk_ap_h(wk_ap_streams()[$stream]) ?> Job</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
        <div class="modal-body"><div class="row g-2">
            <?php foreach ($editable as $k): ?>
                <div class="col-md-4"><label class="form-label small fw-semibold mb-1"><?= wk_ap_h($fields[$k][0]) ?></label><?= wk_ap_input($k, $fields[$k], $k === 'received_date' ? date('Y-m-d') : '', '', 'name') ?></div>
            <?php endforeach; ?>
        </div></div>
        <div class="modal-footer"><button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button><button type="submit" class="btn btn-success btn-sm">Save Job</button></div>
    </form>
</div></div></div>
<?php endif; ?>

<script>
var wkApTab = <?= json_encode($stream) ?>;

function wkApStageData(tr) {
    var map = {};
    tr.querySelectorAll('td.uq-assign-cell[data-stage-key]').forEach(function (td) {
        var sel = td.querySelector('select.wk-assign-select');
        var user = sel ? (sel.getAttribute('data-assigned') || sel.value || '') : '';
        if (!user) return;
        var nameEl = td.querySelector('.uq-tm-name, .uq-completed-badge');
        var pause = td.querySelector('.uq-btn-pause');
        map[td.getAttribute('data-stage-key')] = {
            user: user,
            name: nameEl ? nameEl.textContent.replace('✓', '').trim() : user,
            status: td.classList.contains('uq-state-completed') ? 'Completed' : (td.classList.contains('uq-state-inprogress') ? 'In Progress' : 'Assigned'),
            start_ts: td.getAttribute('data-start-ts') || '',
            end_ts: td.getAttribute('data-end-ts') || '',
            paused_sec: parseInt(td.getAttribute('data-paused-sec') || '0', 10) || 0,
            pause_start_ts: td.getAttribute('data-pause-start-ts') || '',
            is_paused: pause ? pause.classList.contains('is-paused') : false
        };
    });
    return JSON.stringify(map);
}

// Saves for one row run one after another so an older save cannot overwrite a newer one.
function wkApSave(tr) {
    tr.wkQueue = (tr.wkQueue || Promise.resolve()).then(function () {
        var fd = new FormData();
        fd.append('wk_action', 'save_row');
        fd.append('tab', wkApTab);
        fd.append('job_id', tr.getAttribute('data-job-id'));
        tr.querySelectorAll('.wk-row-input[data-field]').forEach(function (el) { fd.append(el.getAttribute('data-field'), el.value); });
        if (tr.querySelector('td.uq-assign-cell')) fd.append('stage_data', wkApStageData(tr));
        return fetch('', { method: 'POST', body: fd })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (!d.ok) throw new Error('not saved');
                tr.classList.remove('wk-save-error');
                tr.querySelectorAll('td[data-auto]').forEach(function (td) {
                    var k = td.getAttribute('data-auto');
                    if (d[k] !== undefined) td.textContent = d[k];
                });
            })
            .catch(function () {
                tr.classList.add('wk-save-error');
                alert('Could not save this row. Check your connection or sign in again.');
            });
    });
    return tr.wkQueue;
}

function wkApAssign(sel) {
    var cell = sel.closest('td.uq-assign-cell');
    ['data-start-ts', 'data-end-ts', 'data-pause-start-ts'].forEach(function (a) { cell.setAttribute(a, ''); });
    cell.setAttribute('data-paused-sec', '0');
    if (!sel.value) {
        uqResetCellToUnassigned(cell);
    } else {
        var opt = sel.options[sel.selectedIndex];
        uqOnMemberAssigned(cell, sel.value, opt.getAttribute('data-name') || sel.value, true, 'Assigned',
            "wkApStage(this, 'In Progress')", "wkApStage(this, 'Completed')", true, 'wkApPause(this)');
    }
    wkApSave(cell.closest('tr'));
}

function wkApStage(chk, target) {
    var cell = chk.closest('td.uq-assign-cell');
    var pause = cell.querySelector('.uq-btn-pause');
    var now = Math.floor(Date.now() / 1000);
    var sel = cell.querySelector('select.wk-assign-select');
    if (target === 'Completed' && chk.checked) {
        if (pause && pause.classList.contains('is-paused')) {
            chk.checked = false;
            alert('Please resume the paused timer before marking as Completed.');
            return;
        }
        if (!cell.getAttribute('data-start-ts')) cell.setAttribute('data-start-ts', now);
        cell.setAttribute('data-end-ts', now);
        var nameEl = cell.querySelector('.uq-tm-name');
        var user = sel ? (sel.getAttribute('data-assigned') || sel.value) : '';
        uqSetCompletedCleanView(cell, nameEl ? nameEl.textContent.trim() : user, user, true);
    } else {
        var state = target === 'Completed' ? 'In Progress' : (chk.checked ? 'In Progress' : 'Assigned');
        cell.setAttribute('data-end-ts', '');
        if (state === 'Assigned') {
            cell.setAttribute('data-start-ts', '');
            cell.setAttribute('data-paused-sec', '0');
            cell.setAttribute('data-pause-start-ts', '');
        } else if (!cell.getAttribute('data-start-ts')) {
            cell.setAttribute('data-start-ts', now);
        }
        uqSetCellState(cell, state);
        uqSyncCheckboxesFromState(cell, state);
        if (pause) {
            pause.disabled = state !== 'In Progress';
            if (pause.disabled) {
                pause.classList.remove('is-paused');
                pause.innerHTML = '<i class="fas fa-pause"></i>';
            }
        }
    }
    wkApSave(cell.closest('tr'));
}

function wkApPause(btn) {
    var cell = btn.closest('td.uq-assign-cell');
    var paused = !btn.classList.contains('is-paused');
    var now = Math.floor(Date.now() / 1000);
    if (paused) {
        cell.setAttribute('data-pause-start-ts', now);
    } else {
        var since = parseInt(cell.getAttribute('data-pause-start-ts') || '0', 10);
        if (since > 0) cell.setAttribute('data-paused-sec', (parseInt(cell.getAttribute('data-paused-sec') || '0', 10) || 0) + (now - since));
        cell.setAttribute('data-pause-start-ts', '');
    }
    btn.classList.toggle('is-paused', paused);
    btn.title = paused ? 'Paused - Click to Resume' : 'Pause Timer';
    btn.innerHTML = '<i class="fas ' + (paused ? 'fa-play' : 'fa-pause') + '"></i>';
    var done = cell.querySelector('.uq-chk-done');
    if (done) done.disabled = paused;
    wkApSave(cell.closest('tr'));
}

document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('table.wk-ap-table .wk-row-input').forEach(function (el) {
        el.addEventListener('change', function () {
            var tr = this.closest('tr');
            var btn = tr.querySelector('.wk-move-form button');
            if (btn && this.getAttribute('data-field') === 'status' && <?= json_encode($view === 'process') ?>) {
                btn.disabled = this.value !== 'In Query' && this.value !== 'Uploaded';
            }
            wkApSave(tr);
        });
    });
    // Let pending saves finish before a row is moved.
    document.querySelectorAll('.wk-move-form').forEach(function (form) {
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            wkApSave(form.closest('tr')).then(function () { HTMLFormElement.prototype.submit.call(form); });
        });
    });
});
</script>
<?php
}
