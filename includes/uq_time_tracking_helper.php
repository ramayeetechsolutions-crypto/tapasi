<?php
/**
 * Shared helper for UQ Member-wise Process Time Tracking.
 * Tracks per (job_record_id, process_field, employee_username) In Time, Pause/Resume, Out Time, and Pages.
 */

function uq_ensure_time_logs_table($mysqli) {
    static $done = false;
    if ($done) return;
    $done = true;
    $sql = "CREATE TABLE IF NOT EXISTS uq_process_time_logs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        job_record_id INT NOT NULL,
        job_id INT NOT NULL DEFAULT 0,
        employee_username VARCHAR(100) NOT NULL,
        process_field VARCHAR(64) NOT NULL,
        process_label VARCHAR(64) NOT NULL,
        pages VARCHAR(50) NULL DEFAULT NULL,
        in_time DATETIME NOT NULL,
        out_time DATETIME NULL DEFAULT NULL,
        paused_seconds INT NOT NULL DEFAULT 0,
        is_paused TINYINT(1) NOT NULL DEFAULT 0,
        last_paused_at DATETIME NULL DEFAULT NULL,
        status VARCHAR(30) NOT NULL DEFAULT 'In-Progress',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_job_proc_user (job_record_id, process_field, employee_username),
        KEY idx_emp_user (employee_username),
        KEY idx_in_time (in_time)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    $mysqli->query($sql);
}

function uq_process_field_labels() {
    return [
        'Image_user'              => 'Image',
        'table_medium_user'       => 'Table Medium',
        'table_complex_user'      => 'Table Complex',
        'table_qc_user'           => 'Table QC',
        'WPContent_user'          => 'WP',
        'nlm_user'                => 'NLM',
        'jats_user'               => 'JATS',
        'clockss_user'            => 'Clockss',
        'Scielo_user'             => 'Scielo',
        'ebsco_user'              => 'EBSCO',
        'xml_medium_user'         => 'XML Medium',
        'xml_complex_user'        => 'XML Complex',
        'xml_qc_user'             => 'XML QC',
        'pubmed_user'             => 'PubMed',
        'biblat_user'             => 'Biblat',
        'doaj_user'               => 'DOAJ',
        'doaj_pubmed_biblat_user' => 'DOAJ/PubMed/Biblat QC',
        'HTML_user'               => 'HTML',
        'new_html_user'           => 'New HTML',
        'direct_html_user'        => 'Direct HTML',
        'html_qc_user'            => 'HTML QC',
        'QC_user'                 => 'QC',
    ];
}

