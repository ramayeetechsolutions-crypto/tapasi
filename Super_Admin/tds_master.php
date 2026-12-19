<?php
require 'db.php';
require_once __DIR__ . '/../includes/master_excel_helper.php';
require_once __DIR__ . '/../portal_table_reorder.php';
tapasi_ensure_display_order_column($mysqli, 'tds_members');
if (session_status() === PHP_SESSION_NONE) { 
    session_start(); 
}

// Helper functions
function h($s) { 
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); 
}

function formatDate($d) {
    if (empty($d) || $d === '0000-00-00' || $d === '0000-00-00 00:00:00') return '—';
    return date('d-m-Y', strtotime($d));
}

function formatCurrency($amount) {
    return '₹' . number_format($amount, 2);
}

function redirect_with($params = []) {
    $base = 'tds_master.php';
    if (!empty($params)) $base .= '?' . http_build_query($params);
    header("Location: $base");
    exit;
}

if (isset($_GET['export_excel'])) {
    $rows = [];
    $res = $mysqli->query("SELECT member_id, full_name, mobile, category, address, email_id, registration_date, salary, tds_per, status FROM tds_members ORDER BY display_order ASC, id DESC");
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $rows[] = [$r['member_id'], $r['full_name'], $r['mobile'], $r['category'], $r['address'], $r['email_id'], formatDate($r['registration_date']), $r['salary'], $r['tds_per'], $r['status']];
        }
    }
    tapasi_output_excel_xls('tds_members_' . date('Ymd') . '.xls', ['Member ID', 'Full Name', 'Mobile', 'Category', 'Address', 'Email ID', 'Registration Date', 'Salary', 'TDS %', 'Status'], $rows);
}

