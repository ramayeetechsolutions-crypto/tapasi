<?php
// -------------------------------------------------------------
// FILE: employee_import.php
// PURPOSE: Robust Import using Dynamic Header Mapping
// -------------------------------------------------------------

// 1. ENABLE ERROR REPORTING
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// 2. CONNECT TO DATABASE
$db_paths = ['db.php', '../db.php'];
$db_connected = false;
foreach ($db_paths as $path) {
    if (file_exists($path)) {
        require $path;
        $db_connected = true;
        break;
    }
}
require_once __DIR__ . '/../includes/master_excel_helper.php';
if (isset($_GET['export_excel']) && isset($mysqli) && $mysqli instanceof mysqli) {
    $rows = [];
    $res = $mysqli->query("
        SELECT em.employee_username, em.employee_name, em.email, em.phone, em.gender, em.date_of_birth,
               em.joining_date, em.marriage_date, tm.team_name, dm.designation_name, em.reporting_manager, em.status
        FROM employee_master em
        LEFT JOIN team_master tm ON em.team_id = tm.team_id
        LEFT JOIN designation_master dm ON em.designation_id = dm.designation_id
        ORDER BY em.display_order ASC, em.employee_id ASC
    ");
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $rows[] = [
                $r['employee_username'], $r['employee_name'], $r['email'], $r['phone'], $r['gender'],
                $r['date_of_birth'], $r['joining_date'], $r['marriage_date'], $r['team_name'] ?? '',
                $r['designation_name'] ?? '', $r['reporting_manager'], $r['status']
            ];
        }
    }
    tapasi_output_excel_xls('employee_master_' . date('Ymd') . '.xls', ['Username', 'Employee Name', 'Email', 'Phone', 'Gender', 'DOB', 'Joining Date', 'Marriage Date', 'Team', 'Designation', 'Reporting Manager', 'Status'], $rows);
}
if (!$db_connected) {
    die("<div style='margin-top:100px; color:red; text-align:center;'>CRITICAL ERROR: db.php not found.</div>");
}

if (session_status() === PHP_SESSION_NONE) { session_start(); }

// 3. INCLUDE HEADER
$header_paths = ['header.php', '../header.php'];
foreach ($header_paths as $path) {
    if (file_exists($path)) {
        include $path;
        break;
    }
}

// -------------------------------------------------------------
// 4. LOAD EXCEL LIBRARY
// -------------------------------------------------------------
$possible_paths = [
    '../simplexlsx-master/src/SimpleXLSX.php',
    '../../simplexlsx-master/src/SimpleXLSX.php',
    $_SERVER['DOCUMENT_ROOT'] . '/tapasi/simplexlsx-master/src/SimpleXLSX.php',
    'SimpleXLSX.php'
];

$libPath = "";
$libraryLoaded = false;
foreach ($possible_paths as $path) {
    if (file_exists($path)) {
        $libPath = $path;
        break;
    }
}

if ($libPath != "") {
    require_once $libPath;
    if (class_exists('Shuchkin\SimpleXLSX')) {
        $libraryLoaded = true;
    }
}

// -------------------------------------------------------------
// 5. DYNAMIC IMPORT LOGIC
// -------------------------------------------------------------
$msg = "";
$msg_type = "";

