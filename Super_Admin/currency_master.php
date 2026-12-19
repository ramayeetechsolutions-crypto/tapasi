<?php
require 'db.php';
require_once __DIR__ . '/../includes/master_excel_helper.php';
if (session_status() === PHP_SESSION_NONE) { 
    session_start(); 
}
require_once __DIR__ . '/../portal_table_reorder.php';
tapasi_ensure_display_order_column($mysqli, 'currency_master');

// Helper functions
function h($s) { 
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); 
}

function formatDate($d) {
    if (empty($d) || $d === '0000-00-00' || $d === '0000-00-00 00:00:00') return '—';
    return date('d-m-Y H:i:s', strtotime($d));
}

function redirect_with($params = []) {
    $base = 'currency_master.php';
    if (!empty($params)) $base .= '?' . http_build_query($params);
    header("Location: $base");
    exit;
}

if (isset($_GET['export_excel'])) {
    $rows = [];
    $res = $mysqli->query("SELECT currency_code, currency_name, currency_symbol, exchange_rate, auto_update, status FROM currency_master ORDER BY display_order ASC, currency_id ASC");
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $rows[] = [$r['currency_code'], $r['currency_name'], $r['currency_symbol'], $r['exchange_rate'], $r['auto_update'] ? 'Yes' : 'No', $r['status']];
        }
    }
    tapasi_output_excel_xls('currency_master_' . date('Ymd') . '.xls', ['Currency Code', 'Currency Name', 'Currency Symbol', 'Exchange Rate', 'Auto Update', 'Status'], $rows);
}

if (isset($_GET['sample_excel'])) {
    tapasi_output_csv('currency_master_sample.csv', ['Currency Code', 'Currency Name', 'Currency Symbol', 'Exchange Rate', 'Auto Update (1/0)', 'Status'], [['USD', 'US Dollar', '$', '83.50', '1', 'Active']]);
}

