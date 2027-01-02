<?php
/**
 * Shared WK-AP code and the four job pages: AP Process, Job Status, Query, Upload.
 * Columns follow @RTS_AP.xlsx (WK_Crx and WK_CWDC blocks); the workflow follows WK-CE.
 * A view file calls wk_ap_page('process'|'status'|'query'|'upload').
 */
require_once __DIR__ . '/wk_ap_access.php';
require_once __DIR__ . '/../../uq_assign_cell_helper.php';

/** A job is "Within TAT" up to this many working days. The workbook gives no limit. */
const WK_AP_TAT_LIMIT = 1;

function wk_ap_h($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function wk_ap_streams() {
    return ['CRX' => 'WK_Crx', 'CWDC' => 'WK_CWDC'];
}

/** Every field: key => [label, type, options]. Types: date, text, num, time, select, assign, auto, tat, sno, file. */
/** The stream picked by the page's tabs. */
function wk_ap_stream() {
    $stream = strtoupper((string)($_GET['tab'] ?? $_POST['tab'] ?? 'CRX'));
    return isset(wk_ap_streams()[$stream]) ? $stream : 'CRX';
}

/** WK_Crx / WK_CWDC tabs. $keep holds filters that carry over to the other tab. */
function wk_ap_tabs($stream, array $keep = []) {
    echo '<ul class="nav nav-pills wk-ap-pills gap-2 mb-2">';
    foreach (wk_ap_streams() as $key => $name) {
        $url = '?' . http_build_query(['tab' => $key] + array_filter($keep, fn($v) => $v !== ''));
        echo '<li class="nav-item"><a class="nav-link fw-semibold' . ($key === $stream ? ' active' : '') . '" href="' . wk_ap_h($url) . '"><i class="fas ' . ($key === 'CRX' ? 'fa-sitemap' : 'fa-layer-group') . ' me-2"></i>' . wk_ap_h($name) . '</a></li>';
    }
    echo '</ul>';
}

function wk_ap_fields($stream) {
    $f = [
        'sno'           => ['S. No', 'sno'],
        'received_date' => ['Received Date', 'date'],
        'tat'           => ['TAT', 'tat'],
        'wk_pe'         => ['WK PE', 'text'],
        'tps_pe'        => ['TPS PE', 'text'],
        'journal_issue' => ['Journal & Issue', 'text'],
        'article_id'    => ['Article ID', 'text'],
        'pubcode'       => ['Pubcode', 'text'],
        'mail_subject'  => ['Mail Subject', 'text'],
        'article_count' => ['Article Count', 'num'],
        'status'        => ['Status', 'select', ['', 'In Process', 'Hold', 'In Query', 'Waiting for reply', 'Uploaded']],
        'upload_date'   => ['Upload Date', 'date'],
        'remarks'       => ['Remarks', 'text'],
        'query_mail'    => ['Query Mail', 'text'],
        'comments'      => ['Comments', 'text'],
        'resolved_mail' => ['Resolved Mail', 'text'],
        'resolved_date' => ['Resolved Date', 'date'],
        'mail_file'     => ['Notes & Mail Attachment', 'file'],
        'notes'         => ['Notes', 'text'],
    ];
    if ($stream === 'CRX') {
        $f += [
            'start_time'      => ['Start Time', 'auto'],
            'received_from'   => ['Received from', 'select', ['', 'JOW', 'Mail', 'JOW & Mail']],
            'comment_count'   => ['No of Comments', 'num'],
            'correction_type' => ['Correction Type', 'select', ['', 'Simple', 'Medium', 'Complex']],
            'image_process'   => ['Image', 'select', ['', 'Image Process', 'Image Crx', 'CTP Cover Process', 'CTP Cover Crx', 'Cover 2, 3 & 4 Process', 'Cover 2, 3 & 4 Crx', 'Web Cover Process', 'Web Cover Crx', 'Cover Packges', 'No Crx']],
            'img_comments'    => ['Img Comments', 'text'],
            'table_info'      => ['Table', 'select', ['', 'Table Process', 'Table Crx', 'No Crx']],
            'crx_by'          => ['Crx done by', 'assign'],
            'pagination'      => ['Pagination', 'select', ['', 'Process', 'PGN', 'QC']],
            'pages'           => ['Pages', 'num'],
            'other_minutes'   => ['Other Work Timings (Minutes)', 'num'],
            'work_comments'   => ['Work Comments', 'text'],
            'end_time'        => ['End Time', 'auto'],
        ];
    } else {
        $f += [
            'entry_time'        => ['Entry Time', 'time'],
            'issn_no'           => ['ISSN No', 'text'],
            'impact_factor'     => ['Impact Factor', 'text'],
            'process'           => ['Process', 'select', ['', 'Combined', 'Re_Combined', 'Web', 'Re_Web', 'HTC', 'HTC/DOI', 'Re_HTC/DOI', 'CTP', 'Re_CTP', 'Web+HTC', 'Re_Web/Re_HTC']],
            'start_time'        => ['Start Time', 'auto'],
            'processed_by'      => ['Processed by', 'assign'],
            'completed_time'    => ['Completed Time', 'auto'],
            'qc_by'             => ['QC by', 'assign'],
            'qc_start_time'     => ['Start Time', 'auto'],
            'qc_points'         => ['QC check points', 'select', ['', 'Footer, TOC checking & ZE', 'Page no, Footer, TOC reading & ZE', 'TOC, Footer, Access box, Dates, HTC box reading & ZE', 'TOC, Footer, HTC pages, Color pages & ZE', 'Access box & How to cite & ZE', 'Color pages, Covr & Advt & ZE', 'EB page, TOC page & ZE', '2nd QC']],
            'toc_pages'         => ['TOC Page Count', 'num'],
            'qc_completed_time' => ['QC Completed Time', 'auto'],
            'crx_flag'          => ['Crx/No Crx', 'select', ['', 'Crx', 'No Crx']],
            'crx_time'          => ['Crx Completed Time', 'time'],
        ];
    }
    return $f;
}

/** Stage key => [start time column, end time column]. */
function wk_ap_stages($stream) {
    return $stream === 'CRX'
        ? ['crx_by' => ['start_time', 'end_time']]
        : ['processed_by' => ['start_time', 'completed_time'], 'qc_by' => ['qc_start_time', 'qc_completed_time']];
}

/** Column order per page and stream, as in the workbook. */
function wk_ap_columns($view, $stream) {
    $cols = [
        'process' => [
            'CRX'  => 'received_date tat start_time pubcode article_id wk_pe tps_pe journal_issue received_from mail_subject article_count comment_count correction_type image_process img_comments table_info crx_by pagination pages other_minutes work_comments end_time status upload_date remarks mail_file',
            // Status is not in the WK_CWDC block, but jobs need it to move to AP Query.
            'CWDC' => 'received_date tat entry_time wk_pe tps_pe pubcode journal_issue issn_no impact_factor mail_subject process mail_file article_count start_time processed_by completed_time qc_by qc_start_time qc_points toc_pages qc_completed_time crx_flag crx_time status upload_date remarks',
        ],
        'status' => [
            'CRX'  => 'sno tat received_date wk_pe tps_pe journal_issue pubcode article_id article_count crx_by status upload_date remarks mail_file',
            'CWDC' => 'sno tat received_date wk_pe tps_pe pubcode journal_issue process article_count processed_by qc_by status upload_date remarks mail_file',
        ],
        'query' => [
            'CRX'  => 'sno received_date wk_pe tps_pe journal_issue pubcode article_id article_count status query_mail comments resolved_mail resolved_date remarks mail_file',
            'CWDC' => 'sno received_date wk_pe tps_pe journal_issue pubcode process article_count status query_mail comments resolved_mail resolved_date remarks mail_file',
        ],
        'upload' => [
            'CRX'  => 'received_date tat wk_pe tps_pe journal_issue article_id pubcode received_from mail_subject crx_by status upload_date mail_file',
            'CWDC' => 'received_date tat wk_pe tps_pe journal_issue pubcode impact_factor mail_subject process article_count issn_no upload_date remarks mail_file',
        ],
    ];
    return explode(' ', $cols[$view][$stream]);
}

/** Fields that can be changed inline on each page (TL and Sub TL only). */
function wk_ap_editable($view, $stream) {
    $fields = wk_ap_fields($stream);
    if ($view === 'process') {
        return array_values(array_filter(wk_ap_columns($view, $stream), function ($k) use ($fields) {
            return !in_array($fields[$k][1], ['sno', 'tat', 'auto', 'assign', 'file'], true);
        })) + [99 => 'notes'];
    }
    return $view === 'query' ? ['query_mail', 'comments', 'resolved_mail', 'resolved_date', 'remarks', 'notes'] : [];
}

/** Adds any column a table is missing, so tables made by an earlier version keep working. */
function wk_ap_add_columns(mysqli $db, $table, array $columns) {
    $have = [];
    $res = $db->query("SHOW COLUMNS FROM `$table`");
    while ($c = $res->fetch_assoc()) $have[$c['Field']] = true;
    foreach ($columns as $name => $ddl) {
        if (!isset($have[$name])) $db->query("ALTER TABLE `$table` ADD COLUMN `$name` $ddl");
    }
}

function wk_ap_ensure_table(mysqli $db) {
    $long = ['mail_subject', 'img_comments', 'work_comments', 'comments', 'remarks', 'notes'];
    $columns = [];
    foreach (array_keys(wk_ap_fields('CRX') + wk_ap_fields('CWDC')) as $k) {
        if (in_array($k, ['sno', 'tat', 'crx_by', 'processed_by', 'qc_by'], true)) continue;
        $columns[$k] = in_array($k, $long, true) ? 'TEXT NULL' : "VARCHAR(150) NOT NULL DEFAULT ''";
    }
    $columns['query_date'] = "VARCHAR(20) NOT NULL DEFAULT ''";
    $columns['stage_data'] = 'TEXT NULL';
    $db->query("CREATE TABLE IF NOT EXISTS `wk_ap_jobs` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `stream` VARCHAR(10) NOT NULL,
        `bucket` VARCHAR(10) NOT NULL DEFAULT 'process',
        `created_by` VARCHAR(100) NOT NULL DEFAULT '',
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        KEY `idx_stream_bucket` (`stream`, `bucket`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    wk_ap_add_columns($db, 'wk_ap_jobs', $columns);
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

function wk_ap_all(mysqli $db, $sql, array $params = []) {
    $stmt = wk_ap_run($db, $sql, $params);
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

function wk_ap_insert(mysqli $db, array $data, $table = 'wk_ap_jobs') {
    $cols = '`' . implode('`,`', array_keys($data)) . '`';
    $marks = implode(',', array_fill(0, count($data), '?'));
    wk_ap_run($db, "INSERT INTO `$table` ($cols) VALUES ($marks)", array_values($data))->close();
}

function wk_ap_update(mysqli $db, $id, $stream, array $data) {
    if (!$data) return;
    $set = implode(',', array_map(fn($k) => "`$k`=?", array_keys($data)));
    wk_ap_run($db, "UPDATE `wk_ap_jobs` SET $set WHERE `id`=? AND `stream`=?", array_merge(array_values($data), [$id, $stream]))->close();
}

function wk_ap_find(mysqli $db, $id, $stream) {
    return wk_ap_all($db, "SELECT * FROM `wk_ap_jobs` WHERE `id`=? AND `stream`=?", [$id, $stream])[0] ?? null;
}

/**
 * Working days from $from to $to, Sundays excluded, minus one: the workbook's
 * NETWORKDAYS.INTL(from, to, "0000001") - 1, and 0 for the same day.
 */
function wk_ap_workdays($from, $to) {
    $a = strtotime((string)$from);
    $b = strtotime((string)$to);
    if (!$a || !$b) return null;
    if (date('Y-m-d', $a) === date('Y-m-d', $b)) return 0;
    $sign = $a < $b ? 1 : -1;
    if ($sign < 0) [$a, $b] = [$b, $a];
    $days = 0;
    for ($d = new DateTime(date('Y-m-d', $a)), $end = new DateTime(date('Y-m-d', $b)); $d <= $end; $d->modify('+1 day')) {
        if ($d->format('w') !== '0') $days++;
    }
    return $sign * max(0, $days - 1);
}

/** Uploaded: moved to AP Upload, or has an upload date and no status saying otherwise (WK_CWDC has no Status). */
function wk_ap_done($job) {
    return $job['bucket'] === 'upload' || ($job['upload_date'] !== '' && in_array((string)$job['status'], ['', 'Uploaded'], true));
}

/** TAT of a job; blank until it has an upload date. */
function wk_ap_tat($row) {
    $n = wk_ap_workdays($row['received_date'], $row['upload_date']);
    return $n === null ? '' : (string)$n;
}

function wk_ap_today() {
    return (new DateTime('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
}

function wk_ap_clock($ts, $format = 'h:i:s A') {
    return (new DateTime('@' . (int)$ts))->setTimezone(new DateTimeZone('Asia/Kolkata'))->format($format);
}

function wk_ap_stage_data($row) {
    return json_decode((string)($row['stage_data'] ?? ''), true) ?: [];
}

/** Read-only assignee cell, coloured like WK-CE Job Status, with date and total time. */
function wk_ap_stage_td(array $s) {
    $user = (string)($s['user'] ?? '');
    $name = (string)($s['name'] ?? $user);
    $status = (string)($s['status'] ?? '');
    [$bg, $fg] = $user === '' ? ['#0d6efd', '#fff']
        : ($status === 'Completed' ? ['#198754', '#fff'] : ($status === 'In Progress' ? ['#fd7e14', '#000'] : ['#e7f1ff', '#000']));
    $start = (int)($s['start_ts'] ?? 0);
    $end = (int)($s['end_ts'] ?? 0);
    $html = '<div class="fw-bold">' . wk_ap_h($user === '' ? 'Need to Assign' : $name) . '</div>';
    if ($end || $start) $html .= '<div style="font-size:10px;">' . wk_ap_clock($end ?: $start, 'd-m-Y') . '</div>';
    if ($status === 'Completed' && $start && $end) {
        $sec = max(0, $end - $start - (int)($s['paused_sec'] ?? 0));
        $html .= '<div style="font-size:10.5px;">Total: ' . sprintf('%dh %02dm', intdiv($sec, 3600), intdiv($sec % 3600, 60)) . '</div>';
    }
    return "<td style=\"background-color:$bg !important;color:$fg !important;line-height:1.3;\">$html</td>";
}

/** A typed or imported date as Y-m-d; '' when it is not a real date. Day comes first unless only M/D/Y fits. */
function wk_ap_norm_date($value) {
    $v = trim((string)$value);
    if ($v === '') return '';
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $v, $m)) {
        return checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? $m[0] : '';
    }
    if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/', $v, $m)) {
        [, $a, $b, $y] = array_map('intval', $m);
        if ($b > 12) [$a, $b] = [$b, $a]; // M/D/Y, e.g. 12/30/2026
        return checkdate($b, $a, $y) ? sprintf('%04d-%02d-%02d', $y, $b, $a) : '';
    }
    $t = strtotime($v);
    return $t ? date('Y-m-d', $t) : '';
}

/** A stored date for display: dd-mm-yyyy. Text that is not a date is shown as it is. */
function wk_ap_dmy($date) {
    $iso = wk_ap_norm_date($date);
    return $iso === '' ? (string)$date : date('d-m-Y', strtotime($iso));
}

/** Normalise an imported cell for its field type. */
function wk_ap_import_value($value, $type) {
    $v = trim(str_replace("\u{FFFD}", '', (string)$value));
    if ($v === '') return '';
    if ($type === 'date') return wk_ap_norm_date($v);
    if (($type === 'time' || $type === 'auto') && ($t = strtotime($v))) {
        return date($type === 'time' ? 'H:i' : 'h:i:s A', $t);
    }
    return $v;
}

/** Matches field labels to header cells, left to right: exact first, then prefix; each cell once. */
function wk_ap_map_header(array $header, array $labels) {
    $clean = fn($s) => preg_replace('/[^a-z0-9]/', '', strtolower((string)$s));
    $header = array_map($clean, $header);
    $map = [];
    foreach ($labels as $k => $label) {
        $want = $clean($label);
        foreach ([true, false] as $exact) {
            foreach ($header as $i => $cell) {
                if ($cell !== '' && !isset($map[$i]) && ($exact ? $cell === $want : str_starts_with($cell, $want))) {
                    $map[$i] = $k;
                    continue 3;
                }
            }
        }
    }
    return $map;
}

/** What makes an imported job the same as one already saved. */
function wk_ap_dup_key($stream, array $job) {
    $keys = $stream === 'CRX' ? ['article_id', 'received_date'] : ['pubcode', 'journal_issue', 'process', 'received_date'];
    return strtolower(implode('|', array_map(fn($k) => trim((string)($job[$k] ?? '')), $keys)));
}

/**
 * Import one stream's rows. The AP Process block is the first header row holding this
 * stream's key column and Received Date; rows are read up to the next blank one.
 * Returns [imported, duplicates skipped], or null when there is no header row.
 */
function wk_ap_import(mysqli $db, $stream, array $rows, $user) {
    $fields = wk_ap_fields($stream);
    $clean = fn($s) => preg_replace('/[^a-z0-9]/', '', strtolower((string)$s));
    $labels = [];
    foreach (wk_ap_columns('process', $stream) as $k) {
        if ($k === 'mail_file') $labels['notes'] = $fields['notes'][0];
        elseif ($fields[$k][1] !== 'tat') $labels[$k] = $fields[$k][0];
    }
    $key = $stream === 'CRX' ? 'article_id' : 'pubcode';
    $otherTag = $clean(wk_ap_streams()[$stream === 'CRX' ? 'CWDC' : 'CRX']);
    // A column only this stream has, so the other stream's header row is not taken for it.
    $marker = $stream === 'CRX' ? 'crx_by' : 'processed_by';

    $seen = [];
    foreach (wk_ap_all($db, "SELECT * FROM `wk_ap_jobs` WHERE `stream`=?", [$stream]) as $job) {
        $seen[wk_ap_dup_key($stream, $job)] = true;
    }

    $map = null;
    $count = 0;
    $skipped = 0;
    foreach ($rows as $row) {
        if ($map === null) {
            if ($clean($row[0] ?? '') === $otherTag) continue;
            $found = wk_ap_map_header($row, $labels);
            if (in_array($key, $found, true) && in_array('received_date', $found, true) && in_array($marker, $found, true)) $map = $found;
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
            $data[$k] = ['mediyum' => 'Medium', 'mail & jow' => 'JOW & Mail'][strtolower($data[$k])] ?? $data[$k];
            // Use the dropdown's own spelling, e.g. "WEB" => "Web".
            foreach ($fields[$k][2] ?? [] as $option) {
                if (strcasecmp($option, $data[$k]) === 0) $data[$k] = $option;
            }
        }
        if (($data[$key] ?? '') === '') continue;
        if (($data['received_date'] ?? '') === '') $data['received_date'] = wk_ap_today();
        $dupKey = wk_ap_dup_key($stream, $data);
        if (isset($seen[$dupKey])) {
            $skipped++;
            continue;
        }
        $seen[$dupKey] = true;
        // Work on an uploaded job is finished.
        if (($data['upload_date'] ?? '') !== '' && in_array($data['status'] ?? '', ['', 'Uploaded'], true)) {
            foreach ($stages as &$s) $s['status'] = 'Completed';
            unset($s);
        }
        // Queried and uploaded rows go straight to their own page.
        if (($data['status'] ?? '') === 'In Query') {
            $data['bucket'] = 'query';
            $data['query_date'] = $data['received_date'];
        } elseif (wk_ap_done($data + ['bucket' => 'process', 'status' => '', 'upload_date' => ''])) {
            $data['bucket'] = 'upload';
        }
        if ($stages) $data['stage_data'] = json_encode($stages);
        wk_ap_insert($db, $data);
        $count++;
    }
    return $map === null ? null : [$count, $skipped];
}

/** Stores a query mail attachment. Returns '' when none, null when the type is not allowed. */
function wk_ap_save_attachment(array $file) {
    if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) return '';
    $ext = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'eml', 'msg', 'txt', 'png', 'jpg', 'jpeg'], true)) return null;
    $dir = __DIR__ . '/../../uploads/wk_ap_notes';
    if (!is_dir($dir)) mkdir($dir, 0775, true);
    // Dots are removed from the stem so no inner extension such as ".php" survives.
    $stem = substr(preg_replace('/[^A-Za-z0-9_-]/', '_', pathinfo((string)$file['name'], PATHINFO_FILENAME)), 0, 60);
    $name = time() . '_' . bin2hex(random_bytes(4)) . '_' . $stem . '.' . $ext;
    return move_uploaded_file($file['tmp_name'], "$dir/$name") ? $name : '';
}

