<?php
$currentPage = 'dashboard_hr.php';
require 'header.php';
require 'db.php';

function fetchCount(mysqli $mysqli, string $sql): int {
    $res = $mysqli->query($sql);
    if (!$res) {
        return 0;
    }
    $row = $res->fetch_row();
    return (int)($row[0] ?? 0);
}

// Live HR & Operations metrics
$totalEmployees   = fetchCount($mysqli, "SELECT COUNT(*) FROM employee_master");
$activeEmployees  = fetchCount($mysqli, "SELECT COUNT(*) FROM employee_master WHERE status = 'Active'");
$inactiveEmployees = max(0, $totalEmployees - $activeEmployees);

$pendingLeaves    = fetchCount($mysqli, "SELECT COUNT(*) FROM leave_applications WHERE status = 'Pending'");
$approvedLeaves   = fetchCount($mysqli, "SELECT COUNT(*) FROM leave_applications WHERE status = 'Approved'");
$rejectedLeaves   = fetchCount($mysqli, "SELECT COUNT(*) FROM leave_applications WHERE status = 'Rejected'");
$totalLeaves      = $pendingLeaves + $approvedLeaves + $rejectedLeaves;

$totalClients     = fetchCount($mysqli, "SELECT COUNT(*) FROM client_master");
$activeClients    = fetchCount($mysqli, "SELECT COUNT(*) FROM client_master WHERE status = 'Active'");

$totalJobs        = fetchCount($mysqli, "SELECT COUNT(*) FROM jobs");
$todayJobs        = fetchCount($mysqli, "SELECT COUNT(*) FROM jobs WHERE job_date = CURDATE()");

$totalComplaints  = fetchCount($mysqli, "SELECT COUNT(*) FROM tbl_complaints");
$openComplaints   = fetchCount($mysqli, "SELECT COUNT(*) FROM tbl_complaints WHERE status = 'Pending'");

// Recent Leave / Permission / OT Requests
$recentRequests = [];
$reqSql = "
    SELECT l.id, l.employee_username, COALESCE(e.employee_name, l.employee_username) AS employee_name,
           l.request_type, l.from_date, l.to_date, l.total_hours, l.status, l.apply_date
    FROM leave_applications l
    LEFT JOIN employee_master e ON e.employee_username = l.employee_username
    ORDER BY l.id DESC
    LIMIT 6
";
if ($reqRes = $mysqli->query($reqSql)) {
    while ($row = $reqRes->fetch_assoc()) {
        $recentRequests[] = $row;
    }
}

// Recent Employees
$recentEmployees = [];
$empSql = "
    SELECT employee_id, employee_name, employee_username, joining_date, status
    FROM employee_master
    ORDER BY employee_id DESC
    LIMIT 5
";
if ($empRes = $mysqli->query($empSql)) {
    while ($row = $empRes->fetch_assoc()) {
        $recentEmployees[] = $row;
    }
}
?>

<style>
:root {
    --primary-color: #4361ee;
    --secondary-color: #3f37c9;
    --success-color: #10b981;
    --warning-color: #f59e0b;
    --danger-color: #ef4444;
    --info-color: #06b6d4;
    --dark-color: #212529;
    --border-radius: 12px;
    --box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
    --box-shadow-hover: 0 8px 30px rgba(0, 0, 0, 0.12);
}

