<?php
require 'db.php'; // Ensure database connection
ini_set('display_errors', 1);
error_reporting(E_ALL);
if (session_status() === PHP_SESSION_NONE) { session_start(); }

// Helpers
function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function formatDate($d) { return ($d && $d != '0000-00-00') ? date('d-m-Y', strtotime($d)) : '-'; }
function redirect_with($params =[]) {
    $base = 'client_followup.php';
    if (!empty($params)) $base .= '?' . http_build_query($params);
    echo "<script>window.location.href='$base';</script>";
    exit;
}

// ---------------------------------------------------------
// 0. HANDLE IMPORT LOGIC (XLSX Format)
// ---------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'import_excel') {
    if (isset($_FILES['excel_file']) && $_FILES['excel_file']['error'] === 0) {
        
        $libPath = dirname(__DIR__) . '/simplexlsx-master/src/SimpleXLSX.php';
        if (!file_exists($libPath)) $libPath = 'simplexlsx-master/src/SimpleXLSX.php';

        if (!file_exists($libPath)) {
            redirect_with(['msg' => 'SimpleXLSX Library not found at ' . $libPath, 'type' => 'danger']);
        }
        
        require_once $libPath;
        $xlsx = \Shuchkin\SimpleXLSX::parse($_FILES['excel_file']['tmp_name']);

        if ($xlsx) {
            $rows = $xlsx->rows();
            $imported_count = 0;
            $skipped_count = 0;
            $error_details =[];
            
            foreach ($rows as $k => $r) {
                if ($k === 0) continue; // Skip Header

                // Mapping: 0:Publisher Name, 1:Followup Date, 2:Next Followup Date, 3:Medium, 4:Status, 5:Remarks
                $excel_publisher_name  = trim($r[0] ?? '');
                $followup_date_raw     = trim($r[1] ?? '');
                $next_date_raw         = trim($r[2] ?? '');
                $comm_medium           = trim($r[3] ?? '');
                $followup_status       = trim($r[4] ?? '');
                $remarks               = trim($r[5] ?? '');

                if (empty($excel_publisher_name) || empty($remarks)) {
                    $skipped_count++;
                    continue;
                }

                // 1. Find Publisher ID
                $client_id = 0;
                $stmtP = $mysqli->prepare("SELECT id FROM publisher_master WHERE publisher_name = ? OR code = ? LIMIT 1");
                $stmtP->bind_param("ss", $excel_publisher_name, $excel_publisher_name);
                $stmtP->execute();
                $stmtP->bind_result($client_id);
                $stmtP->fetch();
                $stmtP->close();

                if (!$client_id) {
                    $error_details[] = "Row " . ($k+1) . ": Publisher '$excel_publisher_name' not found.";
                    $skipped_count++;
                    continue;
                }

                // 2. Date Conversion
                $f_date = date('Y-m-d'); // Default to today if empty
                if (!empty($followup_date_raw)) {
                    $f_date = is_numeric($followup_date_raw) ? date('Y-m-d', \Shuchkin\SimpleXLSX::unixstamp($followup_date_raw)) : date('Y-m-d', strtotime($followup_date_raw));
                }
                
                $n_date = NULL;
                if (!empty($next_date_raw)) {
                    $n_date = is_numeric($next_date_raw) ? date('Y-m-d', \Shuchkin\SimpleXLSX::unixstamp($next_date_raw)) : date('Y-m-d', strtotime($next_date_raw));
                }

                // 3. Insert Entry
                $ins = $mysqli->prepare("INSERT INTO client_followup_history (client_id, followup_date, next_followup_date, comm_medium, followup_status, remarks, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())");
                $ins->bind_param("isssss", $client_id, $f_date, $n_date, $comm_medium, $followup_status, $remarks);
                if ($ins->execute()) $imported_count++;
                else $skipped_count++;
                $ins->close();
            }
            
            $msg = "Imported $imported_count logs. Skipped $skipped_count rows.";
            if (!empty($error_details)) $msg .= " Errors: " . implode(" | ", array_slice($error_details, 0, 3));
            redirect_with(['msg' => $msg, 'type' => ($imported_count > 0 ? 'success' : 'warning')]);
        }
    }
}

// Ensure is_followup column exists
$checkCol = $mysqli->query("SHOW COLUMNS FROM `publisher_master` LIKE 'is_followup'");
if ($checkCol && $checkCol->num_rows === 0) {
    $mysqli->query("ALTER TABLE `publisher_master` ADD COLUMN `is_followup` TINYINT(1) DEFAULT 0 AFTER `status`");
}

