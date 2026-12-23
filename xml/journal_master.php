<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require 'db.php';

if (session_status() === PHP_SESSION_NONE) { 
    session_start(); 
}

$chkMiscCol = $mysqli->query("SHOW COLUMNS FROM `journal_master` LIKE 'misc'");
if ($chkMiscCol && $chkMiscCol->num_rows === 0) {
    $mysqli->query("ALTER TABLE `journal_master` ADD COLUMN `misc` VARCHAR(500) NULL AFTER `month`");
}

// Helper functions
if (!function_exists('h')) {
    function h($s) { 
        return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); 
    }
}

function formatDate($d) {
    if (empty($d) || $d === '0000-00-00' || $d === '0000-00-00 00:00:00') return '—';
    return date('d-m-Y', strtotime($d));
}

function redirect_with($params =[]) {
    $base = 'journal_master.php';
    if (!empty($params)) $base .= '?' . http_build_query($params);
    header("Location: $base");
    exit;
}

// Fetch client list for dropdown
function getClients($mysqli) {
    $clients =[];
    $sql = "SELECT client_id, client_name, team_client_name, company_name FROM client_master WHERE status = 'Active' ORDER BY team_client_name";
    $result = $mysqli->query($sql);
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $clients[] = $row;
        }
    }
    return $clients;
}

// Fetch team list from team_master (Only WK and UQ)
function getTeams($mysqli) {
    // Ensure both WK and UQ exist in team_master so both always appear in the dropdown
    foreach (['WK', 'UQ'] as $reqTeam) {
        $chk = $mysqli->prepare("SELECT team_id FROM team_master WHERE UPPER(TRIM(team_name)) = ? LIMIT 1");
        if ($chk) {
            $chk->bind_param("s", $reqTeam);
            $chk->execute();
            $resChk = $chk->get_result();
            $exists = ($resChk && $resChk->num_rows > 0);
            $chk->close();
            if (!$exists) {
                $ins = $mysqli->prepare("INSERT INTO team_master (team_name, status) VALUES (?, 'Active')");
                if ($ins) {
                    $ins->bind_param("s", $reqTeam);
                    $ins->execute();
                    $ins->close();
                }
            }
        }
    }

    $teams = [];
    $sql = "SELECT team_id, TRIM(team_name) AS team_name FROM team_master WHERE UPPER(TRIM(team_name)) IN ('WK', 'UQ') ORDER BY FIELD(UPPER(TRIM(team_name)), 'WK', 'UQ')";
    $result = $mysqli->query($sql);
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $teams[] = $row;
        }
    }
    return $teams;
}

// Month options
function getMonths() {
    return[
        'January', 'February', 'March', 'April', 'May', 'June',
        'July', 'August', 'September', 'October', 'November', 'December'
    ];
}

