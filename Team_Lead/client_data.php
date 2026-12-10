<?php
require 'db.php';
session_start();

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
$start_date   = trim($_GET['start_date'] ?? '');
$end_date     = trim($_GET['end_date'] ?? '');
$filter_week  = trim($_GET['week'] ?? '');
$filter_month = trim($_GET['month'] ?? '');
$filter_year  = trim($_GET['year'] ?? '');

if ($start_date !== '' && $end_date !== '') {
    $range_start = $start_date;
    $range_end   = $end_date;
} elseif ($filter_week !== '' && preg_match('/^(\d{4})-W(\d{2})$/', $filter_week, $m)) {
    $dto = new DateTime();
    $dto->setISODate((int)$m[1], (int)$m[2]);
    $range_start = $dto->format('Y-m-d');
    $dto->modify('+6 days');
    $range_end   = $dto->format('Y-m-d');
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
$week_options = [];
for ($w = 1; $w <= 53; $w++) {
    $val = sprintf('%04d-W%02d', $cur_yr, $w);
    $dto = new DateTime();
    $dto->setISODate($cur_yr, $w);
    $week_options[$val] = "Week $w (" . $dto->format('d-m-Y') . ")";
}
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
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Client Data</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background-color: #f8fafc; font-size: 13px; }
        .page-title-container {
            background-color: #6c757d; color: #fff; padding: 12px 20px; border-radius: 10px;
            margin-bottom: 16px; display: flex; align-items: center; justify-content: space-between;
        }
        .client-table th, .client-table td { font-size: 12px; padding: 6px 10px; vertical-align: middle; }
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
</head>
<body>
<div class="container-fluid px-3 py-3">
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
                <div class="col-md-2">
                    <label class="form-label small mb-1 fw-semibold">Start Date</label>
                    <input type="date" name="start_date" value="<?= h($start_date) ?>" class="form-control form-control-sm">
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1 fw-semibold">End Date</label>
                    <input type="date" name="end_date" value="<?= h($end_date) ?>" class="form-control form-control-sm">
                </div>
                <div class="col-md-3">
                    <label class="form-label small mb-1 fw-semibold">Select Week</label>
                    <select name="week" class="form-select form-select-sm">
                        <option value="">Select Week</option>
                        <?php foreach ($week_options as $wk_val => $wk_lbl): ?>
                            <option value="<?= h($wk_val) ?>" <?= $filter_week === $wk_val ? 'selected' : '' ?>><?= h($wk_lbl) ?></option>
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
                    <a href="client_data.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-undo me-1"></i> Reset</a>
                </div>
            </form>
        </div>
    </div>

    <div class="mb-3">
        <ul class="nav nav-pills nav-pills-sm" id="prodTabs" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link active py-1 px-3" type="button" data-tab-target="#clientStatusPane">
                    Client Status Summary (<?= date('d-M-Y') ?>)
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link py-1 px-3" type="button" data-tab-target="#tsPagSummaryPane">
                    TS / Pagination Client Summary
                </button>
            </li>
        </ul>
    </div>

    <div class="tab-content">
        <!-- Tab 1: Client Status Summary (Main Page) -->
        <div class="tab-pane fade show active" id="clientStatusPane" role="tabpanel">
            <?php if (!empty($_GET['msg'])): ?>
                <div class="alert alert-success alert-dismissible fade show py-2 mb-2" role="alert">
                    <i class="fas fa-check-circle me-1"></i> <?= h($_GET['msg']) ?>
                    <button type="button" class="btn-close py-2" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            <div class="card shadow-sm">
                <div class="card-header bg-white fw-bold py-2 d-flex justify-content-between align-items-center">
                    <span><i class="fas fa-building me-1 text-primary"></i> Client Status Summary (<?= date('d-M-Y') ?>)</span>
                    <div class="d-flex align-items-center gap-2">
                        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addClientEntryModal">
                            <i class="fas fa-plus-circle me-1"></i> Add Entry
                        </button>
                        <span class="badge bg-secondary">Clients: <?= count($clients) ?></span>
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive" style="max-height: 650px;">
                        <table id="clientStatusTable" class="table table-bordered table-hover client-table mb-0">
                            <thead class="table-dark sticky-top">
                                <tr>
                                    <th>Clients</th>
                                    <th class="text-center">Completed</th>
                                    <th class="text-center">In CE</th>
                                    <th class="text-center">In LE</th>
                                    <th class="text-center">In PAG</th>
                                    <th class="text-center">In AP</th>
                                    <th class="text-center" style="width: 100px;">Actions</th>
                                </tr>
                                <tr class="row-total text-dark">
                                    <td>Total</td>
                                    <td class="text-center"><?= number_format($totals['completed']) ?></td>
                                    <td class="text-center"><?= number_format($totals['in_ce']) ?></td>
                                    <td class="text-center"><?= number_format($totals['in_le']) ?></td>
                                    <td class="text-center"><?= number_format($totals['in_pag']) ?></td>
                                    <td class="text-center"><?= number_format($totals['in_ap']) ?></td>
                                    <td></td>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($clients as $c): ?>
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
                                            <input type="hidden" name="range_start" value="<?= h($range_start) ?>">
                                            <input type="hidden" name="range_end" value="<?= h($range_end) ?>">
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
        </div>

        <!-- Tab 2: TS / Pagination Client Summary -->
        <div class="tab-pane fade" id="tsPagSummaryPane" role="tabpanel">
            <div class="card shadow-sm">
                <div class="card-header bg-white fw-bold py-2">
                    <i class="fas fa-file-alt me-1 text-success"></i> TS / Pagination Client Summary
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive" style="max-height: 650px;">
                        <table id="clientPagTable" class="table table-bordered table-hover client-table mb-0">
                            <thead class="table-dark sticky-top">
                                <tr>
                                    <th>Client</th>
                                    <th class="text-center">Articles</th>
                                    <th class="text-center">Pages</th>
                                </tr>
                                <tr class="row-total text-dark">
                                    <td>Total</td>
                                    <td class="text-center"><?= number_format($totals['ts_articles']) ?></td>
                                    <td class="text-center"><?= number_format($totals['ts_pages']) ?></td>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($clients as $c): ?>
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
        </div>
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

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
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
        });
    });
});

function exportClientDataExcel() {
    const t1 = document.getElementById('clientStatusTable');
    const t2 = document.getElementById('clientPagTable');
    const tdStyle = 'border:1px solid #94a3b8;padding:4px 8px;font-family:Calibri,Arial,sans-serif;font-size:11pt;';
    const maxRows = Math.max(t1.rows.length, t2.rows.length);

    let html = '<html xmlns:x="urn:schemas-microsoft-com:office:excel"><head><meta charset="UTF-8"></head><body><table>';
    html += `<tr><td colspan="6" style="${tdStyle}background:#334155;color:#fff;font-weight:bold;text-align:center;">Client Status Summary (${<?= json_encode(date('d-M-Y')) ?>})</td><td></td><td colspan="3" style="${tdStyle}background:#334155;color:#fff;font-weight:bold;text-align:center;">TS / Pagination Client Summary (<?= $cur_year ?>)</td></tr>`;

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

    for (let i = 0; i < maxRows; i++) {
        html += `<tr>${renderRow(t1.rows[i], 6)}<td></td>${renderRow(t2.rows[i], 3)}</tr>`;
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
</body>
</html>