// ---------------------------------------------------------
// 1. DASHBOARD STATISTICS
// ---------------------------------------------------------
$followup_pm_filter = "(pm.is_followup = 1 OR pm.id IN (SELECT DISTINCT client_id FROM client_followup_history))";
$total_publishers = $mysqli->query("SELECT COUNT(*) FROM publisher_master pm WHERE $followup_pm_filter")->fetch_row()[0] ?? 0;
$active_publishers = $mysqli->query("SELECT COUNT(*) FROM publisher_master pm WHERE pm.status='Active' AND $followup_pm_filter")->fetch_row()[0] ?? 0;
$inactive_publishers = $mysqli->query("SELECT COUNT(*) FROM publisher_master pm WHERE (pm.status='Inactive' OR pm.status='inactive') AND $followup_pm_filter")->fetch_row()[0] ?? 0;
$passive_publishers = $mysqli->query("SELECT COUNT(*) FROM publisher_master pm WHERE (pm.status='Passive' OR pm.status='passive') AND $followup_pm_filter")->fetch_row()[0] ?? 0;
$today = date('Y-m-d');
$followup_today = $mysqli->query("SELECT COUNT(*) FROM client_followup_history WHERE followup_date = '$today'")->fetch_row()[0] ?? 0;
$overdue_followups = $mysqli->query("SELECT COUNT(DISTINCT client_id) FROM client_followup_history WHERE next_followup_date < '$today' AND next_followup_date IS NOT NULL")->fetch_row()[0] ?? 0;

// ---------------------------------------------------------
// 2. HANDLE AJAX REQUESTS (Edit Remark)
// ---------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit_remark_ajax') {
    $log_id = (int)$_POST['log_id'];
    $new_remark = trim($_POST['remark']);
    if ($log_id > 0) {
        $stmt = $mysqli->prepare("UPDATE client_followup_history SET remarks = ? WHERE id = ?");
        $stmt->bind_param("si", $new_remark, $log_id);
        if ($stmt->execute()) {
            echo "SUCCESS";
        } else {
            echo "ERROR";
        }
        $stmt->close();
    }
    exit;
}

// ---------------------------------------------------------
// 3. HANDLE AJAX REQUESTS (Fetch History)
// ---------------------------------------------------------
if (isset($_GET['fetch_history']) && isset($_GET['publisher_id'])) {
    $pid = (int)$_GET['publisher_id'];
    
    // Added 'id' to the SELECT query to enable editing
    $sql = "SELECT id, followup_date, next_followup_date, comm_medium, followup_status, remarks, created_at 
            FROM client_followup_history WHERE client_id = ? ORDER BY followup_date DESC, created_at DESC";
            
    if ($histStmt = $mysqli->prepare($sql)) {
        $histStmt->bind_param("i", $pid);
        $histStmt->execute();
        $res = $histStmt->get_result();
        $html = '<ul class="list-group list-group-flush">';
        if ($res->num_rows > 0) {
            while ($row = $res->fetch_assoc()) {
                $badgeClass = 'bg-secondary';
                if($row['followup_status'] == 'Interested') $badgeClass = 'bg-success';
                if($row['followup_status'] == 'Not Interested') $badgeClass = 'bg-danger';
                if($row['followup_status'] == 'Call Back Later') $badgeClass = 'bg-warning text-dark';
                
                $html .= '<li class="list-group-item">';
                $html .= '<div class="d-flex justify-content-between mb-1">';
                $html .= '<strong>'.date('d-M-Y', strtotime($row['followup_date'])).'</strong>';
                // Added Edit Option Button
                $html .= '<a href="javascript:void(0)" class="text-primary small text-decoration-none" onclick="editRemark('.$row['id'].')"><i class="fas fa-edit"></i> Edit</a>';
                $html .= '</div>';
                
                $html .= '<span class="badge '.$badgeClass.'">'.$row['followup_status'].'</span> <small class="text-muted">via '.$row['comm_medium'].'</small>';
                
                // Normal view of remark
                $html .= '<p class="mb-0 small mt-1" id="remark-text-'.$row['id'].'">'.nl2br(h($row['remarks'])).'</p>';
                
                // Hidden Edit Form for remark
                $html .= '<div id="edit-form-'.$row['id'].'" class="d-none mt-2">';
                $html .= '<textarea class="form-control form-control-sm mb-1" id="edit-remark-val-'.$row['id'].'" rows="2">'.h($row['remarks']).'</textarea>';
                $html .= '<button type="button" class="btn btn-sm btn-success py-0 px-2" onclick="saveRemark('.$row['id'].')">Save</button> ';
                $html .= '<button type="button" class="btn btn-sm btn-secondary py-0 px-2" onclick="cancelEdit('.$row['id'].')">Cancel</button>';
                $html .= '</div>';

                if ($row['next_followup_date']) $html .= '<div class="text-danger small fw-bold mt-1">Next: '.date('d-M-Y', strtotime($row['next_followup_date'])).'</div>';
                $html .= '</li>';
            }
        } else { $html .= '<li class="list-group-item text-center">No history.</li>'; }
        echo $html . '</ul>';
    }
    exit;
}

