<?php
// -------------------------------------------------------------
// FILE: employee_leave.php
// PURPOSE: Employee interface to Apply Leave, Claim OT & View Status
// -------------------------------------------------------------

require 'db.php'; // Ensure your DB connection is here
session_start();

// [IMPORTANT] Replace '1' with your actual session variable for logged-in employee
$employee_id = $_SESSION['employee_id'] ?? 1; 

// --- 1. HANDLE FORM SUBMISSION (APPLY LEAVE / OT) ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['submit_request'])) {
    
    $type = $_POST['request_type'];
    $from = $_POST['from_date'];
    $to   = $_POST['to_date'];
    $reason = $mysqli->real_escape_string($_POST['reason']);
    
    // Logic: If Permission or OT Claim, usually single day, so To Date = From Date
    if($type == 'Permission' || $type == 'OT_Claim') {
        $to = $from;
    }

    $sql = "INSERT INTO leave_applications (employee_id, request_type, from_date, to_date, reason, status) 
            VALUES ('$employee_id', '$type', '$from', '$to', '$reason', 'Pending')";

    if ($mysqli->query($sql)) {
        $msg = "Application submitted successfully!";
        $msg_type = "success";
    } else {
        $msg = "Error: " . $mysqli->error;
        $msg_type = "danger";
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
    .type-OT_Claim { color: #6f42c1; font-weight: bold; }
    .type-Leave { color: #0d6efd; font-weight: bold; }
    .type-Permission { color: #fd7e14; font-weight: bold; }
    
    .card-header-custom { background: #f8f9fa; border-bottom: 2px solid #e9ecef; }
</style>

<div class="container-fluid main-content py-4" style="margin-top: 60px;">

    <!-- Page Header & Buttons -->
    <div class="page-title-container">
        <div>
            <h4 class=" mb-0 text-white"><i class="fa fa-calendar-check-o"></i> My Leave & OT Manager</h4>
            <p class="small mb-0 mb-0 text-white-50 small">Manage your leaves, permissions, and overtime claims.</p>
        </div>
        <div>
            <!-- Button to Open Modal -->
            <button class="btn btn-primary shadow-sm" data-bs-toggle="modal" data-bs-target="#applyModal">
                <i class="fa fa-paper-plane"></i> New Request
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
    if ($type_filter == 'OT_Claim' || $type_filter == 'ot') {
        $type_condition = " AND request_type = 'OT_Claim'";
    } elseif ($type_filter == 'Permission' || $type_filter == 'permission') {
        $type_condition = " AND request_type = 'Permission'";
    }

    $status_filter = $_GET['status'] ?? 'all';
    $status_condition = "";
    if ($status_filter == 'pending') {
        $status_condition = " AND status = 'Pending'";
    } elseif ($status_filter == 'approved') {
        $status_condition = " AND status = 'Approved'";
    } elseif ($status_filter == 'rejected') {
        $status_condition = " AND status = 'Rejected'";
    }
        $month_filter = $_GET['month'] ?? 'all';
        $month_condition = "";
        if ($month_filter != 'all' && is_numeric($month_filter) && (int)$month_filter >= 1 && (int)$month_filter <= 12) {
            $month_condition = " AND MONTH(from_date) = " . (int)$month_filter;
        }

    ?>

    <!-- Filter Controls Form -->
    <div class="card mb-3 border-0 shadow-sm rounded-3">
        <div class="card-body py-2">
            <div class="d-flex flex-wrap justify-content-end align-items-center gap-3">
                <form method="GET" action="" class="d-flex flex-wrap align-items-center gap-2 m-0" id="filterForm">
                    <!-- Type Filter -->
                    <div class="d-flex align-items-center gap-1">
                        <label class="small text-muted fw-bold mb-0 text-nowrap"><i class="fas fa-filter text-secondary me-1"></i>Type:</label>
                        <select name="type" class="form-select form-select-sm" style="width: auto; min-width: 125px;" onchange="this.form.submit()">
                            <option value="all" <?= $type_filter == 'all' ? 'selected' : '' ?>>All Types</option>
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

    <!-- LEAVE HISTORY TABLE -->
    <div class="card border-0 shadow-sm rounded-3">
        <div class="card-header card-header-custom py-3">
            <h6 class="mb-0 fw-bold text-primary">Request History</h6>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="bg-light">
                        <tr>
                            <th class="ps-3">Applied On</th>
                            <th>Request Type</th>
                            <th>Dates / Duration</th>
                            <th>Reason</th>
                            <th>Status</th>
                            <th>Admin Remarks</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $query = "SELECT * FROM leave_applications WHERE employee_id = '$employee_id' $status_condition $type_condition $month_condition ORDER BY id DESC";
                        $result = $mysqli->query($query);

                        if ($result && $result->num_rows > 0) {
                            while ($row = $result->fetch_assoc()) {
                                $status = $row['status'];
                                $type_label = str_replace('_', ' ', $row['request_type']); // Remove underscore
                                
                                // Date Formatting
                                $apply_date = date('d-M-Y', strtotime($row['apply_date']));
                                $from_fmt = date('d-M-Y', strtotime($row['from_date']));
                                $to_fmt = date('d-M-Y', strtotime($row['to_date']));
                                
                                $date_display = ($row['from_date'] == $row['to_date']) ? $from_fmt : "$from_fmt <span class='text-muted small'>to</span> $to_fmt";
                                ?>
                                <tr>
                                    <td class="ps-3 text-muted small"><?= $apply_date ?></td>
                                    <td><span class="type-<?= $row['request_type'] ?>"><?= $type_label ?></span></td>
                                    <td class="fw-bold"><?= $date_display ?></td>
                                    <td class="small text-secondary"><?= htmlspecialchars($row['reason']) ?></td>
                                    <td><span class="badge status-<?= $status ?>"><?= $status ?></span></td>
                                    <td class="small text-danger"><?= htmlspecialchars($row['admin_remarks'] ?? '-') ?></td>
                                </tr>
                                <?php
                            }
                        } else {
                            echo "<tr><td colspan='6' class='text-center py-4 text-muted'>No leave history found.</td></tr>";
                        }
                        ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- ======================================== -->
<!-- APPLY LEAVE / OT MODAL -->
<!-- ======================================== -->
<div class="modal fade" id="applyModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold text-primary">Submit New Request</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" action="">
                <div class="modal-body">
                    
                    <!-- 1. Select Type -->
                    <div class="mb-3">
                        <label class="form-label fw-bold">Request Type</label>
                        <select name="request_type" id="reqType" class="form-select" required onchange="toggleDateInputs()">
                            <option value="" disabled selected>-- Select Type --</option>
                            <option value="Leave">Regular Leave (CL/SL)</option>
                            <option value="Permission">Permission (Short Duration)</option>
                            <option value="OT_Claim">OT Claim (I worked Extra/Holiday)</option>
                            <option value="Comp_Off_Leave">Comp-Off Leave (Use OT Credit)</option>
                        </select>
                        <div id="otHelp" class="form-text text-primary d-none small">
                            <i class="fa fa-info-circle"></i> Use 'OT Claim' to bank a day. Use 'Comp-Off Leave' to spend it.
                        </div>
                    </div>

                    <!-- 2. Date Selection -->
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label">From Date</label>
                            <input type="date" name="from_date" class="form-control" required>
                        </div>
                        <div class="col-6" id="toDateGroup">
                            <label class="form-label">To Date</label>
                            <input type="date" name="to_date" class="form-control">
                        </div>
                    </div>

                    <!-- 3. Reason -->
                    <div class="mb-3 mt-3">
                        <label class="form-label">Reason / Details</label>
                        <textarea name="reason" class="form-control" rows="3" placeholder="e.g., Sick leave, Personal work, or OT worked on Sunday Project X..." required></textarea>
                    </div>

                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="submit_request" class="btn btn-primary px-4">Submit for Approval</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Script to handle UI changes -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    function toggleDateInputs() {
        var type = document.getElementById('reqType').value;
        var toDateGroup = document.getElementById('toDateGroup');
        var otHelp = document.getElementById('otHelp');

        // Show/Hide OT Help Text
        if (type === 'OT_Claim' || type === 'Comp_Off_Leave') {
            otHelp.classList.remove('d-none');
        } else {
            otHelp.classList.add('d-none');
        }

        // Hide "To Date" for single-day events like Permission or OT Earning
        if (type === 'Permission' || type === 'OT_Claim') {
            toDateGroup.style.display = 'none';
            // Remove 'required' from hidden input to prevent form error
            toDateGroup.querySelector('input').removeAttribute('required');
        } else {
            toDateGroup.style.display = 'block';
            toDateGroup.querySelector('input').setAttribute('required', 'required');
        }
    }
</script>