// Handle POST actions
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $action = $_POST['action'] ?? '';
    
    // ---------------------------------------------------------
    // HANDLE IMPORT LOGIC (XLSX Format)
    // ---------------------------------------------------------
    if ($action === 'import_excel') {
        if (isset($_FILES['excel_file']) && $_FILES['excel_file']['error'] === 0) {
            
            // Multi-format Parser (SimpleXLSX, SimpleXLS, and CSV)
            $tmpFile = $_FILES['excel_file']['tmp_name'];
            $fileName = $_FILES['excel_file']['name'];
            $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

            $rows = null;

            // 1. Try SimpleXLSX for .xlsx files
            $libPath = dirname(__DIR__) . '/simplexlsx-master/src/SimpleXLSX.php';
            if (!file_exists($libPath)) $libPath = dirname(__DIR__) . '/simplexlsx-master/SimpleXLSX.php';
            if (!file_exists($libPath)) $libPath = 'simplexls-master/src/SimpleXLSX.php';
            if (!file_exists($libPath)) $libPath = __DIR__ . '/simplexlsx-master/src/SimpleXLSX.php';

            if (file_exists($libPath)) {
                require_once $libPath;
                if (class_exists('Shuchkin\SimpleXLSX')) {
                    $xlsx = Shuchkin\SimpleXLSX::parse($tmpFile);
                    if ($xlsx) {
                        $rows = $xlsx->rows();
                    }
                } elseif (class_exists('SimpleXLSX')) {
                    $xlsx = SimpleXLSX::parse($tmpFile);
                    if ($xlsx) {
                        $rows = $xlsx->rows();
                    }
                }
            }

            // 2. If not parsed, try SimpleXLS for .xls (legacy binary format)
            if (!$rows) {
                $xlsLib = dirname(__DIR__) . '/simplexls-master/src/SimpleXLS.php';
                if (!file_exists($xlsLib)) $xlsLib = dirname(__DIR__) . '/simplexls-master/SimpleXLS.php';
                if (!file_exists($xlsLib)) $xlsLib = 'simplexls-master/src/SimpleXLS.php';
                if (!file_exists($xlsLib)) $xlsLib = __DIR__ . '/simplexls-master/src/SimpleXLS.php';

                if (file_exists($xlsLib)) {
                    require_once $xlsLib;
                    if (class_exists('Shuchkin\SimpleXLS')) {
                        $xls = Shuchkin\SimpleXLS::parse($tmpFile);
                        if ($xls) {
                            $rows = $xls->rows();
                        }
                    } elseif (class_exists('SimpleXLS')) {
                        $xls = SimpleXLS::parse($tmpFile);
                        if ($xls) {
                            $rows = $xls->rows();
                        }
                    }
                }
            }

            // 3. Fallback: Parse as CSV or text format (e.g. downloaded sample)
            if (!$rows) {
                $csvRows = [];
                if (($handle = fopen($tmpFile, "r")) !== FALSE) {
                    while (($data = fgetcsv($handle, 10000, ",", '"', "\\")) !== FALSE) {
                        if (count($data) === 1 && strpos($data[0], ';') !== false) {
                            $data = str_getcsv($data[0], ';');
                        } elseif (count($data) === 1 && strpos($data[0], "\t") !== false) {
                            $data = str_getcsv($data[0], "\t");
                        }
                        $csvRows[] = $data;
                    }
                    fclose($handle);
                }
                if (!empty($csvRows) && count($csvRows) > 1) {
                    $rows = $csvRows;
                }
            }

            // Process Rows
            if ($rows && is_array($rows)) {
                $imported_count = 0;
                $updated_count = 0;
                $skipped_count = 0;
                $error_details =[];
                
                // Pre-fetch clients and teams to map names to IDs quickly
                $clients_map =[];
                $res = $mysqli->query("SELECT client_id, client_name, team_client_name FROM client_master");
                if($res) {
                    while($row = $res->fetch_assoc()) {
                        $clients_map[strtolower(trim($row['client_name']))] = $row['client_id'];
                        if (!empty($row['team_client_name'])) $clients_map[strtolower(trim($row['team_client_name']))] = $row['client_id'];
                    }
                }

                $teams_map =[];
                $res = $mysqli->query("SELECT team_id, team_name FROM team_master");
                if($res) {
                    while($row = $res->fetch_assoc()) {
                        $teams_map[strtolower(trim($row['team_name']))] = $row['team_id'];
                    }
                }
                
                foreach ($rows as $k => $r) {
                    if ($k === 0) continue; // Skip Header Row

                    // Columns: Client, Team, WK_NEW Journals, Year_Volume_Issue, Pubcode, ISSN, Month, Misc
                    $client_raw = trim($r[0] ?? '');
                    $team_raw = trim($r[1] ?? '');
                    $wk_new_journals = trim($r[2] ?? '');
                    $year_volume_issue = trim($r[3] ?? '');
                    $pubcode = trim($r[4] ?? '');
                    $issn = trim($r[5] ?? '');
                    $month = trim($r[6] ?? '');
                    $misc = trim($r[7] ?? '');

                    // Skip if essential data is missing
                    if (empty($client_raw) || empty($wk_new_journals)) {
                        $skipped_count++;
                        $error_details[] = "Row " . ($k + 1) . ": Missing Client or WK_NEW Journals";
                        continue;
                    }

                    // Resolve Client ID (or auto-create in client_master if not found)
                    $client_id = $clients_map[strtolower($client_raw)] ?? 0;
                    if ($client_id === 0 && !empty($client_raw)) {
                        $ins_c = $mysqli->prepare("INSERT INTO client_master (client_name, team_client_name, template, tds_percentage, igst, status, created_date) VALUES (?, ?, '', 0.00, 0.00, 'Active', NOW())");
                        $ins_c->bind_param("ss", $client_raw, $client_raw);
                        if ($ins_c->execute()) {
                            $client_id = (int)$mysqli->insert_id;
                            $clients_map[strtolower($client_raw)] = $client_id;
                        }
                        $ins_c->close();
                    }
                    if ($client_id === 0) {
                        $skipped_count++;
                        $error_details[] = "Row " . ($k + 1) . ": Client '$client_raw' not found in database";
                        continue;
                    }

                    // Resolve Team ID
                    $team_id = NULL;
                    if (!empty($team_raw)) {
                        $team_id = $teams_map[strtolower($team_raw)] ?? NULL;
                    }

                    // Check if entry already exists (by client + journal + pubcode)
                    $checkStmt = $mysqli->prepare("SELECT id FROM journal_master WHERE client_id = ? AND wk_new_journals = ? AND pubcode = ?");
                    $checkStmt->bind_param("iss", $client_id, $wk_new_journals, $pubcode);
                    $checkStmt->execute();
                    $checkRes = $checkStmt->get_result();
                    $exists = $checkRes->num_rows > 0;
                    $row_id = $exists ? $checkRes->fetch_assoc()['id'] : 0;
                    $checkStmt->close();

                    $status = 'Active';

                    if (!$exists) {
                        // Insert new record
                        $insertStmt = $mysqli->prepare("INSERT INTO journal_master (client_id, team_id, wk_new_journals, year_volume_issue, pubcode, issn, month, misc, status, created_date) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
                        $insertStmt->bind_param("iisssssss", $client_id, $team_id, $wk_new_journals, $year_volume_issue, $pubcode, $issn, $month, $misc, $status);
                        
                        if ($insertStmt->execute()) {
                            $imported_count++;
                        } else {
                            $skipped_count++;
                            $error_details[] = "Row " . ($k + 1) . ": " . $mysqli->error;
                        }
                        $insertStmt->close();
                    } else {
                        // Update existing record
                        $updateStmt = $mysqli->prepare("UPDATE journal_master SET team_id = ?, year_volume_issue = ?, issn = ?, month = ?, misc = ?, updated_date = NOW() WHERE id = ?");
                        $updateStmt->bind_param("issssi", $team_id, $year_volume_issue, $issn, $month, $misc, $row_id);
                        
                        if ($updateStmt->execute()) {
                            $updated_count++;
                        }
                        $updateStmt->close();
                    }
                }
                
                $msg = "Process Complete.<br>";
                $msg .= "<strong>Imported:</strong> $imported_count new journals.<br>";
                $msg .= "<strong>Updated:</strong> $updated_count existing journals.<br>";
                $msg .= "<strong>Skipped:</strong> $skipped_count rows.";
                
                if (!empty($error_details)) {
                    $msg .= "<br><small class='text-danger'>" . implode("<br>", array_slice($error_details, 0, 5)) . "</small>";
                    if (count($error_details) > 5) {
                        $msg .= "<br>... and " . (count($error_details) - 5) . " more errors.";
                    }
                }
                
                $type = ($imported_count > 0 || $updated_count > 0) ? 'success' : 'warning';
                redirect_with(['msg' => $msg, 'type' => $type]);

            } else {
                $err = (method_exists('Shuchkin\SimpleXLSX', 'parseError')) ? Shuchkin\SimpleXLSX::parseError() : 'Unknown Error';
                redirect_with(['msg' => 'SimpleXLSX Parse Error: ' . $err, 'type' => 'danger']);
            }
        } else {
            redirect_with(['msg' => 'No file uploaded or file error.', 'type' => 'danger']);
        }
    }
    
    if ($action === 'add' || $action === 'edit') {
        $client_name_input = trim($_POST['client_name'] ?? '');
        $team_id = (int)trim($_POST['team_id'] ?? '');
        $wk_new_journals = trim($_POST['wk_new_journals'] ?? '');
        $year_volume_issue = trim($_POST['year_volume_issue'] ?? '');
        $pubcode = trim($_POST['pubcode'] ?? '');
        $issn = trim($_POST['issn'] ?? '');
        $month = trim($_POST['month'] ?? '');
        $status = trim($_POST['status'] ?? 'Active');
        $misc = trim($_POST['existing_misc'] ?? '');

        if (isset($_FILES['misc_file']) && $_FILES['misc_file']['error'] !== UPLOAD_ERR_NO_FILE) {
            if ($_FILES['misc_file']['error'] === UPLOAD_ERR_INI_SIZE || $_FILES['misc_file']['error'] === UPLOAD_ERR_FORM_SIZE) {
                redirect_with(['mode' => $action, 'msg' => 'File is too large. Maximum allowed upload size is ' . ini_get('upload_max_filesize') . '.', 'type' => 'danger']);
            } elseif ($_FILES['misc_file']['error'] !== UPLOAD_ERR_OK) {
                redirect_with(['mode' => $action, 'msg' => 'File upload failed (Error code: ' . (int)$_FILES['misc_file']['error'] . ').', 'type' => 'danger']);
            } elseif (!empty($_FILES['misc_file']['name'])) {
                $uploadDir = __DIR__ . '/uploads/journal_misc/';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0775, true);
                }
                $origName = basename($_FILES['misc_file']['name']);
                $safeName = time() . '_' . preg_replace('/[^A-Za-z0-9._-]/', '_', $origName);
                $destPath = $uploadDir . $safeName;
                if (move_uploaded_file($_FILES['misc_file']['tmp_name'], $destPath)) {
                    $misc = 'uploads/journal_misc/' . $safeName;
                } else {
                    redirect_with(['mode' => $action, 'msg' => 'Failed to save uploaded file. Please check folder permissions.', 'type' => 'danger']);
                }
            }
        }
        
        if (empty($client_name_input)) {
            redirect_with(['msg' => 'Client Name is required.', 'type' => 'danger']);
        }
        
        // Find or create client_id by client_name
        $client_id = 0;
        $c_stmt = $mysqli->prepare("SELECT client_id FROM client_master WHERE client_name = ? OR team_client_name = ? LIMIT 1");
        $c_stmt->bind_param("ss", $client_name_input, $client_name_input);
        $c_stmt->execute();
        $c_res = $c_stmt->get_result();
        if ($c_res->num_rows > 0) {
            $client_id = (int)$c_res->fetch_assoc()['client_id'];
        } else {
            // Automatically add new client to client_master
            $ins_c = $mysqli->prepare("INSERT INTO client_master (client_name, team_client_name, template, tds_percentage, igst, status, created_date) VALUES (?, ?, '', 0.00, 0.00, 'Active', NOW())");
            $ins_c->bind_param("ss", $client_name_input, $client_name_input);
            if ($ins_c->execute()) {
                $client_id = (int)$mysqli->insert_id;
            }
            $ins_c->close();
        }
        $c_stmt->close();
        
        if ($client_id === 0) {
            redirect_with(['mode' => $action, 'msg' => 'Unable to process or save Client Name.', 'type' => 'danger']);
        }
        
        if (empty($wk_new_journals)) {
            redirect_with(['msg' => 'WK_NEW Journals field is required.', 'type' => 'danger']);
        }
        
        if ($action === 'add') {
            $check_stmt = $mysqli->prepare("SELECT id FROM journal_master WHERE client_id = ? AND wk_new_journals = ?");
            $check_stmt->bind_param("is", $client_id, $wk_new_journals);
            $check_stmt->execute();
            $check_stmt->store_result();
            
            if ($check_stmt->num_rows > 0) {
                $check_stmt->close();
                redirect_with(['msg' => 'Journal entry already exists for this client with same journal name.', 'type' => 'danger']);
            }
            $check_stmt->close();
            
            $stmt = $mysqli->prepare("INSERT INTO journal_master (client_id, team_id, wk_new_journals, year_volume_issue, pubcode, issn, month, misc, status, created_date) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
            $stmt->bind_param("iisssssss", $client_id, $team_id, $wk_new_journals, $year_volume_issue, $pubcode, $issn, $month, $misc, $status);
            
            if ($stmt->execute()) {
                redirect_with(['msg' => "Journal entry for '$client_name_input' added successfully", 'type' => 'success']);
            } else {
                redirect_with(['msg' => 'Error adding journal entry: ' . $stmt->error, 'type' => 'danger']);
            }
            $stmt->close();
        }
        
        if ($action === 'edit') {
            $id = (int)($_POST['id'] ?? 0);
            
            if ($id > 0) {
                $check_stmt = $mysqli->prepare("SELECT id FROM journal_master WHERE client_id = ? AND wk_new_journals = ? AND id != ?");
                $check_stmt->bind_param("isi", $client_id, $wk_new_journals, $id);
                $check_stmt->execute();
                $check_stmt->store_result();
                
                if ($check_stmt->num_rows > 0) {
                    $check_stmt->close();
                    redirect_with(['msg' => 'Journal entry already exists for this client with same journal name.', 'type' => 'danger']);
                }
                $check_stmt->close();
                
                $stmt = $mysqli->prepare("UPDATE journal_master SET client_id = ?, team_id = ?, wk_new_journals = ?, year_volume_issue = ?, pubcode = ?, issn = ?, month = ?, misc = ?, status = ?, updated_date = NOW() WHERE id = ?");
                $stmt->bind_param("iisssssssi", $client_id, $team_id, $wk_new_journals, $year_volume_issue, $pubcode, $issn, $month, $misc, $status, $id);
                
                if ($stmt->execute()) {
                    redirect_with(['msg' => "Journal entry updated successfully", 'type' => 'success']);
                } else {
                    redirect_with(['msg' => 'Error updating journal entry: ' . $stmt->error, 'type' => 'danger']);
                }
                $stmt->close();
            }
        }
    }
    
    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        
        if ($id > 0) {
            $res = $mysqli->prepare("SELECT cm.client_name FROM journal_master jm JOIN client_master cm ON jm.client_id = cm.client_id WHERE jm.id = ?");
            $res->bind_param("i", $id);
            $res->execute();
            $res->bind_result($client_name);
            $res->fetch();
            $res->close();
            
            $del = $mysqli->prepare("DELETE FROM journal_master WHERE id = ?");
            $del->bind_param("i", $id);
            $del->execute();
            $del->close();
            
            redirect_with(['msg' => "Journal entry for '$client_name' deleted", 'type' => 'warning']);
        }
    }
    
    if ($action === 'toggle') {
        $id = (int)($_POST['id'] ?? 0);
        
        if ($id > 0) {
            $res = $mysqli->prepare("SELECT jm.status, cm.client_name FROM journal_master jm JOIN client_master cm ON jm.client_id = cm.client_id WHERE jm.id = ?");
            $res->bind_param("i", $id);
            $res->execute();
            $res->bind_result($current_status, $client_name);
            $res->fetch();
            $res->close();
            
            if ($client_name) {
                $newStatus = ($current_status === 'Active') ? 'Inactive' : 'Active';
                
                $upd = $mysqli->prepare("UPDATE journal_master SET status = ?, updated_date = NOW() WHERE id = ?");
                $upd->bind_param("si", $newStatus, $id);
                $upd->execute();
                $upd->close();
                
                redirect_with(['msg' => "Journal entry status for '$client_name' changed to $newStatus", 'type' => 'info']);
            }
        }
    }
    
    if ($action !== 'import_excel') {
        redirect_with();
    }
}

