<?php
require 'db.php';
if (session_status() === PHP_SESSION_NONE) { 
    session_start(); 
}

// Session guard for IT
if (!isset($_SESSION['itname']) && !isset($_SESSION['infoname']) && !isset($_SESSION['uid'])) { 
    header("Location: ../index.php"); 
    exit; 
}

// Include SimpleXLSX library (for Excel import)
$libPath = dirname(__DIR__) . '/simplexlsx-master/src/SimpleXLSX.php';
if (!file_exists($libPath)) $libPath = dirname(__DIR__) . '/simplexlsx-master/SimpleXLSX.php';
if (!file_exists($libPath)) $libPath = 'simplexlsx-master/src/SimpleXLSX.php';
if (!file_exists($libPath)) $libPath = 'simplexlsx-master/SimpleXLSX.php';

// Helper functions
if (!function_exists('h')) {
    function h($s) { 
        return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); 
    }
}

if (!function_exists('formatDate')) {
    function formatDate($d) {
        if (empty($d) || $d === '0000-00-00' || $d === '0000-00-00 00:00:00') return '—';
        return date('d-m-Y', strtotime($d));
    }
}

if (!function_exists('redirect_with')) {
    function redirect_with($params = []) {
        $base = 'error_entry_team.php';
        if (!empty($params)) $base .= '?' . http_build_query($params);
        header("Location: $base");
        exit;
    }
}

if (!function_exists('calculateFiscalWeek')) {
    function calculateFiscalWeek($dateStr) {
        if (!$dateStr) return '';
        try {
            $d = new DateTime($dateStr);
            $year = (int)$d->format('Y');
            $month = (int)$d->format('m');
            $fiscalStart = ($month < 4) ? new DateTime(($year - 1) . '-04-01') : new DateTime($year . '-04-01');
            if ($d < $fiscalStart) return 'Week 1';
            $cur = clone $fiscalStart;
            $sundays = 0;
            while ($cur < $d) {
                if ($cur->format('w') == 0) $sundays++;
                $cur->modify('+1 day');
            }
            return 'Week ' . (1 + $sundays);
        } catch (Exception $e) {
            return 'Week 1';
        }
    }
}

// Dropdown data
$employees = $mysqli->query("SELECT employee_name FROM employee_master WHERE status = 'Active' ORDER BY employee_name ASC");
$clients = $mysqli->query("SELECT DISTINCT client_name FROM client_master WHERE status = 'Active' AND client_name IS NOT NULL AND client_name != '' ORDER BY client_name");
$departments_from_master = $mysqli->query("SELECT team_name AS department_name FROM team_master WHERE status = 'Active' ORDER BY team_name");

// Handle Excel / CSV Import
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && ($_POST['action'] === 'import' || $_POST['action'] === 'import_excel')) {
    if (isset($_FILES['excel_file']) && $_FILES['excel_file']['error'] === 0) {
        $ext = strtolower(pathinfo($_FILES['excel_file']['name'], PATHINFO_EXTENSION));
        $rows = [];
        $parse_error = '';

        if ($ext === 'csv') {
            if (($handle = fopen($_FILES['excel_file']['tmp_name'], "r")) !== FALSE) {
                $bom = fread($handle, 3);
                if ($bom !== "\xEF\xBB\xBF") rewind($handle);
                while (($data = fgetcsv($handle, 10000, ",")) !== FALSE) {
                    $rows[] = $data;
                }
                fclose($handle);
            } else {
                $parse_error = "Failed to open CSV file.";
            }
        } else {
            if (!file_exists($libPath)) {
                redirect_with(['msg' => 'SimpleXLSX library not found.', 'type' => 'danger']);
            }
            require_once $libPath;
            $xlsx = Shuchkin\SimpleXLSX::parse($_FILES['excel_file']['tmp_name']);
            if ($xlsx) {
                $rows = $xlsx->rows();
            } else {
                $parse_error = \Shuchkin\SimpleXLSX::parseError();
            }
        }

        if (!empty($rows)) {
            $count_added = 0;
            $count_skipped = 0;
            $errors = [];

            foreach ($rows as $k => $r) {
                if ($k === 0) continue; // Header row
                $sno               = trim($r[0] ?? '');
                $week              = trim($r[1] ?? '');
                $error_date        = trim($r[2] ?? '');
                $team              = trim($r[3] ?? '');
                $department        = trim($r[4] ?? '');
                $error_taken_by    = trim($r[5] ?? '');
                $internal_external = trim($r[6] ?? '');
                $client_name       = trim($r[7] ?? '');
                $article           = trim($r[8] ?? '');
                $error_type        = trim($r[9] ?? '');
                $error_subtype     = trim($r[10] ?? '');
                $yn                = trim($r[11] ?? '');
                $error_made_by     = trim($r[12] ?? '');
                $reason            = trim($r[13] ?? '');

                $formatted_date = !empty($error_date) ? date('Y-m-d', strtotime($error_date)) : null;

                if (empty($week) || empty($client_name)) {
                    $count_skipped++;
                    continue;
                }

                $stmt = $mysqli->prepare("INSERT INTO error_log 
                    (week, error_date, team, department, error_taken_by, internal_external, client_name, article, error_type, error_subtype, yn, error_made_by, reason, error_photo, status, created_date) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, '', 'Active', NOW())");
                $stmt->bind_param("sssssssssssss", 
                    $week, $formatted_date, $team, $department, $error_taken_by, $internal_external, $client_name, $article, $error_type, $error_subtype, $yn, $error_made_by, $reason);

                if ($stmt->execute()) {
                    $count_added++;
                } else {
                    $count_skipped++;
                }
                $stmt->close();
            }
            redirect_with(['msg' => "Import completed: $count_added added, $count_skipped skipped.", 'type' => 'success']);
        } else {
            redirect_with(['msg' => 'Failed to parse file: ' . ($parse_error ?: 'No data found'), 'type' => 'danger']);
        }
    } else {
        redirect_with(['msg' => 'Please select a valid CSV/Excel file.', 'type' => 'danger']);
    }
}

