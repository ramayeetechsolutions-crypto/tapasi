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

// Isolated table for WK PMC JATS Process
$mysqli->query("CREATE TABLE IF NOT EXISTS `wk_pmc_jats_jobs` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `rec_date` DATE DEFAULT NULL,
    `journal_name` VARCHAR(255) DEFAULT NULL,
    `year_volume_issue` VARCHAR(150) DEFAULT NULL,
    `pubcode` VARCHAR(100) DEFAULT NULL,
    `issn` VARCHAR(100) DEFAULT NULL,
    `pages` INT(11) DEFAULT 0,
    `workflow_type` VARCHAR(100) DEFAULT 'SSR',
    `ovid_ssr_date` DATE DEFAULT NULL,
    `pmc_sent_date` DATE DEFAULT NULL,
    `status` VARCHAR(100) DEFAULT 'Need to Assign',
    `table_user` VARCHAR(255) DEFAULT NULL,
    `content_user` VARCHAR(255) DEFAULT NULL,
    `reference_user` VARCHAR(255) DEFAULT NULL,
    `qc_user` VARCHAR(255) DEFAULT NULL,
    `table_medium_user` VARCHAR(255) DEFAULT NULL,
    `table_complex_user` VARCHAR(255) DEFAULT NULL,
    `table_qc_user` VARCHAR(255) DEFAULT NULL,
    `pmc_jats_user` VARCHAR(255) DEFAULT NULL,
    `pmc_jats_complex_user` VARCHAR(255) DEFAULT NULL,
    `pmc_jats_qc_user` VARCHAR(255) DEFAULT NULL,
    `des_date` DATE DEFAULT NULL,
    `tat` VARCHAR(50) DEFAULT NULL,
    `billed` VARCHAR(100) DEFAULT NULL,
    `pubcode_id` INT(11) DEFAULT NULL,
    `ssr_job_id` INT(11) DEFAULT NULL,
    `is_deleted` TINYINT(1) NOT NULL DEFAULT 0,
    `created_by` VARCHAR(100) DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_pmc_pubcode_id` (`pubcode_id`),
    UNIQUE KEY `uniq_ssr_job_id` (`ssr_job_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Ensure pubcode_id column & index exist on existing wk_pmc_jats_jobs table
$_chk_pc_col = $mysqli->query("SHOW COLUMNS FROM `wk_pmc_jats_jobs` LIKE 'pubcode_id'");
if ($_chk_pc_col && $_chk_pc_col->num_rows === 0) {
    @$mysqli->query("ALTER TABLE `wk_pmc_jats_jobs` ADD COLUMN `pubcode_id` INT(11) DEFAULT NULL");
}
$_chk_pc_idx = $mysqli->query("SHOW INDEX FROM `wk_pmc_jats_jobs` WHERE Key_name = 'uniq_pmc_pubcode_id'");
if ($_chk_pc_idx && $_chk_pc_idx->num_rows === 0) {
    @$mysqli->query("ALTER TABLE `wk_pmc_jats_jobs` ADD UNIQUE KEY `uniq_pmc_pubcode_id` (`pubcode_id`)");
}
$_chk_ssr_col = $mysqli->query("SHOW COLUMNS FROM `wk_pmc_jats_jobs` LIKE 'ssr_job_id'");
if ($_chk_ssr_col && $_chk_ssr_col->num_rows === 0) {
    @$mysqli->query("ALTER TABLE `wk_pmc_jats_jobs` ADD COLUMN `ssr_job_id` INT(11) DEFAULT NULL");
}
$_chk_ssr_idx = $mysqli->query("SHOW INDEX FROM `wk_pmc_jats_jobs` WHERE Key_name = 'uniq_ssr_job_id'");
if ($_chk_ssr_idx && $_chk_ssr_idx->num_rows === 0) {
    @$mysqli->query("ALTER TABLE `wk_pmc_jats_jobs` ADD UNIQUE KEY `uniq_ssr_job_id` (`ssr_job_id`)");
}
foreach ([
    'table_medium_user'     => 'VARCHAR(255) DEFAULT NULL',
    'table_complex_user'    => 'VARCHAR(255) DEFAULT NULL',
    'table_qc_user'         => 'VARCHAR(255) DEFAULT NULL',
    'pmc_jats_user'         => 'VARCHAR(255) DEFAULT NULL',
    'pmc_jats_complex_user' => 'VARCHAR(255) DEFAULT NULL',
    'pmc_jats_qc_user'      => 'VARCHAR(255) DEFAULT NULL',
    'des_date'              => 'DATE DEFAULT NULL',
    'tat'                   => 'VARCHAR(50) DEFAULT NULL',
] as $_pcol => $_pdef) {
    $_chk_pcol = $mysqli->query("SHOW COLUMNS FROM `wk_pmc_jats_jobs` LIKE '$_pcol'");
    if ($_chk_pcol && $_chk_pcol->num_rows === 0) {
        @$mysqli->query("ALTER TABLE `wk_pmc_jats_jobs` ADD COLUMN `$_pcol` $_pdef");
    }
}

// Sample Excel Download
if (isset($_GET['sample_excel']) && $_GET['sample_excel'] === '1') {
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="WK_PMC_JATS_Sample.xls"');
    echo '<html xmlns:x="urn:schemas-microsoft-com:office:excel"><head><meta charset="utf-8"></head><body><table border="1">';
    echo '<tr style="background-color:#bcbcbc; font-weight:bold; text-align:center;">';
    $sampleHeaders = [
        'Rec. Date', 'Journal', 'Year_Volume_Issue', 'Pub Code', 'ISSN', 'Pages',
        'Workflow (OVID/SSR)', 'Issues sent for OVID/SSR (Date)', 'Issues sent for PMC (Date)',
        'Status', 'Table Medium', 'Table Complex', 'Table QC', 'PMC JATS', 'PMC JATS Complex', 'PMC JATS QC',
        'TAT', 'Billed (Mon & Year)'
    ];
    foreach ($sampleHeaders as $sh) {
        echo '<th>' . h($sh) . '</th>';
    }
    echo '</tr><tr style="text-align:center;">';
    echo '<td>' . date('Y-m-d') . '</td><td>Indian Journal of Dental Research</td><td>2026_37_Suppl_01</td><td>IJDR</td><td></td><td>66</td>';
    echo '<td>SSR</td><td>' . date('Y-m-d') . '</td><td>' . date('Y-m-d') . '</td><td>Uploaded</td><td></td><td></td><td></td><td></td><td></td><td></td><td>1</td><td>Apr\'2026</td>';
    echo '</tr></table></body></html>';
    exit;
}

// Current user & TL permission
$current_user = $_SESSION['username'] ?? '';
$can_assign = true;
if ($current_user !== '') {
    $st_u = $mysqli->prepare("SELECT user_role_id FROM employee_master WHERE employee_username = ? LIMIT 1");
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

// Lookup all employees for display names
$emp_lookup = [];
$er_all = $mysqli->query("SELECT employee_username, employee_name FROM employee_master");
if ($er_all) {
    while ($r = $er_all->fetch_assoc()) {
        $u = trim((string)$r['employee_username']);
        $n = trim((string)$r['employee_name']);
        if ($u !== '') $emp_lookup[$u] = $n;
    }
}

// Fetch XML Team Members (team_id = 3) for Assign TM & Filter dropdowns
$emp_list = [];
$er = $mysqli->query("SELECT employee_username, employee_name FROM employee_master WHERE team_id = 3 ORDER BY employee_name ASC");
if ($er) {
    while ($r = $er->fetch_assoc()) {
        $u = trim((string)$r['employee_username']);
        $n = trim((string)$r['employee_name']);
        if ($u !== '') $emp_list[] = ['username' => $u, 'name' => $n];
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
        $ts = ((int)$val - 25569) * 86400;
        return gmdate('Y-m-d', $ts);
    }
    $ts = strtotime(str_replace('/', '-', $val));
    return $ts ? date('Y-m-d', $ts) : null;
}

function getStageBadgeClass($val) {
    $v = trim((string)$val);
    if (strcasecmp($v, 'N/A') === 0 || strcasecmp($v, 'NA') === 0 || strcasecmp($v, 'no Table') === 0) return 'text-muted';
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

function renderStageVal($val) {
    global $emp_lookup;
    $v = trim((string)$val);
    if (strcasecmp($v, 'N/A') === 0 || strcasecmp($v, 'NA') === 0) return 'N/A';
    if (strcasecmp($v, 'no Table') === 0) return 'no Table';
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
        $u = $parts[0] ?? '';
        if ($u !== '' && isset($emp_lookup[$u])) {
            $tok = preg_replace('/^' . preg_quote($u, '/') . '/', $emp_lookup[$u], $tok, 1);
        }
        $mapped[] = h($tok);
    }
    if (!$any_started && !empty($mapped)) {
        return 'Assigned to ' . implode(' / ', $mapped);
    }
    return implode(' / ', $mapped);
}

function areAllPmcStagesCompleted($row) {
    $stageCols = [
        'table_medium_user', 'table_complex_user', 'table_qc_user',
        'pmc_jats_user', 'pmc_jats_complex_user', 'pmc_jats_qc_user'
    ];
    $hasValid = false;
    foreach ($stageCols as $col) {
        $v = trim((string)($row[$col] ?? ''));
        if (strcasecmp($v, 'N/A') === 0 || strcasecmp($v, 'NA') === 0 || strcasecmp($v, 'no Table') === 0) {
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

function calcPmcTatDays($rec_date, $des_date) {
    $r = trim((string)$rec_date);
    $d = trim((string)$des_date);
    if ($r === '' || $r === '0000-00-00' || $d === '' || $d === '0000-00-00') return '—';
    try {
        $start_dt = new DateTime($r);
        $end_dt   = new DateTime($d);
    } catch (Exception $e) {
        return '—';
    }
    if ($end_dt < $start_dt || $start_dt == $end_dt) return '0 days';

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
    $cur->modify('+1 day');
    while ($cur <= $end_dt) {
        $dow = (int)$cur->format('w');
        $ymd = $cur->format('Y-m-d');
        $md  = $cur->format('m-d');
        if ($dow !== 0 && !isset($annual_map[$md]) && !isset($floating_map[$ymd])) {
            $days++;
        }
        $cur->modify('+1 day');
    }
    return $days . ($days === 1 ? ' day' : ' days');
}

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
        $workflow_type     = trim($_POST['workflow_type'] ?? 'SSR');
        $ovid_ssr_date     = parseFlexDate($_POST['ovid_ssr_date'] ?? '');
        $pmc_sent_date     = parseFlexDate($_POST['pmc_sent_date'] ?? '');
        $status            = trim($_POST['status'] ?? 'Need to Assign');
        $tat               = trim($_POST['tat'] ?? '');
        $billed            = trim($_POST['billed'] ?? '');

        if ($id > 0) {
            $st = $mysqli->prepare("UPDATE wk_pmc_jats_jobs SET rec_date=?, journal_name=?, year_volume_issue=?, pubcode=?, issn=?, pages=?, workflow_type=?, ovid_ssr_date=?, pmc_sent_date=?, status=?, tat=?, billed=? WHERE id=?");
            $st->bind_param("sssssissssssi", $rec_date, $journal_name, $year_volume_issue, $pubcode, $issn, $pages, $workflow_type, $ovid_ssr_date, $pmc_sent_date, $status, $tat, $billed, $id);
            $st->execute();
            $st->close();
            header("Location: wk_pmc_jats_process.php?msg=" . urlencode("WK PMC JATS job updated successfully.") . "&type=success");
            exit;
        } else {
            $st = $mysqli->prepare("INSERT INTO wk_pmc_jats_jobs (rec_date, journal_name, year_volume_issue, pubcode, issn, pages, workflow_type, ovid_ssr_date, pmc_sent_date, status, tat, billed, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $st->bind_param("sssssisssssss", $rec_date, $journal_name, $year_volume_issue, $pubcode, $issn, $pages, $workflow_type, $ovid_ssr_date, $pmc_sent_date, $status, $tat, $billed, $current_user);
            $st->execute();
            $st->close();
            header("Location: wk_pmc_jats_process.php?msg=" . urlencode("New WK PMC JATS job added successfully.") . "&type=success");
            exit;
        }
    }

    if ($act === 'delete_job') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $st = $mysqli->prepare("UPDATE wk_pmc_jats_jobs SET is_deleted = 1 WHERE id = ?");
            $st->bind_param("i", $id);
            $st->execute();
            $st->close();
        }
        header("Location: wk_pmc_jats_process.php?msg=" . urlencode("Job deleted successfully.") . "&type=warning");
        exit;
    }

    if ($act === 'assign_tm') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $cur_row = [];
            $st_cur = $mysqli->prepare("SELECT table_medium_user, table_complex_user, table_qc_user, pmc_jats_user, pmc_jats_complex_user, pmc_jats_qc_user, status FROM wk_pmc_jats_jobs WHERE id = ? LIMIT 1");
            if ($st_cur) {
                $st_cur->bind_param("i", $id);
                $st_cur->execute();
                $cur_row = $st_cur->get_result()->fetch_assoc() ?: [];
                $st_cur->close();
            }

            $today_dm = date('d-m');
            $resolveField = function($postKey, $existingVal) use ($today_dm) {
                $raw = $_POST[$postKey] ?? [];
                if (!is_array($raw)) return trim((string)$raw);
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
                    $out[] = $existingMap[$key] ?? $u;
                }
                return implode(', ', $out);
            };

            $table_medium_user     = $resolveField('table_medium_user', $cur_row['table_medium_user'] ?? '');
            $table_complex_user    = $resolveField('table_complex_user', $cur_row['table_complex_user'] ?? '');
            $table_qc_user         = $resolveField('table_qc_user', $cur_row['table_qc_user'] ?? '');
            $pmc_jats_user         = $resolveField('pmc_jats_user', $cur_row['pmc_jats_user'] ?? '');
            $pmc_jats_complex_user = $resolveField('pmc_jats_complex_user', $cur_row['pmc_jats_complex_user'] ?? '');
            $pmc_jats_qc_user      = $resolveField('pmc_jats_qc_user', $cur_row['pmc_jats_qc_user'] ?? '');

            $hasAnyAssigned = false;
            foreach ([$table_medium_user, $table_complex_user, $table_qc_user, $pmc_jats_user, $pmc_jats_complex_user, $pmc_jats_qc_user] as $sv) {
                if ($sv !== '' && strcasecmp($sv, 'N/A') !== 0) {
                    $hasAnyAssigned = true;
                    break;
                }
            }

            $allDoneAssign = areAllPmcStagesCompleted([
                'table_medium_user'     => $table_medium_user,
                'table_complex_user'    => $table_complex_user,
                'table_qc_user'         => $table_qc_user,
                'pmc_jats_user'         => $pmc_jats_user,
                'pmc_jats_complex_user' => $pmc_jats_complex_user,
                'pmc_jats_qc_user'      => $pmc_jats_qc_user,
            ]);

            $curStatus = trim((string)($cur_row['status'] ?? ''));
            if ($allDoneAssign) {
                $st = $mysqli->prepare("UPDATE wk_pmc_jats_jobs SET table_medium_user=?, table_complex_user=?, table_qc_user=?, pmc_jats_user=?, pmc_jats_complex_user=?, pmc_jats_qc_user=?, status='Completed', pmc_sent_date=COALESCE(pmc_sent_date, CURDATE()) WHERE id=?");
                $st->bind_param("ssssssi", $table_medium_user, $table_complex_user, $table_qc_user, $pmc_jats_user, $pmc_jats_complex_user, $pmc_jats_qc_user, $id);
            } elseif ($hasAnyAssigned && ($curStatus === '' || strcasecmp($curStatus, 'Need to Assign') === 0)) {
                $st = $mysqli->prepare("UPDATE wk_pmc_jats_jobs SET table_medium_user=?, table_complex_user=?, table_qc_user=?, pmc_jats_user=?, pmc_jats_complex_user=?, pmc_jats_qc_user=?, status='In Progress' WHERE id=?");
                $st->bind_param("ssssssi", $table_medium_user, $table_complex_user, $table_qc_user, $pmc_jats_user, $pmc_jats_complex_user, $pmc_jats_qc_user, $id);
            } else {
                $st = $mysqli->prepare("UPDATE wk_pmc_jats_jobs SET table_medium_user=?, table_complex_user=?, table_qc_user=?, pmc_jats_user=?, pmc_jats_complex_user=?, pmc_jats_qc_user=? WHERE id=?");
                $st->bind_param("ssssssi", $table_medium_user, $table_complex_user, $table_qc_user, $pmc_jats_user, $pmc_jats_complex_user, $pmc_jats_qc_user, $id);
            }
            $st->execute();
            $st->close();
        }
        header("Location: wk_pmc_jats_process.php?msg=" . urlencode("Team members assigned successfully.") . "&type=success");
        exit;
    }

    if ($act === 'import_excel_json') {
        $raw_json = $_POST['rows_json'] ?? '[]';
        $rows = json_decode($raw_json, true);
        $imported = 0;
        if (is_array($rows) && count($rows) > 1) {
            $st = $mysqli->prepare("INSERT INTO wk_pmc_jats_jobs (rec_date, journal_name, year_volume_issue, pubcode, issn, pages, workflow_type, ovid_ssr_date, pmc_sent_date, status, table_medium_user, table_complex_user, table_qc_user, pmc_jats_user, pmc_jats_complex_user, pmc_jats_qc_user, tat, billed, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            foreach ($rows as $idx => $r) {
                if ($idx === 0) continue;
                $journal = trim((string)($r[1] ?? ''));
                $pubcode = trim((string)($r[3] ?? ''));
                if ($journal === '' && $pubcode === '') continue;

                $rec_dt     = parseFlexDate($r[0] ?? '') ?: date('Y-m-d');
                $yvi        = trim((string)($r[2] ?? ''));
                $issn       = trim((string)($r[4] ?? ''));
                $pages      = (int)($r[5] ?? 0);
                $wf         = trim((string)($r[6] ?? '')) ?: 'SSR';
                $ovid_dt    = parseFlexDate($r[7] ?? '');
                $pmc_dt     = parseFlexDate($r[8] ?? '');
                $status     = trim((string)($r[9] ?? '')) ?: 'Need to Assign';
                $tbl_med_u  = trim((string)($r[10] ?? ''));
                $tbl_cmp_u  = trim((string)($r[11] ?? ''));
                $tbl_qc_u   = trim((string)($r[12] ?? ''));
                $pmc_u      = trim((string)($r[13] ?? ''));
                $pmc_cmp_u  = trim((string)($r[14] ?? ''));
                $pmc_qc_u   = trim((string)($r[15] ?? ''));
                $tat        = trim((string)($r[16] ?? ''));
                $billed     = trim((string)($r[17] ?? ''));

                $st->bind_param("sssssisssssssssssss", $rec_dt, $journal, $yvi, $pubcode, $issn, $pages, $wf, $ovid_dt, $pmc_dt, $status, $tbl_med_u, $tbl_cmp_u, $tbl_qc_u, $pmc_u, $pmc_cmp_u, $pmc_qc_u, $tat, $billed, $current_user);
                if ($st->execute()) $imported++;
            }
            $st->close();
        }
        header("Location: wk_pmc_jats_process.php?msg=" . urlencode("Imported {$imported} WK PMC JATS job(s) successfully.") . "&type=success");
        exit;
    }
}

