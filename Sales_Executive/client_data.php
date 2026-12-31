<?php
require 'db.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function h($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES);
}

$current_user = $_SESSION['username'] ?? '';
if (!$current_user) {
    echo "<div class='alert alert-danger'>Session expired. Please log in again.</div>";
    exit;
}

// Ensure manual entries table exists for Client Status Summary Add Entry
$mysqli->query("CREATE TABLE IF NOT EXISTS `client_data_manual_entries` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `entry_date` DATE NOT NULL,
    `client_id` INT NULL DEFAULT NULL,
    `client_name` VARCHAR(255) NOT NULL,
    `completed` INT NOT NULL DEFAULT 0,
    `in_ce` INT NOT NULL DEFAULT 0,
    `in_le` INT NOT NULL DEFAULT 0,
    `in_pag` INT NOT NULL DEFAULT 0,
    `in_ap` INT NOT NULL DEFAULT 0,
    `created_by` VARCHAR(100) NULL DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

// Ensure UQ Client Details table exists
$mysqli->query("CREATE TABLE IF NOT EXISTS `uq_client_details` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `client_id` INT NOT NULL,
    `journal_name` VARCHAR(255) NOT NULL,
    `status` VARCHAR(20) NOT NULL DEFAULT 'Active',
    `season` VARCHAR(100) NULL DEFAULT NULL,
    `remarks` TEXT NULL,
    `dtd` VARCHAR(100) NULL DEFAULT NULL,
    `portal_link` VARCHAR(500) NULL DEFAULT NULL,
    `created_date` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `updated_date` DATETIME NULL DEFAULT NULL
)");
$chk_pl = $mysqli->query("SHOW COLUMNS FROM `uq_client_details` LIKE 'portal_link'");
if ($chk_pl && $chk_pl->num_rows === 0) {
    $mysqli->query("ALTER TABLE `uq_client_details` ADD COLUMN `portal_link` VARCHAR(500) NULL DEFAULT NULL AFTER `dtd`");
}

$uq_season_options = [
    'Freq-Triannual', 'Bi-Monthly', 'Regular', 'Quaterly', 'Monthly', 'Weekly', 'Daily', 'Other'
];

// Handle UQ Client Details Add / Edit / Delete / Toggle
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['add_uq_client_detail', 'edit_uq_client_detail', 'delete_uq_client_detail', 'toggle_uq_client_detail'], true)) {
    $uq_act = $_POST['action'];
    $qs = $_GET;
    $qs['active_tab'] = 'clientDetailsPane';

    if ($uq_act === 'add_uq_client_detail' || $uq_act === 'edit_uq_client_detail') {
        $u_cid = (int)trim((string)($_POST['client_id'] ?? '0'));
        $u_journal = trim((string)($_POST['journal_name'] ?? ''));
        $u_status = trim((string)($_POST['status'] ?? 'Active'));
        $u_season = trim((string)($_POST['season'] ?? ''));
        $u_remarks = trim((string)($_POST['remarks'] ?? ''));
        $u_dtd = trim((string)($_POST['dtd'] ?? ''));
        $u_portal_link = trim((string)($_POST['portal_link'] ?? ''));
        $u_prod_email = trim((string)($_POST['production_email'] ?? ''));

        if ($u_cid <= 0 || $u_journal === '') {
            $qs['msg'] = 'Client Name and Journal Name are required.';
            $qs['msg_type'] = 'danger';
            header('Location: client_data.php?' . http_build_query($qs));
            exit;
        }

        if ($u_prod_email !== '') {
            $upd_mail = $mysqli->prepare("UPDATE client_master SET production_email = ? WHERE client_id = ?");
            if ($upd_mail) {
                $upd_mail->bind_param("si", $u_prod_email, $u_cid);
                $upd_mail->execute();
                $upd_mail->close();
            }
        }

        if ($uq_act === 'add_uq_client_detail') {
            $chk = $mysqli->prepare("SELECT id FROM uq_client_details WHERE client_id = ? AND journal_name = ?");
            $chk->bind_param("is", $u_cid, $u_journal);
            $chk->execute();
            $exists = $chk->get_result()->num_rows > 0;
            $chk->close();

            if ($exists) {
                $qs['msg'] = 'This Journal already exists for the selected client.';
                $qs['msg_type'] = 'danger';
            } else {
                $ins = $mysqli->prepare("INSERT INTO uq_client_details (client_id, journal_name, status, season, remarks, dtd, portal_link, created_date) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");
                $ins->bind_param("issssss", $u_cid, $u_journal, $u_status, $u_season, $u_remarks, $u_dtd, $u_portal_link);
                if ($ins->execute()) {
                    $qs['msg'] = 'Client detail entry added successfully.';
                    $qs['msg_type'] = 'success';
                } else {
                    $qs['msg'] = 'Error adding entry: ' . $ins->error;
                    $qs['msg_type'] = 'danger';
                }
                $ins->close();
            }
        } else {
            $u_id = (int)($_POST['id'] ?? 0);
            if ($u_id > 0) {
                $chk = $mysqli->prepare("SELECT id FROM uq_client_details WHERE client_id = ? AND journal_name = ? AND id != ?");
                $chk->bind_param("isi", $u_cid, $u_journal, $u_id);
                $chk->execute();
                $exists = $chk->get_result()->num_rows > 0;
                $chk->close();

                if ($exists) {
                    $qs['msg'] = 'Entry already exists for this client with the same journal name.';
                    $qs['msg_type'] = 'danger';
                } else {
                    $upd = $mysqli->prepare("UPDATE uq_client_details SET client_id = ?, journal_name = ?, status = ?, season = ?, remarks = ?, dtd = ?, portal_link = ?, updated_date = NOW() WHERE id = ?");
                    $upd->bind_param("issssssi", $u_cid, $u_journal, $u_status, $u_season, $u_remarks, $u_dtd, $u_portal_link, $u_id);
                    if ($upd->execute()) {
                        $qs['msg'] = 'Client detail entry updated successfully.';
                        $qs['msg_type'] = 'success';
                    } else {
                        $qs['msg'] = 'Error updating entry: ' . $upd->error;
                        $qs['msg_type'] = 'danger';
                    }
                    $upd->close();
                }
            }
        }
    } elseif ($uq_act === 'delete_uq_client_detail') {
        $u_id = (int)($_POST['id'] ?? 0);
        if ($u_id > 0) {
            $del = $mysqli->prepare("DELETE FROM uq_client_details WHERE id = ?");
            $del->bind_param("i", $u_id);
            $del->execute();
            $del->close();
            $qs['msg'] = 'Client detail entry deleted.';
            $qs['msg_type'] = 'warning';
        }
    } elseif ($uq_act === 'toggle_uq_client_detail') {
        $u_id = (int)($_POST['id'] ?? 0);
        if ($u_id > 0) {
            $res = $mysqli->prepare("SELECT status FROM uq_client_details WHERE id = ?");
            $res->bind_param("i", $u_id);
            $res->execute();
            $res->bind_result($curr_st);
            $res->fetch();
            $res->close();
            $new_st = ($curr_st === 'Active') ? 'Inactive' : 'Active';
            $upd = $mysqli->prepare("UPDATE uq_client_details SET status = ?, updated_date = NOW() WHERE id = ?");
            $upd->bind_param("si", $new_st, $u_id);
            $upd->execute();
            $upd->close();
            $qs['msg'] = "Status changed to $new_st.";
            $qs['msg_type'] = 'info';
        }
    }

    header('Location: client_data.php?' . http_build_query($qs));
    exit;
}

// Handle Add Entry form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_client_entry') {
    $entry_date = trim((string)($_POST['entry_date'] ?? date('Y-m-d')));
    if ($entry_date === '') $entry_date = date('Y-m-d');
    $client_sel = trim((string)($_POST['client_select'] ?? ''));
    $custom_name = trim((string)($_POST['custom_client_name'] ?? ''));
    $m_completed = max(0, (int)($_POST['completed'] ?? 0));
    $m_in_ce     = max(0, (int)($_POST['in_ce'] ?? 0));
    $m_in_le     = max(0, (int)($_POST['in_le'] ?? 0));
    $m_in_pag    = max(0, (int)($_POST['in_pag'] ?? 0));
    $m_in_ap     = max(0, (int)($_POST['in_ap'] ?? 0));

    $m_cid = null;
    $m_cname = '';
    if ($client_sel === '__new__') {
        $m_cname = $custom_name;
    } elseif (ctype_digit($client_sel) && (int)$client_sel > 0) {
        $m_cid = (int)$client_sel;
        $cn_stmt = $mysqli->prepare("SELECT COALESCE(NULLIF(team_client_name,''), client_name) AS cname FROM client_master WHERE client_id = ? LIMIT 1");
        if ($cn_stmt) {
            $cn_stmt->bind_param("i", $m_cid);
            $cn_stmt->execute();
            $cn_row = $cn_stmt->get_result()->fetch_assoc();
            $m_cname = trim((string)($cn_row['cname'] ?? ''));
            $cn_stmt->close();
        }
    }

    if ($m_cname !== '') {
        $ins = $mysqli->prepare("INSERT INTO client_data_manual_entries (entry_date, client_id, client_name, completed, in_ce, in_le, in_pag, in_ap, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        if ($ins) {
            $ins->bind_param("sisiiiiis", $entry_date, $m_cid, $m_cname, $m_completed, $m_in_ce, $m_in_le, $m_in_pag, $m_in_ap, $current_user);
            $ins->execute();
            $ins->close();
        }
        $qs = $_GET;
        $qs['msg'] = 'Entry added successfully.';
        header('Location: client_data.php?' . http_build_query($qs));
        exit;
    }
}

