<?php
/**
 * Shared WK-TS Layout, Role Helper, DB Table Auto-Setup & Shared Functions
 * Used by Team_Lead/wk_ts*.php, SubTL/wk_ts*.php, and Executive/wk_ts*.php
 */
if (!function_exists('wk_ts_h')) {
    function wk_ts_h($s) {
        return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    }
}

$wk_ts_page = basename($_SERVER['PHP_SELF'] ?? 'wk_ts.php');
$wk_ts_role = $wk_ts_role ?? ((!empty($wk_ts_is_tl)) ? 'tl' : 'exec');
$wk_ts_is_tl = ($wk_ts_role === 'tl');
$wk_ts_is_subtl = ($wk_ts_role === 'subtl');
$wk_ts_is_lead = in_array($wk_ts_role, ['tl', 'subtl'], true);
$wk_ts_can_delete = ($wk_ts_role === 'tl');
$wk_ts_can_invoice = ($wk_ts_role === 'tl');
$wk_ts_show_subnav = $wk_ts_show_subnav ?? false;

// Load active employees from employee_master:
// - $wk_ts_emp_map holds all active employees for resolving historical/cross-team usernames
// - $wk_ts_employees is scoped to TPS021 / WK-TS reporting hierarchy (with safe fallback)
$wk_ts_employees = [];
$wk_ts_emp_map = [];
if (isset($mysqli) && $mysqli instanceof mysqli) {
    $emp_res = @$mysqli->query("SELECT em.employee_username, em.employee_name, em.reporting_manager, COALESCE(tm.team_name, '') AS team_name
                                FROM employee_master em
                                LEFT JOIN team_master tm ON em.team_id = tm.team_id
                                WHERE em.status = 'Active'
                                ORDER BY em.employee_name ASC");
    $all_emp_rows = [];
    $tl_name = '';
    if ($emp_res) {
        while ($er = $emp_res->fetch_assoc()) {
            $u = trim((string)($er['employee_username'] ?? ''));
            $n = trim((string)($er['employee_name'] ?? ''));
            if ($u === '') continue;
            $wk_ts_emp_map[$u] = $n ?: $u;
            $all_emp_rows[] = $er;
            if (strcasecmp($u, 'TPS021') === 0) {
                $tl_name = $n;
            }
        }
        $emp_res->free();
    }

    $normStr = static function ($v): string {
        return preg_replace('/\s+/', '', strtolower(trim((string)$v)));
    };
    $isDirectWkTs = [];
    $nameToUser = [];
    foreach ($all_emp_rows as $er) {
        $u = strtoupper(trim((string)($er['employee_username'] ?? '')));
        $nNorm = $normStr($er['employee_name'] ?? '');
        if ($nNorm !== '') $nameToUser[$nNorm] = $u;
        $tname = strtolower((string)($er['team_name'] ?? ''));
        if ($u === 'TPS021' || (strpos($tname, 'wk') !== false && strpos($tname, 'ts') !== false)) {
            $isDirectWkTs[$u] = true;
        }
    }
    $tlNameNorm = $normStr($tl_name);
    foreach ($all_emp_rows as $er) {
        $u = strtoupper(trim((string)($er['employee_username'] ?? '')));
        $rmRaw = trim((string)($er['reporting_manager'] ?? ''));
        $rmNorm = $normStr($rmRaw);
        $rmUser = strtoupper($rmRaw);
        $rmResolved = $nameToUser[$rmNorm] ?? $rmUser;
        if (!empty($isDirectWkTs[$rmResolved]) || $rmUser === 'TPS021' || ($tlNameNorm !== '' && $rmNorm === $tlNameNorm)) {
            $isDirectWkTs[$u] = true;
        }
    }
    // 2nd hop for Sub-TL -> Executive
    foreach ($all_emp_rows as $er) {
        $u = strtoupper(trim((string)($er['employee_username'] ?? '')));
        if (!empty($isDirectWkTs[$u])) continue;
        $rmRaw = trim((string)($er['reporting_manager'] ?? ''));
        $rmResolved = $nameToUser[$normStr($rmRaw)] ?? strtoupper($rmRaw);
        if (!empty($isDirectWkTs[$rmResolved])) {
            $isDirectWkTs[$u] = true;
        }
    }

    foreach ($all_emp_rows as $er) {
        $u = trim((string)($er['employee_username'] ?? ''));
        $n = trim((string)($er['employee_name'] ?? ''));
        if (!empty($isDirectWkTs[strtoupper($u)])) {
            $wk_ts_employees[] = ['username' => $u, 'name' => $n ?: $u];
        }
    }
    if (empty($wk_ts_employees)) {
        foreach ($wk_ts_emp_map as $u => $n) {
            $wk_ts_employees[] = ['username' => $u, 'name' => $n];
        }
    }
}

$wk_ts_role_badge = $wk_ts_is_tl ? 'Team Lead' : ($wk_ts_is_subtl ? 'Sub TL' : 'Executive');
$wk_ts_role_badge_cls = $wk_ts_is_tl ? 'bg-primary' : ($wk_ts_is_subtl ? 'bg-info text-dark' : 'bg-secondary');

$ts_jobs_pages = [
    'wk_ts_summary.php',
    'wk_ts_process.php',
    'wk_ts_status.php',
    'wk_ts_queries.php',
    'wk_ts_upload.php',
    'wk_ts_notifications.php',
];
$ts_report_pages = [
    'wk_ts_client_report.php',
    'wk_ts_team_summary.php',
    'wk_ts_production_report.php',
    'wk_ts_meeting_report.php',
    'wk_ts_error_log.php',
    'wk_ts_invoice.php',
    'wk_ts_tat_report.php',
];
$is_ts_jobs_active = in_array($wk_ts_page, $ts_jobs_pages, true);
$is_ts_reports_active = in_array($wk_ts_page, $ts_report_pages, true);

// Shared dropdown options across WK-TS sheets (aligned with WK-CE + TS Excel)
$wk_ts_remarks_options = [
    'Hold',
    'Ignore',
    'Query',
    'Query - Mail sent',
    'Query Resolved',
    'Hold Released',
    'Chk mail',
    'Chk new ins',
    'Notification mail not rcvd',
    'New source',
    'New FP',
    'New source/FP',
    'Notification through mail',
    'New zip file',
    'Offline',
    'Editorial',
    'Revised File',
    'Reprocess',
    'Re-pagination',
    'Able to download',
    'Abstract file',
];
$wk_ts_status_options = ['Uploaded', 'Uploaded - Mail', 'Uploaded - FTP'];

// Canonical 10 TS workflow stages matching RTS_WK_TS_Input_20261216.xlsx
$wk_ts_all_stage_cols = [
    ['key' => 'download',       'label' => 'Download',        'count_col' => ''],
    ['key' => 'word_process',   'label' => 'Word Process',    'count_col' => 'word_cnt'],
    ['key' => 'images_process', 'label' => 'Images Process',  'count_col' => 'img_cnt'],
    ['key' => 'table_process',  'label' => 'Table Process',   'count_col' => 'tbl_cnt'],
    ['key' => 'idml',           'label' => 'IDML',            'count_col' => 'idml_cnt'],
    ['key' => 'paginator',      'label' => 'Paginator',       'count_col' => 'pag_cnt'],
    ['key' => 'qc',             'label' => 'QC',              'count_col' => 'qc_cnt'],
    ['key' => 'internal_crx_1', 'label' => 'Internal Crx. 1', 'count_col' => 'crx1_cnt'],
    ['key' => 'qc_crx_chk',     'label' => 'QC Crx. Chk',     'count_col' => 'qc_crx_cnt'],
    ['key' => 'internal_crx_2', 'label' => 'Internal Crx. 2', 'count_col' => 'crx2_cnt'],
];

if (!function_exists('wk_ts_calc_tat_days')) {
    function wk_ts_calc_tat_days($targetDate, $recDate, $revDate = '') {
        $base = trim((string)$revDate) !== '' ? trim((string)$revDate) : trim((string)$recDate);
        $tgt  = trim((string)$targetDate);
        if ($base === '' || $tgt === '') return '';
        $t1 = strtotime($base);
        $t2 = strtotime($tgt);
        if ($t1 === false || $t2 === false) return '';
        return (int)round(($t2 - $t1) / 86400);
    }
}

if (!function_exists('wk_ts_extract_journal_from_article')) {
    function wk_ts_extract_journal_from_article($articleId): string {
        $art = trim((string)$articleId);
        if ($art === '') return '';
        if (strpos($art, '_') !== false) {
            $part = trim(explode('_', $art, 2)[0]);
            if ($part !== '') return $part;
        }
        if (preg_match('/^([A-Za-z]+)/', $art, $m)) {
            return $m[1];
        }
        return '';
    }
}

if (!function_exists('wk_ts_fmt_date')) {
    function wk_ts_fmt_date($val): string {
        $v = trim((string)$val);
        if ($v === '') return '';
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $v, $m)) {
            return $m[3] . '-' . $m[2] . '-' . $m[1];
        }
        if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/', $v, $m)) {
            $a = (int)$m[1];
            $b = (int)$m[2];
            $y = (int)$m[3];
            if ($b > 12 && $a >= 1 && $a <= 12) {
                return sprintf('%02d-%02d-%04d', $b, $a, $y);
            }
            return sprintf('%02d-%02d-%04d', $a, $b, $y);
        }
        $ts = strtotime($v);
        return $ts ? date('d-m-Y', $ts) : $v;
    }
}