// Handle Form Submissions (Add / Edit / Delete)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add' || $action === 'edit') {
        $week               = trim($_POST['week'] ?? '');
        $error_date         = trim($_POST['error_date'] ?? $_POST['date'] ?? '');
        $team               = trim($_POST['team'] ?? 'IT');
        $department         = trim($_POST['department'] ?? 'IT');
        $error_taken_by     = trim($_POST['error_taken_by'] ?? '');
        $internal_external  = trim($_POST['internal_external'] ?? '');
        $client_name        = trim($_POST['client_name'] ?? $_POST['client'] ?? '');
        $article            = trim($_POST['article'] ?? '');
        $error_type         = trim($_POST['error_type'] ?? $_POST['type_of_errors'] ?? '');
        $error_subtype      = trim($_POST['error_subtype'] ?? '');
        $yn                 = trim($_POST['yn'] ?? '');
        $error_made_by      = trim($_POST['error_made_by'] ?? $_POST['team_error_made_by'] ?? '');
        $reason             = trim($_POST['reason'] ?? $_POST['reason_for_errors'] ?? '');

        $formatted_date = !empty($error_date) ? date('Y-m-d', strtotime($error_date)) : null;

        if ($week === '' || $client_name === '') {
            redirect_with(['msg' => 'Week and Client Name are required.', 'type' => 'danger']);
        }

        // Photo Upload
        $error_photo = '';
        if (isset($_FILES['error_photo']) && $_FILES['error_photo']['error'] === UPLOAD_ERR_OK) {
            $uploadDir = 'uploads/error_photos/';
            if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);
            $ext = pathinfo($_FILES['error_photo']['name'], PATHINFO_EXTENSION);
            $error_photo = 'err_' . time() . '_' . rand(1000, 9999) . '.' . $ext;
            if (!move_uploaded_file($_FILES['error_photo']['tmp_name'], $uploadDir . $error_photo)) {
                $error_photo = '';
            }
        }

        if ($action === 'add') {
            $stmt = $mysqli->prepare("INSERT INTO error_log 
                (week, error_date, team, department, error_taken_by, internal_external, client_name, article, error_type, error_subtype, yn, error_made_by, reason, error_photo, status, created_date) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Active', NOW())");
            $stmt->bind_param("ssssssssssssss", $week, $formatted_date, $team, $department, $error_taken_by, $internal_external, $client_name, $article, $error_type, $error_subtype, $yn, $error_made_by, $reason, $error_photo);
            if ($stmt->execute()) {
                redirect_with(['msg' => "Error log entry added successfully", 'type' => 'success']);
            } else {
                redirect_with(['msg' => "Error adding entry: " . $stmt->error, 'type' => 'danger']);
            }
            $stmt->close();
        }

        if ($action === 'edit') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id > 0) {
                if ($error_photo !== '') {
                    $stmt = $mysqli->prepare("UPDATE error_log SET 
                        week = ?, error_date = ?, team = ?, department = ?, error_taken_by = ?, internal_external = ?, client_name = ?, article = ?, error_type = ?, error_subtype = ?, yn = ?, error_made_by = ?, reason = ?, error_photo = ? 
                        WHERE id = ?");
                    $stmt->bind_param("ssssssssssssssi", $week, $formatted_date, $team, $department, $error_taken_by, $internal_external, $client_name, $article, $error_type, $error_subtype, $yn, $error_made_by, $reason, $error_photo, $id);
                } else {
                    $stmt = $mysqli->prepare("UPDATE error_log SET 
                        week = ?, error_date = ?, team = ?, department = ?, error_taken_by = ?, internal_external = ?, client_name = ?, article = ?, error_type = ?, error_subtype = ?, yn = ?, error_made_by = ?, reason = ? 
                        WHERE id = ?");
                    $stmt->bind_param("sssssssssssssi", $week, $formatted_date, $team, $department, $error_taken_by, $internal_external, $client_name, $article, $error_type, $error_subtype, $yn, $error_made_by, $reason, $id);
                }
                if ($stmt->execute()) {
                    redirect_with(['msg' => "Error log updated successfully", 'type' => 'success']);
                } else {
                    redirect_with(['msg' => "Error updating entry: " . $stmt->error, 'type' => 'danger']);
                }
                $stmt->close();
            }
        }
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $del = $mysqli->prepare("DELETE FROM error_log WHERE id = ?");
            $del->bind_param("i", $id);
            if ($del->execute()) {
                redirect_with(['msg' => "Error log entry deleted successfully", 'type' => 'success']);
            } else {
                redirect_with(['msg' => "Error deleting entry: " . $del->error, 'type' => 'danger']);
            }
            $del->close();
        }
    }
}

