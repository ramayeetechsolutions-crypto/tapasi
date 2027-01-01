<?php
/**
 * Shared WK-TS Dashboard Metric Computation & Widgets
 * Computes live stats from pubcode + wk_ts_jobs for Dashboard, Team_Lead/dashboard_tl, SubTL/dashboard_exec, Executive/dashboard_exec
 */
if (!function_exists('tapasi_fetch_wk_ts_dashboard_metrics')) {
    function tapasi_fetch_wk_ts_dashboard_metrics($mysqli): array {
        $metrics = [
            'total_journals'   => 0,
            'active_journals'  => 0,
            'passive_journals' => 0,
            'inactive_journals'=> 0,
            'total_jobs'       => 0,
            'need_to_assign'   => 0,
            'in_progress'      => 0,
            'completed'        => 0,
            'nta_pct'          => 0,
            'ip_pct'           => 0,
            'comp_pct'         => 0,
            'today_input'      => 0,
            'today_output'     => 0,
            'today_in_progress'=> 0,
            'stages' => [
                'Word'       => ['ip' => 0, 'comp' => 0, 'pend' => 0],
                'Image'      => ['ip' => 0, 'comp' => 0, 'pend' => 0],
                'Tables'     => ['ip' => 0, 'comp' => 0, 'pend' => 0],
                'Pagination' => ['ip' => 0, 'comp' => 0, 'pend' => 0],
                'QC'         => ['ip' => 0, 'comp' => 0, 'pend' => 0],
            ],
        ];
        if (!$mysqli || !($mysqli instanceof mysqli)) {
            return $metrics;
        }

        // Journals from pubcode master
        $jr = @$mysqli->query("SELECT status, COUNT(*) AS cnt FROM pubcode GROUP BY status");
        if ($jr) {
            while ($jrow = $jr->fetch_assoc()) {
                $st = strtolower(trim((string)($jrow['status'] ?? '')));
                $cnt = (int)$jrow['cnt'];
                $metrics['total_journals'] += $cnt;
                if ($st === 'active') $metrics['active_journals'] += $cnt;
                elseif ($st === 'passive') $metrics['passive_journals'] += $cnt;
                elseif ($st === 'inactive') $metrics['inactive_journals'] += $cnt;
            }
        }

        $chkTbl = @$mysqli->query("SHOW TABLES LIKE 'wk_ts_jobs'");
        if (!$chkTbl || $chkTbl->num_rows === 0) {
            return $metrics;
        }

        $today = date('Y-m-d');
        $stageMap = [
            'Word'       => 'word_process',
            'Image'      => 'images_process',
            'Tables'     => 'table_process',
            'Pagination' => 'paginator',
            'QC'         => 'qc',
        ];

        $res = @$mysqli->query("SELECT id, rec_date, uploaded_dt, stage_status, stage_data, is_query, is_uploaded FROM `wk_ts_jobs`");
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                $metrics['total_jobs']++;
                $sd = !empty($r['stage_data']) ? json_decode($r['stage_data'], true) : [];
                if (!is_array($sd)) $sd = [];

                $isUploaded = !empty($r['is_uploaded']);
                $hasIp = false;
                $hasAssigned = false;

                foreach ($stageMap as $label => $key) {
                    $st = trim((string)($sd[$key]['status'] ?? 'Need to Assign'));
                    $hasUser = !empty($sd[$key]['user']);
                    if ($isUploaded || $st === 'Completed') {
                        $metrics['stages'][$label]['comp']++;
                    } elseif ($st === 'In Progress' || $st === 'In Process') {
                        $metrics['stages'][$label]['ip']++;
                        $hasIp = true;
                    } else {
                        $metrics['stages'][$label]['pend']++;
                        if ($hasUser) $hasAssigned = true;
                    }
                }

                if ($isUploaded) {
                    $metrics['completed']++;
                } elseif ($hasIp || $r['stage_status'] === 'In Progress' || $r['stage_status'] === 'In Process') {
                    $metrics['in_progress']++;
                    $metrics['today_in_progress']++;
                } elseif ($hasAssigned) {
                    $metrics['in_progress']++;
                } else {
                    $metrics['need_to_assign']++;
                }

                if (trim((string)$r['rec_date']) === $today) {
                    $metrics['today_input']++;
                }
                if ($isUploaded && trim((string)$r['uploaded_dt']) === $today) {
                    $metrics['today_output']++;
                }
            }
        }

        $tot = $metrics['total_jobs'];
        if ($tot > 0) {
            $metrics['nta_pct']  = (int)round(($metrics['need_to_assign'] / $tot) * 100);
            $metrics['ip_pct']   = (int)round(($metrics['in_progress'] / $tot) * 100);
            $metrics['comp_pct'] = (int)round(($metrics['completed'] / $tot) * 100);
        }
        return $metrics;
    }
}

