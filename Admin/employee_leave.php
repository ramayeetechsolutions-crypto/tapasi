<?php
// -------------------------------------------------------------
// FILE: employee_ot.php
// PURPOSE: Employee interface to Apply OT & View Status
// -------------------------------------------------------------

require 'db.php'; // Ensure your DB connection is here
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// [IMPORTANT] Replace with your actual session variable for logged-in employee
$employee_username = $_SESSION['username'] ?? '';
$employee_id = $_SESSION['uid'] ?? 0;

// --- 1. HANDLE FORM SUBMISSION (APPLY LEAVE / OT / PERMISSION) ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['submit_ot_request'])) {
    
    $request_type = trim($_POST['request_type'] ?? '');
    $ot_date = trim($_POST['ot_date'] ?? date('Y-m-d'));
    $to_date = ($request_type === 'Leave' && !empty($_POST['to_date'])) ? trim($_POST['to_date']) : $ot_date;
    $start_time = !empty($_POST['start_time']) ? trim($_POST['start_time']) : null;
    $end_time = !empty($_POST['end_time']) ? trim($_POST['end_time']) : null;
    $total_hours = !empty($_POST['total_hours']) ? (float)$_POST['total_hours'] : 0;
    $article = trim($_POST['article'] ?? '');
    $count = !empty($_POST['count']) ? (int)$_POST['count'] : 0;
    $reason = trim($_POST['reason'] ?? '');

    // Get employee process from employee_master
    $employee_process = 'N/A';
    if ($emp_stmt = $mysqli->prepare("SELECT process, process1 FROM employee_master WHERE employee_username = ?")) {
        $emp_stmt->bind_param("s", $employee_username);
        $emp_stmt->execute();
        $employee_data = $emp_stmt->get_result()->fetch_assoc();
        $emp_stmt->close();
        $employee_process = $employee_data['process'] ?? ($employee_data['process1'] ?? 'N/A');
    }

    $stmt = $mysqli->prepare("INSERT INTO leave_applications (employee_username, request_type, from_date, to_date, start_time, end_time, total_hours, process, article, count, reason, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Pending')");
    if ($stmt) {
        $stmt->bind_param("ssssssdssis", $employee_username, $request_type, $ot_date, $to_date, $start_time, $end_time, $total_hours, $employee_process, $article, $count, $reason);
        if ($stmt->execute()) {
            $msg = "Request submitted successfully!";
            $msg_type = "success";
        } else {
            $msg = "Error: " . $stmt->error;
            $msg_type = "danger";
        }
        $stmt->close();
    } else {
        $msg = "Error: " . $mysqli->error;
        $msg_type = "danger";
    }
}

// Get employee details
$employee_details =[];
if ($employee_username) {
    // Get employee details from employee_master
    $emp_query = "SELECT 
                    em.employee_name, 
                    em.process, 
                    em.process1,
                    pm.process_name as process_label,
                    pm1.process_name as process1_label
                  FROM employee_master em
                  LEFT JOIN process_master pm ON em.process = pm.process_id
                  LEFT JOIN process_master pm1 ON em.process1 = pm1.process_id
                  WHERE em.employee_username = '$employee_username'";
    $emp_result = $mysqli->query($emp_query);
    if ($emp_result && $emp_result->num_rows > 0) {
        $employee_details = $emp_result->fetch_assoc();
    }
}

include 'header.php'; 
?>