// Debug function - remove in production
function debugLog($message, $data = null) {
    file_put_contents('debug.log', date('Y-m-d H:i:s') . ' - ' . $message . ($data ? ': ' . print_r($data, true) : '') . PHP_EOL, FILE_APPEND);
}

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    debugLog('POST request received', $_POST);
    
    $action = $_POST['action'] ?? '';

    if ($action === 'reorder') {
        if (!isset($_SESSION['supername'])) {
            http_response_code(401);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => 'Unauthorized']);
            exit;
        }
        tapasi_handle_reorder_post($mysqli, 'currency_master', 'currency_id');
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
            $code = strtoupper(trim((string)($r[0] ?? '')));
            $name = trim((string)($r[1] ?? ''));
            $sym = trim((string)($r[2] ?? ''));
            $rate = (float)($r[3] ?? 0);
            $autoRaw = strtolower(trim((string)($r[4] ?? '0')));
            $auto = ($autoRaw === '1' || $autoRaw === 'yes' || $autoRaw === 'true') ? 1 : 0;
            $st = ucfirst(strtolower(trim((string)($r[5] ?? 'Active'))));
            if ($st !== 'Inactive') $st = 'Active';
            if (strlen($code) !== 3 || $name === '' || $sym === '' || $rate <= 0) { $skipped++; continue; }
            $chk = $mysqli->prepare("SELECT currency_id FROM currency_master WHERE currency_code = ? OR currency_name = ?");
            $chk->bind_param("ss", $code, $name);
            $chk->execute();
            $chk->store_result();
            if ($chk->num_rows > 0) { $chk->close(); $skipped++; continue; }
            $chk->close();
            $ins = $mysqli->prepare("INSERT INTO currency_master (currency_code, currency_name, currency_symbol, exchange_rate, auto_update, status, created_date, last_updated) VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())");
            $ins->bind_param("sssdis", $code, $name, $sym, $rate, $auto, $st);
            if ($ins->execute()) $added++; else $skipped++;
            $ins->close();
        }
        redirect_with(['msg' => "Import completed: $added added, $skipped skipped.", 'type' => $added > 0 ? 'success' : 'warning']);
    }
    
    if ($action === 'add' || $action === 'edit') {
        $currency_code = trim(strtoupper($_POST['currency_code'] ?? ''));
        $currency_name = trim($_POST['currency_name'] ?? '');
        $currency_symbol = trim($_POST['currency_symbol'] ?? '');
        $exchange_rate = (float)$_POST['exchange_rate'] ?? 0;
        $auto_update = isset($_POST['auto_update']) ? 1 : 0;
        
        debugLog('Form data', [
            'currency_code' => $currency_code,
            'currency_name' => $currency_name,
            'currency_symbol' => $currency_symbol,
            'exchange_rate' => $exchange_rate,
            'auto_update' => $auto_update,
            'action' => $action
        ]);
        
        // Basic validation
        $errors = [];
        if ($currency_code === '') $errors[] = 'Currency Code is required';
        if (strlen($currency_code) !== 3) $errors[] = 'Currency Code must be exactly 3 characters';
        if ($currency_name === '') $errors[] = 'Currency Name is required';
        if ($currency_symbol === '') $errors[] = 'Currency Symbol is required';
        if ($exchange_rate <= 0) $errors[] = 'Exchange Rate must be greater than 0';
        
        if (!empty($errors)) {
            debugLog('Validation errors', $errors);
            redirect_with(['msg' => implode('<br>', $errors), 'type' => 'danger']);
        }
        
        if ($action === 'add') {
            // Check if currency already exists by code
            $check_stmt = $mysqli->prepare("SELECT currency_id FROM currency_master WHERE currency_code = ?");
            if (!$check_stmt) {
                debugLog('Prepare failed for check currency code', $mysqli->error);
                redirect_with(['msg' => 'Database error: ' . $mysqli->error, 'type' => 'danger']);
            }
            
            $check_stmt->bind_param("s", $currency_code);
            $check_stmt->execute();
            $check_stmt->store_result();
            
            if ($check_stmt->num_rows > 0) {
                $check_stmt->close();
                debugLog('Currency code already exists', $currency_code);
                redirect_with(['msg' => 'Currency with this code already exists.', 'type' => 'danger']);
            }
            $check_stmt->close();
            
            // Check by name
            $check_stmt = $mysqli->prepare("SELECT currency_id FROM currency_master WHERE currency_name = ?");
            if (!$check_stmt) {
                debugLog('Prepare failed for check currency name', $mysqli->error);
                redirect_with(['msg' => 'Database error: ' . $mysqli->error, 'type' => 'danger']);
            }
            
            $check_stmt->bind_param("s", $currency_name);
            $check_stmt->execute();
            $check_stmt->store_result();
            
            if ($check_stmt->num_rows > 0) {
                $check_stmt->close();
                debugLog('Currency name already exists', $currency_name);
                redirect_with(['msg' => 'Currency with this name already exists.', 'type' => 'danger']);
            }
            $check_stmt->close();
            
            // Insert new currency
            $stmt = $mysqli->prepare("INSERT INTO currency_master (currency_code, currency_name, currency_symbol, exchange_rate, auto_update, status, created_date, last_updated) VALUES (?, ?, ?, ?, ?, 'Active', NOW(), NOW())");
            
            if (!$stmt) {
                debugLog('Prepare failed for insert currency', $mysqli->error);
                redirect_with(['msg' => 'Database error: ' . $mysqli->error, 'type' => 'danger']);
            }
            
            $stmt->bind_param("sssdi", $currency_code, $currency_name, $currency_symbol, $exchange_rate, $auto_update);
            
            if ($stmt->execute()) {
                $insert_id = $stmt->insert_id;
                debugLog('Currency added successfully', ['id' => $insert_id, 'name' => $currency_name]);
                redirect_with(['msg' => "Currency '$currency_name' added successfully", 'type' => 'success']);
            } else {
                debugLog('Execute failed for insert currency', $stmt->error);
                redirect_with(['msg' => 'Error adding currency: ' . $stmt->error, 'type' => 'danger']);
            }
            $stmt->close();
        }
        
        if ($action === 'edit') {
            $currency_id = (int)($_POST['currency_id'] ?? 0);
            
            if ($currency_id > 0) {
                // Check if currency already exists (excluding current one)
                $check_stmt = $mysqli->prepare("SELECT currency_id FROM currency_master WHERE currency_code = ? AND currency_id != ?");
                if (!$check_stmt) {
                    redirect_with(['msg' => 'Database error: ' . $mysqli->error, 'type' => 'danger']);
                }
                
                $check_stmt->bind_param("si", $currency_code, $currency_id);
                $check_stmt->execute();
                $check_stmt->store_result();
                
                if ($check_stmt->num_rows > 0) {
                    $check_stmt->close();
                    redirect_with(['msg' => 'Currency with this code already exists.', 'type' => 'danger']);
                }
                $check_stmt->close();
                
                // Check name uniqueness
                $check_stmt = $mysqli->prepare("SELECT currency_id FROM currency_master WHERE currency_name = ? AND currency_id != ?");
                if (!$check_stmt) {
                    redirect_with(['msg' => 'Database error: ' . $mysqli->error, 'type' => 'danger']);
                }
                
                $check_stmt->bind_param("si", $currency_name, $currency_id);
                $check_stmt->execute();
                $check_stmt->store_result();
                
                if ($check_stmt->num_rows > 0) {
                    $check_stmt->close();
                    redirect_with(['msg' => 'Currency with this name already exists.', 'type' => 'danger']);
                }
                $check_stmt->close();
                
                // Update currency
                $stmt = $mysqli->prepare("UPDATE currency_master SET currency_code = ?, currency_name = ?, currency_symbol = ?, exchange_rate = ?, auto_update = ?, last_updated = NOW() WHERE currency_id = ?");
                if (!$stmt) {
                    redirect_with(['msg' => 'Database error: ' . $mysqli->error, 'type' => 'danger']);
                }
                
                $stmt->bind_param("sssdii", $currency_code, $currency_name, $currency_symbol, $exchange_rate, $auto_update, $currency_id);
                
                if ($stmt->execute()) {
                    redirect_with(['msg' => "Currency updated successfully", 'type' => 'success']);
                } else {
                    redirect_with(['msg' => 'Error updating currency: ' . $stmt->error, 'type' => 'danger']);
                }
                $stmt->close();
            }
        }
    }
    
    if ($action === 'delete') {
        $currency_id = (int)($_POST['currency_id'] ?? 0);
        $currency_name = '';

        if ($currency_id > 0) {
            $res = $mysqli->prepare("SELECT currency_name FROM currency_master WHERE currency_id = ?");
            if ($res) {
                $res->bind_param("i", $currency_id);
                $res->execute();
                $res->bind_result($currency_name);
                $res->fetch();
                $res->close();
            }

            $del = $mysqli->prepare("DELETE FROM currency_master WHERE currency_id = ?");
            if (!$del) {
                redirect_with(['msg' => 'Database error: ' . $mysqli->error, 'type' => 'danger']);
            }
            $del->bind_param("i", $currency_id);
            if ($del->execute()) {
                $del->close();
                debugLog('Currency deleted successfully', ['id' => $currency_id, 'name' => $currency_name]);
                redirect_with(['msg' => "Currency '$currency_name' deleted", 'type' => 'warning']);
            } else {
                $err = $del->error;
                $del->close();
                debugLog('Error deleting currency', $err);
                redirect_with(['msg' => 'Error deleting currency: ' . $err, 'type' => 'danger']);
            }
        }
    }

    if ($action === 'toggle') {
        $currency_id = (int)($_POST['currency_id'] ?? 0);

        if ($currency_id > 0) {
            $res = $mysqli->prepare("SELECT status, currency_name FROM currency_master WHERE currency_id = ?");
            if ($res) {
                $res->bind_param("i", $currency_id);
                $res->execute();
                $res->bind_result($current_status, $currency_name);
                $res->fetch();
                $res->close();

                if ($currency_name) {
                    $newStatus = ($current_status === 'Active') ? 'Inactive' : 'Active';
                    $upd = $mysqli->prepare("UPDATE currency_master SET status = ?, last_updated = NOW() WHERE currency_id = ?");
                    if ($upd) {
                        $upd->bind_param("si", $newStatus, $currency_id);
                        $upd->execute();
                        $upd->close();
                    }
                    redirect_with(['msg' => "Currency '$currency_name' status changed to $newStatus", 'type' => 'info']);
                }
            }
        }
    }
    
    redirect_with();
}

