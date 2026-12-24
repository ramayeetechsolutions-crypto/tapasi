<?php
require 'db.php';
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

function redirect_with($params = []) {
    $base = 'error_entry_team.php';
    if (!empty($params)) $base .= '?' . http_build_query($params);
    header("Location: $base");
    exit;
}

// Auto ensure internal_external column exists in article_errors
$chk_ie = $mysqli->query("SHOW COLUMNS FROM article_errors LIKE 'internal_external'");
if ($chk_ie && $chk_ie->num_rows == 0) {
    $mysqli->query("ALTER TABLE article_errors ADD COLUMN internal_external VARCHAR(50) DEFAULT 'Internal'");
}

// Fiscal Week Number calculation (April 1st to March 31st)
if (!function_exists('calculateFiscalWeekNumber')) {
    function calculateFiscalWeekNumber($dateStr) {
        if (!$dateStr) return 1;
        $d = new DateTime($dateStr);
        $year = (int)$d->format('Y');
        $month = (int)$d->format('m');
        $fiscalStart = ($month < 4) ? new DateTime(($year - 1) . '-04-01') : new DateTime($year . '-04-01');
        if ($d < $fiscalStart) return 1;
        $cur = clone $fiscalStart;
        $sundays = 0;
        while ($cur < $d) {
            if ($cur->format('w') == 0) $sundays++;
            $cur->modify('+1 day');
        }
        return (1 + $sundays);
    }
}

// Fetch dropdown data from master tables (Filtered for UQ members only)
$employees = $mysqli->query("
    SELECT DISTINCT em.employee_name 
    FROM employee_master em
    LEFT JOIN team_master tm_tbl ON em.team_id = tm_tbl.team_id
    WHERE (
        tm_tbl.team_name LIKE '%UQ%'
        OR em.team_id LIKE '%UQ%'
        OR em.process LIKE '%UQ%'
        OR EXISTS (
            SELECT 1 FROM process_master pm 
            WHERE FIND_IN_SET(pm.process_id, em.process) 
            AND pm.process_name LIKE '%UQ%'
        )
    ) 
    AND em.status = 'Active' 
    ORDER BY em.employee_name ASC
");
$clients = $mysqli->query("SELECT DISTINCT team_client_name FROM client_master WHERE status = 'Active' AND team_client_name IS NOT NULL AND team_client_name != '' ORDER BY team_client_name");

// Fetch articles from jobs table
$articles_query = $mysqli->query("
    SELECT DISTINCT j.article, cm.client_name, cm.team_client_name 
    FROM jobs j 
    LEFT JOIN client_master cm ON j.client_id = cm.client_id 
    WHERE j.article != '' AND j.article IS NOT NULL 
    ORDER BY cm.team_client_name, j.article
");

// Create an array of articles with client names
$articles_data = [];
if ($articles_query && $articles_query->num_rows > 0) {
    while($row = $articles_query->fetch_assoc()) {
        $articles_data[] = [
            'article' => $row['article'],
            'client_name' => $row['team_client_name'] ?: $row['client_name']
        ];
    }
}

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'add' || $action === 'edit') {
        $week = trim($_POST['week'] ?? '');
        $date = trim($_POST['date'] ?? '');
        $client = trim($_POST['client'] ?? '');
        $article = trim($_POST['article'] ?? '');
        $type_of_errors = trim($_POST['type_of_errors'] ?? '');
        $team_error_made_by = trim($_POST['team_error_made_by'] ?? '');
        $error_taken_by = trim($_POST['error_taken_by'] ?? '');
        $reason_for_errors = trim($_POST['reason_for_errors'] ?? '');
        
        // New fields
        $team = trim($_POST['team'] ?? 'UQ');
        $department = trim($_POST['department'] ?? 'UQ');
        $internal_external = trim($_POST['internal_external'] ?? '');
        $error_subtype = trim($_POST['error_subtype'] ?? '');
        $yn = trim($_POST['yn'] ?? '');
        
        // Convert date format for MySQL
        $mysql_date = date('Y-m-d', strtotime($date));

        // If week is empty, calculate financial week (April 1 to March 31)
        if ($week === '' && !empty($mysql_date) && $mysql_date !== '1970-01-01') {
            $fiscal_wk = calculateFiscalWeekNumber($mysql_date);
            $week = "Week " . $fiscal_wk;
        }

        // Default internal_external
        if ($internal_external === '') {
            $internal_external = 'Internal';
        }

        // Basic validation
        if ($date === '' || $client === '') {
            redirect_with(['msg' => 'Date and Client are required.', 'type' => 'danger']);
        }
        if ($week === '') {
            $week = 'Week 1';
        }

        // Photo Upload Logic
        $error_photo = '';
        if (isset($_FILES['error_photo']) && $_FILES['error_photo']['error'] === UPLOAD_ERR_OK) {
            $uploadDir = 'uploads/error_photos/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }
            $ext = pathinfo($_FILES['error_photo']['name'], PATHINFO_EXTENSION);
            $error_photo = 'err_' . time() . '_' . rand(1000,9999) . '.' . $ext;
            if (!move_uploaded_file($_FILES['error_photo']['tmp_name'], $uploadDir . $error_photo)) {
                $error_photo = ''; 
            }
        }
        
        if ($action === 'add') {
            $stmt = $mysqli->prepare("INSERT INTO article_errors (week, date, client, article, type_of_errors, error_subtype, team_error_made_by, error_taken_by, reason_for_errors, error_photo, internal_external, status, created_date) 
                                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Active', NOW())");
            $stmt->bind_param("sssssssssss", $week, $mysql_date, $client, $article, $type_of_errors, $error_subtype, $team_error_made_by, $error_taken_by, $reason_for_errors, $error_photo, $internal_external);
            
            if ($stmt->execute()) {
                redirect_with(['msg' => "Article error entry added successfully", 'type' => 'success']);
            } else {
                redirect_with(['msg' => 'Error adding entry: ' . $stmt->error, 'type' => 'danger']);
            }
            $stmt->close();
        }
        
        if ($action === 'edit') {
            $id = (int)($_POST['id'] ?? 0);
            
            if ($id > 0) {
                if ($error_photo !== '') {
                    $stmt = $mysqli->prepare("UPDATE article_errors SET week = ?, date = ?, client = ?, article = ?, type_of_errors = ?, error_subtype = ?, team_error_made_by = ?, error_taken_by = ?, reason_for_errors = ?, error_photo = ?, internal_external = ? WHERE id = ?");
                    $stmt->bind_param("sssssssssssi", $week, $mysql_date, $client, $article, $type_of_errors, $error_subtype, $team_error_made_by, $error_taken_by, $reason_for_errors, $error_photo, $internal_external, $id);
                } else {
                    $stmt = $mysqli->prepare("UPDATE article_errors SET week = ?, date = ?, client = ?, article = ?, type_of_errors = ?, error_subtype = ?, team_error_made_by = ?, error_taken_by = ?, reason_for_errors = ?, internal_external = ? WHERE id = ?");
                    $stmt->bind_param("ssssssssssi", $week, $mysql_date, $client, $article, $type_of_errors, $error_subtype, $team_error_made_by, $error_taken_by, $reason_for_errors, $internal_external, $id);
                }
                
                if ($stmt->execute()) {
                    redirect_with(['msg' => "Article error updated successfully", 'type' => 'success']);
                } else {
                    redirect_with(['msg' => 'Error updating entry: ' . $stmt->error, 'type' => 'danger']);
                }
                $stmt->close();
            }
        }
    }
    
    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        
        if ($id > 0) {
            // Get client name for message
            $res = $mysqli->prepare("SELECT client FROM article_errors WHERE id = ?");
            $res->bind_param("i", $id);
            $res->execute();
            $res->bind_result($client_name);
            $res->fetch();
            $res->close();
            
            // Delete entry
            $del = $mysqli->prepare("DELETE FROM article_errors WHERE id = ?");
            $del->bind_param("i", $id);
            $del->execute();
            $del->close();
            
            redirect_with(['msg' => "Entry for client '$client_name' deleted", 'type' => 'warning']);
        }
    }
    
    if ($action === 'toggle') {
        $id = (int)($_POST['id'] ?? 0);
        
        if ($id > 0) {
            $res = $mysqli->prepare("SELECT status, client FROM article_errors WHERE id = ?");
            $res->bind_param("i", $id);
            $res->execute();
            $res->bind_result($current_status, $client_name);
            $res->fetch();
            $res->close();
            
            if ($client_name) {
                $newStatus = ($current_status === 'Active') ? 'Inactive' : 'Active';
                
                $upd = $mysqli->prepare("UPDATE article_errors SET status = ? WHERE id = ?");
                $upd->bind_param("si", $newStatus, $id);
                $upd->execute();
                $upd->close();
                
                redirect_with(['msg' => "Entry for '$client_name' status changed to $newStatus", 'type' => 'info']);
            }
        }
    }
    
    if ($action === 'import') {
        if (isset($_FILES['excel_file']) && $_FILES['excel_file']['error'] === UPLOAD_ERR_OK) {
            $tmpName = $_FILES['excel_file']['tmp_name'];
            $fileName = $_FILES['excel_file']['name'];
            $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
            
            $success = 0;
            
            if ($ext === 'csv') {
                // --- CSV FORMAT IMPORT LOGIC ---
                if (($handle = fopen($tmpName, "r")) !== FALSE) {
                    fgetcsv($handle); // First row header, so skip it
                    
                    $stmt = $mysqli->prepare("INSERT INTO article_errors (week, date, client, article, type_of_errors, team_error_made_by, error_taken_by, reason_for_errors, status, created_date) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Active', NOW())");
                    
                    while (($data = fgetcsv($handle, 10000, ",")) !== FALSE) {
                        $week = trim($data[0] ?? '');
                        $date_raw = trim($data[1] ?? '');
                        $client = trim($data[2] ?? '');
                        $article = trim($data[3] ?? '');
                        $type_error = trim($data[4] ?? '');
                        $made_by = trim($data[5] ?? '');
                        $taken_by = trim($data[6] ?? '');
                        $reason = trim($data[7] ?? '');
                        
                        // Week and Client are required, if empty skip that row
                        if (empty($week) || empty($client)) continue;
                        
                        $mysql_date = !empty($date_raw) ? date('Y-m-d', strtotime($date_raw)) : '0000-00-00';
                        
                        $stmt->bind_param("ssssssss", $week, $mysql_date, $client, $article, $type_error, $made_by, $taken_by, $reason);
                        if ($stmt->execute()) $success++;
                    }
                    fclose($handle);
                    $stmt->close();
                    redirect_with(['msg' => "$success entries imported successfully from CSV file!", 'type' => 'success']);
                }
            } elseif ($ext === 'xlsx' || $ext === 'xls') {
                // --- EXCEL FORMAT IMPORT LOGIC ---
                if (file_exists('vendor/autoload.php')) {
                    require_once 'vendor/autoload.php'; // Load PhpSpreadsheet
                    
                    $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($tmpName);
                    $reader->setReadDataOnly(true);
                    $spreadsheet = $reader->load($tmpName);
                    $worksheet = $spreadsheet->getActiveSheet();
                    $rows = $worksheet->toArray();
                    
                    $stmt = $mysqli->prepare("INSERT INTO article_errors (week, date, client, article, type_of_errors, team_error_made_by, error_taken_by, reason_for_errors, status, created_date) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Active', NOW())");
                    
                    foreach ($rows as $index => $data) {
                        if ($index === 0) continue; // Skip header
                        
                        $week = trim($data[0] ?? '');
                        $date_raw = trim($data[1] ?? '');
                        $client = trim($data[2] ?? '');
                        $article = trim($data[3] ?? '');
                        $type_error = trim($data[4] ?? '');
                        $made_by = trim($data[5] ?? '');
                        $taken_by = trim($data[6] ?? '');
                        $reason = trim($data[7] ?? '');
                        
                        if (empty($week) || empty($client)) continue;
                        
                        $mysql_date = !empty($date_raw) ? date('Y-m-d', strtotime($date_raw)) : '0000-00-00';
                        $stmt->bind_param("ssssssss", $week, $mysql_date, $client, $article, $type_error, $made_by, $taken_by, $reason);
                        if ($stmt->execute()) $success++;
                    }
                    $stmt->close();
                    redirect_with(['msg' => "$success entries imported successfully from Excel!", 'type' => 'success']);
                } else {
                    // Alert warning if Excel library is missing
                    redirect_with(['msg' => 'Excel (.xlsx) import requires PhpSpreadsheet library on server. Please Save your Excel file as CSV (.csv) and upload it, it works 100%!', 'type' => 'warning']);
                }
            }
        } else {
            redirect_with(['msg' => 'Please upload a valid file.', 'type' => 'danger']);
        }
    }
    
    redirect_with();
}