// Get mode
$mode = $_GET['mode'] ?? 'view';
$editEntry = null;

if ($mode === 'edit') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id > 0) {
        $stmt = $mysqli->prepare("SELECT jm.id, jm.client_id, jm.team_id, jm.wk_new_journals, jm.year_volume_issue, jm.pubcode, jm.issn, jm.month, jm.misc, jm.status, jm.created_date, jm.updated_date, cm.client_name, cm.team_client_name, cm.company_name, tm.team_name FROM journal_master jm JOIN client_master cm ON jm.client_id = cm.client_id LEFT JOIN team_master tm ON jm.team_id = tm.team_id WHERE jm.id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $editEntry = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    }
    if (!$editEntry) $mode = 'view';
}

// Get search and filter parameters
$q = trim($_GET['q'] ?? '');
$fstatus = $_GET['status'] ?? '';
$sort = $_GET['sort'] ?? 'created_date';
$dir = strtolower($_GET['dir'] ?? 'desc');

// Validate sort column
$allowed_sorts =['jm.created_date', 'jm.updated_date', 'cm.client_name', 'jm.client_id', 'jm.wk_new_journals', 'jm.pubcode', 'jm.issn', 'tm.team_name', 'jm.month'];
if (!in_array($sort, $allowed_sorts)) {
    $sort = 'jm.created_date';
}

// Build query
$sql = "SELECT jm.id, jm.client_id, jm.team_id, jm.wk_new_journals, jm.year_volume_issue, jm.pubcode, jm.issn, jm.month, jm.misc, jm.status, jm.created_date, jm.updated_date, 
               cm.client_name, cm.team_client_name, cm.company_name, tm.team_name 
        FROM journal_master jm 
        JOIN client_master cm ON jm.client_id = cm.client_id
        LEFT JOIN team_master tm ON jm.team_id = tm.team_id";
$cond = [];
$params = [];
$types = '';

if ($q !== '') {
    $cond[] = "(cm.client_name LIKE ? OR cm.team_client_name LIKE ? OR cm.company_name LIKE ? OR jm.wk_new_journals LIKE ? OR jm.year_volume_issue LIKE ? OR jm.pubcode LIKE ? OR jm.issn LIKE ? OR tm.team_name LIKE ? OR jm.month LIKE ?)";
    $like = "%$q%";
    $params = array_fill(0, 9, $like);
    $types .= str_repeat('s', 9);
}

if ($fstatus === 'Active' || $fstatus === 'Inactive') {
    $cond[] = "jm.status = ?";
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
    if ($stmt) {
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $entries = $stmt->get_result();
    } else {
        $entries = false;
        error_log("Query preparation failed: " . $mysqli->error);
    }
} else {
    $entries = $mysqli->query($sql);
    if (!$entries) {
        error_log("Query execution failed: " . $mysqli->error);
    }
}

// Get clients list
$clients = getClients($mysqli);
$teams = getTeams($mysqli);
$months = getMonths();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Journal Master</title>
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
            background-color: #f8f9fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .main-content {
            padding: 20px;
            max-width: 1800px;
            margin: 0 auto;
        }
        .table {
            border-collapse: separate !important;
            border-spacing: 0 !important;
        }
        .table th,
        .table thead th {
            background-color: var(--ash, #5e6b77) !important;
            color: #ffffff !important;
            border-bottom: 1px solid #dee2e6 !important;
            border-top: 1px solid #dee2e6 !important;
        }
        .table td,
        .table tbody td {
            vertical-align: middle !important;
            border-bottom: 1px solid #dee2e6 !important;
        }
        .table tbody tr:nth-child(even) td,
        table tbody tr:nth-child(even) td {
            background-color: #f2f4f6 !important;
        }
        .table tbody tr:nth-child(odd) td,
        table tbody tr:nth-child(odd) td {
            background-color: #ffffff !important;
        }
        .table tbody tr:hover td,
        table tbody tr:hover td {
            background-color: #e9ecef !important;
        }
        .card {
            box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
            border: 1px solid rgba(0, 0, 0, 0.125);
        }
        .btn-group-sm > .btn {
            padding: 0.25rem 0.5rem;
        }
        .journal-cell, .pubcode-cell {
            max-width: 250px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            cursor: pointer;
            position: relative;
        }
        .journal-cell:hover::after,
        .pubcode-cell:hover::after {
            content: attr(title);
            position: absolute;
            top: 100%;
            left: 0;
            background: white;
            border: 1px solid #ddd;
            padding: 10px;
            z-index: 1000;
            max-width: 400px;
            box-shadow: 0 0 10px rgba(0,0,0,0.1);
            white-space: normal;
            word-wrap: break-word;
        }
        .team-badge {
            font-size: 0.85em;
        }
        .month-badge {
            font-size: 0.85em;
            background-color: #6c757d;
        }
        .issn-cell {
            font-family: monospace;
            font-size: 0.9em;
        }
    </style>
</head>
<body>
    <?php require 'header.php'; ?>
    
    <div class="main-content">
        <?php if (!empty($_GET['msg'])): ?>
        <div class="alert alert-<?= h($_GET['type'] ?? 'info') ?> alert-dismissible fade show" role="alert">
            <?= $_GET['msg'] ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>

        <?php if($mode === 'add' || $mode === 'edit'): ?>
        
        <!-- Add/Edit Form -->
        <div class="page-title-container">
            <h4 class="mb-0 text-white"><i class="fas fa-newspaper me-2"></i><?= $mode === 'edit' ? 'Edit Journal Entry' : 'Add New Journal Entry' ?></h4>
            <a href="journal_master.php" class="btn btn-secondary btn-sm">
                <i class="fas fa-arrow-left me-1"></i> Back to List
            </a>
        </div>

        <div class="card">
            <div class="card-body">
                <form method="post" autocomplete="off" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="<?= $mode ?>">
                    <?php if($mode === 'edit'): ?>
                    <input type="hidden" name="id" value="<?= (int)($editEntry['id'] ?? 0) ?>">
                    <input type="hidden" name="existing_misc" value="<?= h($editEntry['misc'] ?? '') ?>">
                    <?php endif; ?>

                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="client_name" class="form-label">Client Name <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="client_name" name="client_name" 
                                       value="<?= isset($editEntry['team_client_name']) && !empty($editEntry['team_client_name']) ? h($editEntry['team_client_name']) : (isset($editEntry['client_name']) ? h($editEntry['client_name']) : '') ?>" 
                                       placeholder="Enter client name" autocomplete="off" required>
                            </div>
                        </div>
                        
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="team_id" class="form-label">Team</label>
                                <select class="form-control" id="team_id" name="team_id">
                                    <option value="">-- Select Team --</option>
                                    <?php foreach($teams as $team): ?>
                                        <option value="<?= $team['team_id'] ?>" <?= (isset($editEntry['team_id']) && $editEntry['team_id'] == $team['team_id']) ? 'selected' : '' ?>>
                                            <?= h($team['team_name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        
                        <div class="col-md-12">
                            <div class="mb-3">
                                <label for="wk_new_journals" class="form-label">New Journals<span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="wk_new_journals" name="wk_new_journals" 
                                       value="<?= isset($editEntry['wk_new_journals']) ? h($editEntry['wk_new_journals']) : '' ?>" 
                                       placeholder="Enter journal name" autocomplete="off" required>
                            </div>
                        </div>
                        
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="year_volume_issue" class="form-label">Year_Volume_Issue</label>
                                <input type="text" class="form-control" id="year_volume_issue" name="year_volume_issue" 
                                       value="<?= isset($editEntry['year_volume_issue']) ? h($editEntry['year_volume_issue']) : '' ?>" 
                                       placeholder="e.g., 2024_01_01" autocomplete="off">
                            </div>
                        </div>
                        
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="month" class="form-label">Date / Month</label>
                                <?php $defaultDateVal = !empty($editEntry['month']) ? $editEntry['month'] : date('Y-m-d'); ?>
                                <input type="date" class="form-control" id="month" name="month" 
                                       value="<?= h($defaultDateVal) ?>">
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="misc_file" class="form-label">Misc (Outlook, PDF, etc.)</label>
                                <input type="file" class="form-control" id="misc_file" name="misc_file"
                                       accept=".msg,.eml,.pdf,.doc,.docx,.xls,.xlsx,.txt,.csv,.png,.jpg,.jpeg,.zip">
                                <?php if(!empty($editEntry['misc'])): ?>
                                    <div class="d-inline-flex align-items-center gap-1 mt-1">
                                        <small class="text-muted me-1">Current:</small>
                                        <button type="button" class="btn btn-sm btn-outline-primary preview-misc-btn py-0 px-2"
                                                data-file="<?= h($editEntry['misc']) ?>"
                                                data-name="<?= h(basename($editEntry['misc'])) ?>">
                                            <i class="fas fa-eye me-1"></i> <?= h(basename($editEntry['misc'])) ?>
                                        </button>
                                        <a href="<?= h($editEntry['misc']) ?>" download="<?= h(basename($editEntry['misc'])) ?>"
                                           class="btn btn-sm btn-outline-success py-0 px-2" title="Download">
                                            <i class="fas fa-download"></i>
                                        </a>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="status" class="form-label">Status</label>
                                <select class="form-control" id="status" name="status">
                                    <option value="Active" <?= (isset($editEntry['status']) && $editEntry['status'] === 'Active') ? 'selected' : '' ?>>Active</option>
                                    <option value="Inactive" <?= (isset($editEntry['status']) && $editEntry['status'] === 'Inactive') ? 'selected' : '' ?>>Inactive</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex gap-2 mt-4">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save me-1"></i>
                            <?= $mode === 'edit' ? 'Update' : 'Add Journal Entry' ?>
                        </button>
                        <a href="journal_master.php" class="btn btn-outline-secondary">Cancel</a>
                    </div>
                </form>
            </div>
        </div>

        <?php else: ?>

        <!-- View Mode -->
        <div class="page-title-container">
            <div>
                <h4 class="mb-0 text-white"><i class="fas fa-newspaper me-2"></i>Assigned New Journals</h4>
                <p class="text-muted mb-0">Manage journals | Import Excel to bulk add/update</p>
            </div>
            <div>
                <button type="button" class="btn btn-primary btn-sm me-2" data-bs-toggle="modal" data-bs-target="#importModal">
                    <i class="fas fa-file-excel me-2"></i> Import Excel
                </button>
                <a href="journal_master.php?mode=add" class="btn btn-primary btn-sm">
                    <i class="fas fa-plus me-1"></i> Add New
                </a>
            </div>
        </div>

        <!-- Search and Filter Form -->
        <div class="card mb-4">
            <div class="card-body">
                <form method="get" class="row g-3 align-items-center">
                    <div class="col-md-4">
                        <input type="text" name="q" class="form-control form-control-sm" 
                               placeholder="Sort by client, journal, pubcode, ISSN, team, or month..." value="<?= h($q) ?>">
                    </div>
                    <div class="col-md-2">
                        <select name="status" class="form-select form-select-sm">
                            <option value="">Sort by Status</option>
                            <option value="Active" <?= $fstatus === 'Active' ? 'selected' : '' ?>>Active</option>
                            <option value="Inactive" <?= $fstatus === 'Inactive' ? 'selected' : '' ?>>Inactive</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <select name="sort" class="form-select form-select-sm">
                            <option value="cm.client_name" <?= $sort === 'cm.client_name' ? 'selected' : '' ?>>Sort by Client Name</option>
                            <option value="jm.client_id" <?= $sort === 'jm.client_id' ? 'selected' : '' ?>>Sort by Client ID</option>
                            <option value="jm.wk_new_journals" <?= $sort === 'jm.wk_new_journals' ? 'selected' : '' ?>>Sort by Journal Name</option>
                            <option value="jm.pubcode" <?= $sort === 'jm.pubcode' ? 'selected' : '' ?>>Sort by Pubcode</option>
                            <option value="jm.issn" <?= $sort === 'jm.issn' ? 'selected' : '' ?>>Sort by ISSN</option>
                            <option value="tm.team_name" <?= $sort === 'tm.team_name' ? 'selected' : '' ?>>Sort by Team</option>
                            <option value="jm.month" <?= $sort === 'jm.month' ? 'selected' : '' ?>>Sort by Month</option>
                            <option value="jm.created_date" <?= $sort === 'jm.created_date' ? 'selected' : '' ?>>Sort by Created Date</option>
                            <option value="jm.updated_date" <?= $sort === 'jm.updated_date' ? 'selected' : '' ?>>Sort by Updated Date</option>
                        </select>
                    </div>
                    <!--div class="col-md-2">
                        <select name="dir" class="form-select form-select-sm">
                            <option value="asc" <?= $dir === 'asc' ? 'selected' : '' ?>>Ascending</option>
                            <option value="desc" <?= $dir === 'desc' ? 'selected' : '' ?>>Descending</option>
                        </select>
                    </div-->
                    <div class="col-md-3">
                        <button type="submit" class="btn btn-primary btn-sm me-2">
                            <i class="fas fa-filter me-1"></i> Apply Filters
                        </button>
                        <a href="journal_master.php" class="btn btn-outline-secondary btn-sm">
                            <i class="fas fa-undo me-1"></i> Reset
                        </a>
                    </div>
                </form>
            </div>
        </div>

        <!-- Entries Table -->
        <div class="card">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <!-- Table headings matched exactly to required order -->
                        <thead class="table-light">
                            <tr>
                                <th class="fw-bold">S.No</th>
                                <th>Team</th>
                                <th>Client ID</th>
                                <!-- <th>WK_NEW Journals</th> -->
                                <th>New Journals</th>
                                <th>Year_Vol_Issue</th>
                                <!-- <th>Pubcode</th>
                                <th>ISSN</th> -->
                                <th>Month & Year</th>
                                <th>Misc</th>
                                <th width="100">Status</th>
                                <th width="120" class="text-center">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
    <?php if($entries && $entries->num_rows > 0): $i=0;?>
        <?php while($row = $entries->fetch_assoc()): $i=$i+1;?>
        <tr>
            <td class="fw-bold"><?= $i ?></td>
            <!-- Team Column -->
            <td>
                <?php if(!empty($row['team_name'])): ?>
                    <span class="badge bg-primary team-badge"><?= h($row['team_name']) ?></span>
                <?php else: ?>
                    <span class="text-muted">—</span>
                <?php endif; ?>
            </td>
            <!-- Team Client Name Column -->
            <td>
                <span class="fw-semibold"><?= h($row['team_client_name'] ?: $row['client_name']) ?></span>
            </td>
            <!-- Journal Name (New Journals) Column -->
            <td class="journal-cell" title="<?= h($row['wk_new_journals']) ?>">
                <?= !empty($row['wk_new_journals']) ? h($row['wk_new_journals']) : '—' ?>
            </td>
            <!-- Year_Vol_Issue Column -->
            <td>
                <?= !empty($row['year_volume_issue']) ? h($row['year_volume_issue']) : '<span class="text-muted">—</span>' ?>
            </td>
            <!-- Month Column -->
            <td>
                <?= !empty($row['month']) ? h($row['month']) : '<span class="text-muted">—</span>' ?>
            </td>
            <!-- Misc Column -->
            <td>
                <?php if(!empty($row['misc'])): ?>
                    <?php if(strpos($row['misc'], 'uploads/journal_misc/') === 0): ?>
                        <div class="d-inline-flex align-items-center gap-1">
                            <button type="button" class="btn btn-sm btn-outline-primary preview-misc-btn"
                                    data-file="<?= h($row['misc']) ?>"
                                    data-name="<?= h(basename($row['misc'])) ?>"
                                    title="Preview <?= h(basename($row['misc'])) ?>">
                                <i class="fas fa-eye me-1"></i> <?= h(basename($row['misc'])) ?>
                            </button>
                            <a href="<?= h($row['misc']) ?>" download="<?= h(basename($row['misc'])) ?>"
                               class="btn btn-sm btn-outline-success" title="Download <?= h(basename($row['misc'])) ?>">
                                <i class="fas fa-download"></i>
                            </a>
                        </div>
                    <?php else: ?>
                        <?= h($row['misc']) ?>
                    <?php endif; ?>
                <?php else: ?>
                    <span class="text-muted">—</span>
                <?php endif; ?>
            </td>
            <!-- Status Column -->
            <td>
                <form method="post" style="display:inline;">
                    <input type="hidden" name="action" value="toggle">
                    <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                    <button type="submit" class="btn btn-sm <?= $row['status'] === 'Active' ? 'btn-success' : 'btn-danger' ?>">
                        <?= h($row['status']) ?>
                    </button>
                </form>
            </td>
            <!-- Actions Column -->
            <td class="text-center">
                <div class="btn-group btn-group-sm" role="group">
                    <a href="journal_master.php?mode=edit&id=<?= (int)$row['id'] ?>" class="btn btn-primary" title="Edit">
                        <i class="fas fa-edit"></i>
                    </a>
                    <button type="button" class="btn btn-danger btn-delete-journal" 
                            data-id="<?= (int)$row['id'] ?>" 
                            data-name="<?= htmlspecialchars($row['wk_new_journals'] ?? '', ENT_QUOTES, 'UTF-8') ?>" 
                            title="Delete">
                        <i class="fas fa-trash"></i>
                    </button>
                </div>
            </td>
        </tr>
        <?php endwhile; ?>
    <?php else: ?>
        <tr><td colspan="9" class="text-center py-5">No entries found</td></tr>
    <?php endif; ?>
</tbody>
                        <!-- <tbody>
                            <?php if($entries && $entries->num_rows > 0): $i=0;?>
                                <?php while($row = $entries->fetch_assoc()): $i=$i+1;?>
                                <tr>
                                    <td> <?= $i ?></td>
                                    <td>
                                        <span class="fw-semibold"><?= h($row['client_name']) ?></span>
                                        <?php if(!empty($row['company_name'])): ?>
                                            <br><small class="text-muted"><?= h($row['company_name']) ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if(!empty($row['team_name'])): ?>
                                            <span class="badge bg-primary team-badge"><?= h($row['team_name']) ?></span>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="journal-cell" title="<?= h($row['wk_new_journals']) ?>">
                                        <?= !empty($row['wk_new_journals']) ? h($row['wk_new_journals']) : '—' ?>
                                    </td>
                                    <td>
                                        <?php if(!empty($row['year_volume_issue'])): ?>
                                            <small><?= h($row['year_volume_issue']) ?></small>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="pubcode-cell" title="<?= h($row['pubcode']) ?>">
                                        <?php if(!empty($row['pubcode'])): ?>
                                            <span class="badge bg-secondary"><?= h($row['pubcode']) ?></span>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="issn-cell">
                                        <?php if(!empty($row['issn'])): ?>
                                            <?= h($row['issn']) ?>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if(!empty($row['month'])): ?>
                                            <span class="badge month-badge"><?= h($row['month']) ?></span>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <form method="post" style="display:inline;">
                                            <input type="hidden" name="action" value="toggle">
                                            <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                            <button type="submit" class="btn btn-sm <?= $row['status'] === 'Active' ? 'btn-success' : 'btn-danger' ?>">
                                                <?= h($row['status']) ?>
                                            </button>
                                        </form>
                                    </td>
                                    <td class="text-center">
                                        <div class="btn-group btn-group-sm" role="group">
                                            <a href="journal_master.php?mode=edit&id=<?= (int)$row['id'] ?>" 
                                               class="btn btn-warning" title="Edit">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            <form method="post" style="display:inline;" 
                                                  onsubmit="return confirm('Are you sure you want to delete this journal entry?')">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                                <button type="submit" class="btn btn-danger" title="Delete">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="9" class="text-center py-5">
                                        <div class="text-muted">
                                            <i class="fas fa-newspaper fa-3x mb-3"></i>
                                            <h5>No journal entries found</h5>
                                            <p class="mb-0">Get started by adding your first journal entry.</p>
                                            <a href="journal_master.php?mode=add" class="btn btn-primary mt-2">
                                                <i class="fas fa-plus me-1"></i> Add New Entry
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody> -->
                    </table>
                </div>
            </div>
        </div>

        <?php endif; ?>
    </div>

    <!-- IMPORT MODAL -->
    <div class="modal fade" id="importModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-warning">
                    <h5 class="modal-title fw-bold">
                        <i class="fas fa-file-excel me-2"></i>Import Journals from Excel
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                
                <form action="" method="post" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="import_excel">
                    
                    <div class="modal-body">
                        <div class="row">
                            <div class="col-md-8">
                                <div class="mb-3">
                                    <label class="form-label fw-bold">Select Excel / CSV File (.xlsx, .xls, .csv)</label>
                                    <input type="file" name="excel_file" class="form-control" accept=".xlsx, .xls, .csv" required>
                                    <small class="text-muted">Maximum file size: 5MB</small>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-bold">Download Sample</label>
                                <button type="button" class="btn btn-outline-success w-100" onclick="downloadSample()">
                                    <i class="fas fa-download me-1"></i> Sample Format
                                </button>
                            </div>
                        </div>
                        
                        <div class="alert alert-info mt-3">
                            <h6 class="fw-bold"><i class="fas fa-info-circle me-1"></i> Excel Format Required:</h6>
                            <p class="mb-1"><strong>Columns in exact order (No extra columns):</strong></p>
                            <ol class="mb-2">
                                <li><strong>Client</strong> - Required (Must precisely match existing Client Name)</li>
                                <li><strong>Team</strong> - Optional (Matches existing Team Name)</li>
                                <li><strong>WK_NEW Journals</strong> - Required</li>
                                <li><strong>Year_Volume_Issue</strong> - Optional</li>
                                <li><strong>Pubcode</strong> - Optional</li>
                                <li><strong>ISSN</strong> - Optional</li>
                                <li><strong>Month</strong> - Optional</li>
                                <li><strong>Misc</strong> - Optional</li>
                            </ol>
                            
                            <div class="border-top pt-2 mt-2">
                                <p class="mb-1"><strong><i class="fas fa-exclamation-triangle me-1"></i> Rules:</strong></p>
                                <ul class="mb-0">
                                    <li>New records will be <span class="badge bg-success">INSERTED</span></li>
                                    <li>Existing records (matching Client + Journal + Pubcode) will be <span class="badge bg-warning">UPDATED</span></li>
                                    <li>Rows missing "Client" or "Journal" or containing a missing Client will be <span class="badge bg-danger">SKIPPED</span></li>
                                </ul>
                            </div>
                        </div>
                    </div>
                    
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                            <i class="fas fa-times me-1"></i> Close
                        </button>
                        <button type="submit" class="btn btn-dark">
                            <i class="fas fa-upload me-1"></i> Import Data
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- DELETE CONFIRMATION MODAL -->
    <div class="modal fade" id="deleteModal" tabindex="-1" aria-labelledby="deleteModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content shadow border-0">
                <div class="modal-header text-white" style="background-color: #5e6b77;">
                    <h5 class="modal-title fw-bold" id="deleteModalLabel">
                        <i class="fas fa-trash-alt me-2"></i>Delete Journal
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="post" action="journal_master.php">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" id="deleteJournalId" value="">
                    <div class="modal-body text-center py-4">
                        <i class="fas fa-exclamation-circle text-danger mb-3" style="font-size: 3.5rem;"></i>
                        <h5 class="fw-bold text-dark mb-2">Do you want to delete this journal?</h5>
                        <p class="text-muted mb-1 px-3" id="deleteJournalNameText" style="word-break: break-word; font-weight: 500;"></p>
                        <p class="text-muted small mb-0">This action cannot be undone.</p>
                    </div>
                    <div class="modal-footer justify-content-center bg-light">
                        <button type="button" class="btn btn-secondary px-4 fw-medium" data-bs-dismiss="modal">
                            <i class="fas fa-times me-1"></i> Cancel
                        </button>
                        <button type="submit" class="btn btn-danger px-4 fw-medium">
                            <i class="fas fa-trash me-1"></i> Delete
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Delete modal trigger
            document.addEventListener('click', function(e) {
                const btn = e.target.closest('.btn-delete-journal');
                if (!btn) return;
                const id = btn.getAttribute('data-id');
                const name = btn.getAttribute('data-name');
                document.getElementById('deleteJournalId').value = id;
                const nameEl = document.getElementById('deleteJournalNameText');
                if (nameEl) {
                    nameEl.textContent = name ? `Journal: "${name}"` : '';
                }
                const modalEl = document.getElementById('deleteModal');
                const modal = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
                modal.show();
            });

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

            // Auto-submit form on filter changes
            const filterSelects = document.querySelectorAll('select[name="status"], select[name="sort"], select[name="dir"]');
            filterSelects.forEach(select => {
                select.addEventListener('change', function() {
                    this.form.submit();
                });
            });

            // ISSN formatting
            const issnInput = document.getElementById('issn');
            if (issnInput) {
                issnInput.addEventListener('input', function(e) {
                    let value = e.target.value.replace(/[^\d-]/g, '');
                    
                    // Format as XXXX-XXXX
                    if (value.length > 4 && !value.includes('-')) {
                        value = value.substring(0, 4) + '-' + value.substring(4, 8);
                    }
                    
                    e.target.value = value;
                });
            }
        });

        // Download sample CSV formatted for Journals
        function downloadSample() {
            const sampleContent = "Client,Team,WK_NEW Journals,Year_Volume_Issue,Pubcode,ISSN,Month,Misc\n" +
                                 "WK,XML,Journal of Nursing Science and Professional Practice,2024_01_01,NSPP,6666-9999,January,sample.pdf\n" +
                                 "WK,XML,Current Trends in Dentistry,2024_01_01,CTID,7777-3333,February,mail.msg\n" +
                                 "WK,XML,Journal of Orthopaedic Trauma and Reconstruction,2024_01_01,ORTR,6666-5555,March,notes.docx";
            
            const blob = new Blob([sampleContent], { type: 'text/csv' });
            const url = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = 'sample_journal_import.csv';
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            window.URL.revokeObjectURL(url);
        }

        // MISC File Preview Modal Handler
        document.addEventListener('click', async function(e) {
            const btn = e.target.closest('.preview-misc-btn');
            if (!btn) return;

            const fileUrl = btn.getAttribute('data-file');
            const fileName = btn.getAttribute('data-name') || 'File Preview';
            const ext = fileName.split('.').pop().toLowerCase();

            const titleEl = document.getElementById('miscPreviewTitle');
            const bodyEl = document.getElementById('miscPreviewBody');
            const dlBtn = document.getElementById('miscPreviewDownloadBtn');

            titleEl.textContent = fileName;
            dlBtn.href = fileUrl;
            dlBtn.setAttribute('download', fileName);
            bodyEl.innerHTML = '<div class="text-center py-5 text-muted"><i class="fas fa-spinner fa-spin fa-2x mb-2"></i><div>Loading preview...</div></div>';

            const modalEl = document.getElementById('miscPreviewModal');
            const modal = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
            modal.show();

            try {
                const isLocalHost = ['localhost', '127.0.0.1', '::1', ''].includes(window.location.hostname);
                const isIpHost = /^\d{1,3}(\.\d{1,3}){3}$/.test(window.location.hostname);
                const fullFileUrl = new URL(fileUrl, window.location.href).href;

                if (!isLocalHost && !isIpHost && window.location.protocol === 'https:' && ['doc', 'pptx', 'ppt'].includes(ext)) {
                    // Live public HTTPS domain: use Microsoft Office Online Viewer for legacy binary Office formats
                    const officeUrl = 'https://view.officeapps.live.com/op/embed.aspx?src=' + encodeURIComponent(fullFileUrl);
                    bodyEl.innerHTML = `<iframe src="${officeUrl}" style="width: 100%; height: 75vh; border: none;"></iframe>`;
                } else if (['png', 'jpg', 'jpeg', 'gif', 'webp'].includes(ext)) {
                    bodyEl.innerHTML = `<div class="text-center"><img src="${fileUrl}" alt="${fileName}" class="img-fluid rounded shadow-sm" style="max-height: 75vh;"></div>`;
                } else if (ext === 'pdf') {
                    bodyEl.innerHTML = `<iframe src="${fileUrl}" style="width: 100%; height: 75vh; border: none;"></iframe>`;
                } else if (['txt', 'eml', 'log', 'json', 'xml'].includes(ext)) {
                    const resp = await fetch(fileUrl);
                    if (!resp.ok) throw new Error(resp.status === 404 ? 'File not found on server (404)' : `HTTP ${resp.status}`);
                    const text = await resp.text();
                    const pre = document.createElement('pre');
                    pre.className = 'p-3 bg-light border rounded mb-0';
                    pre.style.maxHeight = '70vh';
                    pre.style.overflow = 'auto';
                    pre.style.whiteSpace = 'pre-wrap';
                    pre.textContent = text;
                    bodyEl.innerHTML = '';
                    bodyEl.appendChild(pre);
                } else if (ext === 'xlsx' && typeof ExcelJS !== 'undefined') {
                    const resp = await fetch(fileUrl);
                    if (!resp.ok) throw new Error(resp.status === 404 ? 'File not found on server (404)' : `HTTP ${resp.status}`);
                    const buf = await resp.arrayBuffer();
                    const wb = new ExcelJS.Workbook();
                    await wb.xlsx.load(buf);
                    if (!wb.worksheets.length) throw new Error('Empty workbook');

                    const escHtml = (str) => String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
                    const argbToHex = (argb) => {
                        if (!argb || typeof argb !== 'string') return '';
                        if (argb.length === 8 && argb !== '00000000') return '#' + argb.slice(2);
                        if (argb.length === 6) return '#' + argb;
                        return '';
                    };
                    const colLetter = (n) => {
                        let s = '';
                        while (n > 0) {
                            let m = (n - 1) % 26;
                            s = String.fromCharCode(65 + m) + s;
                            n = Math.floor((n - m) / 26);
                        }
                        return s;
                    };

                    let html = '';
                    if (wb.worksheets.length > 1) {
                        html += '<ul class="nav nav-tabs mb-2" role="tablist">';
                        wb.worksheets.forEach((ws, idx) => {
                            html += `<li class="nav-item"><button type="button" class="nav-link py-1 px-3 ${idx === 0 ? 'active' : ''}" data-bs-toggle="tab" data-bs-target="#sheet-tab-${idx}">${escHtml(ws.name)}</button></li>`;
                        });
                        html += '</ul>';
                    }

                    html += '<div class="tab-content">';
                    wb.worksheets.forEach((ws, idx) => {
                        const maxCols = Math.max(ws.actualColumnCount || ws.columnCount || 1, 10);
                        const maxRows = Math.max(ws.actualRowCount || ws.rowCount || 1, 1);

                        let tbl = '<table class="excel-grid-table" style="border-collapse: collapse; width: 100%; background: #fff; font-family: Calibri, Arial, sans-serif; font-size: 12px;">';
                        tbl += '<thead><tr><th style="background:#f3f4f6; border:1px solid #d1d5db; width:40px; min-width:40px; text-align:center; color:#4b5563; padding:3px;"></th>';
                        for (let c = 1; c <= maxCols; c++) {
                            tbl += `<th style="background:#f3f4f6; border:1px solid #d1d5db; text-align:center; color:#4b5563; font-weight:600; padding:3px 6px; min-width:65px;">${colLetter(c)}</th>`;
                        }
                        tbl += '</tr></thead><tbody>';

                        for (let r = 1; r <= maxRows; r++) {
                            const row = ws.getRow(r);
                            tbl += `<tr><td style="background:#f3f4f6; border:1px solid #d1d5db; text-align:center; color:#4b5563; font-weight:600; padding:2px 4px;">${r}</td>`;
                            for (let c = 1; c <= maxCols; c++) {
                                const cell = row.getCell(c);
                                let val = '';
                                if (cell.value !== null && cell.value !== undefined) {
                                    if (typeof cell.value === 'object') {
                                        if (cell.value.richText) val = cell.value.richText.map(rt => rt.text).join('');
                                        else if (cell.value.result !== undefined) val = cell.value.result;
                                        else if (cell.value.text !== undefined) val = cell.value.text;
                                        else if (cell.value instanceof Date) val = cell.value.toLocaleDateString();
                                        else val = cell.text || '';
                                    } else {
                                        val = String(cell.value);
                                    }
                                }

                                const styles = ['border:1px solid #d1d5db', 'padding:3px 6px', 'white-space:nowrap'];
                                if (cell.fill && cell.fill.type === 'pattern' && cell.fill.fgColor) {
                                    const bg = argbToHex(cell.fill.fgColor.argb);
                                    if (bg) styles.push('background-color:' + bg);
                                }
                                if (cell.font) {
                                    if (cell.font.color) {
                                        const fc = argbToHex(cell.font.color.argb);
                                        if (fc) styles.push('color:' + fc);
                                    }
                                    if (cell.font.bold) styles.push('font-weight:700');
                                    if (cell.font.italic) styles.push('font-style:italic');
                                }
                                if (cell.alignment && cell.alignment.horizontal) {
                                    styles.push('text-align:' + cell.alignment.horizontal);
                                }

                                tbl += `<td style="${styles.join(';')}">${escHtml(val)}</td>`;
                            }
                            tbl += '</tr>';
                        }
                        tbl += '</tbody></table>';
                        html += `<div class="tab-pane fade ${idx === 0 ? 'show active' : ''}" id="sheet-tab-${idx}"><div class="table-responsive border bg-white" style="max-height: 68vh;">${tbl}</div></div>`;
                    });
                    html += '</div>';
                    bodyEl.innerHTML = html;
                } else if (['xlsx', 'xls', 'csv'].includes(ext)) {
                    if (typeof XLSX === 'undefined') {
                        throw new Error('Excel preview library not loaded');
                    }
                    const resp = await fetch(fileUrl);
                    if (!resp.ok) throw new Error(resp.status === 404 ? 'File not found on server (404)' : `HTTP ${resp.status}`);
                    const buf = await resp.arrayBuffer();
                    const wb = XLSX.read(buf, { type: 'array' });
                    if (!wb.SheetNames.length) throw new Error('Empty workbook');

                    let html = '';
                    if (wb.SheetNames.length > 1) {
                        html += '<ul class="nav nav-tabs mb-3" role="tablist">';
                        wb.SheetNames.forEach((sName, idx) => {
                            html += `<li class="nav-item"><button type="button" class="nav-link ${idx === 0 ? 'active' : ''}" data-bs-toggle="tab" data-bs-target="#sheet-tab-${idx}">${sName}</button></li>`;
                        });
                        html += '</ul>';
                    }
                    html += '<div class="tab-content">';
                    wb.SheetNames.forEach((sName, idx) => {
                        const tableHtml = XLSX.utils.sheet_to_html(wb.Sheets[sName], { id: `excel-preview-tbl-${idx}`, editable: false });
                        html += `<div class="tab-pane fade ${idx === 0 ? 'show active' : ''}" id="sheet-tab-${idx}"><div class="table-responsive" style="max-height: 68vh;">${tableHtml}</div></div>`;
                    });
                    html += '</div>';
                    bodyEl.innerHTML = html;
                    bodyEl.querySelectorAll('table').forEach(t => t.className = 'table table-bordered table-sm table-striped mb-0');
                } else if (ext === 'docx') {
                    if (typeof mammoth === 'undefined') {
                        throw new Error('Word preview library not loaded');
                    }
                    const resp = await fetch(fileUrl);
                    if (!resp.ok) throw new Error(resp.status === 404 ? 'File not found on server (404)' : `HTTP ${resp.status}`);
                    const buf = await resp.arrayBuffer();
                    const result = await mammoth.convertToHtml({ arrayBuffer: buf });
                    bodyEl.innerHTML = `<div class="p-4 bg-white border rounded" style="max-height: 70vh; overflow: auto;">${result.value || '<p class="text-muted mb-0">Document is empty.</p>'}</div>`;
                } else {
                    bodyEl.innerHTML = `<div class="text-center py-5">
                        <i class="fas fa-file-alt fa-3x text-secondary mb-3"></i>
                        <p class="mb-3">In-browser preview is not supported for <strong>.${ext}</strong> files.</p>
                        <a href="${fileUrl}" download="${fileName}" class="btn btn-success"><i class="fas fa-download me-1"></i> Download File</a>
                    </div>`;
                }
            } catch (err) {
                bodyEl.innerHTML = `<div class="text-center py-5">
                    <i class="fas fa-exclamation-triangle fa-3x text-warning mb-3"></i>
                    <p class="mb-3">Could not preview this file (${err.message}).</p>
                    <a href="${fileUrl}" download="${fileName}" class="btn btn-success"><i class="fas fa-download me-1"></i> Download File</a>
                </div>`;
            }
        });
    </script>

    <!-- MISC File Preview Modal -->
    <div class="modal fade" id="miscPreviewModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header bg-dark text-white py-2">
                    <h6 class="modal-title mb-0"><i class="fas fa-file-alt me-2"></i><span id="miscPreviewTitle">File Preview</span></h6>
                    <div class="d-flex align-items-center gap-2">
                        <a id="miscPreviewDownloadBtn" href="#" download class="btn btn-sm btn-success">
                            <i class="fas fa-download me-1"></i> Download
                        </a>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                </div>
                <div class="modal-body bg-light" id="miscPreviewBody"></div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/exceljs@4.4.0/dist/exceljs.min.js"></script>
    <script src="https://cdn.sheetjs.com/xlsx-0.20.3/package/dist/xlsx.full.min.js"></script>
    <script src="https://unpkg.com/mammoth@1.8.0/mammoth.browser.min.js"></script>
</body>
</html>