// Get mode
$mode = $_GET['mode'] ?? 'view';
$editCurrency = null;

if ($mode === 'edit') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id > 0) {
        $stmt = $mysqli->prepare("SELECT currency_id, currency_code, currency_name, currency_symbol, exchange_rate, auto_update, status, created_date, last_updated FROM currency_master WHERE currency_id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $editCurrency = $stmt->get_result()->fetch_assoc();
            $stmt->close();
        }
    }
    if (!$editCurrency) $mode = 'view';
}

// Get search and filter parameters
$q = trim($_GET['q'] ?? '');
$fstatus = $_GET['status'] ?? '';
$sort = $_GET['sort'] ?? 'display_order';
$sortable = ['display_order', 'currency_code', 'currency_name', 'exchange_rate', 'created_date'];
if (!in_array($sort, $sortable, true)) $sort = 'display_order';
$defaultDir = ($sort === 'created_date') ? 'desc' : 'asc';
$dir = strtolower($_GET['dir'] ?? $defaultDir);
$dir = ($dir === 'desc') ? 'desc' : 'asc';

// Build query
$sql = "SELECT currency_id, currency_code, currency_name, currency_symbol, exchange_rate, auto_update, status, created_date, last_updated FROM currency_master";
$cond = [];
$params = [];
$types = '';

