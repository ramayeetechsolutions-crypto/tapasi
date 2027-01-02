<?php
/**
 * Shared compact right-aligned summary table for TS and QC assign pages.
 * Shows each TS/QC department member's full name, today's completed articles count, and today's completed pages count.
 * Expects $mysqli and $uq_daily_mode ('ts', 'qc', or 'qc_crx').
 */
$uq_is_ajax = isset($_GET['uq_daily_ajax']) && $_GET['uq_daily_ajax'] === '1';
if ($uq_is_ajax) {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    date_default_timezone_set('Asia/Kolkata');
    require_once __DIR__ . '/db.php';
    $req_mode = $_GET['mode'] ?? 'ts';
    $uq_daily_mode = in_array($req_mode, ['ts', 'qc', 'qc_crx'], true) ? $req_mode : 'ts';
}

$uq_daily_mode = $uq_daily_mode ?? 'ts';
$uq_daily_title = ($uq_daily_mode === 'ts') ? 'TS Files' : 'QC Files';
$uq_target_dept = ($uq_daily_mode === 'ts') ? 'TS' : 'QC';
$uq_login_user = strtoupper(trim((string)($_SESSION['username'] ?? '')));
$uq_count_assigned_today = in_array($uq_login_user, ['TPS032', 'TPS033'], true);
if (!$uq_count_assigned_today) {
    if ($uq_is_ajax) {
        header('Content-Type: application/json');
        echo json_encode(['rows' => []]);
        exit;
    }
    return;
}
$uq_daily_counts = [];
$uq_dept_members = [];

if (isset($mysqli) && $mysqli instanceof mysqli) {
    // Fetch active members belonging to the target department (TS or QC)
    $dept_stmt = $mysqli->prepare("SELECT employee_username, employee_name FROM employee_master WHERE status = 'Active' AND UPPER(TRIM(COALESCE(department, ''))) = ? ORDER BY employee_name ASC");
    if ($dept_stmt) {
        $dept_stmt->bind_param("s", $uq_target_dept);
        $dept_stmt->execute();
        $dept_res = $dept_stmt->get_result();
        while ($dm = $dept_res->fetch_assoc()) {
            $uq_dept_members[] = $dm;
        }
        $dept_stmt->close();
    }

    $getTableCols = function ($tbl) use ($mysqli) {
        $cols = [];
        try {
            $res = $mysqli->query("SHOW COLUMNS FROM `$tbl`");
            if ($res) {
                while ($r = $res->fetch_assoc()) {
                    $cols[] = $r['Field'];
                }
                $res->free();
            }
        } catch (\Throwable $e) {
            // Ignore missing table errors
        }
        return $cols;
    };

    $dq_sql = '';
    if ($uq_daily_mode === 'ts') {
        $avail = $getTableCols('pag');
        $ts_cols = array_values(array_intersect(['assigned_to_pag', 'assigned_to_img', 'assigned_to_template', 'assigned_to_table', 'assigned_to_ts_fqa', 'assigned_to_table_fqa'], $avail));
        $unions = [];
        foreach ($ts_cols as $col) {
            $unions[] = "SELECT p.id, TRIM(p.$col) AS uname, COALESCE(CAST(NULLIF(p.pages, '') AS UNSIGNED), 0) AS page_cnt
                         FROM pag p
                         LEFT JOIN jobs j ON p.job_id = j.job_id
                         WHERE p.$col IS NOT NULL AND TRIM(p.$col) != ''
                           AND DATE(COALESCE(j.job_date, p.date, p.created_at)) = CURDATE()";
        }
        if (!empty($unions)) {
            $dq_sql = "SELECT t.uname, COUNT(*) AS total_articles, COALESCE(SUM(t.page_cnt), 0) AS total_pages
                       FROM (" . implode("\nUNION\n", $unions) . ") t
                       GROUP BY t.uname";
        }
    } elseif ($uq_daily_mode === 'qc_crx') {
        $avail = $getTableCols('qc_crx');
        $qc_crx_cols = array_values(array_intersect(['assigned_to_qc', 'pag_crx_assigned_to'], $avail));
        $unions = [];
        foreach ($qc_crx_cols as $col) {
            $unions[] = "SELECT q.id, TRIM(q.$col) AS uname, COALESCE(CAST(NULLIF(COALESCE(NULLIF(pag.pages, ''), '0'), '') AS UNSIGNED), 0) AS page_cnt
                         FROM qc_crx q
                         LEFT JOIN jobs j ON q.job_id = j.job_id
                         LEFT JOIN pag ON q.job_id = pag.job_id
                         WHERE q.$col IS NOT NULL AND TRIM(q.$col) != ''
                           AND DATE(COALESCE(j.job_date, q.date, q.created_at)) = CURDATE()";
        }
        if (!empty($unions)) {
            $dq_sql = "SELECT t.uname, COUNT(*) AS total_articles, COALESCE(SUM(t.page_cnt), 0) AS total_pages
                       FROM (" . implode("\nUNION\n", $unions) . ") t
                       GROUP BY t.uname";
        }
    } else {
        $avail = $getTableCols('qc');
        $qc_cols = array_values(array_intersect(['assigned_to_qc', 'assigned_to_qc_fqa', 'pag_crx_assigned_to'], $avail));
        $unions = [];
        foreach ($qc_cols as $col) {
            $unions[] = "SELECT q.id, TRIM(q.$col) AS uname, COALESCE(CAST(NULLIF(COALESCE(NULLIF(pag.pages, ''), q.pages), '') AS UNSIGNED), 0) AS page_cnt
                         FROM qc q
                         LEFT JOIN jobs j ON q.job_id = j.job_id
                         LEFT JOIN pag ON q.job_id = pag.job_id
                         WHERE q.$col IS NOT NULL AND TRIM(q.$col) != ''
                           AND DATE(COALESCE(j.job_date, q.date, q.created_at)) = CURDATE()";
        }
        if (!empty($unions)) {
            $dq_sql = "SELECT t.uname, COUNT(*) AS total_articles, COALESCE(SUM(t.page_cnt), 0) AS total_pages
                       FROM (" . implode("\nUNION\n", $unions) . ") t
                       GROUP BY t.uname";
        }
    }

    $dq_res = false;
    if ($dq_sql !== '') {
        try {
            $dq_res = $mysqli->query($dq_sql);
        } catch (\Throwable $e) {
            $dq_res = false;
        }
    }
    if ($dq_res) {
        while ($dq_r = $dq_res->fetch_assoc()) {
            $un = trim((string)($dq_r['uname'] ?? ''));
            if ($un !== '') {
                $uq_daily_counts[$un] = [
                    'articles' => (int)($dq_r['total_articles'] ?? 0),
                    'pages'    => (int)($dq_r['total_pages'] ?? 0),
                ];
            }
        }
    }
}

