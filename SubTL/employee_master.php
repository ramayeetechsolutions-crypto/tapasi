<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require 'db.php';
if (session_status() === PHP_SESSION_NONE) { 
    session_start(); 
}
// Ensure department column exists in employee_master
$dept_col_check = $mysqli->query("SHOW COLUMNS FROM employee_master LIKE 'department'");
if ($dept_col_check && $dept_col_check->num_rows === 0) {
    $mysqli->query("ALTER TABLE employee_master ADD COLUMN department VARCHAR(50) NULL DEFAULT NULL");
}
$session_username  = $_SESSION['username'] ?? ($_SESSION['ename'] ?? '');
$session_uid       = $_SESSION['uid'] ?? 0;
$current_user_role = $_SESSION["role_name"] ?? '';

// Fetch the logged-in TL / Sub TL full details from database
$cur_user_query = "SELECT employee_id, employee_name, employee_username FROM employee_master WHERE employee_id = ? OR employee_username = ?";
$stmt_curr = $mysqli->prepare($cur_user_query);
$stmt_curr->bind_param("is", $session_uid, $session_username);
$stmt_curr->execute();
$current_emp = $stmt_curr->get_result()->fetch_assoc();
$stmt_curr->close();

$emp_fullname = $current_emp['employee_name'] ?? '';
$emp_username = $current_emp['employee_username'] ?? $session_username;

// // Only allow TL access
// if ($current_user_role !== "TL") {
//     header("Location: access_denied.php");
//     exit;
// }
// Only allow TL and Sub TL access
$allowed_roles = ["TL", "Sub TL"];

if (!in_array($current_user_role, $allowed_roles)) {
    echo "<h2>Access Denied</h2>";
    echo "<p>Your current role is: <strong>" . htmlspecialchars($current_user_role) . "</strong></p>";
    echo "<p>Only users with the <strong>TL</strong> or <strong>Sub TL</strong> role can access this page.</p>";
    exit;
}
// --- AJAX handlers ---
if (isset($_GET['ajax'])) {
    if ($_GET['ajax'] === 'team_leaves') {
        $res = $mysqli->query("SELECT employee_name FROM employee_master WHERE user_role_id=3 AND status='Active' ORDER BY employee_name");
        $names = [];
        while ($r = $res->fetch_assoc()) {
            $names[] = $r['employee_name'];
        }
        header('Content-Type: application/json');
        echo json_encode($names);
        exit;
    }
}

// Helpers
function h($s) { 
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); 
}

function redirect_with($params = []) {
    $base = 'employee_master.php';
    if (!empty($params)) $base .= '?' . http_build_query($params);
    header("Location: $base"); 
    exit;
}

function formatDate($d) {
    return (!empty($d) && $d != '0000-00-00') ? date('d-m-Y', strtotime($d)) : '—';
}

// Image upload function
function uploadImage($file, $field_name, $employee_id) {
    if ($file['error'] !== UPLOAD_ERR_OK) return '';
    
    $allowed_types = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif'];
    $max_size = 2 * 1024 * 1024;
    
    if (!in_array($file['type'], $allowed_types)) return '';
    if ($file['size'] > $max_size) return '';
    
    $upload_dir = 'uploads/employee_docs/';
    if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);
    
    $file_extension = pathinfo($file['name'], PATHINFO_EXTENSION);
    $filename = "emp_{$employee_id}_{$field_name}_" . time() . "." . $file_extension;
    $filepath = $upload_dir . $filename;
    
    if (move_uploaded_file($file['tmp_name'], $filepath)) return $filepath;
    return '';
}

$today = date('Y-m-d');