// Handle Edit Client Counts submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'edit_client_counts') {
    $e_cid   = (int)($_POST['client_id'] ?? 0);
    $e_cname = trim((string)($_POST['client_name'] ?? ''));
    $rs_post = trim((string)($_POST['range_start'] ?? date('Y-01-01')));
    $re_post = trim((string)($_POST['range_end'] ?? date('Y-12-31')));

    $d_comp = max(0, (int)($_POST['completed'] ?? 0)) - (int)($_POST['base_completed'] ?? 0);
    $d_ce   = max(0, (int)($_POST['in_ce'] ?? 0))     - (int)($_POST['base_in_ce'] ?? 0);
    $d_le   = max(0, (int)($_POST['in_le'] ?? 0))     - (int)($_POST['base_in_le'] ?? 0);
    $d_pag  = max(0, (int)($_POST['in_pag'] ?? 0))    - (int)($_POST['base_in_pag'] ?? 0);
    $d_ap   = max(0, (int)($_POST['in_ap'] ?? 0))     - (int)($_POST['base_in_ap'] ?? 0);

    if ($e_cid > 0) {
        $del = $mysqli->prepare("DELETE FROM client_data_manual_entries WHERE (client_id = ? OR LOWER(TRIM(client_name)) = LOWER(?)) AND entry_date BETWEEN ? AND ?");
        if ($del) {
            $del->bind_param("isss", $e_cid, $e_cname, $rs_post, $re_post);
            $del->execute();
            $del->close();
        }
    } elseif ($e_cname !== '') {
        $del = $mysqli->prepare("DELETE FROM client_data_manual_entries WHERE LOWER(TRIM(client_name)) = LOWER(?) AND entry_date BETWEEN ? AND ?");
        if ($del) {
            $del->bind_param("sss", $e_cname, $rs_post, $re_post);
            $del->execute();
            $del->close();
        }
    }

    if ($e_cname !== '' && ($d_comp !== 0 || $d_ce !== 0 || $d_le !== 0 || $d_pag !== 0 || $d_ap !== 0)) {
        $ins_date = ($re_post >= date('Y-m-d') && $rs_post <= date('Y-m-d')) ? date('Y-m-d') : $rs_post;
        $cid_param = $e_cid > 0 ? $e_cid : null;
        $ins = $mysqli->prepare("INSERT INTO client_data_manual_entries (entry_date, client_id, client_name, completed, in_ce, in_le, in_pag, in_ap, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        if ($ins) {
            $ins->bind_param("sisiiiiis", $ins_date, $cid_param, $e_cname, $d_comp, $d_ce, $d_le, $d_pag, $d_ap, $current_user);
            $ins->execute();
            $ins->close();
        }
    }

    $qs = $_GET;
    $qs['msg'] = 'Client entry updated successfully.';
    header('Location: client_data.php?' . http_build_query($qs));
    exit;
}

// Handle Delete Manual Entry submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_client_entry') {
    $d_cid   = (int)($_POST['client_id'] ?? 0);
    $d_cname = trim((string)($_POST['client_name'] ?? ''));
    $rs_post = trim((string)($_POST['range_start'] ?? date('Y-01-01')));
    $re_post = trim((string)($_POST['range_end'] ?? date('Y-12-31')));

    if ($d_cid > 0) {
        $del = $mysqli->prepare("DELETE FROM client_data_manual_entries WHERE (client_id = ? OR LOWER(TRIM(client_name)) = LOWER(?)) AND entry_date BETWEEN ? AND ?");
        if ($del) {
            $del->bind_param("isss", $d_cid, $d_cname, $rs_post, $re_post);
            $del->execute();
            $del->close();
        }
    } elseif ($d_cname !== '') {
        $del = $mysqli->prepare("DELETE FROM client_data_manual_entries WHERE LOWER(TRIM(client_name)) = LOWER(?) AND entry_date BETWEEN ? AND ?");
        if ($del) {
            $del->bind_param("sss", $d_cname, $rs_post, $re_post);
            $del->execute();
            $del->close();
        }
    }

    $qs = $_GET;
    $qs['msg'] = 'Manual entries deleted for ' . ($d_cname ?: 'client') . '.';
    header('Location: client_data.php?' . http_build_query($qs));
    exit;
}

// Summary-style filter parameters
$start_month  = trim($_GET['start_month'] ?? '');
$end_month    = trim($_GET['end_month'] ?? '');
$start_date   = trim($_GET['start_date'] ?? '');
$end_date     = trim($_GET['end_date'] ?? '');
if ($start_month !== '' && preg_match('/^\d{4}-\d{2}$/', $start_month)) {
    $start_date = $start_month . '-01';
}
if ($end_month !== '' && preg_match('/^\d{4}-\d{2}$/', $end_month)) {
    $end_date = date('Y-m-t', strtotime($end_month . '-01'));
}
if ($start_month !== '' && $end_month === '' && $start_date !== '') {
    $end_date = date('Y-m-t', strtotime($start_date));
} elseif ($end_month !== '' && $start_month === '' && $end_date !== '') {
    $start_date = $end_month . '-01';
}
$filter_client = trim($_GET['client'] ?? '');
$filter_month  = trim($_GET['month'] ?? '');
$filter_year   = trim($_GET['year'] ?? '');

if ($start_date !== '' && $end_date !== '') {
    $range_start = $start_date;
    $range_end   = $end_date;
} elseif ($filter_month !== '' && ctype_digit($filter_month)) {
    $yr = ($filter_year !== '' && ctype_digit($filter_year)) ? (int)$filter_year : (int)date('Y');
    $mo = max(1, min(12, (int)$filter_month));
    $range_start = sprintf('%04d-%02d-01', $yr, $mo);
    $range_end   = date('Y-m-t', strtotime($range_start));
} elseif ($filter_year !== '' && ctype_digit($filter_year)) {
    $yr = (int)$filter_year;
    $range_start = sprintf('%04d-01-01', $yr);
    $range_end   = sprintf('%04d-12-31', $yr);
} else {
    $filter_year = date('Y');
    $range_start = sprintf('%04d-01-01', (int)$filter_year);
    $range_end   = sprintf('%04d-12-31', (int)$filter_year);
}

if (strtotime($range_end) < strtotime($range_start)) {
    $tmp = $range_start;
    $range_start = $range_end;
    $range_end = $tmp;
}

$cur_yr = (int)date('Y');
$rs_esc = $mysqli->real_escape_string($range_start);
$re_esc = $mysqli->real_escape_string($range_end);

// 1. Load all active clients from Sales Client Master
$clients = [];
$client_name_map = [];
$c_res = $mysqli->query("SELECT client_id, client_name, team_client_name FROM client_master WHERE status = 'Active' ORDER BY client_name ASC");
if ($c_res) {
    while ($c = $c_res->fetch_assoc()) {
        $cid = (int)$c['client_id'];
        $display_name = trim((string)($c['team_client_name'] ?: $c['client_name']));
        $clients[$cid] = [
            'client_id' => $cid,
            'name' => $display_name,
            'raw_name' => trim((string)$c['client_name']),
            'completed' => 0,
            'in_ce' => 0,
            'in_le' => 0,
            'in_pag' => 0,
            'in_ap' => 0,
            'ts_articles' => 0,
            'ts_pages' => 0,
        ];
        $client_name_map[strtolower(trim((string)$c['client_name']))] = $cid;
        if (!empty($c['team_client_name'])) {
            $client_name_map[strtolower(trim((string)$c['team_client_name']))] = $cid;
        }
    }
    $c_res->free();
}

// Load UQ Client Details entries and dropdown clients (UQ, Common & UQ & XML, matching xml_clients.php)
$chk_ct_cd = $mysqli->query("SHOW COLUMNS FROM `client_master` LIKE 'client_team'");
if ($chk_ct_cd && $chk_ct_cd->num_rows === 0) {
    $mysqli->query("ALTER TABLE `client_master` ADD COLUMN `client_team` VARCHAR(20) NOT NULL DEFAULT 'Common' AFTER `team_client_name`");
}

$uq_detail_clients = [];
$udc_res = $mysqli->query("SELECT client_id, client_name, team_client_name, company_name, production_email FROM client_master WHERE status IN ('Active', 'Passive') AND COALESCE(NULLIF(client_team, ''), 'Common') IN ('UQ', 'Common', 'UQ & XML') ORDER BY team_client_name, client_name");
if ($udc_res) {
    while ($r = $udc_res->fetch_assoc()) {
        $uq_detail_clients[] = $r;
    }
    $udc_res->free();
}

$uq_mode = $_GET['uq_mode'] ?? 'view';
$uq_edit_entry = null;
if ($uq_mode === 'edit') {
    $uq_edit_id = (int)($_GET['uq_id'] ?? 0);
    if ($uq_edit_id > 0) {
        $ue_stmt = $mysqli->prepare("SELECT ucd.*, cm.client_name, cm.team_client_name, cm.company_name, cm.production_email FROM uq_client_details ucd JOIN client_master cm ON ucd.client_id = cm.client_id WHERE ucd.id = ?");
        if ($ue_stmt) {
            $ue_stmt->bind_param("i", $uq_edit_id);
            $ue_stmt->execute();
            $uq_edit_entry = $ue_stmt->get_result()->fetch_assoc();
            $ue_stmt->close();
        }
    }
    if (!$uq_edit_entry) $uq_mode = 'view';
}