// Mode
$mode = $_GET['mode'] ?? 'view';
$editEntry = null;

if ($mode === 'edit') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id > 0) {
        $stmt = $mysqli->prepare("SELECT * FROM error_log WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $editEntry = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($editEntry && !empty($editEntry['error_date'])) {
            $editEntry['date'] = date('d-m-Y', strtotime($editEntry['error_date']));
        }
    }
    if (!$editEntry) $mode = 'view';
}

// Search and Filter variables (matching Sales/error_entry.php)
$q                     = trim($_GET['q'] ?? '');
$filter_client         = trim($_GET['client_name'] ?? '');
$filter_team           = trim($_GET['team'] ?? '');
$filter_department     = trim($_GET['department'] ?? '');
$filter_error_type     = trim($_GET['error_type'] ?? '');
$filter_yn             = trim($_GET['yn'] ?? '');
$filter_error_made_by  = trim($_GET['error_made_by'] ?? '');
$filter_error_taken_by = trim($_GET['error_taken_by'] ?? '');
$filter_from_month     = trim($_GET['from_month'] ?? '');
$filter_to_month       = trim($_GET['to_month'] ?? '');

// Build SQL query on error_log table
$sql = "SELECT id, week, error_date, team, department, error_taken_by, internal_external, client_name, article, error_type, error_subtype, yn, error_made_by, reason, error_photo, status, created_date 
        FROM error_log";
$cond = [];
$params = [];
$types = '';

if ($q !== '') {
    $cond[] = "(client_name LIKE ? OR error_taken_by LIKE ? OR error_made_by LIKE ? OR error_type LIKE ? OR reason LIKE ? OR department LIKE ? OR team LIKE ? OR article LIKE ?)";
    $like = "%$q%";
    $params = array_merge($params, [$like, $like, $like, $like, $like, $like, $like, $like]);
    $types .= 'ssssssss';
}

if ($filter_client !== '') {
    $cond[] = "client_name = ?";
    $params[] = $filter_client;
    $types .= 's';
}

if ($filter_team !== '') {
    $cond[] = "team = ?";
    $params[] = $filter_team;
    $types .= 's';
}

if ($filter_department !== '') {
    $cond[] = "department = ?";
    $params[] = $filter_department;
    $types .= 's';
}

if ($filter_error_type !== '') {
    $cond[] = "error_type = ?";
    $params[] = $filter_error_type;
    $types .= 's';
}

if ($filter_yn === 'Yes' || $filter_yn === 'No') {
    $cond[] = "yn = ?";
    $params[] = $filter_yn;
    $types .= 's';
}

if ($filter_error_made_by !== '') {
    $cond[] = "error_made_by = ?";
    $params[] = $filter_error_made_by;
    $types .= 's';
}

if ($filter_error_taken_by !== '') {
    $cond[] = "error_taken_by = ?";
    $params[] = $filter_error_taken_by;
    $types .= 's';
}

if ($filter_from_month !== '') {
    $cond[] = "DATE_FORMAT(error_date, '%Y-%m') >= ?";
    $params[] = $filter_from_month;
    $types .= 's';
}

if ($filter_to_month !== '') {
    $cond[] = "DATE_FORMAT(error_date, '%Y-%m') <= ?";
    $params[] = $filter_to_month;
    $types .= 's';
}

if (!empty($cond)) {
    $sql .= " WHERE " . implode(" AND ", $cond);
}

$sql .= " ORDER BY error_date DESC, id DESC";

if (!empty($types)) {
    $stmt = $mysqli->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $entries = $stmt->get_result();
} else {
    $entries = $mysqli->query($sql);
}

