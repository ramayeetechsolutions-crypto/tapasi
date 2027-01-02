<?php
date_default_timezone_set('Asia/Kolkata');
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

if (!isset($_SESSION['uid'])) {
    header("Location: ../index.php");
    exit;
}

require 'db.php';
$mysqli->query("SET time_zone = '+05:30'");

if (!function_exists('h')) {
    function h($s) {
        return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    }
}

// Ensure wk_jats_jobs table exists (isolated table for WK JATS Process)
$mysqli->query("CREATE TABLE IF NOT EXISTS `wk_jats_jobs` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `rec_date` DATE DEFAULT NULL,
    `journal_name` VARCHAR(255) DEFAULT NULL,
    `year_volume_issue` VARCHAR(100) DEFAULT NULL,
    `pubcode` VARCHAR(100) DEFAULT NULL,
    `issn` VARCHAR(100) DEFAULT NULL,
    `pages` INT(11) NOT NULL DEFAULT 0,
    `path` TEXT DEFAULT NULL,
    `image_path` TEXT DEFAULT NULL,
    `pes` VARCHAR(150) DEFAULT NULL,
    `mail_reference` TEXT DEFAULT NULL,
    `status` VARCHAR(100) DEFAULT 'Need to Assign',
    `published_date` VARCHAR(150) DEFAULT NULL,
    `process_type` VARCHAR(100) DEFAULT 'JATS',
    `image_user` VARCHAR(255) DEFAULT NULL,
    `xml_medium_user` VARCHAR(255) DEFAULT NULL,
    `xml_complex_user` VARCHAR(255) DEFAULT NULL,
    `xml_qc_user` VARCHAR(255) DEFAULT NULL,
    `ocr_user` VARCHAR(255) DEFAULT NULL,
    `ocr_qc_user` VARCHAR(255) DEFAULT NULL,
    `doaj_user` VARCHAR(255) DEFAULT NULL,
    `doaj_qc_user` VARCHAR(255) DEFAULT NULL,
    `eq_permalink_user` VARCHAR(255) DEFAULT NULL,
    `reference_user` VARCHAR(255) DEFAULT NULL,
    `content_user` VARCHAR(255) DEFAULT NULL,
    `qc_user` VARCHAR(255) DEFAULT NULL,
    `des_date` DATE DEFAULT NULL,
    `tat` VARCHAR(50) DEFAULT NULL,
    `billed` VARCHAR(50) DEFAULT NULL,
    `created_by` VARCHAR(50) DEFAULT NULL,
    `pubcode_id` INT(11) DEFAULT NULL,
    `is_deleted` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_pubcode_id` (`pubcode_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Ensure pubcode_id, is_deleted, image_path & SSR stage columns exist on existing wk_jats_jobs table
foreach ([
    'pubcode_id'       => 'INT(11) DEFAULT NULL',
    'is_deleted'       => 'TINYINT(1) NOT NULL DEFAULT 0',
    'image_path'       => 'TEXT DEFAULT NULL',
    'xml_medium_user'  => 'VARCHAR(255) DEFAULT NULL',
    'xml_complex_user' => 'VARCHAR(255) DEFAULT NULL',
    'xml_qc_user'      => 'VARCHAR(255) DEFAULT NULL',
    'ocr_user'         => 'VARCHAR(255) DEFAULT NULL',
    'ocr_qc_user'      => 'VARCHAR(255) DEFAULT NULL',
    'doaj_user'        => 'VARCHAR(255) DEFAULT NULL',
    'doaj_qc_user'     => 'VARCHAR(255) DEFAULT NULL',
] as $_col => $_def) {
    $_chk_col = $mysqli->query("SHOW COLUMNS FROM `wk_jats_jobs` LIKE '$_col'");
    if ($_chk_col && $_chk_col->num_rows === 0) {
        $mysqli->query("ALTER TABLE `wk_jats_jobs` ADD COLUMN `$_col` $_def");
    }
}
$_chk_idx = $mysqli->query("SHOW INDEX FROM `wk_jats_jobs` WHERE Key_name = 'uniq_pubcode_id'");
if ($_chk_idx && $_chk_idx->num_rows === 0) {
    @$mysqli->query("ALTER TABLE `wk_jats_jobs` ADD UNIQUE KEY `uniq_pubcode_id` (`pubcode_id`)");
}

// Ensure wk_aop_jobs table exists (isolated table for AOP Process)
$mysqli->query("CREATE TABLE IF NOT EXISTS `wk_aop_jobs` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `rec_date` DATE DEFAULT NULL,
    `journal_name` VARCHAR(255) DEFAULT NULL,
    `article_name` VARCHAR(255) DEFAULT NULL,
    `pubcode` VARCHAR(100) DEFAULT NULL,
    `issn` VARCHAR(100) DEFAULT NULL,
    `pages` INT(11) NOT NULL DEFAULT 0,
    `path` TEXT DEFAULT NULL,
    `pes` VARCHAR(150) DEFAULT NULL,
    `mail_reference` TEXT DEFAULT NULL,
    `status` VARCHAR(100) DEFAULT 'Need to Assign',
    `published_date` VARCHAR(150) DEFAULT NULL,
    `process_type` VARCHAR(100) DEFAULT 'Till Abstract',
    `image_path` TEXT DEFAULT NULL,
    `image_user` VARCHAR(255) DEFAULT NULL,
    `aop_user` VARCHAR(255) DEFAULT NULL,
    `aop_qc_user` VARCHAR(255) DEFAULT NULL,
    `des_date` DATE DEFAULT NULL,
    `tat` VARCHAR(50) DEFAULT NULL,
    `billed` VARCHAR(50) DEFAULT NULL,
    `created_by` VARCHAR(50) DEFAULT NULL,
    `is_deleted` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// AOP Sample Excel Download
if (isset($_GET['action']) && $_GET['action'] === 'aop_download_sample') {
    header("Content-Type: application/vnd.ms-excel; charset=utf-8");
    header("Content-Disposition: attachment; filename=\"Sample_WK_AOP_Process_Import.xls\"");
    header("Pragma: no-cache");
    header("Expires: 0");

    echo '<html xmlns:x="urn:schemas-microsoft-com:office:excel"><head><meta http-equiv="content-type" content="text/plain; charset=UTF-8"/></head><body>';
    echo '<table border="1" style="font-family: Calibri, sans-serif; font-size: 11pt;">';
    echo '<tr style="background-color: #bcbcbc; font-weight: bold; text-align: center;">';
    $aopSampleHeaders = [
        'Rec. Date', 'Journal', 'Article Name', 'Pubcode', 'ISSN', 'Pages',
        'Input Path', "PE's", 'Mail Reference', 'Status', 'Published Date', 'Process',
        'Image Path', 'Image', 'AOP', 'AOP QC', 'Des. Date', 'TAT', 'Billed'
    ];
    foreach ($aopSampleHeaders as $sh) {
        echo '<th>' . h($sh) . '</th>';
    }
    echo '</tr><tr style="text-align: center;">';
    echo '<td>' . date('Y-m-d') . '</td><td>Heart India</td><td>2026_14_03</td><td>HTIN</td><td>2321-449X</td><td>12</td>';
    echo '<td>/path/to/input</td><td>Pallavi</td><td>HTIN_AOP_Ref</td><td>Need to Assign</td><td>26th November 2026</td><td>Full Text</td>';
    echo '<td>/path/to/images</td><td></td><td></td><td></td><td>' . date('Y-m-d') . '</td><td>1</td><td></td>';
    echo '</tr></table></body></html>';
    exit;
}

// Sample Excel Download
if (isset($_GET['action']) && $_GET['action'] === 'download_sample') {
    header("Content-Type: application/vnd.ms-excel; charset=utf-8");
    header("Content-Disposition: attachment; filename=\"Sample_WK_JATS_Process_Import.xls\"");
    header("Pragma: no-cache");
    header("Expires: 0");

    echo '<html xmlns:x="urn:schemas-microsoft-com:office:excel"><head><meta http-equiv="content-type" content="text/plain; charset=UTF-8"/></head><body>';
    echo '<table border="1" style="font-family: Calibri, sans-serif; font-size: 11pt;">';
    echo '<tr style="background-color: #bcbcbc; font-weight: bold; text-align: center;">';
    $sampleHeaders = [
        'Rec. Date', 'Journal', 'Year_Volume_Issue', 'Pubcode', 'ISSN', 'Pages',
        'Path', "PE's", 'Mail Reference', 'Status', 'Published Date', 'Process',
        'Image', 'EQ/Permalink', 'Reference', 'Content', 'QC', 'Des. Date', 'TAT', 'Billed'
    ];
    foreach ($sampleHeaders as $sh) {
        echo '<th>' . h($sh) . '</th>';
    }
    echo '</tr><tr style="text-align: center;">';
    echo '<td>' . date('Y-m-d') . '</td><td>AYUHOM</td><td>2026_13_02</td><td>AYUH</td><td>2349-2422</td><td>56</td>';
    echo '<td>/path/to/files</td><td>Pallavi</td><td>AYUH_Apr_Jun_26</td><td>Uploaded</td><td>26th November 2026</td><td>JATS</td>';
    echo '<td></td><td></td><td></td><td></td><td></td><td>' . date('Y-m-d') . '</td><td>1</td><td></td>';
    echo '</tr></table></body></html>';
    exit;
}

// Current user & TL permission
$current_user = $_SESSION['username'] ?? '';
$can_assign = true;
if ($current_user !== '') {
    $st_u = $mysqli->prepare("SELECT user_role_id, employee_name FROM employee_master WHERE employee_username = ? LIMIT 1");
    if ($st_u) {
        $st_u->bind_param("s", $current_user);
        $st_u->execute();
        if ($ur = $st_u->get_result()->fetch_assoc()) {
            $role_id = (int)($ur['user_role_id'] ?? 0);
            if ($role_id > 0 && !in_array($role_id, [1, 2, 3, 11], true)) {
                $can_assign = false;
            }
        }
        $st_u->close();
    }
}

// Fetch all employees for username -> name lookup
$emp_lookup = [];
$er_all = $mysqli->query("SELECT employee_username, employee_name FROM employee_master");
if ($er_all) {
    while ($r = $er_all->fetch_assoc()) {
        $u = trim((string)$r['employee_username']);
        $n = trim((string)$r['employee_name']);
        if ($u !== '') {
            $emp_lookup[$u] = $n;
        }
    }
}

// Fetch XML Team Members (team_id = 3) for Assign TM dropdowns
$emp_list = [];
$er = $mysqli->query("SELECT employee_username, employee_name FROM employee_master WHERE team_id = 3 ORDER BY employee_name ASC");
if ($er) {
    while ($r = $er->fetch_assoc()) {
        $u = trim((string)$r['employee_username']);
        $n = trim((string)$r['employee_name']);
        if ($u !== '') {
            $emp_list[] = ['username' => $u, 'name' => $n];
        }
    }
}

function formatShortDate($d) {
    $d = trim((string)$d);
    if ($d === '' || $d === '0000-00-00') return '—';
    $ts = strtotime($d);
    return $ts ? date('d-M-Y', $ts) : h($d);
}

function parseFlexDate($val) {
    $val = trim((string)$val);
    if ($val === '' || $val === '0000-00-00' || $val === '-') return null;
    if (is_numeric($val) && (float)$val > 25000 && (float)$val < 70000) {
        // Excel serial date
        $ts = ((int)$val - 25569) * 86400;
        return gmdate('Y-m-d', $ts);
    }
    $ts = strtotime(str_replace('/', '-', $val));
    return $ts ? date('Y-m-d', $ts) : null;
}

function getStageBadgeClass($val) {
    $v = trim((string)$val);
    if (strcasecmp($v, 'N/A') === 0 || strcasecmp($v, 'NA') === 0) return 'text-muted';
    if ($v === '' || $v === '-') return 'bg-primary text-white fw-bold';
    $tokens = array_values(array_filter(array_map('trim', explode(',', $v)), fn($t) => $t !== '' && $t !== '-'));
    if (empty($tokens)) return 'bg-primary text-white fw-bold';
    $any_started = false;
    foreach ($tokens as $tok) {
        if (strpos($tok, '/') !== false) {
            $any_started = true;
        }
    }
    if (!$any_started) {
        foreach ($tokens as $tok) {
            $low = strtolower($tok);
            if (strpos($tok, '✓') === false && strpos($low, 'done') === false && strpos($low, 'completed') === false) {
                return 'bg-cell-preassigned';
            }
        }
    }
    foreach ($tokens as $tok) {
        $low = strtolower($tok);
        if (strpos($tok, '✓') === false && strpos($low, 'done') === false && strpos($low, 'completed') === false) {
            return 'bg-cell-assigned';
        }
    }
    return 'bg-cell-completed';
}

function areAllWkStagesCompleted($row) {
    $stageCols = [
        'image_user', 'xml_medium_user', 'xml_complex_user', 'xml_qc_user',
        'ocr_user', 'ocr_qc_user', 'doaj_user', 'doaj_qc_user'
    ];
    $hasValid = false;
    foreach ($stageCols as $col) {
        $v = trim((string)($row[$col] ?? ''));
        if (strcasecmp($v, 'N/A') === 0 || strcasecmp($v, 'NA') === 0) {
            continue;
        }
        if ($v === '' || $v === '-') {
            return false;
        }
        $hasValid = true;
        $tokens = array_values(array_filter(array_map('trim', explode(',', $v)), fn($t) => $t !== '' && $t !== '-'));
        if (empty($tokens)) return false;
        foreach ($tokens as $tok) {
            $low = strtolower($tok);
            if (strpos($tok, '✓') === false && strpos($low, 'done') === false && strpos($low, 'completed') === false) {
                return false;
            }
        }
    }
    return $hasValid;
}

function areAllAopStagesCompleted($row) {
    $stageCols = ['image_user', 'aop_user', 'aop_qc_user'];
    $hasValid = false;
    foreach ($stageCols as $col) {
        $v = trim((string)($row[$col] ?? ''));
        if (strcasecmp($v, 'N/A') === 0 || strcasecmp($v, 'NA') === 0) {
            continue;
        }
        if ($v === '' || $v === '-') {
            return false;
        }
        $hasValid = true;
        $tokens = array_values(array_filter(array_map('trim', explode(',', $v)), fn($t) => $t !== '' && $t !== '-'));
        if (empty($tokens)) return false;
        foreach ($tokens as $tok) {
            $low = strtolower($tok);
            if (strpos($tok, '✓') === false && strpos($low, 'done') === false && strpos($low, 'completed') === false) {
                return false;
            }
        }
    }
    return $hasValid;
}

function calcWkTatDays($rec_date, $des_date) {
    $r = trim((string)$rec_date);
    $d = trim((string)$des_date);
    if ($r === '' || $r === '0000-00-00' || $d === '' || $d === '0000-00-00') return '—';
    try {
        $start_dt = new DateTime($r);
        $end_dt   = new DateTime($d);
    } catch (Exception $e) {
        return '—';
    }
    if ($end_dt < $start_dt) return '0 days';
    if ($start_dt == $end_dt) return '0 days';

    // Annual fixed-date & floating Government Holidays (matching xml_weekly_report.php)
    $annual_map = array_flip(['01-01', '01-15', '01-16', '01-26', '05-01', '08-15', '10-02']);
    $floating_map = array_flip([
        '2026-10-19', '2026-11-07', '2026-11-08',
        '2027-10-09', '2027-10-29', '2027-10-30',
        '2028-09-28', '2028-10-17',
        '2029-10-16', '2029-11-05',
        '2030-10-06', '2030-10-26',
    ]);

    $days = 0;
    $cur = clone $start_dt;
    $cur->modify('+1 day'); // Despatched Date - Received Date (exclusive of start date)
    while ($cur <= $end_dt) {
        $dow = (int)$cur->format('w'); // 0 = Sunday
        $ymd = $cur->format('Y-m-d');
        $md  = $cur->format('m-d');
        if ($dow !== 0 && !isset($annual_map[$md]) && !isset($floating_map[$ymd])) {
            $days++;
        }
        $cur->modify('+1 day');
    }
    return $days . ($days === 1 ? ' day' : ' days');
}

function renderStageVal($val) {
    global $emp_lookup;
    $v = trim((string)$val);
    if (strcasecmp($v, 'N/A') === 0 || strcasecmp($v, 'NA') === 0) return 'N/A';
    if ($v === '' || $v === '-') return 'Assign';
    $tokens = array_values(array_filter(array_map('trim', explode(',', $v)), fn($t) => $t !== ''));
    $any_started = false;
    $mapped = [];
    foreach ($tokens as $tok) {
        $low = strtolower($tok);
        if (strpos($tok, '/') !== false || strpos($tok, '✓') !== false || strpos($low, 'done') !== false || strpos($low, 'completed') !== false) {
            $any_started = true;
        }
        $parts = preg_split('/[\/\s]+/', $tok);
        $possible_username = $parts[0] ?? '';
        if ($possible_username !== '' && isset($emp_lookup[$possible_username])) {
            $name = $emp_lookup[$possible_username];
            $tok = preg_replace('/^' . preg_quote($possible_username, '/') . '/', $name, $tok, 1);
        }
        $mapped[] = h($tok);
    }
    if (!$any_started && !empty($mapped)) {
        return 'Assigned to ' . implode(' / ', $mapped);
    }
    return implode(' / ', $mapped);
}

// =========================================================================
// HANDLE POST ACTIONS (Add, Edit, Delete, Assign TM, Import Excel JSON)
// =========================================================================
$flash_msg = trim($_GET['msg'] ?? '');
$flash_type = trim($_GET['type'] ?? 'info');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['action'] ?? '';

    if ($act === 'save_job') {
        $id                = (int)($_POST['id'] ?? 0);
        $rec_date          = parseFlexDate($_POST['rec_date'] ?? '') ?: date('Y-m-d');
        $journal_name      = trim($_POST['journal_name'] ?? '');
        $year_volume_issue = trim($_POST['year_volume_issue'] ?? '');
        $pubcode           = trim($_POST['pubcode'] ?? '');
        $issn              = trim($_POST['issn'] ?? '');
        $pages             = (int)($_POST['pages'] ?? 0);
        $path              = trim($_POST['path'] ?? '');
        $image_path        = trim($_POST['image_path'] ?? '');
        $pes               = trim($_POST['pes'] ?? '');
        $mail_reference    = trim($_POST['mail_reference'] ?? '');
        $status            = trim($_POST['status'] ?? 'Need to Assign');
        $published_date    = trim($_POST['published_date'] ?? '');
        $process_type      = trim($_POST['process_type'] ?? 'JATS');
        $des_date          = parseFlexDate($_POST['des_date'] ?? '');
        $tat               = trim($_POST['tat'] ?? '');
        $billed            = trim($_POST['billed'] ?? '');

        if ($id > 0) {
            $st = $mysqli->prepare("UPDATE wk_jats_jobs SET rec_date=?, journal_name=?, year_volume_issue=?, pubcode=?, issn=?, pages=?, path=?, image_path=?, pes=?, mail_reference=?, status=?, published_date=?, process_type=?, des_date=?, tat=?, billed=? WHERE id=?");
            $st->bind_param("sssssissssssssssi", $rec_date, $journal_name, $year_volume_issue, $pubcode, $issn, $pages, $path, $image_path, $pes, $mail_reference, $status, $published_date, $process_type, $des_date, $tat, $billed, $id);
            $st->execute();
            $st->close();
            header("Location: wk_jats_process.php?msg=" . urlencode("SSR job updated successfully.") . "&type=success");
            exit;
        } else {
            $st = $mysqli->prepare("INSERT INTO wk_jats_jobs (rec_date, journal_name, year_volume_issue, pubcode, issn, pages, path, image_path, pes, mail_reference, status, published_date, process_type, des_date, tat, billed, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $st->bind_param("sssssisssssssssss", $rec_date, $journal_name, $year_volume_issue, $pubcode, $issn, $pages, $path, $image_path, $pes, $mail_reference, $status, $published_date, $process_type, $des_date, $tat, $billed, $current_user);
            $st->execute();
            $st->close();
            header("Location: wk_jats_process.php?msg=" . urlencode("New SSR job added successfully.") . "&type=success");
            exit;
        }
    }

    if ($act === 'delete_job') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $st = $mysqli->prepare("UPDATE wk_jats_jobs SET is_deleted = 1 WHERE id = ?");
            $st->bind_param("i", $id);
            $st->execute();
            $st->close();
        }
        header("Location: wk_jats_process.php?msg=" . urlencode("Job deleted successfully.") . "&type=warning");
        exit;
    }

    if ($act === 'assign_tm') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            // Fetch existing row to preserve existing date / checkmark tokens for unchanged TMs
            $cur_row = [];
            $st_cur = $mysqli->prepare("SELECT image_user, xml_medium_user, xml_complex_user, xml_qc_user, ocr_user, ocr_qc_user, doaj_user, doaj_qc_user, status FROM wk_jats_jobs WHERE id = ? LIMIT 1");
            if ($st_cur) {
                $st_cur->bind_param("i", $id);
                $st_cur->execute();
                $cur_row = $st_cur->get_result()->fetch_assoc() ?: [];
                $st_cur->close();
            }

            $today_dm = date('d-m');
            $resolveField = function($postKey, $existingVal) use ($today_dm) {
                $raw = $_POST[$postKey] ?? [];
                if (!is_array($raw)) {
                    return trim((string)$raw);
                }
                $vals = array_values(array_filter(array_map('trim', $raw), fn($v) => $v !== ''));
                if (empty($vals)) return '';
                if (in_array('N/A', $vals, true) || in_array('NA', $vals, true)) return 'N/A';

                // Map existing tokens by username/first-part so already-assigned dates/checkmarks are preserved
                $existingMap = [];
                foreach (explode(',', (string)$existingVal) as $tok) {
                    $tok = trim($tok);
                    if ($tok === '' || $tok === '-' || strcasecmp($tok, 'N/A') === 0) continue;
                    $first = trim(explode('/', $tok)[0]);
                    if ($first !== '') $existingMap[strtolower($first)] = $tok;
                }

                $out = [];
                foreach ($vals as $u) {
                    $key = strtolower($u);
                    if (isset($existingMap[$key])) {
                        $out[] = $existingMap[$key];
                    } else {
                        $out[] = $u;
                    }
                }
                return implode(', ', $out);
            };

            $image_user       = $resolveField('image_user', $cur_row['image_user'] ?? '');
            $xml_medium_user  = $resolveField('xml_medium_user', $cur_row['xml_medium_user'] ?? '');
            $xml_complex_user = $resolveField('xml_complex_user', $cur_row['xml_complex_user'] ?? '');
            $xml_qc_user      = $resolveField('xml_qc_user', $cur_row['xml_qc_user'] ?? '');
            $ocr_user         = $resolveField('ocr_user', $cur_row['ocr_user'] ?? '');
            $ocr_qc_user      = $resolveField('ocr_qc_user', $cur_row['ocr_qc_user'] ?? '');
            $doaj_user        = $resolveField('doaj_user', $cur_row['doaj_user'] ?? '');
            $doaj_qc_user     = $resolveField('doaj_qc_user', $cur_row['doaj_qc_user'] ?? '');

            $hasAnyAssigned = false;
            foreach ([$image_user, $xml_medium_user, $xml_complex_user, $xml_qc_user, $ocr_user, $ocr_qc_user, $doaj_user, $doaj_qc_user] as $sv) {
                if ($sv !== '' && strcasecmp($sv, 'N/A') !== 0) {
                    $hasAnyAssigned = true;
                    break;
                }
            }

            $allDoneSsrAssign = areAllWkStagesCompleted([
                'image_user'       => $image_user,
                'xml_medium_user'  => $xml_medium_user,
                'xml_complex_user' => $xml_complex_user,
                'xml_qc_user'      => $xml_qc_user,
                'ocr_user'         => $ocr_user,
                'ocr_qc_user'      => $ocr_qc_user,
                'doaj_user'        => $doaj_user,
                'doaj_qc_user'     => $doaj_qc_user,
            ]);

            $curStatus = trim((string)($cur_row['status'] ?? ''));
            if ($allDoneSsrAssign) {
                $st = $mysqli->prepare("UPDATE wk_jats_jobs SET image_user=?, xml_medium_user=?, xml_complex_user=?, xml_qc_user=?, ocr_user=?, ocr_qc_user=?, doaj_user=?, doaj_qc_user=?, status='Completed', des_date=COALESCE(des_date, CURDATE()) WHERE id=?");
                $st->bind_param("ssssssssi", $image_user, $xml_medium_user, $xml_complex_user, $xml_qc_user, $ocr_user, $ocr_qc_user, $doaj_user, $doaj_qc_user, $id);
            } elseif ($hasAnyAssigned && ($curStatus === '' || strcasecmp($curStatus, 'Need to Assign') === 0)) {
                $st = $mysqli->prepare("UPDATE wk_jats_jobs SET image_user=?, xml_medium_user=?, xml_complex_user=?, xml_qc_user=?, ocr_user=?, ocr_qc_user=?, doaj_user=?, doaj_qc_user=?, status='In Progress' WHERE id=?");
                $st->bind_param("ssssssssi", $image_user, $xml_medium_user, $xml_complex_user, $xml_qc_user, $ocr_user, $ocr_qc_user, $doaj_user, $doaj_qc_user, $id);
            } else {
                $st = $mysqli->prepare("UPDATE wk_jats_jobs SET image_user=?, xml_medium_user=?, xml_complex_user=?, xml_qc_user=?, ocr_user=?, ocr_qc_user=?, doaj_user=?, doaj_qc_user=? WHERE id=?");
                $st->bind_param("ssssssssi", $image_user, $xml_medium_user, $xml_complex_user, $xml_qc_user, $ocr_user, $ocr_qc_user, $doaj_user, $doaj_qc_user, $id);
            }
            $st->execute();
            $st->close();
        }
        header("Location: wk_jats_process.php?msg=" . urlencode("Team members assigned successfully.") . "&type=success");
        exit;
    }

    if ($act === 'import_excel_json') {
        $raw_json = $_POST['rows_json'] ?? '[]';
        $rows = json_decode($raw_json, true);
        $imported = 0;
        if (is_array($rows) && count($rows) > 1) {
            $st = $mysqli->prepare("INSERT INTO wk_jats_jobs (rec_date, journal_name, year_volume_issue, pubcode, issn, pages, path, pes, mail_reference, status, published_date, process_type, image_user, eq_permalink_user, reference_user, content_user, qc_user, des_date, tat, billed, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            foreach ($rows as $idx => $r) {
                if ($idx === 0) continue; // Skip header row
                $journal = trim((string)($r[1] ?? ''));
                $pubcode = trim((string)($r[3] ?? ''));
                if ($journal === '' && $pubcode === '') continue;

                $rec_dt  = parseFlexDate($r[0] ?? '') ?: date('Y-m-d');
                $yvi     = trim((string)($r[2] ?? ''));
                $issn    = trim((string)($r[4] ?? ''));
                $pages   = (int)($r[5] ?? 0);
                $path    = trim((string)($r[6] ?? ''));
                $pes     = trim((string)($r[7] ?? ''));
                $mailref = trim((string)($r[8] ?? ''));
                $status  = trim((string)($r[9] ?? '')) ?: 'Need to Assign';
                $pubdt   = trim((string)($r[10] ?? ''));
                $proc    = trim((string)($r[11] ?? '')) ?: 'JATS';
                $img_u   = trim((string)($r[12] ?? ''));
                $eq_u    = trim((string)($r[13] ?? ''));
                $ref_u   = trim((string)($r[14] ?? ''));
                $cnt_u   = trim((string)($r[15] ?? ''));
                $qc_u    = trim((string)($r[16] ?? ''));
                $des_dt  = parseFlexDate($r[17] ?? '');
                $tat     = trim((string)($r[18] ?? ''));
                $billed  = trim((string)($r[19] ?? ''));

                $st->bind_param("sssssisssssssssssssss", $rec_dt, $journal, $yvi, $pubcode, $issn, $pages, $path, $pes, $mailref, $status, $pubdt, $proc, $img_u, $eq_u, $ref_u, $cnt_u, $qc_u, $des_dt, $tat, $billed, $current_user);
                if ($st->execute()) {
                    $imported++;
                }
            }
            $st->close();
        }
        header("Location: wk_jats_process.php?msg=" . urlencode("Imported {$imported} WK JATS job(s) successfully.") . "&type=success");
        exit;
    }

    // =====================================================================
    // AOP PROCESS POST ACTIONS (Isolated from SSR)
    // =====================================================================
    if ($act === 'aop_save_job') {
        $id             = (int)($_POST['id'] ?? 0);
        $rec_date       = parseFlexDate($_POST['rec_date'] ?? '') ?: date('Y-m-d');
        $journal_name   = trim($_POST['journal_name'] ?? '');
        $article_name   = trim($_POST['article_name'] ?? '');
        $pubcode        = trim($_POST['pubcode'] ?? '');
        $issn           = trim($_POST['issn'] ?? '');
        $pages          = (int)($_POST['pages'] ?? 0);
        $path           = trim($_POST['path'] ?? '');
        $pes            = trim($_POST['pes'] ?? '');
        $mail_reference = trim($_POST['mail_reference'] ?? '');
        $status         = trim($_POST['status'] ?? 'Need to Assign');
        $published_date = trim($_POST['published_date'] ?? '');
        $process_type   = trim($_POST['process_type'] ?? 'Till Abstract');
        $image_path     = trim($_POST['image_path'] ?? '');
        $des_date       = parseFlexDate($_POST['des_date'] ?? '');
        $tat            = trim($_POST['tat'] ?? '');
        $billed         = trim($_POST['billed'] ?? '');

        if ($id > 0) {
            $st = $mysqli->prepare("UPDATE wk_aop_jobs SET rec_date=?, journal_name=?, article_name=?, pubcode=?, issn=?, pages=?, path=?, pes=?, mail_reference=?, status=?, published_date=?, process_type=?, image_path=?, des_date=?, tat=?, billed=? WHERE id=?");
            $st->bind_param("sssssissssssssssi", $rec_date, $journal_name, $article_name, $pubcode, $issn, $pages, $path, $pes, $mail_reference, $status, $published_date, $process_type, $image_path, $des_date, $tat, $billed, $id);
            $st->execute();
            $st->close();
            header("Location: wk_jats_process.php?tab=aop&msg=" . urlencode("AOP job updated successfully.") . "&type=success");
            exit;
        } else {
            $st = $mysqli->prepare("INSERT INTO wk_aop_jobs (rec_date, journal_name, article_name, pubcode, issn, pages, path, pes, mail_reference, status, published_date, process_type, image_path, des_date, tat, billed, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $st->bind_param("sssssisssssssssss", $rec_date, $journal_name, $article_name, $pubcode, $issn, $pages, $path, $pes, $mail_reference, $status, $published_date, $process_type, $image_path, $des_date, $tat, $billed, $current_user);
            $st->execute();
            $st->close();
            header("Location: wk_jats_process.php?tab=aop&msg=" . urlencode("New AOP job added successfully.") . "&type=success");
            exit;
        }
    }

    if ($act === 'aop_delete_job') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $st = $mysqli->prepare("UPDATE wk_aop_jobs SET is_deleted = 1 WHERE id = ?");
            $st->bind_param("i", $id);
            $st->execute();
            $st->close();
        }
        header("Location: wk_jats_process.php?tab=aop&msg=" . urlencode("AOP job deleted successfully.") . "&type=warning");
        exit;
    }

    if ($act === 'aop_assign_tm') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $cur_row = [];
            $st_cur = $mysqli->prepare("SELECT image_user, aop_user, aop_qc_user, status FROM wk_aop_jobs WHERE id = ? LIMIT 1");
            if ($st_cur) {
                $st_cur->bind_param("i", $id);
                $st_cur->execute();
                $cur_row = $st_cur->get_result()->fetch_assoc() ?: [];
                $st_cur->close();
            }

            $today_dm = date('d-m');
            $resolveAopField = function($postKey, $existingVal) use ($today_dm) {
                $raw = $_POST[$postKey] ?? [];
                if (!is_array($raw)) {
                    return trim((string)$raw);
                }
                $vals = array_values(array_filter(array_map('trim', $raw), fn($v) => $v !== ''));
                if (empty($vals)) return '';
                if (in_array('N/A', $vals, true) || in_array('NA', $vals, true)) return 'N/A';

                $existingMap = [];
                foreach (explode(',', (string)$existingVal) as $tok) {
                    $tok = trim($tok);
                    if ($tok === '' || $tok === '-' || strcasecmp($tok, 'N/A') === 0) continue;
                    $first = trim(explode('/', $tok)[0]);
                    if ($first !== '') $existingMap[strtolower($first)] = $tok;
                }

                $out = [];
                foreach ($vals as $u) {
                    $key = strtolower($u);
                    if (isset($existingMap[$key])) {
                        $out[] = $existingMap[$key];
                    } else {
                        $out[] = $u;
                    }
                }
                return implode(', ', $out);
            };

            $image_user  = $resolveAopField('image_user', $cur_row['image_user'] ?? '');
            $aop_user    = $resolveAopField('aop_user', $cur_row['aop_user'] ?? '');
            $aop_qc_user = $resolveAopField('aop_qc_user', $cur_row['aop_qc_user'] ?? '');

            $hasAnyAssigned = false;
            foreach ([$image_user, $aop_user, $aop_qc_user] as $sv) {
                if ($sv !== '' && strcasecmp($sv, 'N/A') !== 0) {
                    $hasAnyAssigned = true;
                    break;
                }
            }

            $allDoneAopAssign = areAllAopStagesCompleted([
                'image_user'  => $image_user,
                'aop_user'    => $aop_user,
                'aop_qc_user' => $aop_qc_user,
            ]);

            $curStatus = trim((string)($cur_row['status'] ?? ''));
            if ($allDoneAopAssign) {
                $st = $mysqli->prepare("UPDATE wk_aop_jobs SET image_user=?, aop_user=?, aop_qc_user=?, status='Completed', des_date=COALESCE(des_date, CURDATE()) WHERE id=?");
                $st->bind_param("sssi", $image_user, $aop_user, $aop_qc_user, $id);
            } elseif ($hasAnyAssigned && ($curStatus === '' || strcasecmp($curStatus, 'Need to Assign') === 0)) {
                $st = $mysqli->prepare("UPDATE wk_aop_jobs SET image_user=?, aop_user=?, aop_qc_user=?, status='In Progress' WHERE id=?");
                $st->bind_param("sssi", $image_user, $aop_user, $aop_qc_user, $id);
            } else {
                $st = $mysqli->prepare("UPDATE wk_aop_jobs SET image_user=?, aop_user=?, aop_qc_user=? WHERE id=?");
                $st->bind_param("sssi", $image_user, $aop_user, $aop_qc_user, $id);
            }
            $st->execute();
            $st->close();
        }
        header("Location: wk_jats_process.php?tab=aop&msg=" . urlencode("AOP team members assigned successfully.") . "&type=success");
        exit;
    }

    if ($act === 'aop_import_excel_json') {
        $raw_json = $_POST['rows_json'] ?? '[]';
        $rows = json_decode($raw_json, true);
        $imported = 0;
        if (is_array($rows) && count($rows) > 1) {
            $st = $mysqli->prepare("INSERT INTO wk_aop_jobs (rec_date, journal_name, article_name, pubcode, issn, pages, path, pes, mail_reference, status, published_date, process_type, image_path, image_user, aop_user, aop_qc_user, des_date, tat, billed, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            foreach ($rows as $idx => $r) {
                if ($idx === 0) continue; // Skip header row
                $journal = trim((string)($r[1] ?? ''));
                $pubcode = trim((string)($r[3] ?? ''));
                if ($journal === '' && $pubcode === '') continue;

                $rec_dt   = parseFlexDate($r[0] ?? '') ?: date('Y-m-d');
                $art_name = trim((string)($r[2] ?? ''));
                $issn     = trim((string)($r[4] ?? ''));
                $pages    = (int)($r[5] ?? 0);
                $path     = trim((string)($r[6] ?? ''));
                $pes      = trim((string)($r[7] ?? ''));
                $mailref  = trim((string)($r[8] ?? ''));
                $status   = trim((string)($r[9] ?? '')) ?: 'Need to Assign';
                $pubdt    = trim((string)($r[10] ?? ''));
                $proc     = trim((string)($r[11] ?? '')) ?: 'Till Abstract';
                $img_path = trim((string)($r[12] ?? ''));
                $img_u    = trim((string)($r[13] ?? ''));
                $aop_u    = trim((string)($r[14] ?? ''));
                $aopqc_u  = trim((string)($r[15] ?? ''));
                $des_dt   = parseFlexDate($r[16] ?? '');
                $tat      = trim((string)($r[17] ?? ''));
                $billed   = trim((string)($r[18] ?? ''));

                $st->bind_param("sssssissssssssssssss", $rec_dt, $journal, $art_name, $pubcode, $issn, $pages, $path, $pes, $mailref, $status, $pubdt, $proc, $img_path, $img_u, $aop_u, $aopqc_u, $des_dt, $tat, $billed, $current_user);
                if ($st->execute()) {
                    $imported++;
                }
            }
            $st->close();
        }
        header("Location: wk_jats_process.php?tab=aop&msg=" . urlencode("Imported {$imported} AOP job(s) successfully.") . "&type=success");
        exit;
    }
}