/** Handles ?view=NAME: shows an uploaded file. Excel and CSV are drawn as a table, other types open as they are. */
function wk_ap_view_file() {
    if (!isset($_GET['view'])) return;
    $name = basename((string)$_GET['view']);
    $path = __DIR__ . '/../../uploads/wk_ap_notes/' . $name;
    while (ob_get_level() > 0) ob_end_clean();
    if ($name === '' || !is_file($path)) {
        http_response_code(404);
        exit('File not found.');
    }
    $url = '../uploads/wk_ap_notes/' . rawurlencode($name);
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if ($ext !== 'xlsx' && $ext !== 'csv') {
        header('Location: ' . $url);
        exit;
    }
    // Read directly: tapasi_parse_spreadsheet() would log a view as an import.
    $rows = [];
    if ($ext === 'csv') {
        $handle = fopen($path, 'r');
        while (($data = fgetcsv($handle, null, ',', '"', '')) !== false) $rows[] = $data;
        fclose($handle);
    } else {
        require_once __DIR__ . '/../../simplexlsx-master/src/SimpleXLSX.php';
        if ($xlsx = \Shuchkin\SimpleXLSX::parse($path)) $rows = $xlsx->rows();
    }
    echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>' . wk_ap_h($name) . '</title>'
        . '<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css"></head><body class="p-3">'
        . '<div class="d-flex justify-content-between align-items-center mb-2"><h6 class="mb-0">' . wk_ap_h($name) . '</h6>'
        . '<a class="btn btn-success btn-sm" href="' . wk_ap_h($url) . '" download>Download</a></div>'
        . '<div class="table-responsive"><table class="table table-bordered table-sm small text-nowrap">';
    foreach ($rows as $row) {
        if (implode('', $row) === '') continue;
        echo '<tr><td>' . implode('</td><td>', array_map('wk_ap_h', $row)) . '</td></tr>';
    }
    echo '</table></div>' . ($rows ? '' : '<p class="text-muted">The file could not be read or is empty.</p>') . '</body></html>';
    exit;
}