// Auto-sync active entries from pubcode master into wk_pmc_jats_jobs (without touching pubcode.php)
$chk_pc = $mysqli->query("SHOW TABLES LIKE 'pubcode'");
if ($chk_pc && $chk_pc->num_rows > 0) {
    $sync_sql = "INSERT IGNORE INTO wk_pmc_jats_jobs (pubcode_id, rec_date, journal_name, pubcode, pages, workflow_type, status, created_by)
                 SELECT p.journal_id, COALESCE(DATE(p.created_date), CURDATE()), p.journal_name, p.pubcode,
                        COALESCE(p.avg_pages_per_issue, 0), 'SSR', 'Need to Assign', ?
                 FROM pubcode p
                 WHERE p.status = 'Active'";
    $st_sync = $mysqli->prepare($sync_sql);
    if ($st_sync) {
        $st_sync->bind_param("s", $current_user);
        $st_sync->execute();
        $st_sync->close();
    }
}

// Auto-sync SSR entries from SSR Process (wk_jats_jobs where process_type = 'SSR') into wk_pmc_jats_jobs
$chk_ssr = $mysqli->query("SHOW TABLES LIKE 'wk_jats_jobs'");
if ($chk_ssr && $chk_ssr->num_rows > 0) {
    // Link any pubcode-master row if its SSR Process counterpart has process_type = 'SSR'
    $mysqli->query("UPDATE IGNORE wk_pmc_jats_jobs p
                    INNER JOIN wk_jats_jobs j ON p.pubcode_id = j.pubcode_id
                    SET p.ssr_job_id = j.id
                    WHERE p.ssr_job_id IS NULL
                      AND j.pubcode_id IS NOT NULL
                      AND j.is_deleted = 0
                      AND UPPER(TRIM(COALESCE(j.process_type, ''))) = 'SSR'");

    // Insert new SSR entries immediately with default workflow_type = 'SSR'
    $sync_ssr_ins = "INSERT IGNORE INTO wk_pmc_jats_jobs
                        (ssr_job_id, rec_date, journal_name, year_volume_issue, pubcode, issn, pages, workflow_type, ovid_ssr_date, status, created_by)
                     SELECT j.id, j.des_date, j.journal_name, j.year_volume_issue, j.pubcode, j.issn, COALESCE(j.pages, 0), 'SSR', j.des_date, 'Need to Assign', ?
                     FROM wk_jats_jobs j
                     WHERE j.is_deleted = 0
                       AND UPPER(TRIM(COALESCE(j.process_type, ''))) = 'SSR'";
    $st_ssr_ins = $mysqli->prepare($sync_ssr_ins);
    if ($st_ssr_ins) {
        $st_ssr_ins->bind_param("s", $current_user);
        $st_ssr_ins->execute();
        $st_ssr_ins->close();
    }

    // Keep Journal..Pages and Rec. Date / Issues sent for OVID/SSR (Date) synced from SSR's des_date without overwriting workflow_type
    $mysqli->query("UPDATE wk_pmc_jats_jobs p
                    INNER JOIN wk_jats_jobs j ON p.ssr_job_id = j.id
                    SET p.rec_date = j.des_date,
                        p.journal_name = j.journal_name,
                        p.year_volume_issue = j.year_volume_issue,
                        p.pubcode = j.pubcode,
                        p.issn = j.issn,
                        p.pages = COALESCE(j.pages, 0),
                        p.ovid_ssr_date = j.des_date
                    WHERE j.is_deleted = 0
                      AND UPPER(TRIM(COALESCE(j.process_type, ''))) = 'SSR'");
}

// =========================================================================
// FILTERS & FETCH RECORDS
// =========================================================================
$f_search    = trim($_GET['search'] ?? '');
$f_workflows = array_values(array_filter(array_map('trim', (array)($_GET['workflows'] ?? [])), fn($v) => $v !== ''));
$f_statuses  = array_values(array_filter(array_map('trim', (array)($_GET['statuses'] ?? [])), fn($v) => $v !== ''));
$f_journals  = array_values(array_filter(array_map('trim', (array)($_GET['journals'] ?? [])), fn($v) => $v !== ''));
$f_rec_dates = array_values(array_filter(array_map('trim', (array)($_GET['rec_dates'] ?? [])), fn($v) => $v !== ''));
$f_tms       = array_values(array_filter(array_map('trim', (array)($_GET['tms'] ?? [])), fn($v) => $v !== ''));
$f_tbl_tms   = array_values(array_filter(array_map('trim', (array)($_GET['tbl_tms'] ?? [])), fn($v) => $v !== ''));
$f_cnt_tms   = array_values(array_filter(array_map('trim', (array)($_GET['cnt_tms'] ?? [])), fn($v) => $v !== ''));
$f_ref_tms   = array_values(array_filter(array_map('trim', (array)($_GET['ref_tms'] ?? [])), fn($v) => $v !== ''));
$f_qc_tms    = array_values(array_filter(array_map('trim', (array)($_GET['qc_tms'] ?? [])), fn($v) => $v !== ''));

$filter_journal_opts = [];
$jr_res = $mysqli->query("SELECT DISTINCT journal_name FROM wk_pmc_jats_jobs WHERE is_deleted = 0 AND TRIM(COALESCE(journal_name, '')) <> '' ORDER BY journal_name ASC");
if ($jr_res) {
    while ($jr = $jr_res->fetch_assoc()) $filter_journal_opts[] = trim((string)$jr['journal_name']);
}
$filter_rec_date_opts = [];
$rd_res = $mysqli->query("SELECT DISTINCT rec_date FROM wk_pmc_jats_jobs WHERE is_deleted = 0 AND rec_date IS NOT NULL ORDER BY rec_date DESC");
if ($rd_res) {
    while ($rd = $rd_res->fetch_assoc()) {
        $d_str = trim((string)$rd['rec_date']);
        if ($d_str !== '' && $d_str !== '0000-00-00') $filter_rec_date_opts[] = $d_str;
    }
}

$where = ["is_deleted = 0"];
$params = [];
$types = "";

if ($f_search !== '') {
    $where[] = "(journal_name LIKE ? OR pubcode LIKE ? OR issn LIKE ? OR year_volume_issue LIKE ? OR workflow_type LIKE ? OR billed LIKE ?)";
    $like = "%{$f_search}%";
    array_push($params, $like, $like, $like, $like, $like, $like);
    $types .= "ssssss";
}
if (!empty($f_workflows)) {
    $wOr = [];
    foreach ($f_workflows as $wf) {
        $wOr[] = "UPPER(COALESCE(workflow_type,'')) LIKE ?";
        $params[] = '%' . strtoupper($wf) . '%';
        $types .= "s";
    }
    $where[] = "(" . implode(" OR ", $wOr) . ")";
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
    foreach ($f_journals as $jv) { $params[] = $jv; $types .= "s"; }
}
if (!empty($f_rec_dates)) {
    $ph = implode(',', array_fill(0, count($f_rec_dates), '?'));
    $where[] = "rec_date IN ($ph)";
    foreach ($f_rec_dates as $dv) { $params[] = $dv; $types .= "s"; }
}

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
    if (!empty($orParts)) $where[] = "(" . implode(" OR ", $orParts) . ")";
};
$addTmFilter($f_tms, ['table_medium_user', 'table_complex_user', 'table_qc_user', 'pmc_jats_user', 'pmc_jats_complex_user', 'pmc_jats_qc_user']);
$addTmFilter($f_tbl_tms, ['table_medium_user', 'table_complex_user', 'table_qc_user']);
$addTmFilter($f_cnt_tms, ['pmc_jats_user', 'pmc_jats_complex_user']);
$addTmFilter($f_ref_tms, ['table_qc_user', 'pmc_jats_qc_user']);
$addTmFilter($f_qc_tms, ['pmc_jats_qc_user']);

$sql = "SELECT * FROM wk_pmc_jats_jobs WHERE " . implode(" AND ", $where) . " ORDER BY rec_date DESC, id DESC";
$jobs = [];
$st_list = $mysqli->prepare($sql);
if ($st_list) {
    if ($types !== '') $st_list->bind_param($types, ...$params);
    $st_list->execute();
    $jobs = $st_list->get_result()->fetch_all(MYSQLI_ASSOC);
    $st_list->close();
}

// Keep incomplete PMC JATS jobs at the top and move completed jobs to the bottom
$_pmc_pending = [];
$_pmc_done    = [];
foreach ($jobs as $_pjb) {
    if (areAllPmcStagesCompleted($_pjb)) {
        $_pmc_done[] = $_pjb;
    } else {
        $_pmc_pending[] = $_pjb;
    }
}
$jobs = array_merge($_pmc_pending, $_pmc_done);

// KPI Counters
$kpi_total     = count($jobs);
$kpi_assign    = 0;
$kpi_progress  = 0;
$kpi_completed = 0;
$kpi_billed    = 0;
foreach ($jobs as $jb) {
    $st_l = strtolower(trim((string)($jb['status'] ?? '')));
    if (in_array($st_l, ['done', 'uploaded', 'completed', 'despatched'], true)) {
        $kpi_completed++;
    } elseif (in_array($st_l, ['in progress', 'in-process', 'inprocess'], true)) {
        $kpi_progress++;
    } else {
        $kpi_assign++;
    }
    if (trim((string)($jb['billed'] ?? '')) !== '' && strtolower(trim((string)$jb['billed'])) !== 'no' && strtolower(trim((string)$jb['billed'])) !== 'pending') {
        $kpi_billed++;
    }
}

$pageTitle = "WK PMC JATS Process";
$currentPage = "wk_pmc_jats_process.php";
require 'header.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>WK PMC JATS Process</title>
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
        #wkPmcTable { border-collapse: separate; border-spacing: 0; width: 100%; font-size: 11.5px; }
        #wkPmcTable thead th {
            position: sticky; top: 0; z-index: 5; background: #5a6268; color: #fff;
            text-align: center; vertical-align: middle; font-weight: 700; padding: 8px 6px;
            border: 1px solid #495057; white-space: nowrap; font-size: 11px;
        }
        #wkPmcTable tbody td {
            padding: 6px 6px; vertical-align: middle; text-align: center;
            border: 1px solid #dee2e6; white-space: nowrap;
        }
        #wkPmcTable tbody td.bg-primary,
        #wkPmcTable tbody tr:hover td.bg-primary {
            background-color: #0d6efd !important;
            --bs-table-bg: #0d6efd !important;
            --bs-table-accent-bg: #0d6efd !important;
            color: #ffffff !important;
            font-weight: bold !important;
        }
        #wkPmcTable tbody td.bg-cell-assigned,
        #wkPmcTable tbody tr:hover td.bg-cell-assigned {
            background-color: #fd7e14 !important;
            --bs-table-bg: #fd7e14 !important;
            --bs-table-accent-bg: #fd7e14 !important;
            color: #ffffff !important;
            font-weight: bold !important;
        }
        #wkPmcTable tbody td.bg-cell-preassigned,
        #wkPmcTable tbody tr:hover td.bg-cell-preassigned {
            background-color: #c27ba0 !important;
            --bs-table-bg: #c27ba0 !important;
            --bs-table-accent-bg: #c27ba0 !important;
            color: #ffffff !important;
            font-weight: bold !important;
        }
        #wkPmcTable tbody td.bg-cell-completed,
        #wkPmcTable tbody tr:hover td.bg-cell-completed {
            background-color: #198754 !important;
            --bs-table-bg: #198754 !important;
            --bs-table-accent-bg: #198754 !important;
            color: #ffffff !important;
            font-weight: bold !important;
        }
        .act-col { position: sticky; right: 0; z-index: 3; background: #fff; border-left: 2px solid #cbd5e1 !important; }
        #wkPmcTable thead th.act-col { z-index: 6; background: #5a6268; }
        html.wk-pmc-embedded header { display: none !important; }
        html.wk-pmc-embedded body { padding-top: 0 !important; margin-top: 0 !important; }
        html.wk-pmc-embedded .main-content { margin-top: 0 !important; padding: 0 !important; }
    </style>
    <script>
        if (window.self !== window.top) {
            document.documentElement.classList.add('wk-pmc-embedded');
        }
    </script>
</head>
<body>

<div class="main-content">
    <div class="page-title-container">
        <div>
            <h5 class="mb-0 fw-bold"><i class="fas fa-project-diagram me-2"></i>WK PMC JATS Process</h5>
        </div>
        <div class="d-flex align-items-center gap-2">
            <button type="button" class="btn btn-primary btn-sm fw-semibold" onclick="openAddModal()">
                <i class="fas fa-plus me-1"></i> Add New Job
            </button>
            <button type="button" class="btn btn-success btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#importModal">
                <i class="fas fa-file-excel me-1"></i> Import Excel
            </button>
            <a href="wk_pmc_jats_process.php" class="btn btn-secondary btn-sm fw-semibold">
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
            <div><div class="text-muted fw-bold" style="font-size:10px;">COMPLETED / DONE</div><div class="fs-5 fw-bold"><?= $kpi_completed ?></div></div>
        </div>
        <div class="kpi-box" style="border-left-color:#8b5cf6; background:#f5f3ff;">
            <div class="kpi-icon" style="background:#8b5cf6;"><i class="fas fa-file-invoice-dollar"></i></div>
            <div><div class="text-muted fw-bold" style="font-size:10px;">BILLED JOBS</div><div class="fs-5 fw-bold"><?= $kpi_billed ?></div></div>
        </div>
    </div>

    <!-- Multi-Select Filter Bar -->
    <div class="filter-card">
        <?php
        function renderPmcFilterMulti($name, $id, $placeholder, $options, $selected, $alignRight = false) {
            $cnt = count($selected);
            $btnLabel = $cnt === 0 ? $placeholder : ($cnt === 1 ? $selected[0] : $cnt . ' Selected');
            if ($cnt === 1 && isset($options[$selected[0]])) $btnLabel = $options[$selected[0]];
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
        foreach ($filter_journal_opts as $jn) $journalMap[$jn] = $jn;
        $recDateMap = [];
        foreach ($filter_rec_date_opts as $rd) $recDateMap[$rd] = formatShortDate($rd);
        $tmMap = [];
        foreach ($emp_list as $em) $tmMap[$em['username']] = $em['name'] . ' (' . $em['username'] . ')';
        $statusMap = [];
        foreach (['Need to Assign', 'Inprocess', 'Done', 'Uploaded', 'Hold', 'Query', 'PNR', 'Package Send'] as $stOpt) $statusMap[$stOpt] = $stOpt;
        $wfMap = ['OVID' => 'OVID', 'SSR' => 'SSR'];
        ?>
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-2">
                <input type="text" name="search" class="form-control form-control-sm" value="<?= h($f_search) ?>" placeholder="Search Journal, Pub Code, ISSN...">
            </div>
            <div class="col-md-2">
                <?= renderPmcFilterMulti('journals', 'pf_journal', 'All Journals', $journalMap, $f_journals) ?>
            </div>
            <div class="col-md-1">
                <?= renderPmcFilterMulti('rec_dates', 'pf_rec_date', 'Rec. Date', $recDateMap, $f_rec_dates) ?>
            </div>
            <div class="col-md-2">
                <?= renderPmcFilterMulti('tms', 'pf_tm', 'All Team Members', $tmMap, $f_tms) ?>
            </div>
            <div class="col-md-1">
                <?= renderPmcFilterMulti('statuses', 'pf_status', 'All Status', $statusMap, $f_statuses) ?>
            </div>
            <div class="col-md-1">
                <?= renderPmcFilterMulti('workflows', 'pf_wf', 'Workflow', $wfMap, $f_workflows) ?>
            </div>
            <div class="col-md-1">
                <?= renderPmcFilterMulti('tbl_tms', 'pf_tbl', 'Table', $tmMap, $f_tbl_tms) ?>
            </div>
            <div class="col-md-1">
                <?= renderPmcFilterMulti('cnt_tms', 'pf_cnt', 'PMC JATS', $tmMap, $f_cnt_tms) ?>
            </div>
            <div class="col-md-1">
                <?= renderPmcFilterMulti('ref_tms', 'pf_ref', 'Table QC', $tmMap, $f_ref_tms, true) ?>
            </div>
            <div class="col-md-1">
                <?= renderPmcFilterMulti('qc_tms', 'pf_qc', 'PMC JATS QC', $tmMap, $f_qc_tms) ?>
            </div>
            <div class="col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-primary btn-sm flex-grow-1"><i class="fas fa-filter me-1"></i> Apply Filters</button>
                <a href="wk_pmc_jats_process.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-undo me-1"></i> Reset</a>
            </div>
        </form>
    </div>

    <!-- Table (Exact Requested Columns) -->
    <div class="table-card">
        <div class="table-scroll">
            <table id="wkPmcTable" class="table table-bordered table-hover mb-0">
                <thead>
                    <tr>
                        <th>S.NO</th>
                        <th>REC. DATE</th>
                        <th>JOURNAL</th>
                        <th>YEAR_VOLUME_ISSUE</th>
                        <th>PUB CODE</th>
                        <th>ISSN</th>
                        <th>PAGES</th>
                        <th>WORKFLOW (OVID/SSR)</th>
                        <th>ISSUES SENT FOR OVID/SSR (DATE)</th>
                        <th>ISSUES SENT FOR PMC (DATE)</th>
                        <th>STATUS</th>
                        <th>TABLE MEDIUM</th>
                        <th>TABLE COMPLEX</th>
                        <th>TABLE QC</th>
                        <th>PMC JATS</th>
                        <th>PMC JATS COMPLEX</th>
                        <th>PMC JATS QC</th>
                        <th>TAT</th>
                        <th>BILLED (MON &amp; YEAR)</th>
                        <th class="act-col">ACT.</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($jobs)): ?>
                        <tr>
                            <td colspan="20" class="text-center py-4 text-muted">
                                <i class="fas fa-inbox fa-2x mb-2 d-block"></i>
                                No WK PMC JATS jobs found. Click <strong>Add New Job</strong> or <strong>Import Excel</strong> to get started.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php $sno = 1; foreach ($jobs as $row):
                            $allDoneRow = areAllPmcStagesCompleted($row);
                            $rowJson = htmlspecialchars(json_encode($row), ENT_QUOTES, 'UTF-8');
                            $stStyle = 'background-color: #6c757d; color: #fff;';
                            $stLow = strtolower(trim((string)$row['status']));
                            if (in_array($stLow, ['done', 'uploaded', 'completed', 'despatched'], true)) {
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
                            }
                        ?>
                        <tr>
                            <td class="fw-bold"><?= $sno++ ?></td>
                            <td><?= formatShortDate($row['rec_date']) ?></td>
                            <td class="text-start fw-semibold"><?= h($row['journal_name']) ?: '—' ?></td>
                            <td><?= h($row['year_volume_issue']) ?: '—' ?></td>
                            <td><span class="badge bg-light text-dark border"><?= h($row['pubcode']) ?: '—' ?></span></td>
                            <td><?= h($row['issn']) ?: '—' ?></td>
                            <td class="fw-bold"><?= (int)$row['pages'] ?></td>
                            <td><span class="badge bg-info text-dark"><?= h($row['workflow_type']) ?: '—' ?></span></td>
                            <td><?= formatShortDate($row['ovid_ssr_date']) ?></td>
                            <td><?= $allDoneRow ? formatShortDate($row['pmc_sent_date']) : '—' ?></td>
                            <td><span class="badge rounded-pill px-2 py-1" style="<?= $stStyle ?>"><?= h($row['status']) ?></span></td>
                            <?php foreach (['table_medium_user', 'table_complex_user', 'table_qc_user', 'pmc_jats_user', 'pmc_jats_complex_user', 'pmc_jats_qc_user'] as $sCol):
                                $sVal = $row[$sCol] ?? '';
                            ?>
                                <td class="<?= getStageBadgeClass($sVal) ?>"><?= renderStageVal($sVal) ?></td>
                            <?php endforeach; ?>
                            <?php
                            $tatDisplay = trim((string)($row['tat'] ?? ''));
                            if ($tatDisplay === '' && $allDoneRow) {
                                $tatDisplay = calcPmcTatDays($row['rec_date'], $row['pmc_sent_date'] ?? '');
                            }
                            ?>
                            <td>
                                <?php if ($tatDisplay !== '' && $tatDisplay !== '—'): ?>
                                    <span class="badge rounded-pill px-2 py-1" style="background-color:#fee2e2; color:#b91c1c; border:1px solid #fecaca; font-weight:700;"><?= h($tatDisplay) ?></span>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>
                            <td><?= trim((string)$row['billed']) !== '' ? h($row['billed']) : '—' ?></td>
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

<!-- Add / Edit Job Modal -->
<div class="modal fade" id="jobModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="POST" class="modal-content">
            <input type="hidden" name="action" value="save_job">
            <input type="hidden" name="id" id="job_id" value="0">
            <div class="modal-header bg-dark text-white py-2">
                <h6 class="modal-title mb-0" id="jobModalTitle">Add New WK PMC JATS Job</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-2">
                    <div class="col-md-4"><label class="form-label fw-semibold mb-0">Rec. Date</label><input type="date" name="rec_date" id="f_rec_date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>"></div>
                    <div class="col-md-4"><label class="form-label fw-semibold mb-0">Journal *</label><input type="text" name="journal_name" id="f_journal_name" class="form-control form-control-sm" required></div>
                    <div class="col-md-4"><label class="form-label fw-semibold mb-0">Year_Volume_Issue</label><input type="text" name="year_volume_issue" id="f_year_volume_issue" class="form-control form-control-sm"></div>
                    <div class="col-md-3"><label class="form-label fw-semibold mb-0">Pub Code</label><input type="text" name="pubcode" id="f_pubcode" class="form-control form-control-sm"></div>
                    <div class="col-md-3"><label class="form-label fw-semibold mb-0">ISSN</label><input type="text" name="issn" id="f_issn" class="form-control form-control-sm"></div>
                    <div class="col-md-3"><label class="form-label fw-semibold mb-0">Pages</label><input type="number" name="pages" id="f_pages" class="form-control form-control-sm" value="0"></div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold mb-0">Workflow (OVID/SSR)</label>
                        <select name="workflow_type" id="f_workflow_type" class="form-select form-select-sm">
                            <option value="SSR">SSR</option>
                            <option value="OVID">OVID</option>
                        </select>
                    </div>
                    <div class="col-md-4"><label class="form-label fw-semibold mb-0">Issues sent for OVID/SSR (Date)</label><input type="date" name="ovid_ssr_date" id="f_ovid_ssr_date" class="form-control form-control-sm"></div>
                    <div class="col-md-4"><label class="form-label fw-semibold mb-0">Issues sent for PMC (Date)</label><input type="date" name="pmc_sent_date" id="f_pmc_sent_date" class="form-control form-control-sm"></div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold mb-0">Status</label>
                        <select name="status" id="f_status" class="form-select form-select-sm">
                            <?php foreach (['Need to Assign', 'In Progress', 'Uploaded', 'Hold', 'Query', 'PNR', 'Package Send'] as $stOpt): ?>
                                <option value="<?= h($stOpt) ?>"><?= h($stOpt) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4"><label class="form-label fw-semibold mb-0">TAT</label><input type="text" name="tat" id="f_tat" class="form-control form-control-sm"></div>
                    <div class="col-md-4"><label class="form-label fw-semibold mb-0">Billed (Mon &amp; Year)</label><input type="text" name="billed" id="f_billed" class="form-control form-control-sm" placeholder="e.g., Apr'2026"></div>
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
                function renderPmcUserDropdown($name, $id, $label, $emp_list) {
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
                    <?= renderPmcUserDropdown('table_medium_user', 'assign_table_medium', 'Table Medium', $emp_list) ?>
                    <?= renderPmcUserDropdown('table_complex_user', 'assign_table_complex', 'Table Complex', $emp_list) ?>
                    <?= renderPmcUserDropdown('table_qc_user', 'assign_table_qc', 'Table QC', $emp_list) ?>
                    <?= renderPmcUserDropdown('pmc_jats_user', 'assign_pmc_jats', 'PMC JATS', $emp_list) ?>
                    <?= renderPmcUserDropdown('pmc_jats_complex_user', 'assign_pmc_jats_complex', 'PMC JATS Complex', $emp_list) ?>
                    <?= renderPmcUserDropdown('pmc_jats_qc_user', 'assign_pmc_jats_qc', 'PMC JATS QC', $emp_list) ?>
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
                <h6 class="modal-title mb-0"><i class="fas fa-file-excel me-2"></i>Import WK PMC JATS Excel</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-2">Upload an <code>.xlsx</code>, <code>.xls</code>, or <code>.csv</code> file matching the sample template columns.</p>
                <div class="mb-2">
                    <a href="wk_pmc_jats_process.php?sample_excel=1" class="btn btn-outline-success btn-sm">
                        <i class="fas fa-download me-1"></i> Download Sample Excel
                    </a>
                </div>
                <input type="file" id="importExcelInput" accept=".xlsx,.xls,.csv" class="form-control form-control-sm" required>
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
    if (checked.length === 0) textEl.textContent = ph;
    else if (checked.length === 1) textEl.textContent = checked[0].dataset.label || checked[0].value;
    else textEl.textContent = checked.length + ' Selected';
}

document.addEventListener('click', function(e) {
    const fBtn = e.target.closest('.wk-filter-multi-btn');
    if (fBtn) {
        const wrap = fBtn.closest('.wk-filter-multi-wrap');
        const menu = wrap ? wrap.querySelector('.wk-filter-multi-menu') : null;
        document.querySelectorAll('.wk-filter-multi-menu').forEach(m => { if (m !== menu) m.classList.remove('show'); });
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

    const btn = e.target.closest('.assign-multi-btn');
    if (btn) {
        const wrap = btn.closest('.assign-multi-wrap');
        const menu = wrap ? wrap.querySelector('.assign-multi-menu') : null;
        document.querySelectorAll('.assign-multi-menu').forEach(m => { if (m !== menu) m.classList.remove('show'); });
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
    if (e.target.classList.contains('wk-filter-chk')) {
        updateWkFilterMultiText(e.target.dataset.target);
    } else if (e.target.classList.contains('assign-tm-check')) {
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

function updateAssignMultiText(targetId) {
    const textEl = document.getElementById(targetId + '_text');
    if (!textEl) return;
    const naChk = document.getElementById(targetId + '_tm_na');
    if (naChk && naChk.checked) { textEl.textContent = 'N/A'; return; }
    const checked = Array.from(document.querySelectorAll('.assign-tm-check[data-target="' + targetId + '"]:checked'));
    textEl.textContent = checked.length === 0 ? '-- Unassigned --' : checked.map(c => c.dataset.label || c.value).join(', ');
}

function openAddModal() {
    document.getElementById('jobModalTitle').textContent = 'Add New WK PMC JATS Job';
    document.getElementById('job_id').value = 0;
    document.getElementById('f_rec_date').value = '<?= date('Y-m-d') ?>';
    ['journal_name','year_volume_issue','pubcode','issn','ovid_ssr_date','pmc_sent_date','tat','billed'].forEach(f => {
        document.getElementById('f_' + f).value = '';
    });
    document.getElementById('f_pages').value = 0;
    document.getElementById('f_workflow_type').value = 'SSR';
    document.getElementById('f_status').value = 'Need to Assign';
    new bootstrap.Modal(document.getElementById('jobModal')).show();
}

function openEditModal(row) {
    document.getElementById('jobModalTitle').textContent = 'Edit WK PMC JATS Job';
    document.getElementById('job_id').value = row.id || 0;
    document.getElementById('f_rec_date').value = row.rec_date || '';
    document.getElementById('f_journal_name').value = row.journal_name || '';
    document.getElementById('f_year_volume_issue').value = row.year_volume_issue || '';
    document.getElementById('f_pubcode').value = row.pubcode || '';
    document.getElementById('f_issn').value = row.issn || '';
    document.getElementById('f_pages').value = row.pages || 0;
    document.getElementById('f_workflow_type').value = row.workflow_type || 'SSR';
    document.getElementById('f_ovid_ssr_date').value = (row.ovid_ssr_date && row.ovid_ssr_date !== '0000-00-00') ? row.ovid_ssr_date : '';
    document.getElementById('f_pmc_sent_date').value = (row.pmc_sent_date && row.pmc_sent_date !== '0000-00-00') ? row.pmc_sent_date : '';
    document.getElementById('f_status').value = row.status || 'Need to Assign';
    document.getElementById('f_tat').value = row.tat || '';
    document.getElementById('f_billed').value = row.billed || '';
    new bootstrap.Modal(document.getElementById('jobModal')).show();
}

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

    setDropdownVal('assign_table_medium', row.table_medium_user);
    setDropdownVal('assign_table_complex', row.table_complex_user);
    setDropdownVal('assign_table_qc', row.table_qc_user);
    setDropdownVal('assign_pmc_jats', row.pmc_jats_user);
    setDropdownVal('assign_pmc_jats_complex', row.pmc_jats_complex_user);
    setDropdownVal('assign_pmc_jats_qc', row.pmc_jats_qc_user);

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
    if (typeof XLSX === 'undefined') { alert('Excel library failed to load.'); return; }
    const buf = await fileInput.files[0].arrayBuffer();
    const wb = XLSX.read(buf, { type: 'array' });
    const firstSheet = wb.Sheets[wb.SheetNames[0]];
    const rows = XLSX.utils.sheet_to_json(firstSheet, { header: 1, raw: true, defval: '' });
    document.getElementById('import_rows_json').value = JSON.stringify(rows);
    this.submit();
});
</script>
</body>
</html>