if (!function_exists('wk_ts_fmt_duration_hrs')) {
    function wk_ts_fmt_duration_hrs(int $sec): string {
        if ($sec < 0) $sec = 0;
        $hrs  = floor($sec / 3600);
        $mins = floor(($sec % 3600) / 60);
        return sprintf('%dh %02dm', $hrs, $mins);
    }
}

if (!function_exists('wk_ts_handle_note_upload')) {
    function wk_ts_handle_note_upload(array $file): string {
        if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            return '';
        }
        $uploadDir = __DIR__ . '/../../uploads/wk_ts_notes';
        if (!is_dir($uploadDir)) {
            @mkdir($uploadDir, 0775, true);
        }
        $orig = basename((string)($file['name'] ?? 'attachment'));
        $safe = preg_replace('/[^A-Za-z0-9._-]/', '_', $orig);
        $destName = time() . '_' . mt_rand(100, 999) . '_' . $safe;
        if (@move_uploaded_file($file['tmp_name'], $uploadDir . '/' . $destName)) {
            return $destName;
        }
        return '';
    }
}

if (!function_exists('wk_ts_note_href')) {
    function wk_ts_note_href(string $file): string {
        $f = ltrim(trim($file), '/');
        if ($f === '') return '';
        if (strpos($f, 'uploads/') === 0) {
            return '../' . $f;
        }
        return '../uploads/wk_ts_notes/' . $f;
    }
}

