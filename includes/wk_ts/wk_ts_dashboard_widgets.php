<?php
/**
 * Shared WK-TS Dashboard Widget Helpers (Journals/Jobs KPI Cards + Job In-Progress Distribution)
 * Reused across Team_Lead/dashboard_tl.php, SubTL/dashboard_exec.php, and Executive/dashboard_exec.php
 */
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
    function tapasi_render_wk_ts_distribution_table()
    {
        $rows = ['Word', 'Image', 'Tables', 'Pagination', 'QC'];
        ?>
        <div class="table-responsive flex-grow-1 d-flex">
            <table class="table table-hover table-bordered align-middle mb-0 text-center w-100" style="height: 100%;">
                <thead class="table-light">
                    <tr>
                        <th class="text-start">Process</th>
                        <th>In-Progress</th>
                        <th>Completed</th>
                        <th>Pending</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $proc): ?>
                    <tr>
                        <td class="text-start fw-semibold"><?= htmlspecialchars($proc, ENT_QUOTES, 'UTF-8') ?></td>
                        <td>0</td>
                        <td>0</td>
                        <td>0</td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
    }
}
