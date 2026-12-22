<?php
/**
 * Shared compact right-aligned summary table for TS and QC assign pages.
 * Shows each TS/QC department member's full name, today's completed articles count, and today's completed pages count.
 * Expects $mysqli and $uq_daily_mode ('ts', 'qc', or 'qc_crx').
 */
$uq_daily_mode = $uq_daily_mode ?? 'ts';
$uq_daily_title = ($uq_daily_mode === 'ts') ? 'TS Files' : 'QC Files';
$uq_target_dept = ($uq_daily_mode === 'ts') ? 'TS' : 'QC';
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

    if ($uq_daily_mode === 'ts') {
        $dq_sql = "SELECT assigned_to_pag AS uname,
                          COUNT(*) AS total_articles,
                          COALESCE(SUM(CAST(NULLIF(pages, '') AS UNSIGNED)), 0) AS total_pages
                   FROM pag
                   WHERE assigned_to_pag IS NOT NULL AND assigned_to_pag != ''
                     AND (pag_status_col IN ('Completed', 'Done') OR status IN ('Completed', 'Done'))
                     AND (DATE(pag_date) = CURDATE() OR DATE(last_updated) = CURDATE())
                   GROUP BY assigned_to_pag";
    } elseif ($uq_daily_mode === 'qc_crx') {
        $dq_sql = "SELECT q.assigned_to_qc AS uname,
                          COUNT(*) AS total_articles,
                          COALESCE(SUM(CAST(NULLIF(COALESCE(NULLIF(pag.pages, ''), '0'), '') AS UNSIGNED)), 0) AS total_pages
                   FROM qc_crx q
                   LEFT JOIN pag ON q.job_id = pag.job_id
                   WHERE q.assigned_to_qc IS NOT NULL AND q.assigned_to_qc != ''
                     AND q.status IN ('Completed', 'PAG_CRX_Compelete')
                     AND (DATE(q.qc_date) = CURDATE() OR DATE(q.last_updated) = CURDATE())
                   GROUP BY q.assigned_to_qc";
    } else {
        $dq_sql = "SELECT q.assigned_to_qc AS uname,
                          COUNT(*) AS total_articles,
                          COALESCE(SUM(CAST(NULLIF(COALESCE(NULLIF(pag.pages, ''), q.pages), '') AS UNSIGNED)), 0) AS total_pages
                   FROM qc q
                   LEFT JOIN pag ON q.job_id = pag.job_id
                   WHERE q.assigned_to_qc IS NOT NULL AND q.assigned_to_qc != ''
                     AND q.status = 'Completed'
                     AND (DATE(q.qc_date) = CURDATE() OR DATE(q.last_updated) = CURDATE())
                   GROUP BY q.assigned_to_qc";
    }

    $dq_res = @$mysqli->query($dq_sql);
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
                <tbody>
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
<?php endif; ?>