$uq_client_details_list = [];
$ucd_res = $mysqli->query("SELECT ucd.id, ucd.client_id, ucd.journal_name, ucd.status, ucd.season, ucd.remarks, ucd.dtd, ucd.portal_link,
                                  cm.client_name, cm.team_client_name, cm.company_name, cm.production_email
                           FROM uq_client_details ucd
                           JOIN client_master cm ON ucd.client_id = cm.client_id
                           ORDER BY COALESCE(NULLIF(cm.team_client_name, ''), cm.client_name) ASC, ucd.journal_name ASC");
if ($ucd_res) {
    while ($r = $ucd_res->fetch_assoc()) {
        $uq_client_details_list[] = $r;
    }
    $ucd_res->free();
}

$active_cd_tab = $_GET['active_tab'] ?? 'clientStatusPane';
if ($uq_mode === 'add' || $uq_mode === 'edit') {
    $active_cd_tab = 'clientDetailsPane';
}
if (!in_array($active_cd_tab, ['clientStatusPane', 'tsPagSummaryPane', 'clientDetailsPane'], true)) {
    $active_cd_tab = 'clientStatusPane';
}

// Keep an untouched template of $clients for per-month range calculations
$base_clients_template = $clients;

if (!function_exists('cd_compute_range_data')) {
    function cd_compute_range_data(mysqli $mysqli, string $rs, string $re, array $clients, array $client_name_map, string $filter_client = ''): array {
        $rs_esc = $mysqli->real_escape_string($rs);
        $re_esc = $mysqli->real_escape_string($re);

        // 2. Completed count from Input Output Sheet logic (per client_id)
        $comp_sql = "SELECT j.client_id, COUNT(*) AS cnt
            FROM jobs j
            JOIN job_master jm ON j.process_id = jm.job_id
            LEFT JOIN ce ON ce.job_id = j.job_id
            LEFT JOIN le ON le.job_id = j.job_id
            LEFT JOIN pag ON pag.job_id = j.job_id
            LEFT JOIN qc ON qc.job_id = j.job_id
            WHERE (
                (UPPER(REPLACE(jm.job_name, ' ', '')) IN ('CE', 'CE+XML')
                 AND LOWER(TRIM(COALESCE(le.status,''))) LIKE '%completed%'
                 AND le.status_button = 'Moved')
                OR (UPPER(REPLACE(jm.job_name, ' ', '')) NOT IN ('CE', 'CE+XML')
                    AND (
                        LOWER(TRIM(COALESCE(qc.status,''))) LIKE '%completed%'
                        OR (qc.dispatch_date IS NOT NULL AND YEAR(qc.dispatch_date) > 0)
                        OR (j.dispatch_date IS NOT NULL AND YEAR(j.dispatch_date) > 0)
                    ))
            )
              AND DATE(COALESCE(
                  CASE WHEN YEAR(qc.dispatch_date) > 0 THEN qc.dispatch_date END,
                  CASE WHEN YEAR(j.dispatch_date) > 0 THEN j.dispatch_date END,
                  le.last_updated,
                  j.job_date
              )) BETWEEN '$rs_esc' AND '$re_esc'
            GROUP BY j.client_id";
        $r_comp = $mysqli->query($comp_sql);
        if ($r_comp) {
            while ($r = $r_comp->fetch_assoc()) {
                $cid = (int)$r['client_id'];
                if (isset($clients[$cid])) {
                    $clients[$cid]['completed'] = (int)$r['cnt'];
                }
            }
            $r_comp->free();
        }

        // 3. In CE (not completed / in progress)
        $r_ce = $mysqli->query("SELECT j.client_id, COUNT(*) AS cnt
            FROM ce c
            JOIN jobs j ON j.job_id = c.job_id
            WHERE LOWER(TRIM(COALESCE(c.status,''))) NOT LIKE '%completed%'
              AND LOWER(TRIM(COALESCE(c.status,''))) NOT LIKE '%done%'
              AND DATE(j.job_date) BETWEEN '$rs_esc' AND '$re_esc'
            GROUP BY j.client_id");
        if ($r_ce) {
            while ($r = $r_ce->fetch_assoc()) {
                $cid = (int)$r['client_id'];
                if (isset($clients[$cid])) {
                    $clients[$cid]['in_ce'] = (int)$r['cnt'];
                }
            }
            $r_ce->free();
        }

        // 4. In LE (not completed / in progress)
        $r_le = $mysqli->query("SELECT j.client_id, COUNT(*) AS cnt
            FROM le l
            JOIN jobs j ON j.job_id = l.job_id
            WHERE LOWER(TRIM(COALESCE(l.status,''))) NOT LIKE '%completed%'
              AND LOWER(TRIM(COALESCE(l.status,''))) NOT LIKE '%done%'
              AND DATE(COALESCE(CASE WHEN YEAR(l.date) > 0 THEN l.date END, l.created_at, j.job_date)) BETWEEN '$rs_esc' AND '$re_esc'
            GROUP BY j.client_id");
        if ($r_le) {
            while ($r = $r_le->fetch_assoc()) {
                $cid = (int)$r['client_id'];
                if (isset($clients[$cid])) {
                    $clients[$cid]['in_le'] = (int)$r['cnt'];
                }
            }
            $r_le->free();
        }

        // 5. In PAG (not completed / in progress)
        $r_pag = $mysqli->query("SELECT j.client_id, COUNT(*) AS cnt
            FROM pag p
            JOIN jobs j ON j.job_id = p.job_id
            WHERE LOWER(TRIM(COALESCE(p.status,''))) NOT LIKE '%completed%'
              AND LOWER(TRIM(COALESCE(p.status,''))) NOT LIKE '%done%'
              AND DATE(COALESCE(CASE WHEN YEAR(p.date) > 0 THEN p.date END, p.created_at, j.job_date)) BETWEEN '$rs_esc' AND '$re_esc'
            GROUP BY j.client_id");
        if ($r_pag) {
            while ($r = $r_pag->fetch_assoc()) {
                $cid = (int)$r['client_id'];
                if (isset($clients[$cid])) {
                    $clients[$cid]['in_pag'] = (int)$r['cnt'];
                }
            }
            $r_pag->free();
        }

        // 6. In AP (not completed / in progress)
        $r_ap = $mysqli->query("SELECT COALESCE(NULLIF(j.client_id, 0), 0) AS cid, a.client AS ap_client, COUNT(*) AS cnt
            FROM ap_assign a
            LEFT JOIN jobs j ON j.job_id = a.job_id
            WHERE LOWER(TRIM(COALESCE(a.status,''))) NOT LIKE '%completed%'
              AND LOWER(TRIM(COALESCE(a.status,''))) NOT LIKE '%done%'
              AND DATE(COALESCE(CASE WHEN YEAR(a.date) > 0 THEN a.date END, a.created_at)) BETWEEN '$rs_esc' AND '$re_esc'
            GROUP BY cid, ap_client");
        if ($r_ap) {
            while ($r = $r_ap->fetch_assoc()) {
                $cid = (int)$r['cid'];
                if ($cid === 0 && !empty($r['ap_client'])) {
                    $key = strtolower(trim((string)$r['ap_client']));
                    $cid = $client_name_map[$key] ?? 0;
                }
                if ($cid > 0 && isset($clients[$cid])) {
                    $clients[$cid]['in_ap'] += (int)$r['cnt'];
                }
            }
            $r_ap->free();
        }

        // 7. TS / Pagination Client Summary (Completed TS files & pages)
        $r_ts = $mysqli->query("SELECT j.client_id,
                COUNT(*) AS articles,
                COALESCE(SUM(COALESCE(NULLIF(p.pages, 0), j.page_count, 0)), 0) AS pages
            FROM pag p
            JOIN jobs j ON j.job_id = p.job_id
            WHERE LOWER(TRIM(COALESCE(p.status,''))) LIKE '%completed%'
              AND DATE(COALESCE(CASE WHEN YEAR(p.pag_date) > 0 THEN p.pag_date END, p.last_updated, j.job_date)) BETWEEN '$rs_esc' AND '$re_esc'
            GROUP BY j.client_id");
        if ($r_ts) {
            while ($r = $r_ts->fetch_assoc()) {
                $cid = (int)$r['client_id'];
                if (isset($clients[$cid])) {
                    $clients[$cid]['ts_articles'] = (int)$r['articles'];
                    $clients[$cid]['ts_pages']    = (int)$r['pages'];
                }
            }
            $r_ts->free();
        }

        // Save base counts before applying manual entries
        foreach ($clients as $ck => $cv) {
            $clients[$ck]['base_completed'] = $cv['completed'];
            $clients[$ck]['base_in_ce']     = $cv['in_ce'];
            $clients[$ck]['base_in_le']     = $cv['in_le'];
            $clients[$ck]['base_in_pag']    = $cv['in_pag'];
            $clients[$ck]['base_in_ap']     = $cv['in_ap'];
            $clients[$ck]['has_manual']     = false;
        }

        // 8. Add manual entries from Add Entry modal
        $r_man = $mysqli->query("SELECT client_id, client_name, completed, in_ce, in_le, in_pag, in_ap FROM client_data_manual_entries WHERE entry_date BETWEEN '$rs_esc' AND '$re_esc'");
        if ($r_man) {
            while ($mr = $r_man->fetch_assoc()) {
                $mcid = !empty($mr['client_id']) ? (int)$mr['client_id'] : 0;
                $mname = trim((string)($mr['client_name'] ?? ''));
                $target_key = null;
                if ($mcid > 0 && isset($clients[$mcid])) {
                    $target_key = $mcid;
                } elseif ($mname !== '' && isset($client_name_map[strtolower($mname)])) {
                    $target_key = $client_name_map[strtolower($mname)];
                } elseif ($mname !== '') {
                    $target_key = 'custom_' . strtolower($mname);
                    if (!isset($clients[$target_key])) {
                        $clients[$target_key] = [
                            'client_id' => 0,
                            'name' => $mname,
                            'raw_name' => $mname,
                            'completed' => 0, 'in_ce' => 0, 'in_le' => 0, 'in_pag' => 0, 'in_ap' => 0,
                            'base_completed' => 0, 'base_in_ce' => 0, 'base_in_le' => 0, 'base_in_pag' => 0, 'base_in_ap' => 0,
                            'has_manual' => true,
                            'ts_articles' => 0, 'ts_pages' => 0,
                        ];
                    }
                }
                if ($target_key !== null && isset($clients[$target_key])) {
                    $clients[$target_key]['completed']  += (int)$mr['completed'];
                    $clients[$target_key]['in_ce']      += (int)$mr['in_ce'];
                    $clients[$target_key]['in_le']      += (int)$mr['in_le'];
                    $clients[$target_key]['in_pag']     += (int)$mr['in_pag'];
                    $clients[$target_key]['in_ap']      += (int)$mr['in_ap'];
                    $clients[$target_key]['has_manual']  = true;
                }
            }
            $r_man->free();
        }

        if ($filter_client !== '') {
            $clients = array_filter($clients, function ($c) use ($filter_client) {
                return strcasecmp(trim((string)$c['name']), $filter_client) === 0
                    || strcasecmp(trim((string)($c['raw_name'] ?? '')), $filter_client) === 0;
            });
        }

        $totals = [
            'completed' => 0, 'in_ce' => 0, 'in_le' => 0, 'in_pag' => 0, 'in_ap' => 0,
            'ts_articles' => 0, 'ts_pages' => 0,
        ];
        foreach ($clients as $c) {
            foreach ($totals as $k => $v) {
                $totals[$k] += $c[$k];
            }
        }

        return ['clients' => $clients, 'totals' => $totals];
    }
}

$cd_has_month_range = ($start_month !== '' || $end_month !== '');
$cd_range_months = [];
if ($cd_has_month_range) {
    $sm = preg_match('/^\d{4}-\d{2}$/', $start_month) ? $start_month : $end_month;
    $em = preg_match('/^\d{4}-\d{2}$/', $end_month)   ? $end_month   : $start_month;
    if ($sm !== '' && $em !== '') {
        if ($em < $sm) { $t = $sm; $sm = $em; $em = $t; }
        $cur = new DateTime($sm . '-01');
        $end = new DateTime($em . '-01');
        while ($cur <= $end) {
            $mStart = $cur->format('Y-m-01');
            $mEnd   = $cur->format('Y-m-t');
            $cd_range_months[$cur->format('Y-m')] = [
                'label' => $cur->format('M Y'),
                'start' => $mStart,
                'end'   => $mEnd,
                'data'  => cd_compute_range_data($mysqli, $mStart, $mEnd, $base_clients_template, $client_name_map, $filter_client),
            ];
            $cur->modify('+1 month');
        }
    }
}

// 2. Completed count from Input Output Sheet logic (per client_id)
$comp_sql = "SELECT j.client_id, COUNT(*) AS cnt
    FROM jobs j
    JOIN job_master jm ON j.process_id = jm.job_id
    LEFT JOIN ce ON ce.job_id = j.job_id
    LEFT JOIN le ON le.job_id = j.job_id
    LEFT JOIN pag ON pag.job_id = j.job_id
    LEFT JOIN qc ON qc.job_id = j.job_id
    WHERE (
        (UPPER(REPLACE(jm.job_name, ' ', '')) IN ('CE', 'CE+XML')
         AND LOWER(TRIM(COALESCE(le.status,''))) LIKE '%completed%'
         AND le.status_button = 'Moved')
        OR (UPPER(REPLACE(jm.job_name, ' ', '')) NOT IN ('CE', 'CE+XML')
            AND (
                LOWER(TRIM(COALESCE(qc.status,''))) LIKE '%completed%'
                OR (qc.dispatch_date IS NOT NULL AND YEAR(qc.dispatch_date) > 0)
                OR (j.dispatch_date IS NOT NULL AND YEAR(j.dispatch_date) > 0)
            ))
    )
      AND DATE(COALESCE(
          CASE WHEN YEAR(qc.dispatch_date) > 0 THEN qc.dispatch_date END,
          CASE WHEN YEAR(j.dispatch_date) > 0 THEN j.dispatch_date END,
          le.last_updated,
          j.job_date
      )) BETWEEN '$rs_esc' AND '$re_esc'
    GROUP BY j.client_id";
$r_comp = $mysqli->query($comp_sql);
if ($r_comp) {
    while ($r = $r_comp->fetch_assoc()) {
        $cid = (int)$r['client_id'];
        if (isset($clients[$cid])) {
            $clients[$cid]['completed'] = (int)$r['cnt'];
        }
    }
    $r_comp->free();
}

// 3. In CE (not completed / in progress)
$r_ce = $mysqli->query("SELECT j.client_id, COUNT(*) AS cnt
    FROM ce c
    JOIN jobs j ON j.job_id = c.job_id
    WHERE LOWER(TRIM(COALESCE(c.status,''))) NOT LIKE '%completed%'
      AND LOWER(TRIM(COALESCE(c.status,''))) NOT LIKE '%done%'
      AND DATE(j.job_date) BETWEEN '$rs_esc' AND '$re_esc'
    GROUP BY j.client_id");
if ($r_ce) {
    while ($r = $r_ce->fetch_assoc()) {
        $cid = (int)$r['client_id'];
        if (isset($clients[$cid])) {
            $clients[$cid]['in_ce'] = (int)$r['cnt'];
        }
    }
    $r_ce->free();
}

// 4. In LE (not completed / in progress)
$r_le = $mysqli->query("SELECT j.client_id, COUNT(*) AS cnt
    FROM le l
    JOIN jobs j ON j.job_id = l.job_id
    WHERE LOWER(TRIM(COALESCE(l.status,''))) NOT LIKE '%completed%'
      AND LOWER(TRIM(COALESCE(l.status,''))) NOT LIKE '%done%'
      AND DATE(COALESCE(CASE WHEN YEAR(l.date) > 0 THEN l.date END, l.created_at, j.job_date)) BETWEEN '$rs_esc' AND '$re_esc'
    GROUP BY j.client_id");
if ($r_le) {
    while ($r = $r_le->fetch_assoc()) {
        $cid = (int)$r['client_id'];
        if (isset($clients[$cid])) {
            $clients[$cid]['in_le'] = (int)$r['cnt'];
        }
    }
    $r_le->free();
}

// 5. In PAG (not completed / in progress)
$r_pag = $mysqli->query("SELECT j.client_id, COUNT(*) AS cnt
    FROM pag p
    JOIN jobs j ON j.job_id = p.job_id
    WHERE LOWER(TRIM(COALESCE(p.status,''))) NOT LIKE '%completed%'
      AND LOWER(TRIM(COALESCE(p.status,''))) NOT LIKE '%done%'
      AND DATE(COALESCE(CASE WHEN YEAR(p.date) > 0 THEN p.date END, p.created_at, j.job_date)) BETWEEN '$rs_esc' AND '$re_esc'
    GROUP BY j.client_id");
if ($r_pag) {
    while ($r = $r_pag->fetch_assoc()) {
        $cid = (int)$r['client_id'];
        if (isset($clients[$cid])) {
            $clients[$cid]['in_pag'] = (int)$r['cnt'];
        }
    }
    $r_pag->free();
}

// 6. In AP (not completed / in progress)
$r_ap = $mysqli->query("SELECT COALESCE(NULLIF(j.client_id, 0), 0) AS cid, a.client AS ap_client, COUNT(*) AS cnt
    FROM ap_assign a
    LEFT JOIN jobs j ON j.job_id = a.job_id
    WHERE LOWER(TRIM(COALESCE(a.status,''))) NOT LIKE '%completed%'
      AND LOWER(TRIM(COALESCE(a.status,''))) NOT LIKE '%done%'
      AND DATE(COALESCE(CASE WHEN YEAR(a.date) > 0 THEN a.date END, a.created_at)) BETWEEN '$rs_esc' AND '$re_esc'
    GROUP BY cid, ap_client");
if ($r_ap) {
    while ($r = $r_ap->fetch_assoc()) {
        $cid = (int)$r['cid'];
        if ($cid === 0 && !empty($r['ap_client'])) {
            $key = strtolower(trim((string)$r['ap_client']));
            $cid = $client_name_map[$key] ?? 0;
        }
        if ($cid > 0 && isset($clients[$cid])) {
            $clients[$cid]['in_ap'] += (int)$r['cnt'];
        }
    }
    $r_ap->free();
}

// 7. TS / Pagination Client Summary (Completed TS files & pages)
$cur_year = (int)date('Y');
$r_ts = $mysqli->query("SELECT j.client_id,
        COUNT(*) AS articles,
        COALESCE(SUM(COALESCE(NULLIF(p.pages, 0), j.page_count, 0)), 0) AS pages
    FROM pag p
    JOIN jobs j ON j.job_id = p.job_id
    WHERE LOWER(TRIM(COALESCE(p.status,''))) LIKE '%completed%'
      AND DATE(COALESCE(CASE WHEN YEAR(p.pag_date) > 0 THEN p.pag_date END, p.last_updated, j.job_date)) BETWEEN '$rs_esc' AND '$re_esc'
    GROUP BY j.client_id");
if ($r_ts) {
    while ($r = $r_ts->fetch_assoc()) {
        $cid = (int)$r['client_id'];
        if (isset($clients[$cid])) {
            $clients[$cid]['ts_articles'] = (int)$r['articles'];
            $clients[$cid]['ts_pages']    = (int)$r['pages'];
        }
    }
    $r_ts->free();
}

// Save base counts before applying manual entries
foreach ($clients as $ck => $cv) {
    $clients[$ck]['base_completed'] = $cv['completed'];
    $clients[$ck]['base_in_ce']     = $cv['in_ce'];
    $clients[$ck]['base_in_le']     = $cv['in_le'];
    $clients[$ck]['base_in_pag']    = $cv['in_pag'];
    $clients[$ck]['base_in_ap']     = $cv['in_ap'];
    $clients[$ck]['has_manual']     = false;
}

// 8. Add manual entries from Add Entry modal
$r_man = $mysqli->query("SELECT client_id, client_name, completed, in_ce, in_le, in_pag, in_ap FROM client_data_manual_entries WHERE entry_date BETWEEN '$rs_esc' AND '$re_esc'");
if ($r_man) {
    while ($mr = $r_man->fetch_assoc()) {
        $mcid = !empty($mr['client_id']) ? (int)$mr['client_id'] : 0;
        $mname = trim((string)($mr['client_name'] ?? ''));
        $target_key = null;
        if ($mcid > 0 && isset($clients[$mcid])) {
            $target_key = $mcid;
        } elseif ($mname !== '' && isset($client_name_map[strtolower($mname)])) {
            $target_key = $client_name_map[strtolower($mname)];
        } elseif ($mname !== '') {
            $target_key = 'custom_' . strtolower($mname);
            if (!isset($clients[$target_key])) {
                $clients[$target_key] = [
                    'client_id' => 0,
                    'name' => $mname,
                    'raw_name' => $mname,
                    'completed' => 0,
                    'in_ce' => 0,
                    'in_le' => 0,
                    'in_pag' => 0,
                    'in_ap' => 0,
                    'base_completed' => 0,
                    'base_in_ce' => 0,
                    'base_in_le' => 0,
                    'base_in_pag' => 0,
                    'base_in_ap' => 0,
                    'has_manual' => true,
                    'ts_articles' => 0,
                    'ts_pages' => 0,
                ];
            }
        }
        if ($target_key !== null) {
            $clients[$target_key]['completed']  += (int)$mr['completed'];
            $clients[$target_key]['in_ce']      += (int)$mr['in_ce'];
            $clients[$target_key]['in_le']      += (int)$mr['in_le'];
            $clients[$target_key]['in_pag']     += (int)$mr['in_pag'];
            $clients[$target_key]['in_ap']      += (int)$mr['in_ap'];
            $clients[$target_key]['has_manual']  = true;
        }
    }
    $r_man->free();
}

// Build client dropdown options before filtering
$client_filter_options = [];
foreach ($clients as $c) {
    $cname = trim((string)$c['name']);
    if ($cname !== '') {
        $client_filter_options[$cname] = $cname;
    }
}
natcasesort($client_filter_options);

if ($filter_client !== '') {
    $clients = array_filter($clients, function ($c) use ($filter_client) {
        return strcasecmp(trim((string)$c['name']), $filter_client) === 0
            || strcasecmp(trim((string)($c['raw_name'] ?? '')), $filter_client) === 0;
    });
}

// Compute Totals
$totals = [
    'completed' => 0, 'in_ce' => 0, 'in_le' => 0, 'in_pag' => 0, 'in_ap' => 0,
    'ts_articles' => 0, 'ts_pages' => 0,
];
foreach ($clients as $c) {
    foreach ($totals as $k => $v) {
        $totals[$k] += $c[$k];
    }
}
?>
<?php require 'header.php'; ?>
    <style>
        body { background-color: #f8f9fa; font-size: 13px; }
        .client-main-wrap { padding: 20px; max-width: 1200px; margin: 0 auto; }
        .page-title-container {
            background-color: #6c757d; color: #fff; padding: 12px 20px; border-radius: 10px;
            margin-bottom: 16px; display: flex; align-items: center; justify-content: space-between;
        }
        .client-table { border-collapse: separate !important; border-spacing: 0 !important; }
        .client-table thead th {
            background-color: #5e6b77 !important; color: #ffffff !important;
            border: 1px solid #dee2e6 !important; font-weight: 600; font-size: 12.5px;
            text-transform: uppercase; letter-spacing: 0.025em; padding: 8px 10px;
            vertical-align: middle; box-shadow: none !important;
        }
        .client-table th, .client-table td { font-size: 12.5px; padding: 6px 10px; vertical-align: middle; border-color: #dee2e6 !important; }
        #clientStatusTable th.col-clients,
        #clientStatusTable td:first-child { width: 300px; min-width: 260px; max-width: 320px; white-space: normal; word-break: break-word; }
        .row-total { background-color: #eef2ff !important; font-weight: 700; }
        #prodTabs.nav-pills {
            background: #f1f5f9;
            padding: 3px;
            border-radius: 8px;
            gap: 4px;
            display: inline-flex;
        }
        #prodTabs .nav-link {
            border-radius: 6px;
            font-size: 0.78rem;
            font-weight: 600;
            color: #475569;
            padding: 5px 12px !important;
            border: none;
            background: transparent;
            cursor: pointer;
        }
        #prodTabs .nav-link.active {
            background: #2563eb;
            color: #ffffff;
            box-shadow: 0 1px 3px rgba(37, 99, 235, 0.3);
        }
    </style>
<div class="client-main-wrap">
    <?php if ($uq_mode !== 'add' && $uq_mode !== 'edit'): ?>
    <div class="page-title-container">
        <div>
            <h5 class="mb-0"><i class="fas fa-users me-2"></i>Client Data</h5>
            <small class="opacity-75">Range: <?= h(date('d-m-Y', strtotime($range_start))) ?> to <?= h(date('d-m-Y', strtotime($range_end))) ?></small>
        </div>
        <button type="button" class="btn btn-success btn-sm" onclick="exportClientDataExcel()">
            <i class="fas fa-file-excel me-1"></i> Export Excel
        </button>
    </div>

    <!-- Summary-Style Filter Bar -->
    <div class="card mb-3 shadow-sm">
        <div class="card-body py-3">
            <form method="get" class="row g-2 align-items-end">
                <input type="hidden" name="active_tab" id="filterActiveTab" value="<?= h($active_cd_tab) ?>">
                <div class="col-md-2">
                    <label class="form-label small mb-1 fw-semibold">Start Month</label>
                    <input type="month" name="start_month" value="<?= h($start_month) ?>" class="form-control form-control-sm">
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1 fw-semibold">End Month</label>
                    <input type="month" name="end_month" value="<?= h($end_month) ?>" class="form-control form-control-sm">
                </div>
                <div class="col-md-3">
                    <label class="form-label small mb-1 fw-semibold">Select Client</label>
                    <select name="client" class="form-select form-select-sm">
                        <option value="">All Clients</option>
                        <?php foreach ($client_filter_options as $cl_name): ?>
                            <option value="<?= h($cl_name) ?>" <?= strcasecmp($filter_client, $cl_name) === 0 ? 'selected' : '' ?>><?= h($cl_name) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1 fw-semibold">Select Month</label>
                    <select name="month" class="form-select form-select-sm">
                        <option value="">Select Month</option>
                        <?php for ($m = 1; $m <= 12; $m++): ?>
                            <option value="<?= $m ?>" <?= ((string)$filter_month === (string)$m) ? 'selected' : '' ?>><?= date('F', mktime(0, 0, 0, $m, 1)) ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
                <div class="col-md-1">
                    <label class="form-label small mb-1 fw-semibold">Select Year</label>
                    <select name="year" class="form-select form-select-sm">
                        <option value="">Year</option>
                        <?php for ($y = $cur_yr - 2; $y <= $cur_yr + 1; $y++): ?>
                            <option value="<?= $y ?>" <?= ((string)$filter_year === (string)$y) ? 'selected' : '' ?>><?= $y ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
                <div class="col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm flex-grow-1"><i class="fas fa-filter me-1"></i> Apply Filters</button>
                    <a href="client_data.php?active_tab=<?= urlencode($active_cd_tab) ?>" class="btn btn-outline-secondary btn-sm"><i class="fas fa-undo me-1"></i> Reset</a>
                </div>
            </form>
        </div>
    </div>

    <div class="mb-3 d-flex align-items-center justify-content-between flex-wrap gap-2">
        <ul class="nav nav-pills nav-pills-sm" id="prodTabs" role="tablist">
            <?php if ($active_cd_tab === 'tsPagSummaryPane'): ?>
            <li class="nav-item" role="presentation">
                <button class="nav-link active py-1 px-3" type="button">UQ Client Pages</button>
            </li>
            <?php else: ?>
            <li class="nav-item" role="presentation">
                <button class="nav-link active py-1 px-3" type="button">Client Status Summary (<?= date('d-M-Y') ?>)</button>
            </li>
            <?php endif; ?>
        </ul>
        <span class="badge bg-secondary">Clients: <?= count($clients) ?></span>
    </div>
    <?php endif; ?>

    <div class="tab-content">
        <?php if ($active_cd_tab === 'clientStatusPane'): ?>
        <!-- Tab 1: Client Status Summary (Main Page) -->
        <div class="tab-pane fade show active" id="clientStatusPane" role="tabpanel">
            <?php if (!empty($_GET['msg'])): ?>
                <div class="alert alert-success alert-dismissible fade show py-2 mb-2" role="alert">
                    <i class="fas fa-check-circle me-1"></i> <?= h($_GET['msg']) ?>
                    <button type="button" class="btn-close py-2" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            <?php
                $csTables = !empty($cd_range_months)
                    ? $cd_range_months
                    : ['all' => ['label' => '', 'start' => $range_start, 'end' => $range_end, 'data' => ['clients' => $clients, 'totals' => $totals]]];
            ?>
            <?php foreach ($csTables as $tblKey => $tblInfo):
                $tblClients = $tblInfo['data']['clients'];
                $tblTotals  = $tblInfo['data']['totals'];
                $tblLabel   = $tblInfo['label'];
            ?>
            <div class="card shadow-sm <?= $tblLabel !== '' ? 'mb-3' : '' ?>">
                <?php if ($tblLabel !== ''): ?>
                    <div class="card-header py-2 bg-dark text-white d-flex justify-content-between align-items-center">
                        <span class="fw-bold small"><i class="fas fa-calendar-alt me-1"></i> Client Status Summary (<?= h($tblLabel) ?>)</span>
                        <span class="badge bg-light text-dark">Clients: <?= count($tblClients) ?></span>
                    </div>
                <?php endif; ?>
                <div class="card-body p-0">
                    <div class="table-responsive" style="max-height: 650px;">
                        <table <?= $tblLabel === '' ? 'id="clientStatusTable"' : '' ?> class="table table-bordered table-hover client-table mb-0">
                            <thead class="table-dark sticky-top">
                                <tr>
                                    <th class="col-clients">Clients</th>
                                    <th class="text-center">Completed</th>
                                    <th class="text-center">In CE</th>
                                    <th class="text-center">In LE</th>
                                    <th class="text-center">In PAG</th>
                                    <th class="text-center">In AP</th>
                                    <th class="text-center" style="width: 100px;">Actions</th>
                                </tr>
                                <tr class="row-total text-dark">
                                    <td>Total</td>
                                    <td class="text-center"><?= number_format($tblTotals['completed']) ?></td>
                                    <td class="text-center"><?= number_format($tblTotals['in_ce']) ?></td>
                                    <td class="text-center"><?= number_format($tblTotals['in_le']) ?></td>
                                    <td class="text-center"><?= number_format($tblTotals['in_pag']) ?></td>
                                    <td class="text-center"><?= number_format($tblTotals['in_ap']) ?></td>
                                    <td></td>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($tblClients as $c): ?>
                                <tr>
                                    <td class="fw-semibold" style="color: #0d6efd !important;"><?= h($c['name']) ?></td>
                                    <td class="text-center"><?= $c['completed'] ?></td>
                                    <td class="text-center"><?= $c['in_ce'] ?></td>
                                    <td class="text-center"><?= $c['in_le'] ?></td>
                                    <td class="text-center"><?= $c['in_pag'] ?></td>
                                    <td class="text-center"><?= $c['in_ap'] ?></td>
                                    <td class="text-center text-nowrap">
                                        <button type="button" class="btn btn-outline-primary btn-sm py-0 px-1" title="Edit"
                                                onclick="openEditClientModal(this)"
                                                data-client-id="<?= (int)$c['client_id'] ?>"
                                                data-client-name="<?= h($c['name']) ?>"
                                                data-completed="<?= (int)$c['completed'] ?>"
                                                data-in-ce="<?= (int)$c['in_ce'] ?>"
                                                data-in-le="<?= (int)$c['in_le'] ?>"
                                                data-in-pag="<?= (int)$c['in_pag'] ?>"
                                                data-in-ap="<?= (int)$c['in_ap'] ?>"
                                                data-base-completed="<?= (int)($c['base_completed'] ?? 0) ?>"
                                                data-base-in-ce="<?= (int)($c['base_in_ce'] ?? 0) ?>"
                                                data-base-in-le="<?= (int)($c['base_in_le'] ?? 0) ?>"
                                                data-base-in-pag="<?= (int)($c['base_in_pag'] ?? 0) ?>"
                                                data-base-in-ap="<?= (int)($c['base_in_ap'] ?? 0) ?>">
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        <form method="post" class="d-inline" onsubmit="return confirm('Delete manual entries for <?= h(addslashes($c['name'])) ?>?');">
                                            <input type="hidden" name="action" value="delete_client_entry">
                                            <input type="hidden" name="client_id" value="<?= (int)$c['client_id'] ?>">
                                            <input type="hidden" name="client_name" value="<?= h($c['name']) ?>">
                                            <input type="hidden" name="range_start" value="<?= h($tblInfo['start']) ?>">
                                            <input type="hidden" name="range_end" value="<?= h($tblInfo['end']) ?>">
                                            <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-1" title="Delete Manual Entries">
                                                <i class="fas fa-trash-alt"></i>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <?php elseif ($active_cd_tab === 'tsPagSummaryPane'): ?>
        <!-- Tab 2: UQ Client Pages -->
        <div class="tab-pane fade show active" id="tsPagSummaryPane" role="tabpanel">
            <?php
                $pgTables = !empty($cd_range_months)
                    ? $cd_range_months
                    : ['all' => ['label' => '', 'start' => $range_start, 'end' => $range_end, 'data' => ['clients' => $clients, 'totals' => $totals]]];
            ?>
            <?php foreach ($pgTables as $tblKey => $tblInfo):
                $tblClients = $tblInfo['data']['clients'];
                $tblTotals  = $tblInfo['data']['totals'];
                $tblLabel   = $tblInfo['label'];
            ?>
            <div class="card shadow-sm <?= $tblLabel !== '' ? 'mb-3' : '' ?>">
                <?php if ($tblLabel !== ''): ?>
                    <div class="card-header py-2 bg-dark text-white d-flex justify-content-between align-items-center">
                        <span class="fw-bold small"><i class="fas fa-calendar-alt me-1"></i> UQ Client Pages (<?= h($tblLabel) ?>)</span>
                        <span class="badge bg-light text-dark">Clients: <?= count($tblClients) ?></span>
                    </div>
                <?php endif; ?>
                <div class="card-body p-0">
                    <div class="table-responsive" style="max-height: 650px;">
                        <table <?= $tblLabel === '' ? 'id="clientPagTable"' : '' ?> class="table table-bordered table-hover client-table mb-0" style="table-layout: fixed; width: 100%;">
                            <thead class="table-dark sticky-top">
                                <tr>
                                    <th style="width: 380px;">Client</th>
                                    <th class="text-center" style="width: 240px;">Articles</th>
                                    <th class="text-center">Pages</th>
                                </tr>
                                <tr class="row-total text-dark">
                                    <td>Total</td>
                                    <td class="text-center"><?= number_format($tblTotals['ts_articles']) ?></td>
                                    <td class="text-center"><?= number_format($tblTotals['ts_pages']) ?></td>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($tblClients as $c): ?>
                                <tr>
                                    <td class="fw-semibold" style="color: #0d6efd !important;"><?= h($c['name']) ?></td>
                                    <td class="text-center"><?= $c['ts_articles'] ?></td>
                                    <td class="text-center"><?= number_format($c['ts_pages']) ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <?php elseif ($active_cd_tab === 'clientDetailsPane'): ?>
        <!-- Tab 3: Client Details -->
        <div class="tab-pane fade show active" id="clientDetailsPane" role="tabpanel">
            <?php if (!empty($_GET['msg']) && $active_cd_tab === 'clientDetailsPane'): ?>
                <div class="alert alert-<?= h($_GET['msg_type'] ?? 'success') ?> alert-dismissible fade show py-2 mb-2" role="alert">
                    <i class="fas fa-check-circle me-1"></i> <?= h($_GET['msg']) ?>
                    <button type="button" class="btn-close py-2" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <?php if ($uq_mode === 'add' || $uq_mode === 'edit'): ?>
                <div class="d-flex justify-content-between align-items-center mb-3" style="background-color: #6c757d; color: #ffffff; padding: 12px 20px; border-radius: 12px;">
                    <h5 class="fw-bold mb-0 text-white"><i class="fas fa-file-code me-2"></i><?= $uq_mode === 'edit' ? 'Edit UQ Client' : 'Add New UQ Client' ?></h5>
                    <a href="client_data.php?active_tab=clientDetailsPane" class="btn btn-secondary btn-sm"><i class="fas fa-arrow-left me-1"></i> Back</a>
                </div>
                <div class="card shadow-sm">
                    <div class="card-body">
                        <form method="post" autocomplete="off">
                            <input type="hidden" name="action" value="<?= $uq_mode === 'edit' ? 'edit_uq_client_detail' : 'add_uq_client_detail' ?>">
                            <?php if ($uq_mode === 'edit'): ?>
                                <input type="hidden" name="id" value="<?= (int)($uq_edit_entry['id'] ?? 0) ?>">
                            <?php endif; ?>

                            <!-- Form Row 1: Client, Journal, Status -->
                            <div class="row mb-3">
                                <div class="col-md-4">
                                    <label class="form-label fw-bold">Client Name <span class="text-danger">*</span></label>
                                    <select class="form-select form-select-sm" id="uq_cd_client_id" name="client_id" required <?= $uq_mode === 'edit' ? 'disabled' : '' ?> onchange="onUqCdClientChange(this)">
                                        <option value="">Select Client...</option>
                                        <?php
                                        $displayed_uq_clients = [];
                                        foreach ($uq_detail_clients as $udc):
                                            $display_name = !empty($udc['team_client_name']) ? $udc['team_client_name'] : $udc['client_name'];
                                            if (($uq_mode === 'edit' && isset($uq_edit_entry['client_id']) && $uq_edit_entry['client_id'] == $udc['client_id']) || !in_array($display_name, $displayed_uq_clients)):
                                                $displayed_uq_clients[] = $display_name;
                                        ?>
                                            <option value="<?= (int)$udc['client_id'] ?>"
                                                    <?= ($uq_mode === 'edit' && isset($uq_edit_entry['client_id']) && $uq_edit_entry['client_id'] == $udc['client_id']) ? 'selected' : '' ?>
                                                    data-company="<?= h($udc['company_name'] ?? '') ?>"
                                                    data-email="<?= h($udc['production_email'] ?? '') ?>">
                                                <?= h($display_name) ?>
                                            </option>
                                        <?php
                                            endif;
                                        endforeach;
                                        ?>
                                    </select>
                                    <?php if ($uq_mode === 'edit'): ?>
                                        <input type="hidden" name="client_id" value="<?= (int)($uq_edit_entry['client_id'] ?? 0) ?>">
                                    <?php endif; ?>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-bold">Journal Name <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control form-control-sm" name="journal_name" value="<?= isset($uq_edit_entry['journal_name']) ? h($uq_edit_entry['journal_name']) : '' ?>" required>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-bold">Status</label>
                                    <select class="form-select form-select-sm" name="status">
                                        <option value="Active" <?= (isset($uq_edit_entry['status']) && $uq_edit_entry['status'] === 'Active') ? 'selected' : '' ?>>Active</option>
                                        <option value="Inactive" <?= (isset($uq_edit_entry['status']) && $uq_edit_entry['status'] === 'Inactive') ? 'selected' : '' ?>>Inactive</option>
                                    </select>
                                </div>
                            </div>

                            <!-- Form Row 2: Company Name, Season, Mail ID -->
                            <div class="row mb-3">
                                <div class="col-md-4">
                                    <label class="form-label fw-bold text-muted">Company Name (Auto-fetched)</label>
                                    <div id="uq_cd_company_display" class="<?= ($uq_mode === 'edit' && !empty($uq_edit_entry['company_name'])) ? 'text-dark fw-bold' : 'text-muted' ?>" style="background-color: #e9ecef; border: 1px solid #ced4da; padding: 0.375rem 0.75rem; border-radius: 0.25rem; min-height: 35px;">
                                        <?= $uq_mode === 'edit' ? (h($uq_edit_entry['company_name'] ?? '') ?: 'No Company Name listed') : 'Select a client first...' ?>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-bold">Season</label>
                                    <select class="form-select form-select-sm" name="season">
                                        <option value="">-- Select Season --</option>
                                        <?php foreach ($uq_season_options as $s_opt): ?>
                                            <option value="<?= h($s_opt) ?>" <?= (isset($uq_edit_entry['season']) && $uq_edit_entry['season'] === $s_opt) ? 'selected' : '' ?>><?= h($s_opt) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-bold" for="uq_cd_production_email">Mail ID(Production)</label>
                                    <input type="text" class="form-control form-control-sm" name="production_email" id="uq_cd_production_email" placeholder="Enter production mail ID..." value="<?= $uq_mode === 'edit' ? h($uq_edit_entry['production_email'] ?? '') : '' ?>">
                                </div>
                            </div>

                            <!-- Form Row 3: Remarks, DTD, Portal Link -->
                            <div class="row mb-3">
                                <div class="col-md-5">
                                    <label class="form-label fw-bold">Remarks</label>
                                    <input type="text" class="form-control form-control-sm" name="remarks" value="<?= isset($uq_edit_entry['remarks']) ? h($uq_edit_entry['remarks']) : '' ?>" placeholder="Special instructions...">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label fw-bold">DTD</label>
                                    <input type="text" class="form-control form-control-sm" name="dtd" value="<?= isset($uq_edit_entry['dtd']) ? h($uq_edit_entry['dtd']) : '' ?>" placeholder="e.g. 3 Days">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-bold">Portal Link</label>
                                    <input type="text" class="form-control form-control-sm" name="portal_link" value="<?= isset($uq_edit_entry['portal_link']) ? h($uq_edit_entry['portal_link']) : '' ?>" placeholder="https://...">
                                </div>
                            </div>

                            <hr>
                            <button type="submit" class="btn btn-primary btn-sm px-4"><i class="fas fa-save me-1"></i> <?= $uq_mode === 'edit' ? 'Update Entry' : 'Save Entry' ?></button>
                        </form>
                    </div>
                </div>
            <?php else: ?>
                <div class="card shadow-sm">
                    <div class="card-header bg-white fw-bold py-2 d-flex justify-content-between align-items-center">
                        <span><i class="fas fa-info-circle me-1 text-primary"></i> Client Details</span>
                        <a href="client_data.php?active_tab=clientDetailsPane&uq_mode=add" class="btn btn-primary btn-sm">
                            <i class="fas fa-plus me-1"></i> Add Entry
                        </a>
                    </div>
                    <div class="card-body p-2 border-bottom bg-light">
                        <div class="row g-2 align-items-center">
                            <div class="col-md-4">
                                <input type="text" id="uqDetailSearch" class="form-control form-control-sm" placeholder="Search Client, Journal, Company, DTD..." oninput="filterUqClientDetails()">
                            </div>
                            <div class="col-md-2">
                                <select id="uqDetailStatusFilter" class="form-select form-select-sm" onchange="filterUqClientDetails()">
                                    <option value="">All Status</option>
                                    <option value="Active">Active</option>
                                    <option value="Inactive">Inactive</option>
                                </select>
                            </div>
                            <div class="col-auto">
                                <button type="button" class="btn btn-outline-secondary btn-sm" onclick="document.getElementById('uqDetailSearch').value=''; document.getElementById('uqDetailStatusFilter').value=''; filterUqClientDetails();">
                                    <i class="fas fa-undo me-1"></i> Reset
                                </button>
                            </div>
                        </div>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive" style="max-height: 650px;">
                            <table id="uqClientDetailsTable" class="table table-bordered table-hover client-table mb-0">
                                <thead class="table-dark sticky-top">
                                    <tr>
                                        <th class="text-center" style="width: 55px;">S.NO</th>
                                        <th>CLIENT NAME</th>
                                        <th>JOURNAL NAME</th>
                                        <th class="text-center">STATUS</th>
                                        <th>COMPANY NAME</th>
                                        <th class="text-center">SEASON</th>
                                        <th class="text-center">MAIL ID(PRODUCTION)</th>
                                        <th class="text-center">REMARKS</th>
                                        <th class="text-center">DTD</th>
                                        <th class="text-center">PORTAL LINK</th>
                                        <th class="text-center" style="width: 95px;">ACTIONS</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (!empty($uq_client_details_list)): $sno = 1; ?>
                                        <?php foreach ($uq_client_details_list as $ucd):
                                            $disp_client = !empty($ucd['team_client_name']) ? $ucd['team_client_name'] : $ucd['client_name'];
                                        ?>
                                        <tr data-status="<?= h($ucd['status']) ?>">
                                            <td class="text-center fw-bold"><?= $sno++ ?></td>
                                            <td class="fw-semibold" style="color: #0d6efd !important;"><?= h($disp_client) ?></td>
                                            <td><?= h($ucd['journal_name']) ?: '-' ?></td>
                                            <td class="text-center">
                                                <form method="post" style="display:inline; margin:0;">
                                                    <input type="hidden" name="action" value="toggle_uq_client_detail">
                                                    <input type="hidden" name="id" value="<?= (int)$ucd['id'] ?>">
                                                    <button type="submit" class="btn btn-sm <?= $ucd['status'] === 'Active' ? 'btn-success' : 'btn-danger' ?>" style="font-size:11px; padding:2px 8px; border-radius:4px; font-weight:700;">
                                                        <?= h($ucd['status']) ?>
                                                    </button>
                                                </form>
                                            </td>
                                            <td title="<?= h($ucd['company_name'] ?? '') ?>"><?= h($ucd['company_name'] ?? '') ?: '-' ?></td>
                                            <td class="text-center"><?= h($ucd['season'] ?? '') ?: '-' ?></td>
                                            <td class="text-center" title="<?= h($ucd['production_email'] ?? '') ?>"><?= h($ucd['production_email'] ?? '') ?: '-' ?></td>
                                            <td class="text-center" title="<?= h($ucd['remarks'] ?? '') ?>"><?= h($ucd['remarks'] ?? '') ?: '-' ?></td>
                                            <td class="text-center"><?= h($ucd['dtd'] ?? '') ?: '-' ?></td>
                                            <td class="text-center" title="<?= h($ucd['portal_link'] ?? '') ?>">
                                                <?php $pl = trim($ucd['portal_link'] ?? ''); ?>
                                                <?php if ($pl !== ''): ?>
                                                    <?php if (preg_match('/^https?:\/\//i', $pl)): ?>
                                                        <a href="<?= h($pl) ?>" target="_blank" rel="noopener noreferrer" class="text-primary text-decoration-underline"><?= h($pl) ?></a>
                                                    <?php else: ?>
                                                        <?= h($pl) ?>
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    -
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-center text-nowrap">
                                                <a href="client_data.php?active_tab=clientDetailsPane&uq_mode=edit&uq_id=<?= (int)$ucd['id'] ?>" class="btn btn-outline-primary btn-sm py-0 px-1" title="Edit">
                                                    <i class="fas fa-edit"></i>
                                                </a>
                                                <form method="post" class="d-inline" onsubmit="return confirm('Delete this entry?');">
                                                    <input type="hidden" name="action" value="delete_uq_client_detail">
                                                    <input type="hidden" name="id" value="<?= (int)$ucd['id'] ?>">
                                                    <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-1" title="Delete">
                                                        <i class="fas fa-trash-alt"></i>
                                                    </button>
                                                </form>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr id="uqDetailsEmptyRow"><td colspan="11" class="text-center text-muted py-4">No client details found. Click "Add Entry" to add one.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Add Entry Modal -->
<div class="modal fade" id="addClientEntryModal" tabindex="-1" aria-labelledby="addClientEntryModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white py-2">
                <h6 class="modal-title mb-0" id="addClientEntryModalLabel"><i class="fas fa-plus-circle me-1"></i> Add Client Status Entry</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="post">
                <input type="hidden" name="action" value="add_client_entry">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold small mb-1">Entry Date</label>
                        <input type="date" name="entry_date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold small mb-1">Client</label>
                        <select name="client_select" id="addEntryClientSelect" class="form-select form-select-sm" required onchange="toggleCustomClientInput(this.value)">
                            <option value="">Select Client</option>
                            <?php foreach ($clients as $c): if (!empty($c['client_id'])): ?>
                                <option value="<?= (int)$c['client_id'] ?>"><?= h($c['name']) ?></option>
                            <?php endif; endforeach; ?>
                            <option value="__new__">+ New / Other Client</option>
                        </select>
                    </div>
                    <div class="mb-3 d-none" id="customClientWrap">
                        <label class="form-label fw-semibold small mb-1">New Client Name</label>
                        <input type="text" name="custom_client_name" id="customClientInput" class="form-control form-control-sm" placeholder="Enter client name">
                    </div>
                    <div class="row g-2">
                        <div class="col-4">
                            <label class="form-label fw-semibold small mb-1">Completed</label>
                            <input type="number" name="completed" min="0" value="0" class="form-control form-control-sm text-center">
                        </div>
                        <div class="col-4">
                            <label class="form-label fw-semibold small mb-1">In CE</label>
                            <input type="number" name="in_ce" min="0" value="0" class="form-control form-control-sm text-center">
                        </div>
                        <div class="col-4">
                            <label class="form-label fw-semibold small mb-1">In LE</label>
                            <input type="number" name="in_le" min="0" value="0" class="form-control form-control-sm text-center">
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-semibold small mb-1">In PAG</label>
                            <input type="number" name="in_pag" min="0" value="0" class="form-control form-control-sm text-center">
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-semibold small mb-1">In AP</label>
                            <input type="number" name="in_ap" min="0" value="0" class="form-control form-control-sm text-center">
                        </div>
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-save me-1"></i> Save Entry</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Entry Modal -->
<div class="modal fade" id="editClientEntryModal" tabindex="-1" aria-labelledby="editClientEntryModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white py-2">
                <h6 class="modal-title mb-0" id="editClientEntryModalLabel"><i class="fas fa-edit me-1"></i> Edit Client Status Counts</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="post">
                <input type="hidden" name="action" value="edit_client_counts">
                <input type="hidden" name="client_id" id="edit_client_id" value="0">
                <input type="hidden" name="client_name" id="edit_client_name_hidden" value="">
                <input type="hidden" name="range_start" value="<?= h($range_start) ?>">
                <input type="hidden" name="range_end" value="<?= h($range_end) ?>">
                <input type="hidden" name="base_completed" id="edit_base_completed" value="0">
                <input type="hidden" name="base_in_ce" id="edit_base_in_ce" value="0">
                <input type="hidden" name="base_in_le" id="edit_base_in_le" value="0">
                <input type="hidden" name="base_in_pag" id="edit_base_in_pag" value="0">
                <input type="hidden" name="base_in_ap" id="edit_base_in_ap" value="0">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold small mb-1">Client</label>
                        <input type="text" id="edit_client_name_display" class="form-control form-control-sm fw-bold text-primary" readonly>
                    </div>
                    <div class="row g-2">
                        <div class="col-4">
                            <label class="form-label fw-semibold small mb-1">Completed</label>
                            <input type="number" name="completed" id="edit_completed" min="0" value="0" class="form-control form-control-sm text-center">
                        </div>
                        <div class="col-4">
                            <label class="form-label fw-semibold small mb-1">In CE</label>
                            <input type="number" name="in_ce" id="edit_in_ce" min="0" value="0" class="form-control form-control-sm text-center">
                        </div>
                        <div class="col-4">
                            <label class="form-label fw-semibold small mb-1">In LE</label>
                            <input type="number" name="in_le" id="edit_in_le" min="0" value="0" class="form-control form-control-sm text-center">
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-semibold small mb-1">In PAG</label>
                            <input type="number" name="in_pag" id="edit_in_pag" min="0" value="0" class="form-control form-control-sm text-center">
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-semibold small mb-1">In AP</label>
                            <input type="number" name="in_ap" id="edit_in_ap" min="0" value="0" class="form-control form-control-sm text-center">
                        </div>
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-save me-1"></i> Update</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function openEditClientModal(btn) {
    document.getElementById('edit_client_id').value = btn.getAttribute('data-client-id') || '0';
    const cname = btn.getAttribute('data-client-name') || '';
    document.getElementById('edit_client_name_hidden').value = cname;
    document.getElementById('edit_client_name_display').value = cname;

    document.getElementById('edit_completed').value = btn.getAttribute('data-completed') || '0';
    document.getElementById('edit_in_ce').value = btn.getAttribute('data-in-ce') || '0';
    document.getElementById('edit_in_le').value = btn.getAttribute('data-in-le') || '0';
    document.getElementById('edit_in_pag').value = btn.getAttribute('data-in-pag') || '0';
    document.getElementById('edit_in_ap').value = btn.getAttribute('data-in-ap') || '0';

    document.getElementById('edit_base_completed').value = btn.getAttribute('data-base-completed') || '0';
    document.getElementById('edit_base_in_ce').value = btn.getAttribute('data-base-in-ce') || '0';
    document.getElementById('edit_base_in_le').value = btn.getAttribute('data-base-in-le') || '0';
    document.getElementById('edit_base_in_pag').value = btn.getAttribute('data-base-in-pag') || '0';
    document.getElementById('edit_base_in_ap').value = btn.getAttribute('data-base-in-ap') || '0';

    const modalEl = document.getElementById('editClientEntryModal');
    if (modalEl && typeof bootstrap !== 'undefined') {
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }
}
function toggleCustomClientInput(val) {
    const wrap = document.getElementById('customClientWrap');
    const inp = document.getElementById('customClientInput');
    if (val === '__new__') {
        wrap.classList.remove('d-none');
        inp.setAttribute('required', 'required');
    } else {
        wrap.classList.add('d-none');
        inp.removeAttribute('required');
        inp.value = '';
    }
}
document.addEventListener('DOMContentLoaded', function() {
    const tabBtns = document.querySelectorAll('#prodTabs [data-tab-target]');
    tabBtns.forEach(btn => {
        btn.addEventListener('click', function() {
            const targetSel = this.getAttribute('data-tab-target');
            tabBtns.forEach(b => b.classList.remove('active'));
            this.classList.add('active');
            document.querySelectorAll('.tab-content > .tab-pane').forEach(p => {
                p.classList.remove('show', 'active');
            });
            const targetPane = document.querySelector(targetSel);
            if (targetPane) {
                targetPane.classList.add('show', 'active');
            }
            const activeTabInput = document.getElementById('filterActiveTab');
            if (activeTabInput && targetSel) {
                activeTabInput.value = targetSel.replace(/^#/, '');
            }
        });
    });
});

function onUqCdClientChange(sel) {
    const opt = sel.options[sel.selectedIndex];
    const companyBox = document.getElementById('uq_cd_company_display');
    const emailInput = document.getElementById('uq_cd_production_email');
    if (opt && opt.value) {
        const comp = opt.getAttribute('data-company') || '';
        const email = opt.getAttribute('data-email') || '';
        if (companyBox) {
            companyBox.textContent = comp || 'No Company Name listed';
            companyBox.classList.remove('text-muted');
            companyBox.classList.add('text-dark', 'fw-bold');
        }
        if (emailInput) {
            emailInput.value = email;
        }
    } else {
        if (companyBox) {
            companyBox.textContent = 'Select a client first...';
            companyBox.classList.add('text-muted');
            companyBox.classList.remove('text-dark', 'fw-bold');
        }
        if (emailInput) {
            emailInput.value = '';
        }
    }
}

function filterUqClientDetails() {
    const q = (document.getElementById('uqDetailSearch')?.value || '').toLowerCase().trim();
    const st = (document.getElementById('uqDetailStatusFilter')?.value || '').trim();
    const rows = document.querySelectorAll('#uqClientDetailsTable tbody tr[data-status]');
    rows.forEach(row => {
        const text = row.textContent.toLowerCase();
        const rStatus = row.getAttribute('data-status') || '';
        const matchQ = !q || text.includes(q);
        const matchSt = !st || rStatus === st;
        row.style.display = (matchQ && matchSt) ? '' : 'none';
    });
}

function exportClientDataExcel() {
    const t1 = document.getElementById('clientStatusTable');
    const t2 = document.getElementById('clientPagTable');
    const tdStyle = 'border:1px solid #94a3b8;padding:4px 8px;font-family:Calibri,Arial,sans-serif;font-size:11pt;';
    const renderRow = (row, colCount) => {
        if (!row) return `<td colspan="${colCount}"></td>`;
        const isHdr = row.parentElement.tagName === 'THEAD' && row.rowIndex === 0;
        const isTot = row.classList.contains('row-total');
        return Array.from(row.cells).slice(0, colCount).map((c, idx) => {
            const bg = isHdr ? 'background:#475569;color:#fff;font-weight:bold;' : (isTot ? 'background:#eef2ff;color:#0f172a;font-weight:bold;' : '');
            const align = idx === 0 ? 'text-align:left;' : 'text-align:center;';
            return `<td style="${tdStyle}${bg}${align}">${c.textContent.trim()}</td>`;
        }).join('');
    };

    let html = '<html xmlns:x="urn:schemas-microsoft-com:office:excel"><head><meta charset="UTF-8"></head><body><table>';
    if (t1 && t2) {
        const maxRows = Math.max(t1.rows.length, t2.rows.length);
        html += `<tr><td colspan="6" style="${tdStyle}background:#334155;color:#fff;font-weight:bold;text-align:center;">Client Status Summary (${<?= json_encode(date('d-M-Y')) ?>})</td><td></td><td colspan="3" style="${tdStyle}background:#334155;color:#fff;font-weight:bold;text-align:center;">UQ Client Summary (<?= $cur_year ?>)</td></tr>`;
        for (let i = 0; i < maxRows; i++) {
            html += `<tr>${renderRow(t1.rows[i], 6)}<td></td>${renderRow(t2.rows[i], 3)}</tr>`;
        }
    } else if (t1) {
        html += `<tr><td colspan="6" style="${tdStyle}background:#334155;color:#fff;font-weight:bold;text-align:center;">Client Status Summary (${<?= json_encode(date('d-M-Y')) ?>})</td></tr>`;
        for (let i = 0; i < t1.rows.length; i++) {
            html += `<tr>${renderRow(t1.rows[i], 6)}</tr>`;
        }
    } else if (t2) {
        html += `<tr><td colspan="3" style="${tdStyle}background:#334155;color:#fff;font-weight:bold;text-align:center;">UQ Client Pages (<?= $cur_year ?>)</td></tr>`;
        for (let i = 0; i < t2.rows.length; i++) {
            html += `<tr>${renderRow(t2.rows[i], 3)}</tr>`;
        }
    }
    html += '</table></body></html>';

    const blob = new Blob([html], { type: 'application/vnd.ms-excel' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = 'Client_Data_<?= $cur_year ?>.xls';
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
}
</script>
<?php require 'footer.php'; ?>