/** Keeps a copy of an imported workbook so that it can be viewed later. */
function wk_ap_keep_import($tmp, $original, $tag) {
    $ext = strtolower(pathinfo((string)$original, PATHINFO_EXTENSION));
    if ($ext !== 'xlsx' && $ext !== 'csv') return;
    $dir = __DIR__ . '/../../uploads/wk_ap_notes';
    if (!is_dir($dir)) mkdir($dir, 0775, true);
    $stem = substr(preg_replace('/[^A-Za-z0-9_-]/', '_', pathinfo((string)$original, PATHINFO_FILENAME)), 0, 60);
    copy($tmp, "$dir/import_{$tag}_" . time() . '_' . bin2hex(random_bytes(4)) . "_$stem.$ext");
}

/** The last imported files, each with a View File link, for the import popup. */
function wk_ap_import_list($tag) {
    $files = glob(__DIR__ . "/../../uploads/wk_ap_notes/import_{$tag}_*") ?: [];
    if (!$files) return;
    rsort($files);
    echo '<div class="mt-3"><div class="small fw-semibold mb-1">Imported files</div>';
    foreach (array_slice($files, 0, 5) as $file) {
        $name = basename($file);
        if (!preg_match('/^import_' . preg_quote($tag, '/') . '_(\d+)_[0-9a-f]{8}_(.+)$/', $name, $m)) continue;
        echo '<div class="d-flex justify-content-between align-items-center small border-top py-1"><span>' . wk_ap_h($m[2]) . ' <span class="text-muted">' . date('d-m-Y H:i', (int)$m[1]) . '</span></span>'
            . '<a class="btn btn-outline-primary btn-sm py-0" target="_blank" href="?view=' . rawurlencode($name) . '">View File</a></div>';
    }
    echo '</div>';
}