// --- POST handler ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $id     = (int)($_POST['employee_id'] ?? 0);
    
    // Handle TL verification
    if ($action === 'tl_verify' && $id > 0) {
        $check_stmt = $mysqli->prepare("SELECT emp_confirm, tl_confirm FROM employee_master WHERE employee_id = ?");
        $check_stmt->bind_param("i", $id);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result()->fetch_assoc();
        $check_stmt->close();
        
        if ($check_result && $check_result['emp_confirm'] == 1 && $check_result['tl_confirm'] == 0) {
            $update_stmt = $mysqli->prepare("UPDATE employee_master SET tl_confirm = 1, verified_by = ?, verified_at = NOW(), status = 'TL Verified' WHERE employee_id = ?");
            $update_stmt->bind_param("si", $emp_username, $id);
            
            if ($update_stmt->execute()) {
                redirect_with(['msg' => "Employee verified successfully", 'type' => 'success']);
            } else {
                redirect_with(['msg' => 'Error verifying employee: ' . $update_stmt->error, 'type' => 'danger']);
            }
            $update_stmt->close();
        } else {
            redirect_with(['msg' => 'Employee must be self-verified first or already TL verified', 'type' => 'danger']);
        }
        exit;
    }
    
    // Handle edit action (non-mandatory fields)
    if ($action === 'edit' && $id > 0) {
        // Check if employee is TL verified - cannot edit if verified
        $check_verify_stmt = $mysqli->prepare("SELECT tl_confirm FROM employee_master WHERE employee_id = ?");
        $check_verify_stmt->bind_param("i", $id);
        $check_verify_stmt->execute();
        $verify_result = $check_verify_stmt->get_result()->fetch_assoc();
        $check_verify_stmt->close();
        
        if ($verify_result && $verify_result['tl_confirm'] == 1) {
            redirect_with(['msg' => 'Cannot edit TL verified employee data', 'type' => 'danger']);
        }
        
        // Collect all fields (non-mandatory)
        $employee_name     = trim($_POST['employee_name'] ?? '');
        $employee_username = trim($_POST['employee_username'] ?? '');
        $email             = trim($_POST['email'] ?? '');
        $phone             = trim($_POST['phone'] ?? '');
        $date_of_birth     = trim($_POST['date_of_birth'] ?? '');
        $joining_date      = trim($_POST['joining_date'] ?? '');
        $pan_no            = trim($_POST['pan_no'] ?? '');
        $employee_name_pan = trim($_POST['employee_name_pan'] ?? '');
        $aadhar_no         = trim($_POST['aadhar_no'] ?? '');
        $esi_name          = trim($_POST['esi_name'] ?? '');
        $esi_no            = trim($_POST['esi_no'] ?? '');
        $epd_name          = trim($_POST['epd_name'] ?? '');
        $uan_no            = trim($_POST['uan_no'] ?? '');
        $member_id         = trim($_POST['member_id'] ?? '');
        $address           = trim($_POST['address'] ?? '');
        $referred_by       = trim($_POST['referred_by'] ?? '');
        $account_no        = trim($_POST['account_no'] ?? '');
        $ifsc_code         = trim($_POST['ifsc_code'] ?? '');
        
        // Team, Designation, Shift, Department
        $team_id        = (int)($_POST['team_id'] ?? 0);
        $designation_id = (int)($_POST['designation_id'] ?? 0);
        $shift          = trim($_POST['shift'] ?? 'General');
        
        // Process multiple selected processes
        if (isset($_POST['process'])) {
            $selected_processes = implode(",", $_POST['process']);  
        } else {
            $selected_processes = "";
        }
        $p1_arr = (isset($_POST['p1_process']) && is_array($_POST['p1_process'])) ? array_map('intval', $_POST['p1_process']) : [];
        $proc_arr = (isset($_POST['process']) && is_array($_POST['process'])) ? array_map('intval', $_POST['process']) : [];
        $p1_valid = array_values(array_intersect($p1_arr, $proc_arr));
        $selected_p1 = !empty($p1_valid) ? implode(',', array_map('strval', $p1_valid)) : '';
        $chk_p1_col = @$mysqli->query("SHOW COLUMNS FROM employee_master LIKE 'p1_process'");
        if ($chk_p1_col && $chk_p1_col->num_rows === 0) {
            @$mysqli->query("ALTER TABLE employee_master ADD COLUMN p1_process VARCHAR(255) NULL DEFAULT NULL AFTER process");
        }
        
        // Handle image uploads
        $aadhar_image_path = '';
        $pan_image_path = '';
        $image_updates = [];
        
        if (isset($_FILES['aadhar_image']) && $_FILES['aadhar_image']['error'] === UPLOAD_ERR_OK) {
            $aadhar_image_path = uploadImage($_FILES['aadhar_image'], 'aadhar', $id);
            if (!empty($aadhar_image_path)) {
                $image_updates['aadhar_image_path'] = $aadhar_image_path;
            }
        }
        
        if (isset($_FILES['pan_image']) && $_FILES['pan_image']['error'] === UPLOAD_ERR_OK) {
            $pan_image_path = uploadImage($_FILES['pan_image'], 'pan', $id);
            if (!empty($pan_image_path)) {
                $image_updates['pan_image_path'] = $pan_image_path;
            }
        }
        
        // Build the update query
        $update_fields = [];
        $update_params = [];
        $update_types = "";
        
        // Basic fields
        $update_fields[] = "employee_name = ?";
        $update_params[] = $employee_name;
        $update_types .= "s";
        
        $update_fields[] = "employee_username = ?";
        $update_params[] = $employee_username;
        $update_types .= "s";
        
        $update_fields[] = "email = ?";
        $update_params[] = $email;
        $update_types .= "s";
        
        $update_fields[] = "phone = ?";
        $update_params[] = $phone;
        $update_types .= "s";
        
        $update_fields[] = "date_of_birth = ?";
        $update_params[] = ($date_of_birth !== '') ? $date_of_birth : null;
        $update_types .= "s";
        
        $update_fields[] = "joining_date = ?";
        $update_params[] = ($joining_date !== '') ? $joining_date : null;
        $update_types .= "s";
        
        $update_fields[] = "process = ?";
        $update_params[] = $selected_processes;
        $update_types .= "s";

        $update_fields[] = "p1_process = ?";
        $update_params[] = $selected_p1;
        $update_types .= "s";
        
        $update_fields[] = "pan_no = ?";
        $update_params[] = $pan_no;
        $update_types .= "s";
        
        $update_fields[] = "employee_name_pan = ?";
        $update_params[] = $employee_name_pan;
        $update_types .= "s";
        
        $update_fields[] = "aadhar_no = ?";
        $update_params[] = $aadhar_no;
        $update_types .= "s";
        
        $update_fields[] = "esi_name = ?";
        $update_params[] = $esi_name;
        $update_types .= "s";
        
        $update_fields[] = "esi_no = ?";
        $update_params[] = $esi_no;
        $update_types .= "s";
        
        $update_fields[] = "epd_name = ?";
        $update_params[] = $epd_name;
        $update_types .= "s";
        
        $update_fields[] = "uan_no = ?";
        $update_params[] = $uan_no;
        $update_types .= "s";
        
        $update_fields[] = "member_id = ?";
        $update_params[] = $member_id;
        $update_types .= "s";
        
        $update_fields[] = "address = ?";
        $update_params[] = $address;
        $update_types .= "s";
        
        $update_fields[] = "referred_by = ?";
        $update_params[] = $referred_by;
        $update_types .= "s";
        
        $update_fields[] = "account_no = ?";
        $update_params[] = $account_no;
        $update_types .= "s";
        
        $update_fields[] = "ifsc_code = ?";
        $update_params[] = $ifsc_code;
        $update_types .= "s";
        
        $update_fields[] = "team_id = ?";
        $update_params[] = $team_id;
        $update_types .= "i";
        
        $update_fields[] = "designation_id = ?";
        $update_params[] = $designation_id;
        $update_types .= "i";
        
        $update_fields[] = "shift = ?";
        $update_params[] = $shift;
        $update_types .= "s";
        
        // Add image fields if they were uploaded
        foreach ($image_updates as $field => $value) {
            $update_fields[] = "$field = ?";
            $update_params[] = $value;
            $update_types .= "s";
        }
        
        $update_params[] = $id;
        $update_types .= "i";
        
        $sql = "UPDATE employee_master SET " . implode(", ", $update_fields) . " WHERE employee_id = ?";
        
        $stmt = $mysqli->prepare($sql);
        if (!$stmt) {
            redirect_with(['msg' => 'Prepare failed: ' . $mysqli->error, 'type' => 'danger']);
        }
        
        $stmt->bind_param($update_types, ...$update_params);
        
        if ($stmt->execute()) {
            redirect_with(['msg' => "Employee '{$employee_name}' updated successfully", 'type' => 'info']);
        } else {
            redirect_with(['msg' => 'Error updating employee: ' . $stmt->error, 'type' => 'danger']);
        }
        $stmt->close();
        exit;
    }
    
    // Handle Delete action
    if ($action === 'delete' && $id > 0) {
        $del_stmt = $mysqli->prepare("DELETE FROM employee_master WHERE employee_id = ?");
        $del_stmt->bind_param("i", $id);
        if ($del_stmt->execute()) {
            redirect_with(['msg' => 'Employee deleted successfully', 'type' => 'success']);
        } else {
            redirect_with(['msg' => 'Error deleting employee: ' . $del_stmt->error, 'type' => 'danger']);
        }
        $del_stmt->close();
        exit;
    }
}