if (isset($_GET['sample_excel'])) {
    tapasi_output_csv('tds_members_sample.csv', ['Member ID', 'Full Name', 'Mobile (10 digits)', 'Category', 'Address', 'Email ID', 'Registration Date (YYYY-MM-DD)', 'Salary', 'TDS %', 'Status'], [['TDS001', 'Sample Member', '9876543210', 'Individual', 'Chennai', 'member@example.com', date('Y-m-d'), '25000', '10', 'Active']]);
}

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'reorder') {
        tapasi_handle_reorder_post($mysqli, 'tds_members', 'id');
    }

    if ($action === 'import_excel') {
        if (empty($_FILES['excel_file']['tmp_name'])) {
            redirect_with(['msg' => 'Please select an Excel/CSV file.', 'type' => 'danger']);
        }
        $parsed = tapasi_parse_spreadsheet($_FILES['excel_file']['tmp_name'], $_FILES['excel_file']['name'] ?? '');
        if (!$parsed['ok']) {
            redirect_with(['msg' => $parsed['error'], 'type' => 'danger']);
        }
        $added = 0; $skipped = 0;
        foreach ($parsed['rows'] as $idx => $r) {
            if ($idx === 0) continue;
            $mid = trim((string)($r[0] ?? ''));
            $fname = trim((string)($r[1] ?? ''));
            $mob = trim((string)($r[2] ?? ''));
            $cat = trim((string)($r[3] ?? 'Individual'));
            $addr = trim((string)($r[4] ?? ''));
            $email = trim((string)($r[5] ?? ''));
            $regd = trim((string)($r[6] ?? '')) ?: date('Y-m-d');
            $sal = (float)($r[7] ?? 0);
            $tds = (float)($r[8] ?? 0);
            $st = ucfirst(strtolower(trim((string)($r[9] ?? 'Active'))));
            if ($st !== 'Inactive') $st = 'Active';
            if ($mid === '' || $fname === '' || !preg_match('/^[0-9]{10}$/', $mob) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $skipped++; continue;
            }
            $chk = $mysqli->prepare("SELECT id FROM tds_members WHERE member_id = ? OR email_id = ?");
            $chk->bind_param("ss", $mid, $email);
            $chk->execute();
            $chk->store_result();
            if ($chk->num_rows > 0) { $chk->close(); $skipped++; continue; }
            $chk->close();
            $ins = $mysqli->prepare("INSERT INTO tds_members (member_id, full_name, mobile, category, address, email_id, registration_date, salary, tds_per, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $ins->bind_param("sssssssdds", $mid, $fname, $mob, $cat, $addr, $email, $regd, $sal, $tds, $st);
            if ($ins->execute()) $added++; else $skipped++;
            $ins->close();
        }
        redirect_with(['msg' => "Import completed: $added added, $skipped skipped.", 'type' => $added > 0 ? 'success' : 'warning']);
    }
    
    if ($action === 'add' || $action === 'edit') {
        $member_id = trim($_POST['member_id'] ?? '');
        $full_name = trim($_POST['full_name'] ?? '');
        $mobile = trim($_POST['mobile'] ?? '');
        $category = $_POST['category'] ?? '';
        $address = trim($_POST['address'] ?? '');
        $email_id = trim($_POST['email_id'] ?? '');
        $registration_date = $_POST['registration_date'] ?? '';
        $salary = !empty($_POST['salary']) ? (float)$_POST['salary'] : 0;
        $tds_per = !empty($_POST['tds_per']) ? (float)$_POST['tds_per'] : 0;
        
        // Basic validation
        $errors = [];
        if (empty($member_id)) $errors[] = 'Member ID is required';
        if (empty($full_name)) $errors[] = 'Full Name is required';
        if (empty($mobile)) $errors[] = 'Mobile is required';
        if (empty($category)) $errors[] = 'Category is required';
        if (empty($email_id)) $errors[] = 'Email ID is required';
        if (empty($registration_date)) $errors[] = 'Registration Date is required';
        
        // Mobile validation
        if (!empty($mobile) && !preg_match('/^[0-9]{10}$/', $mobile)) {
            $errors[] = 'Mobile must be 10 digits';
        }
        
        // Email validation
        if (!empty($email_id) && !filter_var($email_id, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Invalid email format';
        }
        
        // Salary validation
        if ($salary < 0) {
            $errors[] = 'Salary cannot be negative';
        }
        
        // TDS Percentage validation
        if ($tds_per < 0 || $tds_per > 100) {
            $errors[] = 'TDS Percentage must be between 0 and 100';
        }
        
        if (!empty($errors)) {
            $_SESSION['form_data'] = [
                'member_id' => $member_id,
                'full_name' => $full_name,
                'mobile' => $mobile,
                'category' => $category,
                'address' => $address,
                'email_id' => $email_id,
                'registration_date' => $registration_date,
                'salary' => $salary,
                'tds_per' => $tds_per
            ];
            redirect_with(['mode' => $action, 'id' => (int)($_POST['id'] ?? 0), 'msg' => implode(', ', $errors), 'type' => 'danger']);
        }
        
        if ($action === 'add') {
            // Check if member_id or email already exists
            $check_stmt = $mysqli->prepare("SELECT id FROM tds_members WHERE member_id = ? OR email_id = ?");
            if ($check_stmt) {
                $check_stmt->bind_param("ss", $member_id, $email_id);
                $check_stmt->execute();
                $check_stmt->store_result();
                
                if ($check_stmt->num_rows > 0) {
                    $check_stmt->close();
                    $_SESSION['form_data'] = [
                        'member_id' => $member_id,
                        'full_name' => $full_name,
                        'mobile' => $mobile,
                        'category' => $category,
                        'address' => $address,
                        'email_id' => $email_id,
                        'registration_date' => $registration_date,
                        'salary' => $salary,
                        'tds_per' => $tds_per
                    ];
                    redirect_with(['mode' => 'add', 'msg' => 'Member ID or Email already exists.', 'type' => 'danger']);
                }
                $check_stmt->close();
            }
            
            // Insert new member
            try {
                $stmt = $mysqli->prepare("INSERT INTO tds_members (member_id, full_name, mobile, category, address, email_id, registration_date, salary, tds_per, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Active')");
                if ($stmt) {
                    $stmt->bind_param("sssssssdd", $member_id, $full_name, $mobile, $category, $address, $email_id, $registration_date, $salary, $tds_per);
                    
                    if ($stmt->execute()) {
                        unset($_SESSION['form_data']);
                        redirect_with(['msg' => "Member '$full_name' added successfully", 'type' => 'success']);
                    } else {
                        $err = $stmt->error;
                        $stmt->close();
                        redirect_with(['mode' => 'add', 'msg' => 'Error adding member: ' . $err, 'type' => 'danger']);
                    }
                    $stmt->close();
                } else {
                    redirect_with(['mode' => 'add', 'msg' => 'Database preparation error: ' . $mysqli->error, 'type' => 'danger']);
                }
            } catch (Throwable $e) {
                redirect_with(['mode' => 'add', 'msg' => 'Error adding member: ' . $e->getMessage(), 'type' => 'danger']);
            }
        }
        
        if ($action === 'edit') {
            $id = (int)($_POST['id'] ?? 0);
            
            if ($id > 0) {
                // Check if member_id or email already exists (excluding current one)
                $check_stmt = $mysqli->prepare("SELECT id FROM tds_members WHERE (member_id = ? OR email_id = ?) AND id != ?");
                if ($check_stmt) {
                    $check_stmt->bind_param("ssi", $member_id, $email_id, $id);
                    $check_stmt->execute();
                    $check_stmt->store_result();
                    
                    if ($check_stmt->num_rows > 0) {
                        $check_stmt->close();
                        redirect_with(['mode' => 'add', 'msg' => 'Member ID or Email already exists.', 'type' => 'danger']);
                    }
                    $check_stmt->close();
                }
                
                // Update member
                $stmt = $mysqli->prepare("UPDATE tds_members SET member_id = ?, full_name = ?, mobile = ?, category = ?, address = ?, email_id = ?, registration_date = ?, salary = ?, tds_per = ? WHERE id = ?");
                if ($stmt) {
                    $stmt->bind_param("sssssssddi", $member_id, $full_name, $mobile, $category, $address, $email_id, $registration_date, $salary, $tds_per, $id);
                    
                    if ($stmt->execute()) {
                        redirect_with(['msg' => "Member updated successfully", 'type' => 'success']);
                    } else {
                        redirect_with(['msg' => 'Error updating member: ' . $stmt->error, 'type' => 'danger']);
                    }
                    $stmt->close();
                } else {
                    redirect_with(['msg' => 'Database preparation error', 'type' => 'danger']);
                }
            }
        }
    }
    
    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $full_name = '';
        
        if ($id > 0) {
            // Get member name for message
            $res = $mysqli->prepare("SELECT full_name FROM tds_members WHERE id = ?");
            if ($res) {
                $res->bind_param("i", $id);
                $res->execute();
                $res->bind_result($full_name);
                $res->fetch();
                $res->close();
                
                // Delete member
                $del = $mysqli->prepare("DELETE FROM tds_members WHERE id = ?");
                if ($del) {
                    $del->bind_param("i", $id);
                    $del->execute();
                    $del->close();
                    
                    redirect_with(['msg' => "Member '$full_name' deleted", 'type' => 'warning']);
                }
            }
        }
    }
    
    if ($action === 'toggle') {
        $id = (int)($_POST['id'] ?? 0);
        
        if ($id > 0) {
            $res = $mysqli->prepare("SELECT status, full_name FROM tds_members WHERE id = ?");
            if ($res) {
                $res->bind_param("i", $id);
                $res->execute();
                $res->bind_result($current_status, $full_name);
                $res->fetch();
                $res->close();
                
                if ($full_name) {
                    $newStatus = ($current_status === 'Active') ? 'Inactive' : 'Active';
                    
                    $upd = $mysqli->prepare("UPDATE tds_members SET status = ? WHERE id = ?");
                    if ($upd) {
                        $upd->bind_param("si", $newStatus, $id);
                        $upd->execute();
                        $upd->close();
                        
                        redirect_with(['msg' => "Member '$full_name' status changed to $newStatus", 'type' => 'info']);
                    }
                }
            }
        }
    }
    
    redirect_with();
}