// ---------------------------------------------------------
// 4. HANDLE POST ACTIONS (Save New Log - Manual)
// ---------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_remark') {
    $publisher_id = (int)$_POST['publisher_id'];
    $followup_date = $_POST['followup_date'];
    $remarks = trim($_POST['remarks']);
    $next_date = !empty($_POST['next_followup_date']) ? $_POST['next_followup_date'] : NULL;
    $medium = !empty($_POST['comm_medium']) ? $_POST['comm_medium'] : NULL;
    $status = !empty($_POST['followup_status']) ? $_POST['followup_status'] : NULL;

    if ($publisher_id > 0 && !empty($followup_date) && !empty($remarks)) {
        $stmt = $mysqli->prepare("INSERT INTO client_followup_history (client_id, followup_date, next_followup_date, comm_medium, followup_status, remarks, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())");
        $stmt->bind_param("isssss", $publisher_id, $followup_date, $next_date, $medium, $status, $remarks);
        if ($stmt->execute()) redirect_with(['msg' => 'Log added successfully', 'type' => 'success']);
    }
}

// ---------------------------------------------------------
// 5. HANDLE MOVE TO CLIENT MASTER
// ---------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'move_to_client') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id > 0) {
        $stmt = $mysqli->prepare("SELECT * FROM publisher_master WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $pub = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        
        if ($pub) {
            $client_name = !empty($pub['publisher_name']) ? trim($pub['publisher_name']) : (!empty($pub['name']) ? trim($pub['name']) : 'Client ' . $pub['id']);
            $company_name = !empty($pub['publisher_name']) ? trim($pub['publisher_name']) : $client_name;
            
            // Check if client already exists in client_master
            $check = $mysqli->prepare("SELECT client_id FROM client_master WHERE client_name = ? COLLATE utf8mb4_general_ci OR company_name = ? COLLATE utf8mb4_general_ci");
            $check->bind_param("ss", $client_name, $company_name);
            $check->execute();
            if ($check->get_result()->num_rows > 0) {
                $check->close();
                header("Location: client_master.php?msg=" . urlencode("Client '{$client_name}' already exists in Client Master.") . "&type=warning");
                exit;
            }
            $check->close();
            
            $remarks_text = !empty($pub['designation']) ? "Designation: " . $pub['designation'] : '';
            $country = trim($pub['country'] ?? '');
            $currency = (strcasecmp($country, 'India') === 0 || strcasecmp($country, 'ind') === 0 || empty($country)) ? 'INR' : 'USD';
            
            $insert = $mysqli->prepare("INSERT INTO client_master 
                (client_name, company_name, contact_person, email, phone, country, currency, link, remarks, template, tds_percentage, igst, status, created_date) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, '', 0, 0, 'Active', NOW())");
            
            $contact_person = $pub['contact_person'] ?? '';
            $email = $pub['email'] ?? '';
            $phone = $pub['contact_no'] ?? '';
            $link = $pub['link'] ?? '';
            
            $insert->bind_param("sssssssss", 
                $client_name,
                $company_name,
                $contact_person,
                $email,
                $phone,
                $country,
                $currency,
                $link,
                $remarks_text
            );
            
            if ($insert->execute()) {
                // Also update publisher_master status to Active
                $upd_pub = $mysqli->prepare("UPDATE publisher_master SET status = 'Active' WHERE id = ?");
                $upd_pub->bind_param("i", $id);
                $upd_pub->execute();
                $upd_pub->close();
                
                header("Location: client_master.php?msg=" . urlencode("Publisher '{$client_name}' successfully copied to Client Master.") . "&type=success");
                exit;
            } else {
                redirect_with(['msg' => 'Error moving to Client Master: ' . $insert->error, 'type' => 'danger']);
            }
            $insert->close();
        } else {
            redirect_with(['msg' => 'Publisher not found.', 'type' => 'danger']);
        }
    }
}