if (isset($_POST['import_btn'])) {

    if (!$libraryLoaded) {
        $msg = "Error: Excel Library missing.";
        $msg_type = "danger";
    } elseif (isset($_FILES['import_file']) && $_FILES['import_file']['error'] === 0) {
        
        $fileName = $_FILES['import_file']['tmp_name'];
        
        try {
            if ($xlsx = Shuchkin\SimpleXLSX::parse($fileName)) {
                
                $rows = $xlsx->rows();
                $count = 0;
                $errors = 0;
                $last_error = "";

                // STEP A: GET HEADERS FROM ROW 0
                // We convert headers to lowercase to match easily
                $headers = array_map('strtolower', $rows[0]);
                $headerMap = array_flip($headers); 
                // $headerMap['bank_name'] will now give us the correct column number (e.g., 56)

                // Helper Function to get data by Column Name
                $getData = function($row, $colName) use ($headerMap) {
                    $colName = strtolower($colName);
                    if (isset($headerMap[$colName])) {
                        $index = $headerMap[$colName];
                        return isset($row[$index]) ? trim($row[$index]) : "";
                    }
                    return ""; // Column not found in Excel
                };

                // STEP B: LOOP DATA
                foreach ($rows as $index => $r) {
                    if ($index === 0) continue; // Skip Header

                    // 1. EXTRACT DATA USING COLUMN NAMES (Matches your Database/Excel Headers)
                    // Note: These names inside quotes must match your EXCEL HEADER ROW exactly
                    $emp_username = $getData($r, 'employee_username'); 
                    $emp_name     = $getData($r, 'employee_name'); 
                    $email        = $getData($r, 'email');
                    $phone        = $getData($r, 'phone');
                    $sec_phone    = $getData($r, 'secondary_phone');
                    $gender       = $getData($r, 'gender');
                    $dob          = $getData($r, 'date_of_birth'); 
                    $joining_date = $getData($r, 'joining_date'); 
                    
                    // Work Details
                    $designation  = $getData($r, 'designation_id'); // If excel has text, you might need logic to convert to ID
                    $manager      = $getData($r, 'reporting_manager'); 
                    $shift        = $getData($r, 'shift'); 
                    
                    // Personal
                    $father       = $getData($r, 'spouse_father_name');
                    $blood        = $getData($r, 'blood_group');
                    $qual         = $getData($r, 'qualification');
                    $temp_addr    = $getData($r, 'address');
                    $perm_addr    = $getData($r, 'permanent_address');
                    $mar_date     = $getData($r, 'marriage_date');

                    // Identity
                    $aadhar       = $getData($r, 'aadhar_no');
                    $aadhar_name  = $getData($r, 'employee_name_aadhar');
                    $pan          = $getData($r, 'pan_no');
                    $pan_name     = $getData($r, 'employee_name_pan');
                    
                    // Bank & Statutory
                    $bank         = $getData($r, 'bank_name');
                    $branch       = $getData($r, 'branch_name');
                    $ifsc         = $getData($r, 'ifsc_code'); 
                    $acc_no       = $getData($r, 'account_no'); 
                    $esi          = $getData($r, 'esi_no');
                    $uan          = $getData($r, 'uan_no');
                    
                    // Status
                    $status       = $getData($r, 'status');
                    if($status == "") $status = "Active";

                    // Images (Filenames from Excel)
                    $raw_aadhar_img = $getData($r, 'aadhar_image_path'); 
                    $raw_pan_img    = $getData($r, 'pan_image_path'); 
                    $raw_pp_img     = $getData($r, 'passport_photo');

                    // 2. SANITIZATION & DEFAULTS
                    $password=$emp_username."@2025";
                    $password_hash = md5($password); 
                    
                    // Date Formatting Check
                    if(empty($dob)) $dob = NULL;
                    if(empty($joining_date)) $joining_date = date('Y-m-d');
                    if(empty($mar_date)) $mar_date = NULL;
                    
                    if(empty($manager)) $manager = "Admin";

                    // SQL Escaping
                    $emp_username = $mysqli->real_escape_string($emp_username);
                    $emp_name     = $mysqli->real_escape_string($emp_name);
                    $email        = $mysqli->real_escape_string($email);
                    $bank         = $mysqli->real_escape_string($bank);
                    $branch       = $mysqli->real_escape_string($branch);
                    // ... (Add escape for others if they might contain quotes)

                    $created_by   = "Import";
                    $created_date = date('Y-m-d H:i:s');
                    $designation_id = is_numeric($designation) ? $designation : 0; 

                    if($emp_name != "") {
                        // 3. INSERT QUERY (Expanded to include all your new fields)
                        $sql = "INSERT INTO employee_master (
                            employee_username, employee_name, email, phone, secondary_phone,
                            gender, date_of_birth, joining_date, marriage_date,
                            designation_id, reporting_manager, shift,
                            spouse_father_name, blood_group, qualification,
                            aadhar_no, employee_name_aadhar, pan_no, employee_name_pan,
                            bank_name, branch_name, ifsc_code, account_no, esi_no, uan_no,
                            address, permanent_address, status,
                            password_hash, created_by, created_date, 
                            aadhar_image_path, pan_image_path, passport_photo
                        ) VALUES (
                            '$emp_username', '$emp_name', '$email', '$phone', '$sec_phone',
                            '$gender', " . ($dob ? "'$dob'" : "NULL") . ", '$joining_date', " . ($mar_date ? "'$mar_date'" : "NULL") . ",
                            '$designation_id', '$manager', '$shift',
                            '$father', '$blood', '$qual',
                            '$aadhar', '$aadhar_name', '$pan', '$pan_name',
                            '$bank', '$branch', '$ifsc', '$acc_no', '$esi', '$uan',
                            '$temp_addr', '$perm_addr', '$status',
                            '$password_hash', '$created_by', '$created_date',
                            '$raw_aadhar_img', '$raw_pan_img', '$raw_pp_img'
                        )";

                        if($mysqli->query($sql)) {
                            $count++;
                        } else {
                            $errors++;
                            $last_error = $mysqli->error; 
                        }
                    }
                }

                if ($count > 0) {
                    $msg = "Success! Imported $count employees.";
                    $msg_type = "success";
                    if($errors > 0) $msg .= " ($errors failed)";
                } else {
                    $msg = "Failed. Database Error: " . $last_error;
                    $msg_type = "danger";
                }

            } else {
                $msg = "Excel Parse Error: " . Shuchkin\SimpleXLSX::parseError();
                $msg_type = "danger";
            }
        } catch (Exception $e) {
            $msg = "Critical Error: " . $e->getMessage();
            $msg_type = "danger";
        }
    } else {
        $msg = "Please upload a valid .xlsx file.";
        $msg_type = "warning";
    }
}
?>