if ($q !== '') {
    $cond[] = "(currency_code LIKE ? OR currency_name LIKE ? OR currency_symbol LIKE ?)";
    $like = "%$q%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types .= 'sss';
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
    $sql .= " ORDER BY (display_order IS NULL) ASC, display_order ASC, currency_code ASC, currency_id ASC";
} else {
    $sql .= " ORDER BY $sort $dir";
}

// Execute query
if (!empty($types)) {
    $stmt = $mysqli->prepare($sql);
    if ($stmt) {
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $currencies = $stmt->get_result();
    } else {
        $currencies = false;
    }
} else {
    $currencies = $mysqli->query($sql);
}

// If query fails, show empty result
if (!$currencies) {
    $currencies = false;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Currency Master</title>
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
        .main-content { margin-top: 70px;
            padding: 20px;
            max-width: 1400px;
            margin: 0 auto;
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
        .currency-symbol {
            font-size: 1.2em;
            font-weight: bold;
        }
        .exchange-rate {
            font-family: monospace;
            font-size: 1.1em;
            color: #28a745;
            font-weight: bold;
        }
        .currency-code {
            font-family: monospace;
            background-color: #e9ecef;
            padding: 2px 6px;
            border-radius: 3px;
            font-weight: bold;
        }
        .auto-update-badge {
            font-size: 0.7em;
            padding: 2px 6px;
        }
        .last-updated {
            font-size: 0.8em;
            color: #6c757d;
        }
        .form-group {
            margin-bottom: 1rem;
        }
        .required-field::after {
            content: " *";
            color: #dc3545;
        }
    </style>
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
        <div class="page-title-container">
            <h4 class="mb-0 text-white"><i class="fas fa-money-bill-wave me-2"></i><?= $mode === 'edit' ? 'Edit Currency' : 'Add New Currency' ?></h4>
            <a href="currency_master.php" class="btn btn-secondary btn-sm">
                <i class="fas fa-arrow-left me-1"></i> Back to List
            </a>
        </div>

        <div class="card">
            <div class="card-body">
                <form method="post" autocomplete="off" id="currencyForm" onsubmit="return validateForm()">
                    <input type="hidden" name="action" value="<?= $mode ?>">
                    <?php if($mode === 'edit'): ?>
                    <input type="hidden" name="currency_id" value="<?= (int)($editCurrency['currency_id'] ?? 0) ?>">
                    <?php endif; ?>

                    <div class="row">
                        <div class="col-md-3">
                            <div class="form-group">
                                <label for="currency_code" class="form-label required-field">Currency Code</label>
                                <input type="text" class="form-control text-uppercase" id="currency_code" 
                                       name="currency_code" maxlength="3" 
                                       value="<?= h($editCurrency['currency_code'] ?? '') ?>" 
                                       placeholder="USD" required
                                       oninput="this.value = this.value.toUpperCase()">
                                <div class="form-text">3-letter ISO code (e.g., USD, EUR, GBP)</div>
                                <div class="invalid-feedback" id="currency_code_error">Currency Code must be exactly 3 characters</div>
                            </div>
                        </div>
                        
                        <div class="col-md-4">
                            <div class="form-group">
                                <label for="currency_name" class="form-label required-field">Currency Name</label>
                                <input type="text" class="form-control" id="currency_name" name="currency_name" 
                                       value="<?= h($editCurrency['currency_name'] ?? '') ?>" 
                                       placeholder="US Dollar" required>
                                <div class="form-text">Full currency name</div>
                                <div class="invalid-feedback" id="currency_name_error">Currency Name is required</div>
                            </div>
                        </div>
                        
                        <div class="col-md-2">
                            <div class="form-group">
                                <label for="currency_symbol" class="form-label required-field">Symbol</label>
                                <input type="text" class="form-control" id="currency_symbol" name="currency_symbol" 
                                       value="<?= h($editCurrency['currency_symbol'] ?? '') ?>" 
                                       placeholder="$" required>
                                <div class="form-text">Currency symbol (e.g., $, €, £)</div>
                                <div class="invalid-feedback" id="currency_symbol_error">Currency Symbol is required</div>
                            </div>
                        </div>
                        
                        <div class="col-md-3">
                            <div class="form-group">
                                <label for="exchange_rate" class="form-label required-field">Exchange Rate</label>
                                <div class="input-group">
                                    <input type="number" class="form-control" id="exchange_rate" name="exchange_rate" 
                                           step="0.0001" min="0.0001"
                                           value="<?= h($editCurrency['exchange_rate'] ?? 1.0) ?>" 
                                           placeholder="1.0000" required>
                                </div>
                                <div class="form-text">Rate relative to base currency (USD)</div>
                                <div class="invalid-feedback" id="exchange_rate_error">Exchange Rate must be greater than 0</div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="row mt-3">
                        <div class="col-md-12">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="auto_update" name="auto_update" 
                                       value="1" <?= ($editCurrency['auto_update'] ?? 0) ? 'checked' : '' ?>>
                                <label class="form-check-label" for="auto_update">
                                    <strong>Enable auto-update from exchange rate sources</strong>
                                </label>
                                <div class="form-text">
                                    When checked, exchange rate will be periodically updated from external sources.
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex gap-2 mt-4">
                        <button type="submit" class="btn btn-primary" id="submitBtn">
                            <i class="fas fa-save me-1"></i>
                            <?= $mode === 'edit' ? 'Update Currency' : 'Save Currency' ?>
                        </button>
                        <a href="currency_master.php" class="btn btn-outline-secondary">Cancel</a>
                    </div>
                </form>
            </div>
        </div>

        <?php else: ?>

        <!-- View Mode -->
        <div class="page-title-container">
            <h4 class="mb-0 text-white"><i class="fas fa-money-bill-wave me-2"></i>Currency Master</h4>
            <div class="d-flex gap-2">
                <a href="currency_master.php?export_excel=1" class="btn btn-outline-light btn-sm"><i class="fas fa-file-excel me-1"></i> Export Excel</a>
                <button type="button" class="btn btn-info btn-sm text-white" data-bs-toggle="modal" data-bs-target="#importCurrencyModal"><i class="fas fa-file-import me-1"></i> Import Excel</button>
                <a href="currency_master.php?mode=add" class="btn btn-success btn-sm">
                    <i class="fas fa-plus me-1"></i> Add Currency
                </a>
            </div>
        </div>

        <!-- Search and Filter Form -->
        <div class="card mb-4">
            <div class="card-body py-3">
                <form method="get" class="row g-2 align-items-center">
                    <div class="col-md-4">
                        <input type="text" name="q" class="form-control form-control-sm" 
                               placeholder="Search by code, name or symbol..." value="<?= h($q) ?>">
                    </div>
                    <div class="col-md-2">
                        <select name="status" class="form-select form-select-sm">
                            <option value="">All Status</option>
                            <option value="Active" <?= $fstatus === 'Active' ? 'selected' : '' ?>>Active</option>
                            <option value="Inactive" <?= $fstatus === 'Inactive' ? 'selected' : '' ?>>Inactive</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <select name="sort" class="form-select form-select-sm">
                            <option value="display_order" <?= $sort === 'display_order' ? 'selected' : '' ?>>Custom Order</option>
                            <option value="currency_code" <?= $sort === 'currency_code' ? 'selected' : '' ?>>Sort by Code</option>
                            <option value="currency_name" <?= $sort === 'currency_name' ? 'selected' : '' ?>>Sort by Name</option>
                            <option value="exchange_rate" <?= $sort === 'exchange_rate' ? 'selected' : '' ?>>Sort by Exchange Rate</option>
                            <option value="created_date" <?= $sort === 'created_date' ? 'selected' : '' ?>>Sort by Date</option>
                        </select>
                    </div>
                    <!-- <div class="col-md-2">
                        <select name="dir" class="form-select form-select-sm">
                            <option value="asc" <?= $dir === 'asc' ? 'selected' : '' ?>>Ascending</option>
                            <option value="desc" <?= $dir === 'desc' ? 'selected' : '' ?>>Descending</option>
                        </select>
                    </div> -->
                    <div class="col-md-3 d-flex align-items-center gap-2">
                        <button type="submit" class="btn btn-primary btn-sm text-nowrap">
                            <i class="fas fa-filter me-1"></i> Apply Filters
                        </button>
                        <a href="currency_master.php" class="btn btn-outline-secondary btn-sm text-nowrap">
                            <i class="fas fa-undo me-1"></i> Reset
                        </a>
                    </div>
                </form>
            </div>
        </div>

        <!-- Currencies Table -->
        <div class="card">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table id="currencyMasterTable" class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th width="80">S.No</th>
                                <th width="100">Code</th>
                                <th>Currency Name</th>
                                <th width="80">Symbol</th>
                                <th width="120">Exchange Rate</th>
                                <th width="100">Status</th>
                                <th class="col-date">Created Date</th>
                                <th width="150" class="text-center">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if($currencies && $currencies->num_rows > 0): $sno = 0; ?>
                                <?php while($row = $currencies->fetch_assoc()): $sno++; ?>
                                <tr data-id="<?= (int)$row['currency_id'] ?>" draggable="true" class="reorder-row">
                                    <td class="fw-bold sno-cell"><span class="drag-handle" title="Drag to reorder"><i class="fas fa-grip-vertical"></i></span><span class="sno-num"><?= $sno ?></span></td>
                                    <td>
                                        <span class="currency-code"><?= h($row['currency_code']) ?></span>
                                        <?php if ($row['auto_update']): ?>
                                        <span class="badge bg-info auto-update-badge" title="Auto-updates enabled">Auto</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="fw-semibold"><?= h($row['currency_name']) ?></span>
                                    </td>
                                    <td>
                                        <span class="currency-symbol"><?= h($row['currency_symbol']) ?></span>
                                    </td>
                                    <td>
                                        <span class="exchange-rate"><?= number_format($row['exchange_rate'], 4) ?></span>
                                    </td>
                                    <td>
                                        <form method="post" style="display:inline;">
                                            <input type="hidden" name="action" value="toggle">
                                            <input type="hidden" name="currency_id" value="<?= (int)$row['currency_id'] ?>">
                                            <button type="submit" class="btn btn-sm <?= $row['status'] === 'Active' ? 'btn-success' : 'btn-danger' ?>">
                                                <?= h($row['status']) ?>
                                            </button>
                                        </form>
                                    </td>
                                    <td>
                                        <small class="text-muted"><?= date('d-m-Y', strtotime($row['created_date'])) ?></small>
                                    </td>
                                    <td class="text-center">
                                        <div class="btn-group btn-group-sm" role="group">
                                            <!-- Edit Button -->
                                            <a href="currency_master.php?mode=edit&id=<?= (int)$row['currency_id'] ?>" 
                                               class="btn btn-warning" title="Edit Currency">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            
                                            <!-- Delete Button -->
                                            <form method="post" style="display:inline;" 
                                                  onsubmit="return confirm('Are you sure you want to delete <?= h($row['currency_name']) ?>? This action cannot be undone.')">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="currency_id" value="<?= (int)$row['currency_id'] ?>">
                                                <button type="submit" class="btn btn-danger" title="Delete Currency">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="8" class="text-center py-5">
                                        <div class="text-muted">
                                            <i class="fas fa-money-bill-wave fa-3x mb-3"></i>
                                            <h5>No currencies found</h5>
                                            <p class="mb-0 mb-0 text-white-50 small">Get started by adding your first currency.</p>
                                            <a href="currency_master.php?mode=add" class="btn btn-primary mt-2">
                                                <i class="fas fa-plus me-1"></i> Add Currency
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

    <?php tapasi_render_import_modal('importCurrencyModal', 'Import Currencies', 'currency_master.php?sample_excel=1', ['Currency Code (3 chars)', 'Currency Name', 'Symbol', 'Exchange Rate', 'Auto Update (1/0)', 'Status']); ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function validateForm() {
            let isValid = true;
            const currencyCode = document.getElementById('currency_code');
            const currencyName = document.getElementById('currency_name');
            const currencySymbol = document.getElementById('currency_symbol');
            const exchangeRate = document.getElementById('exchange_rate');
            
            // Reset validation states
            [currencyCode, currencyName, currencySymbol, exchangeRate].forEach(field => {
                field.classList.remove('is-invalid');
            });
            
            // Validate currency code
            if (currencyCode.value.trim() === '' || currencyCode.value.length !== 3) {
                currencyCode.classList.add('is-invalid');
                isValid = false;
            }
            
            // Validate currency name
            if (currencyName.value.trim() === '') {
                currencyName.classList.add('is-invalid');
                isValid = false;
            }
            
            // Validate currency symbol
            if (currencySymbol.value.trim() === '') {
                currencySymbol.classList.add('is-invalid');
                isValid = false;
            }
            
            // Validate exchange rate
            if (exchangeRate.value <= 0 || isNaN(exchangeRate.value)) {
                exchangeRate.classList.add('is-invalid');
                isValid = false;
            }
            
            if (isValid) {
                // Disable submit button to prevent double submission
                document.getElementById('submitBtn').disabled = true;
                document.getElementById('submitBtn').innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Saving...';
            }
            
            return isValid;
        }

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

            // Filters are submitted via the Apply Filters button.
            
            // Auto-uppercase currency code input
            const currencyCodeInput = document.getElementById('currency_code');
            if (currencyCodeInput) {
                currencyCodeInput.addEventListener('input', function(e) {
                    this.value = this.value.toUpperCase();
                    if (this.value.length === 3) {
                        this.classList.remove('is-invalid');
                    }
                });
            }
            
            // Real-time validation
            const formFields = document.querySelectorAll('#currencyForm input[required]');
            formFields.forEach(field => {
                field.addEventListener('blur', function() {
                    if (this.value.trim() === '') {
                        this.classList.add('is-invalid');
                    } else {
                        this.classList.remove('is-invalid');
                    }
                });
            });
            
            // Prevent form resubmission on page refresh
            if (window.history.replaceState) {
                window.history.replaceState(null, null, window.location.href);
            }
        });
    </script>
    <?php tapasi_render_drag_drop_table('#currencyMasterTable', 'currency_master.php'); ?>
</body>
</html>