// --- MODE ---
$mode = $_GET['mode'] ?? 'view';
$editRow = null;
if ($mode === 'edit') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id > 0) {
        $stmt = $mysqli->prepare("SELECT * FROM employee_master WHERE employee_id=?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $editRow = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        
        // Check if editing is allowed (not TL verified)
        if ($editRow && $editRow['tl_confirm'] == 1) {
            redirect_with(['msg' => 'Cannot edit TL verified employee data', 'type' => 'danger']);
        }
    } else {
        $mode = 'view';
    }
}

// Filters
$q = trim($_GET['q'] ?? '');
$fstatus = $_GET['status'] ?? '';
$sort = $_GET['sort'] ?? 'employee_username';
$dir = strtolower($_GET['dir'] ?? 'asc');
$sortable = ['employee_id','employee_name','employee_username','date_of_birth','joining_date','process','status'];
if (!in_array($sort,$sortable,true)) $sort='employee_username';
$dir = ($dir=='desc') ? 'desc' : 'asc';

// Get logged-in user's full name to match reporting_manager field accurately
$emp_name_query = "SELECT employee_name FROM employee_master WHERE employee_username = ?";
$stmt_name = $mysqli->prepare($emp_name_query);
$stmt_name->bind_param("s", $emp_username);
$stmt_name->execute();
$res_name = $stmt_name->get_result()->fetch_assoc();
$emp_fullname = $res_name['employee_name'] ?? $emp_username;
$stmt_name->close();

// TL / Sub TL can see team members reporting to their full name OR their username + UQ & CE teams
$sql = "SELECT 
    e.*,
    r.role_name,
    t.team_name,
    d.designation_name
FROM 
    employee_master e
LEFT JOIN 
    user_role_master r ON e.user_role_id = r.role_id 
LEFT JOIN 
    team_master t ON e.team_id = t.team_id 
LEFT JOIN 
    designation_master d ON e.designation_id = d.designation_id 
WHERE 
    (
        e.reporting_manager = '" . $mysqli->real_escape_string($emp_fullname) . "' 
        OR e.reporting_manager = '" . $mysqli->real_escape_string($emp_username) . "' 
        OR e.employee_username = '" . $mysqli->real_escape_string($emp_username) . "'
                    OR t.team_name LIKE '%UQ%'
                    OR e.team_id LIKE '%UQ%'
                    OR e.process LIKE '%UQ%'
                    OR EXISTS (
                        SELECT 1 FROM process_master pm 
                        WHERE FIND_IN_SET(pm.process_id, e.process) 
                        AND pm.process_name LIKE '%UQ%'
                    )
                )";

        
$cond=[];$params=[];$types='';