// Get unique values for filter dropdowns
$unique_clients = $mysqli->query("SELECT DISTINCT client_name FROM error_log WHERE client_name != '' ORDER BY client_name");
$unique_made_by = $mysqli->query("SELECT DISTINCT error_made_by FROM error_log WHERE error_made_by != '' ORDER BY error_made_by");
$unique_taken_by = $mysqli->query("SELECT DISTINCT error_taken_by FROM error_log WHERE error_taken_by != '' ORDER BY error_taken_by");
$unique_months = $mysqli->query("SELECT DISTINCT DATE_FORMAT(error_date, '%Y-%m') as ym, DATE_FORMAT(error_date, '%M (%Y)') as label FROM error_log WHERE error_date IS NOT NULL AND YEAR(error_date) > 0 ORDER BY ym DESC");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Article Error Management - IT</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <style>
        /* Ash Page Header Banner (Matching Navbar Color) */
        .page-title-container {
            background-color: #6c757d !important;
            background: #6c757d !important;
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
            color: #ffffff !important;
        }

        body {
            background-color: #f8f9fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .main-content {
            padding: 20px;
            max-width: 1800px;
            margin: 75px auto 0 auto;
        }
        .main-content .alert {
            margin-top: 10px;
            margin-bottom: 20px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
            border-radius: 8px;
        }
        .table thead th {
            background-color: #707981 !important;
            font-weight: bold;
            font-size: 0.85rem;
            text-transform: uppercase;
            letter-spacing: 0.025em;
            color: white !important;
            padding: 0.8rem 0.5rem;
            border: 1px solid #5a6268 !important;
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
        .form-label {
            font-weight: 500;
        }
        .select2-container--default .select2-selection--single {
            height: 38px;
            padding: 5px;
            border: 1px solid #ced4da;
        }
        .badge {
            font-size: 0.85em;
        }
        .table-responsive {
            max-height: 600px;
            overflow-y: auto;
            overflow-x: auto;
        }
        #errorLogTable th:last-child,
        #errorLogTable td:last-child {
            position: sticky;
            right: 0;
            z-index: 2;
            box-shadow: -2px 0 6px rgba(0, 0, 0, 0.08);
        }
        #errorLogTable thead th:last-child {
            z-index: 4;
            background-color: #6c757d !important;
            color: #ffffff !important;
        }
        #errorLogTable tbody td:last-child {
            background-color: #ffffff;
        }
        #errorLogTable tbody tr:nth-of-type(even) td:last-child {
            background-color: #f8f9fa;
        }
        #errorLogTable tbody tr:hover td:last-child {
            background-color: #eceff1;
        }
    </style>
    <!-- Global Tapasi Stylesheet -->
    <link rel="stylesheet" href="../custom_style.css">