// Auto-sync active entries from pubcode master into wk_jats_jobs (without touching pubcode.php)
$chk_pc = $mysqli->query("SHOW TABLES LIKE 'pubcode'");
if ($chk_pc && $chk_pc->num_rows > 0) {
    $sync_sql = "INSERT IGNORE INTO wk_jats_jobs (pubcode_id, rec_date, journal_name, pubcode, pages, path, pes, status, process_type, created_by)
                 SELECT p.journal_id, COALESCE(DATE(p.created_date), CURDATE()), p.journal_name, p.pubcode,
                        COALESCE(p.avg_pages_per_issue, 0), COALESCE(p.url, ''), COALESCE(p.new_pe, ''),
                        'Need to Assign', 'JATS', ?
                 FROM pubcode p
                 WHERE p.status = 'Active'";
    $st_sync = $mysqli->prepare($sync_sql);
    if ($st_sync) {
        $st_sync->bind_param("s", $current_user);
        $st_sync->execute();
        $st_sync->close();
    }
}

// =========================================================================
// FILTERS & FETCH RECORDS
// =========================================================================
$f_search    = trim($_GET['search'] ?? '');
$f_processes = array_values(array_filter(array_map('trim', (array)($_GET['processes'] ?? [])), fn($v) => $v !== ''));
$f_statuses  = array_values(array_filter(array_map('trim', (array)($_GET['statuses'] ?? [])), fn($v) => $v !== ''));
$f_journals  = array_values(array_filter(array_map('trim', (array)($_GET['journals'] ?? [])), fn($v) => $v !== ''));
$f_rec_dates = array_values(array_filter(array_map('trim', (array)($_GET['rec_dates'] ?? [])), fn($v) => $v !== ''));
$f_tms       = array_values(array_filter(array_map('trim', (array)($_GET['tms'] ?? [])), fn($v) => $v !== ''));
$f_eq_tms    = array_values(array_filter(array_map('trim', (array)($_GET['eq_tms'] ?? [])), fn($v) => $v !== ''));
$f_ref_tms   = array_values(array_filter(array_map('trim', (array)($_GET['ref_tms'] ?? [])), fn($v) => $v !== ''));
$f_qc_tms    = array_values(array_filter(array_map('trim', (array)($_GET['qc_tms'] ?? [])), fn($v) => $v !== ''));