if (!function_exists('tapasi_render_wk_ts_kpi_cards')) {
    function tapasi_render_wk_ts_kpi_cards($total_client_count, $active_client_count, $passive_client_count, $inactive_client_count, $total_jobs_count, $need_to_assign_count, $in_progress_count, $completed_count, $nta_per, $ip_per, $c_per)
    {
        ?>
        <!-- WK-TS ROW 1: JOURNALS -->
        <div class="row mb-3 g-3">
            <div class="col-md-3 col-sm-6">
                <div class="sys-kpi-card kpi-blue h-100">
                    <div class="sys-kpi-icon"><i class="fas fa-book"></i></div>
                    <div class="sys-kpi-body">
                        <div class="sys-kpi-label">Total Journals</div>
                        <div class="sys-kpi-value"><?= (int)$total_client_count ?></div>
                    </div>
                </div>
            </div>
            <div class="col-md-3 col-sm-6">
                <div class="sys-kpi-card kpi-cyan h-100">
                    <div class="sys-kpi-icon"><i class="fas fa-check-circle"></i></div>
                    <div class="sys-kpi-body">
                        <div class="sys-kpi-label">Active Journals</div>
                        <div class="sys-kpi-value"><?= number_format((int)$active_client_count) ?></div>
                    </div>
                </div>
            </div>
            <div class="col-md-3 col-sm-6">
                <div class="sys-kpi-card kpi-amber h-100">
                    <div class="sys-kpi-icon"><i class="fas fa-pause-circle"></i></div>
                    <div class="sys-kpi-body">
                        <div class="sys-kpi-label">Passive Journals</div>
                        <div class="sys-kpi-value"><?= number_format((int)$passive_client_count) ?></div>
                    </div>
                </div>
            </div>
            <div class="col-md-3 col-sm-6">
                <div class="sys-kpi-card kpi-rose h-100">
                    <div class="sys-kpi-icon"><i class="fas fa-ban"></i></div>
                    <div class="sys-kpi-body">
                        <div class="sys-kpi-label">Inactive Journals</div>
                        <div class="sys-kpi-value"><?= number_format((int)$inactive_client_count) ?></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- WK-TS ROW 2: JOBS -->
        <div class="row mb-4 g-3">
            <div class="col-md-3 col-sm-6">
                <div class="sys-kpi-card kpi-cyan h-100">
                    <div class="sys-kpi-icon"><i class="fas fa-tasks"></i></div>
                    <div class="sys-kpi-body">
                        <div class="sys-kpi-label">Total Jobs</div>
                        <div class="sys-kpi-value d-flex align-items-center gap-2"><?= (int)$total_jobs_count ?> <span style="font-size: 0.72rem; font-weight: 700; padding: 2px 8px; border-radius: 999px; background: #ccfbf1; color: #0f766e;">100%</span></div>
                    </div>
                </div>
            </div>
            <div class="col-md-3 col-sm-6">
                <div class="sys-kpi-card kpi-amber h-100">
                    <div class="sys-kpi-icon"><i class="fas fa-clock"></i></div>
                    <div class="sys-kpi-body">
                        <div class="sys-kpi-label">Need to Assign</div>
                        <div class="sys-kpi-value d-flex align-items-center gap-2"><?= (int)$need_to_assign_count ?> <span style="font-size: 0.72rem; font-weight: 700; padding: 2px 8px; border-radius: 999px; background: #fef3c7; color: #b45309;"><?= (int)$nta_per ?>%</span></div>
                    </div>
                </div>
            </div>
            <div class="col-md-3 col-sm-6">
                <div class="sys-kpi-card kpi-indigo h-100">
                    <div class="sys-kpi-icon"><i class="fas fa-spinner"></i></div>
                    <div class="sys-kpi-body">
                        <div class="sys-kpi-label">In Progress</div>
                        <div class="sys-kpi-value d-flex align-items-center gap-2"><?= (int)$in_progress_count ?> <span style="font-size: 0.72rem; font-weight: 700; padding: 2px 8px; border-radius: 999px; background: #dbeafe; color: #1d4ed8;"><?= (int)$ip_per ?>%</span></div>
                    </div>
                </div>
            </div>
            <div class="col-md-3 col-sm-6">
                <div class="sys-kpi-card kpi-emerald h-100">
                    <div class="sys-kpi-icon"><i class="fas fa-check-circle"></i></div>
                    <div class="sys-kpi-body">
                        <div class="sys-kpi-label">Completed</div>
                        <div class="sys-kpi-value d-flex align-items-center gap-2"><?= (int)$completed_count ?> <span style="font-size: 0.72rem; font-weight: 700; padding: 2px 8px; border-radius: 999px; background: #d1fae5; color: #047857;"><?= (int)$c_per ?>%</span></div>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }
}

if (!function_exists('tapasi_render_wk_ts_distribution_table')) {
    function tapasi_render_wk_ts_distribution_table(?array $stageMetrics = null)
    {
        $rows = $stageMetrics ?? [
            'Word'       => ['ip' => 0, 'comp' => 0, 'pend' => 0],
            'Image'      => ['ip' => 0, 'comp' => 0, 'pend' => 0],
            'Tables'     => ['ip' => 0, 'comp' => 0, 'pend' => 0],
            'Pagination' => ['ip' => 0, 'comp' => 0, 'pend' => 0],
            'QC'         => ['ip' => 0, 'comp' => 0, 'pend' => 0],
        ];
        ?>
        <div class="table-responsive flex-grow-1 d-flex">
            <table class="table table-hover table-bordered align-middle mb-0 text-center w-100" style="height: 100%;">
                <thead class="table-light">
                    <tr>
                        <th class="text-center" style="text-align: center !important;">Process</th>
                        <th class="text-center" style="text-align: center !important;">In-Progress</th>
                        <th class="text-center" style="text-align: center !important;">Completed</th>
                        <th class="text-center" style="text-align: center !important;">Pending</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $proc => $vals): ?>
                    <tr>
                        <td class="text-start fw-semibold"><?= htmlspecialchars((string)$proc, ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= (int)($vals['ip'] ?? 0) ?></td>
                        <td><?= (int)($vals['comp'] ?? 0) ?></td>
                        <td><?= (int)($vals['pend'] ?? 0) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
    }
}
