<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require 'db.php';
require_once __DIR__ . '/../portal_table_reorder.php';
tapasi_ensure_display_order_column($mysqli, 'employee_login_logs');
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'reorder') {
    tapasi_handle_reorder_post($mysqli, 'employee_login_logs', 'id');
}

// Check if user is logged in
if (!isset($_SESSION['uid']) || !isset($_SESSION['role_name'])) {
    header("Location: index.php");
    exit;
}

// Check session timeout
checkSessionTimeout($mysqli);
function checkSessionTimeout($mysqli) {
    if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > 1800)) {
        // 30 minutes timeout
        if (isset($_SESSION['login_log_id']) && isset($_SESSION['uid'])) {
            $stmt = $mysqli->prepare("
                UPDATE employee_login_logs 
                SET logout_time = NOW(), status = 'timeout' 
                WHERE id = ? AND employee_id = ?
            ");
            $stmt->bind_param("ii", $_SESSION['login_log_id'], $_SESSION['uid']);
            $stmt->execute();
            $stmt->close();
        }
        
        session_unset();
        session_destroy();
        header("Location: index.php?error=session_timeout");
        exit;
    }
    $_SESSION['last_activity'] = time();
}

// Check if user has permission to view logs (adjust roles as needed)
$allowed_roles = ['Super Admin', 'HR', 'Admin'];
if (!in_array($_SESSION['role_name'], $allowed_roles)) {
    header("Location: index.php");
    exit;
}

// Initialize filters
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-01');
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-d');
$employee_id = isset($_GET['employee_id']) ? intval($_GET['employee_id']) : '';
$team_id = isset($_GET['team_id']) && $_GET['team_id'] !== '' ? intval($_GET['team_id']) : '';
$role_id = isset($_GET['role_id']) && $_GET['role_id'] !== '' ? intval($_GET['role_id']) : '';
$log_status = trim($_GET['log_status'] ?? '');
$search_q = trim($_GET['q'] ?? '');

// Build WHERE clause for filters
$where_conditions = [];
$params = [];
$types = '';

// Date filter
if (!empty($start_date) && !empty($end_date)) {
    $where_conditions[] = "DATE(l.login_time) BETWEEN ? AND ?";
    $params[] = $start_date;
    $params[] = $end_date;
    $types .= 'ss';
}

// Employee filter
if (!empty($employee_id)) {
    $where_conditions[] = "l.employee_id = ?";
    $params[] = $employee_id;
    $types .= 'i';
}

// Team filter
if (!empty($team_id)) {
    $where_conditions[] = "e.team_id = ?";
    $params[] = $team_id;
    $types .= 'i';
}

// Role filter
if (!empty($role_id)) {
    $where_conditions[] = "e.user_role_id = ?";
    $params[] = $role_id;
    $types .= 'i';
}

// Status filter
if ($log_status !== '' && in_array(strtolower($log_status), ['active', 'logout', 'timeout'], true)) {
    $where_conditions[] = "LOWER(l.status) = ?";
    $params[] = strtolower($log_status);
    $types .= 's';
}

// Search filter
if ($search_q !== '') {
    $where_conditions[] = "(e.employee_name LIKE ? OR e.employee_username LIKE ? OR l.ip_address LIKE ? OR tm.team_name LIKE ? OR r.role_name LIKE ?)";
    $like = '%' . $search_q . '%';
    $params[] = $like; $params[] = $like; $params[] = $like; $params[] = $like; $params[] = $like;
    $types .= 'sssss';
}

// Build final WHERE clause
$where_clause = '';
if (!empty($where_conditions)) {
    $where_clause = "WHERE " . implode(' AND ', $where_conditions);
}

// Get employee logs with filters
$query = "
    SELECT 
        l.*,
        e.employee_name,
        e.employee_username,
        r.role_name,
        tm.team_name,
        TIMESTAMPDIFF(SECOND, l.login_time, COALESCE(l.logout_time, NOW())) as duration_seconds
    FROM employee_login_logs l
    LEFT JOIN employee_master e ON l.employee_id = e.employee_id
    LEFT JOIN user_role_master r ON e.user_role_id = r.role_id
    LEFT JOIN team_master tm ON e.team_id = tm.team_id
    $where_clause
    ORDER BY (l.display_order IS NULL) ASC, l.display_order ASC, l.login_time DESC