// Distinct filter options from wk_jats_jobs
$filter_journal_opts = [];
$jr_res = $mysqli->query("SELECT DISTINCT journal_name FROM wk_jats_jobs WHERE is_deleted = 0 AND TRIM(COALESCE(journal_name, '')) <> '' ORDER BY journal_name ASC");
if ($jr_res) {
    while ($jr = $jr_res->fetch_assoc()) {
        $filter_journal_opts[] = trim((string)$jr['journal_name']);
    }
}
$filter_rec_date_opts = [];
$rd_res = $mysqli->query("SELECT DISTINCT rec_date FROM wk_jats_jobs WHERE is_deleted = 0 AND rec_date IS NOT NULL ORDER BY rec_date DESC");
if ($rd_res) {
    while ($rd = $rd_res->fetch_assoc()) {
        $d_str = trim((string)$rd['rec_date']);
        if ($d_str !== '' && $d_str !== '0000-00-00') {
            $filter_rec_date_opts[] = $d_str;
        }
    }
}

$where = ["is_deleted = 0"];
$params = [];
$types = "";

if ($f_search !== '') {
    $where[] = "(journal_name LIKE ? OR pubcode LIKE ? OR issn LIKE ? OR mail_reference LIKE ? OR pes LIKE ? OR year_volume_issue LIKE ? OR path LIKE ?)";
    $like = "%{$f_search}%";
    array_push($params, $like, $like, $like, $like, $like, $like, $like);
    $types .= "sssssss";
}
if (!empty($f_processes)) {
    $pOr = [];
    foreach ($f_processes as $pr) {
        if (strtoupper($pr) === 'SSR') {
            $pOr[] = "(UPPER(TRIM(COALESCE(process_type,''))) IN ('SSR', 'SSO', 'SSR JATS') OR UPPER(COALESCE(process_type,'')) LIKE '%SSR%')";
        } else {
            $pOr[] = "UPPER(COALESCE(process_type,'')) LIKE ?";
            $params[] = '%' . strtoupper($pr) . '%';
            $types .= "s";
        }
    }
    $where[] = "(" . implode(" OR ", $pOr) . ")";
}
if (!empty($f_statuses)) {
    $sOr = [];
    foreach ($f_statuses as $stF) {
        $st_low_f = strtolower($stF);
        if (in_array($st_low_f, ['inprocess', 'in progress', 'in-process'], true)) {
            $sOr[] = "LOWER(TRIM(COALESCE(status,''))) IN ('inprocess', 'in progress', 'in-process')";
        } else {
            $sOr[] = "LOWER(TRIM(COALESCE(status,''))) = ?";
            $params[] = $st_low_f;
            $types .= "s";
        }
    }
    $where[] = "(" . implode(" OR ", $sOr) . ")";
}
if (!empty($f_journals)) {
    $ph = implode(',', array_fill(0, count($f_journals), '?'));
    $where[] = "journal_name IN ($ph)";
    foreach ($f_journals as $jv) {
        $params[] = $jv;
        $types .= "s";
    }
}
if (!empty($f_rec_dates)) {
    $ph = implode(',', array_fill(0, count($f_rec_dates), '?'));
    $where[] = "rec_date IN ($ph)";
    foreach ($f_rec_dates as $dv) {
        $params[] = $dv;
        $types .= "s";
    }
}

// Helper for multi-select TM matching across one or more columns
$addTmFilter = function($selectedList, $cols) use (&$where, &$params, &$types) {
    if (empty($selectedList)) return;
    $orParts = [];
    foreach ($selectedList as $tmU) {
        $likeTm = '%' . $tmU . '%';
        foreach ($cols as $c) {
            $orParts[] = "$c LIKE ?";
            $params[] = $likeTm;
            $types .= "s";
        }
    }
    if (!empty($orParts)) {
        $where[] = "(" . implode(" OR ", $orParts) . ")";
    }
};
$addTmFilter($f_tms, ['image_user', 'xml_medium_user', 'xml_complex_user', 'xml_qc_user', 'ocr_user', 'ocr_qc_user', 'doaj_user', 'doaj_qc_user']);
$addTmFilter($f_eq_tms, ['eq_permalink_user']);
$addTmFilter($f_ref_tms, ['reference_user']);
$addTmFilter($f_qc_tms, ['qc_user']);

$sql = "SELECT * FROM wk_jats_jobs WHERE " . implode(" AND ", $where) . " ORDER BY rec_date DESC, id DESC";
$jobs = [];
$st_list = $mysqli->prepare($sql);
if ($st_list) {
    if ($types !== '') {
        $st_list->bind_param($types, ...$params);
    }
    $st_list->execute();
    $jobs = $st_list->get_result()->fetch_all(MYSQLI_ASSOC);
    $st_list->close();
}

// Keep incomplete jobs at the top and move completed jobs to the bottom
$_ssr_pending = [];
$_ssr_done    = [];
foreach ($jobs as $_jb) {
    if (areAllWkStagesCompleted($_jb)) {
        $_ssr_done[] = $_jb;
    } else {
        $_ssr_pending[] = $_jb;
    }
}
$jobs = array_merge($_ssr_pending, $_ssr_done);