if (!function_exists('wk_ts_ensure_jobs_table')) {
    function wk_ts_ensure_jobs_table($mysqli) {
        if (!$mysqli || !($mysqli instanceof mysqli)) return;
        $mysqli->query("CREATE TABLE IF NOT EXISTS `wk_ts_jobs` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `wk_label` VARCHAR(30) NOT NULL DEFAULT '',
            `rec_date` VARCHAR(20) NOT NULL DEFAULT '',
            `rev_date` VARCHAR(20) NOT NULL DEFAULT '',
            `journal` VARCHAR(150) NOT NULL DEFAULT '',
            `article_id` VARCHAR(150) NOT NULL DEFAULT '',
            `wk_pe` VARCHAR(100) NOT NULL DEFAULT '',
            `remarks` VARCHAR(150) NOT NULL DEFAULT '',
            `notes` TEXT,
            `notes_file` VARCHAR(255) NOT NULL DEFAULT '',
            `input_pages` VARCHAR(30) NOT NULL DEFAULT '',
            `word_cnt` VARCHAR(30) NOT NULL DEFAULT '',
            `img_cnt` VARCHAR(30) NOT NULL DEFAULT '',
            `tbl_cnt` VARCHAR(30) NOT NULL DEFAULT '',
            `idml_cnt` VARCHAR(30) NOT NULL DEFAULT '',
            `pag_cnt` VARCHAR(30) NOT NULL DEFAULT '',
            `qc_cnt` VARCHAR(30) NOT NULL DEFAULT '',
            `crx1_cnt` VARCHAR(30) NOT NULL DEFAULT '',
            `qc_crx_cnt` VARCHAR(30) NOT NULL DEFAULT '',
            `crx2_cnt` VARCHAR(30) NOT NULL DEFAULT '',
            `status` VARCHAR(100) NOT NULL DEFAULT '',
            `uploaded_by` VARCHAR(150) NOT NULL DEFAULT '',
            `uploaded_dt` VARCHAR(20) NOT NULL DEFAULT '',
            `emp` VARCHAR(150) NOT NULL DEFAULT '',
            `time_info` VARCHAR(150) NOT NULL DEFAULT '',
            `stage_status` VARCHAR(50) NOT NULL DEFAULT 'Need to Assign',
            `stage_data` TEXT NULL,
            `is_query` TINYINT(1) NOT NULL DEFAULT 0,
            `is_uploaded` TINYINT(1) NOT NULL DEFAULT 0,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $cntChk = $mysqli->query("SELECT COUNT(*) AS cnt FROM `wk_ts_jobs`");
        if ($cntChk && ($cntRow = $cntChk->fetch_assoc()) && (int)$cntRow['cnt'] === 0) {
            $todayStr = date('Y-m-d');
            $seedStageData = json_encode([
                'download'     => ['user' => 'TPSC29', 'name' => 'X. Sarafin',  'status' => 'Completed',   'start_ts' => time() - 3600, 'end_ts' => time() - 2700, 'paused_sec' => 0, 'pause_start_ts' => '', 'is_paused' => false],
                'word_process' => ['user' => 'TPSC58', 'name' => 'K. Hemalatha','status' => 'In Progress', 'start_ts' => time() - 1800, 'end_ts' => '',            'paused_sec' => 0, 'pause_start_ts' => '', 'is_paused' => false],
            ]);
            $seedStmt = $mysqli->prepare("INSERT INTO `wk_ts_jobs`
                (`wk_label`, `rec_date`, `rev_date`, `journal`, `article_id`, `wk_pe`, `remarks`, `notes`, `input_pages`, `status`, `uploaded_by`, `uploaded_dt`, `emp`, `time_info`, `stage_status`, `stage_data`, `is_query`, `is_uploaded`)
                VALUES
                ('W36', ?, '', 'IJMY_AOP', 'IJMY_68_25', 'Kavita', 'New source', '', '35', '', '', '', 'K. Hemalatha (TPSC58)', '14/12/2026 St: 05:25 PM En: 6:15 PM', 'In Progress', ?, 0, 0),
                ('W36', ?, '', 'IJMY_AOP', 'IJMY_69_25', 'Kavita', 'Query', 'Mail', '35', '', '', '', '', '', 'Need to Assign', '{}', 0, 0)");
            if ($seedStmt) {
                $seedStmt->bind_param("sss", $todayStr, $seedStageData, $todayStr);
                $seedStmt->execute();
                $seedStmt->close();
            }
        }
    }
}

if (!function_exists('wk_ts_query_jobs')) {
    /**
     * Shared query helper for wk_ts_jobs across Process, Status, Queries, and Upload views.
     */
    function wk_ts_query_jobs($mysqli, array $baseWhere, array $filters, array $empMap = []): array {
        if (!$mysqli || !($mysqli instanceof mysqli)) return [];
        $where  = $baseWhere;
        $params = [];
        $types  = '';

        $search = trim((string)($filters['search'] ?? ''));
        if ($search !== '') {
            $like = '%' . $search . '%';
            $where[] = "(`journal` LIKE ? OR `article_id` LIKE ? OR `wk_pe` LIKE ? OR `wk_label` LIKE ?)";
            $params[] = $like; $params[] = $like; $params[] = $like; $params[] = $like;
            $types .= 'ssss';
        }
        $remarks = trim((string)($filters['remarks'] ?? ''));
        if ($remarks !== '') {
            $where[] = "`remarks` = ?";
            $params[] = $remarks;
            $types .= 's';
        }
        $emp = trim((string)(($filters['employee'] ?? '') !== '' ? $filters['employee'] : ($filters['emp'] ?? '')));
        if ($emp !== '') {
            $likeEmp = '%' . $emp . '%';
            $empName = $empMap[$emp] ?? $emp;
            $likeEmpName = '%' . $empName . '%';
            $where[] = "(`emp` LIKE ? OR `emp` LIKE ? OR `stage_data` LIKE ? OR `stage_data` LIKE ? OR `uploaded_by` LIKE ? OR `uploaded_by` LIKE ?)";
            $params[] = $likeEmp; $params[] = $likeEmpName;
            $params[] = $likeEmp; $params[] = $likeEmpName;
            $params[] = $likeEmp; $params[] = $likeEmpName;
            $types .= 'ssssss';
        }
        $fromDate = trim((string)($filters['from_date'] ?? ''));
        if ($fromDate !== '') {
            $where[] = "`rec_date` >= ?";
            $params[] = $fromDate;
            $types .= 's';
        }
        $toDate = trim((string)($filters['to_date'] ?? ''));
        if ($toDate !== '') {
            $where[] = "`rec_date` <= ?";
            $params[] = $toDate;
            $types .= 's';
        }

        $sql = "SELECT * FROM `wk_ts_jobs` WHERE " . implode(' AND ', $where) . " ORDER BY id DESC";
        $rows = [];
        $stmt = $mysqli->prepare($sql);
        if ($stmt) {
            if (!empty($params)) {
                $stmt->bind_param($types, ...$params);
            }
            $stmt->execute();
            $res = $stmt->get_result();
            if ($res) {
                while ($r = $res->fetch_assoc()) {
                    $rows[] = $r;
                }
            }
            $stmt->close();
        }
        return $rows;
    }
}

if (!function_exists('wk_ts_render_stage_badge_cell')) {
    /**
     * Render color-coded read-only stage status cell from stage_data JSON (used by Status & Upload views).
     */
    function wk_ts_render_stage_badge_cell(array $row, string $stageKey, bool $forceCompleted = false): string {
        $stageMap = !empty($row['stage_data']) ? json_decode($row['stage_data'], true) : [];
        if (!is_array($stageMap)) $stageMap = [];
        $stInfo = $stageMap[$stageKey] ?? null;

        $empName = '';
        $stLabel = 'Need to Assign';
        $startTs = 0;
        $endTs   = 0;
        $pausedSec = 0;

        if (is_array($stInfo) && !empty($stInfo['user'])) {
            $empName   = trim((string)(($stInfo['name'] ?? '') ?: $stInfo['user']));
            $stLabel   = trim((string)($stInfo['status'] ?? 'Need to Assign'));
            $startTs   = (int)($stInfo['start_ts'] ?? 0);
            $endTs     = (int)($stInfo['end_ts'] ?? 0);
            $pausedSec = (int)($stInfo['paused_sec'] ?? 0);
        } elseif ($stageKey === 'word_process' && !empty($row['emp'])) {
            $empName = trim((string)$row['emp']);
            $stLabel = trim((string)($row['stage_status'] ?? 'Need to Assign'));
        }

        if ($forceCompleted && $empName !== '' && $stLabel !== 'Completed') {
            $stLabel = 'Completed';
        }

        $isDone = ($stLabel === 'Completed');
        $isIp   = ($stLabel === 'In Progress' || $stLabel === 'In Process');
        $tdStyle = $isDone
            ? 'background-color:#198754 !important;color:#ffffff !important;'
            : ($isIp
                ? 'background-color:#fd7e14 !important;color:#000000 !important;'
                : ($empName !== ''
                    ? 'background-color:#e7f1ff !important;color:#000000 !important;'
                    : 'background-color:#0d6efd !important;color:#ffffff !important;'));

        $fallbackDate = '';
        if (!empty($row['time_info']) && preg_match('/(\d{2})\/(\d{2})\/(\d{4})/', $row['time_info'], $dm)) {
            $fallbackDate = $dm[1] . '-' . $dm[2] . '-' . $dm[3];
        } elseif (!empty($row['updated_at'])) {
            $fallbackDate = date('d-m-Y', strtotime($row['updated_at']));
        } elseif (!empty($row['rec_date'])) {
            $fallbackDate = date('d-m-Y', strtotime($row['rec_date']));
        }

        ob_start();
        echo '<td class="text-nowrap" style="' . $tdStyle . ' font-size: 11px; line-height: 1.3;">';
        if ($isDone) {
            $doneDate = ($endTs > 0) ? date('d-m-Y', $endTs) : $fallbackDate;
            echo '<div class="fw-bold">' . wk_ts_h($empName ?: 'Completed') . '</div>';
            if ($doneDate !== '') echo '<div style="font-size: 10px;">' . wk_ts_h($doneDate) . '</div>';
            if ($startTs > 0 && $endTs > 0) {
                $workedSec = max(0, $endTs - $startTs - $pausedSec);
                echo '<div style="font-size: 10.5px;">Total: ' . wk_ts_h(wk_ts_fmt_duration_hrs($workedSec)) . '</div>';
            } elseif ($stageKey === 'word_process' && !empty($row['time_info']) && preg_match('/St:\s*([0-9:]+\s*[AP]M)\s*En:\s*([0-9:]+\s*[AP]M)/i', $row['time_info'], $tm)) {
                $sParsed = strtotime($tm[1]);
                $eParsed = strtotime($tm[2]);
                if ($sParsed && $eParsed && $eParsed >= $sParsed) {
                    echo '<div style="font-size: 10.5px;">Total: ' . wk_ts_h(wk_ts_fmt_duration_hrs($eParsed - $sParsed)) . '</div>';
                }
            }
        } elseif ($isIp) {
            $ipDate = ($startTs > 0) ? date('d-m-Y', $startTs) : $fallbackDate;
            echo '<div class="fw-bold">' . wk_ts_h($empName ?: 'In Progress') . '</div>';
            if ($ipDate !== '') echo '<div style="font-size: 10px;">' . wk_ts_h($ipDate) . '</div>';
        } elseif ($empName !== '') {
            echo '<div class="fw-bold">' . wk_ts_h($empName) . '</div>';
        } else {
            echo '<div class="fw-semibold">Need to Assign</div>';
        }
        echo '</td>';
        return ob_get_clean();
    }
}

if (isset($mysqli) && $mysqli instanceof mysqli) {
    wk_ts_ensure_jobs_table($mysqli);
}
if (!empty($wk_ts_api_only)) {
    return;
}
?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css"/>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"/>
<style>
.wk-ts-subnav {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 6px 14px;
    margin-bottom: 14px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 8px;
    box-shadow: 0 2px 6px rgba(15, 23, 42, 0.04);
}
.wk-ts-brand {
    font-weight: 700;
    font-size: 0.95rem;
    color: #334155;
    display: flex;
    align-items: center;
    gap: 8px;
}
.wk-ts-nav-links {
    display: flex;
    align-items: center;
    gap: 6px;
    flex-wrap: wrap;
}
.wk-ts-nav-btn {
    font-size: 0.82rem;
    font-weight: 600;
    padding: 6px 12px;
    border-radius: 7px;
    color: #475569;
    text-decoration: none;
    border: 1px solid transparent;
    transition: all 0.15s ease;
    background: transparent;
}
.wk-ts-nav-btn:hover {
    background: #f1f5f9;
    color: #0f172a;
}
.wk-ts-nav-btn.active {
    background: #475569;
    color: #ffffff !important;
}
.wk-ts-header-bar {
    background: #6c757d;
    color: #ffffff !important;
    padding: 12px 18px;
    border-radius: 10px;
    margin-bottom: 16px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 10px;
}
html body .wk-ts-header-bar h4,
html body .wk-ts-header-bar h5 {
    margin: 0;
    font-size: 1.15rem;
    font-weight: 700;
    color: #ffffff !important;
}
html body .wk-ts-header-bar h4 i,
html body .wk-ts-header-bar h5 i {
    color: #ffffff !important;
}
.wk-kpi-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 14px 16px;
    box-shadow: 0 2px 6px rgba(15, 23, 42, 0.04);
    display: flex;
    align-items: center;
    gap: 12px;
    height: 100%;
}
.wk-kpi-icon {
    width: 42px;
    height: 42px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.1rem;
    flex-shrink: 0;
}
.wk-kpi-label {
    font-size: 0.75rem;
    font-weight: 600;
    color: #64748b;
    text-transform: uppercase;
    letter-spacing: 0.03em;
}
.wk-kpi-val {
    font-size: 1.45rem;
    font-weight: 700;
    color: #0f172a;
    line-height: 1.2;
}
.wk-table-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);
    overflow: hidden;
}
.wk-table thead th {
    background: #475569 !important;
    color: #ffffff !important;
    font-size: 0.74rem;
    font-weight: 600;
    text-transform: uppercase;
    white-space: nowrap;
    vertical-align: middle;
    text-align: center;
    padding: 8px 6px;
}
.wk-table tbody td {
    font-size: 0.78rem;
    vertical-align: middle;
    text-align: center;
    padding: 6px;
}
.wk-st-inprocess { background-color: #fd7e14 !important; color: #ffffff !important; font-weight: 600; }
.wk-st-completed { background-color: #198754 !important; color: #ffffff !important; font-weight: 600; }
.wk-st-pending   { background-color: #ffc107 !important; color: #212529 !important; font-weight: 600; }
.wk-st-need      { background-color: #0d6efd !important; color: #ffffff !important; font-weight: 600; }
</style>

<script>
function wkTsFilterTable(tableId, filterContainerId) {
    var table = document.getElementById(tableId);
    var box = document.getElementById(filterContainerId);
    if (!table || !box) return;
    var q = (box.querySelector('[data-filter="search"]')?.value || '').trim().toLowerCase();
    var selects = box.querySelectorAll('select[data-filter]');
    var fromDt = box.querySelector('[data-filter="from"]')?.value || '';
    var toDt = box.querySelector('[data-filter="to"]')?.value || '';

    var rows = table.querySelectorAll('tbody tr');
    rows.forEach(function (tr) {
        if (tr.dataset.summaryRow === '1') return;
        var text = (tr.textContent || '').toLowerCase();
        var ok = (!q || text.indexOf(q) !== -1);

        selects.forEach(function (sel) {
            var val = (sel.value || '').trim().toLowerCase();
            if (!val) return;
            var attrName = 'filter' + sel.dataset.filter.charAt(0).toUpperCase() + sel.dataset.filter.slice(1);
            var rowVal = (tr.dataset[attrName] || text).toLowerCase();
            if (rowVal.indexOf(val) === -1) ok = false;
        });

        if (ok && (fromDt || toDt)) {
            var rDate = tr.dataset.date || '';
            if (rDate) {
                if (fromDt && rDate < fromDt) ok = false;
                if (toDt && rDate > toDt) ok = false;
            }
        }
        tr.style.display = ok ? '' : 'none';
    });
}

function wkTsResetFilter(tableId, filterContainerId) {
    var box = document.getElementById(filterContainerId);
    if (box) {
        box.querySelectorAll('input, select').forEach(function (el) {
            if (el.tagName === 'SELECT') el.selectedIndex = 0;
            else if (el.type !== 'month') el.value = '';
        });
    }
    wkTsFilterTable(tableId, filterContainerId);
}

function wkTsExportCsv(tableId, filename) {
    var table = document.getElementById(tableId);
    if (!table) return;
    var rows = Array.from(table.querySelectorAll('tr')).filter(function (tr) {
        return tr.style.display !== 'none';
    });
    var csv = rows.map(function (tr) {
        return Array.from(tr.querySelectorAll('th, td')).filter(function (cell) {
            return !cell.classList.contains('no-export');
        }).map(function (cell) {
            var inp = cell.querySelector('input:not([type="hidden"]):not([type="file"]):not([type="checkbox"]):not([type="radio"]), select');
            var txt = inp ? (inp.tagName === 'SELECT' ? (inp.options[inp.selectedIndex]?.text || inp.value) : inp.value) : (cell.innerText || cell.textContent || '');
            txt = (txt || '').replace(/\s+/g, ' ').trim();
            if (inp && inp.type === 'date' && /^\d{4}-\d{2}-\d{2}$/.test(txt)) {
                txt = txt.replace(/^(\d{4})-(\d{2})-(\d{2})$/, '$3-$2-$1');
            }
            return '"' + txt.replace(/"/g, '""') + '"';
        }).join(',');
    }).join('\r\n');
    var blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    var a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = filename || 'wk_ts_export.csv';
    a.click();
}
</script>

<div class="container-fluid pt-2 pb-4">
    <?php if ($wk_ts_show_subnav): ?>
    <div class="wk-ts-subnav">
        <div class="wk-ts-brand">
            <span class="badge bg-dark">WK-TS</span>
            <span>Wolters Kluwer — Typesetting</span>
            <span class="badge <?= $wk_ts_role_badge_cls ?>"><?= wk_ts_h($wk_ts_role_badge) ?></span>
        </div>
        <div class="wk-ts-nav-links">
            <a href="wk_ts.php" class="wk-ts-nav-btn <?= $wk_ts_page === 'wk_ts.php' ? 'active' : '' ?>">
                <i class="fas fa-tachometer-alt me-1"></i> Dashboard
            </a>

            <div class="dropdown">
                <button class="wk-ts-nav-btn dropdown-toggle <?= $is_ts_jobs_active ? 'active' : '' ?>" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                    <i class="fas fa-briefcase me-1"></i> TS
                </button>
                <ul class="dropdown-menu shadow-sm">
                    <li><a class="dropdown-item <?= $wk_ts_page === 'wk_ts_summary.php' ? 'active' : '' ?>" href="wk_ts_summary.php"><i class="fas fa-chart-pie me-2"></i>TS Summary</a></li>
                    <li><a class="dropdown-item <?= $wk_ts_page === 'wk_ts_process.php' ? 'active' : '' ?>" href="wk_ts_process.php"><i class="fas fa-tasks me-2"></i>TS Process (Job Entry &amp; Assign)</a></li>
                    <li><a class="dropdown-item <?= $wk_ts_page === 'wk_ts_status.php' ? 'active' : '' ?>" href="wk_ts_status.php"><i class="fas fa-palette me-2"></i>TS Job Status</a></li>
                    <li><a class="dropdown-item <?= $wk_ts_page === 'wk_ts_queries.php' ? 'active' : '' ?>" href="wk_ts_queries.php"><i class="fas fa-question-circle me-2"></i>TS Queries</a></li>
                    <li><a class="dropdown-item <?= $wk_ts_page === 'wk_ts_upload.php' ? 'active' : '' ?>" href="wk_ts_upload.php"><i class="fas fa-cloud-upload-alt me-2"></i>TS Upload</a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item <?= $wk_ts_page === 'wk_ts_notifications.php' ? 'active' : '' ?>" href="wk_ts_notifications.php"><i class="fas fa-bell me-2"></i>TS Notification</a></li>
                </ul>
            </div>

            <div class="dropdown">
                <button class="wk-ts-nav-btn dropdown-toggle <?= $is_ts_reports_active ? 'active' : '' ?>" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                    <i class="fas fa-file-alt me-1"></i> Reports
                </button>
                <ul class="dropdown-menu shadow-sm">
                    <li><a class="dropdown-item <?= $wk_ts_page === 'wk_ts_client_report.php' ? 'active' : '' ?>" href="wk_ts_client_report.php"><i class="fas fa-chart-line me-2"></i>Client Report</a></li>
                    <li><a class="dropdown-item <?= $wk_ts_page === 'wk_ts_team_summary.php' ? 'active' : '' ?>" href="wk_ts_team_summary.php"><i class="fas fa-users me-2"></i>Team Summary</a></li>
                    <li><a class="dropdown-item <?= $wk_ts_page === 'wk_ts_production_report.php' ? 'active' : '' ?>" href="wk_ts_production_report.php"><i class="fas fa-chart-bar me-2"></i>Production Report</a></li>
                    <li><a class="dropdown-item <?= $wk_ts_page === 'wk_ts_meeting_report.php' ? 'active' : '' ?>" href="wk_ts_meeting_report.php"><i class="fas fa-handshake me-2"></i>Meeting Report</a></li>
                    <li><a class="dropdown-item <?= $wk_ts_page === 'wk_ts_error_log.php' ? 'active' : '' ?>" href="wk_ts_error_log.php"><i class="fas fa-exclamation-triangle me-2"></i>Error Log</a></li>
                    <?php if ($wk_ts_can_invoice): ?>
                    <li><a class="dropdown-item <?= $wk_ts_page === 'wk_ts_invoice.php' ? 'active' : '' ?>" href="wk_ts_invoice.php"><i class="fas fa-file-invoice-dollar me-2"></i>TS Invoice</a></li>
                    <?php endif; ?>
                    <li><a class="dropdown-item <?= $wk_ts_page === 'wk_ts_tat_report.php' ? 'active' : '' ?>" href="wk_ts_tat_report.php"><i class="fas fa-clock me-2"></i>TS TAT Report</a></li>
                </ul>
            </div>
        </div>
    </div>
    <?php endif; ?>