<style>
        /* Ash Page Header Banner (Matching Navbar Color) */
        .page-title-container {
            background: var(--ash, #6c757d);
            color: white;
            padding: 12px 20px;
            border-radius: 12px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
            flex-wrap: wrap;
            gap: 15px;
        }

        .page-title-container h1,
        .page-title-container h2,
        .page-title-container h3,
        .page-title-container h4,
        .page-title-container h5,
        .page-title-container h6 {
            margin: 0;
            font-size: 1.25rem;
            font-weight: 600;
            color: white;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .page-title-container p {
            color: rgba(255, 255, 255, 0.85);
            margin: 0;
        }

        .page-title-container i {
            color: white;
        }

    /* Status Badges */
    .status-Pending { background-color: #fff3cd; color: #856404; border: 1px solid #ffeeba; }
    .status-Approved { background-color: #d1e7dd; color: #0f5132; border: 1px solid #badbcc; }
    .status-Rejected { background-color: #f8d7da; color: #842029; border: 1px solid #f5c2c7; }
    
    /* Type Badges */
    .type-Leave { 
        background-color: #0d6efd; 
        color: white;
        font-weight: bold;
        padding: 4px 8px;
        border-radius: 4px;
    }

    .type-OT_Claim { 
        background-color: #6f42c1; 
        color: white;
        font-weight: bold;
        padding: 4px 8px;
        border-radius: 4px;
    }
    
    .type-Permission { 
        background-color: #0dcaf0; 
        color: #000;
        font-weight: bold;
        padding: 4px 8px;
        border-radius: 4px;
    }
    
    .type-Comp_Off_Leave { 
        background-color: #198754; 
        color: white;
        font-weight: bold;
        padding: 4px 8px;
        border-radius: 4px;
    }
    
    .card-header-custom { 
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        color: white;
        border-bottom: none;
    }
    
    .time-display {
        font-family: 'Courier New', monospace;
        font-weight: bold;
        color: #333;
    }
    
    .hours-badge {
        background: linear-gradient(45deg, #FF9800, #FF5722);
        color: white;
        padding: 4px 10px;
        border-radius: 20px;
        font-weight: bold;
        font-size: 14px;
    }
    
    .process-badge {
        background: linear-gradient(45deg, #2196F3, #21CBF3);
        color: white;
        padding: 3px 8px;
        border-radius: 4px;
        font-size: 12px;
        font-weight: bold;
    }
    
    .article-badge {
        background: linear-gradient(45deg, #4CAF50, #8BC34A);
        color: white;
        padding: 3px 8px;
        border-radius: 4px;
        font-size: 12px;
        font-weight: bold;
    }
</style>

<div class="container-fluid main-content" style="padding-top: 0 !important; margin-top: 0 !important;">

    <!-- Page Header & Buttons -->
    <div class="page-title-container" style="background-color: #6c757d !important; background: #6c757d !important; color: #ffffff !important; padding: 12px 20px !important; border-radius: 12px !important; margin-top: 0 !important; margin-bottom: 20px !important; display: flex !important; justify-content: space-between !important; align-items: center !important;">
        <div>
            <h4 class="mb-0 text-white" style="color: #ffffff !important; font-size: 1.25rem !important;"><i class="fas fa-clock me-2" style="color: #ffffff !important;"></i>My Leave, OT &amp; Permissions</h4>
            <p class="small mb-0 text-white-50" style="color: rgba(255, 255, 255, 0.85) !important;">Submit and track your requests. Manage your OT credits.</p>
        </div>
        <div class="d-flex gap-2 align-items-center" style="margin-left: auto !important;">
            
            <!-- OT Credits Summary -->
            <div class="card border-0 shadow-sm bg-gradient-primary text-white" style="background: linear-gradient(45deg, #2196F3, #21CBF3);">
                <div class="card-body py-2 px-3">
                    <small class="d-block text-white" style="color: #ffffff !important;">Available OT Credits</small>
                    <h5 class="mb-0 text-white" style="color: #ffffff !important;"><?php echo getOTCredits($mysqli, $employee_username); ?> hours</h5>
                </div>
            </div>
            
            <!-- Button to Open Modal -->
            <button class="btn btn-success text-white shadow-sm" data-bs-toggle="modal" data-bs-target="#applyOTModal">
                <i class="fas fa-plus-circle text-white me-1"></i> New Request
            </button>
        </div>
    </div>

    <!-- Feedback Message -->
    <?php if(isset($msg)): ?>
        <div class="alert alert-<?= $msg_type ?> alert-dismissible fade show" role="alert">
            <?= $msg ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php
    // Filter Handling (Type & Status) matching OT Approvals
    $type_filter = $_GET['type'] ?? 'all';
    $type_condition = "";
    if ($type_filter == 'Leave' || $type_filter == 'leave') {
        $type_condition = " AND la.request_type = 'Leave'";
    } elseif ($type_filter == 'OT_Claim' || $type_filter == 'ot') {
        $type_condition = " AND la.request_type = 'OT_Claim'";
    } elseif ($type_filter == 'Permission' || $type_filter == 'permission') {
        $type_condition = " AND la.request_type = 'Permission'";
    }

    $status_filter = $_GET['status'] ?? 'all';
    $status_condition = "";
    if ($status_filter == 'pending') {
        $status_condition = " AND la.status = 'Pending'";
    } elseif ($status_filter == 'approved') {
        $status_condition = " AND la.status = 'Approved'";
    } elseif ($status_filter == 'rejected') {
        $status_condition = " AND la.status = 'Rejected'";
    }
        $month_filter = $_GET['month'] ?? 'all';
        $month_condition = "";
        if ($month_filter != 'all' && is_numeric($month_filter) && (int)$month_filter >= 1 && (int)$month_filter <= 12) {
            $month_condition = " AND MONTH(la.from_date) = " . (int)$month_filter;
        }

    ?>

    <!-- Filter Controls Form -->
    <div class="card mb-3 border-0 shadow-sm rounded-3">
        <div class="card-body py-2 px-3">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                <span class="small text-muted fw-semibold"><i class="fas fa-sliders-h me-1"></i> Filter Requests</span>
                <form method="GET" action="" class="d-flex flex-wrap align-items-center gap-2 m-0" id="filterForm">
                    <!-- Type Filter -->
                    <div class="d-flex align-items-center gap-1">
                        <label class="small text-muted fw-bold mb-0 text-nowrap"><i class="fas fa-filter text-secondary me-1"></i>Type:</label>
                        <select name="type" class="form-select form-select-sm" style="width: auto; min-width: 125px;" onchange="this.form.submit()">
                            <option value="all" <?= $type_filter == 'all' ? 'selected' : '' ?>>All Types</option>
                            <option value="Leave" <?= ($type_filter == 'Leave' || $type_filter == 'leave') ? 'selected' : '' ?>>Leave</option>
                            <option value="OT_Claim" <?= ($type_filter == 'OT_Claim' || $type_filter == 'ot') ? 'selected' : '' ?>>OT Claim</option>
                            <option value="Permission" <?= ($type_filter == 'Permission' || $type_filter == 'permission') ? 'selected' : '' ?>>Permission</option>
                        </select>
                    </div>

                    <!-- Status Filter -->
                    <div class="d-flex align-items-center gap-1">
                        <label class="small text-muted fw-bold mb-0 text-nowrap">Status:</label>
                        <select name="status" class="form-select form-select-sm" style="width: auto; min-width: 120px;" onchange="this.form.submit()">
                            <option value="all" <?= $status_filter == 'all' ? 'selected' : '' ?>>All Status</option>
                            <option value="pending" <?= $status_filter == 'pending' ? 'selected' : '' ?>>Pending</option>
                            <option value="approved" <?= $status_filter == 'approved' ? 'selected' : '' ?>>Approved</option>
                            <option value="rejected" <?= $status_filter == 'rejected' ? 'selected' : '' ?>>Rejected</option>
                        </select>
                    </div>
                        <!-- Month Filter -->
                        <div class="d-flex align-items-center gap-1">
                            <label class="small text-muted fw-bold mb-0 text-nowrap">Month:</label>
                            <select name="month" class="form-select form-select-sm" style="width: auto; min-width: 120px;" onchange="this.form.submit()">
                                <option value="all" <?= $month_filter == 'all' ? 'selected' : '' ?>>All Months</option>
                                <?php
                                $months_list = ['1'=>'January','2'=>'February','3'=>'March','4'=>'April','5'=>'May','6'=>'June','7'=>'July','8'=>'August','9'=>'September','10'=>'October','11'=>'November','12'=>'December'];
                                foreach ($months_list as $m_num => $m_name):
                                ?>
                                    <option value="<?= $m_num ?>" <?= (string)$month_filter === (string)$m_num ? 'selected' : '' ?>><?= $m_name ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                    <?php if ($status_filter != 'all' || ($type_filter != 'all' && !empty($type_filter)) || ($month_filter != 'all' && !empty($month_filter))): ?>
                        <a href="<?= basename($_SERVER['PHP_SELF']) ?>" class="btn btn-outline-secondary btn-sm py-1 px-2" title="Reset Filters">
                            <i class="fas fa-undo me-1"></i>Reset
                        </a>
                    <?php endif; ?>
                </form>
            </div>
        </div>
    </div>

    <!-- CLAIMS HISTORY TABLE -->
    <div class="card border-0 shadow-sm rounded-3">
        <div class="card-header bg-white border-bottom py-3">
            <h6 class="mb-0 fw-bold text-dark"><i class="fas fa-history me-2 text-primary"></i>Request History</h6>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="bg-light">
                        <tr>
                            <th class="ps-3">Date</th>
                            <th>Type</th>
                            <th>Process</th>
                            <th>Article</th>
                            <th>Time & Duration</th>
                            <th>Count</th>
                            <th>Reason</th>
                            <th>Status</th>
                            <th>Remarks</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $query = "SELECT la.*, 
                                 pm.process_name as process_label
                          FROM leave_applications la
                          LEFT JOIN process_master pm ON la.process = pm.process_id
                          WHERE la.employee_username = '$employee_username' 
                          AND la.request_type IN ('Leave', 'OT_Claim', 'Comp_Off_Leave', 'Permission') 
                          $status_condition
                          $type_condition $month_condition
                          ORDER BY la.from_date DESC";
                        $result = $mysqli->query($query);

                        if ($result && $result->num_rows > 0) {
                            while ($row = $result->fetch_assoc()) {
                                $status = $row['status'];
                                $type_label = str_replace('_', ' ', $row['request_type']);
                                $ot_date = date('d-M-Y', strtotime($row['from_date']));
                                if (!empty($row['to_date']) && $row['to_date'] !== $row['from_date']) {
                                    $ot_date .= ' to ' . date('d-M-Y', strtotime($row['to_date']));
                                }
                                
                                // Format time display
                                $time_display = '';
                                if (!empty($row['start_time']) && !empty($row['end_time'])) {
                                    $start_time = date('g:i A', strtotime($row['start_time']));
                                    $end_time = date('g:i A', strtotime($row['end_time']));
                                    $time_display = "<span class='time-display'>{$start_time} to {$end_time}</span>";
                                }
                                
                                // Get process name from process_master if available
                                $process_display = !empty($row['process_label']) ? $row['process_label'] : $row['process'];
                                ?>
                                <tr>
                                    <td class="ps-3 fw-bold"><?= $ot_date ?></td>
                                    <td><span class="type-<?= $row['request_type'] ?>"><?= $type_label ?></span></td>
                                    <td>
                                        <?php if (!empty($process_display)): ?>
                                            <span class="process-badge"><?= htmlspecialchars($process_display) ?></span>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (!empty($row['article'])): ?>
                                            <span class="article-badge"><?= htmlspecialchars($row['article']) ?></span>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?= $time_display ?>
                                        <?php if (!empty($row['total_hours']) && $row['total_hours'] > 0): ?>
                                            <div class="mt-1"><span class="hours-badge"><?= $row['total_hours'] ?> hrs</span></div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="fw-bold"><?= !empty($row['count']) ? number_format($row['count']) : '-' ?></td>
                                    <td class="small text-secondary"><?= htmlspecialchars($row['reason']) ?></td>
                                    <td><span class="badge status-<?= $status ?>"><?= $status ?></span></td>
                                    <td class="small text-danger"><?= htmlspecialchars($row['admin_remarks'] ?? '-') ?></td>
                                </tr>
                                <?php
                            }
                        } else {
                            echo "<tr><td colspan='9' class='text-center py-4 text-muted'>No claims or requests found.</td></tr>";
                        }
                        ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- ======================================== -->
<!-- APPLY OT/PERMISSION MODAL -->
<!-- ======================================== -->
<div class="modal fade" id="applyOTModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold text-white">Submit Leave / OT / Permission Request</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" action="">
                <div class="modal-body">
                    <div class="row g-3">
                        
                        <!-- Request Type Dropdown -->
                        <div class="col-md-12">
                            <label class="form-label fw-bold">Request Type <span class="text-danger">*</span></label>
                            <select name="request_type" id="request_type" class="form-select" required>
                                <option value="">-- Select Type --</option>
                                <option value="Leave">Leave</option>
                                <option value="OT_Claim">OT Claim</option>
                                <option value="Permission">Permission</option>
                            </select>
                        </div>
                    
                        <!-- Employee Info (Readonly) -->
                        <div class="col-md-6">
                            <label class="form-label fw-bold">Employee</label>
                            <input type="text" class="form-control" value="<?= htmlspecialchars($employee_details['employee_name'] ?? '') . ' (' . $employee_username . ')' ?>" readonly>
                        </div>
                        
                        <!-- Process Info (Readonly) -->
                        <div class="col-md-6">
                            <label class="form-label fw-bold">Process (Auto-filled)</label>
                            <input type="text" class="form-control" value="<?= htmlspecialchars($employee_details['process_label'] ?? $employee_details['process'] ?? 'N/A') ?>" readonly>
                            <small class="text-muted">Fetched from your profile</small>
                        </div>
                        
                        <!-- Request Date -->
                        <div class="col-md-6">
                            <label class="form-label fw-bold" id="dateLabel">Date <span class="text-danger">*</span></label>
                            <input type="date" name="ot_date" id="ot_date" class="form-control" required value="<?= date('Y-m-d') ?>">
                        </div>

                        <!-- To Date (shown for Leave) -->
                        <div class="col-md-6 d-none" id="toDateGroup">
                            <label class="form-label fw-bold">To Date <span class="text-danger">*</span></label>
                            <input type="date" name="to_date" id="to_date" class="form-control" value="<?= date('Y-m-d') ?>">
                        </div>
                        
                        <!-- Article -->
                        <div class="col-md-6" id="articleGroup">
                            <label class="form-label fw-bold">Article</label>
                            <input type="text" name="article" class="form-control" placeholder="e.g., Article number or name">
                        </div>
                        
                        <!-- Time Section -->
                        <div class="col-md-6" id="startTimeGroup">
                            <label class="form-label fw-bold">Start Time <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <input type="time" name="start_time" id="start_time" class="form-control" required>
                                <span class="input-group-text"><i class="fas fa-clock"></i></span>
                            </div>
                        </div>
                        
                        <div class="col-md-6" id="endTimeGroup">
                            <label class="form-label fw-bold">End Time <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <input type="time" name="end_time" id="end_time" class="form-control" required>
                                <span class="input-group-text"><i class="fas fa-clock"></i></span>
                            </div>
                        </div>
                        
                        <!-- Manual Hours Entry -->
                        <div class="col-md-4" id="hoursGroup">
                            <label class="form-label fw-bold">Total Hours</label>
                            <div class="input-group">
                                <input type="number" name="total_hours" id="total_hours" class="form-control" step="0.01" min="0" placeholder="e.g., 2.5">
                                <span class="input-group-text">hrs</span>
                            </div>
                            <small class="text-muted">Enter manually if required for OT</small>
                        </div>
                        
                        <!-- Count -->
                        <div class="col-md-4" id="countGroup">
                            <label class="form-label fw-bold">Count</label>
                            <div class="input-group">
                                <input type="number" name="count" class="form-control" placeholder="e.g., 1000" min="0">
                                <span class="input-group-text">units</span>
                            </div>
                            <small class="text-muted">Optional: Production count</small>
                        </div>
                        
                        <!-- Current OT Credits -->
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Current OT Credits</label>
                            <div class="input-group">
                                <input type="text" class="form-control" value="<?= getOTCredits($mysqli, $employee_username) ?>" readonly>
                                <span class="input-group-text">hrs</span>
                            </div>
                        </div>
                        
                        <!-- Reason -->
                        <div class="col-md-12">
                            <label class="form-label fw-bold">Reason / Work Details <span class="text-danger">*</span></label>
                            <textarea name="reason" class="form-control" rows="3" placeholder="Please specify your reason..." required></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="submit_ot_request" class="btn btn-primary px-4">
                        <i class="fas fa-paper-plane me-1"></i> Submit Request
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Scripts -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        const today = new Date().toISOString().split('T')[0];
        const reqType = document.getElementById('request_type');
        const otDate = document.getElementById('ot_date');
        const toDate = document.getElementById('to_date');
        const toDateGroup = document.getElementById('toDateGroup');
        const dateLabel = document.getElementById('dateLabel');
        const startTime = document.getElementById('start_time');
        const endTime = document.getElementById('end_time');
        const startTimeGroup = document.getElementById('startTimeGroup');
        const endTimeGroup = document.getElementById('endTimeGroup');
        const articleGroup = document.getElementById('articleGroup');
        const hoursGroup = document.getElementById('hoursGroup');
        const countGroup = document.getElementById('countGroup');

        function toggleRequestFields() {
            const isLeave = reqType && reqType.value === 'Leave';
            if (isLeave) {
                otDate.removeAttribute('max');
                toDateGroup.classList.remove('d-none');
                toDate.required = true;
                dateLabel.innerHTML = 'From Date <span class="text-danger">*</span>';
                startTime.required = false;
                endTime.required = false;
                startTimeGroup.classList.add('d-none');
                endTimeGroup.classList.add('d-none');
                articleGroup.classList.add('d-none');
                hoursGroup.classList.add('d-none');
                countGroup.classList.add('d-none');
            } else {
                otDate.setAttribute('max', today);
                toDateGroup.classList.add('d-none');
                toDate.required = false;
                dateLabel.innerHTML = 'Date <span class="text-danger">*</span>';
                startTime.required = true;
                endTime.required = true;
                startTimeGroup.classList.remove('d-none');
                endTimeGroup.classList.remove('d-none');
                articleGroup.classList.remove('d-none');
                hoursGroup.classList.remove('d-none');
                countGroup.classList.remove('d-none');
            }
        }

        if (reqType) {
            reqType.addEventListener('change', toggleRequestFields);
            toggleRequestFields();
        }
    });
</script>

<?php
// Function to calculate available OT credits
function getOTCredits($mysqli, $employee_username) {
    // Calculate approved OT hours
    $ot_query = "SELECT SUM(total_hours) as total_ot FROM leave_applications 
                 WHERE employee_username = '$employee_username' 
                 AND request_type = 'OT_Claim' 
                 AND status = 'Approved'";
    $ot_result = $mysqli->query($ot_query);
    $ot_hours = $ot_result->fetch_assoc()['total_ot'] ?? 0;
    
    // Calculate used comp-off hours
    $comp_query = "SELECT SUM(total_hours) as total_comp FROM leave_applications 
                   WHERE employee_username = '$employee_username' 
                   AND request_type = 'Comp_Off_Leave' 
                   AND status = 'Approved'";
    $comp_result = $mysqli->query($comp_query);
    $comp_hours = $comp_result->fetch_assoc()['total_comp'] ?? 0;
    
    $available = $ot_hours - $comp_hours;
    return $available > 0 ? round($available, 2) : 0;
}
?>