// KPI Counters
$kpi_total     = count($jobs);
$kpi_assign    = 0;
$kpi_progress  = 0;
$kpi_completed = 0;
$kpi_billed    = 0;
foreach ($jobs as $jb) {
    $st_l = strtolower(trim((string)($jb['status'] ?? '')));
    if (in_array($st_l, ['uploaded', 'completed', 'despatched'], true)) {
        $kpi_completed++;
    } elseif (in_array($st_l, ['in progress', 'in-process', 'inprocess'], true)) {
        $kpi_progress++;
    } else {
        $kpi_assign++;
    }
    if (trim((string)($jb['billed'] ?? '')) !== '' && strtolower(trim((string)$jb['billed'])) !== 'no') {
        $kpi_billed++;
    }
}

// =========================================================================
// AOP PROCESS FILTERS & FETCH RECORDS (Isolated from SSR)
// =========================================================================
$active_tab = trim($_GET['tab'] ?? 'ssr');

$af_search    = trim($_GET['aop_search'] ?? '');
$af_processes = array_values(array_filter(array_map('trim', (array)($_GET['aop_processes'] ?? [])), fn($v) => $v !== ''));
$af_statuses  = array_values(array_filter(array_map('trim', (array)($_GET['aop_statuses'] ?? [])), fn($v) => $v !== ''));
$af_journals  = array_values(array_filter(array_map('trim', (array)($_GET['aop_journals'] ?? [])), fn($v) => $v !== ''));
$af_rec_dates = array_values(array_filter(array_map('trim', (array)($_GET['aop_rec_dates'] ?? [])), fn($v) => $v !== ''));
$af_tms       = array_values(array_filter(array_map('trim', (array)($_GET['aop_tms'] ?? [])), fn($v) => $v !== ''));
$af_img_tms   = array_values(array_filter(array_map('trim', (array)($_GET['aop_img_tms'] ?? [])), fn($v) => $v !== ''));
$af_aop_tms   = array_values(array_filter(array_map('trim', (array)($_GET['aop_aop_tms'] ?? [])), fn($v) => $v !== ''));
$af_qc_tms    = array_values(array_filter(array_map('trim', (array)($_GET['aop_qc_tms'] ?? [])), fn($v) => $v !== ''));

$aop_filter_journal_opts = [];
$ajr_res = $mysqli->query("SELECT DISTINCT journal_name FROM wk_aop_jobs WHERE is_deleted = 0 AND TRIM(COALESCE(journal_name, '')) <> '' ORDER BY journal_name ASC");
if ($ajr_res) {
    while ($ajr = $ajr_res->fetch_assoc()) {
        $aop_filter_journal_opts[] = trim((string)$ajr['journal_name']);
    }
}
$aop_filter_rec_date_opts = [];
$ard_res = $mysqli->query("SELECT DISTINCT rec_date FROM wk_aop_jobs WHERE is_deleted = 0 AND rec_date IS NOT NULL ORDER BY rec_date DESC");
if ($ard_res) {
    while ($ard = $ard_res->fetch_assoc()) {
        $d_str = trim((string)$ard['rec_date']);
        if ($d_str !== '' && $d_str !== '0000-00-00') {
            $aop_filter_rec_date_opts[] = $d_str;
        }
    }
}

$aop_where = ["is_deleted = 0"];
$aop_params = [];
$aop_types = "";

if ($af_search !== '') {
    $aop_where[] = "(journal_name LIKE ? OR article_name LIKE ? OR pubcode LIKE ? OR issn LIKE ? OR mail_reference LIKE ? OR pes LIKE ? OR path LIKE ?)";
    $alike = "%{$af_search}%";
    array_push($aop_params, $alike, $alike, $alike, $alike, $alike, $alike, $alike);
    $aop_types .= "sssssss";
}
if (!empty($af_processes)) {
    $apOr = [];
    foreach ($af_processes as $pr) {
        $apOr[] = "UPPER(COALESCE(process_type,'')) LIKE ?";
        $aop_params[] = '%' . strtoupper($pr) . '%';
        $aop_types .= "s";
    }
    $aop_where[] = "(" . implode(" OR ", $apOr) . ")";
}
if (!empty($af_statuses)) {
    $asOr = [];
    foreach ($af_statuses as $stF) {
        $st_low_f = strtolower($stF);
        if (in_array($st_low_f, ['inprocess', 'in progress', 'in-process'], true)) {
            $asOr[] = "LOWER(TRIM(COALESCE(status,''))) IN ('inprocess', 'in progress', 'in-process')";
        } else {
            $asOr[] = "LOWER(TRIM(COALESCE(status,''))) = ?";
            $aop_params[] = $st_low_f;
            $aop_types .= "s";
        }
    }
    $aop_where[] = "(" . implode(" OR ", $asOr) . ")";
}
if (!empty($af_journals)) {
    $ph = implode(',', array_fill(0, count($af_journals), '?'));
    $aop_where[] = "journal_name IN ($ph)";
    foreach ($af_journals as $jv) {
        $aop_params[] = $jv;
        $aop_types .= "s";
    }
}
if (!empty($af_rec_dates)) {
    $ph = implode(',', array_fill(0, count($af_rec_dates), '?'));
    $aop_where[] = "rec_date IN ($ph)";
    foreach ($af_rec_dates as $dv) {
        $aop_params[] = $dv;
        $aop_types .= "s";
    }
}

$addAopTmFilter = function($selectedList, $cols) use (&$aop_where, &$aop_params, &$aop_types) {
    if (empty($selectedList)) return;
    $orParts = [];
    foreach ($selectedList as $tmU) {
        $likeTm = '%' . $tmU . '%';
        foreach ($cols as $c) {
            $orParts[] = "$c LIKE ?";
            $aop_params[] = $likeTm;
            $aop_types .= "s";
        }
    }
    if (!empty($orParts)) {
        $aop_where[] = "(" . implode(" OR ", $orParts) . ")";
    }
};
$addAopTmFilter($af_tms, ['image_user', 'aop_user', 'aop_qc_user']);
$addAopTmFilter($af_img_tms, ['image_user']);
$addAopTmFilter($af_aop_tms, ['aop_user']);
$addAopTmFilter($af_qc_tms, ['aop_qc_user']);

$aop_sql = "SELECT * FROM wk_aop_jobs WHERE " . implode(" AND ", $aop_where) . " ORDER BY rec_date DESC, id DESC";
$aop_jobs = [];
$st_aop_list = $mysqli->prepare($aop_sql);
if ($st_aop_list) {
    if ($aop_types !== '') {
        $st_aop_list->bind_param($aop_types, ...$aop_params);
    }
    $st_aop_list->execute();
    $aop_jobs = $st_aop_list->get_result()->fetch_all(MYSQLI_ASSOC);
    $st_aop_list->close();
}

// Keep incomplete AOP jobs at the top and move completed AOP jobs to the bottom
$_aop_pending = [];
$_aop_done    = [];
foreach ($aop_jobs as $_ajb) {
    if (areAllAopStagesCompleted($_ajb)) {
        $_aop_done[] = $_ajb;
    } else {
        $_aop_pending[] = $_ajb;
    }
}
$aop_jobs = array_merge($_aop_pending, $_aop_done);

$aop_kpi_total     = count($aop_jobs);
$aop_kpi_assign    = 0;
$aop_kpi_progress  = 0;
$aop_kpi_completed = 0;
$aop_kpi_billed    = 0;
foreach ($aop_jobs as $ajb) {
    $st_l = strtolower(trim((string)($ajb['status'] ?? '')));
    if (in_array($st_l, ['uploaded', 'completed', 'despatched'], true)) {
        $aop_kpi_completed++;
    } elseif (in_array($st_l, ['in progress', 'in-process', 'inprocess'], true)) {
        $aop_kpi_progress++;
    } else {
        $aop_kpi_assign++;
    }
    if (trim((string)($ajb['billed'] ?? '')) !== '' && strtolower(trim((string)$ajb['billed'])) !== 'no') {
        $aop_kpi_billed++;
    }
}