function uq_time_log_start($mysqli, $record_id, $job_id, $username, $field) {
    $record_id = (int)$record_id;
    $job_id = (int)$job_id;
    $username = trim((string)$username);
    $field = trim((string)$field);
    if ($record_id <= 0 || $username === '' || $field === '') return;

    $labels = uq_process_field_labels();
    $label = $labels[$field] ?? $field;

    $stmt = $mysqli->prepare("INSERT INTO uq_process_time_logs (job_record_id, job_id, employee_username, process_field, process_label, in_time, status)
                              VALUES (?, ?, ?, ?, ?, NOW(), 'In-Progress')
                              ON DUPLICATE KEY UPDATE
                                job_id = IF(job_id = 0, VALUES(job_id), job_id),
                                process_label = VALUES(process_label)");
    if ($stmt) {
        $stmt->bind_param("iisss", $record_id, $job_id, $username, $field, $label);
        $stmt->execute();
        $stmt->close();
    }
}

function uq_time_log_pause($mysqli, $record_id, $username, $field) {
    $record_id = (int)$record_id;
    $username = trim((string)$username);
    $field = trim((string)$field);
    if ($record_id <= 0 || $username === '' || $field === '') return false;

    $chk = $mysqli->prepare("SELECT id, is_paused, out_time FROM uq_process_time_logs WHERE job_record_id = ? AND process_field = ? AND employee_username = ? LIMIT 1");
    if (!$chk) return false;
    $chk->bind_param("iss", $record_id, $field, $username);
    $chk->execute();
    $row = $chk->get_result()->fetch_assoc();
    $chk->close();

    if (!$row) {
        // Fallback: if started before tracking existed, create row & pause it now
        uq_time_log_start($mysqli, $record_id, 0, $username, $field);
    } elseif (!empty($row['out_time'])) {
        return false;
    }

    $upd = $mysqli->prepare("UPDATE uq_process_time_logs SET is_paused = 1, last_paused_at = NOW(), status = 'Paused' WHERE job_record_id = ? AND process_field = ? AND employee_username = ? AND out_time IS NULL AND is_paused = 0");
    if ($upd) {
        $upd->bind_param("iss", $record_id, $field, $username);
        $ok = $upd->execute();
        $upd->close();
        return $ok;
    }
    return false;
}

function uq_time_log_resume($mysqli, $record_id, $username, $field) {
    $record_id = (int)$record_id;
    $username = trim((string)$username);
    $field = trim((string)$field);
    if ($record_id <= 0 || $username === '' || $field === '') return false;

    $upd = $mysqli->prepare("UPDATE uq_process_time_logs
                             SET paused_seconds = paused_seconds + GREATEST(0, COALESCE(TIMESTAMPDIFF(SECOND, last_paused_at, NOW()), 0)),
                                 is_paused = 0,
                                 last_paused_at = NULL,
                                 status = 'In-Progress'
                             WHERE job_record_id = ? AND process_field = ? AND employee_username = ? AND out_time IS NULL AND is_paused = 1");
    if ($upd) {
        $upd->bind_param("iss", $record_id, $field, $username);
        $ok = $upd->execute();
        $upd->close();
        return $ok;
    }
    return false;
}

function uq_time_log_complete($mysqli, $record_id, $username, $field, $pages) {
    $record_id = (int)$record_id;
    $username = trim((string)$username);
    $field = trim((string)$field);
    $pages = trim((string)$pages);
    if ($record_id <= 0 || $username === '' || $field === '') return;

    $chk = $mysqli->prepare("SELECT id FROM uq_process_time_logs WHERE job_record_id = ? AND process_field = ? AND employee_username = ? LIMIT 1");
    $exists = false;
    if ($chk) {
        $chk->bind_param("iss", $record_id, $field, $username);
        $chk->execute();
        $exists = $chk->get_result()->num_rows > 0;
        $chk->close();
    }

    if (!$exists) {
        $labels = uq_process_field_labels();
        $label = $labels[$field] ?? $field;
        $ins = $mysqli->prepare("INSERT INTO uq_process_time_logs (job_record_id, job_id, employee_username, process_field, process_label, pages, in_time, out_time, status)
                                 VALUES (?, 0, ?, ?, ?, ?, NOW(), NOW(), 'Completed')");
        if ($ins) {
            $ins->bind_param("issss", $record_id, $username, $field, $label, $pages);
            $ins->execute();
            $ins->close();
        }
        return;
    }

    $upd = $mysqli->prepare("UPDATE uq_process_time_logs
                             SET paused_seconds = paused_seconds + IF(is_paused = 1 AND last_paused_at IS NOT NULL, GREATEST(0, TIMESTAMPDIFF(SECOND, last_paused_at, NOW())), 0),
                                 is_paused = 0,
                                 last_paused_at = NULL,
                                 out_time = NOW(),
                                 pages = ?,
                                 status = 'Completed'
                             WHERE job_record_id = ? AND process_field = ? AND employee_username = ?");
    if ($upd) {
        $upd->bind_param("siss", $pages, $record_id, $field, $username);
        $upd->execute();
        $upd->close();
    }
}

function uq_format_duration($in_time, $out_time, $paused_seconds = 0, $is_paused = 0, $last_paused_at = null) {
    if (empty($in_time)) return '-';
    $in_ts = strtotime($in_time);
    if ($in_ts === false) return '-';

    $end_ts = !empty($out_time) ? strtotime($out_time) : time();
    if (empty($out_time) && (int)$is_paused === 1 && !empty($last_paused_at)) {
        $end_ts = strtotime($last_paused_at);
    }
    $secs = max(0, ($end_ts - $in_ts) - (int)$paused_seconds);
    $hrs = intdiv($secs, 3600);
    $mins = intdiv($secs % 3600, 60);
    if ($hrs > 0) {
        return $hrs . ' hr' . ($hrs > 1 ? 's' : '') . ' ' . $mins . ' min' . ($mins !== 1 ? 's' : '');
    }
    if ($mins > 0) {
        return $mins . ' min' . ($mins !== 1 ? 's' : '');
    }
    return $secs . ' sec' . ($secs !== 1 ? 's' : '');
}

function uq_fetch_time_tracking_rows($mysqli, $filters = []) {
    $where = ["1=1"];
    $types = "";
    $params = [];

    $q = trim((string)($filters['q'] ?? ''));
    $emp = trim((string)($filters['emp'] ?? ''));
    $proc = trim((string)($filters['proc'] ?? ''));
    $from = trim((string)($filters['from'] ?? ''));
    $to = trim((string)($filters['to'] ?? ''));

    if ($q !== '') {
        $like = '%' . $q . '%';
        $where[] = "(tl.employee_username LIKE ? OR em.employee_name LIKE ? OR COALESCE(NULLIF(c.team_client_name,''), c.client_name) LIKE ? OR COALESCE(NULLIF(j.journal_issue,''), u.journal_name_client) LIKE ? OR tl.process_label LIKE ?)";
        $types .= "sssss";
        array_push($params, $like, $like, $like, $like, $like);
    }
    if ($emp !== '') {
        $where[] = "tl.employee_username = ?";
        $types .= "s";
        $params[] = $emp;
    }
    if ($proc !== '') {
        $where[] = "tl.process_label = ?";
        $types .= "s";
        $params[] = $proc;
    }
    if ($from !== '') {
        $where[] = "DATE(tl.in_time) >= ?";
        $types .= "s";
        $params[] = $from;
    }
    if ($to !== '') {
        $where[] = "DATE(tl.in_time) <= ?";
        $types .= "s";
        $params[] = $to;
    }

    $sql = "SELECT tl.*,
                   COALESCE(em.employee_name, tl.employee_username) AS employee_name,
                   u.rec_date,
                   COALESCE(NULLIF(c.team_client_name, ''), c.client_name, '') AS client_name,
                   COALESCE(NULLIF(j.journal_issue, ''), u.journal_name_client, '') AS journal_issue
            FROM uq_process_time_logs tl
            LEFT JOIN unique_xml_jobs u ON tl.job_record_id = u.id
            LEFT JOIN jobs j ON COALESCE(NULLIF(tl.job_id, 0), u.job_id) = j.job_id
            LEFT JOIN client_master c ON j.client_id = c.client_id
            LEFT JOIN employee_master em ON CONVERT(TRIM(tl.employee_username) USING utf8mb4) COLLATE utf8mb4_unicode_ci = CONVERT(TRIM(em.employee_username) USING utf8mb4) COLLATE utf8mb4_unicode_ci
            WHERE " . implode(" AND ", $where) . "
            ORDER BY tl.in_time DESC, tl.id DESC";

    $rows = [];
    $stmt = $mysqli->prepare($sql);
    if ($stmt) {
        if ($types !== '') {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) {
            $rows[] = $r;
        }
        $stmt->close();
    }
    return $rows;
}

function uq_tracking_process_columns() {
    return [
        'table_medium_user'       => ['label' => 'Table Medium', 'count_col' => null],
        'table_complex_user'      => ['label' => 'Table Complex', 'count_col' => null],
        'table_qc_user'           => ['label' => 'Table QC', 'count_col' => null],
        'WPContent_user'          => ['label' => 'WP', 'count_col' => null],
        'nlm_user'                => ['label' => 'NLM', 'count_col' => 'nlm'],
        'jats_user'               => ['label' => 'JATS', 'count_col' => 'jats'],
        'clockss_user'            => ['label' => 'Clockss', 'count_col' => 'clockss'],
        'Scielo_user'             => ['label' => 'Scielo', 'count_col' => 'scielo'],
        'ebsco_user'              => ['label' => 'EBSCO', 'count_col' => 'ebsco'],
        'xml_medium_user'         => ['label' => 'XML Medium', 'count_col' => null],
        'xml_complex_user'        => ['label' => 'XML Complex', 'count_col' => null],
        'xml_qc_user'             => ['label' => 'XML QC', 'count_col' => null],
        'pubmed_user'             => ['label' => 'PubMed', 'count_col' => 'pubmed'],
        'biblat_user'             => ['label' => 'Biblat', 'count_col' => 'biblat'],
        'doaj_user'               => ['label' => 'DOAJ', 'count_col' => 'doaj'],
        'doaj_pubmed_biblat_user' => ['label' => 'DOAJ/PubMed/Biblat QC', 'count_col' => null],
        'HTML_user'               => ['label' => 'HTML', 'count_col' => 'html'],
        'new_html_user'           => ['label' => 'New HTML', 'count_col' => 'new_html'],
        'direct_html_user'        => ['label' => 'Direct HTML', 'count_col' => 'direct_html'],
        'html_qc_user'            => ['label' => 'HTML QC', 'count_col' => null],
        'QC_user'                 => ['label' => 'QC', 'count_col' => null],
    ];
}

function uq_fetch_job_wise_time_tracking($mysqli, $filters = [], $emp_lookup = []) {
    $proc_cols = uq_tracking_process_columns();

    $q           = strtolower(trim((string)($filters['q'] ?? '')));
    $emp         = trim((string)($filters['emp'] ?? ''));
    $proc        = trim((string)($filters['proc'] ?? ''));
    $from        = trim((string)($filters['from'] ?? ''));
    $to          = trim((string)($filters['to'] ?? ''));
    $active_only = !empty($filters['active_only']);

    $sql = "SELECT u.*,
                   j.job_date,
                   j.article AS job_article,
                   COALESCE(NULLIF(c.team_client_name, ''), NULLIF(c.client_name, ''), NULLIF(u.journal_name_client, ''), '-') AS client_name,
                   COALESCE(NULLIF(j.journal_issue, ''), NULLIF(CONCAT_WS(' ', NULLIF(u.journal_name_client, ''), NULLIF(u.issue, '')), ''), '-') AS journal_issue
            FROM unique_xml_jobs u
            LEFT JOIN jobs j ON u.job_id = j.job_id
            LEFT JOIN client_master c ON j.client_id = c.client_id
            ORDER BY COALESCE(u.rec_date, j.job_date) DESC, u.id DESC";

    $jobs = [];
    $res = $mysqli->query($sql);
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $jobs[] = $r;
        }
    }
    if (empty($jobs)) return [];

    // Fetch all time logs keyed by [job_record_id][process_field]
    $logs_by_job = [];
    $log_sql = "SELECT tl.*, COALESCE(em.employee_name, tl.employee_username) AS employee_name
                FROM uq_process_time_logs tl
                LEFT JOIN employee_master em ON CONVERT(TRIM(tl.employee_username) USING utf8mb4) COLLATE utf8mb4_unicode_ci = CONVERT(TRIM(em.employee_username) USING utf8mb4) COLLATE utf8mb4_unicode_ci
                ORDER BY tl.in_time ASC, tl.id ASC";
    $log_res = $mysqli->query($log_sql);
    if ($log_res) {
        while ($lr = $log_res->fetch_assoc()) {
            $rid = (int)$lr['job_record_id'];
            $pf  = trim((string)$lr['process_field']);
            $logs_by_job[$rid][$pf][] = $lr;
        }
    }

    $output = [];
    foreach ($jobs as $job) {
        $rid = (int)$job['id'];
        $rec_date_raw = !empty($job['rec_date']) && $job['rec_date'] !== '0000-00-00 00:00:00'
            ? $job['rec_date']
            : (!empty($job['job_date']) ? $job['job_date'] : '');

        if ($from !== '' && !empty($rec_date_raw) && date('Y-m-d', strtotime($rec_date_raw)) < $from) {
            continue;
        }
        if ($to !== '' && !empty($rec_date_raw) && date('Y-m-d', strtotime($rec_date_raw)) > $to) {
            continue;
        }

        $articles_val = trim((string)($job['articles'] ?? ''));
        if ($articles_val === '' || $articles_val === '-') {
            $articles_val = trim((string)($job['job_article'] ?? ''));
        }

        $processes = [];
        $job_emp_usernames = [];
        $job_emp_names = [];
        $matches_proc = ($proc === '');
        $has_any_member = false;

        foreach ($proc_cols as $field => $meta) {
            $user_val  = trim((string)($job[$field] ?? ''));
            $count_col = $meta['count_col'];
            $count_val = $count_col !== null ? trim((string)($job[$count_col] ?? '')) : '';

            $is_user_na  = (strcasecmp($user_val, 'N/A') === 0 || strcasecmp($user_val, 'NA') === 0);
            $is_count_na = ($count_col !== null && ($count_val === '' || $count_val === '-' || strcasecmp($count_val, 'N/A') === 0 || strcasecmp($count_val, 'NA') === 0));
            $is_na       = $is_user_na || ($is_count_na && ($user_val === '' || $user_val === '-'));

            $members = [];
            $seen_users = [];

            if (!empty($logs_by_job[$rid][$field])) {
                foreach ($logs_by_job[$rid][$field] as $tl) {
                    $u_id = trim((string)$tl['employee_username']);
                    $u_nm = trim((string)($tl['employee_name'] ?: ($emp_lookup[$u_id] ?? $u_id)));
                    $seen_users[strtolower($u_id)] = true;
                    $job_emp_usernames[] = $u_id;
                    $job_emp_names[] = $u_nm;
                    $members[] = [
                        'username'       => $u_id,
                        'name'           => $u_nm,
                        'in_time'        => $tl['in_time'],
                        'out_time'       => $tl['out_time'],
                        'paused_seconds' => $tl['paused_seconds'] ?? 0,
                        'is_paused'      => $tl['is_paused'] ?? 0,
                        'last_paused_at' => $tl['last_paused_at'] ?? null,
                        'status'         => $tl['status'],
                        'pages'          => $tl['pages'],
                    ];
                    $has_any_member = true;
                }
            }

            // Include assigned TMs from unique_xml_jobs who haven't clicked In-Progress yet
            if (!$is_user_na && $user_val !== '' && $user_val !== '-') {
                $tokens = array_values(array_filter(array_map('trim', explode(',', $user_val)), fn($t) => $t !== '' && $t !== '-'));
                foreach ($tokens as $tok) {
                    $parts = preg_split('/[\/\s]+/', $tok);
                    $u_id = trim((string)($parts[0] ?? ''));
                    if ($u_id === '' || strcasecmp($u_id, 'N/A') === 0 || strcasecmp($u_id, 'NA') === 0) continue;
                    if (!isset($seen_users[strtolower($u_id)])) {
                        $seen_users[strtolower($u_id)] = true;
                        $u_nm = trim((string)($emp_lookup[$u_id] ?? $u_id));
                        $job_emp_usernames[] = $u_id;
                        $job_emp_names[] = $u_nm;
                        $is_done_tok = (strpos($tok, '✓') !== false);
                        $members[] = [
                            'username'       => $u_id,
                            'name'           => $u_nm,
                            'in_time'        => null,
                            'out_time'       => null,
                            'paused_seconds' => 0,
                            'is_paused'      => 0,
                            'last_paused_at' => null,
                            'status'         => $is_done_tok ? 'Completed' : (strpos($tok, '/') !== false ? 'In-Progress' : 'Assigned'),
                            'pages'          => null,
                        ];
                        $has_any_member = true;
                    }
                }
            }

            if ($is_na) {
                $proc_display = 'N/A';
            } elseif ($count_col !== null && $count_val !== '' && $count_val !== '-') {
                $proc_display = $count_val;
            } elseif ($user_val === '' || $user_val === '-') {
                $proc_display = 'Unassigned';
            } else {
                $tokens = array_values(array_filter(array_map('trim', explode(',', $user_val)), fn($t) => $t !== '' && $t !== '-'));
                $all_done = !empty($tokens);
                $any_started = false;
                foreach ($tokens as $tok) {
                    if (strpos($tok, '/') !== false || strpos($tok, '✓') !== false) $any_started = true;
                    if (strpos($tok, '✓') === false) $all_done = false;
                }
                if ($all_done) $proc_display = 'Completed';
                elseif ($any_started) $proc_display = 'In Progress';
                else $proc_display = 'Assigned';
            }

            if ($proc !== '' && strcasecmp($meta['label'], $proc) === 0 && !$is_na) {
                $matches_proc = true;
            }

            $processes[$field] = [
                'label'   => $meta['label'],
                'is_na'   => $is_na,
                'display' => $proc_display,
                'members' => $members,
            ];
        }

        if (!$matches_proc) continue;
        if ($active_only && !$has_any_member) continue;

        if ($emp !== '') {
            $found_emp = false;
            foreach ($job_emp_usernames as $eu) {
                if (strcasecmp($eu, $emp) === 0) {
                    $found_emp = true;
                    break;
                }
            }
            if (!$found_emp) continue;
        }

        if ($q !== '') {
            $haystack = strtolower(implode(' ', array_merge(
                [$job['client_name'], $job['journal_issue'], $articles_val],
                $job_emp_usernames,
                $job_emp_names
            )));
            if (strpos($haystack, $q) === false) continue;
        }

        $output[] = [
            'id'             => $rid,
            'job_id'         => (int)$job['job_id'],
            'rec_date'       => $rec_date_raw,
            'client_name'    => $job['client_name'],
            'journal_issue'  => $job['journal_issue'],
            'articles'       => $articles_val !== '' ? $articles_val : '-',
            'has_tracking'   => $has_any_member,
            'processes'      => $processes,
        ];
    }

    return $output;
}