if ($q) { 
    $cond[] = "(e.employee_name LIKE ? OR e.employee_username LIKE ?)"; 
    $tval="%$q%"; 
    $params=array_merge($params,[$tval,$tval]); 
    $types.='ss'; 
}
if ($fstatus==='Active'||$fstatus==='Inactive'){ 
    $cond[] = "e.status=?"; 
    $params[]=$fstatus; 
    $types.='s'; 
}

if ($cond) {
    $sql .= " AND " . implode(" AND ", $cond);
}

$sql .= " ORDER BY $sort $dir";

if ($types) { 
    $stmt=$mysqli->prepare($sql); 
    $stmt->bind_param($types,...$params); 
    $stmt->execute(); 
    $rows=$stmt->get_result(); 
    $stmt->close(); 
} else { 
    $rows=$mysqli->query($sql); 
}

// Get all data for dropdowns
$teams = $mysqli->query("SELECT team_id, team_name FROM team_master WHERE status='Active' ORDER BY team_name");
$designations = $mysqli->query("SELECT designation_id, designation_name FROM designation_master WHERE status='Active' ORDER BY designation_name");
$processes = $mysqli->query("SELECT process_id, process_name FROM process_master WHERE status='Active' ORDER BY process_id");
$processes1 = $mysqli->query("SELECT process_id, process_name FROM process_master WHERE status='Active' ORDER BY process_id");

$pageTitle = "Employee Profile";
require 'header.php';
?>