<!-- HTML CONTENT -->
<?php
// ... [Your PHP code remains exactly the same until the HTML section] ...
?>

<!-- HTML CONTENT -->
<div class="container main-content" style="padding-top: 0 !important; margin-top: 0 !important; position: relative; z-index: 1;">

    <div class="page-title-container" style="background-color: #6c757d !important; background: #6c757d !important; color: #ffffff !important; padding: 12px 20px !important; border-radius: 12px !important; margin-bottom: 18px !important; display: flex !important; justify-content: space-between !important; align-items: center !important;">
        <h4 class="mb-0 text-white" style="color: #ffffff !important; font-size: 1.25rem !important;">
            <i class="fas fa-user-edit me-2" style="color: #ffffff !important;"></i>Employee Profile Management
        </h4>
        <div class="d-flex gap-2" style="margin-left: auto !important;">
            <a href="employee_master.php?export_excel=1" class="btn btn-success btn-sm fw-semibold">
                <i class="fas fa-file-excel me-1"></i> Export Excel
            </a>
            <button type="button" class="btn btn-info btn-sm fw-semibold text-white" data-bs-toggle="modal" data-bs-target="#importEmployeeModal">
                <i class="fas fa-file-import me-1"></i> Import Excel
            </button>
        </div>
    </div>

    <?php if (!$libraryLoaded): ?>
    <div class="alert alert-danger shadow-sm mb-4">
        <h4><i class="fa fa-exclamation-triangle"></i> Library Missing</h4>
        <p>System cannot find <code>SimpleXLSX.php</code>.</p>
    </div>
    <?php endif; ?>

    <?php if ($msg != ""): ?>
    <div class="alert alert-<?= $msg_type ?> alert-dismissible fade show mb-4" role="alert">
      <?= $msg ?>
      <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

    <div class="card shadow-lg border-0 rounded-4 overflow-hidden h-100">
        <div class="card-body p-4 d-flex flex-column">

            <!-- Quick Links Section (Bottom) -->
            <div class="row mt-auto">
                <div class="col-12">
                    <h6 class="text-center mb-3 text-secondary">
                        <i class="fas fa-link me-2"></i>Quick Navigation
                    </h6>
                    <div class="row g-3">
                        <!-- Employee General Info Card -->
                        <div class="col-md-4">
                            <a href="employee_general_info.php" class="text-decoration-none">
                                <div class="card h-100 border-hover shadow-sm text-center transition-all">
                                    <div class="card-body p-3">
                                        <div class="icon-wrapper mb-2">
                                            <i class="fas fa-user-circle fa-2x text-info"></i>
                                        </div>
                                        <h6 class="card-title text-dark mb-1">General Info</h6>
                                        <p class="card-text text-muted small mb-0">
                                            Personal information
                                        </p>
                                    </div>
                                    <div class="card-footer bg-transparent border-top py-2">
                                        <span class="btn btn-outline-info btn-sm">
                                            View <i class="fas fa-arrow-right ms-1"></i>
                                        </span>
                                    </div>
                                </div>
                            </a>
                        </div>
                        
                        <!-- Employee Official Info Card -->
                        <div class="col-md-4">
                            <a href="employee_official_info.php" class="text-decoration-none">
                                <div class="card h-100 border-hover shadow-sm text-center transition-all">
                                    <div class="card-body p-3">
                                        <div class="icon-wrapper mb-2">
                                            <i class="fas fa-briefcase fa-2x text-success"></i>
                                        </div>
                                        <h6 class="card-title text-dark mb-1">Official Info</h6>
                                        <p class="card-text text-muted small mb-0">
                                            Work & employment details
                                        </p>
                                    </div>
                                    <div class="card-footer bg-transparent border-top py-2">
                                        <span class="btn btn-outline-success btn-sm">
                                            View <i class="fas fa-arrow-right ms-1"></i>
                                        </span>
                                    </div>
                                </div>
                            </a>
                        </div>
                        
                        <!-- Edit Salary Card -->
                        <div class="col-md-4">
                            <a href="employee_master-old.php" class="text-decoration-none">
                                <div class="card h-100 border-hover shadow-sm text-center transition-all">
                                    <div class="card-body p-3">
                                        <div class="icon-wrapper mb-2">
                                            <i class="fas fa-money-check-alt fa-2x text-warning"></i>
                                        </div>
                                        <h6 class="card-title text-dark mb-1">Edit Salary</h6>
                                        <p class="card-text text-muted small mb-0">
                                            Salary management
                                        </p>
                                    </div>
                                    <div class="card-footer bg-transparent border-top py-2">
                                        <span class="btn btn-outline-warning btn-sm">
                                            Edit <i class="fas fa-arrow-right ms-1"></i>
                                        </span>
                                    </div>
                                </div>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Info Note -->
            <div class="row mt-3">
                <div class="col-12">
                    <div class="alert alert-light border text-center py-2 mb-0">
                        <i class="fas fa-lightbulb text-warning me-1"></i>
                        <small class="text-muted">
                            Ensure Excel headers match database columns for successful import
                        </small>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Add CSS for compact design -->