$pageTitle = "WK JATS Process";
$currentPage = "wk_jats_process.php";
require 'header.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>WK JATS Process</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background-color: #f4f6f9; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; font-size: 12.5px; }
        .main-content { margin-top: 72px; padding: 15px 1.2%; }
        .page-title-container {
            background-color: #6c757d; color: #fff; padding: 12px 20px; border-radius: 10px;
            margin-bottom: 14px; display: flex; align-items: center; justify-content: space-between;
            flex-wrap: wrap; gap: 10px; box-shadow: 0 2px 6px rgba(0,0,0,0.08);
        }
        @keyframes wkCardBounce {
            0% { transform: translateY(0); }
            30% { transform: translateY(-7px); }
            55% { transform: translateY(-2px); }
            80% { transform: translateY(-4px); }
            100% { transform: translateY(-3px); }
        }
        .kpi-strip { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 10px; margin-bottom: 14px; }
        .kpi-box {
            background: #fff; border-radius: 8px; padding: 10px 14px; display: flex; align-items: center; gap: 12px;
            border-left: 4px solid #6366f1; box-shadow: 0 2px 6px rgba(0,0,0,0.05);
            transition: transform 0.25s ease-out, box-shadow 0.25s ease-out; cursor: pointer;
        }
        .kpi-box:hover {
            animation: wkCardBounce 0.45s ease-in-out forwards;
            box-shadow: 0 10px 22px rgba(0,0,0,0.14);
        }
        .kpi-icon {
            width: 38px; height: 38px; border-radius: 8px; display: flex; align-items: center; justify-content: center;
            color: #fff; font-size: 15px; flex-shrink: 0;
            transition: transform 0.25s ease;
        }
        .kpi-box:hover .kpi-icon { transform: scale(1.12); }
        .filter-card { background: #fff; border-radius: 10px; padding: 12px 16px; margin-bottom: 14px; box-shadow: 0 2px 6px rgba(0,0,0,0.04); border: 1px solid #e2e8f0; }
        .table-card { background: #fff; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); border: 1px solid #e2e8f0; overflow: hidden; }
        .table-scroll { max-height: 620px; overflow: auto; }
        div.table-scroll::-webkit-scrollbar { width: 5px !important; height: 5px !important; }
        div.table-scroll::-webkit-scrollbar-track { background: #f1f5f9 !important; border-radius: 4px !important; }
        div.table-scroll::-webkit-scrollbar-thumb { background: #94a3b8 !important; border-radius: 4px !important; }
        div.table-scroll::-webkit-scrollbar-thumb:hover { background: #64748b !important; }
        #wkJatsTable, #aopTable { border-collapse: separate; border-spacing: 0; width: 100%; font-size: 11.5px; }
        #wkJatsTable thead th, #aopTable thead th {
            position: sticky; top: 0; z-index: 5; background: #5a6268; color: #fff;
            text-align: center; vertical-align: middle; font-weight: 700; padding: 8px 6px;
            border: 1px solid #495057; white-space: nowrap; font-size: 11px;
        }
        #wkJatsTable tbody td, #aopTable tbody td {
            padding: 6px 6px; vertical-align: middle; text-align: center;
            border: 1px solid #dee2e6; white-space: nowrap;
        }
        #wkJatsTable tbody td.bg-primary,
        #wkJatsTable tbody tr:hover td.bg-primary,
        #aopTable tbody td.bg-primary,
        #aopTable tbody tr:hover td.bg-primary {
            background-color: #0d6efd !important;
            --bs-table-bg: #0d6efd !important;
            --bs-table-accent-bg: #0d6efd !important;
            color: #ffffff !important;
            font-weight: bold !important;
        }
        #wkJatsTable tbody td.bg-cell-assigned,
        #wkJatsTable tbody tr:hover td.bg-cell-assigned,
        #aopTable tbody td.bg-cell-assigned,
        #aopTable tbody tr:hover td.bg-cell-assigned {
            background-color: #fd7e14 !important;
            --bs-table-bg: #fd7e14 !important;
            --bs-table-accent-bg: #fd7e14 !important;
            color: #ffffff !important;
            font-weight: bold !important;
        }
        #wkJatsTable tbody td.bg-cell-preassigned,
        #wkJatsTable tbody tr:hover td.bg-cell-preassigned,
        #aopTable tbody td.bg-cell-preassigned,
        #aopTable tbody tr:hover td.bg-cell-preassigned {
            background-color: #c27ba0 !important;
            --bs-table-bg: #c27ba0 !important;
            --bs-table-accent-bg: #c27ba0 !important;
            color: #ffffff !important;
            font-weight: bold !important;
        }
        #wkJatsTable tbody td.bg-cell-completed,
        #wkJatsTable tbody tr:hover td.bg-cell-completed,
        #aopTable tbody td.bg-cell-completed,
        #aopTable tbody tr:hover td.bg-cell-completed {
            background-color: #198754 !important;
            --bs-table-bg: #198754 !important;
            --bs-table-accent-bg: #198754 !important;
            color: #ffffff !important;
            font-weight: bold !important;
        }
        .stage-cell { cursor: pointer; transition: filter 0.15s ease; min-width: 95px; }
        .stage-cell:hover { filter: brightness(0.92); }
        .act-col { position: sticky; right: 0; z-index: 3; background: #fff; border-left: 2px solid #cbd5e1 !important; }
        #wkJatsTable thead th.act-col, #aopTable thead th.act-col { z-index: 6; background: #5a6268; }
        .wk-process-tabs { gap: 8px; margin-bottom: 14px; }
        .wk-process-tabs .nav-link {
            font-weight: 600;
            font-size: 13px;
            color: #475569;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 8px 18px;
            transition: all 0.2s ease;
        }
        .wk-process-tabs .nav-link:hover {
            background: #f1f5f9;
            color: #1e293b;
        }
        .wk-process-tabs .nav-link.active {
            background: #0d6efd;
            color: #ffffff;
            border-color: #0d6efd;
            box-shadow: 0 2px 6px rgba(13, 110, 253, 0.28);
        }
    </style>
</head>
<body>

<div class="main-content">
    <ul class="nav nav-pills wk-process-tabs" id="wkProcessTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link <?= $active_tab !== 'aop' ? 'active' : '' ?>" id="tab-ssr-btn" data-bs-toggle="pill" data-bs-target="#tab-ssr-pane" type="button" role="tab">
                <i class="fas fa-sitemap me-1"></i> SSR Process
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link <?= $active_tab === 'aop' ? 'active' : '' ?>" id="tab-aop-btn" data-bs-toggle="pill" data-bs-target="#tab-aop-pane" type="button" role="tab">
                <i class="fas fa-layer-group me-1"></i> AOP Process
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="tab-pmc-btn" data-bs-toggle="pill" data-bs-target="#tab-pmc-pane" type="button" role="tab">
                <i class="fas fa-project-diagram me-1"></i> PMC JATS
            </button>
        </li>
    </ul>

    <div class="tab-content" id="wkProcessTabContent">
        <div class="tab-pane fade <?= $active_tab !== 'aop' ? 'show active' : '' ?>" id="tab-ssr-pane" role="tabpanel">
    <div class="page-title-container">
        <div>
            <h5 class="mb-0 fw-bold"><i class="fas fa-sitemap me-2"></i>SSR Process</h5>
        </div>
        <div class="d-flex align-items-center gap-2">
            <button type="button" class="btn btn-primary btn-sm fw-semibold" onclick="openAddModal()">
                <i class="fas fa-plus me-1"></i> Add New Job
            </button>
            <button type="button" class="btn btn-success btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#importModal">
                <i class="fas fa-file-excel me-1"></i> Import Excel
            </button>
            <a href="wk_jats_process.php" class="btn btn-secondary btn-sm fw-semibold">
                <i class="fas fa-sync-alt me-1"></i> Refresh
            </a>
        </div>
    </div>
    <?php if ($flash_msg !== ''): ?>
        <div class="alert alert-<?= h($flash_type) ?> alert-dismissible fade show py-2" role="alert">
            <?= h($flash_msg) ?>
            <button type="button" class="btn-close py-2" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- KPI Strip -->
    <div class="kpi-strip">
        <div class="kpi-box" style="border-left-color:#6366f1; background:#eef2ff;">
            <div class="kpi-icon" style="background:#6366f1;"><i class="fas fa-list-ul"></i></div>
            <div><div class="text-muted fw-bold" style="font-size:10px;">TOTAL RECORDS</div><div class="fs-5 fw-bold"><?= $kpi_total ?></div></div>
        </div>
        <div class="kpi-box" style="border-left-color:#f59e0b; background:#fffbeb;">
            <div class="kpi-icon" style="background:#f59e0b;"><i class="fas fa-clock"></i></div>
            <div><div class="text-muted fw-bold" style="font-size:10px;">NEED TO ASSIGN</div><div class="fs-5 fw-bold"><?= $kpi_assign ?></div></div>
        </div>
        <div class="kpi-box" style="border-left-color:#0ea5e9; background:#f0f9ff;">
            <div class="kpi-icon" style="background:#0ea5e9;"><i class="fas fa-spinner"></i></div>
            <div><div class="text-muted fw-bold" style="font-size:10px;">IN PROGRESS</div><div class="fs-5 fw-bold"><?= $kpi_progress ?></div></div>
        </div>
        <div class="kpi-box" style="border-left-color:#16a34a; background:#f0fdf4;">
            <div class="kpi-icon" style="background:#16a34a;"><i class="fas fa-check-circle"></i></div>
            <div><div class="text-muted fw-bold" style="font-size:10px;">COMPLETED / UPLOADED</div><div class="fs-5 fw-bold"><?= $kpi_completed ?></div></div>
        </div>
        <div class="kpi-box" style="border-left-color:#8b5cf6; background:#f5f3ff;">
            <div class="kpi-icon" style="background:#8b5cf6;"><i class="fas fa-file-invoice-dollar"></i></div>
            <div><div class="text-muted fw-bold" style="font-size:10px;">BILLED JOBS</div><div class="fs-5 fw-bold"><?= $kpi_billed ?></div></div>
        </div>
    </div>

    <!-- Filter Bar -->
    <div class="filter-card">
        <?php
        function renderWkFilterMulti($name, $id, $placeholder, $options, $selected, $alignRight = false) {
            $cnt = count($selected);
            $btnLabel = $cnt === 0 ? $placeholder : ($cnt === 1 ? $selected[0] : $cnt . ' Selected');
            if ($cnt === 1 && isset($options[$selected[0]])) {
                $btnLabel = $options[$selected[0]];
            }
            $posStyle = $alignRight ? 'top:100%; right:0; left:auto;' : 'top:100%; left:0;';
            $html = '<div class="dropdown wk-filter-multi-wrap" id="' . $id . '_wrap" style="position:relative;">';
            $html .= '<button type="button" class="btn btn-white border form-select form-select-sm text-start text-truncate wk-filter-multi-btn" data-placeholder="' . h($placeholder) . '" id="' . $id . '_btn" style="background:#fff; padding-right:24px;">';
            $html .= '<span id="' . $id . '_text">' . h($btnLabel) . '</span>';
            $html .= '</button>';
            $html .= '<ul class="dropdown-menu p-2 shadow-sm wk-filter-multi-menu" id="' . $id . '_menu" style="' . $posStyle . ' margin-top:2px; min-width:220px; width:max-content; max-height:none; overflow-y:visible; font-size:11.5px; z-index:1060;">';
            $html .= '<li class="d-flex justify-content-between align-items-center px-2 pb-1 mb-1 border-bottom">';
            $html .= '<span class="text-muted fw-bold" style="font-size:10.5px;">' . h(strtoupper($placeholder)) . '</span>';
            $html .= '<a href="javascript:void(0)" class="text-danger small text-decoration-none wk-filter-clear" data-target="' . $id . '" style="font-size:10.5px;">Clear</a>';
            $html .= '</li>';
            foreach ($options as $val => $lbl) {
                $chkId = $id . '_' . md5((string)$val);
                $isChk = in_array((string)$val, $selected, true) ? 'checked' : '';
                $html .= '<li class="px-2 py-0" style="line-height:1.35;">';
                $html .= '<div class="form-check mb-0">';
                $html .= '<input class="form-check-input wk-filter-chk" type="checkbox" name="' . h($name) . '[]" value="' . h($val) . '" data-label="' . h($lbl) . '" data-target="' . $id . '" id="' . $chkId . '" ' . $isChk . '>';
                $html .= '<label class="form-check-label w-100 text-nowrap" for="' . $chkId . '" style="cursor:pointer;">' . h($lbl) . '</label>';
                $html .= '</div></li>';
            }
            $html .= '</ul></div>';
            return $html;
        }
        $journalMap = [];
        foreach ($filter_journal_opts as $jn) { $journalMap[$jn] = $jn; }
        $recDateMap = [];
        foreach ($filter_rec_date_opts as $rd) { $recDateMap[$rd] = formatShortDate($rd); }
        $tmMap = [];
        foreach ($emp_list as $em) { $tmMap[$em['username']] = $em['name'] . ' (' . $em['username'] . ')'; }
        $statusMap = [];
        foreach (['Need to Assign', 'Uploaded', 'Inprocess', 'Hold', 'Query', 'PNR', 'Package Send'] as $stOpt) { $statusMap[$stOpt] = $stOpt; }
        $processMap = [];
        foreach (['SSR', 'OCR -Full Text', 'DOAJ', 'OCR-Till Abstract'] as $prOpt) { $processMap[$prOpt] = $prOpt; }
        ?>
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-2">
                <input type="text" name="search" class="form-control form-control-sm" value="<?= h($f_search) ?>" placeholder="Search Journal, Pubcode, ISSN, PE's...">
            </div>
            <div class="col-md-2">
                <?= renderWkFilterMulti('journals', 'wf_journal', 'All Journals', $journalMap, $f_journals) ?>
            </div>
            <div class="col-md-1">
                <?= renderWkFilterMulti('rec_dates', 'wf_rec_date', 'Rec. Date', $recDateMap, $f_rec_dates) ?>
            </div>
            <div class="col-md-2">
                <?= renderWkFilterMulti('tms', 'wf_tm', 'All Team Members', $tmMap, $f_tms) ?>
            </div>
            <div class="col-md-1">
                <?= renderWkFilterMulti('statuses', 'wf_status', 'All Status', $statusMap, $f_statuses) ?>
            </div>
            <div class="col-md-1">
                <?= renderWkFilterMulti('processes', 'wf_process', 'All Process', $processMap, $f_processes) ?>
            </div>
            <div class="col-md-1">
                <?= renderWkFilterMulti('eq_tms', 'wf_eq', 'EQ/Permalink', $tmMap, $f_eq_tms) ?>
            </div>
            <div class="col-md-1">
                <?= renderWkFilterMulti('ref_tms', 'wf_ref', 'Reference', $tmMap, $f_ref_tms, true) ?>
            </div>
            <div class="col-md-1">
                <?= renderWkFilterMulti('qc_tms', 'wf_qc', 'QC', $tmMap, $f_qc_tms, true) ?>
            </div>
            <div class="col-md-12 d-flex justify-content-end gap-2 mt-1">
                <button type="submit" class="btn btn-primary btn-sm px-3"><i class="fas fa-filter me-1"></i> Apply Filters</button>
                <a href="wk_jats_process.php" class="btn btn-outline-secondary btn-sm px-3"><i class="fas fa-undo me-1"></i> Reset</a>
            </div>
        </form>
    </div>

    <!-- Table -->
    <div class="table-card">
        <div class="table-scroll">
            <table id="wkJatsTable" class="table table-bordered table-hover mb-0">
                <thead>
                    <tr>
                        <th>S.NO</th>
                        <th>REC. DATE</th>
                        <th>JOURNAL</th>
                        <th>YEAR_VOLUME_ISSUE</th>
                        <th>PUBCODE</th>
                        <th>ISSN</th>
                        <th>PAGES</th>
                        <th>INPUT PATH</th>
                        <th>PE'S</th>
                        <th>MAIL REFERENCE</th>
                        <th>STATUS</th>
                        <th>PUBLISHED DATE</th>
                        <th>PROCESS</th>
                        <th>IMAGE PATH</th>
                        <th>IMAGE</th>
                        <th>XML Medium</th>
                        <th>XML Complex</th>
                        <th>XML QC</th>
                        <th>OCR</th>
                        <th>OCR QC</th>
                        <th>DOAJ</th>
                        <th>DOAJ QC</th>
                        <th>DES. DATE</th>
                        <th>TAT</th>
                        <th>BILLED</th>
                        <th class="act-col">ACT.</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($jobs)): ?>
                        <tr>
                            <td colspan="26" class="text-center py-4 text-muted">
                                <i class="fas fa-inbox fa-2x mb-2 d-block"></i>
                                No WK JATS jobs found. Click <strong>Add New Job</strong> or <strong>Import Excel</strong> to get started.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php $sno = 1; foreach ($jobs as $row):
                            $rowJson = htmlspecialchars(json_encode($row), ENT_QUOTES, 'UTF-8');
                        ?>
                        <tr>
                            <td class="fw-bold"><?= $sno++ ?></td>
                            <td><?= formatShortDate($row['rec_date']) ?></td>
                            <td class="text-start fw-semibold"><?= h($row['journal_name']) ?: '—' ?></td>
                            <td><?= h($row['year_volume_issue']) ?: '—' ?></td>
                            <td><span class="badge bg-light text-dark border"><?= h($row['pubcode']) ?: '—' ?></span></td>
                            <td><?= h($row['issn']) ?: '—' ?></td>
                            <td class="fw-bold"><?= (int)$row['pages'] ?></td>
                            <td class="text-start" style="max-width:160px; overflow:hidden; text-overflow:ellipsis;" title="<?= h($row['path']) ?>"><?= h($row['path']) ?: '—' ?></td>
                            <td><?= h($row['pes']) ?: '—' ?></td>
                            <td class="text-start" style="max-width:180px; overflow:hidden; text-overflow:ellipsis;" title="<?= h($row['mail_reference']) ?>"><?= h($row['mail_reference']) ?: '—' ?></td>
                            <td>
                                <?php
                                $stStyle = 'background-color: #6c757d; color: #fff;';
                                $stLow = strtolower(trim((string)$row['status']));
                                if (in_array($stLow, ['uploaded', 'completed', 'despatched'], true)) {
                                    $stStyle = 'background-color: #198754; color: #fff;';
                                } elseif (in_array($stLow, ['in progress', 'in-process', 'inprocess'], true)) {
                                    $stStyle = 'background-color: #fd7e14; color: #fff;';
                                } elseif ($stLow === 'need to assign') {
                                    $stStyle = 'background-color: #0d6efd; color: #fff;';
                                } elseif ($stLow === 'query') {
                                    $stStyle = 'background-color: #dc3545; color: #fff;';
                                } elseif ($stLow === 'pnr') {
                                    $stStyle = 'background-color: #8b5cf6; color: #fff;';
                                } elseif ($stLow === 'package send') {
                                    $stStyle = 'background-color: #0ea5e9; color: #fff;';
                                } elseif ($stLow === 'hold') {
                                    $stStyle = 'background-color: #6c757d; color: #fff;';
                                }
                                ?>
                                <span class="badge rounded-pill px-2 py-1" style="<?= $stStyle ?>"><?= h($row['status']) ?></span>
                            </td>
                            <td><?= h($row['published_date']) ?: '—' ?></td>
                            <td><span class="badge bg-info text-dark"><?= h($row['process_type']) ?: '—' ?></span></td>
                            <td class="text-start" style="max-width:160px; overflow:hidden; text-overflow:ellipsis;" title="<?= h($row['image_path'] ?? '') ?>"><?= h($row['image_path'] ?? '') ?: '—' ?></td>
                            <?php
                            $stageCols = [
                                'image_user',
                                'xml_medium_user',
                                'xml_complex_user',
                                'xml_qc_user',
                                'ocr_user',
                                'ocr_qc_user',
                                'doaj_user',
                                'doaj_qc_user',
                            ];
                            foreach ($stageCols as $sCol):
                                $sVal = $row[$sCol] ?? '';
                            ?>
                            <td class="<?= getStageBadgeClass($sVal) ?>"><?= renderStageVal($sVal) ?></td>
                            <?php endforeach; ?>
                            <?php
                            $allDoneRow = areAllWkStagesCompleted($row);
                            $tatDisplay = trim((string)($row['tat'] ?? ''));
                            if ($tatDisplay === '' && $allDoneRow) {
                                $tatDisplay = calcWkTatDays($row['rec_date'], $row['des_date']);
                            }
                            ?>
                            <td><?= $allDoneRow ? formatShortDate($row['des_date']) : '—' ?></td>
                            <td>
                                <?php if ($tatDisplay !== '' && $tatDisplay !== '—'): ?>
                                    <span class="badge rounded-pill px-2 py-1" style="background-color:#fee2e2; color:#b91c1c; border:1px solid #fecaca; font-weight:700;"><?= h($tatDisplay) ?></span>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>
                            <td><?= h($row['billed']) !== '' ? h($row['billed']) : '—' ?></td>
                            <td class="act-col">
                                <div class="d-inline-flex align-items-center gap-2">
                                    <button type="button" class="btn btn-sm p-0 border-0 bg-transparent" style="color:#0d6efd;" title="Edit" onclick='openEditModal(<?= $rowJson ?>)'>
                                        <i class="fas fa-edit" style="font-size:14px;"></i>
                                    </button>
                                    <button type="button" class="btn btn-sm p-0 border-0 bg-transparent" style="color:#dc3545;" title="Delete" onclick="openDeleteModal(<?= (int)$row['id'] ?>, '<?= h(addslashes($row['journal_name'] ?? '')) ?>')">
                                        <i class="fas fa-trash-alt" style="font-size:14px;"></i>
                                    </button>
                                    <?php if ($can_assign): ?>
                                    <button type="button" class="btn btn-sm py-0 px-2 shadow-sm" style="background-color:#ffc107 !important; border-color:#ffc107 !important; color:#000000 !important; border-radius:6px;" title="Assign TM" onclick='openAssignModal(<?= $rowJson ?>)'>
                                        <i class="fas fa-user-tag" style="color:#000000 !important;"></i>
                                    </button>
                                    <?php endif; ?>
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

        <div class="tab-pane fade <?= $active_tab === 'aop' ? 'show active' : '' ?>" id="tab-aop-pane" role="tabpanel">
            <div class="page-title-container">
                <div>
                    <h5 class="mb-0 fw-bold"><i class="fas fa-layer-group me-2"></i>AOP Process</h5>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <button type="button" class="btn btn-primary btn-sm fw-semibold" onclick="openAopAddModal()">
                        <i class="fas fa-plus me-1"></i> Add New Job
                    </button>
                    <button type="button" class="btn btn-success btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#aopImportModal">
                        <i class="fas fa-file-excel me-1"></i> Import Excel
                    </button>
                    <a href="wk_jats_process.php?tab=aop" class="btn btn-secondary btn-sm fw-semibold">
                        <i class="fas fa-sync-alt me-1"></i> Refresh
                    </a>
                </div>
            </div>
            <?php if ($flash_msg !== '' && $active_tab === 'aop'): ?>
                <div class="alert alert-<?= h($flash_type) ?> alert-dismissible fade show py-2" role="alert">
                    <?= h($flash_msg) ?>
                    <button type="button" class="btn-close py-2" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <!-- AOP KPI Strip -->
            <div class="kpi-strip">
                <div class="kpi-box" style="border-left-color:#6366f1; background:#eef2ff;">
                    <div class="kpi-icon" style="background:#6366f1;"><i class="fas fa-list-ul"></i></div>
                    <div><div class="text-muted fw-bold" style="font-size:10px;">TOTAL RECORDS</div><div class="fs-5 fw-bold"><?= $aop_kpi_total ?></div></div>
                </div>
                <div class="kpi-box" style="border-left-color:#f59e0b; background:#fffbeb;">
                    <div class="kpi-icon" style="background:#f59e0b;"><i class="fas fa-clock"></i></div>
                    <div><div class="text-muted fw-bold" style="font-size:10px;">NEED TO ASSIGN</div><div class="fs-5 fw-bold"><?= $aop_kpi_assign ?></div></div>
                </div>
                <div class="kpi-box" style="border-left-color:#0ea5e9; background:#f0f9ff;">
                    <div class="kpi-icon" style="background:#0ea5e9;"><i class="fas fa-spinner"></i></div>
                    <div><div class="text-muted fw-bold" style="font-size:10px;">IN PROGRESS</div><div class="fs-5 fw-bold"><?= $aop_kpi_progress ?></div></div>
                </div>
                <div class="kpi-box" style="border-left-color:#16a34a; background:#f0fdf4;">
                    <div class="kpi-icon" style="background:#16a34a;"><i class="fas fa-check-circle"></i></div>
                    <div><div class="text-muted fw-bold" style="font-size:10px;">COMPLETED / UPLOADED</div><div class="fs-5 fw-bold"><?= $aop_kpi_completed ?></div></div>
                </div>
                <div class="kpi-box" style="border-left-color:#8b5cf6; background:#f5f3ff;">
                    <div class="kpi-icon" style="background:#8b5cf6;"><i class="fas fa-file-invoice-dollar"></i></div>
                    <div><div class="text-muted fw-bold" style="font-size:10px;">BILLED JOBS</div><div class="fs-5 fw-bold"><?= $aop_kpi_billed ?></div></div>
                </div>
            </div>

            <!-- AOP Filter Bar -->
            <div class="filter-card">
                <?php
                $aopJournalMap = [];
                foreach ($aop_filter_journal_opts as $jn) { $aopJournalMap[$jn] = $jn; }
                $aopRecDateMap = [];
                foreach ($aop_filter_rec_date_opts as $rd) { $aopRecDateMap[$rd] = formatShortDate($rd); }
                $aopProcessMap = ['Till Abstract' => 'Till Abstract', 'Full Text' => 'Full Text'];
                ?>
                <form method="GET" class="row g-2 align-items-end">
                    <input type="hidden" name="tab" value="aop">
                    <div class="col-md-2">
                        <input type="text" name="aop_search" class="form-control form-control-sm" value="<?= h($af_search) ?>" placeholder="Search Journal, Article, Pubcode...">
                    </div>
                    <div class="col-md-2">
                        <?= renderWkFilterMulti('aop_journals', 'awf_journal', 'All Journals', $aopJournalMap, $af_journals) ?>
                    </div>
                    <div class="col-md-1">
                        <?= renderWkFilterMulti('aop_rec_dates', 'awf_rec_date', 'Rec. Date', $aopRecDateMap, $af_rec_dates) ?>
                    </div>
                    <div class="col-md-2">
                        <?= renderWkFilterMulti('aop_tms', 'awf_tm', 'All Team Members', $tmMap, $af_tms) ?>
                    </div>
                    <div class="col-md-1">
                        <?= renderWkFilterMulti('aop_statuses', 'awf_status', 'All Status', $statusMap, $af_statuses) ?>
                    </div>
                    <div class="col-md-1">
                        <?= renderWkFilterMulti('aop_processes', 'awf_process', 'All Process', $aopProcessMap, $af_processes) ?>
                    </div>
                    <div class="col-md-1">
                        <?= renderWkFilterMulti('aop_img_tms', 'awf_img', 'Image', $tmMap, $af_img_tms) ?>
                    </div>
                    <div class="col-md-1">
                        <?= renderWkFilterMulti('aop_aop_tms', 'awf_aop', 'AOP', $tmMap, $af_aop_tms, true) ?>
                    </div>
                    <div class="col-md-1">
                        <?= renderWkFilterMulti('aop_qc_tms', 'awf_qc', 'AOP QC', $tmMap, $af_qc_tms, true) ?>
                    </div>
                    <div class="col-md-12 d-flex justify-content-end gap-2 mt-1">
                        <button type="submit" class="btn btn-primary btn-sm px-3"><i class="fas fa-filter me-1"></i> Apply Filters</button>
                        <a href="wk_jats_process.php?tab=aop" class="btn btn-outline-secondary btn-sm px-3"><i class="fas fa-undo me-1"></i> Reset</a>
                    </div>
                </form>
            </div>

            <!-- AOP Table -->
            <div class="table-card">
                <div class="table-scroll">
                    <table id="aopTable" class="table table-bordered table-hover mb-0">
                        <thead>
                            <tr>
                                <th>S.NO</th>
                                <th>REC. DATE</th>
                                <th>JOURNAL</th>
                                <th>ARTICLE NAME</th>
                                <th>PUBCODE</th>
                                <th>ISSN</th>
                                <th>PAGES</th>
                                <th>INPUT PATH</th>
                                <th>PE'S</th>
                                <th>MAIL REFERENCE</th>
                                <th>STATUS</th>
                                <th>PUBLISHED DATE</th>
                                <th>PROCESS</th>
                                <th>IMAGE PATH</th>
                                <th>IMAGE</th>
                                <th>AOP</th>
                                <th>AOP QC</th>
                                <th>DES. DATE</th>
                                <th>TAT</th>
                                <th>BILLED</th>
                                <th class="act-col">ACT.</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($aop_jobs)): ?>
                                <tr>
                                    <td colspan="21" class="text-center py-4 text-muted">
                                        <i class="fas fa-inbox fa-2x mb-2 d-block"></i>
                                        No AOP Process jobs found. Click <strong>Add New Job</strong> or <strong>Import Excel</strong> to get started.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php $asno = 1; foreach ($aop_jobs as $arow):
                                    $arowJson = htmlspecialchars(json_encode($arow), ENT_QUOTES, 'UTF-8');
                                ?>
                                <tr>
                                    <td class="fw-bold"><?= $asno++ ?></td>
                                    <td><?= formatShortDate($arow['rec_date']) ?></td>
                                    <td class="text-start fw-semibold"><?= h($arow['journal_name']) ?: '—' ?></td>
                                    <td><?= h($arow['article_name']) ?: '—' ?></td>
                                    <td><span class="badge bg-light text-dark border"><?= h($arow['pubcode']) ?: '—' ?></span></td>
                                    <td><?= h($arow['issn']) ?: '—' ?></td>
                                    <td class="fw-bold"><?= (int)$arow['pages'] ?></td>
                                    <td class="text-start" style="max-width:160px; overflow:hidden; text-overflow:ellipsis;" title="<?= h($arow['path']) ?>"><?= h($arow['path']) ?: '—' ?></td>
                                    <td><?= h($arow['pes']) ?: '—' ?></td>
                                    <td class="text-start" style="max-width:180px; overflow:hidden; text-overflow:ellipsis;" title="<?= h($arow['mail_reference']) ?>"><?= h($arow['mail_reference']) ?: '—' ?></td>
                                    <td>
                                        <?php
                                        $stStyle = 'background-color: #6c757d; color: #fff;';
                                        $stLow = strtolower(trim((string)$arow['status']));
                                        if (in_array($stLow, ['uploaded', 'completed', 'despatched'], true)) {
                                            $stStyle = 'background-color: #198754; color: #fff;';
                                        } elseif (in_array($stLow, ['in progress', 'in-process', 'inprocess'], true)) {
                                            $stStyle = 'background-color: #fd7e14; color: #fff;';
                                        } elseif ($stLow === 'need to assign') {
                                            $stStyle = 'background-color: #0d6efd; color: #fff;';
                                        } elseif ($stLow === 'query') {
                                            $stStyle = 'background-color: #dc3545; color: #fff;';
                                        } elseif ($stLow === 'pnr') {
                                            $stStyle = 'background-color: #8b5cf6; color: #fff;';
                                        } elseif ($stLow === 'package send') {
                                            $stStyle = 'background-color: #0ea5e9; color: #fff;';
                                        } elseif ($stLow === 'hold') {
                                            $stStyle = 'background-color: #6c757d; color: #fff;';
                                        }
                                        ?>
                                        <span class="badge rounded-pill px-2 py-1" style="<?= $stStyle ?>"><?= h($arow['status']) ?></span>
                                    </td>
                                    <td><?= h($arow['published_date']) ?: '—' ?></td>
                                    <td><span class="badge bg-info text-dark"><?= h($arow['process_type']) ?: '—' ?></span></td>
                                    <td class="text-start" style="max-width:160px; overflow:hidden; text-overflow:ellipsis;" title="<?= h($arow['image_path'] ?? '') ?>"><?= h($arow['image_path'] ?? '') ?: '—' ?></td>
                                    <?php
                                    foreach (['image_user', 'aop_user', 'aop_qc_user'] as $aCol):
                                        $aVal = $arow[$aCol] ?? '';
                                    ?>
                                    <td class="<?= getStageBadgeClass($aVal) ?>"><?= renderStageVal($aVal) ?></td>
                                    <?php endforeach; ?>
                                    <?php
                                    $aopAllDoneRow = areAllAopStagesCompleted($arow);
                                    $aopTatDisplay = trim((string)($arow['tat'] ?? ''));
                                    if ($aopTatDisplay === '' && $aopAllDoneRow) {
                                        $aopTatDisplay = calcWkTatDays($arow['rec_date'], $arow['des_date']);
                                    }
                                    ?>
                                    <td><?= $aopAllDoneRow ? formatShortDate($arow['des_date']) : '—' ?></td>
                                    <td>
                                        <?php if ($aopTatDisplay !== '' && $aopTatDisplay !== '—'): ?>
                                            <span class="badge rounded-pill px-2 py-1" style="background-color:#fee2e2; color:#b91c1c; border:1px solid #fecaca; font-weight:700;"><?= h($aopTatDisplay) ?></span>
                                        <?php else: ?>
                                            —
                                        <?php endif; ?>
                                    </td>
                                    <td><?= h($arow['billed']) !== '' ? h($arow['billed']) : '—' ?></td>
                                    <td class="act-col">
                                        <div class="d-inline-flex align-items-center gap-2">
                                            <button type="button" class="btn btn-sm p-0 border-0 bg-transparent" style="color:#0d6efd;" title="Edit" onclick='openAopEditModal(<?= $arowJson ?>)'>
                                                <i class="fas fa-edit" style="font-size:14px;"></i>
                                            </button>
                                            <button type="button" class="btn btn-sm p-0 border-0 bg-transparent" style="color:#dc3545;" title="Delete" onclick="openAopDeleteModal(<?= (int)$arow['id'] ?>, '<?= h(addslashes($arow['journal_name'] ?? '')) ?>')">
                                                <i class="fas fa-trash-alt" style="font-size:14px;"></i>
                                            </button>
                                            <?php if ($can_assign): ?>
                                            <button type="button" class="btn btn-sm py-0 px-2 shadow-sm" style="background-color:#ffc107 !important; border-color:#ffc107 !important; color:#000000 !important; border-radius:6px;" title="Assign TM" onclick='openAopAssignModal(<?= $arowJson ?>)'>
                                                <i class="fas fa-user-tag" style="color:#000000 !important;"></i>
                                            </button>
                                            <?php endif; ?>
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

        <div class="tab-pane fade" id="tab-pmc-pane" role="tabpanel">
            <iframe id="pmcJatsFrame" src="wk_pmc_jats_process.php" style="width:100%; border:none; min-height: 820px; background: transparent;"></iframe>
        </div>
    </div>