.page-title-container {
    background: var(--ash, #6c757d);
    color: #ffffff;
    padding: 14px 22px;
    border-radius: var(--border-radius);
    margin-bottom: 24px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
    flex-wrap: wrap;
    gap: 15px;
}

.page-title-container h4 {
    margin: 0;
    font-size: 1.3rem;
    font-weight: 600;
    color: #ffffff;
    display: flex;
    align-items: center;
    gap: 10px;
}

.date-badge {
    background: #ffffff;
    color: #212529;
    padding: 7px 15px;
    border-radius: 50px;
    font-weight: 500;
    font-size: 0.875rem;
    box-shadow: 0 2px 6px rgba(0, 0, 0, 0.12);
    display: inline-flex;
    align-items: center;
    gap: 6px;
}

.elevated {
    box-shadow: var(--box-shadow);
    transition: transform 0.25s ease, box-shadow 0.25s ease;
}

.elevated:hover {
    transform: translateY(-4px);
    box-shadow: var(--box-shadow-hover);
}

.stat-card {
    --card-accent: var(--primary-color);
    --card-accent-end: var(--secondary-color);
    background: #ffffff;
    border-radius: var(--border-radius);
    padding: 20px;
    height: 100%;
    border-left: 4px solid var(--card-accent);
}

.stat-card.stat-employees { --card-accent: #4361ee; --card-accent-end: #3f37c9; }
.stat-card.stat-leaves    { --card-accent: #f59e0b; --card-accent-end: #d97706; }
.stat-card.stat-clients   { --card-accent: #10b981; --card-accent-end: #059669; }
.stat-card.stat-jobs      { --card-accent: #06b6d4; --card-accent-end: #0891b2; }
.stat-card.stat-tickets   { --card-accent: #8b5cf6; --card-accent-end: #6d28d9; }

.stat-header {
    display: flex;
    align-items: center;
    margin-bottom: 14px;
}

.stat-icon {
    width: 44px;
    height: 44px;
    border-radius: 10px;
    background: linear-gradient(135deg, var(--card-accent), var(--card-accent-end));
    color: #ffffff;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 18px;
    margin-right: 12px;
    flex-shrink: 0;
}

.stat-header h6 {
    color: #6c757d;
    font-weight: 600;
    margin: 0;
    font-size: 0.78rem;
    text-transform: uppercase;
    letter-spacing: 0.4px;
}

.stat-body h2 {
    font-size: 1.9rem;
    font-weight: 700;
    color: var(--dark-color);
    margin-bottom: 6px;
}

.stat-trend {
    font-size: 0.84rem;
    color: #6c757d;
}

.dashboard-card {
    background: #ffffff;
    border-radius: var(--border-radius);
    border: none;
    height: 100%;
    overflow: hidden;
}

.dashboard-card .card-header {
    background: #ffffff;
    border-bottom: 1px solid #eef2f7;
    padding: 16px 22px;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.dashboard-card .card-header h5 {
    margin: 0;
    font-weight: 600;
    font-size: 1.05rem;
    color: var(--dark-color);
}

.dashboard-card .card-body {
    padding: 20px 22px;
}

.quick-action-btn {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 12px 14px;
    border-radius: 10px;
    background: #f8f9fa;
    color: #212529;
    text-decoration: none;
    font-weight: 500;
    font-size: 0.9rem;
    border: 1px solid #e9ecef;
    transition: all 0.2s ease;
}

.quick-action-btn:hover {
    background: #eef2ff;
    border-color: #c7d2fe;
    color: #3f37c9;
    transform: translateY(-2px);
}

.quick-action-icon {
    width: 36px;
    height: 36px;
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #ffffff;
    font-size: 14px;
    flex-shrink: 0;
}

.mini-stat {
    background: #f8f9fa;
    padding: 14px 16px;
    border-radius: 10px;
    border-left: 4px solid;
}
</style>

<div class="container-fluid px-4 mt-4 mb-5">
<?php require_once __DIR__ . '/../includes/celebration_wish_banner.php'; tapasi_render_celebration_wish_banner($mysqli); ?>
<?php require_once __DIR__ . '/../includes/team_message_banner.php'; tapasi_render_team_message_banner($mysqli); ?>
    <!-- Dashboard Header Banner -->
    <div class="page-title-container">
        <div>
            <h4><i class="fas fa-tachometer-alt"></i> HR Admin Dashboard</h4>
            <small class="text-white-50">Welcome back, <?= htmlspecialchars($_SESSION['username'] ?? 'HR Admin') ?></small>
        </div>
        <div class="d-flex align-items-center gap-2">
            <a href="dashboard_hr.php" class="btn btn-light btn-sm rounded-pill px-3">
                <i class="fas fa-sync-alt me-1"></i> Refresh
            </a>
            <span class="date-badge">
                <i class="fas fa-calendar-alt"></i> <?= date('M j, Y') ?>
            </span>
        </div>
    </div>

    <!-- Quick Stats Row (5 Cards matching Super Admin) -->
    <div class="row row-cols-1 row-cols-sm-2 row-cols-md-3 row-cols-lg-5 g-3 mb-4">
        <div class="col">
            <div class="stat-card stat-employees elevated">
                <div class="stat-header">
                    <div class="stat-icon"><i class="fas fa-users"></i></div>
                    <h6>Total Employees</h6>
                </div>
                <div class="stat-body">
                    <h2><?= number_format($totalEmployees) ?></h2>
                    <div class="stat-trend">
                        <span class="text-success fw-semibold"><?= number_format($activeEmployees) ?> Active</span> · <?= number_format($inactiveEmployees) ?> Inactive
                    </div>
                </div>
            </div>
        </div>

        <div class="col">
            <div class="stat-card stat-leaves elevated">
                <div class="stat-header">
                    <div class="stat-icon"><i class="fas fa-user-clock"></i></div>
                    <h6>Pending Leave / OT</h6>
                </div>
                <div class="stat-body">
                    <h2><?= number_format($pendingLeaves) ?></h2>
                    <div class="stat-trend">
                        <?= number_format($totalLeaves) ?> total requests
                    </div>
                </div>
            </div>
        </div>

        <div class="col">
            <div class="stat-card stat-clients elevated">
                <div class="stat-header">
                    <div class="stat-icon"><i class="fas fa-user-tie"></i></div>
                    <h6>Active Clients</h6>
                </div>
                <div class="stat-body">
                    <h2><?= number_format($activeClients) ?></h2>
                    <div class="stat-trend">
                        of <?= number_format($totalClients) ?> total clients
                    </div>
                </div>
            </div>
        </div>

        <div class="col">
            <div class="stat-card stat-jobs elevated">
                <div class="stat-header">
                    <div class="stat-icon"><i class="fas fa-tasks"></i></div>
                    <h6>Total Jobs</h6>
                </div>
                <div class="stat-body">
                    <h2><?= number_format($totalJobs) ?></h2>
                    <div class="stat-trend">
                        <span class="text-info fw-semibold"><i class="fas fa-plus-circle"></i> <?= number_format($todayJobs) ?> today</span>
                    </div>
                </div>
            </div>
        </div>

        <div class="col">
            <div class="stat-card stat-tickets elevated">
                <div class="stat-header">
                    <div class="stat-icon"><i class="fas fa-ticket-alt"></i></div>
                    <h6>Open Complaints</h6>
                </div>
                <div class="stat-body">
                    <h2><?= number_format($openComplaints) ?></h2>
                    <div class="stat-trend">
                        of <?= number_format($totalComplaints) ?> total tickets
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Main Content Row -->
    <div class="row g-4">
        <!-- Recent Leave / Permission / OT Requests -->
        <div class="col-lg-7">
            <div class="dashboard-card elevated">
                <div class="card-header">
                    <h5><i class="fas fa-calendar-check me-2 text-primary"></i>Recent Leave &amp; OT Requests</h5>
                    <a href="employee_leave.php" class="btn btn-sm btn-outline-primary rounded-pill px-3">View All</a>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Employee</th>
                                    <th>Type</th>
                                    <th>Date</th>
                                    <th>Hours</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($recentRequests)): ?>
                                    <tr>
                                        <td colspan="5" class="text-center text-muted py-4">No leave or OT requests found.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($recentRequests as $req): ?>
                                        <?php
                                        $badgeClass = 'bg-warning text-dark';
                                        if ($req['status'] === 'Approved') {
                                            $badgeClass = 'bg-success';
                                        } elseif ($req['status'] === 'Rejected') {
                                            $badgeClass = 'bg-danger';
                                        }
                                        ?>
                                        <tr>
                                            <td>
                                                <div class="fw-semibold"><?= htmlspecialchars($req['employee_name']) ?></div>
                                                <small class="text-muted"><?= htmlspecialchars($req['employee_username']) ?></small>
                                            </td>
                                            <td><?= htmlspecialchars(str_replace('_', ' ', $req['request_type'])) ?></td>
                                            <td><?= $req['from_date'] ? date('d M Y', strtotime($req['from_date'])) : '—' ?></td>
                                            <td><?= htmlspecialchars((string)$req['total_hours']) ?></td>
                                            <td><span class="badge <?= $badgeClass ?>"><?= htmlspecialchars($req['status']) ?></span></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Quick Actions & HR Summary -->
        <div class="col-lg-5">
            <div class="dashboard-card elevated">
                <div class="card-header">
                    <h5><i class="fas fa-bolt me-2 text-warning"></i>Quick Actions</h5>
                </div>
                <div class="card-body">
                    <div class="row g-2 mb-4">
                        <div class="col-sm-6">
                            <a href="employee_master.php" class="quick-action-btn">
                                <span class="quick-action-icon" style="background:#4361ee;"><i class="fas fa-id-card"></i></span>
                                <span>Employee Master</span>
                            </a>
                        </div>
                        <div class="col-sm-6">
                            <a href="employee.php" class="quick-action-btn">
                                <span class="quick-action-icon" style="background:#10b981;"><i class="fas fa-user-check"></i></span>
                                <span>Verify Employees</span>
                            </a>
                        </div>
                        <div class="col-sm-6">
                            <a href="employee_leave.php" class="quick-action-btn">
                                <span class="quick-action-icon" style="background:#f59e0b;"><i class="fas fa-clock"></i></span>
                                <span>Permission / OT</span>
                            </a>
                        </div>
                        <div class="col-sm-6">
                            <a href="client_master.php" class="quick-action-btn">
                                <span class="quick-action-icon" style="background:#06b6d4;"><i class="fas fa-handshake"></i></span>
                                <span>Client Master</span>
                            </a>
                        </div>
                        <div class="col-sm-6">
                            <a href="jobs.php" class="quick-action-btn">
                                <span class="quick-action-icon" style="background:#3f37c9;"><i class="fas fa-briefcase"></i></span>
                                <span>Manage Jobs</span>
                            </a>
                        </div>
                        <div class="col-sm-6">
                            <a href="ticketmanagementexecutive.php" class="quick-action-btn">
                                <span class="quick-action-icon" style="background:#8b5cf6;"><i class="fas fa-ticket-alt"></i></span>
                                <span>Complaints</span>
                            </a>
                        </div>
                    </div>

                    <h6 class="text-muted text-uppercase small fw-bold mb-2">Leave &amp; OT Summary</h6>
                    <div class="row g-2">
                        <div class="col-4">
                            <div class="mini-stat" style="border-left-color:#f59e0b;">
                                <div class="fw-bold fs-5"><?= number_format($pendingLeaves) ?></div>
                                <small class="text-muted">Pending</small>
                            </div>
                        </div>
                        <div class="col-4">
                            <div class="mini-stat" style="border-left-color:#10b981;">
                                <div class="fw-bold fs-5"><?= number_format($approvedLeaves) ?></div>
                                <small class="text-muted">Approved</small>
                            </div>
                        </div>
                        <div class="col-4">
                            <div class="mini-stat" style="border-left-color:#ef4444;">
                                <div class="fw-bold fs-5"><?= number_format($rejectedLeaves) ?></div>
                                <small class="text-muted">Rejected</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Recently Added Employees -->
    <div class="row mt-4">
        <div class="col-12">
            <div class="dashboard-card elevated">
                <div class="card-header">
                    <h5><i class="fas fa-user-plus me-2 text-success"></i>Recently Added Employees</h5>
                    <a href="employee_master.php" class="btn btn-sm btn-outline-primary rounded-pill px-3">Manage Employees</a>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Employee Name</th>
                                    <th>Username</th>
                                    <th>Joining Date</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($recentEmployees)): ?>
                                    <tr>
                                        <td colspan="5" class="text-center text-muted py-4">No employees found.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($recentEmployees as $emp): ?>
                                        <tr>
                                            <td>#<?= (int)$emp['employee_id'] ?></td>
                                            <td class="fw-semibold"><?= htmlspecialchars($emp['employee_name']) ?></td>
                                            <td><code><?= htmlspecialchars($emp['employee_username']) ?></code></td>
                                            <td><?= (!empty($emp['joining_date']) && $emp['joining_date'] !== '0000-00-00') ? date('d M Y', strtotime($emp['joining_date'])) : '—' ?></td>
                                            <td>
                                                <span class="badge <?= $emp['status'] === 'Active' ? 'bg-success' : 'bg-secondary' ?>">
                                                    <?= htmlspecialchars($emp['status']) ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