<style>
    .border-hover {
        border: 1px solid #dee2e6;
        transition: all 0.2s ease;
    }
    
    .border-hover:hover {
        border-color: #0d6efd;
        transform: translateY(-2px);
    }
    
    .transition-all {
        transition: all 0.2s ease;
    }
    
    .icon-wrapper {
        height: 50px;
        display: flex;
        align-items: center;
        justify-content: center;
    }

    .icon-wrapper i {
        display: inline-block;
        transition: transform 0.28s cubic-bezier(0.22, 1, 0.36, 1) !important;
        will-change: transform;
    }
    
    .border-hover:hover .icon-wrapper i {
        transform: scale(1.22) !important;
    }

    @media (prefers-reduced-motion: reduce) {
        .icon-wrapper i,
        .border-hover:hover .icon-wrapper i {
            transition: none !important;
            transform: none !important;
        }
    }
    
    a:hover {
        text-decoration: none !important;
    }
    
    body {
        overflow: hidden;
    }
    
    .card-body.d-flex {
        min-height: 300px;
    }
</style>

<!-- Import Employees Modal -->
<div class="modal fade" id="importEmployeeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post" enctype="multipart/form-data">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title"><i class="fas fa-file-import me-2"></i>Import Employees</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <?php if ($libraryLoaded): ?>
                        <div class="mb-2">
                            <label class="form-label fw-semibold">Select Excel File (.xlsx) <span class="text-danger">*</span></label>
                            <input type="file" name="import_file" class="form-control" accept=".xlsx" required>
                            <small class="text-muted">Ensure Excel headers match database columns for successful import.</small>
                        </div>
                    <?php else: ?>
                        <div class="alert alert-warning mb-0">
                            Cannot process imports without SimpleXLSX library.
                        </div>
                    <?php endif; ?>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <?php if ($libraryLoaded): ?>
                        <button type="submit" name="import_btn" class="btn btn-success btn-sm fw-semibold">
                            <i class="fas fa-file-import me-1"></i>Import Excel
                        </button>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<!-- Font Awesome for icons -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">