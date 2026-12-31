<?php
require __DIR__ . '/wk_ts_layout.php';
?>
    <div class="wk-ts-header-bar">
        <div class="d-flex align-items-center gap-2">
            <h4><i class="fas fa-tachometer-alt me-2"></i>WK-TS Dashboard</h4>
            <span class="badge <?= $wk_ts_role_badge_cls ?>"><?= wk_ts_h($wk_ts_role_badge) ?> View</span>
        </div>
        <div class="d-flex gap-2">
            <a href="wk_ts_summary.php" class="btn btn-light btn-sm fw-semibold"><i class="fas fa-chart-bar me-1"></i> TS Summary</a>
            <a href="wk_ts_process.php" class="btn btn-primary btn-sm fw-semibold">
                <i class="fas <?= $wk_ts_is_lead ? 'fa-plus' : 'fa-tasks' ?> me-1"></i>
                <?= $wk_ts_is_lead ? 'TS Process (Entry & Assign)' : 'My TS Jobs' ?>
            </a>
        </div>
    </div>

    <!-- Row 1: Journals Overview -->
    <div class="row g-3 mb-3">
        <div class="col-md-3 col-sm-6">
            <div class="wk-kpi-card">
                <div class="wk-kpi-icon bg-primary bg-opacity-10 text-primary"><i class="fas fa-book"></i></div>
                <div>
                    <div class="wk-kpi-label">Total Journals</div>
                    <div class="wk-kpi-val">0</div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="wk-kpi-card">
                <div class="wk-kpi-icon bg-success bg-opacity-10 text-success"><i class="fas fa-check-circle"></i></div>
                <div>
                    <div class="wk-kpi-label">Active Journals</div>
                    <div class="wk-kpi-val">0</div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="wk-kpi-card">
                <div class="wk-kpi-icon bg-warning bg-opacity-10 text-warning"><i class="fas fa-pause-circle"></i></div>
                <div>
                    <div class="wk-kpi-label">Passive Journals</div>
                    <div class="wk-kpi-val">0</div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="wk-kpi-card">
                <div class="wk-kpi-icon bg-danger bg-opacity-10 text-danger"><i class="fas fa-times-circle"></i></div>
                <div>
                    <div class="wk-kpi-label">Inactive Journals</div>
                    <div class="wk-kpi-val">0</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Row 2: Jobs Overview -->
    <div class="row g-3 mb-4">
        <div class="col-md-3 col-sm-6">
            <div class="wk-kpi-card">
                <div class="wk-kpi-icon bg-info bg-opacity-10 text-info"><i class="fas fa-layer-group"></i></div>
                <div>
                    <div class="wk-kpi-label">Total Jobs</div>
                    <div class="wk-kpi-val">0</div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="wk-kpi-card">
                <div class="wk-kpi-icon bg-warning bg-opacity-10 text-warning"><i class="fas fa-hourglass-half"></i></div>
                <div>
                    <div class="wk-kpi-label">Need to Assign</div>
                    <div class="wk-kpi-val">0</div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="wk-kpi-card">
                <div class="wk-kpi-icon bg-primary bg-opacity-10 text-primary"><i class="fas fa-spinner"></i></div>
                <div>
                    <div class="wk-kpi-label">In Progress</div>
                    <div class="wk-kpi-val">0</div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="wk-kpi-card">
                <div class="wk-kpi-icon bg-success bg-opacity-10 text-success"><i class="fas fa-check-double"></i></div>
                <div>
                    <div class="wk-kpi-label">Completed</div>
                    <div class="wk-kpi-val">0</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Row 3: Today's Overview & Job In-Progress Distribution (TS Stages) -->
    <div class="row g-3">
        <div class="col-md-5">
            <div class="wk-table-card h-100">
                <div class="p-3 border-bottom bg-light fw-bold text-dark">
                    <i class="fas fa-calendar-day me-2 text-primary"></i>Today's Overview
                </div>
                <div class="table-responsive">
                    <table class="table table-bordered align-middle mb-0 wk-table">
                        <thead>
                            <tr>
                                <th class="text-start ps-3">Metric</th>
                                <th>Articles</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr><td class="text-start ps-3 fw-semibold">Input Articles</td><td><span class="badge bg-primary">0</span></td></tr>
                            <tr><td class="text-start ps-3 fw-semibold">Output Articles</td><td><span class="badge bg-success">0</span></td></tr>
                            <tr><td class="text-start ps-3 fw-semibold">In Progress Articles</td><td><span class="badge bg-warning text-dark">0</span></td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-md-7">
            <div class="wk-table-card h-100">
                <div class="p-3 border-bottom bg-light fw-bold text-dark">
                    <i class="fas fa-chart-pie me-2 text-success"></i>Job In-Progress Distribution
                </div>
                <div class="table-responsive">
                    <table class="table table-bordered align-middle mb-0 wk-table">
                        <thead>
                            <tr>
                                <th class="text-start ps-3">Process</th>
                                <th>In-Progress</th>
                                <th>Completed</th>
                                <th>Pending</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr><td class="text-start ps-3 fw-semibold">Word</td><td>0</td><td>0</td><td>0</td></tr>
                            <tr><td class="text-start ps-3 fw-semibold">Image</td><td>0</td><td>0</td><td>0</td></tr>
                            <tr><td class="text-start ps-3 fw-semibold">Tables</td><td>0</td><td>0</td><td>0</td></tr>
                            <tr><td class="text-start ps-3 fw-semibold">Pagination</td><td>0</td><td>0</td><td>0</td></tr>
                            <tr><td class="text-start ps-3 fw-semibold">QC</td><td>0</td><td>0</td><td>0</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