// Get mode
$mode = $_GET['mode'] ?? 'view';
$editMember = null;

if ($mode === 'edit') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id > 0) {
        $stmt = $mysqli->prepare("SELECT id, member_id, full_name, mobile, category, address, email_id, registration_date, salary, tds_per, status, created_at FROM tds_members WHERE id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $editMember = $stmt->get_result()->fetch_assoc();
            $stmt->close();
        }
    }
    if (!$editMember) $mode = 'view';
}

// Get search and filter parameters
$q = trim($_GET['q'] ?? '');
$fcategory = $_GET['category'] ?? '';
$fstatus = $_GET['status'] ?? '';
$sort = $_GET['sort'] ?? 'display_order';
$sortable_tds = ['display_order', 'full_name', 'member_id', 'salary', 'created_at'];
if (!in_array($sort, $sortable_tds, true)) $sort = 'display_order';
$dir = strtolower($_GET['dir'] ?? 'desc');
$dir = ($dir === 'asc') ? 'asc' : 'desc';

// Build query
$sql = "SELECT id, member_id, full_name, mobile, category, address, email_id, registration_date, salary, tds_per, status, created_at FROM tds_members";
$cond = [];
$params = [];
$types = '';

if ($q !== '') {
    $cond[] = "(full_name LIKE ? OR member_id LIKE ? OR mobile LIKE ? OR email_id LIKE ?)";
    $like = "%$q%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types .= 'ssss';
}

if ($fcategory === 'Audit' || $fcategory === 'Consultant') {
    $cond[] = "category = ?";
    $params[] = $fcategory;
    $types .= 's';
}