";

$stmt = $mysqli->prepare($query);

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$result = $stmt->get_result();
$logs = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Get employees for filter dropdown
$employees_query = "
    SELECT employee_id, employee_name, employee_username 
    FROM employee_master 
    WHERE status = 'Active' 
    ORDER BY employee_name
";
$employees_result = $mysqli->query($employees_query);
$employees = $employees_result->fetch_all(MYSQLI_ASSOC);

// Get teams for filter dropdown
$teams_query = "SELECT team_id, team_name FROM team_master WHERE status = 'Active' ORDER BY team_name";
$teams_result = $mysqli->query($teams_query);
$teams = $teams_result ? $teams_result->fetch_all(MYSQLI_ASSOC) : [];

// Get roles for filter dropdown
$roles_query = "SELECT role_id, role_name FROM user_role_master WHERE status = 'active' ORDER BY role_name";
$roles_result = $mysqli->query($roles_query);
$roles = $roles_result ? $roles_result->fetch_all(MYSQLI_ASSOC) : [];

// Calculate summary statistics
$total_logins = count($logs);
$total_hours = 0;
$active_sessions = 0;

foreach ($logs as $log) {
    $total_hours += $log['duration_seconds'];
    if ($log['status'] === 'active') {
        $active_sessions++;
    }
}