// Get mode
$mode = $_GET['mode'] ?? 'view';
$editEntry = null;

if ($mode === 'edit') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id > 0) {
        $stmt = $mysqli->prepare("SELECT id, week, date, 'UQ' AS team, 'UQ' AS department, COALESCE(NULLIF(internal_external, ''), 'Internal') AS internal_external, client, article, type_of_errors, error_subtype, '' AS yn, team_error_made_by, error_taken_by, reason_for_errors, error_photo, status, created_date 
                                 FROM article_errors WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $editEntry = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        
        // Format date for display
        if ($editEntry && $editEntry['date'] && $editEntry['date'] !== '0000-00-00') {
            $editEntry['date'] = date('d-m-Y', strtotime($editEntry['date']));
        }
    }
    if (!$editEntry) $mode = 'view';
}

// Get search and filter parameters
$q = trim($_GET['q'] ?? '');
$fstatus = $_GET['status'] ?? '';
$filter_client = trim($_GET['client'] ?? '');
$filter_team = trim($_GET['team'] ?? '');
$filter_department = trim($_GET['department'] ?? '');
$filter_error_type = trim($_GET['error_type'] ?? '');
$filter_internal_external = trim($_GET['internal_external'] ?? '');
$filter_error_made_by = trim($_GET['error_made_by'] ?? '');
$filter_error_taken_by = trim($_GET['error_taken_by'] ?? '');
$filter_from_month = trim($_GET['from_month'] ?? '');
$filter_to_month = trim($_GET['to_month'] ?? '');
$filter_week = trim($_GET['week'] ?? '');
$filter_article = trim($_GET['article'] ?? '');
$sort = $_GET['sort'] ?? 'created_date';
$dir = strtolower($_GET['dir'] ?? 'desc');