</div>

<!-- Add / Edit Job Modal -->
<div class="modal fade" id="jobModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="POST" class="modal-content">
            <input type="hidden" name="action" value="save_job">
            <input type="hidden" name="id" id="job_id" value="0">
            <div class="modal-header bg-dark text-white py-2">
                <h6 class="modal-title mb-0" id="jobModalTitle">Add New WK JATS Job</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-2">
                    <div class="col-md-4"><label class="form-label fw-semibold mb-0">Rec. Date</label><input type="date" name="rec_date" id="f_rec_date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>"></div>
                    <div class="col-md-4"><label class="form-label fw-semibold mb-0">Journal *</label><input type="text" name="journal_name" id="f_journal_name" class="form-control form-control-sm" required></div>
                    <div class="col-md-4"><label class="form-label fw-semibold mb-0">Year_Volume_Issue</label><input type="text" name="year_volume_issue" id="f_year_volume_issue" class="form-control form-control-sm"></div>
                    <div class="col-md-3"><label class="form-label fw-semibold mb-0">Pubcode</label><input type="text" name="pubcode" id="f_pubcode" class="form-control form-control-sm"></div>
                    <div class="col-md-3"><label class="form-label fw-semibold mb-0">ISSN</label><input type="text" name="issn" id="f_issn" class="form-control form-control-sm"></div>
                    <div class="col-md-3"><label class="form-label fw-semibold mb-0">Pages</label><input type="number" name="pages" id="f_pages" class="form-control form-control-sm" value="0"></div>
                    <div class="col-md-3"><label class="form-label fw-semibold mb-0">PE's</label><input type="text" name="pes" id="f_pes" class="form-control form-control-sm"></div>
                    <div class="col-md-4"><label class="form-label fw-semibold mb-0">Input Path</label><input type="text" name="path" id="f_path" class="form-control form-control-sm"></div>
                    <div class="col-md-4"><label class="form-label fw-semibold mb-0">Image Path</label><input type="text" name="image_path" id="f_image_path" class="form-control form-control-sm"></div>
                    <div class="col-md-4"><label class="form-label fw-semibold mb-0">Mail Reference</label><input type="text" name="mail_reference" id="f_mail_reference" class="form-control form-control-sm"></div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold mb-0">Process</label>
                        <select name="process_type" id="f_process_type" class="form-select form-select-sm">
                            <?php foreach (['SSR', 'OCR -Full Text', 'DOAJ', 'OCR-Till Abstract'] as $pr): ?>
                                <option value="<?= h($pr) ?>"><?= h($pr) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold mb-0">Status</label>
                        <select name="status" id="f_status" class="form-select form-select-sm">
                            <?php foreach (['Need to Assign', 'In Progress', 'Inprocess', 'Uploaded', 'Completed', 'Hold', 'Query', 'PNR', 'Package Send'] as $stOpt): ?>
                                <option value="<?= h($stOpt) ?>"><?= h($stOpt) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4"><label class="form-label fw-semibold mb-0">Published Date</label><input type="text" name="published_date" id="f_published_date" class="form-control form-control-sm" placeholder="e.g., 26th November 2026"></div>
                    <div class="col-md-4"><label class="form-label fw-semibold mb-0">Des. Date</label><input type="date" name="des_date" id="f_des_date" class="form-control form-control-sm"></div>
                    <div class="col-md-4"><label class="form-label fw-semibold mb-0">TAT</label><input type="text" name="tat" id="f_tat" class="form-control form-control-sm"></div>
                    <div class="col-md-4"><label class="form-label fw-semibold mb-0">Billed</label><input type="text" name="billed" id="f_billed" class="form-control form-control-sm"></div>
                </div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-save me-1"></i> Save Job</button>
            </div>
        </form>
    </div>