/** Applies one assignee cell change to a row. Returns the columns to update, or null if not allowed. Returns the columns to update, or null if not allowed. */
function wk_ap_stage_change($stream, array $row, $stage, $json, $role, $user) {
    $map = wk_ap_stages($stream);
    if (!isset($map[$stage])) return null;
    $all = wk_ap_stage_data($row);
    $old = $all[$stage] ?? [];
    $new = json_decode((string)$json, true) ?: [];
    if ($role === 'exec') {
        // Executives update only work assigned to them, and cannot reassign it.
        if (strcasecmp((string)($old['user'] ?? ''), $user) !== 0 || strcasecmp((string)($new['user'] ?? ''), $user) !== 0) return null;
        $new['user'] = $old['user'];
        $new['name'] = $old['name'] ?? $old['user'];
    }
    if (empty($new['user'])) unset($all[$stage]);
    else $all[$stage] = $new;

    $out = ['stage_data' => json_encode($all)];
    foreach (['start_ts', 'end_ts'] as $i => $key) {
        if (!empty($new[$key])) $out[$map[$stage][$i]] = wk_ap_clock($new[$key]);
        elseif (!empty($old[$key])) $out[$map[$stage][$i]] = '';
    }
    return $out;
}

function wk_ap_redirect(array $query) {
    while (ob_get_level() > 0) ob_end_clean();
    header('Location: ' . basename($_SERVER['PHP_SELF']) . '?' . http_build_query($query));
    exit;
}