</head>
<body>
    <?php require 'header.php'; ?>
    
    <div class="main-content">
        <?php if (!empty($_GET['msg'])): ?>
        <div class="alert alert-<?= h($_GET['type'] ?? 'info') ?> alert-dismissible fade show" role="alert">
            <?= h($_GET['msg']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>

        <?php if ($mode === 'add' || $mode === 'edit'): ?>
        
        <!-- Add / Edit Form -->
        <div class="page-title-container" style="background-color: #6c757d !important; background: #6c757d !important; color: #ffffff !important; padding: 12px 20px !important; border-radius: 12px !important; margin-bottom: 20px !important; display: flex !important; justify-content: space-between !important; align-items: center !important;">
            <h4 class="mb-0 text-white" style="color: #ffffff !important;"><i class="fas fa-file-alt me-2"></i><?= $mode === 'edit' ? 'Edit Error Log Entry' : 'Add New Error Log Entry' ?></h4>
            <a href="error_entry_team.php" class="btn btn-secondary btn-sm">
                <i class="fas fa-arrow-left me-1"></i> Back to List
            </a>
        </div>

        <div class="card mb-4">
            <div class="card-body">
                <form method="post" enctype="multipart/form-data" autocomplete="off" id="errorLogForm">
                    <input type="hidden" name="action" value="<?= $mode ?>">
                    <?php if ($mode === 'edit'): ?>
                    <input type="hidden" name="id" value="<?= (int)($editEntry['id'] ?? 0) ?>">
                    <?php endif; ?>

                    <!-- Row 1 -->
                    <div class="row">
                        <div class="col-md-3">
                            <div class="mb-3">
                                <label for="week" class="form-label">Week <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="week" name="week" 
                                       value="<?= h($editEntry['week'] ?? ($mode === 'add' ? calculateFiscalWeek(date('Y-m-d')) : '')) ?>" 
                                       placeholder="e.g., Week 1, Jan-2024" required>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="mb-3">
                                <label for="date" class="form-label">Date</label>
                                <input type="date" class="form-control" id="date" name="error_date" 
                                       value="<?= h($editEntry['error_date'] ?? ($mode === 'add' ? date('Y-m-d') : '')) ?>">
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="mb-3">
                                <label for="team" class="form-label">Team</label>
                                <select class="form-control select2" id="team" name="team">
                                    <option value="IT" <?= ($editEntry['team'] ?? 'IT') === 'IT' ? 'selected' : '' ?>>IT</option>
                                    <option value="WK" <?= ($editEntry['team'] ?? '') === 'WK' ? 'selected' : '' ?>>WK</option>
                                    <option value="UQ" <?= ($editEntry['team'] ?? '') === 'UQ' ? 'selected' : '' ?>>UQ</option>
                                    <option value="XML" <?= ($editEntry['team'] ?? '') === 'XML' ? 'selected' : '' ?>>XML</option>
                                    <option value="Sales" <?= ($editEntry['team'] ?? '') === 'Sales' ? 'selected' : '' ?>>Sales</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="mb-3">
                                <label for="department" class="form-label">Department</label>
                                <select class="form-control select2" id="department" name="department">
                                    <option value="All team" <?= ($editEntry['department'] ?? '') === 'All team' ? 'selected' : '' ?>>All team</option>
                                    <option value="IT" <?= ($editEntry['department'] ?? 'IT') === 'IT' ? 'selected' : '' ?>>IT</option>
                                    <option value="XML" <?= ($editEntry['department'] ?? '') === 'XML' ? 'selected' : '' ?>>XML</option>
                                    <option value="AP" <?= ($editEntry['department'] ?? '') === 'AP' ? 'selected' : '' ?>>AP</option>
                                    <option value="Development" <?= ($editEntry['department'] ?? '') === 'Development' ? 'selected' : '' ?>>Development</option>
                                    <option value="FREELANCER" <?= ($editEntry['department'] ?? '') === 'FREELANCER' ? 'selected' : '' ?>>FREELANCER</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- Row 2 -->
                    <div class="row">
                        <div class="col-md-3">
                            <div class="mb-3">
                                <label for="error_taken_by" class="form-label">Error Taken By</label>
                                <input type="text" class="form-control" id="error_taken_by" name="error_taken_by" 
                                       value="<?= h($editEntry['error_taken_by'] ?? '') ?>" placeholder="e.g. Sales">
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="mb-3">
                                <label for="internal_external" class="form-label">Internal / External</label>
                                <select class="form-select" id="internal_external" name="internal_external">
                                    <option value="">Select</option>
                                    <option value="Internal" <?= ($editEntry['internal_external'] ?? '') === 'Internal' ? 'selected' : '' ?>>Internal</option>
                                    <option value="External" <?= ($editEntry['internal_external'] ?? '') === 'External' ? 'selected' : '' ?>>External</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="mb-3">
                                <label for="client_name" class="form-label">Client Name <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="client_name" name="client_name" 
                                       value="<?= h($editEntry['client_name'] ?? '') ?>" placeholder="Client name" required>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="mb-3">
                                <label for="article" class="form-label">Article</label>
                                <input type="text" class="form-control" id="article" name="article" 
                                       value="<?= h($editEntry['article'] ?? '') ?>" placeholder="Article name / ID">
                            </div>
                        </div>
                    </div>

                    <!-- Row 3 -->
                    <div class="row">
                        <div class="col-md-3">
                            <div class="mb-3">
                                <label for="error_type" class="form-label">Error Type</label>
                                <input type="text" class="form-control" id="error_type" name="error_type" 
                                       value="<?= h($editEntry['error_type'] ?? '') ?>" placeholder="e.g. Technical Issue">
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="mb-3">
                                <label for="error_subtype" class="form-label">Error Subtype</label>
                                <input type="text" class="form-control" id="error_subtype" name="error_subtype" 
                                       value="<?= h($editEntry['error_subtype'] ?? '') ?>" placeholder="e.g. Missed out Crx">
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="mb-3">
                                <label for="yn" class="form-label">Y / N</label>
                                <select class="form-select" id="yn" name="yn">
                                    <option value="">Select</option>
                                    <option value="Yes" <?= ($editEntry['yn'] ?? '') === 'Yes' ? 'selected' : '' ?>>Yes</option>
                                    <option value="No" <?= ($editEntry['yn'] ?? '') === 'No' ? 'selected' : '' ?>>No</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="mb-3">
                                <label for="error_made_by" class="form-label">Error Made By</label>
                                <input type="text" class="form-control" id="error_made_by" name="error_made_by" 
                                       value="<?= h($editEntry['error_made_by'] ?? '') ?>" placeholder="Person name">
                            </div>
                        </div>
                    </div>

                    <!-- Row 4 -->
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="reason" class="form-label">Reason / Comment</label>
                                <textarea class="form-control" id="reason" name="reason" rows="2" placeholder="Describe the error or reason"><?= h($editEntry['reason'] ?? '') ?></textarea>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="error_photo" class="form-label">Photo / Attachment</label>
                                <input type="file" class="form-control" id="error_photo" name="error_photo" accept="image/*">
                                <?php if (!empty($editEntry['error_photo'])): ?>
                                <small class="text-muted mt-1 d-block">Current: <?= h($editEntry['error_photo']) ?></small>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex justify-content-end gap-2">
                        <a href="error_entry_team.php" class="btn btn-secondary">Cancel</a>
                        <button type="submit" class="btn btn-primary"><?= $mode === 'edit' ? 'Update Entry' : 'Save Entry' ?></button>
                    </div>
                </form>
            </div>
        </div>

        <?php else: ?>

        <!-- View Mode: Exact UI matching Executive Screenshot -->
        <div class="page-title-container" style="background-color: #6c757d !important; background: #6c757d !important; color: #ffffff !important; padding: 12px 20px !important; border-radius: 12px !important; margin-bottom: 20px !important; display: flex !important; justify-content: space-between !important; align-items: center !important;">
            <h4 class="mb-0 text-white" style="color: #ffffff !important;"><i class="fas fa-file-alt me-2"></i>Error Logs</h4>
        </div>

        <!-- Search and Filter Form -->
        <div class="card mb-4">
            <div class="card-body">
                <!-- Action Buttons on Top Right -->
                <div class="d-flex justify-content-end mb-2 gap-2">
                    <button type="button" class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#importExcelModal">
                        <i class="fas fa-file-import me-1"></i> Import Excel
                    </button>
                    <button type="button" class="btn btn-success btn-sm" onclick="exportToExcel()">
                        <i class="fas fa-file-excel me-1"></i> Export Excel
                    </button>
                    <a href="error_entry_team.php?mode=add" class="btn btn-primary btn-sm">
                        <i class="fas fa-plus me-1"></i> Add New
                    </a>
                </div>
                
                <form method="get" class="row g-3 align-items-center" id="searchForm">
                    <div class="col-md-2">
                        <select name="client_name" class="form-select form-select-sm">
                            <option value="">Sort by Client</option>
                            <?php if($unique_clients && $unique_clients->num_rows > 0): $unique_clients->data_seek(0); while($client = $unique_clients->fetch_assoc()): ?>
                                <option value="<?= h($client['client_name']) ?>" <?= $filter_client === $client['client_name'] ? 'selected' : '' ?>><?= h($client['client_name']) ?></option>
                            <?php endwhile; endif; ?>
                        </select>
                    </div>
                    
                    <!-- SORT BY TEAM -->
                    <div class="col-md-2">
                        <select name="team" class="form-select form-select-sm">
                            <option value="">Sort by Team</option>
                            <option value="WK" <?= $filter_team === 'WK' ? 'selected' : '' ?>>WK</option>
                            <option value="UQ" <?= $filter_team === 'UQ' ? 'selected' : '' ?>>UQ</option>
                        </select>
                    </div>

                    <!-- SORT BY DEPT -->
                    <div class="col-md-2">
                        <select name="department" class="form-select form-select-sm">
                            <option value="">Sort by Dept</option>
                            <option value="All team" <?= $filter_department === 'All team' ? 'selected' : '' ?>>All team</option>
                            <?php if($departments_from_master && $departments_from_master->num_rows > 0): $departments_from_master->data_seek(0); while($dept_row = $departments_from_master->fetch_assoc()): ?>
                                <option value="<?= h($dept_row['department_name']) ?>" <?= $filter_department === $dept_row['department_name'] ? 'selected' : '' ?>><?= h($dept_row['department_name']) ?></option>
                            <?php endwhile; endif; ?>
                        </select>
                    </div>

                    <div class="col-md-2">
                        <select name="error_type" class="form-select form-select-sm">
                            <option value="">Sort by Error Types</option>
                            <?php 
                                $types_list = ['NA', 'Acknowledgement Issue', 'Technical Issue', 'Missed TAT'];
                                foreach($types_list as $type): 
                            ?>
                                <option value="<?= h($type) ?>" <?= $filter_error_type === $type ? 'selected' : '' ?>><?= h($type) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="col-md-2">
                        <select name="yn" class="form-select form-select-sm">
                            <option value="">Sort by Y/N</option>
                            <option value="Yes" <?= $filter_yn === 'Yes' ? 'selected' : '' ?>>Yes</option>
                            <option value="No" <?= $filter_yn === 'No' ? 'selected' : '' ?>>No</option>
                        </select>
                    </div>

                    <div class="col-md-2">
                        <select name="error_made_by" class="form-select form-select-sm">
                            <option value="">Sort by Error Made By</option>
                            <?php if($unique_made_by && $unique_made_by->num_rows > 0): $unique_made_by->data_seek(0); while($mb = $unique_made_by->fetch_assoc()): ?>
                                <option value="<?= h($mb['error_made_by']) ?>" <?= $filter_error_made_by === $mb['error_made_by'] ? 'selected' : '' ?>><?= h($mb['error_made_by']) ?></option>
                            <?php endwhile; endif; ?>
                        </select>
                    </div>

                    <div class="col-md-2">
                        <select name="error_taken_by" class="form-select form-select-sm">
                            <option value="">Sort by Error Taken By</option>
                            <?php if($unique_taken_by && $unique_taken_by->num_rows > 0): $unique_taken_by->data_seek(0); while($tb = $unique_taken_by->fetch_assoc()): ?>
                                <option value="<?= h($tb['error_taken_by']) ?>" <?= $filter_error_taken_by === $tb['error_taken_by'] ? 'selected' : '' ?>><?= h($tb['error_taken_by']) ?></option>
                            <?php endwhile; endif; ?>
                        </select>
                    </div>

                    <div class="col-md-2">
                        <select name="from_month" class="form-select form-select-sm">
                            <option value="">From Month</option>
                            <?php if($unique_months && $unique_months->num_rows > 0): $unique_months->data_seek(0); while($m = $unique_months->fetch_assoc()): ?>
                                <option value="<?= h($m['ym']) ?>" <?= $filter_from_month === $m['ym'] ? 'selected' : '' ?>><?= h($m['label']) ?></option>
                            <?php endwhile; endif; ?>
                        </select>
                    </div>

                    <div class="col-md-2">
                        <select name="to_month" class="form-select form-select-sm">
                            <option value="">To Month</option>
                            <?php if($unique_months && $unique_months->num_rows > 0): $unique_months->data_seek(0); while($m = $unique_months->fetch_assoc()): ?>
                                <option value="<?= h($m['ym']) ?>" <?= $filter_to_month === $m['ym'] ? 'selected' : '' ?>><?= h($m['label']) ?></option>
                            <?php endwhile; endif; ?>
                        </select>
                    </div>
                    
                    <div class="col-md-2 d-flex gap-1">
                        <button type="submit" class="btn btn-primary btn-sm flex-grow-1 text-nowrap">
                            <i class="fas fa-filter me-1"></i> Apply Filters
                        </button>
                        <a href="<?= h(basename($_SERVER['PHP_SELF'])) ?>" class="btn btn-outline-secondary btn-sm flex-grow-1 text-nowrap">
                            <i class="fas fa-undo me-1"></i> Reset
                        </a>
                    </div>
                </form>
            </div>
        </div>

        <!-- Import Excel Modal -->
        <div class="modal fade" id="importExcelModal" tabindex="-1" aria-labelledby="importExcelModalLabel" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <form action="error_entry_team.php" method="post" enctype="multipart/form-data">
                        <div class="modal-header text-white" style="background-color: #6c757d !important; background: #6c757d !important;">
                            <h5 class="modal-title text-white" id="importExcelModalLabel"><i class="fas fa-file-import me-2"></i>Import Excel File</h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <input type="hidden" name="action" value="import">
                            <div class="mb-3">
                                <label for="excel_file" class="form-label">Choose File (.csv, .xlsx, .xls)</label>
                                <input class="form-control" type="file" id="excel_file" name="excel_file" accept=".csv, .xlsx, .xls" required>
                                <div class="form-text mt-2">Select the file to upload (CSV format is highly recommended).</div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-success"><i class="fas fa-upload me-1"></i> Upload</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Error Logs Table (Exact UI matching Executive Screenshot) -->
        <div class="card">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" id="errorLogTable">
                        <thead>
                            <tr>
                                <th>S.NO</th>
                                <th>WEEK</th>
                                <th>DATE</th>
                                <th>TEAM</th>
                                <th>DEPARTMENT</th>
                                <th>ERROR TAKEN BY</th>
                                <th>INTERNAL / EXTERNAL</th>
                                <th>CLIENT NAME</th>
                                <th>ARTICLE</th>
                                <th>ERROR TYPE</th>
                                <th>ERROR SUBTYPE</th>
                                <th>Y/N</th>
                                <th>ERROR MADE BY</th>
                                <th>REASON FOR ERRORS</th>
                                <th class="text-center export-remove">PHOTO</th>
                                <th class="text-center export-remove">ACTIONS</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($entries && $entries->num_rows > 0): ?>
                                <?php $counter = 1; ?>
                                <?php while ($row = $entries->fetch_assoc()): ?>
                                <tr>
                                    <td class="fw-bold"><?= $counter++ ?></td>
                                    <td><span class="badge bg-primary"><?= h($row['week']) ?></span></td>
                                    <td><small class="text-muted"><?= h(formatDate($row['error_date'])) ?></small></td>
                                    <td><?= !empty($row['team']) ? '<span class="badge bg-secondary">' . h($row['team']) . '</span>' : '—' ?></td>
                                    <td><?= !empty($row['department']) ? '<span class="badge bg-secondary">' . h($row['department']) . '</span>' : '—' ?></td>
                                    <td><?= h($row['error_taken_by'] ?: '—') ?></td>
                                    <td><?= h($row['internal_external'] ?: '—') ?></td>
                                    <td><span class="fw-semibold"><?= h($row['client_name']) ?></span></td>
                                    <td><?= h($row['article'] ?: '—') ?></td>
                                    <td><?= h($row['error_type'] ?: '—') ?></td>
                                    <td>
                                        <?php if (!empty($row['error_subtype'])): ?>
                                            <span class="badge bg-info text-dark"><?= h($row['error_subtype']) ?></span>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($row['yn'] === 'Yes'): ?>
                                            <span class="badge bg-success">Yes</span>
                                        <?php elseif ($row['yn'] === 'No'): ?>
                                            <span class="badge bg-danger">No</span>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= h($row['error_made_by'] ?: '—') ?></td>
                                    <td><?= h($row['reason'] ?: '—') ?></td>
                                    
                                    <!-- Photo Column -->
                                    <td class="text-center export-remove">
                                        <?php if (!empty($row['error_photo'])): 
                                            $photo_src = 'uploads/error_photos/' . $row['error_photo'];
                                            if (!file_exists(__DIR__ . '/' . $photo_src) && file_exists(dirname(__DIR__) . '/Sales/' . $photo_src)) {
                                                $photo_src = '../Sales/' . $photo_src;
                                            }
                                        ?>
                                            <a href="<?= h($photo_src) ?>" target="_blank" class="btn btn-sm btn-outline-info" title="View Image">
                                                <i class="fas fa-image"></i>
                                            </a>
                                        <?php else: ?>
                                            <span class="text-muted"><i class="fas fa-image text-black-50"></i></span>
                                        <?php endif; ?>
                                    </td>

                                    <!-- Actions Column -->
                                    <td class="text-center export-remove">
                                        <div class="btn-group btn-group-sm" role="group">
                                            <a href="error_entry_team.php?mode=edit&id=<?= (int)$row['id'] ?>" class="btn btn-warning" title="Edit Entry">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            <form method="post" class="d-inline" onsubmit="return confirm('Are you sure you want to delete this error log entry?');">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                                <button type="submit" class="btn btn-danger" title="Delete Entry">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="16" class="text-center text-muted py-4">No error log entries found.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <?php endif; ?>
    </div>

    <!-- Scripts -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js"></script>
    <script>
        function updateWeekFromDate() {
            const dateInput = document.getElementById('date') || document.getElementById('error_date');
            const weekInput = document.getElementById('week');
            if (!dateInput || !weekInput) return;
            
            const dateVal = dateInput.value;
            if (dateVal) {
                const parts = dateVal.split('-');
                if (parts.length === 3) {
                    const y = parseInt(parts[0], 10);
                    const m = parseInt(parts[1], 10);
                    const d = parseInt(parts[2], 10);
                    
                    let fiscalStartYear = (m < 4) ? y - 1 : y;
                    const fiscalStart = new Date(fiscalStartYear, 3, 1);
                    const targetDate = new Date(y, m - 1, d);
                    
                    if (targetDate < fiscalStart) {
                        weekInput.value = 'Week 1';
                        return;
                    }
                    
                    let sundays = 0;
                    let cur = new Date(fiscalStart);
                    while (cur < targetDate) {
                        if (cur.getDay() === 0) {
                            sundays++;
                        }
                        cur.setDate(cur.getDate() + 1);
                    }
                    
                    const weekNo = 1 + sundays;
                    weekInput.value = 'Week ' + weekNo;
                }
            }
        }

        document.addEventListener('DOMContentLoaded', function() {
            $('.select2').select2({ width: '100%', allowClear: true });

            const dateEl = document.getElementById('date') || document.getElementById('error_date');
            const weekEl = document.getElementById('week');
            if (dateEl) {
                dateEl.addEventListener('change', updateWeekFromDate);
                dateEl.addEventListener('input', updateWeekFromDate);
                if (dateEl.value && (!weekEl || !weekEl.value.trim())) {
                    updateWeekFromDate();
                }
            }
        });

        // Export Table to Excel (SheetJS)
        function exportToExcel() {
            const table = document.getElementById('errorLogTable');
            if (!table) return;
            const exportTable = table.cloneNode(true);
            exportTable.querySelectorAll('.export-remove').forEach(el => el.remove());
            const ws = XLSX.utils.table_to_sheet(exportTable);
            const wb = XLSX.utils.book_new();
            XLSX.utils.book_append_sheet(wb, ws, "Article Errors");
            const date = new Date().toISOString().slice(0, 10);
            XLSX.writeFile(wb, `Article_Errors_${date}.xlsx`);
        }
    </script>
</body>
</html>