</div>

<!-- Assign Tasks to Team Members Modal (UQ Process Style) -->
<div class="modal fade" id="assignModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="POST" class="modal-content" id="assignForm">
            <input type="hidden" name="action" value="assign_tm">
            <input type="hidden" name="id" id="assign_job_id" value="0">

            <div class="modal-header text-white py-2" style="background-color: #5e6b77;">
                <h5 class="modal-title mb-0" style="font-size: 16px;">
                    <i class="fas fa-user-tag me-2"></i>Assign Tasks to Team Members
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body py-3 bg-light">
                <p class="text-muted small mb-3">
                    <i class="fas fa-info-circle"></i> Select the responsible team member for each sub-task.
                    <strong>(Assigning tasks will set the Job Status to 'In Progress')</strong>
                </p>

                <?php
                function renderWkUserDropdown($name, $id, $label, $emp_list) {
                    $html = '<div class="col-md-4 mb-3">';
                    $html .= '<label class="form-label fw-bold">' . h($label) . '</label>';
                    $html .= '<div class="dropdown w-100 assign-multi-wrap" id="' . $id . '_wrap" style="position: relative;">';
                    $html .= '<button type="button" id="' . $id . '_btn" class="btn btn-white border form-select text-start text-truncate assign-multi-btn" style="background-color: #fff; height: 31px; font-size: 12.5px; padding: 4px 24px 4px 8px;">';
                    $html .= '<span id="' . $id . '_text" class="text-truncate">-- Unassigned --</span>';
                    $html .= '</button>';
                    $html .= '<ul class="dropdown-menu p-2 shadow-sm assign-multi-menu" id="' . $id . '_menu" style="top: 100%; left: 0; margin-top: 2px; min-width: 100%; width: max-content; max-height: none; overflow-y: visible; font-size: 11.5px; z-index: 1095;">';
                    $html .= '<li class="d-flex justify-content-between align-items-center px-2 pb-1 mb-1 border-bottom">';
                    $html .= '<span class="text-muted fw-bold" style="font-size: 10.5px;">SELECT TMs</span>';
                    $html .= '<a href="javascript:void(0)" class="text-danger small text-decoration-none assign-clear-link" data-target="' . $id . '" style="font-size: 10.5px;">Clear</a>';
                    $html .= '</li>';
                    foreach ($emp_list as $idx => $em) {
                        $val = $em['username'];
                        $display = $em['name'] . ' (' . $em['username'] . ')';
                        $chkId = $id . '_tm_' . $idx;
                        $html .= '<li class="px-2" style="padding-top: 0; padding-bottom: 0; line-height: 1.35;">';
                        $html .= '<div class="form-check mb-0">';
                        $html .= '<input class="form-check-input assign-tm-check" type="checkbox" name="' . h($name) . '[]" value="' . h($val) . '" data-label="' . h($em['name']) . '" data-target="' . $id . '" id="' . $chkId . '">';
                        $html .= '<label class="form-check-label w-100 text-nowrap" for="' . $chkId . '" style="cursor: pointer;">' . h($display) . '</label>';
                        $html .= '</div></li>';
                    }
                    $html .= '<li class="px-2 border-top mt-1 pt-1">';
                    $html .= '<div class="form-check mb-0">';
                    $html .= '<input class="form-check-input assign-na-check" type="checkbox" name="' . h($name) . '[]" value="N/A" data-label="N/A" data-target="' . $id . '" id="' . $id . '_tm_na">';
                    $html .= '<label class="form-check-label w-100 text-muted" for="' . $id . '_tm_na" style="cursor: pointer;">N/A</label>';
                    $html .= '</div></li>';
                    $html .= '</ul></div></div>';
                    return $html;
                }
                ?>

                <div class="row g-2">
                    <?= renderWkUserDropdown('image_user', 'assign_image', 'IMAGE', $emp_list) ?>
                    <?= renderWkUserDropdown('xml_medium_user', 'assign_xml_medium', 'XML Medium', $emp_list) ?>
                    <?= renderWkUserDropdown('xml_complex_user', 'assign_xml_complex', 'XML Complex', $emp_list) ?>
                    <?= renderWkUserDropdown('xml_qc_user', 'assign_xml_qc', 'XML QC', $emp_list) ?>
                    <?= renderWkUserDropdown('ocr_user', 'assign_ocr', 'OCR', $emp_list) ?>
                    <?= renderWkUserDropdown('ocr_qc_user', 'assign_ocr_qc', 'OCR QC', $emp_list) ?>
                    <?= renderWkUserDropdown('doaj_user', 'assign_doaj', 'DOAJ', $emp_list) ?>
                    <?= renderWkUserDropdown('doaj_qc_user', 'assign_doaj_qc', 'DOAJ QC', $emp_list) ?>
                </div>
            </div>

            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm fw-bold">
                    <i class="fas fa-check-circle me-1"></i> Save Assignments
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Delete Modal -->
<div class="modal fade" id="deleteModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-sm">
        <form method="POST" class="modal-content">
            <input type="hidden" name="action" value="delete_job">
            <input type="hidden" name="id" id="del_job_id" value="0">
            <div class="modal-header bg-danger text-white py-2">
                <h6 class="modal-title mb-0">Confirm Delete</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                Are you sure you want to delete <strong id="delJobName"></strong>?
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-danger btn-sm">Delete</button>
            </div>
        </form>
    </div>
</div>

<!-- Import Excel Modal -->
<div class="modal fade" id="importModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" id="importExcelForm" class="modal-content">
            <input type="hidden" name="action" value="import_excel_json">
            <input type="hidden" name="rows_json" id="import_rows_json" value="[]">
            <div class="modal-header bg-success text-white py-2">
                <h6 class="modal-title mb-0"><i class="fas fa-file-excel me-2"></i>Import WK JATS Excel</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-semibold">Select Excel / CSV File (.xlsx, .xls, .csv)</label>
                    <input type="file" id="importExcelInput" class="form-control form-control-sm" accept=".xlsx,.xls,.csv" required>
                </div>
                <div class="alert alert-light border small mb-2">
                    <strong>Expected Columns:</strong> Rec. Date, Journal, Year_Volume_Issue, Pubcode, ISSN, Pages, Path, PE's, Mail Reference, Status, Published Date, Process, Image, EQ/Permalink, Reference, Content, QC, Des. Date, TAT, Billed
                </div>
                <a href="wk_jats_process.php?action=download_sample" class="btn btn-sm btn-outline-primary">
                    <i class="fas fa-download me-1"></i> Download Sample Excel
                </a>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-success btn-sm"><i class="fas fa-upload me-1"></i> Import</button>
            </div>
        </form>
    </div>
</div>

<!-- AOP Add / Edit Job Modal -->
<div class="modal fade" id="aopJobModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="POST" class="modal-content">
            <input type="hidden" name="action" value="aop_save_job">
            <input type="hidden" name="id" id="aop_job_id" value="0">
            <div class="modal-header bg-dark text-white py-2">
                <h6 class="modal-title mb-0" id="aopJobModalTitle">Add New AOP Job</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-2">
                    <div class="col-md-4"><label class="form-label fw-semibold mb-0">Rec. Date</label><input type="date" name="rec_date" id="af_rec_date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>"></div>
                    <div class="col-md-4"><label class="form-label fw-semibold mb-0">Journal *</label><input type="text" name="journal_name" id="af_journal_name" class="form-control form-control-sm" required></div>
                    <div class="col-md-4"><label class="form-label fw-semibold mb-0">Article Name</label><input type="text" name="article_name" id="af_article_name" class="form-control form-control-sm"></div>
                    <div class="col-md-3"><label class="form-label fw-semibold mb-0">Pubcode</label><input type="text" name="pubcode" id="af_pubcode" class="form-control form-control-sm"></div>
                    <div class="col-md-3"><label class="form-label fw-semibold mb-0">ISSN</label><input type="text" name="issn" id="af_issn" class="form-control form-control-sm"></div>
                    <div class="col-md-3"><label class="form-label fw-semibold mb-0">Pages</label><input type="number" name="pages" id="af_pages" class="form-control form-control-sm" value="0"></div>
                    <div class="col-md-3"><label class="form-label fw-semibold mb-0">PE's</label><input type="text" name="pes" id="af_pes" class="form-control form-control-sm"></div>
                    <div class="col-md-4"><label class="form-label fw-semibold mb-0">Input Path</label><input type="text" name="path" id="af_path" class="form-control form-control-sm"></div>
                    <div class="col-md-4"><label class="form-label fw-semibold mb-0">Image Path</label><input type="text" name="image_path" id="af_image_path" class="form-control form-control-sm"></div>
                    <div class="col-md-4"><label class="form-label fw-semibold mb-0">Mail Reference</label><input type="text" name="mail_reference" id="af_mail_reference" class="form-control form-control-sm"></div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold mb-0">Process</label>
                        <select name="process_type" id="af_process_type" class="form-select form-select-sm">
                            <option value="Till Abstract">Till Abstract</option>
                            <option value="Full Text">Full Text</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold mb-0">Status</label>
                        <select name="status" id="af_status" class="form-select form-select-sm">
                            <?php foreach (['Need to Assign', 'In Progress', 'Inprocess', 'Uploaded', 'Completed', 'Hold', 'Query', 'PNR', 'Package Send'] as $stOpt): ?>
                                <option value="<?= h($stOpt) ?>"><?= h($stOpt) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4"><label class="form-label fw-semibold mb-0">Published Date</label><input type="text" name="published_date" id="af_published_date" class="form-control form-control-sm" placeholder="e.g., 26th November 2026"></div>
                    <div class="col-md-4"><label class="form-label fw-semibold mb-0">Des. Date</label><input type="date" name="des_date" id="af_des_date" class="form-control form-control-sm"></div>
                    <div class="col-md-4"><label class="form-label fw-semibold mb-0">TAT</label><input type="text" name="tat" id="af_tat" class="form-control form-control-sm"></div>
                    <div class="col-md-4"><label class="form-label fw-semibold mb-0">Billed</label><input type="text" name="billed" id="af_billed" class="form-control form-control-sm"></div>
                </div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-save me-1"></i> Save Job</button>
            </div>
        </form>
    </div>
</div>

<!-- AOP Assign Tasks to Team Members Modal -->
<div class="modal fade" id="aopAssignModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="POST" class="modal-content" id="aopAssignForm">
            <input type="hidden" name="action" value="aop_assign_tm">
            <input type="hidden" name="id" id="aop_assign_job_id" value="0">

            <div class="modal-header text-white py-2" style="background-color: #5e6b77;">
                <h5 class="modal-title mb-0" style="font-size: 16px;">
                    <i class="fas fa-user-tag me-2"></i>Assign AOP Tasks to Team Members
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body py-3 bg-light">
                <p class="text-muted small mb-3">
                    <i class="fas fa-info-circle"></i> Select the responsible team member for each sub-task.
                    <strong>(Assigning tasks will set the Job Status to 'In Progress')</strong>
                </p>

                <div class="row g-2">
                    <?= renderWkUserDropdown('image_user', 'aop_assign_image', 'IMAGE', $emp_list) ?>
                    <?= renderWkUserDropdown('aop_user', 'aop_assign_aop', 'AOP', $emp_list) ?>
                    <?= renderWkUserDropdown('aop_qc_user', 'aop_assign_aop_qc', 'AOP QC', $emp_list) ?>
                </div>
            </div>

            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm fw-bold">
                    <i class="fas fa-check-circle me-1"></i> Save Assignments
                </button>
            </div>
        </form>
    </div>
</div>

<!-- AOP Delete Modal -->
<div class="modal fade" id="aopDeleteModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-sm">
        <form method="POST" class="modal-content">
            <input type="hidden" name="action" value="aop_delete_job">
            <input type="hidden" name="id" id="aop_del_job_id" value="0">
            <div class="modal-header bg-danger text-white py-2">
                <h6 class="modal-title mb-0">Confirm Delete</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                Are you sure you want to delete <strong id="aopDelJobName"></strong>?
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-danger btn-sm">Delete</button>
            </div>
        </form>
    </div>
</div>

<!-- AOP Import Excel Modal -->
<div class="modal fade" id="aopImportModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" id="aopImportExcelForm" class="modal-content">
            <input type="hidden" name="action" value="aop_import_excel_json">
            <input type="hidden" name="rows_json" id="aop_import_rows_json" value="[]">
            <div class="modal-header bg-success text-white py-2">
                <h6 class="modal-title mb-0"><i class="fas fa-file-excel me-2"></i>Import AOP Process Excel</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-semibold">Select Excel / CSV File (.xlsx, .xls, .csv)</label>
                    <input type="file" id="aopImportExcelInput" class="form-control form-control-sm" accept=".xlsx,.xls,.csv" required>
                </div>
                <div class="alert alert-light border small mb-2">
                    <strong>Expected Columns:</strong> Rec. Date, Journal, Article Name, Pubcode, ISSN, Pages, Input Path, PE's, Mail Reference, Status, Published Date, Process, Image Path, Image, AOP, AOP QC, Des. Date, TAT, Billed
                </div>
                <a href="wk_jats_process.php?action=aop_download_sample" class="btn btn-sm btn-outline-primary">
                    <i class="fas fa-download me-1"></i> Download Sample Excel
                </a>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-success btn-sm"><i class="fas fa-upload me-1"></i> Import</button>
            </div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.sheetjs.com/xlsx-0.20.3/package/dist/xlsx.full.min.js"></script>