function wk_ap_json(array $data) {
    while (ob_get_level() > 0) ob_end_clean();
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

/** Handles POSTs. Row saves answer with JSON; everything else redirects back with a message. */
function wk_ap_handle_post(mysqli $db, $view, $stream, $user, $role) {
    $act = $_POST['wk_action'] ?? '';
    $id = (int)($_POST['job_id'] ?? 0);
    $fields = wk_ap_fields($stream);
    $lead = $role !== 'exec';
    $msg = '';
    $err = false;

    $posted = [];
    if ($lead) {
        foreach (wk_ap_editable($view, $stream) as $k) {
            if (isset($_POST[$k]) && is_string($_POST[$k])) $posted[$k] = trim($_POST[$k]);
        }
    }

    // A row can only be changed from the page of the bucket it is in.
    $row = $id ? wk_ap_find($db, $id, $stream) : null;
    if ($row && $row['bucket'] !== $view) $row = null;

    $saved = false;
    if ($row) {
        $change = $posted;
        if ($view === 'process' && isset($_POST['stage'])) {
            $change += wk_ap_stage_change($stream, $row, (string)$_POST['stage'], $_POST['stage_json'] ?? '', $role, $user) ?? [];
        }
        if ($change) {
            wk_ap_update($db, $id, $stream, $change);
            $saved = true;
            $row = wk_ap_find($db, $id, $stream);
        }
    }

    if ($act === 'save_row') {
        $attached = '';
        if ($row && $lead && $view === 'process' && ($_FILES['mail_file']['name'] ?? '') !== '') {
            $attached = (string)wk_ap_save_attachment($_FILES['mail_file']);
            if ($attached !== '') wk_ap_update($db, $id, $stream, ['mail_file' => $attached]);
            $saved = $attached !== '';
        }
        $reply = ['ok' => $saved, 'file' => $attached];
        if ($row) {
            $reply['tat'] = wk_ap_tat($row);
            foreach (['start_time', 'end_time', 'completed_time', 'qc_start_time', 'qc_completed_time'] as $k) $reply[$k] = $row[$k];
        }
        wk_ap_json($reply);
    }

    if (!$lead) {
        wk_ap_redirect(['tab' => $stream, 'msg' => 'Only the TL or Sub TL can do that.', 'err' => 1]);
    }

    if ($act === 'add_job' && $view === 'process') {
        $key = $stream === 'CRX' ? 'article_id' : 'pubcode';
        if (($posted[$key] ?? '') === '') {
            $msg = $fields[$key][0] . ' is required.';
            $err = true;
        } else {
            $file = wk_ap_save_attachment($_FILES['mail_file'] ?? []);
            wk_ap_insert($db, ['stream' => $stream, 'created_by' => $user] + $posted + ($file ? ['mail_file' => $file] : []));
            $err = $file === null || ($file === '' && ($_FILES['mail_file']['name'] ?? '') !== '');
            $msg = $err ? 'Job added, but the attachment could not be saved. Check the file type and size.' : 'Job added.';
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
                if (!$err) wk_ap_keep_import($tmp, $_FILES['excel_file']['name'], strtolower($stream));
                $msg = $err ? 'No ' . wk_ap_streams()[$stream] . ' header row found in the file.'
                    : "Imported $n[0] job(s)" . ($n[1] ? ", $n[1] duplicate(s) skipped." : '.');
            }
        }
    } elseif ($act === 'move' && $row) {
        if ($view === 'process' && $row['status'] === 'In Query') {
            wk_ap_update($db, $id, $stream, ['bucket' => 'query', 'query_date' => wk_ap_today()]);
            $msg = 'Job moved to AP Query.';
        } elseif ($view === 'process' && ($row['status'] === 'Uploaded' || $row['upload_date'] !== '')) {
            wk_ap_update($db, $id, $stream, ['bucket' => 'upload', 'status' => 'Uploaded', 'upload_date' => $row['upload_date'] ?: wk_ap_today()]);
            $msg = 'Job moved to AP Upload.';
        } elseif ($view === 'query') {
            $file = wk_ap_save_attachment($_FILES['mail_file'] ?? []);
            if ($file) {
                wk_ap_update($db, $id, $stream, ['mail_file' => $file]);
                $row['mail_file'] = $file;
            }
            $err = true;
            if ($file === null) {
                $msg = 'That file type is not allowed. Attach a PDF, Office, mail, text or image file.';
            } elseif ($file === '' && ($_FILES['mail_file']['name'] ?? '') !== '') {
                $msg = 'The file could not be saved on the server (upload error ' . (int)$_FILES['mail_file']['error'] . '). Check that uploads/wk_ap_notes is writable and the file is within the PHP upload limit.';
            } elseif (!in_array($row['remarks'], ['Query Resolved', 'Hold Released'], true)) {
                $msg = 'Select "Query Resolved" or "Hold Released" in Remarks before moving back to AP Process.';
            } elseif ((string)$row['mail_file'] === '') {
                $msg = 'Attach the mail/resolution file before moving back to AP Process.';
            } else {
                // The old upload date is cleared so the job is worked and uploaded again.
                wk_ap_update($db, $id, $stream, ['bucket' => 'process', 'status' => 'In Process', 'upload_date' => '', 'resolved_date' => $row['resolved_date'] ?: wk_ap_today()]);
                $msg = 'Job moved back to AP Process.';
                $err = false;
            }
        }
    }

    wk_ap_redirect(['tab' => $stream, 'msg' => $msg, 'err' => (int)$err]);
}

/** Rows for a page. S. No counts the rows shown: 1, 2, 3... */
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
    $rows = wk_ap_all($db, "SELECT j.* FROM `wk_ap_jobs` j WHERE " . implode(' AND ', $where) . ' ORDER BY j.`id` ASC', $params);
    foreach ($rows as $i => &$row) $row['sno'] = $i + 1;
    unset($row);
    return $rows;
}