$uq_daily_rows = [];
foreach ($uq_dept_members as $tm) {
    $uname = trim((string)($tm['employee_username'] ?? ''));
    $ename = trim((string)($tm['employee_name'] ?? $uname));
    $cnt = $uq_daily_counts[$uname] ?? ['articles' => 0, 'pages' => 0];
    $uq_daily_rows[] = [
        'name'     => $ename,
        'username' => $uname,
        'articles' => $cnt['articles'],
        'pages'    => $cnt['pages'],
    ];
}
usort($uq_daily_rows, function ($a, $b) {
    if ($a['articles'] !== $b['articles']) {
        return $b['articles'] <=> $a['articles'];
    }
    if ($a['pages'] !== $b['pages']) {
        return $b['pages'] <=> $a['pages'];
    }
    return strcmp($a['name'], $b['name']);
});

if ($uq_is_ajax) {
    header('Content-Type: application/json');
    echo json_encode(['rows' => $uq_daily_rows]);
    exit;
}
?>
<?php if (!empty($uq_daily_rows)): ?>
<style>
.uq-daily-summary-wrap {
    height: 100%;
    display: flex;
}
.uq-daily-summary-card {
    background: #ffffff;
    border: 1px solid #d1d5db;
    border-radius: 8px;
    box-shadow: 0 2px 6px rgba(0,0,0,0.06);
    overflow: hidden;
    width: 100%;
    height: 100%;
    display: flex;
    flex-direction: column;
}
.uq-daily-summary-scroll {
    overflow: visible;
    flex: 1 1 auto;
}
.uq-daily-summary-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.68rem;
    line-height: 1.15;
    margin: 0;
}
.uq-daily-summary-table th,
.uq-daily-summary-table td {
    padding: 2px 7px;
    border-bottom: 1px solid #e5e7eb;
    border-right: 1px solid #e5e7eb;
}
.uq-daily-summary-table th:last-child,
.uq-daily-summary-table td:last-child {
    border-right: none;
}
.uq-daily-summary-table tbody tr:nth-child(even) {
    background: #f9fafb;
}
</style>
<div class="uq-daily-summary-wrap">
    <div class="uq-daily-summary-card">
        <div class="uq-daily-summary-scroll">
            <table class="uq-daily-summary-table">
                <thead>
                    <tr>
                        <th colspan="3" style="background: #111827; color: #ffffff; text-align: center; font-weight: 700; border-color: #1f2937; font-size: 0.72rem; padding: 3px 7px;">
                            <?= htmlspecialchars($uq_daily_title) ?> <span style="font-weight: 400; font-size: 0.64rem; opacity: 0.85;">(<?= date('d-m-Y') ?>)</span>
                        </th>
                    </tr>
                    <tr style="background: #f3f4f6; color: #374151;">
                        <th style="font-weight: 600; text-align: left;">Member</th>
                        <th style="font-weight: 600; text-align: right;">Articles</th>
                        <th style="font-weight: 600; text-align: right;">Pages</th>
                    </tr>
                </thead>
                <tbody id="uqDailySummaryBody">
                    <?php foreach ($uq_daily_rows as $dr): ?>
                    <tr>
                        <td style="font-weight: 600; color: #1f2937; white-space: nowrap;" title="<?= htmlspecialchars($dr['username']) ?>">
                            <?= htmlspecialchars($dr['name']) ?>
                        </td>
                        <td style="text-align: right; font-weight: 700; color: #111827;"><?= (int)$dr['articles'] ?></td>
                        <td style="text-align: right; font-weight: 700; color: #111827;"><?= (int)$dr['pages'] ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<script>