<script>
// Filter Multi-Select Dropdown Handlers
function updateWkFilterMultiText(targetId) {
    const btn = document.getElementById(targetId + '_btn');
    const textEl = document.getElementById(targetId + '_text');
    if (!btn || !textEl) return;
    const ph = btn.dataset.placeholder || 'Select';
    const checked = Array.from(document.querySelectorAll('.wk-filter-chk[data-target="' + targetId + '"]:checked'));
    if (checked.length === 0) {
        textEl.textContent = ph;
    } else if (checked.length === 1) {
        textEl.textContent = checked[0].dataset.label || checked[0].value;
    } else {
        textEl.textContent = checked.length + ' Selected';
    }
}

document.addEventListener('click', function(e) {
    const fBtn = e.target.closest('.wk-filter-multi-btn');
    if (fBtn) {
        const wrap = fBtn.closest('.wk-filter-multi-wrap');
        const menu = wrap ? wrap.querySelector('.wk-filter-multi-menu') : null;
        document.querySelectorAll('.wk-filter-multi-menu').forEach(m => {
            if (m !== menu) m.classList.remove('show');
        });
        if (menu) menu.classList.toggle('show');
        return;
    }
    if (e.target.closest('.wk-filter-multi-menu')) {
        const clr = e.target.closest('.wk-filter-clear');
        if (clr) {
            const tid = clr.dataset.target;
            document.querySelectorAll('.wk-filter-chk[data-target="' + tid + '"]').forEach(c => c.checked = false);
            updateWkFilterMultiText(tid);
        }
        return;
    }
    document.querySelectorAll('.wk-filter-multi-menu').forEach(m => m.classList.remove('show'));
});

document.addEventListener('change', function(e) {
    if (e.target.classList.contains('wk-filter-chk')) {
        updateWkFilterMultiText(e.target.dataset.target);
    }
});

function openAddModal() {
    document.getElementById('jobModalTitle').textContent = 'Add New SSR Job';
    document.getElementById('job_id').value = 0;
    document.getElementById('f_rec_date').value = '<?= date('Y-m-d') ?>';
    ['journal_name','year_volume_issue','pubcode','issn','path','image_path','pes','mail_reference','published_date','des_date','tat','billed'].forEach(f => {
        document.getElementById('f_' + f).value = '';
    });
    document.getElementById('f_pages').value = 0;
    document.getElementById('f_process_type').value = 'SSR';
    document.getElementById('f_status').value = 'Need to Assign';
    new bootstrap.Modal(document.getElementById('jobModal')).show();
}

function openEditModal(row) {
    document.getElementById('jobModalTitle').textContent = 'Edit SSR Job';
    document.getElementById('job_id').value = row.id || 0;
    document.getElementById('f_rec_date').value = row.rec_date || '';
    document.getElementById('f_journal_name').value = row.journal_name || '';
    document.getElementById('f_year_volume_issue').value = row.year_volume_issue || '';
    document.getElementById('f_pubcode').value = row.pubcode || '';
    document.getElementById('f_issn').value = row.issn || '';
    document.getElementById('f_pages').value = row.pages || 0;
    document.getElementById('f_path').value = row.path || '';
    document.getElementById('f_image_path').value = row.image_path || '';
    document.getElementById('f_pes').value = row.pes || '';
    document.getElementById('f_mail_reference').value = row.mail_reference || '';
    const prSel = document.getElementById('f_process_type');
    const rawPr = (row.process_type || '').trim();
    const mappedPr = (rawPr === 'SSR JATS' || rawPr === 'JATS' || rawPr === 'SSO') ? 'SSR' : rawPr;
    prSel.value = ['SSR', 'OCR -Full Text', 'DOAJ', 'OCR-Till Abstract'].includes(mappedPr) ? mappedPr : 'SSR';
    document.getElementById('f_status').value = row.status || 'Need to Assign';
    document.getElementById('f_published_date').value = row.published_date || '';
    document.getElementById('f_des_date').value = row.des_date || '';
    document.getElementById('f_tat').value = row.tat || '';
    document.getElementById('f_billed').value = row.billed || '';
    new bootstrap.Modal(document.getElementById('jobModal')).show();
}

function updateAssignMultiText(targetId) {
    const textEl = document.getElementById(targetId + '_text');
    if (!textEl) return;
    const naChk = document.getElementById(targetId + '_tm_na');
    if (naChk && naChk.checked) {
        textEl.textContent = 'N/A';
        return;
    }
    const checked = Array.from(document.querySelectorAll('.assign-tm-check[data-target="' + targetId + '"]:checked'));
    if (checked.length === 0) {
        textEl.textContent = '-- Unassigned --';
    } else {
        textEl.textContent = checked.map(c => c.dataset.label || c.value).join(', ');
    }
}

document.addEventListener('click', function(e) {
    const btn = e.target.closest('.assign-multi-btn');
    if (btn) {
        const wrap = btn.closest('.assign-multi-wrap');
        const menu = wrap ? wrap.querySelector('.assign-multi-menu') : null;
        document.querySelectorAll('.assign-multi-menu').forEach(m => {
            if (m !== menu) m.classList.remove('show');
        });
        if (menu) menu.classList.toggle('show');
        return;
    }
    if (e.target.closest('.assign-multi-menu')) {
        const clr = e.target.closest('.assign-clear-link');
        if (clr) {
            const tid = clr.dataset.target;
            document.querySelectorAll('.assign-tm-check[data-target="' + tid + '"]').forEach(c => c.checked = false);
            const naChk = document.getElementById(tid + '_tm_na');
            if (naChk) naChk.checked = false;
            updateAssignMultiText(tid);
        }
        return;
    }
    document.querySelectorAll('.assign-multi-menu').forEach(m => m.classList.remove('show'));
});

document.addEventListener('change', function(e) {
    if (e.target.classList.contains('assign-tm-check')) {
        const tid = e.target.dataset.target;
        const naChk = document.getElementById(tid + '_tm_na');
        if (e.target.checked && naChk) naChk.checked = false;
        updateAssignMultiText(tid);
    } else if (e.target.classList.contains('assign-na-check')) {
        const tid = e.target.dataset.target;
        if (e.target.checked) {
            document.querySelectorAll('.assign-tm-check[data-target="' + tid + '"]').forEach(c => c.checked = false);
        }
        updateAssignMultiText(tid);
    }
});

function openAssignModal(row) {
    document.getElementById('assign_job_id').value = row.id || 0;
    document.querySelectorAll('.assign-multi-menu').forEach(m => m.classList.remove('show'));

    const setDropdownVal = (id, assignedUser) => {
        const naChk = document.getElementById(id + '_tm_na');
        const tmChks = document.querySelectorAll('.assign-tm-check[data-target="' + id + '"]');
        tmChks.forEach(c => { c.checked = false; });
        if (naChk) naChk.checked = false;

        const u = (assignedUser || '').trim();
        if (u.toLowerCase() === 'n/a' || u.toLowerCase() === 'na') {
            if (naChk) naChk.checked = true;
        } else if (u !== '' && u !== '-') {
            const tokens = u.split(',').map(s => s.trim()).filter(Boolean);
            tokens.forEach(tok => {
                const firstPart = tok.split('/')[0].trim().toLowerCase();
                tmChks.forEach(c => {
                    if (c.value.toLowerCase() === firstPart || (c.dataset.label || '').toLowerCase() === firstPart) {
                        c.checked = true;
                    }
                });
            });
        }
        updateAssignMultiText(id);
    };

    setDropdownVal('assign_image', row.image_user);
    setDropdownVal('assign_xml_medium', row.xml_medium_user);
    setDropdownVal('assign_xml_complex', row.xml_complex_user);
    setDropdownVal('assign_xml_qc', row.xml_qc_user);
    setDropdownVal('assign_ocr', row.ocr_user);
    setDropdownVal('assign_ocr_qc', row.ocr_qc_user);
    setDropdownVal('assign_doaj', row.doaj_user);
    setDropdownVal('assign_doaj_qc', row.doaj_qc_user);

    new bootstrap.Modal(document.getElementById('assignModal')).show();
}

function openDeleteModal(id, name) {
    document.getElementById('del_job_id').value = id;
    document.getElementById('delJobName').textContent = name || ('Job #' + id);
    new bootstrap.Modal(document.getElementById('deleteModal')).show();
}

document.getElementById('importExcelForm').addEventListener('submit', async function(e) {
    e.preventDefault();
    const fileInput = document.getElementById('importExcelInput');
    if (!fileInput.files.length) return;
    if (typeof XLSX === 'undefined') {
        alert('Excel library failed to load.');
        return;
    }
    const buf = await fileInput.files[0].arrayBuffer();
    const wb = XLSX.read(buf, { type: 'array' });
    const firstSheet = wb.Sheets[wb.SheetNames[0]];
    const rows = XLSX.utils.sheet_to_json(firstSheet, { header: 1, raw: true, defval: '' });
    document.getElementById('import_rows_json').value = JSON.stringify(rows);
    this.submit();
});

// =========================================================================
// AOP PROCESS JS HANDLERS (Isolated from SSR)
// =========================================================================
function openAopAddModal() {
    document.getElementById('aopJobModalTitle').textContent = 'Add New AOP Job';
    document.getElementById('aop_job_id').value = 0;
    document.getElementById('af_rec_date').value = '<?= date('Y-m-d') ?>';
    ['journal_name','article_name','pubcode','issn','path','image_path','pes','mail_reference','published_date','des_date','tat','billed'].forEach(f => {
        document.getElementById('af_' + f).value = '';
    });
    document.getElementById('af_pages').value = 0;
    document.getElementById('af_process_type').value = 'Till Abstract';
    document.getElementById('af_status').value = 'Need to Assign';
    new bootstrap.Modal(document.getElementById('aopJobModal')).show();
}

function openAopEditModal(row) {
    document.getElementById('aopJobModalTitle').textContent = 'Edit AOP Job';
    document.getElementById('aop_job_id').value = row.id || 0;
    document.getElementById('af_rec_date').value = row.rec_date || '';
    document.getElementById('af_journal_name').value = row.journal_name || '';
    document.getElementById('af_article_name').value = row.article_name || '';
    document.getElementById('af_pubcode').value = row.pubcode || '';
    document.getElementById('af_issn').value = row.issn || '';
    document.getElementById('af_pages').value = row.pages || 0;
    document.getElementById('af_path').value = row.path || '';
    document.getElementById('af_image_path').value = row.image_path || '';
    document.getElementById('af_pes').value = row.pes || '';
    document.getElementById('af_mail_reference').value = row.mail_reference || '';
    const aprSel = document.getElementById('af_process_type');
    const aRawPr = (row.process_type || '').trim();
    aprSel.value = ['Till Abstract', 'Full Text'].includes(aRawPr) ? aRawPr : 'Till Abstract';
    document.getElementById('af_status').value = row.status || 'Need to Assign';
    document.getElementById('af_published_date').value = row.published_date || '';
    document.getElementById('af_des_date').value = row.des_date || '';
    document.getElementById('af_tat').value = row.tat || '';
    document.getElementById('af_billed').value = row.billed || '';
    new bootstrap.Modal(document.getElementById('aopJobModal')).show();
}

function openAopAssignModal(row) {
    document.getElementById('aop_assign_job_id').value = row.id || 0;
    document.querySelectorAll('.assign-multi-menu').forEach(m => m.classList.remove('show'));

    const setAopDropdownVal = (id, assignedUser) => {
        const naChk = document.getElementById(id + '_tm_na');
        const tmChks = document.querySelectorAll('.assign-tm-check[data-target="' + id + '"]');
        tmChks.forEach(c => { c.checked = false; });
        if (naChk) naChk.checked = false;

        const u = (assignedUser || '').trim();
        if (u.toLowerCase() === 'n/a' || u.toLowerCase() === 'na') {
            if (naChk) naChk.checked = true;
        } else if (u !== '' && u !== '-') {
            const tokens = u.split(',').map(s => s.trim()).filter(Boolean);
            tokens.forEach(tok => {
                const firstPart = tok.split('/')[0].trim().toLowerCase();
                tmChks.forEach(c => {
                    if (c.value.toLowerCase() === firstPart || (c.dataset.label || '').toLowerCase() === firstPart) {
                        c.checked = true;
                    }
                });
            });
        }
        updateAssignMultiText(id);
    };

    setAopDropdownVal('aop_assign_image', row.image_user);
    setAopDropdownVal('aop_assign_aop', row.aop_user);
    setAopDropdownVal('aop_assign_aop_qc', row.aop_qc_user);

    new bootstrap.Modal(document.getElementById('aopAssignModal')).show();
}

function openAopDeleteModal(id, name) {
    document.getElementById('aop_del_job_id').value = id;
    document.getElementById('aopDelJobName').textContent = name || ('Job #' + id);
    new bootstrap.Modal(document.getElementById('aopDeleteModal')).show();
}

document.getElementById('aopImportExcelForm').addEventListener('submit', async function(e) {
    e.preventDefault();
    const fileInput = document.getElementById('aopImportExcelInput');
    if (!fileInput.files.length) return;
    if (typeof XLSX === 'undefined') {
        alert('Excel library failed to load.');
        return;
    }
    const buf = await fileInput.files[0].arrayBuffer();
    const wb = XLSX.read(buf, { type: 'array' });
    const firstSheet = wb.Sheets[wb.SheetNames[0]];
    const rows = XLSX.utils.sheet_to_json(firstSheet, { header: 1, raw: true, defval: '' });
    document.getElementById('aop_import_rows_json').value = JSON.stringify(rows);
    this.submit();
});

(function() {
    const pmcFrame = document.getElementById('pmcJatsFrame');
    function resizePmcFrame() {
        if (!pmcFrame || !pmcFrame.contentWindow || !pmcFrame.contentWindow.document || !pmcFrame.contentWindow.document.body) return;
        const h = pmcFrame.contentWindow.document.documentElement.scrollHeight;
        if (h > 400) pmcFrame.style.height = (h + 24) + 'px';
    }
    if (pmcFrame) {
        pmcFrame.addEventListener('load', resizePmcFrame);
        const pmcTabBtn = document.getElementById('tab-pmc-btn');
        if (pmcTabBtn) {
            pmcTabBtn.addEventListener('shown.bs.tab', function() {
                setTimeout(resizePmcFrame, 60);
            });
        }
    }
})();
</script>
</body>
</html>