$total_hours = round($total_hours / 3600, 2); // Convert seconds to hours
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employee Login Logs - Tapasi Solutions LLP</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.4/css/dataTables.bootstrap5.min.css">
    <style>
        :root {
            --primary: #3498db;
            --primary-dark: #2980b9;
            --secondary: #2c3e50;
            --success: #27ae60;
            --warning: #f39c12;
            --danger: #e74c3c;
            --light: #f8f9fa;
            --dark: #343a40;
        }
        
        .card {
            border: none;
            border-radius: 10px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            margin-bottom: 20px;
        }
        
        .card-header {
            background-color: #6c757d !important;
            background: #6c757d !important;
            color: white;
            border-radius: 10px 10px 0 0 !important;
            padding: 15px 20px;
        }
        
        .stat-card {
            text-align: center;
            padding: 20px;
            border-radius: 10px;
            color: white;
            margin-bottom: 20px;
        }
        
        .stat-card.total { background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%); }
        .stat-card.hours { background: linear-gradient(135deg, var(--success) 0%, #229954 100%); }
        .stat-card.active { background: linear-gradient(135deg, var(--warning) 0%, #e67e22 100%); }
        
        .stat-card i {
            font-size: 2.5rem;
            margin-bottom: 10px;
        }
        
        .stat-card .number {
            font-size: 2rem;
            font-weight: bold;
            margin-bottom: 5px;
        }
        
        .filter-form {
            background: var(--light);
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 20px;
        }
        
        .btn-primary {
            background: var(--primary);
            border: none;
        }
        
        .btn-primary:hover {
            background: var(--primary-dark);
        }
        
        .status-badge {
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: bold;
        }
        
        .status-active { background: #d4edda; color: #155724; }
        .status-logout { background: #e2e3e5; color: #383d41; }
        .status-timeout { background: #fff3cd; color: #856404; }
        
        .table-responsive {
            max-height: 70vh !important;
            overflow-y: auto !important;
            overflow-x: auto !important;
            position: relative !important;
            -webkit-overflow-scrolling: touch;
        }
        .table {
            border-collapse: separate !important;
            border-spacing: 0 !important;
        }
        .table th, .table thead th {
            background-color: #6c757d !important;
            color: #ffffff !important;
            position: sticky !important;
            top: 0 !important;
            z-index: 100 !important;
            background-clip: padding-box !important;
            border-bottom: 2px solid #5a6268;
        }
        
        .duration-cell {
            font-weight: bold;
            text-align: center;
        }
        
        .export-btn {
            margin-left: 10px;
        }
        html body .sys-kpi-card.kpi-blue { background: linear-gradient(135deg, #eef2ff 0%, #e0e7ff 100%) !important; background-color: #eef2ff !important; }
        html body .sys-kpi-card.kpi-indigo { background: linear-gradient(135deg, #f3e8ff 0%, #e9d5ff 100%) !important; background-color: #f3e8ff !important; }
        html body .sys-kpi-card.kpi-emerald { background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%) !important; background-color: #ecfdf5 !important; }
    </style>
</head>
<body>
    <?php require 'header.php'; ?>
    <div class="container-fluid mt-3">
        <!-- Header -->
        <div class="page-title-container" style="background-color: #6c757d !important; background: #6c757d !important; color: #ffffff !important; padding: 14px 24px !important; border-radius: 12px !important; margin-top: 4px !important; margin-bottom: 24px !important; display: flex !important; justify-content: space-between !important; align-items: center !important;">
            <div class="d-flex align-items-center">
                <h4 class="mb-0 text-white" style="color: #ffffff !important; font-size: 1.25rem !important;"><i class="fas fa-chart-line me-2"></i> Employee Login Logs</h4>
            </div>
            <div class="d-flex align-items-center ms-auto" style="margin-left: auto !important;">
                <span class="text-white me-3" style="color: #ffffff !important;">
                    <i class="fas fa-user me-1"></i> <?php echo htmlspecialchars($_SESSION['ename'] ?? $_SESSION['username']); ?>
                </span>
                <a class="btn btn-outline-light btn-sm" href="dashboard_md.php">
                    <i class="fas fa-tachometer-alt me-1"></i> Dashboard
                </a>
                <a class="btn btn-danger btn-sm ms-2" href="../logout.php">
                    <i class="fas fa-sign-out-alt me-1"></i> Logout
                </a>
            </div>
        </div>

        <!-- Summary Cards -->
        <div class="sys-kpi-grid">
            <div class="sys-kpi-card kpi-blue">
                <div class="sys-kpi-icon">
                    <i class="fas fa-sign-in-alt"></i>
                </div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">Total Logins</div>
                    <div class="sys-kpi-value"><?= trim($total_logins) ?></div>
                    <div class="sys-kpi-sub">Recorded sessions</div>
                </div>
            </div>
            <div class="sys-kpi-card kpi-indigo">
                <div class="sys-kpi-icon">
                    <i class="fas fa-clock"></i>
                </div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">Total Hours</div>
                    <div class="sys-kpi-value"><?= trim($total_hours) ?></div>
                    <div class="sys-kpi-sub">Logged duration</div>
                </div>
            </div>
            <div class="sys-kpi-card kpi-emerald">
                <div class="sys-kpi-icon">
                    <i class="fas fa-user-clock"></i>
                </div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">Active Sessions</div>
                    <div class="sys-kpi-value"><?= trim($active_sessions) ?></div>
                    <div class="sys-kpi-sub">Currently online</div>
                </div>
            </div>
        </div>

        <!-- Filters -->
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                <h5 class="mb-0"><font color="white"><i class="fas fa-filter"></i>Filters</font></h5>
                <div class="d-flex align-items-center gap-1 flex-wrap">
                    <button type="button" class="btn btn-light btn-sm py-0 px-2 quick-date-btn" data-range="today">Today</button>
                    <button type="button" class="btn btn-light btn-sm py-0 px-2 quick-date-btn" data-range="yesterday">Yesterday</button>
                    <button type="button" class="btn btn-light btn-sm py-0 px-2 quick-date-btn" data-range="week">This Week</button>
                    <button type="button" class="btn btn-light btn-sm py-0 px-2 quick-date-btn" data-range="month">This Month</button>
                </div>
            </div>
            <div class="card-body">
                <form method="GET" class="filter-form" id="logsFilterForm">
                    <div class="row g-3 align-items-end">
                        <div class="col-md-2">
                            <label for="search_q" class="form-label">Search</label>
                            <input type="text" class="form-control" id="search_q" name="q"
                                   placeholder="ID, Name, IP..." value="<?php echo htmlspecialchars($search_q); ?>">
                        </div>
                        <div class="col-md-2">
                            <label for="start_date" class="form-label">Start Date</label>
                            <input type="date" class="form-control" id="start_date" name="start_date" 
                                   value="<?php echo htmlspecialchars($start_date); ?>">
                        </div>
                        <div class="col-md-2">
                            <label for="end_date" class="form-label">End Date</label>
                            <input type="date" class="form-control" id="end_date" name="end_date" 
                                   value="<?php echo htmlspecialchars($end_date); ?>">
                        </div>
                        <div class="col-md-2">
                            <label for="team_id" class="form-label">Team</label>
                            <select class="form-select" id="team_id" name="team_id">
                                <option value="">All Teams</option>
                                <?php foreach ($teams as $tm): ?>
                                    <option value="<?php echo $tm['team_id']; ?>"
                                        <?php echo ($team_id == $tm['team_id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($tm['team_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label for="role_id" class="form-label">Role</label>
                            <select class="form-select" id="role_id" name="role_id">
                                <option value="">All Roles</option>
                                <?php foreach ($roles as $rl): ?>
                                    <option value="<?php echo $rl['role_id']; ?>"
                                        <?php echo ($role_id == $rl['role_id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($rl['role_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label for="log_status" class="form-label">Status</label>
                            <select class="form-select" id="log_status" name="log_status">
                                <option value="">All Status</option>
                                <option value="active" <?php echo (strtolower($log_status) === 'active') ? 'selected' : ''; ?>>Active</option>
                                <option value="logout" <?php echo (strtolower($log_status) === 'logout') ? 'selected' : ''; ?>>Logout</option>
                                <option value="timeout" <?php echo (strtolower($log_status) === 'timeout') ? 'selected' : ''; ?>>Timeout</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label for="employee_id" class="form-label">Employee</label>
                            <select class="form-select" id="employee_id" name="employee_id">
                                <option value="">All Employees</option>
                                <?php foreach ($employees as $employee): ?>
                                    <option value="<?php echo $employee['employee_id']; ?>" 
                                        <?php echo ($employee_id == $employee['employee_id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($employee['employee_name'] . ' (' . $employee['employee_username'] . ')'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-auto d-flex align-items-end gap-2">
                            <button type="submit" class="btn btn-primary btn-sm px-3 text-nowrap">
                                <i class="fas fa-filter me-1"></i> Apply Filters
                            </button>
                            <a href="employee_logs.php" class="btn btn-outline-secondary btn-sm px-3 text-nowrap">
                                <i class="fas fa-undo me-1"></i> Reset
                            </a>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- Export & Summary Toolbar -->
        <?php
            $emp_summary = [];
            foreach ($logs as $lg) {
                $eid = (string)($lg['employee_username'] ?? $lg['employee_id'] ?? '');
                if ($eid === '') continue;
                if (!isset($emp_summary[$eid])) {
                    $emp_summary[$eid] = [
                        'emp_id' => $lg['employee_username'] ?? '',
                        'name' => $lg['employee_name'] ?? '',
                        'team' => $lg['team_name'] ?? '—',
                        'role' => $lg['role_name'] ?? '—',
                        'logins' => 0,
                        'seconds' => 0,
                        'first_login' => $lg['login_time'],
                        'last_logout' => $lg['logout_time'],
                    ];
                }
                $emp_summary[$eid]['logins']++;
                $emp_summary[$eid]['seconds'] += max(0, (int)($lg['duration_seconds'] ?? 0));
                if (!empty($lg['login_time']) && strtotime($lg['login_time']) < strtotime($emp_summary[$eid]['first_login'])) {
                    $emp_summary[$eid]['first_login'] = $lg['login_time'];
                }
                if (!empty($lg['logout_time']) && (empty($emp_summary[$eid]['last_logout']) || strtotime($lg['logout_time']) > strtotime($emp_summary[$eid]['last_logout']))) {
                    $emp_summary[$eid]['last_logout'] = $lg['logout_time'];
                }
            }
        ?>
        <div class="d-flex justify-content-end align-items-center gap-2 mb-3 flex-wrap">
            <button type="button" class="btn btn-info btn-sm text-white px-3" data-bs-toggle="modal" data-bs-target="#empSummaryModal">
                <i class="fas fa-clock me-1"></i> Employee Hours Summary
            </button>
            <a href="export_logs.php?<?php echo http_build_query($_GET); ?>" class="btn btn-success btn-sm export-btn px-3">
                <i class="fas fa-file-excel me-1"></i> Export to Excel
            </a>
        </div>

        <!-- Logs Table -->
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                <h5 class="mb-0"><font color="white"><i class="fas fa-list"></i> Login Logs</font></h5>
                <div class="form-check form-switch text-white mb-0">
                    <input class="form-check-input" type="checkbox" id="autoRefreshToggle">
                    <label class="form-check-label small" for="autoRefreshToggle">Auto-Refresh (60s)</label>
                </div>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table id="logsTable" class="table table-hover align-middle">
                        <thead>
                            <tr>
                                <th>S.No</th>
                                <th>Emp ID</th>
                                <th>Employee Name</th>
                                <th>Role</th>
                                <th>Team</th>
                                <th class="col-datetime">Login Time</th>
                                <th class="col-datetime">Logout Time</th>
                                <th>Duration</th>
                                <th>IP Address</th>
                                <th>Status</th>
                                <th>User Type</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($logs)): ?>
                                <?php foreach ($logs as $index => $log): ?>
                                    <tr data-id="<?php echo (int)$log['id']; ?>" draggable="true" class="reorder-row">
                                        <td class="sno-cell"><span class="drag-handle" title="Drag to reorder"><i class="fas fa-grip-vertical"></i></span><span class="sno-num"><?php echo $index + 1; ?></span></td>
                                        <td><small class="text-muted fw-semibold"><?php echo htmlspecialchars((string)($log['employee_username'] ?? '')); ?></small></td>
                                        <td><strong><?php echo htmlspecialchars((string)($log['employee_name'] ?? '')); ?></strong></td>
                                        <td><?php echo htmlspecialchars((string)($log['role_name'] ?? '')); ?></td>
                                        <td><?php echo !empty($log['team_name']) ? '<span class="badge bg-light text-dark border">' . htmlspecialchars($log['team_name']) . '</span>' : '<span class="text-muted">—</span>'; ?></td>
                                        <td class="col-datetime"><?php echo date('M j, Y g:i A', strtotime($log['login_time'])); ?></td>
                                        <td class="col-datetime">
                                            <?php if ($log['logout_time']): ?>
                                                <?php echo date('M j, Y g:i A', strtotime($log['logout_time'])); ?>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="duration-cell">
                                            <?php echo formatDuration($log['duration_seconds']); ?>
                                        </td>
                                        <td>
                                            <code><?php echo htmlspecialchars($log['ip_address']); ?></code>
                                        </td>
                                        <td>
                                            <?php
                                                $logStatus = strtolower(trim($log['status'] ?? ''));
                                                $logPill = 'sev-low';
                                                if ($logStatus === 'active') {
                                                    $logPill = 'st-closed';
                                                } elseif ($logStatus === 'logout') {
                                                    $logPill = 'sev-neutral';
                                                } elseif ($logStatus === 'timeout') {
                                                    $logPill = 'st-pending';
                                                }
                                            ?>
                                            <span class="ui-pill <?= $logPill ?>">
                                                <?php echo htmlspecialchars(ucfirst($log['status'])); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="badge bg-secondary"><?php echo ucfirst($log['user_type']); ?></span>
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

    <!-- JavaScript Libraries -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.4/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.4/js/dataTables.bootstrap5.min.js"></script>
    
    <script>
        $(document).ready(function() {
            // Initialize DataTable
            $('#logsTable').DataTable({
                "pageLength": 25,
                "order": [[5, 'desc']], // Sort by login time descending
                "responsive": true,
                "language": {
                    "emptyTable": "No logs found for the selected criteria."
                }
            });

            // Quick Date Presets
            document.querySelectorAll('.quick-date-btn').forEach(function(btn) {
                btn.addEventListener('click', function() {
                    var now = new Date();
                    var fmt = function(d) {
                        var m = String(d.getMonth() + 1).padStart(2, '0');
                        var day = String(d.getDate()).padStart(2, '0');
                        return d.getFullYear() + '-' + m + '-' + day;
                    };
                    var range = this.getAttribute('data-range');
                    var start = new Date(now), end = new Date(now);
                    if (range === 'yesterday') {
                        start.setDate(now.getDate() - 1);
                        end.setDate(now.getDate() - 1);
                    } else if (range === 'week') {
                        var diff = now.getDay() === 0 ? 6 : now.getDay() - 1;
                        start.setDate(now.getDate() - diff);
                    } else if (range === 'month') {
                        start = new Date(now.getFullYear(), now.getMonth(), 1);
                    }
                    document.getElementById('start_date').value = fmt(start);
                    document.getElementById('end_date').value = fmt(end);
                    document.getElementById('logsFilterForm').submit();
                });
            });

            // Auto-Refresh (60s) Toggle
            var autoToggle = document.getElementById('autoRefreshToggle');
            var autoTimer = null;
            if (autoToggle) {
                if (localStorage.getItem('emp_logs_autorefresh') === '1') {
                    autoToggle.checked = true;
                    autoTimer = setInterval(function() { window.location.reload(); }, 60000);
                }
                autoToggle.addEventListener('change', function() {
                    localStorage.setItem('emp_logs_autorefresh', this.checked ? '1' : '0');
                    if (autoTimer) { clearInterval(autoTimer); autoTimer = null; }
                    if (this.checked) {
                        autoTimer = setInterval(function() { window.location.reload(); }, 60000);
                    }
                });
            }
            
            // Set end date max to today
            const today = new Date().toISOString().split('T')[0];
            $('#start_date').attr('max', today);
            $('#end_date').attr('max', today);
            
            // Validate date range
            $('#start_date, #end_date').change(function() {
                const startDate = new Date($('#start_date').val());
                const endDate = new Date($('#end_date').val());
                
                if (startDate > endDate) {
                    alert('Start date cannot be after end date!');
                    $('#start_date').val('');
                    $('#end_date').val('');
                }
            });
        });
    </script>
<?php tapasi_render_drag_drop_table('#logsTable', 'employee_logs.php'); ?>

    <!-- Employee Hours Summary Modal (View-Only) -->
    <div class="modal fade" id="empSummaryModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title"><i class="fas fa-clock me-2"></i>Employee Hours Summary (View-Only)</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>S.No</th>
                                    <th>Emp ID</th>
                                    <th>Employee Name</th>
                                    <th>Team</th>
                                    <th>Role</th>
                                    <th class="text-center">Logins</th>
                                    <th>First Login</th>
                                    <th>Last Logout</th>
                                    <th>Total Duration</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($emp_summary)): ?>
                                    <tr><td colspan="9" class="text-center text-muted py-4">No records found.</td></tr>
                                <?php else: $si = 0; foreach ($emp_summary as $es): $si++; ?>
                                    <tr>
                                        <td><?= $si ?></td>
                                        <td><small class="text-muted fw-semibold"><?= htmlspecialchars((string)$es['emp_id']) ?></small></td>
                                        <td><strong><?= htmlspecialchars((string)$es['name']) ?></strong></td>
                                        <td><?= htmlspecialchars((string)$es['team']) ?></td>
                                        <td><?= htmlspecialchars((string)$es['role']) ?></td>
                                        <td class="text-center"><span class="badge bg-primary"><?= (int)$es['logins'] ?></span></td>
                                        <td><small><?= !empty($es['first_login']) ? date('M j, g:i A', strtotime($es['first_login'])) : '—' ?></small></td>
                                        <td><small><?= !empty($es['last_logout']) ? date('M j, g:i A', strtotime($es['last_logout'])) : 'Online' ?></small></td>
                                        <td class="fw-semibold"><?= formatDuration((int)$es['seconds']) ?></td>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
</body>
</html>

<?php
/**
 * Format duration in seconds to human readable format
 */
function formatDuration($seconds) {
    if ($seconds < 60) {
        return "{$seconds}s";
    }
    
    $hours = floor($seconds / 3600);
    $minutes = floor(($seconds % 3600) / 60);
    $remaining_seconds = $seconds % 60;
    
    if ($hours > 0) {
        return sprintf("%dh %02dm %02ds", $hours, $minutes, $remaining_seconds);
    } else {
        return sprintf("%02dm %02ds", $minutes, $remaining_seconds);
    }
}
?>