(function() {
    var mode = <?= json_encode($uq_daily_mode) ?>;
    var tbody = document.getElementById('uqDailySummaryBody');
    if (!tbody) return;

    function esc(s) {
        return String(s).replace(/[&<>"']/g, function(c) {
            return ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[c];
        });
    }

    var pendingTimer = null;
    function refreshSummary() {
        if (pendingTimer) clearTimeout(pendingTimer);
        pendingTimer = setTimeout(function() {
            fetch('../ts_qc_daily_summary_widget.php?uq_daily_ajax=1&mode=' + encodeURIComponent(mode), { cache: 'no-store' })
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    if (!data || !Array.isArray(data.rows)) return;
                    tbody.innerHTML = data.rows.map(function(dr) {
                        return '<tr>'
                            + '<td style="font-weight: 600; color: #1f2937; white-space: nowrap;" title="' + esc(dr.username) + '">' + esc(dr.name) + '</td>'
                            + '<td style="text-align: right; font-weight: 700; color: #111827;">' + (parseInt(dr.articles, 10) || 0) + '</td>'
                            + '<td style="text-align: right; font-weight: 700; color: #111827;">' + (parseInt(dr.pages, 10) || 0) + '</td>'
                            + '</tr>';
                    }).join('');
                })
                .catch(function() {});
        }, 120);
    }

    if (window.fetch) {
        var origFetch = window.fetch;
        window.fetch = function(input, init) {
            var url = (typeof input === 'string') ? input : (input && input.url ? input.url : '');
            var method = (init && init.method) ? String(init.method).toUpperCase() : 'GET';
            var p = origFetch.apply(this, arguments);
            if (method === 'POST' && url.indexOf('uq_daily_ajax') === -1) {
                p.then(function() { refreshSummary(); }).catch(function() {});
            }
            return p;
        };
    }

    if (window.jQuery) {
        window.jQuery(document).ajaxComplete(function(_e, _xhr, settings) {
            if (settings && settings.type && String(settings.type).toUpperCase() === 'POST'
                && (!settings.url || settings.url.indexOf('uq_daily_ajax') === -1)) {
                refreshSummary();
            }
        });
    }
})();
</script>
<?php endif; ?>