// Build query
$sql = "SELECT id, week, date, 'UQ' AS team, COALESCE(NULLIF((SELECT em.department FROM employee_master em WHERE (em.employee_name COLLATE utf8mb4_unicode_ci = article_errors.team_error_made_by COLLATE utf8mb4_unicode_ci OR em.employee_username COLLATE utf8mb4_unicode_ci = article_errors.team_error_made_by COLLATE utf8mb4_unicode_ci) LIMIT 1), ''), 'UQ') AS department, COALESCE(NULLIF(internal_external, ''), 'Internal') AS internal_external, client, article, type_of_errors, error_subtype, '' AS yn, team_error_made_by, error_taken_by, reason_for_errors, error_photo, status, created_date 
        FROM article_errors";
$cond = [];
$params = [];
$types = '';

if ($q !== '') {
    $cond[] = "(client LIKE ? OR article LIKE ? OR type_of_errors LIKE ? OR team_error_made_by LIKE ? OR error_taken_by LIKE ? OR reason_for_errors LIKE ?)";
    $like = "%$q%";
    $params = array_merge($params, [$like, $like, $like, $like, $like, $like]);
    $types .= 'ssssss';
}

if ($filter_client !== '') {
    $cond[] = "client = ?";
    $params[] = $filter_client;
    $types .= 's';
}

if ($filter_team !== '') {
    $cond[] = "'UQ' = ?";
    $params[] = $filter_team;
    $types .= 's';
}

if ($filter_department !== '') {
    $cond[] = "EXISTS (SELECT 1 FROM employee_master em WHERE (em.employee_name COLLATE utf8mb4_unicode_ci = article_errors.team_error_made_by COLLATE utf8mb4_unicode_ci OR em.employee_username COLLATE utf8mb4_unicode_ci = article_errors.team_error_made_by COLLATE utf8mb4_unicode_ci) AND em.department = ?)";
    $params[] = $filter_department;
    $types .= 's';
}

if ($filter_error_type !== '') {
    $cond[] = "type_of_errors = ?";
    $params[] = $filter_error_type;
    $types .= 's';
}

if ($filter_internal_external !== '') {
    $cond[] = "COALESCE(NULLIF(internal_external, ''), 'Internal') = ?";
    $params[] = $filter_internal_external;
    $types .= 's';
}

if ($filter_error_made_by !== '') {
    $cond[] = "team_error_made_by = ?";
    $params[] = $filter_error_made_by;
    $types .= 's';
}

if ($filter_error_taken_by !== '') {
    $cond[] = "error_taken_by = ?";
    $params[] = $filter_error_taken_by;
    $types .= 's';
}

if ($filter_from_month !== '') {
    $cond[] = "DATE_FORMAT(date, '%Y-%m') >= ?";
    $params[] = $filter_from_month;
    $types .= 's';
}

if ($filter_to_month !== '') {
    $cond[] = "DATE_FORMAT(date, '%Y-%m') <= ?";
    $params[] = $filter_to_month;
    $types .= 's';
}

if ($filter_week !== '') {
    $cond[] = "week = ?";
    $params[] = $filter_week;
    $types .= 's';
}