require 'header.php'; 
?>
<style>
    /* Table layout optimization for instant rendering & smooth scrolling */
    .table {
        font-size: 0.82rem;
    }
    .table thead th {
        background-color: #6c757d !important;
        color: white !important;
        border-bottom: none !important;
        font-size: 0.8rem !important;
        padding: 8px 10px !important;
        vertical-align: middle !important;
        text-transform: uppercase;
        letter-spacing: 0.3px;
        white-space: nowrap !important;
    }
    .table tbody td {
        font-size: 0.8rem !important;
        padding: 7px 10px !important;
        vertical-align: middle !important;
    }
    /* Hardware-accelerated fast rendering for 800+ rows (zero lag/hang) */
    .table tbody tr {
        content-visibility: auto;
        contain-intrinsic-size: 0 42px;
    }
    /* Sticky Action Column */
    .table thead th.sticky-actions-col {
        position: sticky !important;
        right: 0 !important;
        z-index: 10 !important;
        background-color: #6c757d !important;
        box-shadow: -2px 0 6px rgba(0, 0, 0, 0.15) !important;
        width: 105px !important;
        min-width: 105px !important;
    }
    .table tbody td.sticky-actions-col {
        position: sticky !important;
        right: 0 !important;
        z-index: 5 !important;
        background-color: #ffffff !important;
        box-shadow: -2px 0 6px rgba(0, 0, 0, 0.08) !important;
        width: 105px !important;
        min-width: 105px !important;
    }
    .table-hover tbody tr:hover td.sticky-actions-col {
        background-color: #f8fafc !important;
    }

    /* Column Width Optimization - Ensure all data and headers are completely shown */
    .col-sno { width: 50px !important; min-width: 50px !important; text-align: center; }
    .col-country { min-width: 95px !important; white-space: nowrap; }
    .col-publisher { min-width: 220px !important; white-space: normal !important; line-height: 1.3 !important; }
    .col-contact-no { min-width: 150px !important; white-space: nowrap; }
    .col-email { min-width: 220px !important; white-space: nowrap; }
    .col-person { min-width: 170px !important; white-space: nowrap; }
    .col-designation { min-width: 140px !important; white-space: nowrap; }
    .col-link { min-width: 220px !important; white-space: nowrap; }
    .col-next-date { min-width: 110px !important; white-space: nowrap; }
    .col-last-action { min-width: 100px !important; white-space: nowrap; }
    .col-remarks { min-width: 110px !important; text-align: center; white-space: nowrap; }
    .col-status { min-width: 100px !important; text-align: center; white-space: nowrap; }
    .col-action { width: 105px !important; min-width: 105px !important; }
    .compact-kpi-card { padding: 14px 12px !important; gap: 10px !important; }
    .compact-kpi-card .sys-kpi-icon { width: 40px !important; height: 40px !important; font-size: 1rem !important; }
    .compact-kpi-card .sys-kpi-value { font-size: 1.35rem !important; }
    html body .sys-kpi-card.kpi-blue { background: linear-gradient(135deg, #eef2ff 0%, #e0e7ff 100%) !important; background-color: #eef2ff !important; }
    html body .sys-kpi-card.kpi-emerald { background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%) !important; background-color: #ecfdf5 !important; }
    html body .sys-kpi-card.kpi-rose { background: linear-gradient(135deg, #fef2f2 0%, #fee2e2 100%) !important; background-color: #fef2f2 !important; }
    html body .sys-kpi-card.kpi-amber { background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%) !important; background-color: #fffbeb !important; }
    html body .sys-kpi-card.kpi-cyan { background: linear-gradient(135deg, #ecfeff 0%, #cffafe 100%) !important; background-color: #ecfeff !important; }
</style>
<?php

// ---------------------------------------------------------
// FETCH COUNTRIES FOR DROPDOWN
// ---------------------------------------------------------
$countries =[];
$res_countries = $mysqli->query("SELECT DISTINCT pm.country FROM publisher_master pm WHERE pm.country IS NOT NULL AND pm.country != '' AND (pm.is_followup = 1 OR pm.id IN (SELECT DISTINCT client_id FROM client_followup_history)) ORDER BY pm.country ASC");
if ($res_countries) {
    while ($row_c = $res_countries->fetch_assoc()) {
        $countries[] = $row_c['country'];
    }
}

// ---------------------------------------------------------
// BUILD FILTER QUERY
// ---------------------------------------------------------
$q = trim($_GET['q'] ?? '');
$filter_country = trim($_GET['country'] ?? '');
$filter_remarks = trim($_GET['remarks'] ?? '');
$filter_status = trim($_GET['status'] ?? ($_GET['client_status'] ?? ''));
$sort = $_GET['sort'] ?? 'last_followup';
$current_date = date('Y-m-d');

// Support legacy parameter where remarks was passed in 'status'
$known_remarks = ['Interested', 'Call Back Later', 'Not Pickup', 'Voice Message', 'Not Interested'];
if (empty($filter_remarks) && in_array($filter_status, $known_remarks, true)) {
    $filter_remarks = $filter_status;
    $filter_status = '';
}

$sql = "SELECT pm.*, 
        pm.status as client_status,
        (SELECT MAX(followup_date) FROM client_followup_history WHERE client_id = pm.id) as last_followup,
        (SELECT next_followup_date FROM client_followup_history WHERE client_id = pm.id ORDER BY followup_date DESC, created_at DESC LIMIT 1) as next_followup_date,
        (SELECT followup_status FROM client_followup_history WHERE client_id = pm.id ORDER BY followup_date DESC, created_at DESC LIMIT 1) as last_status
        FROM publisher_master pm";

$where_conds = ["(pm.is_followup = 1 OR pm.id IN (SELECT DISTINCT client_id FROM client_followup_history))"];

// Expanded Search Filter Logic
if ($q !== '') {
    $q_esc = $mysqli->real_escape_string($q);
    $where_conds[] = "(
        pm.publisher_name LIKE '%$q_esc%' OR 
        pm.code LIKE '%$q_esc%' OR 
        pm.email LIKE '%$q_esc%' OR 
        pm.contact_no LIKE '%$q_esc%' OR 
        pm.contact_person LIKE '%$q_esc%' OR 
        pm.link LIKE '%$q_esc%' OR 
        pm.country LIKE '%$q_esc%'
    )";
}

// Country Search
if ($filter_country !== '') {
    $c_esc = $mysqli->real_escape_string($filter_country);
    $where_conds[] = "pm.country = '$c_esc'";
}

// Remarks Filter
if ($filter_remarks !== '') {
    $remarks_esc = $mysqli->real_escape_string($filter_remarks);
    $where_conds[] = "pm.id IN (
        SELECT client_id FROM client_followup_history 
        WHERE followup_status = '$remarks_esc'
        AND (client_id, followup_date) IN (
            SELECT client_id, MAX(followup_date) 
            FROM client_followup_history 
            GROUP BY client_id
        )
    )";
}

// Status Filter (Active, Passive, Inactive)
if ($filter_status !== '') {
    $status_esc = $mysqli->real_escape_string($filter_status);
    $where_conds[] = "LOWER(pm.status) = LOWER('$status_esc')";
}

if (!empty($where_conds)) {
    $sql .= " WHERE " . implode(" AND ", $where_conds);
}

// Sorting logic
$highlight = (int)($_GET['highlight'] ?? 0);

if ($highlight > 0) {
    $sql .= " ORDER BY (pm.id = $highlight) DESC, pm.updated_at DESC, last_followup DESC, pm.id DESC";
} elseif ($sort === 'last_status') {
    $sql .= " ORDER BY last_status";
} elseif ($sort === 'publisher_name') {
    $sql .= " ORDER BY pm.publisher_name";
} else {
    $sql .= " ORDER BY pm.updated_at DESC, last_followup DESC, pm.id DESC";
}

$publishers = $mysqli->query($sql);
?>

<div class="container-fluid py-4 main-content">
    
    <div class="page-title-container" style="background-color: #6c757d !important; background: #6c757d !important; color: #ffffff !important; padding: 12px 20px !important; border-radius: 12px !important; margin-top: 0 !important; margin-bottom: 20px !important; display: flex !important; justify-content: space-between !important; align-items: center !important;">
        <div>
            <h4 class="fw-bold mb-0 text-white" style="color: #ffffff !important; font-size: 1.25rem !important;"><i class="fas fa-bullhorn me-2" style="color: #ffffff !important;"></i>Follow-up</h4>
            <p class="mb-0 text-white opacity-75" style="color: rgba(255,255,255,0.85) !important;">Track interactions and manage schedules</p>
        </div>
        <div class="btn-group">
            <button type="button" class="btn btn-warning text-dark fw-bold btn-sm shadow-sm" data-bs-toggle="modal" data-bs-target="#importModal">
                <i class="fas fa-file-excel me-1"></i> Import Excel
            </button>
        </div>
    </div>

    <!-- DASHBOARD STATS -->
    <div class="row g-3 mb-4">
        <div class="col-md-2 col-sm-4 col-6">
            <div class="sys-kpi-card compact-kpi-card kpi-blue">
                <div class="sys-kpi-icon"><i class="fas fa-building"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">Total Publishers</div>
                    <div class="sys-kpi-value"><?= $total_publishers ?></div>
                </div>
            </div>
        </div>
        <div class="col-md-2 col-sm-4 col-6">
            <div class="sys-kpi-card compact-kpi-card kpi-emerald">
                <div class="sys-kpi-icon"><i class="fas fa-check-circle"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">Active</div>
                    <div class="sys-kpi-value"><?= $active_publishers ?></div>
                </div>
            </div>
        </div>
        <div class="col-md-2 col-sm-4 col-6">
            <div class="sys-kpi-card compact-kpi-card kpi-rose">
                <div class="sys-kpi-icon"><i class="fas fa-times-circle"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">Inactive</div>
                    <div class="sys-kpi-value"><?= $inactive_publishers ?></div>
                </div>
            </div>
        </div>
        <div class="col-md-2 col-sm-4 col-6">
            <div class="sys-kpi-card compact-kpi-card kpi-amber">
                <div class="sys-kpi-icon"><i class="fas fa-user-clock"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">Passive</div>
                    <div class="sys-kpi-value"><?= $passive_publishers ?></div>
                </div>
            </div>
        </div>
        <div class="col-md-2 col-sm-4 col-6">
            <div class="sys-kpi-card compact-kpi-card kpi-cyan">
                <div class="sys-kpi-icon"><i class="fas fa-tasks"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">Today's Tasks</div>
                    <div class="sys-kpi-value"><?= $followup_today ?></div>
                </div>
            </div>
        </div>
        <div class="col-md-2 col-sm-4 col-6">
            <div class="sys-kpi-card compact-kpi-card kpi-rose">
                <div class="sys-kpi-icon"><i class="fas fa-exclamation-triangle"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">Overdue</div>
                    <div class="sys-kpi-value"><?= $overdue_followups ?></div>
                </div>
            </div>
        </div>
    </div>

    <?php if (!empty($_GET['msg'])): ?>
    <div class="alert alert-<?= h($_GET['type'] ?? 'info') ?> alert-dismissible fade show"><?= h($_GET['msg']) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php endif; ?>

    <!-- FILTER BAR -->
    <div class="card mb-3 shadow-sm border-0">
        <div class="card-body">
            <form method="get" class="row g-2 align-items-end">
                <div class="col-md-3">
                    <input type="text" name="q" class="form-control" placeholder="Search by Name, Email, Contact, Person, Country, Link..." value="<?= h($q) ?>">
                </div>
                
                <div class="col-md-2">
                    <select name="country" class="form-select">
                        <option value="">Sort by Countries</option>
                        <?php foreach($countries as $c): ?>
                            <option value="<?= h($c) ?>" <?= $filter_country === $c ? 'selected' : '' ?>><?= h($c) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-2">
                    <select name="remarks" class="form-select">
                        <option value="">Sort by Remarks</option>
                        <option value="Interested" <?= $filter_remarks === 'Interested' ? 'selected' : '' ?>>Interested</option>
                        <option value="Call Back Later" <?= $filter_remarks === 'Call Back Later' ? 'selected' : '' ?>>Call Back Later</option>
                        <option value="Not Pickup" <?= $filter_remarks === 'Not Pickup' ? 'selected' : '' ?>>Not Pickup</option>
                        <option value="Voice Message" <?= $filter_remarks === 'Voice Message' ? 'selected' : '' ?>>Voice Message</option>
                        <option value="Not Interested" <?= $filter_remarks === 'Not Interested' ? 'selected' : '' ?>>Not Interested</option>
                    </select>
                </div>

                <div class="col-md-2">
                    <select name="status" class="form-select">
                        <option value="">Sort by Status</option>
                        <option value="Active" <?= strcasecmp($filter_status, 'Active') === 0 ? 'selected' : '' ?>>Active</option>
                        <option value="Passive" <?= strcasecmp($filter_status, 'Passive') === 0 ? 'selected' : '' ?>>Passive</option>
                        <option value="Inactive" <?= strcasecmp($filter_status, 'Inactive') === 0 ? 'selected' : '' ?>>Inactive</option>
                    </select>
                </div>
                
                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-primary flex-grow-1"><i class="fas fa-filter me-1"></i>Apply Filters</button>
                    <a href="client_followup.php" class="btn btn-outline-secondary flex-grow-1"><i class="fas fa-undo me-1"></i> Reset</a>
                </div>
            </form>
        </div>
    </div>

    <!-- TABLE -->
    <div class="card shadow border-0">
        <div class="table-responsive">
            <table class="table table-hover table-sm align-middle mb-0">
                <thead>
                    <tr>
                        <th class="col-sno text-center">S.No</th>
                        <th class="col-country">Country</th>
                        <th class="col-publisher">Publisher Name</th>
                        <th class="col-contact-no">Contact No.</th>
                        <th class="col-email">E-mail</th>
                        <th class="col-person">Contact Person</th>
                        <th class="col-designation">Designation</th>
                        <th class="col-link">Link</th>
                        <th class="col-next-date">Next Follow-up</th>
                        <th class="col-last-action">Last Action</th>
                        <th class="col-remarks text-center">Remarks</th>
                        <th class="col-status text-center">Status</th>
                        <th class="text-end sticky-actions-col col-action">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    if ($publishers && $publishers->num_rows > 0):
                        $i=0; 
                        while ($row = $publishers->fetch_assoc()): $i=$i+1;
                    ?>
                    <tr <?= ($highlight > 0 && $row['id'] == $highlight) ? 'class="table-warning"' : '' ?> onclick="openFollowup(<?= $row['id'] ?>, '<?= h(addslashes($row['publisher_name'])) ?>')" style="cursor:pointer">
                        <td class="text-center col-sno"><?= $i;?></td>
                        <td class="col-country"><?= h($row['country']) ?></td>
                        <td class="col-publisher">
                            <strong><?= h($row['publisher_name']) ?></strong>
                            <?php if(!empty($row['code'])): ?>
                                <br><span class="badge bg-light text-dark border"><?= h($row['code']) ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="col-contact-no"><i class="fas fa-phone text-success me-1"></i><?= h($row['contact_no']) ?></td>
                        <td class="col-email">
                            <a href="mailto:<?= h($row['email']) ?>" onclick="event.stopPropagation();" class="text-decoration-none">
                                <i class="fas fa-envelope text-primary me-1"></i><?= h($row['email']) ?>
                            </a>
                        </td>
                        <td class="col-person"><?= h($row['contact_person']) ?: '-' ?></td>
                        <td class="col-designation"><?= h($row['designation']) ?: '-' ?></td>
                        <td class="col-link">
                            <?php if(!empty($row['link'])): ?>
                                <a href="<?= h($row['link']) ?>" target="_blank" onclick="event.stopPropagation();" class="text-decoration-none">
                                    <i class="fas fa-external-link-alt me-1"></i><?= h($row['link']) ?>
                                </a>
                            <?php else: ?>
                                -
                            <?php endif; ?>
                        </td>
                        <td class="col-next-date text-nowrap">
                            <?php if($row['next_followup_date']): ?>
                                <span class="<?= $row['next_followup_date'] < $current_date ? 'text-danger fw-bold' : 'text-primary' ?>">
                                    <?= formatDate($row['next_followup_date']) ?>
                                </span>
                            <?php else: ?> - <?php endif; ?>
                        </td>
                        <td class="col-last-action text-nowrap"><?= formatDate($row['last_followup']) ?></td>
                        <td class="col-remarks text-center text-nowrap">
                            <?php if(!empty($row['last_status'])): ?>
                                <?php
                                $statusClass = 'bg-secondary';
                                if($row['last_status'] == 'Interested') $statusClass = 'bg-success';
                                if($row['last_status'] == 'Not Interested') $statusClass = 'bg-danger';
                                if($row['last_status'] == 'Call Back Later') $statusClass = 'bg-warning text-dark';
                                if($row['last_status'] == 'Not Pickup') $statusClass = 'bg-info';
                                if($row['last_status'] == 'Voice Message') $statusClass = 'bg-secondary';
                                ?>
                                <span class="badge <?= $statusClass ?>" style="font-size: 0.75rem; padding: 0.35em 0.65em;"><?= h($row['last_status']) ?></span>
                            <?php else: ?>
                                -
                            <?php endif; ?>
                        </td>
                        <td class="col-status text-center text-nowrap">
                            <?php 
                            $cStatus = !empty($row['client_status']) ? trim($row['client_status']) : (!empty($row['status']) ? trim($row['status']) : '');
                            if (!empty($cStatus)) {
                                $st = ucfirst(strtolower($cStatus));
                                if ($st === 'Active') {
                                    echo '<span class="badge bg-success">Active</span>';
                                } elseif ($st === 'Passive') {
                                    echo '<span class="badge" style="background-color: #fd7e14 !important; color: #ffffff !important;">Passive</span>';
                                } elseif ($st === 'Inactive') {
                                    echo '<span class="badge bg-danger">Inactive</span>';
                                } else {
                                    echo '<span class="badge bg-secondary">' . htmlspecialchars($st) . '</span>';
                                }
                            } else {
                                echo '-';
                            }
                            ?>
                        </td>
                        <td class="text-end sticky-actions-col col-action">
                            <div class="d-inline-flex align-items-center gap-1">
                                <button type="button" onclick="event.stopPropagation(); openFollowup(<?= $row['id'] ?>, '<?= h(addslashes($row['publisher_name'])) ?>')" class="btn btn-sm btn-outline-primary py-1 px-2" style="font-size: 0.75rem;">Log</button>
                                <form method="post" style="display:inline;" onclick="event.stopPropagation();" 
                                      onsubmit="return confirm('Are you sure you want to move publisher <?= h(addslashes($row['publisher_name'])) ?> to the Client Master?')">
                                    <input type="hidden" name="action" value="move_to_client">
                                    <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-info text-white py-1 px-2" style="font-size: 0.75rem;" title="Move to Client Master">
                                        <i class="fas fa-user-tie"></i>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    <?php 
                        endwhile; 
                    else: 
                    ?>
                    <tr>
                        <td colspan="13" class="text-center py-4 text-muted">
                            <i class="fas fa-folder-open mb-2 fa-2x opacity-50"></i><br>
                            No publishers found matching the selected criteria.
                        </td>
                    </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- IMPORT MODAL -->
<div class="modal fade" id="importModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form action="" method="post" enctype="multipart/form-data">
                <input type="hidden" name="action" value="import_excel">
                <div class="modal-header text-white" style="background-color: #6c757d !important; background: #6c757d !important;">
                    <h5 class="modal-title fw-bold text-white">Import Follow-up Logs</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted">Use the exact <strong>Publisher Name</strong> or Code as saved in Publisher Master.</p>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Select XLSX File</label>
                        <input type="file" name="excel_file" class="form-control" accept=".xlsx" required>
                    </div>
                    
                    <div class="alert alert-secondary p-2 small">
                        <strong>Excel Column Order:</strong>
                        <br>1. Publisher Name | 2. Followup Date | 3. Next Followup Date | 4. Medium | 5. Status | 6. Remarks
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-link btn-sm text-decoration-none" onclick="downloadSample()">Download Sample CSV</button>
                    <button type="submit" class="btn btn-dark">Start Import</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ENTRY MODAL (Manual Adding) -->
<div class="modal fade" id="followupModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header text-white" style="background-color: #6c757d !important; background: #6c757d !important;">
                <h5 class="modal-title text-white" id="modalPublisherName"></h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-md-5">
                        <form method="post">
                            <input type="hidden" name="action" value="add_remark">
                            <input type="hidden" name="publisher_id" id="modalPublisherId">
                            <div class="mb-2"><label class="small fw-bold">Date</label><input type="date" name="followup_date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>" required></div>
                            <div class="mb-2"><label class="small fw-bold">Next Date</label><input type="date" name="next_followup_date" class="form-control form-control-sm"></div>
                            <div class="mb-2">
                                <label class="small fw-bold">Medium</label>
                                <select name="comm_medium" class="form-select form-select-sm">
                                    <option>Call</option><option>Email</option><option>WhatsApp</option>
                                </select>
                            </div>
                            <div class="mb-2">
                                <label class="small fw-bold">Remarks</label>
                                <select name="followup_status" class="form-select form-select-sm">
                                    <option>Interested</option><option>Call Back Later</option><option>Not Pickup</option><option>Voice Message</option><option>Not Interested</option>
                                </select>
                            </div>
                            <div class="mb-3"><label class="small fw-bold">Note</label><textarea name="remarks" class="form-control form-control-sm" rows="3" required></textarea></div>
                            <button type="submit" class="btn btn-primary btn-sm w-100">Save Log</button>
                        </form>
                    </div>
                    <div class="col-md-7 border-start">
                        <h6>History</h6>
                        <div id="historyContainer" style="max-height: 400px; overflow-y: auto;"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
let currentPublisherId = 0;

function openFollowup(id, name) {
    currentPublisherId = id;
    document.getElementById('modalPublisherId').value = id;
    document.getElementById('modalPublisherName').textContent = name;
    refreshHistory();
    new bootstrap.Modal(document.getElementById('followupModal')).show();
}

function refreshHistory() {
    fetch(`client_followup.php?fetch_history=1&publisher_id=${currentPublisherId}`)
        .then(r => r.text()).then(html => { document.getElementById('historyContainer').innerHTML = html; });
}

// ---- EDIT REMARK JS FUNCTIONS ----
function editRemark(id) {
    document.getElementById('remark-text-' + id).classList.add('d-none');
    document.getElementById('edit-form-' + id).classList.remove('d-none');
}

function cancelEdit(id) {
    document.getElementById('remark-text-' + id).classList.remove('d-none');
    document.getElementById('edit-form-' + id).classList.add('d-none');
}

function saveRemark(id) {
    const newRemark = document.getElementById('edit-remark-val-' + id).value;
    
    const formData = new FormData();
    formData.append('action', 'edit_remark_ajax');
    formData.append('log_id', id);
    formData.append('remark', newRemark);

    fetch('client_followup.php', {
        method: 'POST',
        body: formData
    })
    .then(r => r.text())
    .then(res => {
        if(res.trim() === 'SUCCESS') {
            refreshHistory(); // Reloads history to show the updated remark
        } else {
            alert('Error updating remark. Please try again.');
        }
    })
    .catch(err => alert('Network Error'));
}

function downloadSample() {
    const content = "Publisher Name,Followup Date,Next Followup Date,Medium,Status,Remarks\n" +
                    "Oxford University Press,2026-03-01,2026-03-15,Call,Interested,Discussed new titles";
    const blob = new Blob([content], { type: 'text/csv' });
    const url = window.URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = 'followup_sample.csv';
    a.click();
}
</script>
</body>
</html>