/** Plain-text value of a cell, used by read-only cells and export. */
function wk_ap_text($row, $k, $type) {
    if ($type === 'tat') return wk_ap_tat($row);
    if ($type === 'assign') return (string)(wk_ap_stage_data($row)[$k]['name'] ?? '');
    if ($k === 'status' && $row['bucket'] === 'upload') return 'Completed';
    $v = (string)($row[$k] ?? '');
    if ($type === 'date') return wk_ap_dmy($v);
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
html body .wk-ap-pills .nav-link { background:#fff; color:#475569; border-radius:8px; padding:8px 18px; font-size:.85rem; box-shadow:0 1px 4px rgba(15,23,42,.08); }
html body .wk-ap-pills .nav-link.active { background:#0d6efd; color:#fff; box-shadow:0 3px 8px rgba(13,110,253,.3); }
.wk-ap-card { background:#fff; border:1px solid #e2e8f0; border-radius:10px; box-shadow:0 2px 8px rgba(15,23,42,.04); overflow:hidden; }
.wk-ap-card-title { padding:10px 14px; border-bottom:1px solid #e2e8f0; background:#f8f9fa; font-weight:700; }
html body table.wk-ap-table thead th { background:#5e6b77 !important; color:#fff !important; font-size:10.5px !important; text-transform:uppercase; white-space:nowrap; text-align:center; vertical-align:middle; padding:6px 5px !important; }
html body table.wk-ap-table tbody td { font-size:11px !important; vertical-align:middle !important; text-align:center; padding:3px 5px !important; white-space:nowrap; }
html body table.wk-ap-table tbody td.uq-assign-cell { padding:0 !important; min-width:135px !important; }
html body table.wk-ap-table td .form-control-sm, html body table.wk-ap-table td .form-select-sm { height:24px; min-height:24px; font-size:11px; padding:1px 4px; min-width:110px; }
html body table.wk-ap-table td input[type="number"] { min-width:60px; width:68px; margin:0 auto; }
html body table.wk-ap-summary tbody td { font-size:.8rem !important; padding:8px 6px !important; }
.wk-save-error { outline:2px solid #dc3545; outline-offset:-2px; }
</style>
<?php
}

/** Role check used by every WK-AP page. Returns the role, or '' after printing a notice. */
function wk_ap_require($tlOnly = false) {
    global $mysqli;
    $role = wk_ap_member_role($mysqli, $_SESSION['username'] ?? '');
    if ($role === '' || ($tlOnly && $role !== 'tl')) {
        echo '<div class="container py-4"><div class="alert alert-warning">This page is for the WK_AP '
            . ($tlOnly ? 'Team Lead' : 'team') . '.</div></div></body></html>';
        return '';
    }
    return $role;
}

function wk_ap_header($title, $icon, $actions = '', array $tabs = []) {
    // The WK-CE pages load Bootstrap here, which sets their button colours and sizes.
    echo '<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css"/>';
    wk_ap_styles();
    echo '<div class="container-fluid pt-2 pb-4">';
    if ($tabs) wk_ap_tabs(...$tabs);
    echo '<div class="wk-ap-header-bar"><h4><i class="fas ' . $icon . ' me-2"></i>'
        . wk_ap_h($title) . '</h4><div class="d-flex gap-2">' . $actions . '</div></div>';
    if (($_GET['msg'] ?? '') !== '') {
        echo '<div class="alert alert-' . (empty($_GET['err']) ? 'success' : 'danger') . ' alert-dismissible fade show py-2 small" role="alert">'
            . wk_ap_h($_GET['msg']) . '<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
    }
}

function wk_ap_export_button(array $query = []) {
    $url = basename($_SERVER['PHP_SELF']) . '?' . http_build_query(['export' => 1] + $query);
    return '<a class="btn btn-light btn-sm fw-semibold" href="' . wk_ap_h($url) . '"><i class="fas fa-file-excel me-1 text-success"></i> Export Excel</a>';
}

/** A titled read-only table. Cells are escaped here. */
function wk_ap_table($title, array $head, array $rows, $empty = 'No entries found.') {
    echo '<div class="wk-ap-card mb-3">' . ($title !== '' ? '<div class="wk-ap-card-title">' . wk_ap_h($title) . '</div>' : '')
        . '<div class="table-responsive" style="max-height:70vh;"><table class="table table-bordered table-hover align-middle mb-0 wk-ap-table"><thead><tr>';
    foreach ($head as $h) echo '<th>' . wk_ap_h($h) . '</th>';
    echo '</tr></thead><tbody>';
    if (!$rows) echo '<tr><td colspan="' . count($head) . '" class="text-muted py-3">' . wk_ap_h($empty) . '</td></tr>';
    foreach ($rows as $row) {
        echo '<tr>';
        foreach ($row as $cell) echo '<td>' . wk_ap_h($cell) . '</td>';
        echo '</tr>';
    }
    echo '</tbody></table></div></div>';
}

function wk_ap_employees(mysqli $db) {
    return wk_ap_all($db, "SELECT em.employee_username, em.employee_name FROM employee_master em JOIN team_master tm ON em.team_id = tm.team_id
        WHERE tm.team_name = 'WK_AP' AND em.status = 'Active' AND TRIM(em.employee_username) <> '' ORDER BY em.employee_name");
}

function wk_ap_page($view) {
    global $mysqli;

    $titles = [
        'process' => ['AP Process — Job Entry & Assign', 'fa-tasks'],
        'status'  => ['AP Job Status', 'fa-palette'],
        'query'   => ['AP Queries', 'fa-question-circle'],
        'upload'  => ['AP Upload', 'fa-cloud-upload-alt'],
    ];
    if (!($role = wk_ap_require())) return;
    wk_ap_view_file();
    $lead = $role !== 'exec';

    $stream = wk_ap_stream();
    $user = (string)($_SESSION['username'] ?? '');

    wk_ap_ensure_table($mysqli);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        wk_ap_handle_post($mysqli, $view, $stream, $user, $role);
    }

    $filters = [];
    foreach (['search', 'status', 'employee', 'from', 'to'] as $f) {
        $filters[$f] = trim((string)($_GET[$f] ?? ''));
    }
    $fields = wk_ap_fields($stream);
    if ($view === 'query') {
        $fields['remarks'] = ['Remarks', 'select', ['', 'Hold', 'Query', 'Query - Mail sent', 'Query Resolved', 'Hold Released']];
    }
    $cols = wk_ap_columns($view, $stream);
    $editable = $lead ? wk_ap_editable($view, $stream) : [];
    $rows = wk_ap_rows($mysqli, $view, $stream, $filters);
    $self = basename($_SERVER['PHP_SELF']);

    if (isset($_GET['export'])) {
        require_once __DIR__ . '/../master_excel_helper.php';
        $textCols = array_values(array_map(fn($k) => $fields[$k][1] === 'file' ? 'notes' : $k, $cols));
        $out = [];
        foreach ($rows as $row) {
            $out[] = array_map(fn($k) => wk_ap_text($row, $k, $fields[$k][1]), $textCols);
        }
        tapasi_output_excel_xls(
            "wk_ap_{$view}_" . strtolower($stream) . '_' . date('Ymd') . '.xls',
            array_map(fn($k) => $fields[$k][0], $textCols),
            $out
        );
    }

    $employees = wk_ap_employees($mysqli);
    renderUqAssignAssets();
    $hasMove = $lead && ($view === 'process' || $view === 'query');

    $actions = '';
    if ($view === 'process' && $lead) {
        $actions = '<button type="button" class="btn btn-primary btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#wkApImport"><i class="fas fa-file-import me-1"></i> Import Excel</button>'
            . '<button type="button" class="btn btn-success btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#wkApAdd"><i class="fas fa-plus me-1"></i> Add Job</button>';
    }
    wk_ap_header($titles[$view][0] . ' (' . wk_ap_streams()[$stream] . ')', $titles[$view][1], $actions . wk_ap_export_button(['tab' => $stream] + $filters), [$stream, $filters]);
    ?>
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
                $stages = wk_ap_stage_data($row);
                $formId = 'wkApMove' . (int)$row['id'];
            ?>
                <tr data-job-id="<?= (int)$row['id'] ?>">
                    <?php if ($cols[0] !== 'sno'): ?><td><?= (int)$row['sno'] ?></td><?php endif; ?>
                    <?php foreach ($cols as $k):
                        $type = $fields[$k][1];
                        if ($type === 'file'): ?>
                            <td class="wk-attach-cell">
                                <?php if ($hasMove): ?><input type="file" name="mail_file" <?= $view === 'query' ? 'form="' . $formId . '"' : '' ?> accept=".pdf,.doc,.docx,.xls,.xlsx,.csv,.eml,.msg,.txt,.png,.jpg,.jpeg" class="form-control form-control-sm mb-1<?= $view === 'process' ? ' wk-row-file' : '' ?>"><?php endif; ?>
                                <?php if (in_array('notes', $editable, true)): ?>
                                    <?= wk_ap_input('notes', $fields['notes'], (string)($row['notes'] ?? '')) ?>
                                <?php elseif ((string)($row['notes'] ?? '') !== ''): ?>
                                    <div class="small"><?= wk_ap_h($row['notes']) ?></div>
                                <?php endif; ?>
                                <a href="?view=<?= rawurlencode((string)$row['mail_file']) ?>" target="_blank" class="btn btn-outline-primary btn-sm py-0 px-2 mt-1 wk-attach-link<?= (string)$row['mail_file'] === '' ? ' d-none' : '' ?>" style="font-size:11px;"><i class="fas fa-eye me-1"></i>View File</a>
                            </td>
                        <?php elseif (in_array($k, $editable, true)): ?>
                            <td><?= wk_ap_input($k, $fields[$k], (string)($row[$k] ?? '')) ?></td>
                        <?php elseif ($type === 'assign'):
                            $s = $stages[$k] ?? [];
                            $u = (string)($s['user'] ?? '');
                            $mine = $u !== '' && strcasecmp($u, $user) === 0;
                            if ($view === 'process' && ($lead || $mine)):
                                $st = (string)($s['status'] ?? 'Need to Assign');
                        ?>
                            <td class="uq-assign-cell <?= getUqAssignCellStateClass($u, $st) ?>" data-stage-key="<?= $k ?>" data-user="<?= wk_ap_h($u) ?>"
                                data-start-ts="<?= wk_ap_h($s['start_ts'] ?? '') ?>" data-end-ts="<?= wk_ap_h($s['end_ts'] ?? '') ?>"
                                data-paused-sec="<?= (int)($s['paused_sec'] ?? 0) ?>" data-pause-start-ts="<?= wk_ap_h($s['pause_start_ts'] ?? '') ?>"
                                style="<?= getUqAssignCellInlineStyle($u, $st) ?>">
                                <?= renderUqAssignCellInner([
                                    'assigned_user'     => $u,
                                    'assigned_name'     => (string)($s['name'] ?? ''),
                                    'status'            => $st,
                                    'is_tl_or_subtl'    => $lead,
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
                        <?php else:
                                echo wk_ap_stage_td($s);
                            endif;
                        else: ?>
                            <td class="<?= in_array($type, ['tat', 'auto'], true) ? 'fw-semibold' : '' ?>" data-auto="<?= $k ?>"><?= wk_ap_h(wk_ap_text($row, $k, $type)) ?></td>
                        <?php endif;
                    endforeach; ?>
                    <?php if ($hasMove):
                        $movable = $view === 'query' || $row['status'] === 'In Query' || $row['status'] === 'Uploaded' || $row['upload_date'] !== '';
                    ?>
                        <td>
                            <form method="POST" action="" enctype="multipart/form-data" class="wk-move-form" id="<?= $formId ?>">
                                <input type="hidden" name="wk_action" value="move">
                                <input type="hidden" name="tab" value="<?= $stream ?>">
                                <input type="hidden" name="job_id" value="<?= (int)$row['id'] ?>">
                                <button type="submit" class="btn btn-success btn-sm py-0 px-2" style="font-size:11px;"
                                    title="<?= $view === 'process' ? 'Status In Query moves to AP Query; Uploaded or an Upload Date moves to AP Upload' : 'Needs Remarks Query Resolved or Hold Released, and an attached mail' ?>"
                                    <?= $movable ? '' : 'disabled' ?>><i class="fas fa-paper-plane me-1"></i>Move</button>
                            </form>
                        </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div></div>
</div>

<?php if ($view === 'process' && $lead): ?>
<div class="modal fade" id="wkApImport" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
    <form method="POST" action="" enctype="multipart/form-data">
        <input type="hidden" name="wk_action" value="import_excel">
        <input type="hidden" name="tab" value="<?= $stream ?>">
        <div class="modal-header bg-dark text-white"><h5 class="modal-title"><i class="fas fa-file-import me-2"></i>Import <?= wk_ap_h(wk_ap_streams()[$stream]) ?> jobs</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
            <input type="file" name="excel_file" accept=".xlsx,.csv" class="form-control form-control-sm mb-2" required>
            <div class="small text-muted">The header row must use the column names shown on this tab. <?= $stream === 'CRX' ? 'Article ID' : 'Pubcode' ?> and Received Date are required.</div>
            <?php wk_ap_import_list(strtolower($stream)); ?>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button><button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-upload me-1"></i>Import</button></div>
    </form>
</div></div></div>

<div class="modal fade" id="wkApAdd" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
    <form method="POST" action="" enctype="multipart/form-data" style="display:contents;">
        <input type="hidden" name="wk_action" value="add_job">
        <input type="hidden" name="tab" value="<?= $stream ?>">
        <div class="modal-header bg-dark text-white"><h5 class="modal-title"><i class="fas fa-plus-circle me-2"></i>Add <?= wk_ap_h(wk_ap_streams()[$stream]) ?> Job</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
        <div class="modal-body"><div class="row g-2">
            <?php foreach ($editable as $k): ?>
                <div class="col-md-4"><label class="form-label small fw-semibold mb-1"><?= wk_ap_h($fields[$k][0]) ?></label><?= wk_ap_input($k, $fields[$k], $k === 'received_date' ? wk_ap_today() : '', '', 'name') ?></div>
            <?php endforeach; ?>
            <div class="col-md-6"><label class="form-label small fw-semibold mb-1">Notes Attachment (PDF/Word/Excel/Mail)</label><input type="file" name="mail_file" accept=".pdf,.doc,.docx,.xls,.xlsx,.csv,.eml,.msg,.txt,.png,.jpg,.jpeg" class="form-control form-control-sm"></div>
        </div></div>
        <div class="modal-footer"><button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button><button type="submit" class="btn btn-success btn-sm">Save Job</button></div>
    </form>
</div></div></div>
<?php endif; ?>

<script>
var wkApTab = <?= json_encode($stream) ?>;
var wkApIsLead = <?= $lead ? 'true' : 'false' ?>;

function wkApCellUser(td) {
    var sel = td.querySelector('select.wk-assign-select');
    return sel ? (sel.getAttribute('data-assigned') || sel.value || '') : (td.getAttribute('data-user') || '');
}

function wkApCellData(td) {
    var user = wkApCellUser(td);
    if (!user) return '';
    var nameEl = td.querySelector('.uq-tm-name, .uq-completed-badge');
    var pause = td.querySelector('.uq-btn-pause');
    return JSON.stringify({
        user: user,
        name: nameEl ? nameEl.textContent.replace('✓', '').trim() : user,
        status: td.classList.contains('uq-state-completed') ? 'Completed' : (td.classList.contains('uq-state-inprogress') ? 'In Progress' : 'Assigned'),
        start_ts: td.getAttribute('data-start-ts') || '',
        end_ts: td.getAttribute('data-end-ts') || '',
        paused_sec: parseInt(td.getAttribute('data-paused-sec') || '0', 10) || 0,
        pause_start_ts: td.getAttribute('data-pause-start-ts') || '',
        is_paused: pause ? pause.classList.contains('is-paused') : false
    });
}

// Only the changed assignee cell is sent, so one person's save does not overwrite another's.
// Saves for one row run one after another.
function wkApSave(tr, td, fileInput) {
    var stage = td ? td.getAttribute('data-stage-key') : null;
    var stageJson = td ? wkApCellData(td) : null;
    tr.wkQueue = (tr.wkQueue || Promise.resolve()).then(function () {
        var fd = new FormData();
        fd.append('wk_action', 'save_row');
        fd.append('tab', wkApTab);
        fd.append('job_id', tr.getAttribute('data-job-id'));
        if (stage) {
            fd.append('stage', stage);
            fd.append('stage_json', stageJson);
        } else {
            tr.querySelectorAll('.wk-row-input[data-field]').forEach(function (el) { fd.append(el.getAttribute('data-field'), el.value); });
        }
        if (fileInput && fileInput.files.length) fd.append('mail_file', fileInput.files[0]);
        return fetch('', { method: 'POST', body: fd })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (!d.ok) throw new Error('not saved');
                tr.classList.remove('wk-save-error');
                if (d.file) {
                    var link = tr.querySelector('.wk-attach-link');
                    link.href = '?view=' + encodeURIComponent(d.file);
                    link.classList.remove('d-none');
                    fileInput.value = '';
                }
                tr.querySelectorAll('td[data-auto]').forEach(function (cell) {
                    var k = cell.getAttribute('data-auto');
                    if (d[k] !== undefined) cell.textContent = d[k];
                });
            })
            .catch(function () {
                tr.classList.add('wk-save-error');
                alert('Could not save this row. Refresh the page and try again.');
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
    wkApSave(cell.closest('tr'), cell);
}

function wkApStage(chk, target) {
    var cell = chk.closest('td.uq-assign-cell');
    var pause = cell.querySelector('.uq-btn-pause');
    var now = Math.floor(Date.now() / 1000);
    if (target === 'Completed' && chk.checked) {
        if (pause && pause.classList.contains('is-paused')) {
            chk.checked = false;
            alert('Please resume the paused timer before marking as Completed.');
            return;
        }
        if (!cell.getAttribute('data-start-ts')) cell.setAttribute('data-start-ts', now);
        cell.setAttribute('data-end-ts', now);
        var nameEl = cell.querySelector('.uq-tm-name');
        var user = wkApCellUser(cell);
        uqSetCompletedCleanView(cell, nameEl ? nameEl.textContent.trim() : user, user, wkApIsLead);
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
    wkApSave(cell.closest('tr'), cell);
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
    wkApSave(cell.closest('tr'), cell);
}

document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('table.wk-ap-table .wk-row-input').forEach(function (el) {
        el.addEventListener('change', function () {
            var tr = this.closest('tr');
            var btn = tr.querySelector('.wk-move-form button');
            if (btn && <?= json_encode($view === 'process') ?>) {
                var status = tr.querySelector('[data-field="status"]').value;
                btn.disabled = status !== 'In Query' && status !== 'Uploaded' && !tr.querySelector('[data-field="upload_date"]').value;
            }
            wkApSave(tr);
        });
    });
    // A chosen file that is saved only with its form (Queries, Add Job) can be viewed first.
    document.querySelectorAll('input[type="file"][name="mail_file"]:not(.wk-row-file)').forEach(function (el) {
        var link = document.createElement('a');
        link.target = '_blank';
        link.className = 'btn btn-outline-secondary btn-sm py-0 px-2 mb-1 d-none';
        link.style.fontSize = '11px';
        link.innerHTML = '<i class="fas fa-eye me-1"></i>View selected';
        el.after(link);
        el.addEventListener('change', function () {
            if (link.href) URL.revokeObjectURL(link.href);
            link.classList.toggle('d-none', !el.files.length);
            if (el.files.length) link.href = URL.createObjectURL(el.files[0]);
            else link.removeAttribute('href');
        });
    });
    // A file is uploaded as soon as it is chosen, as on CE Process.
    document.querySelectorAll('table.wk-ap-table .wk-row-file').forEach(function (el) {
        el.addEventListener('change', function () { wkApSave(this.closest('tr'), null, this); });
    });
    // Let pending saves finish before a row is moved.
    document.querySelectorAll('.wk-move-form').forEach(function (form) {
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            var tr = form.closest('tr');
            var done = tr.querySelector('.wk-row-input') ? wkApSave(tr) : Promise.resolve();
            done.then(function () { HTMLFormElement.prototype.submit.call(form); });
        });
    });
});
</script>
<?php
}