<style>
    body {
        background-color: var(--light, #f5f7fa);
    }
    .main-content {
        margin-top: 0 !important;
        padding: 10px 4% !important;
        transition: all 0.3s ease;
    }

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
    
    .page-title-container h1 {
        margin: 0;
        font-size: 1.85rem;
        font-weight: 700;
        color: white;
        display: flex;
        align-items: center;
        gap: 12px;
    }

    /* Header Action Button (Add Employee / Back to List) */
    .btn-header-action {
        background-color: #ffffff !important;
        color: #212529 !important;
        border: 1px solid #ced4da !important;
        font-weight: 600 !important;
        padding: 8px 18px !important;
        border-radius: 8px !important;
        text-decoration: none !important;
        display: inline-flex !important;
        align-items: center !important;
        font-size: 14px !important;
        box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1) !important;
        transition: all 0.2s ease;
        cursor: pointer;
    }
    
    .btn-header-action,
    .btn-header-action span,
    .btn-header-action i {
        color: #212529 !important;
    }

    .btn-header-action:hover {
        background-color: #f8f9fa !important;
        color: #0d6efd !important;
        transform: translateY(-1px);
    }

    .btn-header-action:hover span,
    .btn-header-action:hover i {
        color: #0d6efd !important;
    }
        box-shadow: 0 3px 6px rgba(0, 0, 0, 0.12) !important;
    }
    
    .btn-header-action i {
        color: #0d6efd !important;
        margin-right: 6px !important;
    }
    .btn-header-action span {
        color: #212529 !important;
        font-weight: 600 !important;
    }

    /* Table Styling & Sticky Header */
    .table {
        border-collapse: separate;
        border-spacing: 0;
    }
    .table thead th {
        position: sticky;
        top: 70px;
        z-index: 900;
        background-color: var(--ash, #6c757d) !important;
        color: white !important;
        border: 1px solid #6c757d !important;
        font-weight: 700;
        font-size: 13px;
        letter-spacing: 0.5px;
        padding: 12px 14px;
        text-transform: uppercase;
        box-shadow: 0 2px 5px rgba(0, 0, 0, 0.15);
        white-space: nowrap;
    }
    .table thead tr th:first-child {
        border-top-left-radius: 8px;
    }
    .table thead tr th:last-child {
        border-top-right-radius: 8px;
    }
    .table tbody td {
        font-size: 13.5px;
        padding: 12px 14px;
        vertical-align: middle;
        color: #333333;
        background-color: #ffffff;
    }
    .table-container {
        overflow: visible;
    }

    .verification-badge { font-size: 0.75em; }
    .btn-verify { font-size: 0.8rem; padding: 2px 8px; }
    .image-preview { max-width: 80px; max-height: 60px; cursor: pointer; border: 1px solid #ddd; border-radius: 3px; }
    .image-preview:hover { border-color: #007bff; }
    .image-modal { display: none; position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.9); }
    .modal-content { margin: auto; display: block; width: 80%; max-width: 700px; max-height: 80%; margin-top: 5%; }
    .close-modal { position: absolute; top: 15px; right: 35px; color: #f1f1f1; font-size: 40px; font-weight: bold; cursor: pointer; }
    .section-title { font-weight: 600; color: #495057; margin-bottom: 10px; padding-bottom: 5px; border-bottom: 1px solid #dee2e6; }
    .additional-fields-section { background-color: #f8f9fa; padding: 15px; border-radius: 5px; margin-top: 10px; }
</style>

<main class="main-content" style="padding-top: 0 !important; margin-top: 0 !important;">
    <div class="container-fluid p-0">
        <?php if (isset($_GET['msg'])): ?>
        <div class="alert alert-<?= h($_GET['type'] ?? 'info') ?> alert-dismissible fade show border-0 shadow-sm">
            <?= h($_GET['msg']) ?>
            <button class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>

        <?php if ($mode === 'edit'): ?>
        
        <!-- Edit Form Header Banner -->
        <div class="mx-auto" style="max-width:1200px;">
        <div class="page-title-container" style="background-color: #6c757d !important; background: #6c757d !important; color: #ffffff !important; padding: 12px 20px !important; border-radius: 12px !important; margin-top: 0 !important; margin-bottom: 20px !important; display: flex !important; justify-content: space-between !important; align-items: center !important;">
            <div>
                <h1 class="mb-0" style="color: #ffffff !important; font-size: 1.25rem !important; margin: 0 !important;">
                    <i class="fas fa-user-edit me-2" style="color: #ffffff !important;"></i>Edit Employee: <?= h($editRow['employee_name'] ?? '') ?>
                </h1>
            </div>
            <div>
                <a href="employee_master.php" class="btn btn-header-action" style="color: #212529 !important; background-color: #ffffff !important;">
                    <i class="fas fa-arrow-left" style="color: #212529 !important;"></i>
                    <span style="color: #212529 !important;">Back to List</span>
                </a>
            </div>
        </div>

        <div class="card p-4">
            <form method="post" class="row g-3" enctype="multipart/form-data">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="employee_id" value="<?= $editRow['employee_id'] ?>">

                <!-- Basic Information -->
                <div class="col-md-6">
                    <label class="form-label">Employee ID</label>
                    <input type="text" name="employee_username" class="form-control" value="<?= h($editRow['employee_username'] ?? '') ?>">
                </div>

                <div class="col-md-6">
                    <label class="form-label">Employee Name</label>
                    <input type="text" name="employee_name" class="form-control" value="<?= h($editRow['employee_name'] ?? '') ?>">
                </div>

                <div class="col-md-6">
                    <label class="form-label">Email</label>
                    <input type="email" name="email" class="form-control" value="<?= h($editRow['email'] ?? '') ?>">
                </div>

                <div class="col-md-6">
                    <label class="form-label">Phone</label>
                    <input type="text" name="phone" class="form-control" value="<?= h($editRow['phone'] ?? '') ?>">
                </div>

                <div class="col-md-6">
                    <label class="form-label">Date of Birth</label>
                    <input type="date" name="date_of_birth" class="form-control" value="<?= h($editRow['date_of_birth'] ?? '') ?>">
                </div>

                <div class="col-md-6">
                    <label class="form-label">Joining Date</label>
                    <input type="date" name="joining_date" class="form-control" value="<?= h($editRow['joining_date'] ?? $today) ?>">
                </div>

                <div class="col-md-3">
                    <label class="form-label">Team</label>
                    <select name="team_id" class="form-select">
                        <option value="">Select Team</option>
                        <?php if ($teams): 
                            $teams->data_seek(0); 
                            while($r=$teams->fetch_assoc()): 
                                $selected = ((int)($editRow['team_id'] ?? 0) === (int)$r['team_id']) ? 'selected' : ''; 
                        ?>
                            <option value="<?= $r['team_id'] ?>" <?= $selected ?>><?= h($r['team_name']) ?></option>
                        <?php endwhile; endif; ?>
                    </select>
                </div>

                <div class="col-md-3">
                    <label class="form-label">Designation</label>
                    <select name="designation_id" class="form-select">
                        <option value="">Select Designation</option>
                        <?php if ($designations): 
                            $designations->data_seek(0); 
                            while($r=$designations->fetch_assoc()): 
                                $selected = ((int)($editRow['designation_id'] ?? 0) === (int)$r['designation_id']) ? 'selected' : ''; 
                        ?>
                            <option value="<?= $r['designation_id'] ?>" <?= $selected ?>><?= h($r['designation_name']) ?></option>
                        <?php endwhile; endif; ?>
                    </select>
                </div>

                <div class="col-md-3">
                    <label class="form-label">Shift</label>
                    <select name="shift" class="form-select">
                        <option value="General" <?= ($editRow['shift'] ?? 'General') === 'General' ? 'selected' : '' ?>>General</option>
                        <option value="WFH" <?= ($editRow['shift'] ?? '') === 'WFH' ? 'selected' : '' ?>>WFH</option>
                    </select>
                </div>

                
               <!-- Processes Section -->
                <div class="col-12">
                    <div class="section-title d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <span>Process Assignment</span>
                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle fw-normal" style="font-size: 11px;">
                            <strong>Primary Priority (P1) Process:</strong> Click pill next to an enabled process to set <strong>P1</strong>; other enabled processes count as <strong>P2</strong>
                        </span>
                    </div>
                    <div class="row">
                        <?php
                        $chk_p1_col2 = @$mysqli->query("SHOW COLUMNS FROM employee_master LIKE 'p1_process'");
                        if ($chk_p1_col2 && $chk_p1_col2->num_rows === 0) {
                            @$mysqli->query("ALTER TABLE employee_master ADD COLUMN p1_process VARCHAR(255) NULL DEFAULT NULL AFTER process");
                        }
                        foreach (['TEMPLATE', 'REF/QC', 'REF Assignment', 'Table Assignment', 'FM Assignment', 'Content Assignment', 'CE Assignment', 'FQA Assignment', 'LE Assignment', 'LE FQA', 'Download', 'Word Process', 'Images Process', 'Table Process', 'IDML', 'Paginator', 'TS QC', 'Internal Crx. 1', 'QC Crx. Chk', 'Internal Crx. 2'] as $ensure_proc) {
                            $esc_ep = $mysqli->real_escape_string($ensure_proc);
                            $chk_ep = $mysqli->query("SELECT 1 FROM process_master WHERE UPPER(TRIM(process_name)) = UPPER('$esc_ep') LIMIT 1");
                            if ($chk_ep && $chk_ep->num_rows === 0) {
                                $mysqli->query("INSERT INTO process_master (process_name, status) VALUES ('$esc_ep', 'Active')");
                            }
                        }
                        // Fetch all processes
                        $processes = $mysqli->query("SELECT process_id, process_name FROM process_master WHERE status='Active' ORDER BY process_id");
                        $saved = [];
                        if (!empty($editRow['process'])) {
                            $saved = array_map('intval', explode(",", $editRow['process'])); 
                        }
                        $saved_p1 = [];
                        if (!empty($editRow['p1_process'])) {
                            $saved_p1 = array_map('intval', explode(",", $editRow['p1_process']));
                        }

                        // Buckets
                        $ce = $wk_ce = $wk_ts = $pag = $others = [];
                        $wk_ce_names = ['REF Assignment', 'Table Assignment', 'FM Assignment', 'Content Assignment', 'CE Assignment', 'FQA Assignment', 'LE Assignment', 'LE FQA'];
                        $wk_ts_names = ['Download', 'Word Process', 'Images Process', 'Table Process', 'IDML', 'Paginator', 'TS QC', 'Internal Crx. 1', 'QC Crx. Chk', 'Internal Crx. 2'];
                        while ($row = $processes->fetch_assoc()) {
                            $name = $row['process_name'];
                            if (in_array(trim($name), $wk_ce_names, true)) {
                                $wk_ce[] = $row;
                            } elseif (in_array(trim($name), $wk_ts_names, true)) {
                                $wk_ts[] = $row;
                            } elseif ($name === "CE" || str_ends_with($name, "-CE") || $name === "LE" || $name === "Sub TL" || strtoupper(trim($name)) === "REF/QC") {
                                $ce[] = $row;
                            } elseif ($name === "PAG" || str_ends_with($name, "-PAG") || $name === "QC" || $name === "TAB/IMG" || $name === "PRE-PAG" || $name === "AP" || $name === "AP_CRX" || $name === "CE-REF" || strcasecmp($name, "TEMPLATE") === 0) {
                                $pag[] = $row;
                            } else {
                                $others[] = $row;
                            }
                        }

                        // Helper to render group
                        function renderGroup($groupName, $items, $saved, $saved_p1 = []) {
                            echo "<div class='mb-2'><h6 class='mb-1'><b>$groupName</b></h6>";
                            echo "<div class='row'>";
                            foreach ($items as $index => $row) {
                                $process_id = (int)$row['process_id'];
                                $is_on = in_array($process_id, $saved, true);
                                $is_p1 = $is_on && in_array($process_id, $saved_p1, true);
                                $checked = $is_on ? 'checked' : '';
                                $p1_checked = $is_p1 ? 'checked' : '';
                                $pill_cls = $is_p1 ? 'bg-primary text-white border-primary' : 'bg-danger text-white border-danger';
                                $pill_txt = $is_p1 ? 'P1' : 'P2';
                                $pill_vis = $is_on ? '' : 'd-none';
                                echo '<div class="col-md-3 mb-2 d-flex align-items-center justify-content-between gap-1">
                                        <div class="form-check form-switch mb-0">
                                            <input type="checkbox" class="form-check-input" 
                                                   name="process[]" 
                                                   value="'.$row['process_id'].'" '.$checked.' 
                                                   id="process_'.$row['process_id'].'"
                                                   role="switch"
                                                   onchange="toggleP1PillVisibility(this, '.$row['process_id'].')">
                                            <label class="form-check-label" for="process_'.$row['process_id'].'">
                                                '.htmlspecialchars($row['process_name']).'
                                            </label>
                                        </div>
                                        <label class="mb-0 '.$pill_vis.'" id="p1_wrap_'.$row['process_id'].'" style="cursor:pointer;" title="Click to toggle P1 / P2 priority">
                                            <input type="checkbox" class="d-none p1-chk-input" name="p1_process[]" value="'.$row['process_id'].'" id="p1_chk_'.$row['process_id'].'" '.$p1_checked.' onchange="syncP1PillStyle('.$row['process_id'].')">
                                            <span class="badge border '.$pill_cls.'" id="p1_badge_'.$row['process_id'].'" style="font-size:10px; min-width:26px;">'.$pill_txt.'</span>
                                        </label>
                                      </div>';
                                if (($index + 1) % 4 == 0 && $index + 1 < count($items)) {
                                    echo '</div><div class="row">';
                                }
                            }
                            echo "</div></div><hr class='my-1'>";
                        }

                        renderGroup("CE Processes", $ce, $saved, $saved_p1);
                        if (!empty($wk_ce)) {
                            renderGroup("WK-CE Processes", $wk_ce, $saved, $saved_p1);
                        }
                        if (!empty($wk_ts)) {
                            renderGroup("WK-TS Processes", $wk_ts, $saved, $saved_p1);
                        }
                        renderGroup("PAG Processes", $pag, $saved, $saved_p1);
                        renderGroup("XML Processes", $others, $saved, $saved_p1);
                        ?>
                        <script>
                        function toggleP1PillVisibility(sw, pid) {
                            var wrap = document.getElementById('p1_wrap_' + pid);
                            var p1Chk = document.getElementById('p1_chk_' + pid);
                            if (!wrap) return;
                            if (sw.checked) {
                                wrap.classList.remove('d-none');
                            } else {
                                wrap.classList.add('d-none');
                                if (p1Chk) {
                                    p1Chk.checked = false;
                                    syncP1PillStyle(pid);
                                }
                            }
                        }
                        function syncP1PillStyle(pid) {
                            var p1Chk = document.getElementById('p1_chk_' + pid);
                            var badge = document.getElementById('p1_badge_' + pid);
                            if (!p1Chk || !badge) return;
                            if (p1Chk.checked) {
                                document.querySelectorAll('.p1-chk-input').forEach(function(other) {
                                    if (other.id !== 'p1_chk_' + pid && other.checked) {
                                        other.checked = false;
                                        var ob = document.getElementById('p1_badge_' + other.value);
                                        if (ob) {
                                            ob.textContent = 'P2';
                                            ob.className = 'badge border bg-danger text-white border-danger';
                                        }
                                    }
                                });
                                badge.textContent = 'P1';
                                badge.className = 'badge border bg-primary text-white border-primary';
                            } else {
                                badge.textContent = 'P2';
                                badge.className = 'badge border bg-danger text-white border-danger';
                            }
                        }
                        </script>
                    </div>
                </div>

                <div class="col-12 mt-3 d-flex justify-content-end gap-2">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save me-1"></i> Update Employee
                    </button>
                    <a href="employee_master.php" class="btn btn-secondary">Cancel</a>
                </div>
            </form>
        </div>

        </div>

        <?php else: ?>

        <!-- View Mode Header Banner (Ash matching Navbar) -->
        <div class="page-title-container" style="background-color: #6c757d !important; background: #6c757d !important; color: #ffffff !important; padding: 12px 20px !important; border-radius: 12px !important; margin-top: 0 !important; margin-bottom: 20px !important; display: flex !important; justify-content: space-between !important; align-items: center !important;">
            <div>
                <h1 class="mb-0" style="color: #ffffff !important; font-size: 1.25rem !important; margin: 0 !important;">
                    <i class="fas fa-users me-2" style="color: #ffffff !important;"></i>Employee Profile
                </h1>
            </div>
            <div>
                <a href="employee_add.php" class="btn btn-success btn-header-action text-white">
                    <i class="fas fa-plus-circle text-white"></i>
                    <span class="text-white">Add Employee</span>
                </a>
            </div>
        </div>
        <!-- Search and Filter -->
        <div class="card mb-4">
            <div class="card-body">
                <form method="get" class="row g-2 align-items-center">
                    <div class="col-md">
                        <input type="text" name="q" class="form-control form-control-sm" 
                               placeholder="Search by name or ID..." value="<?= h($q) ?>">
                    </div>
                    <div class="col-md-2">
                        <select name="status" class="form-select form-select-sm">
                            <option value="">All Status</option>
                            <option value="Active" <?= $fstatus==='Active'?'selected':'' ?>>Active</option>
                            <option value="Inactive" <?= $fstatus==='Inactive'?'selected':'' ?>>Inactive</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <select name="sort" class="form-select form-select-sm">
                            <?php foreach($sortable as $col): 
                                $sel = $col==$sort ? 'selected' : ''; 
                                $display = ucwords(str_replace('_',' ',$col)); 
                            ?>
                                <option value="<?= $col ?>" <?= $sel ?>><?= $display ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <!-- <div class="col-md-2">
                        <select name="dir" class="form-select form-select-sm">
                            <option value="asc" <?= $dir=='asc'?'selected':'' ?>>Asc</option>
                            <option value="desc" <?= $dir=='desc'?'selected':'' ?>>Desc</option>
                        </select>
                    </div> -->
                    <div class="col-md-auto d-flex gap-2">
                        <button type="submit" class="btn btn-primary btn-sm text-nowrap">
                            <i class="fas fa-filter me-1"></i> Apply Filters
                        </button>
                        <a href="employee_master.php" class="btn btn-outline-secondary btn-sm text-nowrap">
                            <i class="fas fa-undo me-1"></i> Reset
                        </a>
                    </div>
                </form>
            </div>
        </div>

        <!-- Employees Table -->
        <div class="card border-0 shadow-sm rounded-3 mb-4" style="overflow: visible;">
            <div class="card-body p-0" style="overflow: visible;">
                <div class="table-container" style="overflow: visible;">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th width="50">S.No
                                    <a href="?<?= http_build_query(array_merge($_GET, ['sort' => 'employee_id', 'dir' => $sort == 'employee_id' && $dir == 'asc' ? 'desc' : 'asc'])) ?>" class="text-white">
                                        <i class="fas fa-sort<?= $sort == 'employee_id' ? ($dir == 'asc' ? '-up' : '-down') : '' ?>"></i>
                                    </a>
                                </th>
                                <th>ID
                                    <a href="?<?= http_build_query(array_merge($_GET, ['sort' => 'employee_username', 'dir' => $sort == 'employee_username' && $dir == 'asc' ? 'desc' : 'asc'])) ?>" class="text-white">
                                        <i class="fas fa-sort<?= $sort == 'employee_username' ? ($dir == 'asc' ? '-up' : '-down') : '' ?>"></i>
                                    </a>
                                </th>
                                <th>Name</th>
                                <th>DOB</th>
                                <th>DOJ</th>
                                <th>Team</th>
                                <th>Designation</th>
                                <th>Process</th>
                                <th width="80">Emp Verified</th>
                                <th width="100">TL Verified</th>
                                <th width="100">Status</th>
                                <th width="80" class="text-center">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($rows && $rows->num_rows > 0): ?>
                                <?php $serial_number = 1; ?>
                                <?php while($r = $rows->fetch_assoc()): 
                                    $process_name = "";
                                    $process_ids = !empty($r['process']) ? explode(",", $r['process']) : [];
                                    if (!empty($process_ids)) {
                                        $names = [];
                                        foreach ($process_ids as $pid) {
                                            $pid = (int)$pid;
                                            if ($pid > 0) {
                                                $stmt_p = $mysqli->prepare("SELECT process_name FROM process_master WHERE process_id = ?");
                                                $stmt_p->bind_param("i", $pid);
                                                $stmt_p->execute();
                                                $p = $stmt_p->get_result()->fetch_assoc();
                                                $stmt_p->close();
                                                
                                                if ($p) $names[] = $p['process_name'];
                                            }
                                        }
                                        $process_name = implode(", ", $names);
                                    }
                                ?>
                                <tr>
                                    <td class="fw-bold"><?= $serial_number ?></td>
                                    <td><?= h($r['employee_username']) ?></td>
                                    <td><?= h($r['employee_name']) ?></td>
                                    <td><?= formatDate($r['date_of_birth']) ?></td>
                                    <td><?= formatDate($r['joining_date']) ?></td>
                                    <td><?= h($r['team_name'] ?: '—') ?></td>
                                    <td><?= h($r['designation_name'] ?: '—') ?></td>
                                    <td><?= h($process_name) ?: '—' ?></td>
                                    
                                    <!-- Employee Verification Status -->
                                    <td class="text-center">
                                        <?php if ($r['emp_confirm'] == 1): ?>
                                            <span class="badge bg-success verification-badge">Yes</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary verification-badge">No</span>
                                        <?php endif; ?>
                                    </td>
                                    
                                    <!-- TL Verification Status -->
                                    <td class="text-center">
                                        <?php if ($r['tl_confirm'] == 1): ?>
                                            <span class="badge bg-success verification-badge">Yes</span>
                                            <?php if ($r['verified_by']): ?>
                                                <small class="d-block text-muted">By: <?= h($r['verified_by']) ?></small>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="badge bg-secondary verification-badge">No</span>
                                            <?php if ($r['emp_confirm'] == 1): ?>
                                                <form method="post" style="display:inline">
                                                    <input type="hidden" name="action" value="tl_verify">
                                                    <input type="hidden" name="employee_id" value="<?= $r['employee_id'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-warning btn-verify" 
                                                            onclick="return confirm('Confirm TL verification for <?= h($r['employee_name']) ?>? This will lock the employee data.')">
                                                        <i class="fas fa-check-circle me-1"></i>Verify
                                                    </button>
                                                </form>
                                            <?php else: ?>
                                                <small class="d-block text-muted">Waiting for emp verification</small>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </td>
                                    
                                    <!-- Status -->
                                    <td>
                                        <?php if ($r['tl_confirm'] == 1): ?>
                                            <span class="badge bg-info">TL Verified</span>
                                        <?php else: ?>
                                            <span class="badge <?= $r['status']=='Active'?'bg-success':'bg-secondary' ?>">
                                                <?= h($r['status']) ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    
                                    <!-- Actions -->
                                    <td class="text-center">
                                        <div class="d-flex justify-content-center gap-1">
                                            <a href="employee_master.php?mode=edit&id=<?= $r['employee_id'] ?>" 
                                               class="btn btn-sm btn-warning" title="Edit Employee">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            <form method="post" style="display:inline;" onsubmit="return confirm('Are you sure you want to delete this employee?');">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="employee_id" value="<?= $r['employee_id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-danger" title="Delete Employee">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                                <?php $serial_number++; endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="14" class="text-center py-5">
                                        <div class="text-muted">
                                            <i class="fas fa-users fa-3x mb-3"></i>
                                            <h5>No team members found</h5>
                                            <p class="mb-0">No employees are assigned to your team.</p>
                                        </div>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <?php endif; ?>

        <!-- Image Modal -->
        <div id="imageModal" class="image-modal">
            <span class="close-modal" onclick="closeModal()">&times;</span>
            <img class="modal-content" id="modalImage">
        </div>
    </div>
</main>

    <script>
    // Image viewing functions
    function viewImage(src) {
        const modal = document.getElementById('imageModal');
        const modalImg = document.getElementById('modalImage');
        modal.style.display = "block";
        modalImg.src = src;
    }

    function closeModal() {
        document.getElementById('imageModal').style.display = "none";
    }

    // Close modal when clicking outside the image
    window.onclick = function(event) {
        const modal = document.getElementById('imageModal');
        if (event.target === modal) {
            closeModal();
        }
    }
    
    // Auto-dismiss alerts after 5 seconds
    setTimeout(() => {
        const alerts = document.querySelectorAll('.alert');
        alerts.forEach(alert => {
            const bsAlert = new bootstrap.Alert(alert);
            bsAlert.close();
        });
    }, 5000);
    </script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>