if ($fstatus === 'Active' || $fstatus === 'Inactive') {
    $cond[] = "status = ?";
    $params[] = $fstatus;
    $types .= 's';
}

if (!empty($cond)) {
    $sql .= " WHERE " . implode(" AND ", $cond);
}

if ($sort === 'display_order') {
    $sql .= " ORDER BY (display_order IS NULL) ASC, display_order ASC, created_at DESC, id ASC";
} else {
    $sql .= " ORDER BY $sort $dir";
}

// Execute query
if (!empty($types)) {
    $stmt = $mysqli->prepare($sql);
    if ($stmt) {
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $members = $stmt->get_result();
    } else {
        $members = false;
    }
} else {
    $members = $mysqli->query($sql);
}

// If query fails, show empty result
if (!$members) {
    $members = false;
}

// Get form data from session if exists (for repopulating after validation errors)
$formData = $_SESSION['form_data'] ?? [];
unset($_SESSION['form_data']);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>TDS Members Master</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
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

        body {
            background-color: #f4f6f9;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .main-content {
            padding: 18px 24px 32px;
            max-width: 100%;
            margin: 0 auto;
        }

        /* KPI Summary Cards (scoped prefix to avoid custom_style.css overrides) */
        .tds-kpi-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 16px;
            margin-bottom: 18px;
        }
        .tds-kpi-card {
            background: var(--card-bg, #ffffff);
            border: 1px solid #e2e8f0;
            border-left: 4px solid var(--accent, #4361ee);
            border-radius: 12px;
            padding: 14px 18px;
            display: flex;
            align-items: center;
            gap: 14px;
            box-shadow: 0 2px 6px rgba(15, 23, 42, 0.04);
            transition: transform 0.18s ease, box-shadow 0.18s ease;
        }
        .tds-kpi-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 18px rgba(15, 23, 42, 0.08);
        }
        .tds-kpi-icon {
            width: 44px;
            height: 44px;
            border-radius: 10px;
            background: var(--icon-bg, #eef2ff);
            color: var(--accent, #4361ee);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.1rem;
            flex-shrink: 0;
        }
        .tds-kpi-label {
            font-size: 0.72rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #64748b;
            margin-bottom: 2px;
        }
        .tds-kpi-value {
            font-size: 1.35rem;
            font-weight: 700;
            color: #1e293b;
            line-height: 1.15;
        }

        /* Main Directory Card */
        .tds-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 4px 14px rgba(15, 23, 42, 0.05);
        }
        .tds-card-header {
            background: #5c646c;
            color: #ffffff !important;
            padding: 12px 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
        }
        .tds-card-header h5,
        .tds-card-header > h5 > i {
            color: #ffffff !important;
        }
        .tds-toolbar {
            background: #f8fafc;
            border-bottom: 1px solid #e2e8f0;
            padding: 12px 20px;
        }
        .tds-table-wrap {
            max-height: 62vh;
            overflow: auto;
        }
        .tds-table thead th {
            position: sticky;
            top: 0;
            z-index: 3;
            background-color: #495057 !important;
            color: #ffffff !important;
            font-size: 0.74rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            padding: 12px 14px;
            border-bottom: 2px solid #343a40;
            white-space: nowrap;
        }
        .tds-table tbody td {
            padding: 11px 14px;
            border-color: #edf2f7;
            vertical-align: middle;
        }
        .tds-table tbody tr:hover {
            background-color: #f1f5f9 !important;
        }
        .tds-table th.sticky-actions,
        .tds-table td.sticky-actions {
            position: sticky;
            right: 0;
            z-index: 2;
            background: #ffffff;
            box-shadow: -4px 0 8px rgba(0, 0, 0, 0.04);
        }
        .tds-table thead th.sticky-actions {
            z-index: 4;
            background: #495057 !important;
        }
        .tds-table tbody tr:hover td.sticky-actions {
            background: #f1f5f9;
        }
        .btn-action-edit {
            background: #eff6ff;
            color: #1d4ed8;
            border: 1px solid #bfdbfe;
            font-weight: 600;
            font-size: 0.78rem;
            padding: 4px 10px;
            border-radius: 6px;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            transition: all 0.15s ease;
        }
        .btn-action-edit:hover {
            background: #1d4ed8;
            color: #fff;
            border-color: #1d4ed8;
        }
        .btn-action-delete {
            background: #fef2f2;
            color: #dc2626;
            border: 1px solid #fecaca;
            font-weight: 600;
            font-size: 0.78rem;
            padding: 4px 10px;
            border-radius: 6px;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            transition: all 0.15s ease;
        }
        .btn-action-delete:hover {
            background: #dc2626;
            color: #fff;
            border-color: #dc2626;
        }
        @media (max-width: 992px) {
            .tds-kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        @media (max-width: 576px) {
            .tds-kpi-grid { grid-template-columns: 1fr; }
        }
        .table th {
            background-color: var(--ash, #6c757d) !important;
            color: white;
            border: none;
        }
        .table td {
            vertical-align: middle;
        }
        .card {
            box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
            border: 1px solid rgba(0, 0, 0, 0.125);
        }
        .btn-group-sm > .btn {
            padding: 0.25rem 0.5rem;
        }
        .address-cell {
            max-width: 200px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .salary-cell {
            text-align: right;
            font-weight: 500;
        }
        .tds-cell {
            text-align: center;
            font-weight: 500;
        }
        .tds-amount {
            font-size: 0.85em;
            color: #6c757d;
        }
        .form-container {
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
    </style>
</head>
<body>
    <?php if (file_exists('header.php')) require 'header.php'; ?>
    
    <div class="main-content">
        <?php if (!empty($_GET['msg'])): ?>
        <div class="alert alert-<?= h($_GET['type'] ?? 'info') ?> alert-dismissible fade show" role="alert">
            <?= h($_GET['msg']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>

        <?php if($mode === 'add' || $mode === 'edit'): ?>
        
        <!-- Add/Edit Form -->
        <div class="page-title-container">
            <h4 class="mb-0 text-white"><i class="fas fa-users me-2"></i><?= $mode === 'edit' ? 'Edit TDS Member' : 'Add New TDS Member' ?></h4>
            <a href="tds_master.php" class="btn btn-secondary btn-sm">
                <i class="fas fa-arrow-left me-1"></i> Back to List
            </a>
        </div>

        <div class="card">
            <div class="card-body">
                <form method="post" autocomplete="off" id="memberForm">
                    <input type="hidden" name="action" value="<?= $mode ?>">
                    <?php if($mode === 'edit'): ?>
                    <input type="hidden" name="id" value="<?= (int)($editMember['id'] ?? 0) ?>">
                    <?php endif; ?>

                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="member_id" class="form-label">ID <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="member_id" name="member_id" 
                                       value="<?= h($editMember['member_id'] ?? $formData['member_id'] ?? '') ?>" 
                                       placeholder="Enter ID" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="full_name" class="form-label">Name <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="full_name" name="full_name" 
                                       value="<?= h($editMember['full_name'] ?? $formData['full_name'] ?? '') ?>" 
                                       placeholder="Enter name" required>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-4">
                            <div class="mb-3">
                                <label for="mobile" class="form-label">Mobile <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="mobile" name="mobile" 
                                       value="<?= h($editMember['mobile'] ?? $formData['mobile'] ?? '') ?>" 
                                       placeholder="Enter 10-digit mobile number" 
                                       pattern="[0-9]{10}" maxlength="10" required>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="mb-3">
                                <label for="category" class="form-label">Category <span class="text-danger">*</span></label>
                                <select class="form-select" id="category" name="category" required>
                                    <option value="">Select Category</option>
                                    <option value="Audit" <?= (($editMember['category'] ?? $formData['category'] ?? '') === 'Audit') ? 'selected' : '' ?>>Audit</option>
                                    <option value="Consultant" <?= (($editMember['category'] ?? $formData['category'] ?? '') === 'Consultant') ? 'selected' : '' ?>>Consultant</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="mb-3">
                                <label for="registration_date" class="form-label">Registration Date <span class="text-danger">*</span></label>
                                <input type="date" class="form-control" id="registration_date" name="registration_date" 
                                       value="<?= h($editMember['registration_date'] ?? $formData['registration_date'] ?? '') ?>" required>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="email_id" class="form-label">Email ID <span class="text-danger">*</span></label>
                                <input type="email" class="form-control" id="email_id" name="email_id" 
                                       value="<?= h($editMember['email_id'] ?? $formData['email_id'] ?? '') ?>" 
                                       placeholder="Enter email address" required>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="mb-3">
                                <label for="salary" class="form-label">Salary (₹) <span class="text-danger">*</span></label>
                                <input type="number" class="form-control" id="salary" name="salary" 
                                       value="<?= h($editMember['salary'] ?? $formData['salary'] ?? '0') ?>" 
                                       placeholder="Enter salary" step="0.01" min="0" required>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="mb-3">
                                <label for="tds_per" class="form-label">TDS Percentage (%) <span class="text-danger">*</span></label>
                                <input type="number" class="form-control" id="tds_per" name="tds_per" 
                                       value="<?= h($editMember['tds_per'] ?? $formData['tds_per'] ?? '0') ?>" 
                                       placeholder="Enter TDS %" step="0.01" min="0" max="100" required>
                                <div class="form-text">0 to 100%</div>
                            </div>
                        </div>
                    </div>

                    <?php if($mode === 'edit' && isset($editMember['salary']) && isset($editMember['tds_per'])): ?>
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <div class="alert alert-info">
                                <strong>TDS Calculation:</strong><br>
                                Salary: ₹<?= number_format($editMember['salary'], 2) ?><br>
                                TDS Percentage: <?= $editMember['tds_per'] ?>%<br>
                                <strong>TDS Amount: ₹<?= number_format(($editMember['salary'] * $editMember['tds_per']) / 100, 2) ?></strong>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>

                    <div class="d-flex gap-2 mt-4">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save me-1"></i>
                            <?= $mode === 'edit' ? 'Update Member' : 'Save Member' ?>
                        </button>
                        <a href="tds_master.php" class="btn btn-outline-secondary">Cancel</a>
                    </div>
                </form>
            </div>
        </div>

        <?php else: ?>
        <?php
            $member_rows = [];
            $total_members = 0;
            $total_salary = 0;
            $total_tds = 0;
            if ($members && $members->num_rows > 0) {
                while ($mr = $members->fetch_assoc()) {
                    $member_rows[] = $mr;
                    $total_members++;
                    $total_salary += (float)$mr['salary'];
                    $total_tds += ((float)$mr['salary'] * (float)$mr['tds_per']) / 100;
                }
            }
            $net_amount = $total_salary - $total_tds;
        ?>

        <!-- View Mode -->
        <div class="page-title-container" style="background: linear-gradient(135deg, #6c757d 0%, #525960 100%) !important;">
            <div>
                <h4 class="mb-0 text-white" style="color: #ffffff !important;"><i class="fas fa-users me-2" style="color: #ffffff !important;"></i>TDS Members Master</h4>
                <p class="small mb-0" style="color: rgba(255,255,255,0.85) !important;">Manage TDS members, salary deductions, and registration status</p>
            </div>
            <div class="d-flex gap-2">
                <a href="tds_master.php?export_excel=1" class="btn btn-outline-light btn-sm px-3 py-2 fw-semibold" style="border-radius: 8px;"><i class="fas fa-file-excel me-1"></i> Export Excel</a>
                <button type="button" class="btn btn-info btn-sm px-3 py-2 fw-semibold text-white" data-bs-toggle="modal" data-bs-target="#importTdsModal" style="border-radius: 8px;"><i class="fas fa-file-import me-1"></i> Import Excel</button>
                <a href="tds_master.php?mode=add" class="btn btn-success btn-sm px-3 py-2 fw-semibold shadow-sm" style="border-radius: 8px;">
                    <i class="fas fa-plus me-1"></i> Add Member
                </a>
            </div>
        </div>

        <!-- KPI Summary Strip -->
        <div class="tds-kpi-grid">
            <div class="tds-kpi-card" style="--accent: #4361ee; --icon-bg: #e0e7ff; --card-bg: linear-gradient(135deg, #eef2ff 0%, #e0e7ff 100%);">
                <div class="tds-kpi-icon"><i class="fas fa-users"></i></div>
                <div>
                    <div class="tds-kpi-label">Total Members</div>
                    <div class="tds-kpi-value"><?= number_format($total_members) ?></div>
                </div>
            </div>
            <div class="tds-kpi-card" style="--accent: #10b981; --icon-bg: #d1fae5; --card-bg: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%);">
                <div class="tds-kpi-icon"><i class="fas fa-rupee-sign"></i></div>
                <div>
                    <div class="tds-kpi-label">Total Salary</div>
                    <div class="tds-kpi-value">₹<?= number_format($total_salary, 2) ?></div>
                </div>
            </div>
            <div class="tds-kpi-card" style="--accent: #ef4444; --icon-bg: #fee2e2; --card-bg: linear-gradient(135deg, #fef2f2 0%, #fee2e2 100%);">
                <div class="tds-kpi-icon"><i class="fas fa-percent"></i></div>
                <div>
                    <div class="tds-kpi-label">Total TDS</div>
                    <div class="tds-kpi-value">₹<?= number_format($total_tds, 2) ?></div>
                </div>
            </div>
            <div class="tds-kpi-card" style="--accent: #0ea5e9; --icon-bg: #cffafe; --card-bg: linear-gradient(135deg, #ecfeff 0%, #cffafe 100%);">
                <div class="tds-kpi-icon"><i class="fas fa-wallet"></i></div>
                <div>
                    <div class="tds-kpi-label">Net Amount</div>
                    <div class="tds-kpi-value">₹<?= number_format($net_amount, 2) ?></div>
                </div>
            </div>
        </div>

        <!-- Members Directory Card -->
        <div class="tds-card">
            <div class="tds-card-header">
                <h5 class="mb-0 fw-semibold d-flex align-items-center gap-2 text-white" style="font-size: 1rem; color: #ffffff !important;">
                    <i class="fas fa-list" style="color: #ffffff !important;"></i> All TDS Members
                </h5>
                <span class="badge bg-light text-dark px-3 py-2 rounded-pill fw-semibold">
                    <?= $total_members ?> Member<?= $total_members === 1 ? '' : 's' ?>
                </span>
            </div>

            <!-- Search and Filter Toolbar -->
            <div class="tds-toolbar">
                <form method="get" class="row g-2 align-items-center">
                    <div class="col-md-3">
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-white border-end-0 text-muted"><i class="fas fa-search"></i></span>
                            <input type="text" name="q" class="form-control border-start-0"
                                   placeholder="Search by name, ID, mobile, email..." value="<?= h($q) ?>">
                        </div>
                    </div>
                    <div class="col-md-2">
                        <select name="category" class="form-select form-select-sm">
                            <option value="">All Categories</option>
                            <option value="Audit" <?= $fcategory === 'Audit' ? 'selected' : '' ?>>Audit</option>
                            <option value="Consultant" <?= $fcategory === 'Consultant' ? 'selected' : '' ?>>Consultant</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="status" class="form-select form-select-sm">
                            <option value="">All Status</option>
                            <option value="Active" <?= $fstatus === 'Active' ? 'selected' : '' ?>>Active</option>
                            <option value="Inactive" <?= $fstatus === 'Inactive' ? 'selected' : '' ?>>Inactive</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="sort" class="form-select form-select-sm">
                            <option value="display_order" <?= $sort === 'display_order' ? 'selected' : '' ?>>Custom Order</option>
                            <option value="full_name" <?= $sort === 'full_name' ? 'selected' : '' ?>>Sort by Name</option>
                            <option value="member_id" <?= $sort === 'member_id' ? 'selected' : '' ?>>Sort by ID</option>
                            <option value="salary" <?= $sort === 'salary' ? 'selected' : '' ?>>Sort by Salary</option>
                            <option value="created_at" <?= $sort === 'created_at' ? 'selected' : '' ?>>Sort by Date</option>
                        </select>
                    </div>
                    <div class="col-md-3 d-flex align-items-center gap-2">
                        <button type="submit" class="btn btn-primary btn-sm text-nowrap px-3">
                            <i class="fas fa-filter me-1"></i> Apply Filters
                        </button>
                        <a href="tds_master.php" class="btn btn-outline-secondary btn-sm text-nowrap px-3">
                            <i class="fas fa-undo me-1"></i> Reset
                        </a>
                    </div>
                </form>
            </div>

            <div class="tds-table-wrap">
                <table class="table table-hover tds-table align-middle mb-0" id="tdsMasterTable">
                    <thead>
                        <tr>
                            <th width="60">S.No</th>
                            <th>ID</th>
                            <th>Name</th>
                            <th>Email ID</th>
                            <th>Mobile</th>
                            <th>Category</th>
                            <th width="110">Salary (₹)</th>
                            <th width="130">TDS % & Amount</th>
                            <th class="col-date">Reg Date</th>
                            <th width="100">Status</th>
                            <th width="170" class="sticky-actions text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if($total_members > 0): ?>
                            <?php $sno = 0; foreach($member_rows as $row): $sno++;
                                $tds_amount = ((float)$row['salary'] * (float)$row['tds_per']) / 100;
                            ?>
                            <tr data-id="<?= (int)$row['id'] ?>" draggable="true" class="reorder-row">
                                <td class="fw-semibold text-muted sno-cell"><span class="drag-handle" title="Drag to reorder"><i class="fas fa-grip-vertical"></i></span><span class="sno-num"><?= $sno ?></span></td>
                                <td class="text-nowrap">
                                    <span class="member-id-chip">
                                        <span class="member-id-dot"><i class="fas fa-id-badge"></i></span>
                                        <span class="member-id-code"><?= h($row['member_id']) ?></span>
                                    </span>
                                </td>
                                <td class="text-nowrap">
                                    <span class="fw-semibold text-dark"><?= h($row['full_name']) ?></span>
                                </td>
                                <td>
                                    <small><?= h($row['email_id']) ?></small>
                                </td>
                                <td class="text-nowrap"><?= h($row['mobile']) ?></td>
                                <td class="text-nowrap">
                                    <span class="badge <?= $row['category'] === 'Audit' ? 'bg-warning text-dark' : 'bg-info text-dark' ?>">
                                        <?= h($row['category']) ?>
                                    </span>
                                </td>
                                <td class="salary-cell text-nowrap fw-semibold">
                                    ₹<?= number_format((float)$row['salary'], 2) ?>
                                </td>
                                <td class="tds-cell text-nowrap">
                                    <span class="badge bg-danger"><?= h($row['tds_per']) ?>%</span>
                                    <div class="tds-amount">₹<?= number_format($tds_amount, 2) ?></div>
                                </td>
                                <td class="text-nowrap">
                                    <small class="text-muted"><?= h(formatDate($row['registration_date'])) ?></small>
                                </td>
                                <td class="text-nowrap">
                                    <form method="post" style="display:inline;">
                                        <input type="hidden" name="action" value="toggle">
                                        <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                        <button type="submit" class="btn btn-sm rounded-pill px-3 <?= $row['status'] === 'Active' ? 'btn-success' : 'btn-danger' ?>">
                                            <?= h($row['status']) ?>
                                        </button>
                                    </form>
                                </td>
                                <td class="sticky-actions text-center text-nowrap">
                                    <div class="d-inline-flex align-items-center gap-1">
                                        <a href="tds_master.php?mode=edit&id=<?= (int)$row['id'] ?>" 
                                           class="btn-action-edit" title="Edit Member">
                                            <i class="fas fa-edit"></i> Edit
                                        </a>
                                        <form method="post" style="display:inline;" 
                                              onsubmit="return confirm('Are you sure you want to delete <?= h($row['full_name']) ?>?')">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                            <button type="submit" class="btn-action-delete" title="Delete Member">
                                                <i class="fas fa-trash"></i> Delete
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="11" class="text-center py-5">
                                    <div class="text-muted">
                                        <i class="fas fa-users fa-3x mb-3"></i>
                                        <h5>No TDS members found</h5>
                                        <p class="mb-0 small">Get started by adding your first TDS member.</p>
                                        <a href="tds_master.php?mode=add" class="btn btn-primary mt-2">
                                            <i class="fas fa-plus me-1"></i> Add Member
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <?php endif; ?>
    </div>

    <?php tapasi_render_import_modal('importTdsModal', 'Import TDS Members', 'tds_master.php?sample_excel=1', ['Member ID', 'Full Name', 'Mobile (10 digits)', 'Category', 'Address', 'Email ID', 'Registration Date (YYYY-MM-DD)', 'Salary', 'TDS %', 'Status']); ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Auto-dismiss alerts after 5 seconds
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                setTimeout(() => {
                    if (alert.isConnected) {
                        const bsAlert = new bootstrap.Alert(alert);
                        bsAlert.close();
                    }
                }, 5000);
            });

            // Mobile number validation
            const mobileInput = document.getElementById('mobile');
            if (mobileInput) {
                mobileInput.addEventListener('input', function() {
                    this.value = this.value.replace(/[^0-9]/g, '');
                    if (this.value.length > 10) {
                        this.value = this.value.slice(0, 10);
                    }
                });
            }

            // Form validation
            const form = document.getElementById('memberForm');
            if (form) {
                form.addEventListener('submit', function(e) {
                    const category = document.getElementById('category').value;
                    if (!category) {
                        e.preventDefault();
                        alert('Please select a category');
                        return false;
                    }
                    return true;
                });
            }

            // Real-time TDS calculation
            const salaryInput = document.getElementById('salary');
            const tdsPerInput = document.getElementById('tds_per');
            
            function calculateTDS() {
                if (salaryInput && tdsPerInput) {
                    const salary = parseFloat(salaryInput.value) || 0;
                    const tdsPer = parseFloat(tdsPerInput.value) || 0;
                    const tdsAmount = (salary * tdsPer) / 100;
                    
                    // Update TDS amount display if exists
                    const tdsDisplay = document.getElementById('tdsAmountDisplay');
                    if (tdsDisplay) {
                        tdsDisplay.textContent = '₹' + tdsAmount.toFixed(2);
                    }
                }
            }
            
            if (salaryInput) salaryInput.addEventListener('input', calculateTDS);
            if (tdsPerInput) tdsPerInput.addEventListener('input', calculateTDS);
        });
    </script>
    <?php tapasi_render_drag_drop_table('#tdsMasterTable', 'tds_master.php'); ?>
</body>
</html>