if ($filter_article !== '') {
    $cond[] = "article = ?";
    $params[] = $filter_article;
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

$sql .= " ORDER BY $sort $dir";

// Execute query
if (!empty($types)) {
    $stmt = $mysqli->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $entries = $stmt->get_result();
} else {
    $entries = $mysqli->query($sql);
}

// Get unique values for filter dropdowns
$unique_clients = $mysqli->query("SELECT DISTINCT client FROM article_errors WHERE client != '' ORDER BY client");
$unique_weeks = $mysqli->query("SELECT DISTINCT week FROM article_errors WHERE week != '' ORDER BY week");
$unique_error_types = $mysqli->query("SELECT DISTINCT type_of_errors FROM article_errors WHERE type_of_errors != '' ORDER BY type_of_errors");
$uq_team_members = [];
$uq_mem_res = $mysqli->query("SELECT employee_name FROM employee_master WHERE status = 'Active' AND (reporting_manager LIKE '%Bragadeeshwaran%' OR reporting_manager = 'T.G. Bragadeeshwaran' OR employee_username IN ('TPS002', 'TPS004', 'TPS005', 'TPS032')) ORDER BY employee_name ASC");
if ($uq_mem_res) {
    while ($um = $uq_mem_res->fetch_assoc()) {
        if (!empty(trim((string)$um['employee_name']))) {
            $uq_team_members[] = trim((string)$um['employee_name']);
        }
    }
}
$dept_options = ['CE', 'LE', 'TS', 'QC', 'AP'];
$unique_articles = $mysqli->query("SELECT DISTINCT article FROM article_errors WHERE article != '' ORDER BY article");
$unique_months = $mysqli->query("SELECT DISTINCT DATE_FORMAT(date, '%Y-%m') as ym, DATE_FORMAT(date, '%M (%Y)') as label FROM article_errors WHERE date IS NOT NULL AND YEAR(date) > 0 ORDER BY ym DESC");

// If query fails, show empty result
if (!$entries) {
    $entries = false;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Article Error Management</title>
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
            margin: 0 auto;
        }
        /* Grid Table Styles - Matching xml/xml_unique_start.php (Horizontal lines only, no vertical lines) */
        .table {
            border-collapse: separate !important;
            border-spacing: 0 !important;
            width: 100% !important;
            margin-bottom: 0 !important;
        }
        
        .table th,
        .table thead th {
            background-color: #5e6b77 !important; 
            color: #ffffff !important;
            border-top: 1px solid #dee2e6 !important;
            border-bottom: 1px solid #dee2e6 !important;
            border-left: none !important;
            border-right: none !important;
            font-weight: 600;
            font-size: 12.5px;
            text-transform: uppercase;
            letter-spacing: 0.025em;
            padding: 8px 10px;
            white-space: nowrap;
            text-align: center;
            vertical-align: middle;
        }
        
        .table td,
        .table tbody td {
            vertical-align: middle;
            padding: 6px 10px;
            font-size: 12.5px;
            color: #334155;
            border-top: none !important;
            border-bottom: 1px solid #dee2e6 !important;
            border-left: none !important;
            border-right: none !important;
            text-align: center;
            white-space: nowrap;
        }
        
        /* Visible Zebra Striping matching xml/xml_unique_start.php */
        .table tbody tr:nth-child(even) td {
            background-color: #f2f4f6 !important;
        }
        
        .table tbody tr:nth-child(odd) td {
            background-color: #ffffff !important;
        }
        
        /* Full Row Hover Effect matching xml/xml_unique_start.php */
        .table tbody tr:hover td {
            background-color: #c4cbd3 !important;
            cursor: pointer;
            transition: background-color 0.1s ease;
        }
        
        .table tbody tr:hover td.sticky-assign-col,
        .table tbody tr:hover td.sticky-assign-cell {
            background-color: #e9ecef !important;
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
        }
        .article-option {
            display: flex;
            justify-content: space-between;
        }
        .article-text {
            font-weight: 500;
        }
        .client-text {
            font-size: 0.85em;
            color: #666;
        }
        .view-btn {
            font-size: 0.8rem;
            padding: 0.15rem 0.5rem;
        }
    </style>
    <!-- Global Tapasi Stylesheet -->
    <link rel="stylesheet" href="../custom_style.css?v=<?= file_exists(__DIR__ . '/../custom_style.css') ? filemtime(__DIR__ . '/../custom_style.css') : 1 ?>">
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

        <?php if($mode === 'add' || $mode === 'edit'): ?>
        
        <!-- Add/Edit Form -->
        <div class="page-title-container" style="background-color: #6c757d !important; background: #6c757d !important; color: #ffffff !important; padding: 12px 20px !important; border-radius: 12px !important; margin-bottom: 20px !important; display: flex !important; justify-content: space-between !important; align-items: center !important;">
            <h4 class="mb-0 text-white" style="color: #ffffff !important;"><i class="fas fa-file-alt me-2"></i><?= $mode === 'edit' ? 'Edit Error Log Entry ' : 'Add New Error Log Entry' ?></h4>
            <a href="error_entry_team.php" class="btn btn-secondary btn-sm">
                <i class="fas fa-arrow-left me-1"></i> Back to List
            </a>
        </div>

        <div class="card">
            <div class="card-body">
                <form method="post" enctype="multipart/form-data" autocomplete="off" id="articleErrorForm">
                    <input type="hidden" name="action" value="<?= $mode ?>">
                    <?php if($mode === 'edit'): ?>
                    <input type="hidden" name="id" value="<?= (int)($editEntry['id'] ?? 0) ?>">
                    <?php endif; ?>

                    <!-- Row 1 -->
                    <div class="row">
                        <div class="col-md-3">
                            <div class="mb-3">
                                <label for="week" class="form-label">Week <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="week" name="week" 
                                       value="<?= h($editEntry['week'] ?? '') ?>" 
                                       placeholder="e.g., Week 35" required>
                                <div class="form-text">Financial Year (Apr-Mar) Week</div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="mb-3">
                                <label for="date" class="form-label">Date <span class="text-danger">*</span></label>
                                <input type="text" class="form-control datepicker" id="date" name="date" 
                                       value="<?= h($editEntry['date'] ?? '') ?>" 
                                       placeholder="DD-MM-YYYY" required>
                                <div class="form-text">Format: DD-MM-YYYY</div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="mb-3">
                                <label for="team" class="form-label">Team</label>
                                <select class="form-control select2" id="team" name="team" data-placeholder="Select team">
                                    <option value="UQ" selected>UQ</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="mb-3">
                                <label for="department" class="form-label">Department</label>
                                <select class="form-control select2" id="department" name="department" data-placeholder="Select department">
                                    <option value="">Select department</option>
                                    <?php 
                                    $cur_dept = trim((string)($editEntry['department'] ?? ''));
                                    foreach ($dept_options as $d_opt): ?>
                                        <option value="<?= h($d_opt) ?>" <?= $cur_dept === $d_opt ? 'selected' : '' ?>><?= h($d_opt) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- Row 2 -->
                    <div class="row">
                        <div class="col-md-3">
                            <div class="mb-3">
                                <label for="error_taken_by" class="form-label">Error Taken By</label>
                                <select class="form-control select2" id="error_taken_by" name="error_taken_by" data-placeholder="Select employee">
                                    <option value=""></option>
                                    <?php 
                                    $taken_by_found = false;
                                    if($employees && $employees->num_rows > 0): 
                                        $employees->data_seek(0);
                                        while($emp_row = $employees->fetch_assoc()): 
                                            $selected = ($editEntry['error_taken_by'] ?? '') === $emp_row['employee_name'] ? 'selected' : '';
                                            if ($selected) $taken_by_found = true;
                                    ?>
                                        <option value="<?= h($emp_row['employee_name']) ?>" <?= $selected ?>><?= h($emp_row['employee_name']) ?></option>
                                    <?php endwhile; endif; ?>
                                    <?php if(!empty($editEntry['error_taken_by']) && !$taken_by_found): ?>
                                        <option value="<?= h($editEntry['error_taken_by']) ?>" selected><?= h($editEntry['error_taken_by']) ?></option>
                                    <?php endif; ?>
                                </select>
                                <div class="form-text">Select employee who took/corrected the error</div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="mb-3">
                                <label for="internal_external" class="form-label">Internal / External</label>
                                <select class="form-select" id="internal_external" name="internal_external">
                                    <option value="Internal" <?= ($editEntry['internal_external'] ?? 'Internal') === 'Internal' ? 'selected' : '' ?>>Internal</option>
                                    <option value="External" <?= ($editEntry['internal_external'] ?? '') === 'External' ? 'selected' : '' ?>>External</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="mb-3">
                                <label for="client" class="form-label">Client Name <span class="text-danger">*</span></label>
                                <select class="form-control select2" id="client" name="client" required data-placeholder="Select team client" onchange="filterArticlesByClient()">
                                    <option value=""></option>
                                    <?php if($clients && $clients->num_rows > 0): $clients->data_seek(0); while($client_row = $clients->fetch_assoc()): $cName = $client_row['team_client_name']; ?>
                                        <option value="<?= h($cName) ?>" <?= ($editEntry['client'] ?? '') === $cName ? 'selected' : '' ?>><?= h($cName) ?></option>
                                    <?php endwhile; endif; ?>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="mb-3">
                                <label for="article" class="form-label">Article</label>
                                <select class="form-control select2" id="article" name="article" data-placeholder="Select article from jobs">
                                    <option value=""></option>
                                    <?php if(!empty($articles_data)): foreach($articles_data as $article_item): ?>
                                        <option value="<?= h($article_item['article']) ?>" data-client="<?= h($article_item['client_name']) ?>" <?= ($editEntry['article'] ?? '') === $article_item['article'] ? 'selected' : '' ?>>
                                            <div class="article-option"><span class="article-text"><?= h($article_item['article']) ?></span><span class="client-text"><?= h($article_item['client_name']) ?></span></div>
                                        </option>
                                    <?php endforeach; endif; ?>
                                    <?php if($unique_articles && $unique_articles->num_rows > 0): $unique_articles->data_seek(0); while($article = $unique_articles->fetch_assoc()): ?>
                                        <option value="<?= h($article['article']) ?>" <?= ($editEntry['article'] ?? '') === $article['article'] ? 'selected' : '' ?>><?= h($article['article']) ?></option>
                                    <?php endwhile; endif; ?>
                                </select>
                                <div class="form-text">Select from existing articles in jobs</div>
                            </div>
                        </div>
                    </div>

                    <!-- Row 3 -->
                    <div class="row">
                        <div class="col-md-3">
                            <div class="mb-3">
                                <label for="type_of_errors" class="form-label">Error Type</label>
                                <select class="form-select select2" id="type_of_errors" name="type_of_errors" data-placeholder="Select type of error">
                                    <option value=""></option>
                                    <?php 
                                        $types_list = ['Acknowledgement Issue', 'NA', 'Technical Issue', 'Missed TAT', 'Entry Miss'];
                                        foreach($types_list as $type): 
                                            $selected = (($editEntry['type_of_errors'] ?? '') === $type) ? 'selected' : '';
                                    ?>
                                        <option value="<?= h($type) ?>" <?= $selected ?>><?= h($type) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="form-text">Select the category of the error</div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="mb-3">
                                <label for="error_subtype" class="form-label">Error Subtype</label>
                                <select class="form-select select2" id="error_subtype" name="error_subtype" data-placeholder="Select Error Subtype">
                                    <option value=""></option>
                                    <?php 
                                        $subtypes_list = ['Ack_Client', 'Ack_Sales', 'Communication Issue', 'Wrong Upload', 'Commitment not met', 'Feedback not send', 'Improper response', 'Reply late', 'Priority to same client', 'Priority to other client', 'Missed out Crx', 'Misunderstand Crx', 'Grammar mistake', 'Spell Error', 'Sentence rephrase'];
                                        foreach($subtypes_list as $subtype): 
                                            $selected = (($editEntry['error_subtype'] ?? '') === $subtype) ? 'selected' : '';
                                    ?>
                                        <option value="<?= h($subtype) ?>" <?= $selected ?>><?= h($subtype) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="mb-3">
                                <label for="yn" class="form-label">Y/N</label>
                                <select class="form-select" id="yn" name="yn">
                                    <option value="">Select</option>
                                    <option value="Yes" <?= ($editEntry['yn'] ?? '') === 'Yes' ? 'selected' : '' ?>>Yes</option>
                                    <option value="No" <?= ($editEntry['yn'] ?? '') === 'No' ? 'selected' : '' ?>>No</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="mb-3">
                                <label for="team_error_made_by" class="form-label">Error Made By</label>
                                <select class="form-control select2" id="team_error_made_by" name="team_error_made_by" data-placeholder="Select employee">
                                    <option value=""></option>
                                    <?php 
                                    $made_by_found = false;
                                    if($employees && $employees->num_rows > 0): 
                                        $employees->data_seek(0);
                                        while($emp_row = $employees->fetch_assoc()): 
                                            $selected = ($editEntry['team_error_made_by'] ?? '') === $emp_row['employee_name'] ? 'selected' : '';
                                            if ($selected) $made_by_found = true;
                                    ?>
                                        <option value="<?= h($emp_row['employee_name']) ?>" <?= $selected ?>><?= h($emp_row['employee_name']) ?></option>
                                    <?php endwhile; endif; ?>
                                    <?php if(!empty($editEntry['team_error_made_by']) && !$made_by_found): ?>
                                        <option value="<?= h($editEntry['team_error_made_by']) ?>" selected><?= h($editEntry['team_error_made_by']) ?></option>
                                    <?php endif; ?>
                                </select>
                                <div class="form-text">Select employee who made the error</div>
                            </div>
                        </div>
                    </div>

                    <!-- Row 4 -->
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="reason_for_errors" class="form-label">Reason</label>
                                <textarea class="form-control" id="reason_for_errors" name="reason_for_errors" rows="3" placeholder="Provide reason or description"><?= h($editEntry['reason_for_errors'] ?? '') ?></textarea>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="error_photo" class="form-label">Attach Error Photo</label>
                                <input class="form-control" type="file" id="error_photo" name="error_photo" accept="image/*">
                                <div class="form-text">Optional. Upload a screenshot/photo.</div>
                                <?php if(!empty($editEntry['error_photo'])): ?>
                                    <div class="mt-2">
                                        <a href="uploads/error_photos/<?= h($editEntry['error_photo']) ?>" target="_blank">
                                            <img src="uploads/error_photos/<?= h($editEntry['error_photo']) ?>" class="img-thumbnail" width="100">
                                        </a>
                                        <span class="d-block small text-muted">Current photo attached</span>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex gap-2 mt-4">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save me-1"></i>
                            <?= $mode === 'edit' ? 'Update Entry' : 'Save Entry' ?>
                        </button>
                        <a href="error_entry_team.php" class="btn btn-outline-secondary">Cancel</a>
                    </div>
                </form>
            </div>
        </div>

        <?php else: ?>

        <!-- View Mode -->
        <div class="page-title-container" style="background-color: #6c757d !important; background: #6c757d !important; color: #ffffff !important; padding: 12px 20px !important; border-radius: 12px !important; margin-bottom: 20px !important; display: flex !important; justify-content: space-between !important; align-items: center !important;">
            <h4 class="mb-0 text-white" style="color: #ffffff !important;"><i class="fas fa-file-alt me-2"></i>UQ Error Logs </h4>
        </div>

        <!-- Search and Filter Form -->
        <div class="card mb-4">
            <div class="card-body">
                <!-- Action Buttons on Top Right -->
                <div class="d-flex justify-content-end mb-2 gap-2">
                    <button type="button" class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#importExcelModal">
                        <i class="fas fa-file-import me-1"></i> Import Excel
                    </button>
                    <a href="error_entry_team.php?mode=add" class="btn btn-primary btn-sm">
                        <i class="fas fa-plus me-1"></i> Add New
                    </a>
                </div>
                
                <form method="get" class="row g-3 align-items-center" id="searchForm">
                    <div class="col-md-2">
                        <select name="client" class="form-select form-select-sm">
                            <option value="">Sort by Client</option>
                            <?php if($unique_clients && $unique_clients->num_rows > 0): ?>
                                <?php $unique_clients->data_seek(0); ?>
                                <?php while($client = $unique_clients->fetch_assoc()): ?>
                                <option value="<?= h($client['client']) ?>" 
                                    <?= $filter_client === $client['client'] ? 'selected' : '' ?>>
                                    <?= h($client['client']) ?>
                                </option>
                                <?php endwhile; ?>
                            <?php endif; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="team" class="form-select form-select-sm">
                            <option value="">Sort by Team</option>
                            <option value="UQ" <?= $filter_team === 'UQ' ? 'selected' : '' ?>>UQ</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="department" class="form-select form-select-sm">
                            <option value="">Sort by Dept</option>
                            <?php foreach ($dept_options as $d_opt): ?>
                                <option value="<?= h($d_opt) ?>" <?= $filter_department === $d_opt ? 'selected' : '' ?>><?= h($d_opt) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="error_type" class="form-select form-select-sm">
                            <option value="">Sort by Error Types</option>
                            <?php if($unique_error_types && $unique_error_types->num_rows > 0): ?>
                                <?php $unique_error_types->data_seek(0); ?>
                                <?php while($et = $unique_error_types->fetch_assoc()): ?>
                                <option value="<?= h($et['type_of_errors']) ?>" 
                                    <?= $filter_error_type === $et['type_of_errors'] ? 'selected' : '' ?>>
                                    <?= h($et['type_of_errors']) ?>
                                </option>
                                <?php endwhile; ?>
                            <?php endif; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="internal_external" class="form-select form-select-sm">
                            <option value="">Sort by Internal/External</option>
                            <option value="Internal" <?= $filter_internal_external === 'Internal' ? 'selected' : '' ?>>Internal</option>
                            <option value="External" <?= $filter_internal_external === 'External' ? 'selected' : '' ?>>External</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="error_made_by" class="form-select form-select-sm">
                            <option value="">Sort by Error Made By</option>
                            <?php foreach($uq_team_members as $u_name): ?>
                                <option value="<?= h($u_name) ?>" <?= $filter_error_made_by === $u_name ? 'selected' : '' ?>>
                                    <?= h($u_name) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="error_taken_by" class="form-select form-select-sm">
                            <option value="">Sort by Error Taken By</option>
                            <?php foreach($uq_team_members as $u_name): ?>
                                <option value="<?= h($u_name) ?>" <?= $filter_error_taken_by === $u_name ? 'selected' : '' ?>>
                                    <?= h($u_name) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="from_month" class="form-select form-select-sm">
                            <option value="">From Month</option>
                            <?php if($unique_months && $unique_months->num_rows > 0): ?>
                                <?php $unique_months->data_seek(0); ?>
                                <?php while($m = $unique_months->fetch_assoc()): ?>
                                <option value="<?= h($m['ym']) ?>" 
                                    <?= $filter_from_month === $m['ym'] ? 'selected' : '' ?>>
                                    <?= h($m['label']) ?>
                                </option>
                                <?php endwhile; ?>
                            <?php endif; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="to_month" class="form-select form-select-sm">
                            <option value="">To Month</option>
                            <?php if($unique_months && $unique_months->num_rows > 0): ?>
                                <?php $unique_months->data_seek(0); ?>
                                <?php while($m = $unique_months->fetch_assoc()): ?>
                                <option value="<?= h($m['ym']) ?>" 
                                    <?= $filter_to_month === $m['ym'] ? 'selected' : '' ?>>
                                    <?= h($m['label']) ?>
                                </option>
                                <?php endwhile; ?>
                            <?php endif; ?>
                        </select>
                    </div>
                    <div class="col-md-2 d-flex gap-1">
                        <button type="submit" class="btn btn-primary btn-sm flex-grow-1 text-nowrap">
                            <i class="fas fa-filter me-1"></i> Apply Filters
                        </button>
                        <a href="error_entry_team.php" class="btn btn-outline-secondary btn-sm flex-grow-1 text-nowrap">
                            <i class="fas fa-undo me-1"></i> Reset
                        </a>
                    </div>
                    <div class="col-md-4">
                        <span class="text-muted">
                            <i class="fas fa-info-circle me-1"></i>
                            <?php if($entries && $entries->num_rows > 0): ?>
                                <?= $entries->num_rows ?> entries found
                            <?php else: ?>
                                No entries found
                            <?php endif; ?>
                        </span>
                    </div>
                </form>
            </div>
        </div>

        <!-- Import Excel Modal -->
        <div class="modal fade" id="importExcelModal" tabindex="-1" aria-labelledby="importExcelModalLabel" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <form action="error_entry_team.php" method="post" enctype="multipart/form-data">
                        <div class="modal-header">
                            <h5 class="modal-title" id="importExcelModalLabel"><i class="fas fa-file-import me-2"></i>Import Excel File</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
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

        <!-- Article Errors Table -->
        <div class="card">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" id="articleErrorTable">
                        <thead>
                            <tr>
                                <th>S.No</th>
                                <th>Week</th>
                                <th>Date</th>
                                <th>Team</th>
                                <th>Department</th>
                                <th>Error Taken By</th>
                                <th>Internal / External</th>
                                <th class="text-start" style="text-align: left !important;">Client Name</th>
                                <th class="text-start" style="text-align: left !important;">Article</th>
                                <th>Error Type</th>
                                <th>Error Subtype</th>
                                <th>Y/N</th>
                                <th>Error Made By</th>
                                <th>Reason for Errors</th>
                                <th class="text-center">Photo</th>
                                <th class="text-center">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if($entries && $entries->num_rows > 0): ?>
                                <?php while($row = $entries->fetch_assoc()): ?>
                                <tr>
                                    <td class="fw-bold"><?= (int)$row['id'] ?></td>
                                    <td><span class="badge bg-primary"><?= h($row['week']) ?></span></td>
                                    <td><small class="text-muted"><?= h(formatDate($row['date'])) ?></small></td>
                                    <td><?= h($row['team'] ?? 'UQ') ?></td>
                                    <td><span class="badge bg-secondary"><?= h($row['department'] ?? 'UQ') ?></span></td>
                                    <td><?= h($row['error_taken_by'] ?: '—') ?></td>
                                    <td><?= h($row['internal_external'] ?: '—') ?></td>
                                    <td class="text-start" style="text-align: left !important;"><span class="fw-semibold"><?= h($row['client']) ?></span></td>
                                    <td class="text-start" style="text-align: left !important;">
                                        <?php if(!empty($row['article'])): ?>
                                            <span class="text-primary fw-medium"><?= h($row['article']) ?></span>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><span class="fw-semibold"><?= h($row['type_of_errors'] ?: '—') ?></span></td>
                                    <td>
                                        <?php if(!empty($row['error_subtype'])): ?>
                                            <span class="badge bg-info text-dark"><?= h($row['error_subtype']) ?></span>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if(($row['yn'] ?? '') === 'Yes'): ?>
                                            <span class="badge bg-success">Yes</span>
                                        <?php elseif(($row['yn'] ?? '') === 'No'): ?>
                                            <span class="badge bg-danger">No</span>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= h($row['team_error_made_by'] ?: '—') ?></td>
                                    <td><?= h($row['reason_for_errors'] ?: '—') ?></td>
                                    <td class="text-center">
                                        <?php if(!empty($row['error_photo'])): ?>
                                            <a href="uploads/error_photos/<?= h($row['error_photo']) ?>" target="_blank" title="View Image">
                                                <i class="fas fa-image text-primary" style="font-size:1.5rem;"></i>
                                            </a>
                                        <?php else: ?>
                                            <span class="text-muted" title="No photo"><i class="fas fa-image" style="opacity: 0.2; font-size:1.5rem;"></i></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <div class="btn-group btn-group-sm" role="group">
                                            <a href="error_entry_team.php?mode=edit&id=<?= (int)$row['id'] ?>" 
                                               class="btn btn-warning" title="Edit Entry">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            <form method="post" style="display:inline;" 
                                                  onsubmit="return confirm('Are you sure you want to delete entry for <?= h(addslashes($row['client'])) ?>?')">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                                <button type="submit" class="btn btn-danger" title="Delete Entry">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </form>
                                        </div>
                                        
                                        <!-- Type of Errors Modal -->
                                        <?php if(!empty($row['type_of_errors'])): ?>
                                        <div class="modal fade" id="typeModal<?= $row['id'] ?>" tabindex="-1">
                                            <div class="modal-dialog">
                                                <div class="modal-content">
                                                    <div class="modal-header">
                                                        <h5 class="modal-title">
                                                            <i class="fas fa-exclamation-triangle me-2"></i>Type of Errors - <?= h($row['client']) ?>
                                                        </h5>
                                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                    </div>
                                                    <div class="modal-body">
                                                        <div class="bg-light p-3 rounded">
                                                            <p class="mb-0"><?= nl2br(h($row['type_of_errors'])) ?></p>
                                                        </div>
                                                    </div>
                                                    <div class="modal-footer">
                                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <?php endif; ?>
                                        
                                        <!-- Reason for Errors Modal -->
                                        <?php if(!empty($row['reason_for_errors'])): ?>
                                        <div class="modal fade" id="reasonModal<?= $row['id'] ?>" tabindex="-1">
                                            <div class="modal-dialog modal-lg">
                                                <div class="modal-content">
                                                    <div class="modal-header">
                                                        <h5 class="modal-title">
                                                            <i class="fas fa-comment me-2"></i>Reason for Errors - <?= h($row['client']) ?>
                                                        </h5>
                                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                    </div>
                                                    <div class="modal-body">
                                                        <div class="row mb-3">
                                                            <div class="col-md-6">
                                                                <p><strong>Week:</strong> <?= h($row['week']) ?></p>
                                                                <p><strong>Date:</strong> <?= h(formatDate($row['date'])) ?></p>
                                                                <p><strong>Client:</strong> <?= h($row['client']) ?></p>
                                                            </div>
                                                            <div class="col-md-6">
                                                                <p><strong>Article:</strong> <?= h($row['article'] ?: '—') ?></p>
                                                                <p><strong>Error Made By:</strong> <?= h($row['team_error_made_by'] ?: '—') ?></p>
                                                                <p><strong>Error Taken By:</strong> <?= h($row['error_taken_by'] ?: '—') ?></p>
                                                            </div>
                                                        </div>
                                                        <hr>
                                                        <h6><i class="fas fa-sticky-note me-2"></i>Reason for Errors:</h6>
                                                        <div class="bg-light p-3 rounded">
                                                            <p class="mb-0"><?= nl2br(h($row['reason_for_errors'])) ?></p>
                                                        </div>
                                                    </div>
                                                    <div class="modal-footer">
                                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="12" class="text-center py-5">
                                        <div class="text-muted">
                                            <i class="fas fa-file-alt fa-3x mb-3"></i>
                                            <h5>No article error entries found</h5>
                                            <p class="mb-0">Get started by adding your first article error entry.</p>
                                            <a href="error_entry_team.php?mode=add" class="btn btn-primary mt-2">
                                                <i class="fas fa-plus me-1"></i> Add Entry
                                            </a>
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
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js"></script>
    <script>
        // Auto-dismiss alerts after 5 seconds
        document.addEventListener('DOMContentLoaded', function() {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                setTimeout(() => {
                    if (alert.isConnected) {
                        const bsAlert = new bootstrap.Alert(alert);
                        bsAlert.close();
                    }
                }, 5000);
            });

            // Initialize Select2 for form dropdowns with custom template for articles
            $('.select2').select2({
                width: '100%',
                placeholder: function() {
                    return $(this).data('placeholder');
                },
                allowClear: true,
                tags: false, // Disable tags since we're selecting from predefined lists
                templateResult: function(data) {
                    if (!data.id) {
                        return data.text;
                    }
                    
                    // Check if this is an article option with custom HTML
                    if (data.element && $(data.element).find('.article-option').length) {
                        return $('<span class="article-option">' + 
                               '<span class="article-text">' + data.text + '</span>' +
                               '<span class="client-text">' + $(data.element).data('client') + '</span>' +
                               '</span>');
                    }
                    
                    return data.text;
                },
                templateSelection: function(data) {
                    if (!data.id) {
                        return data.text;
                    }
                    
                    // For selected item, show just the name
                    if (data.element && $(data.element).find('.article-option').length) {
                        return data.text;
                    }
                    
                    return data.text;
                }
            });
            
            $('.select2-sm').select2({
                width: '100%',
                placeholder: 'Select',
                minimumResultsForSearch: 10
            });

            // Initialize Select2 for employee dropdowns with no tags
            $('#team_error_made_by, #error_taken_by').select2({
                width: '100%',
                placeholder: 'Select employee',
                allowClear: true,
                tags: false,
                minimumResultsForSearch: 5
            });

            // Financial Week calculation (April 1 to March 31 - Matches XML / Meeting reports)
            function getFiscalWeekNumber(dateStr) {
                if (!dateStr) return '';
                let d, m, y;
                if (dateStr.includes('-')) {
                    const p = dateStr.split('-');
                    if (p[0].length === 4) {
                        y = parseInt(p[0], 10);
                        m = parseInt(p[1], 10);
                        d = parseInt(p[2], 10);
                    } else {
                        d = parseInt(p[0], 10);
                        m = parseInt(p[1], 10);
                        y = parseInt(p[2], 10);
                    }
                } else {
                    return '';
                }
                if (!d || !m || !y || isNaN(d) || isNaN(m) || isNaN(y)) return '';

                const targetDate = new Date(y, m - 1, d);
                const fiscalStartYear = (m < 4) ? (y - 1) : y;
                const fiscalStart = new Date(fiscalStartYear, 3, 1); // April 1st

                if (targetDate < fiscalStart) return 1;

                let sundays = 0;
                let cur = new Date(fiscalStart);
                while (cur < targetDate) {
                    if (cur.getDay() === 0) { // Sunday
                        sundays++;
                    }
                    cur.setDate(cur.getDate() + 1);
                }
                return (1 + sundays);
            }

            const dateInput = document.getElementById('date');
            const weekInput = document.getElementById('week');

            function syncFiscalWeek() {
                if (dateInput && weekInput && dateInput.value) {
                    const wk = getFiscalWeekNumber(dateInput.value);
                    if (wk) {
                        weekInput.value = 'Week ' + wk;
                    }
                }
            }

            // Date picker & financial week auto-fill
            if (dateInput) {
                dateInput.addEventListener('focus', function() {
                    if (!this.value) {
                        const today = new Date();
                        const day = String(today.getDate()).padStart(2, '0');
                        const month = String(today.getMonth() + 1).padStart(2, '0');
                        const year = today.getFullYear();
                        this.value = `${day}-${month}-${year}`;
                        if (weekInput && !weekInput.value) {
                            syncFiscalWeek();
                        }
                    }
                });

                dateInput.addEventListener('change', syncFiscalWeek);
                dateInput.addEventListener('input', function() {
                    if (this.value && this.value.length === 10) {
                        syncFiscalWeek();
                    }
                });
            }

            // Form validation
            const form = document.getElementById('articleErrorForm');
            if (form) {
                form.addEventListener('submit', function(e) {
                    const clientSelect = document.getElementById('client');
                    const weekInput = document.getElementById('week');
                    const dateInput = document.getElementById('date');
                    
                    let isValid = true;
                    
                    // Reset previous errors
                    [clientSelect, weekInput, dateInput].forEach(el => {
                        el.classList.remove('is-invalid');
                        const feedback = el.nextElementSibling;
                        if (feedback && feedback.classList.contains('invalid-feedback')) {
                            feedback.remove();
                        }
                    });
                    
                    // Validate client
                    if (!clientSelect.value) {
                        clientSelect.classList.add('is-invalid');
                        const feedback = document.createElement('div');
                        feedback.className = 'invalid-feedback';
                        feedback.textContent = 'Please select a client';
                        clientSelect.parentNode.appendChild(feedback);
                        isValid = false;
                    }
                    
                    // Auto-calculate week if date is provided and week is empty
                    if (dateInput && weekInput && !weekInput.value.trim() && dateInput.value.trim()) {
                        syncFiscalWeek();
                    }

                    // Validate week
                    if (!weekInput.value.trim()) {
                        weekInput.classList.add('is-invalid');
                        const feedback = document.createElement('div');
                        feedback.className = 'invalid-feedback';
                        feedback.textContent = 'Week is required';
                        weekInput.parentNode.appendChild(feedback);
                        isValid = false;
                    }
                    
                    // Validate date
                    if (!dateInput.value.trim()) {
                        dateInput.classList.add('is-invalid');
                        const feedback = document.createElement('div');
                        feedback.className = 'invalid-feedback';
                        feedback.textContent = 'Date is required';
                        dateInput.parentNode.appendChild(feedback);
                        isValid = false;
                    } else if (!/^\d{2}-\d{2}-\d{4}$/.test(dateInput.value)) {
                        dateInput.classList.add('is-invalid');
                        const feedback = document.createElement('div');
                        feedback.className = 'invalid-feedback';
                        feedback.textContent = 'Date must be in DD-MM-YYYY format';
                        dateInput.parentNode.appendChild(feedback);
                        isValid = false;
                    }
                    
                    if (!isValid) {
                        e.preventDefault();
                        e.stopPropagation();
                    }
                });
            }
            
            // Initialize all modals
            var commentModals = document.querySelectorAll('.modal');
            commentModals.forEach(function(modal) {
                new bootstrap.Modal(modal);
            });
        });
        
        // Function to filter articles by selected client
        function filterArticlesByClient() {
            const clientSelect = document.getElementById('client');
            const articleSelect = document.getElementById('article');
            const selectedClient = clientSelect.value;
            
            if (!selectedClient) {
                // If no client selected, show all articles
                $(articleSelect).find('option').show();
                return;
            }
            
            // Hide all options first
            $(articleSelect).find('option').hide();
            
            // Show the empty option
            $(articleSelect).find('option[value=""]').show();
            
            // Show articles that match the selected client or don't have client data
            $(articleSelect).find('option').each(function() {
                const $option = $(this);
                const articleClient = $option.data('client');
                
                if (!articleClient || articleClient === selectedClient) {
                    $option.show();
                }
            });
            
            // Reset selection if current selection is not visible
            const currentValue = articleSelect.value;
            const currentOption = $(articleSelect).find(`option[value="${currentValue}"]`);
            if (!currentOption.is(':visible')) {
                articleSelect.value = '';
                $(articleSelect).trigger('change');
            }
        }
        
        // Export to Excel function
        function exportToExcel() {
            const table = document.getElementById('articleErrorTable');
            if (!table) return;
            
            // Create a new table for export (excluding Actions column)
            const exportTable = document.createElement('table');
            
            // Clone the header row without the last column (Actions)
            const originalHeader = table.rows[0];
            const exportHeader = document.createElement('tr');
            
            // Export headers (excluding Actions column)
            const headers = ['ID', 'Week', 'Date', 'Team', 'Department', 'Error Taken By', 'Internal/External', 'Client Name', 'Article', 'Error Type', 'Error Subtype', 'Y/N', 'Error Made By', 'Reason for Errors'];
            
            headers.forEach(headerText => {
                const th = document.createElement('th');
                th.textContent = headerText;
                exportHeader.appendChild(th);
            });
            
            exportTable.appendChild(exportHeader);
            
            // Process data rows
            const dataRows = table.querySelectorAll('tbody tr');
            dataRows.forEach(originalRow => {
                // Skip empty rows (no entries message)
                if (originalRow.cells.length <= 1) return;
                
                const exportRow = document.createElement('tr');
                
                // Extract data from each column
                const cells = originalRow.cells;
                
                // ID
                let cellText = cells[0].textContent.trim();
                let td = document.createElement('td');
                td.textContent = cellText;
                exportRow.appendChild(td);
                
                // Week
                const weekBadge = cells[1].querySelector('.badge');
                cellText = weekBadge ? weekBadge.textContent.trim() : cells[1].textContent.trim();
                td = document.createElement('td');
                td.textContent = cellText;
                exportRow.appendChild(td);
                
                // Date
                const dateSmall = cells[2].querySelector('small');
                cellText = dateSmall ? dateSmall.textContent.trim() : cells[2].textContent.trim();
                td = document.createElement('td');
                td.textContent = cellText;
                exportRow.appendChild(td);
                
                // Client
                const clientSpan = cells[3].querySelector('.fw-semibold');
                cellText = clientSpan ? clientSpan.textContent.trim() : cells[3].textContent.trim();
                td = document.createElement('td');
                td.textContent = cellText;
                exportRow.appendChild(td);
                
                // Article
                const articleSpan = cells[4].querySelector('.text-primary');
                cellText = articleSpan ? articleSpan.textContent.trim() : cells[4].textContent.trim();
                td = document.createElement('td');
                td.textContent = cellText === '—' ? '' : cellText;
                exportRow.appendChild(td);
                
                // Type of Errors (extract from modal data if available)
                cellText = cells[5].textContent.replace('View', '').trim();
                td = document.createElement('td');
                td.textContent = cellText === '—' ? '' : cellText;
                exportRow.appendChild(td);
                
                // Error Made By
                cellText = cells[6].textContent.trim();
                td = document.createElement('td');
                td.textContent = cellText === '—' ? '' : cellText;
                exportRow.appendChild(td);
                
                // Error Taken By
                cellText = cells[7].textContent.trim();
                td = document.createElement('td');
                td.textContent = cellText === '—' ? '' : cellText;
                exportRow.appendChild(td);
                
                // Reason for Errors
                cellText = cells[8].textContent.replace('View', '').trim();
                td = document.createElement('td');
                td.textContent = cellText === '—' ? '' : cellText;
                exportRow.appendChild(td);
                
                
                // Created Date
                const createdSmall = cells[9].querySelector('small');
                cellText = createdSmall ? createdSmall.textContent.trim() : cells[10].textContent.trim();
                td = document.createElement('td');
                td.textContent = cellText;
                exportRow.appendChild(td);
                
                exportTable.appendChild(exportRow);
            });
            
            // Create worksheet
            const ws = XLSX.utils.table_to_sheet(exportTable);
            
            // Set column widths
            const wscols = [
                {wch: 8},   // ID
                {wch: 15},  // Week
                {wch: 12},  // Date
                {wch: 10},  // Team
                {wch: 15},  // Department
                {wch: 20},  // Error Taken By
                {wch: 15},  // Internal/External
                {wch: 25},  // Client Name
                {wch: 30},  // Article
                {wch: 25},  // Error Type
                {wch: 20},  // Error Subtype
                {wch: 8},   // Y/N
                {wch: 20},  // Error Made By
                {wch: 40}   // Reason
            ];
            ws['!cols'] = wscols;
            
            const wb = XLSX.utils.book_new();
            XLSX.utils.book_append_sheet(wb, ws, "Article Errors");
            
            // Generate filename
            const date = new Date().toISOString().slice(0, 10);
            const filename = `Article_Errors_${date}.xlsx`;
            
            XLSX.writeFile(wb, filename);
        }
    </script>
</body>
</html>